<?php
/* Bon de livraison (018) : routes delivery_notes (registre), delivery_new (établir un bon), delivery (workflow), delivery_note (impression).
   Workflow : Brouillon → Validé → En préparation → En cours de livraison → Livré partiellement / Livré → Confirmé → Clôturé ; Annulé avant remise.
   Aucune facture ni encaissement n'est créé ici. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };
if(!module_on('quotes')){ audit('access.denied',"$r [module quotes]"); http_response_code(403); exit('Accès refusé'); }
need('delivery.view','delivery.create','delivery.validate','delivery.confirm');
$headPost=function(): array {
  $mode=post('mode')==='retrait'?'retrait':'livraison'; $d=post('planned_date');
  return ['mode'=>$mode,'beneficiary_category'=>benef_category(post('beneficiary_category')),'planned_date'=>preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)?$d:null,
    'address'=>mb_substr(post('address'),0,255)?:null,'driver'=>mb_substr(post('driver'),0,120)?:null,'observations'=>mb_substr(post('observations'),0,255)?:null,
    'stock_exit_id'=>(int)post('stock_exit_id')?:null];
};
$qtyPost=fn(string $k)=>array_map(fn($v)=>is_string($v)&&ctype_digit(trim($v))?(int)$v:-1,array_filter((array)($_POST[$k]??[]),fn($v,$i)=>is_int($i)||ctype_digit((string)$i),ARRAY_FILTER_USE_BOTH));
/** Bons de sortie rattachables : ceux du bon de production de la commande. */
$exitsFor=fn(int $qid)=>has_production()?q('SELECT x.id,x.number FROM stock_exits x JOIN productions p ON p.id=x.production_id WHERE p.quote_id=? ORDER BY x.id',[$qid])->fetchAll(PDO::FETCH_KEY_PAIR):[];

/* ---------- Impression ---------- */
if($r==='delivery_note'){
  $d=dlv_load((int)get('id'));
  if(!$d){ http_response_code(404); exit('Bon de livraison introuvable'); }
  audit('delivery.print',$d['number']);
  view('delivery_note',['d'=>$d,'items'=>q('SELECT * FROM delivery_items WHERE delivery_id=? ORDER BY id',[$d['id']])->fetchAll()]); return;
}

/* ---------- Établir un bon depuis une commande ---------- */
if($r==='delivery_new'){
  if(!can('delivery.create')) $deny('delivery.create');
  $qt=quote_load((int)(post('quote_id')?:get('quote')));
  if(!$qt || !in_array($qt['status'],DLV_ORDER_OK,true)){ flash('Choisissez une commande confirmée, non encore livrée.'); go('delivery_notes'); }
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $h=$headPost(); $ex=$exitsFor((int)$qt['id']); if($h['stock_exit_id'] && !isset($ex[$h['stock_exit_id']])) $h['stock_exit_id']=null;
    try{ [$did,$no]=dlv_create($qt,$qtyPost('qty'),$h); notify(notify_perm('delivery.validate',(int)$qt['agency_id']),"Bon de livraison $no à valider : commande ".qnum($qt)." ({$qt['customer']})","delivery&id=$did"); flash("Bon de livraison $no établi (brouillon) : à valider."); go("delivery&id=$did"); }
    catch(DomainException $x){ flash($x->getMessage()); go('delivery_new&quote='.$qt['id']); }
  }
  view('delivery_new',['qt'=>$qt,'rem'=>dlv_remaining((int)$qt['id']),'exits'=>$exitsFor((int)$qt['id'])]); return;
}

