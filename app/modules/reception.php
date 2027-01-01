<?php
/* Accueil : routes reception (tableau de bord agent + file), ticket, deliveries, reception_report. */
$me=user(); $ag=(int)$me['agency_id'];

/** Rapport journalier d'accueil (format commun HTML / Excel / PDF). */
function reception_sections(string $day,int $ag): array {
  $p=[$ag,$day]; $wait='TIMESTAMPDIFF(MINUTE,v.created_at,COALESCE(v.called_at,v.done_at))';
  return [
   'synthese'=>['title'=>'Synthèse de la journée','head'=>['Indicateur','Valeur'],'money'=>[],'rows'=>array_map(null,['Visiteurs enregistrés','Visiteurs servis','Absents','Encore en attente','Attente moyenne (min)','Demandes créées','Retraits et livraisons'],
     array_values(q("SELECT COUNT(*),COALESCE(SUM(status='Servi'),0),COALESCE(SUM(status='Absent'),0),COALESCE(SUM(status IN('En attente','Appelé')),0),COALESCE(ROUND(AVG($wait)),0) FROM visits v WHERE v.agency_id=? AND v.day=?",$p)->fetch(PDO::FETCH_NUM)+[5=>(int)q('SELECT COUNT(*) FROM requests WHERE agency_id=? AND DATE(created_at)=?',$p)->fetchColumn(),6=>(int)q("SELECT COUNT(*) FROM quotes WHERE agency_id=? AND DATE(delivered_at)=?",$p)->fetchColumn()]))],
   'departements'=>['title'=>'Orientation par département','head'=>['Département','Visiteurs','Servis','Attente moyenne (min)'],'money'=>[],
     'rows'=>q("SELECT COALESCE(d.name,'Non orienté'),COUNT(*),SUM(v.status='Servi'),COALESCE(ROUND(AVG($wait)),0) FROM visits v LEFT JOIN departments d ON d.id=v.department_id WHERE v.agency_id=? AND v.day=? GROUP BY d.name ORDER BY 2 DESC",$p)->fetchAll(PDO::FETCH_NUM)],
   'agents'=>['title'=>'Activité des agents','head'=>['Agent','Visiteurs enregistrés','Visiteurs pris en charge','Demandes créées','Demandes ouvertes affectées'],'money'=>[],
     'rows'=>q("SELECT u.name,(SELECT COUNT(*) FROM visits v WHERE v.created_by=u.id AND v.day=?),(SELECT COUNT(*) FROM visits v WHERE v.handled_by=u.id AND v.day=?),(SELECT COUNT(*) FROM requests r WHERE r.created_by=u.id AND DATE(r.created_at)=?),
       (SELECT COUNT(*) FROM requests r WHERE r.assigned_to=u.id AND r.status IN(".qmarks(REQ_OPEN)."))
       FROM users u WHERE u.active=1 AND u.agency_id=? AND u.id IN(SELECT rp_u.id FROM users rp_u JOIN role_permissions rp ON ".role_of_user_sql('rp','rp_u')." JOIN permissions pm ON pm.id=rp.permission_id WHERE pm.code IN('reception.queue','requests.handle')) ORDER BY u.name",[$day,$day,$day,...REQ_OPEN,$ag])->fetchAll(PDO::FETCH_NUM)],
   'visites'=>['title'=>'Détail des visites','head'=>['N°','Arrivée','Visiteur','Motif','Département','Statut','Agent'],'money'=>[],
     'rows'=>q("SELECT v.ticket_no,TIME(v.created_at),v.visitor_name,v.purpose,COALESCE(d.name,'—'),v.status,COALESCE(h.name,'—') FROM visits v LEFT JOIN departments d ON d.id=v.department_id LEFT JOIN users h ON h.id=v.handled_by WHERE v.agency_id=? AND v.day=? ORDER BY v.ticket_no",$p)->fetchAll(PDO::FETCH_NUM)],
  ];
}

if($r==='reception_report'){
  need('reception.supervise');
  $day=preg_match('/^\d{4}-\d{2}-\d{2}$/',get('day'))?get('day'):date('Y-m-d');
  $agency=scope_all()&&(int)get('agency')?(int)get('agency'):$ag;
  $sections=reception_sections($day,$agency); $title="Rapport d’accueil du $day";
  if(in_array(get('format'),['xlsx','pdf'],true)){ audit('report.export',"accueil $day ".get('format')); get('format')==='xlsx'?export_xlsx($title,$sections,"accueil-$day"):export_pdf($title,$sections,"accueil-$day"); }
  view('report',['title'=>$title,'sections'=>$sections,'route'=>'reception_report','filters'=>['day'=>$day],'agencies'=>scope_all()?q('SELECT id,name FROM agencies ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR):[],'canExport'=>true]);
  return;
}
if($r==='deliveries'){
  need('orders.deliver','tracking.view');
  [$w,$p]=in_scope('q.agency_id');
  view('deliveries',['amounts'=>see_amounts(),
    'ready'=>q("SELECT q.*,c.name customer,c.phone,(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.quote_id=q.id AND p.status='Validé') paid FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status='Prête'$w ORDER BY q.id",$p)->fetchAll(),
    'done'=>q("SELECT q.*,c.name customer".(has_deliveries()?',(SELECT MAX(id) FROM deliveries d WHERE d.quote_id=q.id) did':'')." FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.delivered_at>NOW()-INTERVAL 7 DAY$w ORDER BY q.delivered_at DESC",$p)->fetchAll()]);
  return;
}
need('reception.queue','reception.supervise');
if($r==='ticket'){
  $v=q('SELECT v.*,d.name dept,a.name activity,ag.name agency FROM visits v LEFT JOIN departments d ON d.id=v.department_id LEFT JOIN activities a ON a.id=v.activity_id JOIN agencies ag ON ag.id=v.agency_id WHERE v.id=?'.(scope_all()?'':' AND v.agency_id='.$ag),[(int)get('id')])->fetch();
  if(!$v){ http_response_code(404); exit('Ticket introuvable'); }
  $ahead=(int)q("SELECT COUNT(*) FROM visits WHERE agency_id=? AND day=? AND status='En attente' AND ticket_no<? AND (department_id<=>?)",[$v['agency_id'],$v['day'],$v['ticket_no'],$v['department_id']])->fetchColumn();
  view('ticket',['v'=>$v,'ahead'=>$ahead,'company'=>q('SELECT name FROM companies WHERE id=1')->fetchColumn()]);
  return;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action');
  if($a==='visit'){
    need('reception.queue');
    $cid=(int)post('customer_id'); $c=$cid?customer_load($cid):null;
    if($c && !person_name_ok($c['name']) && person_name_ok(post('visitor_name'))){ customer_fill_name($cid,post('visitor_name')); $c=customer_load($cid); }
    $name=$c['name']??post('visitor_name'); $phone=$c['phone']??post('phone');
    $act=(int)post('activity_id'); $dep=(int)post('department_id');
    if($name===''||post('purpose')===''||(!$c&&!person_name_ok($name))){ flash($name!==''&&post('purpose')!==''?PERSON_NAME_MSG:'Nom du visiteur et motif de visite obligatoires.'); go('reception_visit'.($cid?"&customer=$cid":'')); }
    if($act && !isset(active_options('activities')[$act])) $act=0;
    if($dep && !isset(active_options('departments')[$dep])) $dep=0;
    $db->beginTransaction();
    try{
      if(!$c && post('save_customer')==='1' && can('crm.create')){
        $cid=customer_create($name,$phone,'','prospect',(int)post('person_id'));   // fiche existante réutilisée si le numéro est connu dans l'agence
      }
      $rid=null;
      if($cid && post('make_request')==='1' && can('requests.create')){
        q('INSERT INTO requests(agency_id,customer_id,activity_id,department_id,subject,channel,created_by) VALUES(?,?,?,?,?,\'accueil\',?)',[$ag,$cid,$act?:null,$dep?:null,mb_substr(post('purpose'),0,160),uid()]);
        $rid=(int)$db->lastInsertId(); audit('request.create',"#$rid ".post('purpose'));
        request_notify_new($rid);   // dans la transaction : demande et notifications enregistrées ensemble
      }
      $no=(int)q('SELECT COALESCE(MAX(ticket_no),0)+1 FROM visits WHERE agency_id=? AND day=CURDATE() FOR UPDATE',[$ag])->fetchColumn();
      q('INSERT INTO visits(agency_id,day,ticket_no,visitor_name,phone,customer_id,purpose,activity_id,department_id,request_id,created_by) VALUES(?,CURDATE(),?,?,?,?,?,?,?,?,?)',[$ag,$no,$name,(has_persons()&&($pn=phone_normalize($phone)))?phone_display($pn):($phone?:null),$cid?:null,mb_substr(post('purpose'),0,160),$act?:null,$dep?:null,$rid,uid()]);
      $vid=(int)$db->lastInsertId();
      $db->commit();
    } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); go('reception_visit'.($cid?"&customer=$cid":'')); }
    catch(PDOException $x){ $db->rollBack(); error_log('visit.create: '.$x->getMessage()); flash('Échec de l’enregistrement, réessayez.'); go('reception_visit'); }
    audit('visit.create',"ticket $no #$vid $name");
    if($cid) interaction($cid,'visite','Visite (ticket '.$no.') : '.post('purpose'),$rid);
    flash("Ticket n° $no attribué".($rid?", demande #$rid créée":'').'.'); go("ticket&id=$vid");
  }
  $v=q('SELECT * FROM visits WHERE id=?'.(scope_all()?'':' AND agency_id='.$ag),[(int)post('id')])->fetch();
  if(!$v){ flash('Ticket introuvable.'); go('reception'); }
  $to=['call'=>['Appelé',['En attente','Absent']],'serve'=>['Servi',['En attente','Appelé']],'absent'=>['Absent',['En attente','Appelé']]];
  if(isset($to[$a])){
    need('reception.queue');
    [$st,$from]=$to[$a];
    if(!in_array($v['status'],$from,true)) flash('Action impossible dans l’état actuel du ticket.');
    else { q('UPDATE visits SET status=?,handled_by=COALESCE(handled_by,?),called_at=COALESCE(called_at,IF(?=\'Appelé\',NOW(),NULL)),done_at=IF(? IN(\'Servi\',\'Absent\'),NOW(),done_at) WHERE id=?',[$st,uid(),$st,$st,$v['id']]); audit('visit.status',"ticket {$v['ticket_no']} #{$v['id']} → $st"); }
  } elseif($a==='handover'){
    need('reception.supervise');
    $u=(int)post('user_id');
    if(!isset(users_with('reception.queue',(int)$v['agency_id'])[$u])) flash('Agent invalide.');
    else { q('UPDATE visits SET handled_by=? WHERE id=?',[$u,$v['id']]); audit('visit.assign',"ticket {$v['ticket_no']} #{$v['id']} → #$u"); notify([$u],"Visiteur ticket n° {$v['ticket_no']} ({$v['visitor_name']}) vous est confié",'reception'); flash('Visiteur confié à l’agent.'); }
  }
  go('reception'.(get('dept')!==''?'&dept='.(int)get('dept'):''));
}

/* Page dédiée à l'enregistrement d'un visiteur (le traitement est l'action « visit » ci-dessus) : formulaire et repères de la file du jour. */
if($r==='reception_visit'){
  need('reception.queue');
  view('reception_visit',['title'=>'Enregistrer un visiteur','cust'=>(int)get('customer')?customer_load((int)get('customer')):null,
    'acts'=>active_options('activities'),'depts'=>active_options('departments'),
    'next'=>(int)q('SELECT COALESCE(MAX(ticket_no),0)+1 FROM visits WHERE agency_id=? AND day=CURDATE()',[$ag])->fetchColumn(),
    'stats'=>q("SELECT SUM(status='En attente') waiting,SUM(status='Appelé') called,COALESCE(ROUND(AVG(CASE WHEN called_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE,created_at,called_at) END)),0) wait FROM visits WHERE agency_id=? AND day=CURDATE()",[$ag])->fetch()]);
  return;
}

$dept=(int)get('dept');
$queue=q("SELECT v.*,d.name dept,h.name agent,TIMESTAMPDIFF(MINUTE,v.created_at,NOW()) waited FROM visits v LEFT JOIN departments d ON d.id=v.department_id LEFT JOIN users h ON h.id=v.handled_by WHERE v.agency_id=? AND v.day=CURDATE()".($dept?' AND v.department_id=?':'')." ORDER BY FIELD(v.status,'Appelé','En attente','Servi','Absent'),v.ticket_no",$dept?[$ag,$dept]:[$ag])->fetchAll();
$sup=can('reception.supervise');
/* Bons depuis l’accueil (étape 5) : initier ou suivre chaque bon selon les permissions RBAC – aucune action fictive. */
$prodOn=module_on('production')&&has_production(); $bonsAcc=array_values(array_filter([
  [$prodOn&&has_request_fiche()&&module_on('crm')&&can('requests.create'),'Bon de production','Initier (fiche client)','bp_new'],
  [$prodOn&&(can('production.view')||can('production.manage')),'Bon de production','Suivre','productions'],
  [$prodOn&&has_stock_requests()&&can('stock_exit.create'),'Bon de sortie','Initier une demande','stock_exits&amp;new=1#new'],
  [$prodOn&&has_stock_requests()&&(can('stock_exit.view')||can('stock_exit.create')),'Bon de sortie','Suivre','stock_exits'],
  [module_on('quotes')&&has_deliveries()&&(can('delivery.view')||can('delivery.create')),'Bon de livraison','Suivre et imprimer','delivery_notes'],
  [module_on('pos')&&has_cash_exit()&&can('cash_exit.create'),'Bon de sortie de caisse','Initier une demande','cash_vouchers&amp;new=1#new'],
  [module_on('pos')&&has_cash_exit()&&(can('cash_exit.create')||can('cash_exit.view')),'Bon de sortie de caisse','Suivre','cash_vouchers']],fn($x)=>$x[0]));
view('reception',['bonsAcc'=>$bonsAcc,'queue'=>$queue,'dept'=>$dept,'sup'=>$sup,
  'acts'=>active_options('activities'),'depts'=>active_options('departments'),'agents'=>$sup?users_with('reception.queue',$ag):[],
  'mine'=>q("SELECT COUNT(*) visits,SUM(status='Servi') served FROM visits WHERE created_by=? AND day=CURDATE()",[uid()])->fetch(),
  'supervision'=>$sup?reception_sections(date('Y-m-d'),$ag)['agents']:null,
  'stats'=>q("SELECT COUNT(*) n,SUM(status='En attente') waiting,SUM(status='Servi') served,COALESCE(ROUND(AVG(CASE WHEN called_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE,created_at,called_at) END)),0) wait FROM visits WHERE agency_id=? AND day=CURDATE()",[$ag])->fetch(),
  'openReq'=>$sup?(int)q("SELECT COUNT(*) FROM requests WHERE agency_id=? AND status='Nouvelle'",[$ag])->fetchColumn():0,
  'ready'=>can('orders.deliver')||can('tracking.view')?(int)q("SELECT COUNT(*) FROM quotes WHERE agency_id=? AND status='Prête'",[$ag])->fetchColumn():0]);
