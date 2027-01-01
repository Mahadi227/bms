<?php
/* Supervision financière (021) : lecture seule du moteur partagé (finance.php). Quatre notions séparées :
   - recettes : ce qui est dû au titre de l'activité (ventes comptoir validées + dossiers devenus commandes), payé ou non ;
   - encaissements : paiements validés (payments), nets des remboursements effectués ;
   - dépenses : sorties de caisse décaissées (cash_movements) ;
   - soldes : encaissements nets − dépenses (trésorerie de la période) et créances (recettes non encaissées, à date).
   Aucune écriture ici : les opérations restent créées par leurs modules (POS, dossiers, caisse, remboursements). */
const FIN_ORDER_STATUSES=['Commande confirmée','En cours','Contrôle','Prête','Livrée','Terminée'];
const REFUND_LABELS=['Demandé'=>'En attente de validation','Approuvé'=>'Validé · à rembourser','Refusé'=>'Refusé','Remboursé'=>'Remboursé','Annulé'=>'Annulé'];

function has_fin_space(): bool { return has_finance() && has_refunds(); }   // migration 021
function has_fin_agent(): bool { return has_fin_space() && has_col('cash_movements','payee_account'); }   // migration 022 : justificatifs, informations de paiement, agent financier
/** Période et période de comparaison : précédente (même durée) ou même période de l'année précédente (N-1). */
function fin_period(): array {
  $P=rep_period(); $P['cmp']=get('compare')==='n1'?'n1':'prev';
  if($P['cmp']==='n1'){ $P['pfrom']=date('Y-m-d',strtotime($P['from'].' -1 year')); $P['pto']=date('Y-m-d',strtotime($P['to'].' -1 year')); }
  $P['label']=$P['cmp']==='n1'?'Même période N-1':'Période précédente';
  return $P;
}
/** Date de passage en commande d'un dossier : premier changement de statut vers un statut de commande (journal des statuts). */
function fin_orders_sql(): string {
  return "(SELECT CAST(SUBSTRING_INDEX(SUBSTRING(l.details,2),' ',1) AS UNSIGNED) qid,MIN(l.created_at) d FROM audit_log l WHERE l.action='quote.status'
    AND l.details REGEXP '→ (".implode('|',FIN_ORDER_STATUSES).")' GROUP BY qid)";
}
/** Fragment « agence » pour un alias de table ayant agency_id. */
function fin_ag(string $a,int $ag): array { return $ag?[" AND $a.agency_id=?",[$ag]]:['',[]]; }
function fin_cash_agency(): string { return has_cash_exit()?'m.agency_id':'cs.agency_id'; }

/** Indicateurs d'une période (montants en FCFA). */
function fin_kpis(string $from,string $to,int $ag): array {
  $per=fn(string $col)=>" AND $col>=? AND $col<?+INTERVAL 1 DAY";
  [$aw,$ap]=fin_ag('x',$ag);
  $ventes=(int)q("SELECT COALESCE(SUM(x.total),0) FROM sales x WHERE x.status='Validée'".$per('x.created_at').$aw,[$from,$to,...$ap])->fetchColumn();
  $cmd=(int)q("SELECT COALESCE(SUM(x.total),0) FROM quotes x JOIN ".fin_orders_sql()." c ON c.qid=x.id WHERE x.status IN(".qmarks(FIN_ORDER_STATUSES).")".$per('c.d').$aw,[...FIN_ORDER_STATUSES,$from,$to,...$ap])->fetchColumn();
  $enc=(int)q("SELECT COALESCE(SUM(x.amount),0) FROM payments x WHERE x.status='Validé'".$per('x.created_at').$aw,[$from,$to,...$ap])->fetchColumn();
  $ann=(int)q("SELECT COUNT(*) FROM payments x WHERE x.status='Annulé'".$per('x.cancelled_at').$aw,[$from,$to,...$ap])->fetchColumn();
  $rmb=has_refunds()?(int)q("SELECT COALESCE(SUM(x.amount),0) FROM refunds x WHERE x.status='Remboursé'".$per('x.disbursed_at').$aw,[$from,$to,...$ap])->fetchColumn():0;
  $ca=fin_cash_agency();
  $dep=(int)q("SELECT COALESCE(SUM(".cash_out_amount()."),0) FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='depense' AND m.status IN(".CASH_OUT_DONE.")"
    .$per('COALESCE(m.disbursed_at,m.created_at)').($ag?" AND $ca=?":''),[$from,$to,...$ap])->fetchColumn();
  $app=(int)q("SELECT COALESCE(SUM(m.amount),0) FROM cash_movements m JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='apport' AND m.status='Approuvée'".$per('m.created_at').($ag?' AND cs.agency_id=?':''),[$from,$to,...$ap])->fetchColumn();
  return ['recettes'=>$ventes+$cmd,'ventes'=>$ventes,'commandes'=>$cmd,'encaissements'=>$enc,'remboursements'=>$rmb,'enc_nets'=>$enc-$rmb,
    'depenses'=>$dep,'solde'=>$enc-$rmb-$dep,'apports'=>$app,'annulations'=>$ann];
}
const FIN_KPI_LABELS=['recettes'=>'Recettes (activité facturable)','ventes'=>'… dont ventes comptoir','commandes'=>'… dont dossiers passés en commande','encaissements'=>'Encaissements validés',
  'remboursements'=>'Remboursements effectués','enc_nets'=>'Encaissements nets','depenses'=>'Dépenses décaissées','solde'=>'Solde de trésorerie (encaissements nets − dépenses)',
  'apports'=>'Apports de caisse (hors recettes)','annulations'=>'Encaissements annulés (nombre)'];

