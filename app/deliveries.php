<?php
/* Bon de livraison (018) : statuts, reste à livrer, création et enregistrement des remises, répercussion sur la commande et la production. */
const DLV_LABELS=['Brouillon'=>'Brouillon','Validé'=>'Validé','En préparation'=>'En préparation','En cours'=>'En cours de livraison','Livré partiellement'=>'Livré partiellement',
  'Livré'=>'Livré','Confirmé'=>'Confirmé','Clôturé'=>'Clôturé','Annulé'=>'Annulé'];
const DLV_OPEN=['Brouillon','Validé','En préparation','En cours'];          // quantités prévues réservées, rien encore remis
const DLV_DONE=['Livré partiellement','Livré','Confirmé','Clôturé'];        // quantités effectivement livrées
const DLV_ORDER_OK=['Commande confirmée','En cours','Contrôle','Prête'];    // commande pouvant recevoir un bon
function dlv_label(string $s): string { return DLV_LABELS[$s]??$s; }
function has_deliveries(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM deliveries LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }

/** Reste à livrer par ligne de commande : commandé − (prévu des bons ouverts + livré des bons remis). */
function dlv_remaining(int $qid,int $except=0): array {
  $rows=q("SELECT i.id,i.label,i.qty ordered,COALESCE(SUM(CASE WHEN d.status IN('".implode("','",DLV_OPEN)."') THEN di.qty_planned WHEN d.status IN('".implode("','",DLV_DONE)."') THEN di.qty_delivered ELSE 0 END),0) used
    FROM quote_items i LEFT JOIN delivery_items di ON di.quote_item_id=i.id LEFT JOIN deliveries d ON d.id=di.delivery_id AND d.id<>?
    WHERE i.quote_id=? GROUP BY i.id,i.label,i.qty ORDER BY i.id",[$except,$qid])->fetchAll();
  $out=[]; foreach($rows as $r) $out[(int)$r['id']]=['label'=>$r['label'],'ordered'=>(int)$r['ordered'],'remaining'=>max(0,(int)$r['ordered']-(int)$r['used'])];
  return $out;
}
/**
 * Crée un bon de livraison (verrou sur la commande : deux bons simultanés ne dépassent jamais le commandé).
 * $lines = [quote_item_id => quantité prévue] ; $now : remise immédiate (retrait au comptoir) → bon « Livré » au nom de $now['receiver'].
 */
function dlv_create(array $qt,array $lines,array $head,?array $now=null): array {
  global $db;
  $db->beginTransaction();
  try{
    $st=q('SELECT status FROM quotes WHERE id=? FOR UPDATE',[$qt['id']])->fetchColumn();
    if(!in_array($st,DLV_ORDER_OK,true)) throw new DomainException('La commande doit être confirmée et non encore livrée pour établir un bon de livraison.');
    $rem=dlv_remaining((int)$qt['id']); $lines=array_filter(array_map('intval',$lines));
    if(!$lines) throw new DomainException('Indiquez au moins une quantité à livrer.');
    foreach($lines as $iid=>$n){ if(!isset($rem[$iid])) throw new DomainException('Ligne de commande inconnue.');
      if($n<0||$n>$rem[$iid]['remaining']) throw new DomainException("« {$rem[$iid]['label']} » : {$rem[$iid]['remaining']} restant(s) à livrer au maximum."); }
    $no=next_doc_number('BL','deliveries','number');
    $prod=has_production()?(q("SELECT id FROM productions WHERE quote_id=? AND status<>'Annulée' ORDER BY id DESC LIMIT 1",[$qt['id']])->fetchColumn()?:null):null;
    q('INSERT INTO deliveries(number,agency_id,quote_id,production_id,stock_exit_id,status,mode,beneficiary_category,planned_date,address,driver,observations,created_by'.($now?',validated_by,validated_at,receiver,delivered_by,delivered_at':'').')
       VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?'.($now?',?,NOW(),?,?,NOW()':'').')',
      [$no,$qt['agency_id'],$qt['id'],$prod,$head['stock_exit_id']??null,$now?'Livré':'Brouillon',$head['mode']??'livraison',$head['beneficiary_category']??null,$head['planned_date']??null,
       $head['address']??null,$head['driver']??null,$head['observations']??null,uid(),...($now?[uid(),mb_substr($now['receiver'],0,120),uid()]:[])]);
    $did=(int)$db->lastInsertId();
    foreach($lines as $iid=>$n) q('INSERT INTO delivery_items(delivery_id,quote_item_id,label,qty_planned,qty_delivered) VALUES(?,?,?,?,?)',[$did,$iid,$rem[$iid]['label'],$n,$now?$n:null]);
    $full=$now?dlv_order_sync((int)$qt['id'],$now['receiver'],$head['mode']??'livraison'):false;
    $db->commit();
  } catch(Throwable $x){ if($db->inTransaction()) $db->rollBack(); throw $x; }
  audit('delivery.create',"$no ".qnum($qt).($now?' remise immédiate à '.$now['receiver']:''));
  return [$did,$no,$full];
}
/** Commande entièrement livrée → « Livrée » (remis à…) ; bon de production transmis → « Livrée ». À appeler dans la transaction. */
function dlv_order_sync(int $qid,string $receiver,string $mode): bool {
  if(array_filter(dlv_remaining($qid),fn($l)=>$l['remaining']>0)) return false;
  if(q('SELECT COUNT(*) FROM delivery_items di JOIN deliveries d ON d.id=di.delivery_id WHERE d.quote_id=? AND d.status IN(\''.implode("','",DLV_OPEN).'\')',[$qid])->fetchColumn()>0) return false;
  $q=q('SELECT status,number FROM quotes WHERE id=? FOR UPDATE',[$qid])->fetch();
  if(!in_array($q['status'],DLV_ORDER_OK,true)) return false;
  q("UPDATE quotes SET status='Livrée',delivered_to=?,delivered_at=NOW() WHERE id=? AND status=?",[mb_substr($receiver,0,120),$qid,$q['status']]);
  audit('quote.status',"#$qid ".($q['number']??'')." : {$q['status']} → Livrée (livraison)");
  if(has_production()) foreach(q("SELECT id FROM productions WHERE quote_id=? AND status='Transmise'",[$qid])->fetchAll(PDO::FETCH_COLUMN) as $pid){
    q("UPDATE productions SET status='Livrée',delivered_at=NOW() WHERE id=?",[$pid]); prod_event((int)$pid,'livraison',($mode==='livraison'?'Livraison':'Retrait').' confirmé(e), remis à '.$receiver); }
  return true;
}
/** Bon visible : agence (ou toutes). */
function dlv_load(int $id): ?array {
  [$w,$p]=in_scope('d.agency_id');
  return q("SELECT d.*,q.number qnum,q.status qstatus,q.id qid,c.name customer,c.phone,a.name agency,u.name author,v.name validator,dl.name deliverer,cf.name confirmer,p.number pnum,x.number xnum
    FROM deliveries d JOIN quotes q ON q.id=d.quote_id JOIN customers c ON c.id=q.customer_id JOIN agencies a ON a.id=d.agency_id JOIN users u ON u.id=d.created_by
    LEFT JOIN users v ON v.id=d.validated_by LEFT JOIN users dl ON dl.id=d.delivered_by LEFT JOIN users cf ON cf.id=d.confirmed_by
    LEFT JOIN productions p ON p.id=d.production_id LEFT JOIN stock_exits x ON x.id=d.stock_exit_id WHERE d.id=?$w",[$id,...$p])->fetch() ?: null;
}
