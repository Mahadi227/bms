<?php
/* Machines et équipements (cahier des charges v2.0 §12) : routes machines (parc), machine (fiche, maintenances, pannes, compteurs),
   machine_sheet (fiche de maintenance imprimable). Une machine indisponible ne s'affecte à une étape qu'avec machines.override et un motif (module production). */
if(!module_on('production')||!has_machines()){ http_response_code(404); exit('Module indisponible'); }
$me=user(); $ag=(int)$me['agency_id'];
$deny=function(string $w): never { audit('access.denied',($GLOBALS['r']??'')." $w"); http_response_code(403); exit('Accès refusé'); };
[$aw,$ap]=in_scope('m.agency_id');
$load=fn(int $id)=>q("SELECT m.*,a.name agency,d.name dept,u.name creator FROM machines m JOIN agencies a ON a.id=m.agency_id LEFT JOIN departments d ON d.id=m.department_id JOIN users u ON u.id=m.created_by WHERE m.id=?$aw",[$id,...$ap])->fetch() ?: null;
$fields=function(): array|string {
  $f=['code'=>mb_strtoupper(mb_substr(post('code'),0,30)),'name'=>mb_substr(post('name'),0,120),'category'=>post('category')?:null,'brand'=>mb_substr(post('brand'),0,60)?:null,
    'model'=>mb_substr(post('model'),0,60)?:null,'serial_no'=>mb_substr(post('serial_no'),0,80)?:null,'acquired_on'=>preg_match('/^\d{4}-\d{2}-\d{2}$/',post('acquired_on'))?post('acquired_on'):null,
    'department_id'=>(int)post('department_id')?:null,'counter_unit'=>mb_substr(post('counter_unit'),0,20)?:null,
    'maintenance_days'=>(int)post('maintenance_days')>0?min(3650,(int)post('maintenance_days')):null,'notes'=>mb_substr(post('notes'),0,500)?:null];
  if($f['code']===''||$f['name']==='') return 'Code et désignation obligatoires.';
  if($f['category']!==null && !in_array($f['category'],machine_categories(),true)) return 'Catégorie inconnue (voir Paramètres).';
  if($f['department_id'] && !q('SELECT 1 FROM departments WHERE id=? AND active=1',[$f['department_id']])->fetchColumn()) return 'Atelier invalide.';
  return $f;
};
$depts=fn()=>q('SELECT id,name FROM departments WHERE active=1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);

/* ---------- Fiche de maintenance imprimable (FM) ---------- */
if($r==='machine_sheet'){
  need('machines.view','machines.maintain');
  $ev=q("SELECT e.*,u.name author,c.name closer FROM machine_events e JOIN users u ON u.id=e.user_id LEFT JOIN users c ON c.id=e.closed_by WHERE e.id=? AND e.number IS NOT NULL",[(int)get('id')])->fetch();
  $m=$ev?$load((int)$ev['machine_id']):null;
  if(!$ev||!$m){ http_response_code(404); exit('Fiche introuvable'); }
  audit('machine.sheet_print',$ev['number']);
  view('machine_sheet',['ev'=>$ev,'m'=>$m,'company'=>q('SELECT name FROM companies WHERE id=1')->fetchColumn()?:'Busy Multi Services']); return;
}

/* ---------- Fiche machine ---------- */
if($r==='machine'){
  $m=$load((int)(post('id')?:get('id')));
  /* Signalement de panne par un opérateur : uniquement sur une machine affectée à l'une de ses étapes en cours. */
  $mineOp=$m && (bool)q("SELECT 1 FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.machine_id=? AND s.operator_id=? AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_RUNNING)."')",[$m['id'],uid()])->fetchColumn();
  $view=can('machines.view')||can('machines.manage')||can('machines.maintain');
  if(!$m||(!$view && !($mineOp && can('machines.report')))){ http_response_code(404); exit('Machine introuvable'); }
  $mid=(int)$m['id']; $back=post('back')==='operator'?'operator':"machine&id=$mid";
  /* Alerte production : opérateurs des étapes ouvertes sur cette machine (espace opérateur) et responsables de production de l'agence (bons). */
  $stepOps=fn()=>array_map('intval',q("SELECT DISTINCT s.operator_id FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.machine_id=? AND s.operator_id IS NOT NULL AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_ACTIVE)."')",[$mid])->fetchAll(PDO::FETCH_COLUMN));
  $alertProd=function(string $msg,bool $ops,array $skip=[]) use($m,$stepOps): void {
    $mgr=array_values(array_diff(notify_perm('production.manage',(int)$m['agency_id']),$skip));
    if($ops){ $o=array_diff($stepOps(),$mgr,$skip); $work=users_with('production.work');
      notify(array_filter($o,fn($u)=>isset($work[$u])),$msg,'operator'); notify(array_filter($o,fn($u)=>!isset($work[$u])),$msg,null); }
    notify($mgr,$msg,'productions');
  };
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=post('action'); $reason=post('reason');
    switch($a){
      case 'edit':
        if(!can('machines.manage')) $deny("machine.edit {$m['code']}");
        $f=$fields(); if(is_string($f)){ flash($f); break; }
        $diff=[]; foreach($f as $k=>$v) if((string)$m[$k]!==(string)$v) $diff[]="$k : ".($m[$k]??'∅').' → '.($v??'∅');
        if(!$diff){ flash('Aucune modification.'); break; }
        try{ q('UPDATE machines SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($f))).' WHERE id=?',[...array_values($f),$mid]); }
        catch(PDOException){ flash('Ce code machine existe déjà.'); break; }
        if($f['maintenance_days'] && !$m['next_maintenance']) q('UPDATE machines SET next_maintenance=DATE_ADD(CURDATE(),INTERVAL ? DAY) WHERE id=?',[$f['maintenance_days'],$mid]);
        machine_event($mid,'modification',implode(' ; ',$diff)); audit('machine.edit',"{$m['code']} ".implode(' ; ',$diff)); flash('Machine mise à jour.'); break;
      case 'status':
        if(!can('machines.manage')&&!can('machines.maintain')) $deny("machine.status {$m['code']}");
        $to=post('status');
        if(!in_array($to,MACHINE_STATUSES,true)||$to===$m['status']) flash('État invalide ou inchangé.');
        elseif($reason==='') flash('Le motif du changement d’état est obligatoire.');
        elseif($to==='Disponible' && q("SELECT 1 FROM machine_events WHERE machine_id=? AND status='Ouverte'",[$mid])->fetchColumn()) flash('Une maintenance ou une panne est ouverte : clôturez-la pour remettre la machine en service.');
        else { q('UPDATE machines SET status=? WHERE id=?',[$to,$mid]); machine_event($mid,'etat',"{$m['status']} → $to : $reason"); audit('machine.status',"{$m['code']} : {$m['status']} → $to ($reason)");
          $alertProd("Machine {$m['code']} : {$m['status']} → $to (".mb_substr($reason,0,150).')',$to!=='Disponible');
          flash('État mis à jour.'); }
        break;
      case 'maintenance':
        if(!can('machines.maintain')) $deny("machine.maintenance {$m['code']}");
        $kind=post('kind')==='preventive'?'preventive':'corrective'; $cost=int_post('cost');
        if(post('description')==='') { flash('Décrivez l’intervention.'); break; }
        if($m['status']==='Hors service'){ flash('Machine hors service : remettez-la en état avant une maintenance.'); break; }
        $db->beginTransaction();
        $no=next_doc_number('FM','machine_events','number');
        $eid=machine_event($mid,$kind,post('description'),['number'=>$no,'cost'=>max(0,$cost),'provider'=>mb_substr(post('provider'),0,120)?:null,'status'=>'Ouverte']);
        q("UPDATE machines SET status='En maintenance' WHERE id=?",[$mid]);
        $db->commit();
        audit('machine.maintenance',"$no {$m['code']} ".MEVENT_KINDS[$kind]);
        $alertProd("Machine {$m['code']} {$m['name']} en maintenance ($no)".($stepOps()?' : étapes à réaffecter':''),true);
        flash("Maintenance ouverte : fiche $no. La machine est indisponible jusqu’à sa clôture."); break;
      case 'breakdown':
        if(!can('machines.maintain') && !(can('machines.report') && ($view||$mineOp))) $deny("machine.breakdown {$m['code']}");
        if(post('description')===''){ flash('Décrivez la panne.'); break; }
        if(in_array($m['status'],['En panne','Hors service'],true)){ flash('Cette machine est déjà signalée indisponible.'); break; }
        $db->beginTransaction();
        $no=next_doc_number('FM','machine_events','number');
        machine_event($mid,'panne',post('description'),['number'=>$no,'status'=>'Ouverte']);
        q("UPDATE machines SET status='En panne' WHERE id=?",[$mid]);
        $db->commit();
        audit('machine.breakdown',"$no {$m['code']} : ".post('description'));
        $maint=array_keys(users_with('machines.maintain',(int)$m['agency_id']));
        notify($maint,"Panne signalée sur {$m['code']} {$m['name']} ($no) : ".post('description'),"machine&id=$mid");
        $alertProd("Panne signalée sur {$m['code']} {$m['name']} ($no) : ".mb_substr(post('description'),0,150),true,$maint);
        flash("Panne signalée ($no). Les responsables de maintenance sont notifiés."); go($back);
      case 'close_event':
        if(!can('machines.maintain')) $deny("machine.close {$m['code']}");
        if(post('report')===''){ flash('Le compte rendu d’intervention est obligatoire.'); break; }
        $db->beginTransaction();
        $ev=q("SELECT * FROM machine_events WHERE id=? AND machine_id=? AND status='Ouverte' FOR UPDATE",[(int)post('event_id'),$mid])->fetch();
        if(!$ev){ $db->rollBack(); flash('Intervention introuvable ou déjà clôturée.'); break; }
        $cost=post('cost')===''?(int)$ev['cost']:max(0,int_post('cost'));
        q("UPDATE machine_events SET status='Clôturée',closed_by=?,closed_at=NOW(),cost=?,description=CONCAT(description,?) WHERE id=? AND status='Ouverte'",[uid(),$cost,mb_substr("\nCompte rendu : ".post('report'),0,400),$ev['id']]);
        $open=(int)q("SELECT COUNT(*) FROM machine_events WHERE machine_id=? AND status='Ouverte'",[$mid])->fetchColumn();
        if(!$open && $m['status']!=='Hors service') q("UPDATE machines SET status='Disponible' WHERE id=?",[$mid]);
        if($ev['kind']==='preventive' && $m['maintenance_days']) q('UPDATE machines SET next_maintenance=DATE_ADD(CURDATE(),INTERVAL ? DAY) WHERE id=?',[$m['maintenance_days'],$mid]);
        $db->commit();
        audit('machine.close',"{$ev['number']} {$m['code']} coût ".fcfa($cost));
        $msg="Intervention {$ev['number']} clôturée sur {$m['code']}".(!$open && $m['status']!=='Hors service'?' : machine de nouveau disponible':'');
        $rep=(int)$ev['user_id']; $repSees=false; foreach(['machines.view','machines.manage','machines.maintain'] as $pv) $repSees=$repSees||isset(users_with($pv)[$rep]);
        notify([$rep],$msg,$repSees?"machine&id=$mid":(isset(users_with('production.work')[$rep])?'operator':null));
        $alertProd($msg,false,[$rep]);
        flash('Intervention clôturée.'.($open?'':' Machine de nouveau disponible.')); break;
      case 'counter':
        if(!can('machines.maintain')) $deny("machine.counter {$m['code']}");
        $v=filter_var(post('value'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if($v===false||$v<(int)$m['counter']) { flash('Relevé invalide : il ne peut pas être inférieur au compteur actuel ('.$m['counter'].').'); break; }
        q('UPDATE machines SET counter=? WHERE id=?',[$v,$mid]); machine_event($mid,'compteur',"Relevé : {$m['counter']} → $v ".($m['counter_unit']??''),['counter'=>$v]);
        audit('machine.counter',"{$m['code']} {$m['counter']} → $v"); flash('Compteur relevé.'); break;
      case 'toggle':
        if(!can('machines.manage')) $deny("machine.toggle {$m['code']}");
        if($m['active'] && q("SELECT 1 FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.machine_id=? AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_ACTIVE)."')",[$mid])->fetchColumn()){ flash('Machine affectée à des étapes en cours : réaffectez-les avant de la retirer du parc.'); break; }
        if($reason===''){ flash('Motif obligatoire.'); break; }
        q('UPDATE machines SET active=1-active WHERE id=?',[$mid]); machine_event($mid,'etat',($m['active']?'Retirée du parc':'Réintégrée au parc')." : $reason");
        audit('machine.toggle',"{$m['code']} ".($m['active']?'retirée':'réintégrée')." ($reason)"); flash($m['active']?'Machine retirée du parc (historique conservé).':'Machine réintégrée.'); break;
      default: flash('Action inconnue.');
    }
    go($back);
  }
  if(!$view){ http_response_code(404); exit('Machine introuvable'); }
  view('machine',['m'=>$m,'depts'=>$depts(),'cats'=>machine_categories(),
    'events'=>q('SELECT e.*,u.name author,c.name closer,p.number pnum FROM machine_events e JOIN users u ON u.id=e.user_id LEFT JOIN users c ON c.id=e.closed_by LEFT JOIN productions p ON p.id=e.production_id WHERE e.machine_id=? ORDER BY e.id DESC LIMIT 200',[$mid])->fetchAll(),
    'usage'=>q('SELECT s.name step,s.status,s.started_at,s.finished_at,p.id pid,p.number,u.name operator FROM production_steps s JOIN productions p ON p.id=s.production_id LEFT JOIN users u ON u.id=s.operator_id WHERE s.machine_id=? ORDER BY s.id DESC LIMIT 100',[$mid])->fetchAll(),
    'costs'=>q("SELECT COALESCE(SUM(cost),0) total,COALESCE(SUM(IF(created_at>=DATE_FORMAT(CURDATE(),'%Y-01-01'),cost,0)),0) year FROM machine_events WHERE machine_id=?",[$mid])->fetch()]);
  return;
}

/* ---------- Parc machines ---------- */
need('machines.view','machines.manage','machines.maintain');
if($_SERVER['REQUEST_METHOD']==='POST' && post('action')==='create'){
  if(!can('machines.manage')) $deny('machine.create');
  $f=$fields(); if(is_string($f)){ flash($f); go('machines'); }
  $agency=scope_all() && (int)post('agency_id')?(int)post('agency_id'):$ag;
  if(!q('SELECT 1 FROM agencies WHERE id=?',[$agency])->fetchColumn()) $agency=$ag;
  try{ q('INSERT INTO machines('.implode(',',array_keys($f)).',agency_id,created_by,next_maintenance) VALUES('.implode(',',array_fill(0,count($f)+3,'?')).')',
      [...array_values($f),$agency,uid(),$f['maintenance_days']?date('Y-m-d',strtotime("+{$f['maintenance_days']} days")):null]); }
  catch(PDOException){ flash('Ce code machine existe déjà.'); go('machines'); }
  $id=(int)$db->lastInsertId(); machine_event($id,'etat','Machine enregistrée au parc'); audit('machine.create',"{$f['code']} {$f['name']}");
  flash('Machine enregistrée.'); go("machine&id=$id");
}
$w=''; $p=[];
if(get('status')!==''){ $w.=' AND m.status=?'; $p[]=get('status'); }
if(get('category')!==''){ $w.=' AND m.category=?'; $p[]=get('category'); }
if(get('q')!==''){ $w.=' AND (m.code LIKE ? OR m.name LIKE ? OR m.serial_no LIKE ? OR m.brand LIKE ?)'; array_push($p,...array_fill(0,4,'%'.get('q').'%')); }
if(get('due')==='1') $w.=' AND m.next_maintenance<=DATE_ADD(CURDATE(),INTERVAL 7 DAY)';
$w.=get('all')==='1'?'':' AND m.active=1';
view('machines',['rows'=>q("SELECT m.*,d.name dept,a.name agency,(SELECT COUNT(*) FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.machine_id=m.id AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_RUNNING)."')) busy
    FROM machines m JOIN agencies a ON a.id=m.agency_id LEFT JOIN departments d ON d.id=m.department_id WHERE 1=1$aw$w ORDER BY m.active DESC,m.status='En panne' DESC,m.name",[...$ap,...$p])->fetchAll(),
  'k'=>machine_kpis(scope_all()?null:$ag),'cats'=>machine_categories(),'depts'=>$depts(),'agencies'=>scope_all()?q('SELECT id,name FROM agencies ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR):[]]);