/** Créances à date : documents acceptés / ventes validées non soldés, avec ancienneté. */
function fin_receivables(int $ag,string $filter=''): array {
  [$aw,$ap]=fin_ag('x',$ag); $acc=q_accepted();
  $rows=[...q("SELECT 'quote' kind,x.id,x.number ref,x.created_at,x.total,COALESCE(pd.paid,0) paid,c.name customer,c.phone,(SELECT MAX(p.created_at) FROM payments p WHERE p.quote_id=x.id AND p.status='Validé') last_pay
      FROM quotes x JOIN customers c ON c.id=x.customer_id LEFT JOIN ".paid_by_sql('quote_id')." pd ON pd.quote_id=x.id WHERE x.status IN(".qmarks($acc).") AND x.total>COALESCE(pd.paid,0)$aw",[...$acc,...$ap])->fetchAll(),
    ...q("SELECT 'sale' kind,x.id,CONCAT('Vente #',x.id) ref,x.created_at,x.total,COALESCE(pd.paid,0) paid,c.name customer,c.phone,(SELECT MAX(p.created_at) FROM payments p WHERE p.sale_id=x.id AND p.status='Validé') last_pay
      FROM sales x LEFT JOIN customers c ON c.id=x.customer_id LEFT JOIN ".paid_by_sql('sale_id')." pd ON pd.sale_id=x.id WHERE x.status='Validée' AND x.total>COALESCE(pd.paid,0)$aw",$ap)->fetchAll()];
  foreach($rows as &$x){ $x['due']=(int)$x['total']-(int)$x['paid']; $x['age']=(int)floor((time()-strtotime($x['created_at']))/86400); $x['state']=pay_status((int)$x['total'],(int)$x['paid']); } unset($x);
  if($filter==='partial') $rows=array_values(array_filter($rows,fn($x)=>(int)$x['paid']>0));
  if($filter==='unpaid') $rows=array_values(array_filter($rows,fn($x)=>(int)$x['paid']<=0));
  usort($rows,fn($a,$b)=>$b['age']<=>$a['age']);
  return $rows;
}
function fin_age_bucket(int $d): string { return $d<=30?'0 à 30 jours':($d<=60?'31 à 60 jours':($d<=90?'61 à 90 jours':'Plus de 90 jours')); }

/** Mouvements de trésorerie (journal unifié, références conservées) : encaissements, remboursements, dépenses, apports. */
function fin_flows(string $from,string $to,int $ag,string $type=''): array {
  $out=[]; [$aw,$ap]=fin_ag('x',$ag);
  if(!$type||$type==='encaissement') foreach(q("SELECT x.id,x.created_at d,x.receipt_no ref,x.method,x.reference,x.amount,x.status,u.name who,a.name agency,COALESCE(qt.number,CONCAT('Vente #',x.sale_id)) doc,x.quote_id,x.sale_id
      FROM payments x JOIN users u ON u.id=x.user_id JOIN agencies a ON a.id=x.agency_id LEFT JOIN quotes qt ON qt.id=x.quote_id WHERE x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw",[$from,$to,...$ap])->fetchAll() as $x)
    $out[]=['d'=>$x['d'],'type'=>'Encaissement','ref'=>$x['ref'],'label'=>$x['doc'].' · '.$x['method'].($x['reference']?' ('.$x['reference'].')':''),'in'=>$x['status']==='Validé'?(int)$x['amount']:0,'out'=>0,'status'=>$x['status'],'who'=>$x['who'],'agency'=>$x['agency'],'link'=>"receipt&id={$x['id']}"];
  if(has_refunds() && (!$type||$type==='remboursement')) foreach(q("SELECT x.id,x.disbursed_at d,x.number ref,x.method,x.amount,p.receipt_no,u.name who,a.name agency FROM refunds x JOIN payments p ON p.id=x.payment_id JOIN users u ON u.id=x.disbursed_by JOIN agencies a ON a.id=x.agency_id
      WHERE x.status='Remboursé' AND x.disbursed_at>=? AND x.disbursed_at<?+INTERVAL 1 DAY$aw",[$from,$to,...$ap])->fetchAll() as $x)
    $out[]=['d'=>$x['d'],'type'=>'Remboursement','ref'=>$x['ref'],'label'=>'Sur '.$x['receipt_no'].' · '.$x['method'],'in'=>0,'out'=>(int)$x['amount'],'status'=>'Remboursé','who'=>$x['who'],'agency'=>$x['agency'],'link'=>"refund&id={$x['id']}"];
  if(!$type||$type==='depense'){ $ca=fin_cash_agency(); $hc=has_cash_exit();
    foreach(q("SELECT m.id,COALESCE(m.disbursed_at,m.created_at) d,m.number ref,m.category,m.beneficiary,".cash_out_amount()." amount,".($hc?'m.payment_method':"'".CASH."'")." method,m.status,u.name who,a.name agency
      FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id LEFT JOIN users u ON u.id=m.disbursed_by JOIN agencies a ON a.id=$ca
      WHERE m.kind='depense' AND m.status IN(".CASH_OUT_DONE.") AND COALESCE(m.disbursed_at,m.created_at)>=? AND COALESCE(m.disbursed_at,m.created_at)<?+INTERVAL 1 DAY".($ag?" AND $ca=?":''),[$from,$to,...$ap])->fetchAll() as $x)
      $out[]=['d'=>$x['d'],'type'=>'Dépense','ref'=>$x['ref']?:"#{$x['id']}",'label'=>($x['category']??'').' → '.($x['beneficiary']??'—').' · '.($x['method']??CASH),'in'=>0,'out'=>(int)$x['amount'],'status'=>$x['status'],'who'=>$x['who']??'—','agency'=>$x['agency'],'link'=>"cash_exit&id={$x['id']}"]; }
  if(!$type||$type==='apport') foreach(q("SELECT m.id,m.created_at d,m.reason,m.amount,u.name who,a.name agency FROM cash_movements m JOIN cash_sessions cs ON cs.id=m.cash_session_id JOIN users u ON u.id=m.user_id JOIN agencies a ON a.id=cs.agency_id
      WHERE m.kind='apport' AND m.status='Approuvée' AND m.created_at>=? AND m.created_at<?+INTERVAL 1 DAY".($ag?' AND cs.agency_id=?':''),[$from,$to,...$ap])->fetchAll() as $x)
    $out[]=['d'=>$x['d'],'type'=>'Apport de caisse','ref'=>"#{$x['id']}",'label'=>$x['reason'],'in'=>(int)$x['amount'],'out'=>0,'status'=>'Approuvée','who'=>$x['who'],'agency'=>$x['agency'],'link'=>null];
  usort($out,fn($a,$b)=>strcmp((string)$b['d'],(string)$a['d']));
  return $out;
}

/** Sections des rapports financiers (format commun HTML / PDF / Excel). */
const FIN_SECTIONS=['synthese'=>'Synthèse et comparaison de périodes','recettes'=>'Recettes par jour','encaissements'=>'Encaissements par mode de paiement','depenses'=>'Dépenses par motif',
  'creances'=>'Créances clients par ancienneté','caisses'=>'Situation des caisses de la période','bons'=>'Bons de sortie de caisse','remboursements'=>'Remboursements','validations'=>'Journal des validations financières'];
function fin_sections(array $P,int $ag,array $want): array {
  $out=[]; [$aw,$ap]=fin_ag('x',$ag); $ca=fin_cash_agency();
  foreach($want as $k) switch($k){
    case 'synthese':
      $a=fin_kpis($P['from'],$P['to'],$ag); $b=fin_kpis($P['pfrom'],$P['pto'],$ag);
      $money=fn($i,$v)=>$i==='annulations'?$v.' op.':fcfa($v);   // montants formatés ici : la ligne « annulations » est un nombre d'opérations
      $out[$k]=['head'=>['Indicateur',"{$P['from']} → {$P['to']}","{$P['label']} ({$P['pfrom']} → {$P['pto']})",'Écart','Variation'],'money'=>[],
        'rows'=>array_map(fn($i)=>[FIN_KPI_LABELS[$i],$money($i,$a[$i]),$money($i,$b[$i]),$money($i,$a[$i]-$b[$i]),pct($a[$i],$b[$i])],array_keys(FIN_KPI_LABELS))];
      break;
    case 'recettes':
      $v=q("SELECT DATE(x.created_at) d,SUM(x.total) t FROM sales x WHERE x.status='Validée' AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw GROUP BY d",[$P['from'],$P['to'],...$ap])->fetchAll(PDO::FETCH_KEY_PAIR);
      $c=q("SELECT DATE(c.d) d,SUM(x.total) t FROM quotes x JOIN ".fin_orders_sql()." c ON c.qid=x.id WHERE x.status IN(".qmarks(FIN_ORDER_STATUSES).") AND c.d>=? AND c.d<?+INTERVAL 1 DAY$aw GROUP BY DATE(c.d)",[...FIN_ORDER_STATUSES,$P['from'],$P['to'],...$ap])->fetchAll(PDO::FETCH_KEY_PAIR);
      $e=q("SELECT DATE(x.created_at) d,SUM(x.amount) t FROM payments x WHERE x.status='Validé' AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw GROUP BY d",[$P['from'],$P['to'],...$ap])->fetchAll(PDO::FETCH_KEY_PAIR);
      $days=array_unique([...array_keys($v),...array_keys($c),...array_keys($e)]); sort($days);
      $out[$k]=['head'=>['Jour','Ventes comptoir','Dossiers passés en commande','Recettes','Encaissements du jour'],'money'=>[1,2,3,4],
        'rows'=>array_map(fn($d)=>[$d,(int)($v[$d]??0),(int)($c[$d]??0),(int)($v[$d]??0)+(int)($c[$d]??0),(int)($e[$d]??0)],$days)]; break;
    case 'encaissements':
      $cur=q("SELECT x.method,COUNT(*) n,SUM(x.amount) t FROM payments x WHERE x.status='Validé' AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw GROUP BY x.method",[$P['from'],$P['to'],...$ap])->fetchAll(PDO::FETCH_UNIQUE);
      $prv=q("SELECT x.method,SUM(x.amount) FROM payments x WHERE x.status='Validé' AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw GROUP BY x.method",[$P['pfrom'],$P['pto'],...$ap])->fetchAll(PDO::FETCH_KEY_PAIR);
      $out[$k]=['head'=>['Mode','Encaissements','Montant',$P['label'],'Variation'],'money'=>[2,3],
        'rows'=>array_map(fn($m)=>[$m,(int)($cur[$m]['n']??0),(int)($cur[$m]['t']??0),(int)($prv[$m]??0),pct((float)($cur[$m]['t']??0),(float)($prv[$m]??0))],array_values(array_unique([...pay_methods(),...array_keys($cur),...array_keys($prv)])))]; break;
    case 'depenses':
      $q=fn($f,$t)=>q("SELECT COALESCE(m.category,'Sans motif') c,COUNT(*) n,SUM(".cash_out_amount().") t FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='depense' AND m.status IN(".CASH_OUT_DONE.")
        AND COALESCE(m.disbursed_at,m.created_at)>=? AND COALESCE(m.disbursed_at,m.created_at)<?+INTERVAL 1 DAY".($ag?" AND $ca=?":'').' GROUP BY c',[$f,$t,...$ap])->fetchAll(PDO::FETCH_UNIQUE);
      $cur=$q($P['from'],$P['to']); $prv=$q($P['pfrom'],$P['pto']);
      $out[$k]=['head'=>['Motif','Sorties','Montant',$P['label'],'Variation'],'money'=>[2,3],
        'rows'=>array_map(fn($c)=>[$c,(int)($cur[$c]['n']??0),(int)($cur[$c]['t']??0),(int)($prv[$c]['t']??0),pct((float)($cur[$c]['t']??0),(float)($prv[$c]['t']??0))],array_values(array_unique([...array_keys($cur),...array_keys($prv)])))]; break;
    case 'creances':
      $b=[]; foreach(fin_receivables($ag) as $x){ $g=fin_age_bucket($x['age']); $b[$g]??=[0,0,0]; $b[$g][0]++; $b[$g][1]+=$x['due']; if((int)$x['paid']>0) $b[$g][2]++; }
      $out[$k]=['head'=>['Ancienneté','Documents','Reste dû','Dont paiements partiels'],'money'=>[2],
        'rows'=>array_map(fn($g)=>[$g,$b[$g][0]??0,$b[$g][1]??0,$b[$g][2]??0],array_values(array_filter(['0 à 30 jours','31 à 60 jours','61 à 90 jours','Plus de 90 jours'],fn($g)=>isset($b[$g]))))]; break;
    case 'caisses':
      [$sw,$sp]=fin_ag('s',$ag);
      $out[$k]=['head'=>['Session','Caissier','Agence','Ouverte le','Statut','Attendu','Compté','Écart'],'money'=>[5,6,7],
        'rows'=>array_map(function($s){ $t=$s['status']==='Ouverte'?session_totals((int)$s['id'])['expected']:(int)$s['expected_cash'];
          return ['#'.$s['id'],$s['cashier'],$s['agency'],substr($s['opened_at'],0,16),$s['status'],$t,$s['status']==='Ouverte'?'—':(int)$s['counted_cash'],$s['status']==='Ouverte'?'—':(int)$s['difference']]; },
          q("SELECT s.*,u.name cashier,a.name agency FROM cash_sessions s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE (s.status='Ouverte' OR (s.opened_at<?+INTERVAL 1 DAY AND COALESCE(s.closed_at,NOW())>=?))$sw ORDER BY s.opened_at DESC LIMIT 200",[$P['to'],$P['from'],...$sp])->fetchAll())]; break;
    case 'bons':
      $out[$k]=['head'=>['N° BSC','Décaissé le','Motif','Bénéficiaire','Montant','Statut'],'money'=>[4],
        'rows'=>array_map('array_values',q("SELECT m.number,m.disbursed_at,COALESCE(m.category,''),COALESCE(m.beneficiary,''),".cash_out_amount().",m.status FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id
          WHERE m.kind='depense' AND m.number IS NOT NULL AND m.disbursed_at>=? AND m.disbursed_at<?+INTERVAL 1 DAY".($ag?" AND $ca=?":'').' ORDER BY m.disbursed_at',[$P['from'],$P['to'],...$ap])->fetchAll())]; break;
    case 'remboursements':
      $out[$k]=['head'=>['N°','Demandé le','Encaissement d’origine','Montant','Statut','Motif'],'money'=>[3],
        'rows'=>has_refunds()?array_map('array_values',q("SELECT COALESCE(x.number,CONCAT('#',x.id)),x.requested_at,p.receipt_no,x.amount,x.status,x.reason FROM refunds x JOIN payments p ON p.id=x.payment_id WHERE x.requested_at>=? AND x.requested_at<?+INTERVAL 1 DAY$aw ORDER BY x.id",[$P['from'],$P['to'],...$ap])->fetchAll()):[]]; break;
    case 'validations':
      $out[$k]=['head'=>['Date','Utilisateur','Opération','Détail'],'money'=>[],
        'rows'=>array_map('array_values',q("SELECT l.created_at,COALESCE(u.name,'—'),l.action,l.details FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.action LIKE 'cash.%' OR l.action LIKE 'payment.%' OR l.action LIKE 'sale.%' OR l.action LIKE 'refund.%' OR l.action LIKE 'finance.%')
          AND l.action NOT IN('cash.voucher_print') AND l.created_at>=? AND l.created_at<?+INTERVAL 1 DAY".($ag?' AND u.agency_id=?':'').' ORDER BY l.id DESC LIMIT 500',[$P['from'],$P['to'],...$ap])->fetchAll())]; break;
  }
  foreach($out as $k=>&$s) $s['title']=FIN_SECTIONS[$k];
  return $out;
}

/** Contrôles de cohérence : chaque contrôle renvoie [libellé, explication, lignes en anomalie (date, référence, détail, lien)]. */
function fin_controls(int $ag): array {
  [$aw,$ap]=fin_ag('x',$ag); $c=[];
  $over=array_values(array_filter([...q("SELECT 'quote' k,x.id,x.number ref,x.total,COALESCE(pd.paid,0) paid,x.created_at FROM quotes x JOIN ".paid_by_sql('quote_id')." pd ON pd.quote_id=x.id WHERE pd.paid>x.total$aw",$ap)->fetchAll(),
    ...q("SELECT 'sale' k,x.id,CONCAT('Vente #',x.id) ref,x.total,COALESCE(pd.paid,0) paid,x.created_at FROM sales x JOIN ".paid_by_sql('sale_id')." pd ON pd.sale_id=x.id WHERE pd.paid>x.total$aw",$ap)->fetchAll()]));
  $c[]=['Documents encaissés au-delà de leur total','Un document ne peut jamais être payé plus que son montant (double paiement).',array_map(fn($x)=>[$x['created_at'],$x['ref'],'Total '.fcfa($x['total']).', encaissé '.fcfa($x['paid']),$x['k']==='quote'?"quote&id={$x['id']}":null],$over)];
  $c[]=['Encaissements validés sur une vente annulée','L’annulation d’une vente annule ses encaissements.',array_map(fn($x)=>[$x['created_at'],$x['receipt_no'],"Vente #{$x['sale_id']} annulée, ".fcfa($x['amount']),"receipt&id={$x['id']}"],
    q("SELECT x.* FROM payments x JOIN sales s ON s.id=x.sale_id WHERE x.status='Validé' AND s.status='Annulée'$aw",$ap)->fetchAll())];
  $c[]=['Encaissements sans session de caisse','Tout encaissement est rattaché à la caisse ouverte de son auteur.',array_map(fn($x)=>[$x['created_at'],$x['receipt_no'],fcfa($x['amount']).' '.$x['method'],"receipt&id={$x['id']}"],
    q("SELECT x.* FROM payments x WHERE x.cash_session_id IS NULL AND x.status='Validé' AND x.legacy_sale_id IS NULL$aw",$ap)->fetchAll())];
  $c[]=['Paiements hors espèces sans référence','La référence de transaction est obligatoire hors espèces.',array_map(fn($x)=>[$x['created_at'],$x['receipt_no'],fcfa($x['amount']).' '.$x['method'],"receipt&id={$x['id']}"],
    q("SELECT x.* FROM payments x WHERE x.status='Validé' AND x.method<>? AND COALESCE(x.reference,'')='' AND x.legacy_sale_id IS NULL$aw",[CASH,...$ap])->fetchAll())];
  [$sw,$sp]=fin_ag('s',$ag);
  $c[]=['Écarts de caisse non expliqués','Un écart à la clôture doit être déclaré avec une explication.',array_map(fn($x)=>[$x['closed_at'],'Caisse #'.$x['id'],'Écart '.fcfa($x['difference']).' ('.$x['cashier'].')','cash'],
    q("SELECT s.*,u.name cashier FROM cash_sessions s JOIN users u ON u.id=s.user_id WHERE s.status='Clôturée' AND s.difference<>0 AND COALESCE(s.difference_note,'')=''$sw",$sp)->fetchAll())];
  $c[]=['Caisses ouvertes depuis plus de 24 heures','Une caisse se clôture chaque jour.',array_map(fn($x)=>[$x['opened_at'],'Caisse #'.$x['id'],$x['cashier'],'cash'],
    q("SELECT s.*,u.name cashier FROM cash_sessions s JOIN users u ON u.id=s.user_id WHERE s.status='Ouverte' AND s.opened_at<NOW()-INTERVAL 1 DAY$sw",$sp)->fetchAll())];
  $ca=fin_cash_agency();
  $c[]=['Sorties décaissées sans bon numéroté','Chaque décaissement produit un bon BSC.',array_map(fn($x)=>[$x['disbursed_at']??$x['created_at'],"#{$x['id']}",fcfa($x['amount']),"cash_exit&id={$x['id']}"],
    q("SELECT m.* FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='depense' AND m.status IN(".CASH_OUT_DONE.") AND m.number IS NULL".($ag?" AND $ca=?":''),$ap)->fetchAll())];
  if(has_cash_exit()) $c[]=['Décaissements supérieurs au montant autorisé','Le décaissé ne dépasse jamais l’autorisé.',array_map(fn($x)=>[$x['disbursed_at'],$x['number'],'Autorisé '.fcfa($x['amount_authorized']).', décaissé '.fcfa($x['amount_disbursed']),"cash_exit&id={$x['id']}"],
    q("SELECT m.* FROM cash_movements m WHERE m.kind='depense' AND m.amount_disbursed>COALESCE(m.amount_authorized,m.amount)".($ag?' AND m.agency_id=?':''),$ap)->fetchAll())];
  if(has_refunds()) $c[]=['Remboursements supérieurs à l’encaissement d’origine','Un remboursement ne dépasse jamais le montant encaissé.',array_map(fn($x)=>[$x['created_at'],$x['receipt_no'],'Encaissé '.fcfa($x['amount']).', remboursé '.fcfa($x['rf']),"receipt&id={$x['id']}"],
    q("SELECT x.*,r.rf FROM payments x JOIN (SELECT payment_id,SUM(amount) rf FROM refunds WHERE status='Remboursé' GROUP BY payment_id) r ON r.payment_id=x.id WHERE r.rf>x.amount$aw",$ap)->fetchAll())];
  return $c;
}

/* ---- Motifs de dépenses : même stockage (paramètre expense.categories), l'historique garde le libellé d'origine ---- */
function exp_cats_save(array $cats): void {
  q('INSERT INTO settings(k,v,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v),updated_by=VALUES(updated_by)',['expense.categories',implode(',',$cats),uid()]);
}
/** Motifs utilisés dans l'historique, avec nombre et montant ; inclut les motifs désactivés. */
function exp_cats_usage(): array {
  return q("SELECT category,COUNT(*) n,COALESCE(SUM(CASE WHEN status IN(".CASH_OUT_DONE.") THEN ".cash_out_amount('cash_movements')." END),0) t FROM cash_movements WHERE kind='depense' AND category IS NOT NULL GROUP BY category")->fetchAll(PDO::FETCH_UNIQUE);
}
/** Sous-navigation de l'espace financier, filtrée par permissions. */
function fin_nav(): array {
  $v=can('finance.view');
  return array_filter(['finance'=>['Tableau de bord',$v],'finance_revenue'=>['Recettes',$v],'finance_flows'=>['Mouvements',$v],'finance_receivables'=>['Créances',$v],
    'finance_expenses'=>['Dépenses',$v],'cash'=>['Caisses',can('cash.supervise')],'receipts'=>['Reçus',has_receipts()&&($v||can('cash.supervise'))],'cash_vouchers'=>['Bons de sortie de caisse',can('cash_exit.view')||can('cash.supervise')],
    'refunds'=>['Remboursements',can('refund.request')||can('refund.approve')||can('refund.disburse')||$v],'finance_reports'=>['Rapports',$v],'finance_controls'=>['Contrôles',$v],
    'finance_settings'=>['Motifs et paramètres',can('finance.settings')]],fn($x)=>$x[1]);
}
