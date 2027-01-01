<?php
/* Espaces de pilotage : direction (DG), commercial (responsable commercial), reports, cash (supervision caisses), history (historique personnel). */
$me=user();
if($r==='history'){ // ses propres opérations uniquement ; masqué pour l'agent d'accueil
  if(!can_view_history()) need('reception.supervise','audit.view');
  $page=max(1,(int)get('page')); $per=50;
  $total=(int)q('SELECT COUNT(*) FROM audit_log WHERE user_id=?',[uid()])->fetchColumn();
  view('history',['rows'=>q("SELECT * FROM audit_log WHERE user_id=? ORDER BY id DESC LIMIT $per OFFSET ".(($page-1)*$per),[uid()])->fetchAll(),'page'=>$page,'pages'=>max(1,(int)ceil($total/$per))]);
  return;
}
$ag=rep_agency(); $agencies=scope_all()?q('SELECT id,name FROM agencies ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR):[];

if($r==='reports'){
  need('reports.view');
  $P=rep_period(); $want=array_values(array_intersect(array_keys(REPORT_SECTIONS),(array)($_GET['sec']??array_keys(REPORT_SECTIONS))));
  if(!can('cash.supervise')&&!is_super()) $want=array_values(array_diff($want,['caisses'])); // détail des caissiers réservé à la supervision des caisses
  $sections=rep_sections($P,$ag,$want?:['synthese']);
  $title='Rapport d’activité du '.$P['from'].' au '.$P['to'].($ag?' – '.($agencies[$ag]??$me['agency']):' – toutes agences');
  if(in_array(get('format'),['xlsx','pdf'],true)){
    need('reports.export'); audit('report.export',get('format')." {$P['from']}→{$P['to']} agence ".($ag?:'toutes').' : '.implode(',',array_keys($sections)));
    get('format')==='xlsx'?export_xlsx($title,$sections,"bms-rapport-{$P['from']}-{$P['to']}"):export_pdf($title,$sections,"bms-rapport-{$P['from']}-{$P['to']}");
  }
  $extra='<fieldset class="perm-group grow"><legend>Sections</legend>'; foreach(REPORT_SECTIONS as $k=>$l) $extra.='<label class="check"><input type="checkbox" name="sec[]" value="'.$k.'"'.(in_array($k,$want,true)?' checked':'').'> '.e($l).'</label>'; $extra.='</fieldset>';
  view('report',['title'=>$title,'sections'=>$sections,'route'=>'reports','filters'=>['from'=>$P['from'],'to'=>$P['to'],'sec'=>$want],'agencies'=>$agencies,'canExport'=>can('reports.export'),'extraForm'=>$extra]);
  return;
}
if($r==='cash'){
  need('cash.supervise');
  $P=rep_period(); [$w,$p]=rep_w('s',$P['from'],$P['to'],$ag);
  if((int)get('user')){ $w.=' AND s.user_id=?'; $p[]=(int)get('user'); }
  if(in_array(get('method'),pay_methods(),true)){ $w.=' AND s.method=?'; $p[]=get('method'); }
  if(get('channel')==='pos') $w.=' AND s.sale_id IS NOT NULL'; elseif(get('channel')==='quote') $w.=' AND s.quote_id IS NOT NULL';
  if(in_array(get('status'),['Validé','Annulé'],true)){ $w.=' AND s.status=?'; $p[]=get('status'); }
  $sw=$ag?' AND s.agency_id=?':''; $sp=$ag?[$ag]:[];
  view('cash',['P'=>$P,'agencies'=>$agencies,'cashiers'=>q('SELECT DISTINCT u.id,u.name FROM payments s JOIN users u ON u.id=s.user_id ORDER BY u.name')->fetchAll(PDO::FETCH_KEY_PAIR),
    'totals'=>q("SELECT u.name,s.method,COUNT(*) n,SUM(s.amount) t FROM payments s JOIN users u ON u.id=s.user_id WHERE s.status='Validé'$w GROUP BY u.name,s.method ORDER BY u.name",$p)->fetchAll(),
    'sum'=>(int)q("SELECT COALESCE(SUM(s.amount),0) FROM payments s WHERE s.status='Validé'$w",$p)->fetchColumn(),
    'open'=>q("SELECT s.*,u.name cashier,a.name agency FROM cash_sessions s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE s.status='Ouverte'$sw ORDER BY s.opened_at",$sp)->fetchAll(),
    'closed'=>q("SELECT s.*,u.name cashier,a.name agency FROM cash_sessions s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE s.status='Clôturée' AND s.closed_at>=? AND s.closed_at<?+INTERVAL 1 DAY$sw ORDER BY s.closed_at DESC LIMIT 100",[$P['from'],$P['to'],...$sp])->fetchAll(),
    'pending'=>q("SELECT m.*,u.name requester,s.user_id owner FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id JOIN users u ON u.id=m.user_id WHERE m.status='Demandée' AND s.status='Ouverte'$sw ORDER BY m.id",$sp)->fetchAll(),
    'canApprove'=>can('cash.expense_approve'),
    'rows'=>q("SELECT s.*,u.name cashier,a.name agency,q.number,q.id qid,(SELECT GROUP_CONCAT(CONCAT(i.label,' × ',i.qty) SEPARATOR ', ') FROM sale_items i WHERE i.sale_id=s.sale_id) items FROM payments s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id LEFT JOIN quotes q ON q.id=s.quote_id WHERE 1=1$w ORDER BY s.id DESC LIMIT 300",$p)->fetchAll()]);
  return;
}
if($r==='commercial'){
  need('commercial.dashboard');
  $P=rep_period(); [$wq,$pq]=rep_w('q',$P['from'],$P['to'],$ag); $agw=$ag?' AND agency_id=?':''; $agp=$ag?[$ag]:[];
  view('commercial',['P'=>$P,'agencies'=>$agencies,'k'=>rep_kpis($P['from'],$P['to'],$ag),'kp'=>rep_kpis($P['pfrom'],$P['pto'],$ag),
    'pipeline'=>q('SELECT status,COUNT(*) n,COALESCE(SUM(estimate),0) est FROM requests WHERE status IN('.qmarks(REQ_OPEN).")$agw GROUP BY status",[...REQ_OPEN,...$agp])->fetchAll(PDO::FETCH_UNIQUE),
    'quotesBy'=>q("SELECT status,COUNT(*) n,COALESCE(SUM(total),0) v FROM quotes WHERE 1=1$agw GROUP BY status",$agp)->fetchAll(PDO::FETCH_UNIQUE),
    'toApprove'=>(int)q("SELECT COUNT(*) FROM quotes WHERE status='Brouillon' AND approved_by IS NULL AND (total>=? OR discount*100>subtotal*?)$agw",[quote_threshold(),quote_max_discount(),...$agp])->fetchColumn(),
    'prospects'=>(int)q("SELECT COUNT(*) FROM customers WHERE kind='prospect'$agw",$agp)->fetchColumn(),
    'unassigned'=>(int)q("SELECT COUNT(*) FROM requests WHERE status='Nouvelle'$agw",$agp)->fetchColumn(),
    'agentsPerf'=>rep_sections($P,$ag,['commerciaux'])['commerciaux'],
    'top'=>q("SELECT c.id,c.name,COUNT(*) n,SUM(q.total) v FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(q_accepted()).")$wq GROUP BY c.id,c.name ORDER BY v DESC LIMIT 10",[...q_accepted(),...$pq])->fetchAll(),
    'alerts'=>array_filter(rep_alerts($ag),fn($a)=>($a[0]!=='Anomalie'||can('services.manage'))&&($a[0]!=='Stock'||can('stock.view')))]);
  return;
}

/* ---------- Tableau de bord du Directeur général ---------- */
need('direction.dashboard');
$today=date('Y-m-d'); $mon=date('Y-m-d',strtotime('monday this week')); $m1=date('Y-m-01');
$ca=fn($f,$t)=>rep_kpis($f,$t,$ag)['ca'];
$day=['now'=>$ca($today,$today),'prev'=>$ca(date('Y-m-d',strtotime('-1 day')),date('Y-m-d',strtotime('-1 day')))];
$week=['now'=>$ca($mon,$today),'prev'=>$ca(date('Y-m-d',strtotime("$mon -7 day")),date('Y-m-d',strtotime("$today -7 day")))];
$month=['now'=>$ca($m1,$today),'prev'=>$ca(date('Y-m-01',strtotime('first day of last month')),date('Y-m-d',min(strtotime('last day of last month'),strtotime('-1 month'))))];
$agw=$ag?' AND agency_id=?':''; $agp=$ag?[$ag]:[];
[$w,$p]=rep_w('s',$m1,$today,$ag);
$alerts=rep_alerts($ag);
view('direction',['ag'=>$ag,'agencies'=>$agencies,'day'=>$day,'week'=>$week,'month'=>$month,'k'=>rep_kpis($m1,$today,$ag),
  'methods'=>q("SELECT s.method,IF(s.sale_id IS NULL,'quote','pos') channel,COUNT(*) n,SUM(s.total) t FROM ".ENC." s WHERE 1=1$w GROUP BY s.method,channel",$p)->fetchAll(),
  'cashOpen'=>(int)q("SELECT COUNT(*) FROM cash_sessions WHERE status='Ouverte'$agw",$agp)->fetchColumn(),
  'expected'=>array_sum(array_map(fn($id)=>session_totals((int)$id)['expected'],q("SELECT id FROM cash_sessions WHERE status='Ouverte'$agw",$agp)->fetchAll(PDO::FETCH_COLUMN))),
  'movPending'=>q("SELECT COUNT(*) n,COALESCE(SUM(m.amount),0) t FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.status='Demandée' AND s.status='Ouverte'".($ag?' AND s.agency_id=?':''),$agp)->fetch(),
  'diffs'=>q("SELECT COUNT(*) n,COALESCE(SUM(difference),0) t FROM cash_sessions WHERE status='Clôturée' AND difference<>0 AND closed_at>=?$agw",[$m1,...$agp])->fetch(),
  'receivables'=>rep_receivables($ag),
  'orders'=>(int)q('SELECT COUNT(*) FROM quotes WHERE status IN('.qmarks(Q_ORDERS).")$agw",[...Q_ORDERS,...$agp])->fetchColumn(),
  'ready'=>(int)q("SELECT COUNT(*) FROM quotes WHERE status='Prête'$agw",$agp)->fetchColumn(),
  'doneMonth'=>(int)q("SELECT COUNT(*) FROM quotes WHERE status IN('Livrée','Terminée') AND COALESCE(".(has_payments()?'delivered_at,':'')."created_at)>=?$agw",[$m1,...$agp])->fetchColumn(),
  'late'=>count(array_filter($alerts,fn($a)=>$a[0]==='Retard')),'mk'=>module_on('production')?machine_kpis($ag?:null):[],'lowStock'=>(int)q('SELECT COUNT(*) FROM materials WHERE active=1 AND min_stock>0 AND stock<=min_stock')->fetchColumn(),'alerts'=>$alerts,
  'depts'=>rep_sections(['from'=>$m1,'to'=>$today,'pfrom'=>$m1,'pto'=>$today],$ag,['departements'])['departements'],
  'validations'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.action IN('quote.approve','quote.status','payment.record','payment.cancel','sale.cancel','cash.difference','cash.movement_approve','service.price','quote.revise','quote.deliver_unpaid'))".($ag?' AND u.agency_id=?':'').' ORDER BY l.id DESC LIMIT 12',$agp)->fetchAll()]);
