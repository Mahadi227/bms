<?php
/* Espaces Responsable RH et Agent RH, BMS Smart Attendance (023).
   Agent RH : enregistre les employés, met à jour les informations administratives, classe les documents, importe et consulte les pointages,
   reçoit les demandes de congé, prépare corrections et feuilles de présence, prépare les rapports.
   Responsable RH : en plus, affectations / contrats / statuts, salaires (confidentiels), validations, horaires et paramètres, purge.
   Règles : une validation n'est jamais faite par celui qui a préparé, ni sur son propre dossier ; les pointages des terminaux ne sont jamais modifiés ;
   aucune donnée biométrique n'est stockée ; tout est journalisé. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };
if(!has_hr()) schema_pending('023');
need('hr.view','hr.settings','attendance.import');
$me=user(); $uid=uid(); $isPost=$_SERVER['REQUEST_METHOD']==='POST'; $a=post('action'); $nav=hr_nav();
$agencies=scope_all()?q('SELECT id,name FROM agencies ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR):[];
$depts=active_options('departments'); $shifts=q('SELECT id,name FROM hr_shifts WHERE active=1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$emp404=function(int $id): array { $e=hr_employee($id); if(!$e){ http_response_code(404); exit('Employé introuvable'); } return $e; };
$hasFile=fn()=>($_FILES['file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
$docKind=fn()=>isset(HR_DOC_KINDS[post('kind')])?post('kind'):'justificatif';
$isSelf=fn(array $e)=>(int)($e['user_id']??0)===$uid;          // son propre dossier
$agFilter=scope_all()?(int)get('agency'):0;
$export=function(string $title,array $sections,string $file): void {
  if(!in_array(get('format'),['pdf','xlsx','csv'],true)) return;
  if(!can('hr.export')){ audit('access.denied',($GLOBALS['r']??'').' hr.export'); http_response_code(403); exit('Accès refusé'); }
  audit('hr.export',get('format')." $file");
  match(get('format')){ 'xlsx'=>export_xlsx($title,$sections,$file), 'csv'=>export_csv($title,$sections,$file), default=>export_pdf($title,$sections,$file) };
};
/** Décision (congé, correction, feuille) : jamais par celui qui a préparé, ni sur son propre dossier. */
$sepErr=function(int $preparer,?array $e) use($uid,$isSelf): ?string {
  if($preparer===$uid) return 'Séparation des fonctions : une opération est validée par une autre personne que celle qui l’a préparée.';
  if($e && $isSelf($e)) return 'Séparation des fonctions : vous ne pouvez pas valider une opération concernant votre propre dossier.';
  return null;
};

/* ---------- Tableau de bord RH ---------- */
if($r==='hr'){
  need('hr.view');
  $emps=hr_employees(['active'=>1,'agency'=>$agFilter]); $today=date('Y-m-d'); $C=att_compute($emps,$today,$today);
  $t=['present'=>0,'late'=>0,'absent'=>0,'leave'=>0,'anomalies'=>0,'noshift'=>0]; $watch=[];
  foreach($C as $c){ $d=$c['days'][$today]??null; if(!$d) continue;
    if($d['status']==='Absent') $t['absent']++; elseif($d['status']==='Congé') $t['leave']++; elseif($d['count']) $t['present']++;
    if($d['late']) $t['late']++; if($d['anomaly']) $t['anomalies']++; if(!$c['emp']['shift_id']) $t['noshift']++;
    if($d['late']||$d['status']==='Absent'||$d['anomaly']) $watch[]=['e'=>$c['emp'],'d'=>$d]; }
  [$w,$p]=in_scope('e.agency_id'); [$dw,$dp]=in_scope('d.agency_id');
  $pend=fn(string $sql)=>(int)q($sql.$w,$p)->fetchColumn();
  view('hr',['nav'=>$nav,'t'=>$t,'n'=>count($emps),'watch'=>array_slice($watch,0,50),'agencies'=>$agencies,
    'leaves'=>$pend("SELECT COUNT(*) FROM hr_leaves l JOIN employees e ON e.id=l.employee_id WHERE l.status='Demandée'"),
    'corrections'=>$pend("SELECT COUNT(*) FROM att_corrections c JOIN employees e ON e.id=c.employee_id WHERE c.status='Préparée'"),
    'sheets'=>(int)q("SELECT COUNT(*) FROM att_sheets e WHERE e.status='Préparée'$w",$p)->fetchColumn(),
    'unknown'=>(int)q('SELECT COUNT(*) FROM att_punches WHERE employee_id IS NULL AND punched_at>=NOW()-INTERVAL 30 DAY')->fetchColumn(),
    'alerts'=>hr_alerts(),'byStatus'=>q("SELECT e.status,COUNT(*) FROM employees e WHERE 1=1$w GROUP BY e.status",$p)->fetchAll(PDO::FETCH_KEY_PAIR),
    'devices'=>q("SELECT d.name,d.serial,d.active,d.last_seen_at,d.token_hash IS NOT NULL tok,a.name agency FROM attendance_devices d JOIN agencies a ON a.id=d.agency_id WHERE 1=1$dw ORDER BY a.name,d.name",$dp)->fetchAll()]);
  return;
}