/* ---------- Bon : consultation et workflow ---------- */
if($r==='delivery'){
  $d=dlv_load((int)(post('id')?:get('id')));
  if(!$d){ http_response_code(404); exit('Bon de livraison introuvable'); }
  $did=(int)$d['id']; $num=$d['number']; $st=$d['status'];
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=post('action'); $why=post('reason');
    $move=function(string $to,string $set='',array $p=[]) use($did,$st,$num): bool {
      $ok=q("UPDATE deliveries SET status=?$set WHERE id=? AND status=?",[$to,...$p,$did,$st])->rowCount()>0;
      if($ok) audit('delivery.status',"$num : $st → $to"); else flash('Bon modifié entre-temps : rechargez la page.');
      return $ok;
    };
    $need=fn(string $perm)=>can($perm)?null:$deny("$perm $num");
    $dAg=(int)$d['agency_id']; $qPeople=fn()=>array_values(q('SELECT user_id,assigned_to FROM quotes WHERE id=?',[$d['qid']])->fetch(PDO::FETCH_NUM)?:[]);   // auteur et affecté de la commande
    switch($a){
      case 'update': // brouillon : en-tête et quantités prévues (dans la limite du reste à livrer)
        $need('delivery.create');
        if($st!=='Brouillon'){ flash('Seul un brouillon est modifiable.'); break; }
        $h=$headPost(); $ex=$exitsFor((int)$d['qid']); if($h['stock_exit_id'] && !isset($ex[$h['stock_exit_id']])) $h['stock_exit_id']=null;
        $db->beginTransaction();
        q('SELECT id FROM quotes WHERE id=? FOR UPDATE',[$d['qid']]); $rem=dlv_remaining((int)$d['qid'],$did); $err=null; $new=$qtyPost('qty');
        $cur=q('SELECT quote_item_id,id FROM delivery_items WHERE delivery_id=?',[$did])->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach($new as $iid=>$n) if(!isset($rem[$iid])||$n<0||$n>$rem[$iid]['remaining']){ $err='Quantité invalide ou supérieure au reste à livrer.'; break; }
        if(!$err && !array_filter($new)) $err='Indiquez au moins une quantité à livrer.';
        if($err){ $db->rollBack(); flash($err); break; }
        q('UPDATE deliveries SET mode=?,beneficiary_category=?,planned_date=?,address=?,driver=?,observations=?,stock_exit_id=? WHERE id=?',[...array_values($h),$did]);
        foreach($new as $iid=>$n){ if(isset($cur[$iid])) $n?q('UPDATE delivery_items SET qty_planned=? WHERE id=?',[$n,$cur[$iid]]):q('DELETE FROM delivery_items WHERE id=?',[$cur[$iid]]);
          elseif($n) q('INSERT INTO delivery_items(delivery_id,quote_item_id,label,qty_planned) VALUES(?,?,?,?)',[$did,$iid,$rem[$iid]['label'],$n]); }
        $db->commit(); audit('delivery.update',$num); flash('Bon mis à jour.'); break;
      case 'validate':
        $need('delivery.validate');
        if($st!=='Brouillon') flash('Seul un brouillon peut être validé.');
        elseif($move('Validé',',validated_by=?,validated_at=NOW()',[uid()])){ notify([$d['created_by']],"Bon de livraison $num validé (commande {$d['qnum']})","delivery&id=$did"); flash('Bon validé.'); }
        break;
      case 'prepare':
        $need('delivery.create');
        if($st!=='Validé') flash('Le bon doit être validé.');
        elseif($move('En préparation')) flash('Livraison en préparation.');
        break;
      case 'ship':
        $need('delivery.create');
        if(!in_array($st,['Validé','En préparation'],true)) flash('Le bon doit être validé ou en préparation.');
        elseif($d['mode']==='livraison' && post('driver')==='' && !$d['driver']) flash('Indiquez le livreur.');
        elseif($move('En cours',',shipped_at=NOW(),driver=COALESCE(?,driver)',[mb_substr(post('driver'),0,120)?:null])) flash('Livraison en cours.');
        break;
      case 'deliver': // quantités effectivement livrées, réceptionnaire, réserves ; commande « Livrée » quand tout est remis
        $need('delivery.create');
        if(!in_array($st,['Validé','En préparation','En cours'],true)){ flash('Le bon doit être validé avant la remise.'); break; }
        if(post('receiver')===''){ flash('Le nom du réceptionnaire est obligatoire.'); break; }
        $db->beginTransaction();
        $lock=q('SELECT status FROM deliveries WHERE id=? FOR UPDATE',[$did])->fetchColumn();
        $items=q('SELECT id,quote_item_id,label,qty_planned FROM delivery_items WHERE delivery_id=? FOR UPDATE',[$did])->fetchAll(); $got=$qtyPost('delivered'); $err=null; $all=true; $sum=0;
        foreach($items as $i){ $n=$got[$i['id']]??(int)$i['qty_planned']; if($n<0||$n>(int)$i['qty_planned']){ $err="« {$i['label']} » : livré entre 0 et {$i['qty_planned']}."; break; } $sum+=$n; if($n<(int)$i['qty_planned']) $all=false; }
        if(!$err && $sum===0) $err='Aucune quantité livrée : annulez le bon si la livraison n’a pas eu lieu.';
        if($err||$lock!==$st){ $db->rollBack(); flash($err??'Bon modifié entre-temps.'); break; }
        foreach($items as $i) q('UPDATE delivery_items SET qty_delivered=? WHERE id=?',[$got[$i['id']]??(int)$i['qty_planned'],$i['id']]);
        $to=$all?'Livré':'Livré partiellement';
        q('UPDATE deliveries SET status=?,receiver=?,reserves=?,delivered_by=?,delivered_at=NOW() WHERE id=? AND status=?',[$to,mb_substr(post('receiver'),0,120),mb_substr(post('reserves'),0,500)?:null,uid(),$did,$st]);
        $full=dlv_order_sync((int)$d['qid'],post('receiver'),$d['mode']);
        $db->commit();
        audit('delivery.status',"$num : $st → $to (remis à ".post('receiver').(post('reserves')!==''?', réserves : '.post('reserves'):'').')');
        interaction((int)q('SELECT customer_id FROM quotes WHERE id=?',[$d['qid']])->fetchColumn(),'visite',($d['mode']==='livraison'?'Livraison':'Retrait')." $num ($to) de la commande {$d['qnum']} à ".post('receiver'),null,(int)$d['qid']);
        notify(notify_perm('delivery.confirm',$dAg),"Bon de livraison $num $to : réception à confirmer ({$d['customer']})","delivery&id=$did");
        notify($qPeople(),"Commande {$d['qnum']} ".($full?'livrée':'livrée partiellement')." ($num, remis à ".mb_substr(post('receiver'),0,120).')',"quote&id={$d['qid']}");
        flash($to.($full?' : commande entièrement livrée.':' : le reste à livrer pourra faire l’objet d’un autre bon.')); break;
      case 'confirm':
        $need('delivery.confirm');
        if(!in_array($st,['Livré','Livré partiellement'],true)) flash('Seul un bon livré peut être confirmé.');
        elseif($move('Confirmé',',confirmed_by=?,confirmed_at=NOW()',[uid()])){ notify(notify_perm('delivery.validate',$dAg),"Bon de livraison $num confirmé (commande {$d['qnum']}) : à clôturer","delivery&id=$did"); flash('Réception confirmée.'); }
        break;
      case 'close':
        $need('delivery.validate');
        if($st!=='Confirmé') flash('Seul un bon confirmé peut être clôturé.');
        elseif($move('Clôturé',',closed_by=?,closed_at=NOW()',[uid()])) flash('Bon clôturé et archivé.');
        break;
      case 'cancel':
        $need('delivery.validate');
        if(!in_array($st,DLV_OPEN,true)) flash('Un bon déjà remis ne peut pas être annulé.');
        elseif($why==='') flash('Le motif d’annulation est obligatoire.');
        elseif($move('Annulé',',cancel_reason=?',[mb_substr($why,0,255)])){ notify([$d['created_by']],"Bon de livraison $num annulé : ".mb_substr($why,0,150),"delivery&id=$did");
          notify(array_diff($qPeople(),[(int)$d['created_by']]),"Bon de livraison $num de la commande {$d['qnum']} annulé : ".mb_substr($why,0,150),"quote&id={$d['qid']}"); flash('Bon annulé : les quantités redeviennent disponibles.'); }
        break;
      default: flash('Action inconnue.');
    }
    go("delivery&id=$did");
  }
  view('delivery',['d'=>$d,'items'=>q('SELECT di.*,i.qty ordered FROM delivery_items di JOIN quote_items i ON i.id=di.quote_item_id WHERE di.delivery_id=? ORDER BY di.id',[$did])->fetchAll(),
    'rem'=>$st==='Brouillon'?dlv_remaining((int)$d['qid'],$did):[],'exits'=>$st==='Brouillon'?$exitsFor((int)$d['qid']):[],
    'history'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action LIKE 'delivery.%' AND l.details LIKE ? ORDER BY l.id",[addcslashes($num,'%_').'%'])->fetchAll()]);
  return;
}

/* ---------- Registre : puces par statut, filtres (recherche, mode, période sur la date d'établissement), export CSV ---------- */
[$w,$p]=in_scope('d.agency_id'); $st=get('status'); $s=trim(get('q')); $mode=in_array(get('mode'),['livraison','retrait'],true)?get('mode'):'';
$day=fn($x)=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',(string)$x,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1])?(string)$x:'';
$periods=request_periods(); $pk=(string)get('period');
if(isset($_GET['period']) && $pk!=='custom'){ [$from,$to]=isset($periods[$pk])?[$periods[$pk][0],$periods[$pk][1]]:['','']; } else { $from=$day(get('from')); $to=$day(get('to')); }
$fw=''; $fp=[];
if($s!==''){ $fw.=' AND (d.number LIKE ? OR q.number LIKE ? OR c.name LIKE ? OR d.receiver LIKE ? OR d.address LIKE ? OR d.driver LIKE ?)'; $like='%'.addcslashes($s,'%_\\').'%'; array_push($fp,$like,$like,$like,$like,$like,$like); }
if($mode!==''){ $fw.=' AND d.mode=?'; $fp[]=$mode; }
if($from!==''){ $fw.=' AND d.created_at>=?'; $fp[]="$from 00:00:00"; }
if($to!==''){ $fw.=' AND d.created_at<DATE_ADD(?,INTERVAL 1 DAY)'; $fp[]=$to; }
$fromSql=' FROM deliveries d JOIN quotes q ON q.id=d.quote_id JOIN customers c ON c.id=q.customer_id WHERE 1=1';
$counts=q("SELECT d.status,COUNT(*)$fromSql$w$fw GROUP BY d.status",[...$p,...$fp])->fetchAll(PDO::FETCH_KEY_PAIR);
if(!isset(DLV_LABELS[$st]) && !in_array($st,['archives','all'],true)) $st='';
$sw=match(true){ isset(DLV_LABELS[$st])=>' AND d.status=?', $st==='archives'=>" AND d.status IN('Clôturé','Annulé')", $st==='all'=>'', default=>" AND d.status NOT IN('Clôturé','Annulé')" };
$sp=isset(DLV_LABELS[$st])?[$st]:[];
$sel="SELECT d.*,q.number qnum,q.user_id quser,q.assigned_to qassignee,c.name customer,c.phone cphone,u.name creator,(SELECT SUM(qty_planned) FROM delivery_items WHERE delivery_id=d.id) planned,(SELECT SUM(qty_delivered) FROM delivery_items WHERE delivery_id=d.id) delivered"
  .str_replace(' WHERE 1=1',' LEFT JOIN users u ON u.id=d.created_by WHERE 1=1',$fromSql)."$w$fw$sw ORDER BY d.status IN('Clôturé','Annulé'),d.id DESC";
if(get('format')==='csv'){
  $all=q("$sel LIMIT 5000",[...$p,...$fp,...$sp])->fetchAll(); $dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'';
  audit('delivery.export',count($all).' bon(s) de livraison'.($from||$to?" ($from → $to)":''));
  export_csv('Bons de livraison – '.date('d/m/Y'),[['title'=>'Bons de livraison','head'=>['N° BL','Établi le','Commande','Client','Mode','Date prévue','Adresse','Livreur','Qté prévue','Qté livrée','Réceptionnaire','Livré le','Statut'],
    'rows'=>array_map(fn($x)=>[$x['number'],$dt($x['created_at']),$x['qnum']??'#'.$x['quote_id'],$x['customer'],$x['mode']==='retrait'?'Retrait':'Livraison',$x['planned_date']?date('d/m/Y',strtotime($x['planned_date'])):'',$x['address']??'',$x['driver']??'',(int)$x['planned'],$x['delivered']!==null?(int)$x['delivered']:'',$x['receiver']??'',$dt($x['delivered_at']),dlv_label($x['status'])],$all)]],'bons-livraison-'.date('Ymd'));
}
[$qw,$qp]=quote_scope('q'); /* mêmes devis que delivery_new (quote_load) peut ouvrir */
view('delivery_notes',['rows'=>q("$sel LIMIT 201",[...$p,...$fp,...$sp])->fetchAll(),'counts'=>$counts,'st'=>$st,'s'=>$s,'mode'=>$mode,'from'=>$from,'to'=>$to,
  'orders'=>can('delivery.create')?q("SELECT q.id,q.number,q.status,c.name customer,(SELECT COUNT(*) FROM deliveries x WHERE x.quote_id=q.id AND x.status<>'Annulé') nbl FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(DLV_ORDER_OK).")$qw ORDER BY q.status='Prête' DESC,q.id DESC LIMIT 200",[...DLV_ORDER_OK,...$qp])->fetchAll():[]]);
