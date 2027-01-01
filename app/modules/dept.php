<?php
/* Espace « Mon département » (migration 025) : supervision limitée au département de l'utilisateur, dans son agence.
   Lecture : équipe, tâches (étapes de production de l'atelier), incidents (signalements), demandes de sortie et demandes clients du département, rapports.
   Écriture : seulement la priorité des bons de l'atelier ici ; affectations, avancement, signalements et validations passent par les modules production
   et demandes de sortie (mêmes contrôles, mêmes journaux). Jamais de montants. */
need('dept.supervise');
if(!module_on('production') || !has_operator()){ audit('access.denied',"$r [module production]"); http_response_code(403); exit('Accès refusé'); }
$dep=dept_mine();
$tabs=['apercu'=>'Vue d’ensemble','equipe'=>'Équipe','taches'=>'Tâches','incidents'=>'Incidents','validations'=>'Validations','demandes'=>'Demandes','rapports'=>'Rapports'];
$tab=isset($tabs[get('tab')])?get('tab'):'apercu';
if(!$dep){ view('dept',['title'=>'Mon département','dep'=>0,'tabs'=>$tabs,'tab'=>$tab]); return; }
[$pw,$pp]=dept_scope_sql('p');
$act="'".implode("','",PROD_ACTIVE)."'";

/* Gestion des priorités des bons de l'atelier (seule écriture propre à l'espace) */
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(post('action')==='priority'){
    $pr=q("SELECT p.id,p.number,p.priority,p.status FROM productions p WHERE p.id=?$pw",[(int)post('id'),...$pp])->fetch();
    if(!$pr){ audit('access.denied','dept.priority #'.(int)post('id')); http_response_code(403); exit('Accès refusé'); }
    $np=(int)post('priority');
    if(!isset(PRIORITIES[$np]) || !in_array($pr['status'],PROD_ACTIVE,true)) flash('Priorité invalide, ou bon déjà remis ou clos.');
    elseif($np===(int)$pr['priority']) flash('Aucune modification.');
    else {
      $db->beginTransaction();
      try{
        q('UPDATE productions SET priority=? WHERE id=? AND priority=?',[$np,$pr['id'],$pr['priority']]);
        $txt='Priorité : '.(PRIORITIES[$pr['priority']]??$pr['priority']).' → '.PRIORITIES[$np];
        prod_event((int)$pr['id'],'modification',"$txt (responsable de département)"); audit('dept.priority',"{$pr['number']} : $txt");
        $db->commit(); flash('Priorité mise à jour.');
      } catch(PDOException $e){ if($db->inTransaction()) $db->rollBack(); error_log('dept.priority: '.$e->getMessage()); flash('Enregistrement impossible : réessayez.'); }
    }
  } else flash('Action inconnue.');
  go('dept&tab=taches');
}

$dname=(string)q('SELECT name FROM departments WHERE id=?',[$dep])->fetchColumn();
$today=(string)q('SELECT CURDATE()')->fetchColumn();
$members=dept_members($dep); $workers=dept_members($dep,'production.work');
$roles=$members?q('SELECT u.id,r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id IN('.qmarks(array_keys($members)).')',array_keys($members))->fetchAll(PDO::FETCH_KEY_PAIR):[];
[$mw,$mp]=dept_scope_sql('m'); [$rw,$rp]=dept_scope_sql('r');
$data=['title'=>"Mon département – $dname",'dep'=>$dep,'dname'=>$dname,'tabs'=>$tabs,'tab'=>$tab,'today'=>$today,'members'=>$members,'workers'=>$workers,'roles'=>$roles];

/* Indicateurs (toujours calculés : bandeau de l'espace) */
$n=fn(string $sql,array $p)=>(int)q($sql,$p)->fetchColumn();
$data['kpi']=[
  'prods'=>$n("SELECT COUNT(*) FROM productions p WHERE p.status IN($act)$pw",$pp),
  'late'=>$n('SELECT COUNT(*) FROM productions p WHERE '.prod_late_sql().$pw,$pp),
  'open'=>$n("SELECT COUNT(*) FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.status<>'Terminée' AND p.status IN($act)$pw",$pp),
  'free'=>$n("SELECT COUNT(*) FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.status<>'Terminée' AND s.operator_id IS NULL AND p.status IN($act)$pw",$pp),
  'incidents'=>$n("SELECT COUNT(*) FROM task_reports t JOIN productions p ON p.id=t.production_id WHERE t.status='Ouvert'$pw",$pp),
  'valid'=>has_stock_requests()?$n("SELECT COUNT(*) FROM material_requests m WHERE m.status='Demandée'$mw",$mp):0,
  'requests'=>$n('SELECT COUNT(*) FROM requests r WHERE r.status IN('.qmarks(REQ_OPEN).")$rw",[...REQ_OPEN,...$rp]),
];