/* ---------- Personnel : liste et enregistrement ---------- */
if($r==='employees'){
  need('hr.view');
  if($isPost){
    if($a!=='create') go('employees');
    if(!can('hr.manage')) $deny('hr.manage');
    $name=trim(mb_substr(post('name'),0,120)); $hire=hr_date(post('hire_date')); $n=post('phone')!==''?phone_normalize(post('phone')):null;
    $ag=scope_all()&&isset($agencies[(int)post('agency_id')])?(int)post('agency_id'):(int)$me['agency_id'];
    $en=mb_substr(trim(post('enroll_no')),0,20)?:null; $dep=isset($depts[(int)post('department_id')])?(int)post('department_id'):null; $sh=isset($shifts[(int)post('shift_id')])?(int)post('shift_id'):null;
    $ct=in_array(post('contract_type'),CONTRACT_TYPES,true)?post('contract_type'):null;
    $err=!person_name_ok($name)?PERSON_NAME_MSG:(!$hire?'Date d’embauche obligatoire.':(post('phone')!==''&&!$n?'Numéro de téléphone invalide.':(!$ct?'Type de contrat obligatoire.'
      :($en!==null&&!preg_match('/^[\w.-]+$/u',$en)?'Numéro d’enrôlement : lettres, chiffres, tiret ou point.':($en!==null&&q('SELECT 1 FROM employees WHERE enroll_no=?',[$en])->fetchColumn()?'Ce numéro d’enrôlement est déjà attribué.':null)))));
    if($err){ flash($err); go('employees&new=1'); }
    try{
      $id=in_tx(function() use($name,$n,$ag,$dep,$sh,$ct,$hire,$en){
        $owner=$n?phone_owner($n,true):null;
        /* Numéro déjà connu : même personne (même nom) → rattachement ; sinon refus, jamais de fusion silencieuse. */
        if($owner && mb_strtolower(trim($owner['full_name']))!==mb_strtolower($name)) throw new DomainException(phone_taken_message($owner).' Vérifiez le numéro ou le nom.');
        if($owner && q('SELECT 1 FROM employees WHERE person_id=?',[$owner['person_id']])->fetchColumn()) throw new DomainException('« '.$owner['full_name'].' » a déjà un dossier employé.');
        $pid=$owner?(int)$owner['person_id']:person_create($name,post('email')?:null,$n,post('phone'));
        $user=(int)q('SELECT id FROM users WHERE person_id=?',[$pid])->fetchColumn()?:null;
        $no=next_doc_number('EMP','employees','number');
        q('INSERT INTO employees(number,person_id,user_id,agency_id,department_id,job_title,contract_type,hire_date,contract_end,shift_id,enroll_no,birth_date,gender,national_id,id_expires,social_number,address,emergency_contact,salary,created_by)
          VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$no,$pid,$user,$ag,$dep,mb_substr(post('job_title'),0,120)?:null,$ct,$hire,hr_date(post('contract_end')),$sh,$en,
          hr_date(post('birth_date')),in_array(post('gender'),['F','M'],true)?post('gender'):null,mb_substr(post('national_id'),0,40)?:null,hr_date(post('id_expires')),
          mb_substr(post('social_number'),0,40)?:null,mb_substr(post('address'),0,255)?:null,mb_substr(post('emergency_contact'),0,160)?:null,
          can('hr.salary')&&int_post('salary')>0?int_post('salary'):null,uid()]);
        $id=(int)$GLOBALS['db']->lastInsertId();
        if($en) q('UPDATE att_punches SET employee_id=? WHERE enroll_no=? AND employee_id IS NULL',[$id,$en]);
        hr_event($id,'embauche',"Embauche ($ct) : ".(post('job_title')?:'fonction non précisée'),$hire);
        audit('hr.employee_create',"$no #$id $name");
        return $id;
      });
    } catch(DomainException $x){ flash($x->getMessage()); go('employees&new=1'); }
    flash('Employé enregistré.'); go("employee&id=$id");
  }
  $f=['q'=>get('q'),'dept'=>(int)get('dept'),'status'=>in_array(get('status'),EMP_STATUSES,true)?get('status'):'','active'=>get('status')===''?1:0,'agency'=>$agFilter];
  view('employees',['nav'=>$nav,'rows'=>hr_employees($f),'f'=>$f,'depts'=>$depts,'shifts'=>$shifts,'agencies'=>$agencies,'canCreate'=>can('hr.manage'),'canSalary'=>can('hr.salary')]);
  return;
}

/* ---------- Dossier employé ---------- */
if($r==='employee'){
  need('hr.view');
  $e=$emp404((int)(post('id')?:get('id'))); $id=(int)$e['id']; $tag="{$e['number']} #$id";
  if($isPost){
    switch($a){
      case 'admin':   // informations administratives (agent RH)
        if(!can('hr.manage')) $deny("hr.manage $tag");
        $f=['birth_date'=>hr_date(post('birth_date')),'gender'=>in_array(post('gender'),['F','M'],true)?post('gender'):null,'national_id'=>mb_substr(post('national_id'),0,40)?:null,
          'id_expires'=>hr_date(post('id_expires')),'social_number'=>mb_substr(post('social_number'),0,40)?:null,'address'=>mb_substr(post('address'),0,255)?:null,
          'emergency_contact'=>mb_substr(post('emergency_contact'),0,160)?:null];
        $chg=array_keys(array_filter($f,fn($v,$k)=>(string)$v!==(string)($e[$k]??''),ARRAY_FILTER_USE_BOTH));
        $email=mb_substr(trim(post('email')),0,160); $emailChg=$email!==(string)($e['email']??'');
        if($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)){ flash('Adresse e-mail invalide.'); break; }
        if(!$chg && !$emailChg){ flash('Aucune modification.'); break; }
        q('UPDATE employees SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($f))).' WHERE id=?',[...array_values($f),$id]);
        if($emailChg){ q('UPDATE persons SET email=? WHERE id=?',[$email?:null,$e['person_id']]); $chg[]='email'; }
        hr_event($id,'dossier','Informations administratives mises à jour : '.implode(', ',$chg));
        audit('hr.employee_update',"$tag : ".implode(', ',$chg)); flash('Informations enregistrées.'); break;
      case 'enroll':  // numéro d'enrôlement sur les terminaux
        if(!can('hr.manage')) $deny("hr.manage $tag");
        $en=mb_substr(trim(post('enroll_no')),0,20)?:null;
        if($e['enroll_no']!==null && !can('hr.assign')){ audit('access.denied',"$r enroll $tag"); flash('Le changement d’un numéro d’enrôlement existant relève du responsable RH.'); break; }
        if($en!==null && !preg_match('/^[\w.-]+$/u',$en)){ flash('Numéro d’enrôlement : lettres, chiffres, tiret ou point.'); break; }
        if($en!==null && q('SELECT 1 FROM employees WHERE enroll_no=? AND id<>?',[$en,$id])->fetchColumn()){ flash('Ce numéro d’enrôlement est déjà attribué.'); break; }
        $n=in_tx(function() use($en,$id){ q('UPDATE employees SET enroll_no=? WHERE id=?',[$en,$id]); return $en?q('UPDATE att_punches SET employee_id=? WHERE enroll_no=? AND employee_id IS NULL',[$id,$en])->rowCount():0; });
        hr_event($id,'pointage','Numéro d’enrôlement : '.($e['enroll_no']??'aucun').' → '.($en??'aucun').($n?" ($n pointage(s) en attente rattaché(s))":''));
        audit('hr.enroll',"$tag : ".($e['enroll_no']??'—').' → '.($en??'—')." ($n rattaché(s))"); flash('Numéro d’enrôlement enregistré'.($n?" : $n pointage(s) rattaché(s).":'.')); break;
      case 'assign':  // affectation, fonction, contrat, statut (responsable RH)
        if(!can('hr.assign')) $deny("hr.assign $tag");
        if($isSelf($e)){ audit('access.denied',"$r assign $tag : propre dossier"); flash('Votre propre affectation est modifiée par un autre responsable.'); break; }
        $st=in_array(post('status'),EMP_STATUSES,true)?post('status'):$e['status'];
        $new=['department_id'=>isset($depts[(int)post('department_id')])?(int)post('department_id'):null,'job_title'=>mb_substr(post('job_title'),0,120)?:null,
          'shift_id'=>isset($shifts[(int)post('shift_id')])?(int)post('shift_id'):null,'contract_type'=>in_array(post('contract_type'),CONTRACT_TYPES,true)?post('contract_type'):$e['contract_type'],
          'contract_end'=>hr_date(post('contract_end')),'status'=>$st,'end_date'=>$st==='Sorti'?hr_date(post('end_date')):null,'end_reason'=>$st==='Sorti'?(mb_substr(post('end_reason'),0,255)?:null):null];
        if($st==='Sorti' && (!$new['end_date']||!$new['end_reason'])){ flash('Date et motif de sortie obligatoires.'); break; }
        $labels=['department_id'=>'Département','job_title'=>'Fonction','shift_id'=>'Horaire','contract_type'=>'Contrat','contract_end'=>'Fin de contrat','status'=>'Statut','end_date'=>'Date de sortie','end_reason'=>'Motif de sortie'];
        $show=fn($k,$v)=>$v===null?'—':($k==='department_id'?($depts[$v]??"#$v"):($k==='shift_id'?($shifts[$v]??"#$v"):(string)$v));
        $diff=[]; foreach($new as $k=>$v) if((string)$v!==(string)($e[$k]??'')) $diff[]=$labels[$k].' : '.$show($k,$e[$k]).' → '.$show($k,$v);
        if(!$diff){ flash('Aucune modification.'); break; }
        q('UPDATE employees SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($new))).' WHERE id=?',[...array_values($new),$id]);
        hr_event($id,$st!==$e['status']?'statut':'affectation',implode(' ; ',$diff),hr_date(post('effective_date'))??date('Y-m-d'));
        audit('hr.employee_assign',"$tag : ".implode(' ; ',$diff));
        if($st==='Sorti' && $e['status']!=='Sorti' && $e['user_id'] && q('SELECT 1 FROM users WHERE id=? AND active=1',[(int)$e['user_id']])->fetchColumn())
          notify(notify_perm('users.manage',(int)$e['agency_id']),"Départ de {$e['name']} ({$e['number']}) le {$new['end_date']} : compte utilisateur à désactiver",'user&id='.(int)$e['user_id']);
        flash('Affectation enregistrée.'); break;
      case 'salary':  // confidentiel : montants absents du journal d'audit
        if(!can('hr.salary')) $deny("hr.salary $tag");
        if($isSelf($e)){ audit('access.denied',"$r salary $tag : propre dossier"); flash('Votre propre salaire est modifié par un autre responsable.'); break; }
        $s=int_post('salary'); $why=mb_substr(post('reason'),0,200);
        if($s<=0||$why===''){ flash('Montant et motif obligatoires.'); break; }
        if($s===(int)$e['salary']){ flash('Aucune modification.'); break; }
        q('UPDATE employees SET salary=? WHERE id=?',[$s,$id]);
        hr_event($id,'salaire','Salaire : '.($e['salary']?fcfa($e['salary']):'non renseigné').' → '.fcfa($s)." ($why)",hr_date(post('effective_date'))??date('Y-m-d'));
        audit('hr.salary_change',"$tag : $why"); flash('Salaire enregistré.'); break;
      case 'doc':
        if(!can('hr.documents')) $deny("hr.documents $tag");
        $err=attachment_store($_FILES['file']??[],null,null,$docKind(),null,['employee_id'=>$id,'expires_on'=>hr_date(post('expires_on'))]);
        if(!$err) hr_event($id,'document','Document classé : '.HR_DOC_KINDS[$docKind()]);
        flash($err??'Document classé dans le dossier.'); break;
      default: flash('Action inconnue.');
    }
    go("employee&id=$id");
  }
  [$m,$from,$to]=att_month(get('month')); $C=att_compute([$e],$from,$to)[$id]??null;
  view('employee',['nav'=>$nav,'e'=>$e,'depts'=>$depts,'shifts'=>$shifts,'m'=>$m,'C'=>$C,'self'=>$isSelf($e),
    'docs'=>q('SELECT f.*,u.name uploader FROM attachments f JOIN users u ON u.id=f.user_id WHERE f.employee_id=? ORDER BY f.id DESC',[$id])->fetchAll(),
    'events'=>q('SELECT v.*,u.name author FROM hr_events v JOIN users u ON u.id=v.user_id WHERE v.employee_id=? ORDER BY v.id DESC LIMIT 100',[$id])->fetchAll(),
    'leaves'=>q('SELECT * FROM hr_leaves WHERE employee_id=? ORDER BY start_date DESC LIMIT 30',[$id])->fetchAll()]);
  return;
}

/* ---------- Document RH : téléchargement contrôlé et journalisé ---------- */
if($r==='hr_file'){
  need('hr.view');
  $f=q('SELECT f.*,COALESCE(f.employee_id,l.employee_id,c.employee_id) emp FROM attachments f LEFT JOIN hr_leaves l ON l.id=f.leave_id LEFT JOIN att_corrections c ON c.id=f.correction_id
    WHERE f.id=? AND (f.employee_id IS NOT NULL OR f.leave_id IS NOT NULL OR f.correction_id IS NOT NULL)',[(int)get('id')])->fetch();
  if(!$f || !hr_employee((int)$f['emp'])){ http_response_code(404); exit('Document introuvable'); }
  $file=storage_dir().'/'.basename($f['path']); if(!is_file($file)){ http_response_code(404); exit('Fichier absent du stockage'); }
  audit('hr.document_download',"#{$f['emp']} {$f['name']}");
  header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
  header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($f['name'])); header('Content-Length: '.filesize($file));
  readfile($file); exit;
}

/* ---------- Présences : journée, feuille individuelle, pointages bruts (lecture seule) ---------- */
if($r==='attendance'){
  need('hr.view');
  $mode=in_array(get('mode'),['employe','brut'],true)?get('mode'):'jour'; $dept=(int)get('dept');
  if($mode==='employe'){
    $e=$emp404((int)get('id')); [$m,$from,$to]=att_month(get('month')); $C=att_compute([$e],$from,$to)[(int)$e['id']];
    $sec=['feuille'=>['title'=>"Feuille de présence – {$e['name']} ({$e['number']}) – $m",'head'=>['Jour','Statut','Arrivée','Départ','Pauses','Travaillé','Retard','Départ anticipé','Heures sup','Anomalie'],'money'=>[],
      'rows'=>array_map(fn($d,$x)=>[$d,$x['status'],$x['in']??'—',$x['out']??'—',hr_minutes($x['breaks']),hr_minutes($x['worked']),$x['late']?$x['late'].' min':'—',$x['early']?$x['early'].' min':'—',hr_minutes($x['overtime']),$x['anomaly']??''],array_keys($C['days']),$C['days'])]];
    $export('Feuille de présence',$sec,"presence-{$e['number']}-$m");
    view('attendance',['nav'=>$nav,'mode'=>$mode,'e'=>$e,'m'=>$m,'C'=>$C,'depts'=>$depts]); return;
  }
  if($mode==='brut'){
    $P=rep_period(); [$w,$p]=in_scope('e.agency_id'); $x='';
    if(get('unknown')==='1') $x=' AND p.employee_id IS NULL'; elseif($dept){ $x=' AND e.department_id=?'; $p[]=$dept; }
    $rows=q("SELECT p.*,pe.full_name name,e.number,d.name device,(SELECT c.id FROM att_corrections c WHERE c.punch_id=p.id AND c.action='annulation' AND c.status='Validée' LIMIT 1) cancelled
      FROM att_punches p LEFT JOIN employees e ON e.id=p.employee_id LEFT JOIN persons pe ON pe.id=e.person_id LEFT JOIN attendance_devices d ON d.id=p.device_id
      WHERE p.punched_at>=? AND p.punched_at<?+INTERVAL 1 DAY AND (p.employee_id IS NULL OR 1=1$w)$x ORDER BY p.punched_at DESC LIMIT 1000",[$P['from'],$P['to'],...$p])->fetchAll();
    view('attendance',['nav'=>$nav,'mode'=>$mode,'P'=>$P,'rows'=>$rows,'depts'=>$depts,'dept'=>$dept]); return;
  }
  $day=hr_date(get('day'))??date('Y-m-d'); if($day>date('Y-m-d')) $day=date('Y-m-d');
  $emps=hr_employees(['active'=>0,'dept'=>$dept,'agency'=>$agFilter]); $emps=array_values(array_filter($emps,fn($e)=>$e['hire_date']<=$day && (!$e['end_date']||$e['end_date']>=$day)));
  $C=att_compute($emps,$day,$day); $st=get('status');
  $rows=array_values(array_filter(array_map(fn($c)=>['e'=>$c['emp'],'d'=>$c['days'][$day]??null],$C),fn($x)=>$x['d'] && ($st===''||($st==='anomalie'?$x['d']['anomaly']:($st==='Retard'?$x['d']['late']:$x['d']['status']===$st)))));
  view('attendance',['nav'=>$nav,'mode'=>$mode,'day'=>$day,'rows'=>$rows,'depts'=>$depts,'dept'=>$dept,'status'=>$st,'agencies'=>$agencies]);
  return;
}

/* ---------- Import des pointages (fichier exporté par le logiciel du terminal) ---------- */
if($r==='att_import'){
  need('attendance.import');
  if($isPost){
    $f=$_FILES['file']??[];
    if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||!in_array(strtolower(pathinfo($f['name'],PATHINFO_EXTENSION)),['csv','txt'],true)||$f['size']>5*1024*1024){ flash('Fichier CSV ou TXT attendu (5 Mo au plus).'); go('att_import'); }
    $rows=att_read_file($f['tmp_name']);
    if(!$rows){ flash('Aucun pointage lisible dans ce fichier.'); go('att_import'); }
    $n=att_ingest($rows,'fichier',null,basename($f['name']));
    audit('attendance.import',"lot #{$n['import']} ".basename($f['name'])." : {$n['inserted']} nouveau(x), {$n['duplicates']} doublon(s), {$n['rejected']} rejeté(s)");
    if($n['unknown']){   // pointages bruts non rattachés : vue Présences > Pointages bruts filtrée (hr.view requis pour l'ouvrir)
      $hv=users_with('hr.view'); $hm=notify_perm('hr.manage'); $msg="Import de pointages : {$n['unknown']} pointage(s) avec un numéro d'enrôlement inconnu à rattacher";
      $since=q('SELECT DATE(MIN(punched_at)) FROM att_punches WHERE import_id=? AND employee_id IS NULL',[$n['import']])->fetchColumn();
      notify(array_filter($hm,fn($u)=>isset($hv[$u])),$msg,'attendance&mode=brut&unknown=1'.($since?"&from=$since":''));
      notify(array_filter($hm,fn($u)=>!isset($hv[$u])),$msg,null); }
    flash("Import terminé : {$n['inserted']} pointage(s) ajouté(s), {$n['duplicates']} doublon(s) ignoré(s), {$n['rejected']} ligne(s) rejetée(s)".($n['unknown']?", dont {$n['unknown']} pour un numéro d’enrôlement inconnu (à rattacher).":'.'));
    go('att_import');
  }
  [$dw,$dp]=in_scope('d.agency_id');
  view('att_import',['nav'=>$nav,'imports'=>q('SELECT i.*,d.name device,u.name user FROM att_imports i LEFT JOIN attendance_devices d ON d.id=i.device_id LEFT JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT 50')->fetchAll(),
    'devices'=>q("SELECT d.*,a.name agency FROM attendance_devices d JOIN agencies a ON a.id=d.agency_id WHERE 1=1$dw ORDER BY a.name,d.name",$dp)->fetchAll()]);
  return;
}

/* ---------- Corrections de pointage : préparées (agent), validées par une autre personne (responsable) ---------- */
if($r==='att_corrections'){
  need('hr.view');
  if($isPost){
    if($a==='prepare'){
      if(!can('attendance.prepare')) $deny('attendance.prepare');
      $e=$emp404(int_post('employee_id')); $day=hr_date(post('day')); $act=post('kind')==='annulation'?'annulation':'ajout'; $why=mb_substr(post('reason'),0,255);
      $back='att_corrections&employee='.$e['id'].'&day='.$day;
      if(!$day||$day>date('Y-m-d')||$why===''){ flash('Jour (passé ou présent) et motif obligatoires.'); go($back); }
      $at=null; $pid=null;
      if($act==='ajout'){ if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',post('time'))){ flash('Heure du pointage manquant obligatoire (HH:MM).'); go($back); } $at="$day ".post('time').':00'; }
      else { $pid=int_post('punch_id');
        if(!q("SELECT 1 FROM att_punches WHERE id=? AND employee_id=? AND DATE(punched_at)=?",[$pid,$e['id'],$day])->fetchColumn()){ flash('Choisissez le pointage à neutraliser.'); go($back); }
        if(q("SELECT 1 FROM att_corrections WHERE punch_id=? AND status IN('Préparée','Validée')",[$pid])->fetchColumn()){ flash('Ce pointage fait déjà l’objet d’une correction.'); go($back); } }
      q('INSERT INTO att_corrections(employee_id,day,action,punched_at,punch_id,reason,prepared_by) VALUES(?,?,?,?,?,?,?)',[$e['id'],$day,$act,$at,$pid,$why,$uid]); $cid=(int)$db->lastInsertId();
      if($hasFile()) $ferr=attachment_store($_FILES['file'],null,null,'justificatif',null,['employee_id'=>$e['id'],'correction_id'=>$cid]);
      audit('attendance.correction_prepare',"#$cid {$e['number']} $day $act".($at?' '.substr($at,11,5):" pointage #$pid")." : $why");
      notify(array_keys(users_with('hr.validate',(int)$e['agency_id'])),"Correction de pointage #$cid à valider ({$e['name']}, $day)","att_corrections&status=Préparée");
      flash('Correction préparée : elle sera appliquée après validation par le responsable RH.'.(!empty($ferr)?" Justificatif refusé : $ferr":'')); go('att_corrections');
    }
    $c=q('SELECT * FROM att_corrections WHERE id=?',[int_post('id')])->fetch(); $e=$c?hr_employee((int)$c['employee_id']):null;
    if(!$c||!$e){ http_response_code(404); exit('Correction introuvable'); }
    $note=mb_substr(post('note'),0,255); $cid=(int)$c['id'];
    if($a==='validate'||$a==='refuse'){
      if(!can('hr.validate')) $deny("hr.validate correction #$cid");
      if($c['status']!=='Préparée'){ flash('Correction déjà traitée.'); go('att_corrections'); }
      if($err=$sepErr((int)$c['prepared_by'],$e)){ audit('attendance.correction_refused',"#$cid : séparation des fonctions"); flash($err); go('att_corrections'); }
      if($a==='refuse' && $note===''){ flash('Le motif du refus est obligatoire.'); go('att_corrections'); }
      if(q("UPDATE att_corrections SET status=?,decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Préparée'",[$a==='validate'?'Validée':'Refusée',$uid,$note?:null,$cid])->rowCount()){
        audit($a==='validate'?'attendance.correction_validate':'attendance.correction_reject',"#$cid {$e['number']} {$c['day']}".($note?" : $note":''));
        notify([$c['prepared_by']],"Correction de pointage #$cid ".($a==='validate'?'validée':'refusée'),'att_corrections');
        flash($a==='validate'?'Correction validée : les présences sont recalculées.':'Correction refusée.'); }
      go('att_corrections');
    }
    if($a==='cancel'){
      if((int)$c['prepared_by']!==$uid) $deny("correction.cancel #$cid");
      if($c['status']!=='Préparée'){ flash('Seule une correction en attente peut être retirée.'); go('att_corrections'); }
      q("UPDATE att_corrections SET status='Annulée',decision_note=? WHERE id=? AND status='Préparée'",[$note?:'Retirée par son auteur',$cid]);
      audit('attendance.correction_cancel',"#$cid"); flash('Correction retirée.'); go('att_corrections');
    }
    flash('Action inconnue.'); go('att_corrections');
  }
  [$w,$p]=in_scope('e.agency_id'); $st=in_array(get('status'),['Préparée','Validée','Refusée','Annulée'],true)?get('status'):'';
  $rows=q("SELECT c.*,pe.full_name name,e.number,e.user_id emp_user,u.name preparer,v.name decider,pu.punched_at orig,(SELECT f.id FROM attachments f WHERE f.correction_id=c.id LIMIT 1) file
    FROM att_corrections c JOIN employees e ON e.id=c.employee_id JOIN persons pe ON pe.id=e.person_id JOIN users u ON u.id=c.prepared_by LEFT JOIN users v ON v.id=c.decided_by
    LEFT JOIN att_punches pu ON pu.id=c.punch_id WHERE 1=1$w".($st?' AND c.status=?':'').' ORDER BY c.status=\'Préparée\' DESC,c.id DESC LIMIT 300',$st?[...$p,$st]:$p)->fetchAll();
  $pe=(int)get('employee'); $pday=hr_date(get('day')); $punches=[];
  if($pe && $pday && hr_employee($pe)) $punches=q('SELECT p.*,d.name device FROM att_punches p LEFT JOIN attendance_devices d ON d.id=p.device_id WHERE p.employee_id=? AND DATE(p.punched_at)=? ORDER BY p.punched_at',[$pe,$pday])->fetchAll();
  view('att_corrections',['nav'=>$nav,'rows'=>$rows,'status'=>$st,'emps'=>hr_employees(['active'=>1]),'pe'=>$pe,'pday'=>$pday,'punches'=>$punches,'canPrep'=>can('attendance.prepare'),'canVal'=>can('hr.validate')]);
  return;
}

/* ---------- Congés et absences justifiées : reçus (agent), validés par une autre personne (responsable) ---------- */
if($r==='leaves'){
  need('hr.view');
  if($isPost){
    if($a==='record'){
      if(!can('attendance.prepare')) $deny('attendance.prepare');
      $e=$emp404(int_post('employee_id')); $from=hr_date(post('start_date')); $to=hr_date(post('end_date')); $type=in_array(post('type'),LEAVE_TYPES,true)?post('type'):null;
      if(!$type||!$from||!$to||$to<$from){ flash('Type, date de début et date de fin (après le début) obligatoires.'); go('leaves&new=1'); }
      if(q("SELECT 1 FROM hr_leaves WHERE employee_id=? AND status IN('Demandée','Validée') AND start_date<=? AND end_date>=?",[$e['id'],$to,$from])->fetchColumn()){ flash('Une demande couvre déjà tout ou partie de cette période.'); go('leaves&new=1'); }
      $days=hr_leave_days($e,$from,$to);
      q('INSERT INTO hr_leaves(employee_id,type,start_date,end_date,days,reason,recorded_by) VALUES(?,?,?,?,?,?,?)',[$e['id'],$type,$from,$to,$days,mb_substr(post('reason'),0,255)?:null,$uid]); $lid=(int)$db->lastInsertId();
      if($hasFile()) $ferr=attachment_store($_FILES['file'],null,null,'justificatif',null,['employee_id'=>$e['id'],'leave_id'=>$lid]);
      audit('hr.leave_record',"#$lid {$e['number']} $type $from → $to ($days j)");
      notify(array_keys(users_with('hr.validate',(int)$e['agency_id'])),"Demande de congé #$lid à valider ({$e['name']}, $from → $to)",'leaves&status=Demandée');
      flash("Demande enregistrée ($days jour(s) ouvré(s)) : elle doit être validée par le responsable RH.".(!empty($ferr)?" Justificatif refusé : $ferr":'')); go('leaves');
    }
    $l=q('SELECT * FROM hr_leaves WHERE id=?',[int_post('id')])->fetch(); $e=$l?hr_employee((int)$l['employee_id']):null;
    if(!$l||!$e){ http_response_code(404); exit('Demande introuvable'); }
    $lid=(int)$l['id']; $note=mb_substr(post('note'),0,255);
    switch($a){
      case 'validate': case 'refuse':
        if(!can('hr.validate')) $deny("hr.validate leave #$lid");
        if($l['status']!=='Demandée'){ flash('Demande déjà traitée.'); break; }
        if($err=$sepErr((int)$l['recorded_by'],$e)){ audit('hr.leave_refused',"#$lid : séparation des fonctions"); flash($err); break; }
        if($a==='refuse' && $note===''){ flash('Le motif du refus est obligatoire.'); break; }
        if(q("UPDATE hr_leaves SET status=?,decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Demandée'",[$a==='validate'?'Validée':'Refusée',$uid,$note?:null,$lid])->rowCount()){
          if($a==='validate') hr_event((int)$e['id'],'congé',"{$l['type']} du {$l['start_date']} au {$l['end_date']} ({$l['days']} j)",$l['start_date']);
          audit($a==='validate'?'hr.leave_validate':'hr.leave_reject',"#$lid {$e['number']} {$l['type']} {$l['start_date']} → {$l['end_date']}".($note?" : $note":''));
          $eu=(int)($e['user_id']??0); $euSees=$eu && isset(users_with('hr.view')[$eu]);   // l'employé ne voit « Congés » qu'avec hr.view, sinon son profil
          $msg="Demande de congé #$lid ".($a==='validate'?'validée':'refusée');
          notify(array_diff([(int)$l['recorded_by'],...($euSees?[$eu]:[])],$euSees?[]:[$eu]),$msg,'leaves');
          if($eu && !$euSees) notify([$eu],$msg,'profile');
          flash($a==='validate'?'Congé validé.':'Demande refusée.'); }
        break;
      case 'cancel':
        if(!in_array($l['status'],['Demandée','Validée'],true)){ flash('Cette demande ne peut plus être annulée.'); break; }
        if($l['status']==='Validée' ? !can('hr.validate') : ((int)$l['recorded_by']!==$uid && !can('hr.validate'))) $deny("leave.cancel #$lid");
        if($note===''){ flash('Le motif d’annulation est obligatoire.'); break; }
        q("UPDATE hr_leaves SET status='Annulée',decision_note=?,decided_by=COALESCE(decided_by,?),decided_at=COALESCE(decided_at,NOW()) WHERE id=?",[$note,$uid,$lid]);
        if($l['status']==='Validée') hr_event((int)$e['id'],'congé',"Annulation du congé du {$l['start_date']} : $note");
        audit('hr.leave_cancel',"#$lid : $note");
        $eu=(int)($e['user_id']??0); $euSees=$eu && isset(users_with('hr.view')[$eu]);
        $msg="Congé #$lid ({$e['name']}, {$l['start_date']} → {$l['end_date']}) annulé : ".mb_substr($note,0,150);
        notify(array_diff([(int)$l['recorded_by'],(int)$l['decided_by'],...($euSees?[$eu]:[])],$euSees?[]:[$eu]),$msg,'leaves');
        if($eu && !$euSees) notify([$eu],$msg,'profile');
        flash('Demande annulée.'); break;
      case 'doc':
        if(!can('hr.documents')&&!can('attendance.prepare')) $deny("hr.documents leave #$lid");
        flash(attachment_store($_FILES['file']??[],null,null,'justificatif',null,['employee_id'=>$e['id'],'leave_id'=>$lid])??'Justificatif enregistré.'); break;
      default: flash('Action inconnue.');
    }
    go('leaves'.(get('status')?'&status='.rawurlencode(get('status')):''));
  }
  [$w,$p]=in_scope('e.agency_id'); $st=in_array(get('status'),['Demandée','Validée','Refusée','Annulée'],true)?get('status'):'';
  if($st){ $w.=' AND l.status=?'; $p[]=$st; } if((int)get('employee')){ $w.=' AND l.employee_id=?'; $p[]=(int)get('employee'); }
  $rows=q("SELECT l.*,pe.full_name name,e.number,e.user_id emp_user,u.name recorder,v.name decider,(SELECT COUNT(*) FROM attachments f WHERE f.leave_id=l.id) files,(SELECT MIN(f.id) FROM attachments f WHERE f.leave_id=l.id) file
    FROM hr_leaves l JOIN employees e ON e.id=l.employee_id JOIN persons pe ON pe.id=e.person_id JOIN users u ON u.id=l.recorded_by LEFT JOIN users v ON v.id=l.decided_by
    WHERE 1=1$w ORDER BY l.status='Demandée' DESC,l.start_date DESC LIMIT 300",$p)->fetchAll();
  view('leaves',['nav'=>$nav,'rows'=>$rows,'status'=>$st,'emps'=>hr_employees(['active'=>1]),'canRec'=>can('attendance.prepare'),'canVal'=>can('hr.validate'),'canDoc'=>can('hr.documents')||can('attendance.prepare')]);
  return;
}

/* ---------- Feuilles de présence mensuelles : préparées puis validées (figées) ---------- */
if($r==='hr_sheets'){
  need('hr.view');
  if($isPost){
    if($a==='prepare'){
      if(!can('attendance.prepare')) $deny('attendance.prepare');
      [$m,$from,$to]=att_month(post('month')); $ag=scope_all()&&isset($agencies[int_post('agency_id')])?int_post('agency_id'):(int)$me['agency_id'];
      if($to>=date('Y-m-d')){ flash('Seul un mois terminé peut être préparé.'); go('hr_sheets'); }
      $old=q('SELECT * FROM att_sheets WHERE month=? AND agency_id=?',[$m,$ag])->fetch();
      if($old && in_array($old['status'],['Validée'],true)){ flash('Cette feuille est validée : elle ne peut plus être recalculée.'); go("hr_sheets&id={$old['id']}"); }
      $emps=array_values(array_filter(hr_employees(['agency'=>$ag]),fn($e)=>(int)$e['agency_id']===$ag && $e['hire_date']<=$to && (!$e['end_date']||$e['end_date']>=$from)));
      $C=att_compute($emps,$from,$to);
      $sid=in_tx(function() use($old,$m,$ag,$uid,$C){
        if($old){ q("UPDATE att_sheets SET status='Préparée',prepared_by=?,prepared_at=NOW(),decided_by=NULL,decided_at=NULL,decision_note=NULL WHERE id=? AND status<>'Validée'",[$uid,$old['id']]); $sid=(int)$old['id']; q('DELETE FROM att_sheet_lines WHERE sheet_id=?',[$sid]); }
        else { q('INSERT INTO att_sheets(month,agency_id,prepared_by) VALUES(?,?,?)',[$m,$ag,$uid]); $sid=(int)$GLOBALS['db']->lastInsertId(); }
        foreach($C as $c){ $t=$c['tot']; q('INSERT INTO att_sheet_lines(sheet_id,employee_id,workdays,present_days,absent_days,leave_days,late_count,late_minutes,worked_minutes,overtime_minutes,anomalies) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
          [$sid,$c['emp']['id'],$t['workdays'],$t['present'],$t['absent'],$t['leave'],$t['late_count'],$t['late'],$t['worked'],$t['overtime'],$t['anomalies']]); }
        return $sid; });
      audit('attendance.sheet_prepare',"#$sid $m agence $ag : ".count($C).' employé(s)');
      notify(array_keys(users_with('hr.validate',$ag)),"Feuille de présence $m à valider","hr_sheets&id=$sid");
      flash('Feuille préparée : elle doit être validée par le responsable RH.'); go("hr_sheets&id=$sid");
    }
    [$w,$p]=in_scope('s.agency_id'); $s=q("SELECT s.* FROM att_sheets s WHERE s.id=?$w",[int_post('id'),...$p])->fetch();
    if(!$s){ http_response_code(404); exit('Feuille introuvable'); }
    $sid=(int)$s['id']; $note=mb_substr(post('note'),0,255);
    if(!in_array($a,['validate','refuse'],true)){ flash('Action inconnue.'); go("hr_sheets&id=$sid"); }
    if(!can('hr.validate')) $deny("hr.validate sheet #$sid");
    if($s['status']!=='Préparée'){ flash('Feuille déjà traitée.'); go("hr_sheets&id=$sid"); }
    if($err=$sepErr((int)$s['prepared_by'],null)){ audit('attendance.sheet_refused',"#$sid : séparation des fonctions"); flash($err); go("hr_sheets&id=$sid"); }
    if($a==='refuse' && $note===''){ flash('Le motif du refus est obligatoire.'); go("hr_sheets&id=$sid"); }
    q("UPDATE att_sheets SET status=?,decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Préparée'",[$a==='validate'?'Validée':'Refusée',$uid,$note?:null,$sid]);
    audit($a==='validate'?'attendance.sheet_validate':'attendance.sheet_reject',"#$sid {$s['month']}".($note?" : $note":''));
    notify([$s['prepared_by']],"Feuille de présence {$s['month']} ".($a==='validate'?'validée':'refusée'),"hr_sheets&id=$sid");
    flash($a==='validate'?'Feuille validée et figée.':'Feuille refusée : elle peut être corrigée puis préparée à nouveau.'); go("hr_sheets&id=$sid");
  }
  [$w,$p]=in_scope('s.agency_id');
  if((int)get('id')){
    $s=q("SELECT s.*,a.name agency,u.name preparer,v.name decider FROM att_sheets s JOIN agencies a ON a.id=s.agency_id JOIN users u ON u.id=s.prepared_by LEFT JOIN users v ON v.id=s.decided_by WHERE s.id=?$w",[(int)get('id'),...$p])->fetch();
    if(!$s){ http_response_code(404); exit('Feuille introuvable'); }
    $lines=q('SELECT l.*,e.number,pe.full_name name,d.name dept FROM att_sheet_lines l JOIN employees e ON e.id=l.employee_id JOIN persons pe ON pe.id=e.person_id LEFT JOIN departments d ON d.id=e.department_id WHERE l.sheet_id=? ORDER BY pe.full_name',[$s['id']])->fetchAll();
    $sec=['feuille'=>['title'=>"Feuille de présence {$s['month']} – {$s['agency']} ({$s['status']})",'head'=>['Matricule','Employé','Département','Jours ouvrés','Présences','Absences','Congés','Retards','Minutes de retard','Temps travaillé','Heures sup','Anomalies'],'money'=>[],
      'rows'=>array_map(fn($l)=>[$l['number'],$l['name'],$l['dept']??'—',(int)$l['workdays'],(int)$l['present_days'],(int)$l['absent_days'],(int)$l['leave_days'],(int)$l['late_count'],(int)$l['late_minutes'],hr_minutes((int)$l['worked_minutes']),hr_minutes((int)$l['overtime_minutes']),(int)$l['anomalies']],$lines)]];
    $export('Feuille de présence',$sec,"feuille-presence-{$s['month']}");
    view('hr_sheets',['nav'=>$nav,'s'=>$s,'sec'=>$sec['feuille'],'canVal'=>can('hr.validate'),'agencies'=>$agencies]); return;
  }
  view('hr_sheets',['nav'=>$nav,'s'=>null,'canPrep'=>can('attendance.prepare'),'agencies'=>$agencies,
    'rows'=>q("SELECT s.*,a.name agency,u.name preparer,v.name decider,(SELECT COUNT(*) FROM att_sheet_lines l WHERE l.sheet_id=s.id) n FROM att_sheets s JOIN agencies a ON a.id=s.agency_id JOIN users u ON u.id=s.prepared_by LEFT JOIN users v ON v.id=s.decided_by WHERE 1=1$w ORDER BY s.month DESC,a.name LIMIT 120",$p)->fetchAll()]);
  return;
}

/* ---------- Rapports RH (PDF, Excel, CSV) ---------- */
if($r==='hr_reports'){
  need('hr.view');
  $P=rep_period(); $dept=(int)get('dept'); $want=array_values(array_intersect(array_keys(HR_SECTIONS),(array)($_GET['sec']??['mensuel','departements'])));
  $sections=hr_sections($P['from'],$P['to'],['dept'=>$dept,'agency'=>$agFilter],$want?:['mensuel']);
  $title='Rapport RH du '.$P['from'].' au '.$P['to'].($dept?' – '.($depts[$dept]??''):'');
  $export($title,$sections,"bms-rh-{$P['from']}-{$P['to']}");
  $extra='<label>Département<select name="dept"><option value="">Tous</option>'; foreach($depts as $i=>$n) $extra.='<option value="'.$i.'"'.($dept===$i?' selected':'').'>'.e($n).'</option>'; $extra.='</select></label><fieldset class="perm-group grow"><legend>Sections</legend>';
  foreach(HR_SECTIONS as $k=>$l) $extra.='<label class="check"><input type="checkbox" name="sec[]" value="'.$k.'"'.(in_array($k,$want,true)?' checked':'').'> '.e($l).'</label>'; $extra.='</fieldset>';
  view('report',['navFile'=>'_hr_nav','nav'=>$nav,'title'=>$title,'sections'=>$sections,'route'=>'hr_reports','filters'=>['from'=>$P['from'],'to'=>$P['to'],'dept'=>$dept?:'','sec'=>$want],'agencies'=>$agencies,'canExport'=>can('hr.export'),'csv'=>can('hr.export'),'extraForm'=>$extra]);
  return;
}

/* ---------- Horaires, shifts, paramètres RH, purge des pointages bruts (responsable RH) ---------- */
if($r==='hr_settings'){
  need('hr.settings');
  $cutoff=date('Y-m-01',strtotime('-'.hr_retention().' months'));
  $purgeable="FROM att_punches p LEFT JOIN employees e ON e.id=p.employee_id WHERE p.punched_at<? AND (p.employee_id IS NULL OR EXISTS(SELECT 1 FROM att_sheets s WHERE s.status='Validée' AND s.agency_id=e.agency_id AND s.month=DATE_FORMAT(p.punched_at,'%Y-%m')))";
  if($isPost){
    $save=fn(string $k,string $v)=>q('INSERT INTO settings(k,v,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v),updated_by=VALUES(updated_by)',[$k,$v,$uid]);
    switch($a){
      case 'shift_save':
        $id=int_post('id'); $days=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['days']??[])),fn($d)=>$d>=1&&$d<=7))); sort($days);
        $t=fn($k)=>preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',post($k))?post($k):null; $name=mb_substr(trim(post('name')),0,60);
        if($name===''||!$t('start_time')||!$t('end_time')||$t('end_time')<=$t('start_time')||!$days){ flash('Nom, heures de début et de fin (dans la même journée) et au moins un jour travaillé obligatoires.'); break; }
        $v=[$name,$t('start_time'),$t('end_time'),min(600,int_post('break_minutes')),min(240,int_post('grace_minutes')),implode(',',$days)];
        try{ if($id) q('UPDATE hr_shifts SET name=?,start_time=?,end_time=?,break_minutes=?,grace_minutes=?,work_days=? WHERE id=?',[...$v,$id]); else q('INSERT INTO hr_shifts(name,start_time,end_time,break_minutes,grace_minutes,work_days) VALUES(?,?,?,?,?,?)',$v); }
        catch(PDOException){ flash('Un horaire porte déjà ce nom.'); break; }
        audit('hr.shift_save',($id?"#$id ":'nouveau ')."$name {$v[1]}–{$v[2]} jours {$v[5]}"); flash('Horaire enregistré. Les présences passées sont recalculées avec cet horaire (sauf feuilles validées).'); break;
      case 'shift_toggle':
        q('UPDATE hr_shifts SET active=1-active WHERE id=?',[int_post('id')]); audit('hr.shift_toggle','#'.int_post('id')); flash('Horaire modifié.'); break;
      case 'params':
        $ret=max(6,min(120,int_post('retention_months'))); $ot=max(0,min(240,int_post('overtime_min')));
        $hol=implode(',',array_filter(array_map('trim',preg_split('/[\s,;]+/',post('holidays'))),fn($d)=>(bool)hr_date($d)));
        $save('hr.retention_months',(string)$ret); $save('hr.overtime_min',(string)$ot); $save('hr.holidays',$hol);
        audit('hr.settings',"conservation $ret mois, heures sup dès $ot min, ".count(array_filter(explode(',',$hol)))." jour(s) férié(s)"); flash('Paramètres enregistrés.'); break;
      case 'purge':
        if(post('confirm')!=='PURGER'){ flash('Saisissez PURGER pour confirmer la suppression des pointages bruts anciens.'); break; }
        $n=q("DELETE p $purgeable",[$cutoff])->rowCount();
        audit('attendance.purge',"$n pointage(s) brut(s) antérieurs au $cutoff supprimés (conservation ".hr_retention().' mois, mois validés uniquement)');
        flash("$n pointage(s) brut(s) supprimé(s)."); break;
      default: flash('Action inconnue.');
    }
    go('hr_settings');
  }
  view('hr_settings',['nav'=>$nav,'shifts'=>q('SELECT s.*,(SELECT COUNT(*) FROM employees e WHERE e.shift_id=s.id AND e.status<>\'Sorti\') n FROM hr_shifts s ORDER BY s.active DESC,s.name')->fetchAll(),
    'edit'=>(int)get('shift')?q('SELECT * FROM hr_shifts WHERE id=?',[(int)get('shift')])->fetch():null,'retention'=>hr_retention(),'overtime'=>hr_overtime_min(),'holidays'=>hr_holidays(),
    'cutoff'=>$cutoff,'purgeable'=>(int)q("SELECT COUNT(*) $purgeable",[$cutoff])->fetchColumn()]);
  return;
}
http_response_code(404); exit('Page introuvable');