$stepSql="SELECT s.*,u.name operator,p.id pid,p.number,p.status pst,p.priority,p.due_date,".prod_late_sql()." late,c.name customer
  FROM production_steps s JOIN productions p ON p.id=s.production_id JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id LEFT JOIN users u ON u.id=s.operator_id
  WHERE p.status IN($act)$pw";
$order=" ORDER BY s.status='Terminée',p.priority DESC,p.due_date IS NULL,p.due_date,p.id,s.position";
switch($tab){
  case 'apercu':
    $data['lateProds']=q("SELECT p.id,p.number,p.due_date,p.priority,p.status,c.name customer FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id WHERE ".prod_late_sql().$pw.' ORDER BY p.due_date LIMIT 5',$pp)->fetchAll();
    $data['freeSteps']=q("$stepSql AND s.status<>'Terminée' AND s.operator_id IS NULL$order LIMIT 5",$pp)->fetchAll();
    $data['openReports']=q("SELECT t.*,u.name author,s.name step,p.id pid,p.number FROM task_reports t JOIN productions p ON p.id=t.production_id JOIN users u ON u.id=t.user_id JOIN production_steps s ON s.id=t.step_id WHERE t.status='Ouvert'$pw ORDER BY t.id DESC LIMIT 5",$pp)->fetchAll();
    break;
  case 'equipe':
    $load=[]; foreach(q("SELECT s.operator_id uid,SUM(s.status IN('À faire','Acceptée')) todo,SUM(s.status='En cours') doing,SUM(s.status='Terminée' AND s.finished_at>=CURDATE()-INTERVAL 30 DAY) done30
      FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.operator_id IS NOT NULL AND (p.status IN($act) OR s.status='Terminée')$pw GROUP BY s.operator_id",$pp) as $x) $load[(int)$x['uid']]=$x;
    $rep=q("SELECT t.user_id,COUNT(*) FROM task_reports t JOIN productions p ON p.id=t.production_id WHERE t.status='Ouvert'$pw GROUP BY t.user_id",$pp)->fetchAll(PDO::FETCH_KEY_PAIR);
    $data['load']=$load; $data['rep']=$rep;
    break;
  case 'taches':
    $f=''; $fp=[]; $who=get('member'); $st=get('st');
    if($who==='none') $f.=' AND s.operator_id IS NULL'; elseif(isset($members[(int)$who])){ $f.=' AND s.operator_id=?'; $fp[]=(int)$who; } else $who='';
    if($st==='done') $f.=" AND s.status='Terminée'"; elseif($st!=='all'){ $st=''; $f.=" AND s.status<>'Terminée'"; }
    $data['steps']=q("$stepSql$f$order LIMIT 301",[...$pp,...$fp])->fetchAll(); $data['who']=$who; $data['st']=$st;
    $data['prods']=q("SELECT p.id,p.number,p.priority,p.due_date,p.status,c.name customer,".prod_late_sql()." late FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id WHERE p.status IN($act)$pw ORDER BY p.priority DESC,p.due_date IS NULL,p.due_date,p.id LIMIT 100",$pp)->fetchAll();
    break;
  case 'incidents':
    $data['reports']=q("SELECT t.*,u.name author,s.name step,p.id pid,p.number,h.name handler FROM task_reports t JOIN productions p ON p.id=t.production_id JOIN users u ON u.id=t.user_id JOIN production_steps s ON s.id=t.step_id LEFT JOIN users h ON h.id=t.handled_by WHERE 1=1$pw ORDER BY t.status='Ouvert' DESC,t.id DESC LIMIT 200",$pp)->fetchAll();
    break;
  case 'validations':
    $data['mreqs']=has_stock_requests()?q("SELECT m.id,m.number,m.status,m.beneficiary,m.reason,m.created_at,m.user_id,u.name requester,(SELECT GROUP_CONCAT(CONCAT(x.code,' ',i.qty+0,' ',x.unit) SEPARATOR ', ') FROM material_request_items i JOIN materials x ON x.id=i.material_id WHERE i.request_id=m.id) items
      FROM material_requests m JOIN users u ON u.id=m.user_id WHERE 1=1$mw ORDER BY m.status='Demandée' DESC,m.id DESC LIMIT 100",$mp)->fetchAll():[];
    $data['history']=q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l JOIN users u ON u.id=l.user_id WHERE l.user_id=? AND l.action IN('stock_exit.validate','stock_exit.refuse','production.step','production.report_close','production.assign','dept.priority') ORDER BY l.id DESC LIMIT 30",[uid()])->fetchAll();
    break;
  case 'demandes':
    $data['reqs']=q('SELECT r.id,r.subject,r.status,r.created_at,'.(has_request_fiche()?'r.due_date':'NULL').' due,c.name customer,u.name assignee FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN users u ON u.id=r.assigned_to WHERE 1=1'.$rw.' ORDER BY r.status IN('.qmarks(REQ_OPEN).') DESC,r.id DESC LIMIT 100',[...$rp,...REQ_OPEN])->fetchAll();
    break;
  case 'rapports':
    $from=preg_match('/^\d{4}-\d{2}-\d{2}$/',get('from'))&&strtotime(get('from'))?get('from'):date('Y-m-d',strtotime('-29 days'));
    $to=preg_match('/^\d{4}-\d{2}-\d{2}$/',get('to'))&&strtotime(get('to'))?get('to'):date('Y-m-d');
    if($from>$to) [$from,$to]=[$to,$from];
    $per=[]; foreach(q("SELECT s.operator_id uid,COUNT(*) done,ROUND(AVG(TIMESTAMPDIFF(MINUTE,s.started_at,s.finished_at))/60,1) avg_h,SUM(p.due_date IS NOT NULL AND DATE(s.finished_at)>p.due_date) late
      FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.status='Terminée' AND s.operator_id IS NOT NULL AND s.finished_at>=? AND s.finished_at<?+INTERVAL 1 DAY$pw GROUP BY s.operator_id",[$from,$to,...$pp]) as $x) $per[(int)$x['uid']]=$x;
    $inc=q("SELECT t.user_id,COUNT(*) FROM task_reports t JOIN productions p ON p.id=t.production_id WHERE t.created_at>=? AND t.created_at<?+INTERVAL 1 DAY$pw GROUP BY t.user_id",[$from,$to,...$pp])->fetchAll(PDO::FETCH_KEY_PAIR);
    $rows=[]; foreach($members+array_fill_keys(array_keys($per),null) as $id=>$name){ $x=$per[$id]??null;
      $rows[]=['name'=>$name??(string)q('SELECT name FROM users WHERE id=?',[$id])->fetchColumn(),'member'=>isset($members[$id]),'done'=>(int)($x['done']??0),'avg'=>$x['avg_h']??null,'late'=>(int)($x['late']??0),'inc'=>(int)($inc[$id]??0)]; }
    $tot=['done'=>array_sum(array_column($rows,'done')),'late'=>array_sum(array_column($rows,'late')),'inc'=>array_sum(array_column($rows,'inc'))];
    if(get('format')==='csv'){
      audit('dept.report.export',"$dname du $from au $to");
      export_csv("Rapport de performance – $dname",[['title'=>"Du ".date('d/m/Y',strtotime($from))." au ".date('d/m/Y',strtotime($to)),'head'=>['Membre','Étapes terminées','Durée moyenne (h)','Terminées après l’échéance','Signalements'],
        'rows'=>array_map(fn($x)=>[$x['name'].($x['member']?'':' (hors équipe)'),$x['done'],$x['avg']??'',$x['late'],$x['inc']],$rows)]],'rapport-departement-'.$from.'-'.$to);
    }
    $data+=['rows'=>$rows,'tot'=>$tot,'from'=>$from,'to'=>$to];
    break;
}
view('dept',$data);
