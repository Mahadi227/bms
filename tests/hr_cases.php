<?php
/* Espaces Responsable RH et Agent RH, Smart Attendance (023) : RBAC, dossiers, informations autorisées, salaire confidentiel, documents,
   API des terminaux (jeton, doublons, aucune biométrie), import de fichier, calcul des présences, corrections sans modification des originaux,
   congés, feuilles mensuelles validées, rapports et exports, séparation des fonctions, conservation limitée. */
echo "Ressources humaines\n";
foreach(['rrh'=>'rh','arh'=>'agent_rh'] as $k=>$rl){ $U[$k]=$mk("$k@t.ne",$rl,1); $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
$routes=['hr'=>['rrh'=>200,'arh'=>200,'caisse'=>403,'dir'=>403,'agent'=>403],'employees'=>['rrh'=>200,'arh'=>200,'caisse'=>403],'attendance'=>['rrh'=>200,'arh'=>200,'acc'=>403],
  'leaves'=>['arh'=>200,'com'=>403],'att_corrections'=>['arh'=>200,'mag'=>403],'hr_sheets'=>['arh'=>200],'hr_reports'=>['arh'=>200,'fin'=>403],'att_import'=>['arh'=>200,'caisse'=>403],
  'hr_settings'=>['rrh'=>200,'arh'=>403,'super'=>200],'attendance&mode=brut'=>['arh'=>200]];
foreach($routes as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})");
  if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"$rt en $w : aucune erreur PHP"); }
ok(str_contains($as['arh']->page('r=dashboard&home=1'),'Espace RH') && !str_contains($as['caisse']->page('r=dashboard&home=1'),'Espace RH'),'menu RH selon les permissions');

// Enregistrement des employés (agent RH)
$dept=(int)$db('SELECT id FROM departments WHERE active=1 ORDER BY id LIMIT 1')->fetchColumn()?:''; $shift=(int)$db('SELECT id FROM hr_shifts ORDER BY id LIMIT 1')->fetchColumn();
$hire=date('Y-m-01',strtotime('first day of -2 months'));
$emp=['action'=>'create','department_id'=>(string)$dept,'job_title'=>'Opérateur numérique','contract_type'=>'CDI','hire_date'=>$hire,'shift_id'=>(string)$shift,'salary'=>'200000'];
$n0=(int)$db('SELECT COUNT(*) FROM employees')->fetchColumn();
$P('arh','r=employees',$emp+['name'=>'Awa Test RH','phone'=>'+227 96 11 22 33','enroll_no'=>'E100','contract_type'=>'']); ok((int)$db('SELECT COUNT(*) FROM employees')->fetchColumn()===$n0,'type de contrat obligatoire');
$P('arh','r=employees',$emp+['name'=>'96112233','phone'=>'','enroll_no'=>'E100']); ok((int)$db('SELECT COUNT(*) FROM employees')->fetchColumn()===$n0,'un numéro saisi à la place du nom est refusé');
$P('arh','r=employees',$emp+['name'=>'Awa Test RH','phone'=>'+227 96 11 22 33','enroll_no'=>'E100']); ok((int)$db('SELECT COUNT(*) FROM employees')->fetchColumn()===$n0,'numéro déjà enregistré pour une autre personne : refusé, aucune fusion');
$P('arh','r=employees',$emp+['name'=>'Awa Test RH','phone'=>'+227 96 44 55 66','enroll_no'=>'E100']);
$E1=$db("SELECT e.*,p.full_name FROM employees e JOIN persons p ON p.id=e.person_id WHERE e.enroll_no='E100'")->fetch(); $e1=(int)$E1['id'];
ok($E1 && preg_match('/^EMP-\d{4}-\d{6}$/',$E1['number']) && $E1['full_name']==='Awa Test RH' && $E1['user_id']===null && (int)$E1['created_by']===$U['arh'],'employé enregistré sans compte BMS, matricule attribué');
ok($E1['salary']===null,'agent RH : le salaire saisi est ignoré (permission hr.salary)');
ok($audited('hr.employee_create',$E1['number'].'%') && (int)$db("SELECT COUNT(*) FROM hr_events WHERE employee_id=? AND kind='embauche'",[$e1])->fetchColumn()===1,'embauche journalisée et inscrite à l’historique');
$P('arh','r=employees',$emp+['name'=>'Doublon Enrôlement','phone'=>'','enroll_no'=>'E100']); ok((int)$db("SELECT COUNT(*) FROM employees WHERE enroll_no='E100'")->fetchColumn()===1 && (int)$db('SELECT COUNT(*) FROM employees')->fetchColumn()===$n0+1,'numéro d’enrôlement unique');
$P('arh','r=employees',$emp+['name'=>'Moussa Test RH','phone'=>'','enroll_no'=>'E101','contract_type'=>'CDD']); $e2=(int)$db("SELECT id FROM employees WHERE enroll_no='E101'")->fetchColumn();
$P('arh','r=employees',$emp+['name'=>'Responsable Test RH','phone'=>'','enroll_no'=>'E102']); $e3=(int)$db("SELECT id FROM employees WHERE enroll_no='E102'")->fetchColumn();
$db('UPDATE employees SET user_id=? WHERE id=?',[$U['rrh'],$e3]);   // dossier du responsable RH lui-même
ok($e2 && $e3 && str_contains($as['arh']->page('r=employees&q=Test+RH'),'Moussa Test RH'),'liste du personnel avec recherche');

// Informations autorisées, affectation et salaire
$P('arh',"r=employee&id=$e1",['action'=>'admin','id'=>$e1,'national_id'=>'NE-123456','id_expires'=>date('Y-m-d',strtotime('+10 days')),'address'=>'Niamey','emergency_contact'=>'Frère : +22790000000','email'=>'awa@exemple.ne']);
$X=$db('SELECT e.*,p.email FROM employees e JOIN persons p ON p.id=e.person_id WHERE e.id=?',[$e1])->fetch();
ok($X['national_id']==='NE-123456' && $X['address']==='Niamey' && $X['email']==='awa@exemple.ne' && $audited('hr.employee_update',"%#$e1 : %national_id%"),'agent RH : informations administratives mises à jour et journalisées');
$P('arh',"r=employee&id=$e1",['action'=>'assign','id'=>$e1,'job_title'=>'Directeur','status'=>'Actif','contract_type'=>'CDI']); ok($as['arh']->code===403 && $db('SELECT job_title FROM employees WHERE id=?',[$e1])->fetchColumn()==='Opérateur numérique','agent RH : affectation réservée au responsable');
$P('arh',"r=employee&id=$e1",['action'=>'salary','id'=>$e1,'salary'=>'900000','reason'=>'x']); ok($as['arh']->code===403 && $db('SELECT salary FROM employees WHERE id=?',[$e1])->fetchColumn()===null,'agent RH : salaire non modifiable');
$P('arh',"r=employee&id=$e1",['action'=>'enroll','id'=>$e1,'enroll_no'=>'E555']); ok($db('SELECT enroll_no FROM employees WHERE id=?',[$e1])->fetchColumn()==='E100','agent RH : un numéro d’enrôlement existant n’est pas changé');
$P('rrh',"r=employee&id=$e2",['action'=>'assign','id'=>$e2,'department_id'=>(string)$dept,'job_title'=>'Graphiste','shift_id'=>(string)$shift,'contract_type'=>'CDD','contract_end'=>date('Y-m-d',strtotime('+20 days')),'status'=>'Actif']);
ok($db('SELECT job_title FROM employees WHERE id=?',[$e2])->fetchColumn()==='Graphiste' && $audited('hr.employee_assign',"%#$e2 : %Fonction%Graphiste%"),'responsable RH : affectation journalisée avec l’ancien et le nouveau');
$P('rrh',"r=employee&id=$e1",['action'=>'salary','id'=>$e1,'salary'=>'250 000','reason'=>'Embauche confirmée']);
ok((int)$db('SELECT salary FROM employees WHERE id=?',[$e1])->fetchColumn()===250000 && $audited('hr.salary_change',"%#$e1 : Embauche confirmée") && !$audited('hr.salary_change','%250%'),'salaire modifié ; montant absent du journal d’audit');
ok(str_contains($as['rrh']->page("r=employee&id=$e1"),'250 000 FCFA') && !str_contains($as['arh']->page("r=employee&id=$e1"),'250 000') && str_contains($as['arh']->body,'Révision de salaire (confidentiel)'),'salaire visible du seul responsable RH');
$P('rrh',"r=employee&id=$e3",['action'=>'salary','id'=>$e3,'salary'=>'999999','reason'=>'Auto']); ok($db('SELECT salary FROM employees WHERE id=?',[$e3])->fetchColumn()===null && $audited('access.denied','%salary%propre dossier'),'responsable RH : pas de modification de son propre salaire');
$P('rrh',"r=employee&id=$e1",['action'=>'assign','id'=>$e1,'status'=>'Sorti','job_title'=>'Opérateur numérique','contract_type'=>'CDI','shift_id'=>(string)$shift,'department_id'=>(string)$dept]); ok($db('SELECT status FROM employees WHERE id=?',[$e1])->fetchColumn()==='Actif','sortie refusée sans date ni motif');

// Documents
$as['arh']->page("r=employee&id=$e1"); $as['arh']->upload("r=employee&id=$e1",['action'=>'doc','id'=>$e1,'kind'=>'contrat','expires_on'=>date('Y-m-d',strtotime('+5 days'))],'contrat-awa.pdf','%PDF-contrat');
$F=$db('SELECT * FROM attachments WHERE employee_id=?',[$e1])->fetch(); $fid=(int)($F['id']??0);
ok($F && $F['kind']==='contrat' && $F['quote_id']===null && $audited('hr.document_add',"#$e1 contrat%"),'document classé dans le dossier et journalisé');
$as['arh']->upload("r=employee&id=$e1",['action'=>'doc','id'=>$e1,'kind'=>'autre'],'script.php','<?php'); ok((int)$db('SELECT COUNT(*) FROM attachments WHERE employee_id=?',[$e1])->fetchColumn()===1,'type de document non autorisé refusé');
$as['rrh']->req("r=hr_file&id=$fid"); ok($as['rrh']->code===200 && $as['rrh']->body==='%PDF-contrat' && $audited('hr.document_download',"#$e1 %"),'téléchargement d’un document RH journalisé');
$as['caisse']->req("r=hr_file&id=$fid"); ok($as['caisse']->code===403,'document RH refusé hors RH');
$as['super']->req("r=attachment&id=$fid"); ok($as['super']->code===404,'document RH non servi par la route des fichiers de dossier');
$as['super']->req("r=cash_exit_file&id=$fid"); ok($as['super']->code===404,'document RH non servi par la route des justificatifs de caisse');
$h=$as['rrh']->page('r=hr'); ok(str_contains($h,'Pièce d’identité expirant sous 30 jours') && str_contains($h,'Fin de contrat sous 30 jours') && str_contains($h,'Contrat signé non classé'),'suivi des dossiers administratifs : échéances et pièces manquantes');

// API des terminaux : jeton, refus journalisé, doublons, aucune biométrie
$db("INSERT INTO attendance_devices(agency_id,name,serial,token_hash) VALUES(1,'Terminal test','TST-001',?)",[hash('sha256','jeton-secret')]); $dev=(int)$db("SELECT id FROM attendance_devices WHERE serial='TST-001'")->fetchColumn();
$push=function(array $hd,?string $body,string $m='POST') use($base){ $c=curl_init("$base/index.php?r=att_push"); curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$m,CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$hd)]+($body!==null?[CURLOPT_POSTFIELDS=>$body]:[]));
  $b=(string)curl_exec($c); $code=curl_getinfo($c,CURLINFO_RESPONSE_CODE); curl_close($c); return [$code,json_decode($b,true)]; };
$d1=date('Y-m-d',strtotime('first monday of last month')); $d2=date('Y-m-d',strtotime("$d1 +1 day")); $d3=date('Y-m-d',strtotime("$d1 +2 days")); $d4=date('Y-m-d',strtotime("$d1 +3 days"));
$batch=json_encode(['punches'=>[['enroll'=>'E100','time'=>"$d1 08:05:00",'type'=>'in','template'=>'AAAABBBB'],['enroll'=>'E100','time'=>"$d1 12:00:00"],['enroll'=>'E100','time'=>"$d1 13:00:00"],['enroll'=>'E100','time'=>"$d1 17:30:00",'type'=>'out'],
  ['enroll'=>'E100','time'=>"$d2 08:25:00"],['enroll'=>'E100','time'=>"$d2 10:00:00"],['enroll'=>'E100','time'=>"$d2 17:00:00"],['enroll'=>'E100','time'=>"$d4 08:00:00"],
  ['enroll'=>'E999','time'=>"$d1 08:00:00"],['enroll'=>'E100','time'=>'pas une date'],['enroll'=>'E100','time'=>date('Y-m-d H:i:s',strtotime('+2 days'))]]]);
$np=fn()=>(int)$db('SELECT COUNT(*) FROM att_punches')->fetchColumn(); $p0=$np();
[$c]=$push(['X-Device-Serial: TST-001'],$batch); ok($c===401 && $np()===$p0 && $audited('attendance.push_denied','TST-001%'),'API : envoi sans jeton refusé et journalisé');
[$c]=$push(['X-Device-Serial: TST-001','Authorization: Bearer faux'],$batch); ok($c===401 && $np()===$p0,'API : mauvais jeton refusé');
[$c]=$push(['X-Device-Serial: TST-001','Authorization: Bearer jeton-secret'],null,'GET'); ok($c===405,'API : POST obligatoire');
[$c,$j]=$push(['X-Device-Serial: TST-001','Authorization: Bearer jeton-secret'],'{"x":1}'); ok($c===422 && $np()===$p0,'API : format invalide refusé');
[$c,$j]=$push(['X-Device-Serial: tst-001','Authorization: Bearer jeton-secret'],$batch);
ok($c===200 && ($j['inserted']??0)===9 && ($j['rejected']??0)===2 && ($j['unknown']??0)===1 && $np()===$p0+9,'API : pointages reçus, horodatages invalides ou futurs rejetés');
ok($db('SELECT last_seen_at FROM attendance_devices WHERE id=?',[$dev])->fetchColumn()!==null && $audited('attendance.push','TST-001 lot%'),'API : synchronisation du terminal datée et journalisée');
ok(!$db("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME LIKE '%template%' OR COLUMN_NAME LIKE '%biometr%' OR COLUMN_NAME LIKE '%fingerprint%')")->fetchColumn(),'aucune donnée biométrique stockée (aucune colonne prévue)');
[$c,$j]=$push(['X-Device-Serial: TST-001','X-Device-Token: jeton-secret'],$batch); ok($c===200 && ($j['inserted']??-1)===0 && ($j['duplicates']??0)===9 && $np()===$p0+9,'API : renvoi du même lot sans doublon');
ok((int)$db("SELECT COUNT(*) FROM att_punches WHERE enroll_no='E999' AND employee_id IS NULL")->fetchColumn()===1,'pointage d’un numéro inconnu conservé, non rattaché');

// Import de fichier (secours)
$fd=fn($d)=>date('d/m/Y',strtotime($d));
$csv="Matricule;Date;Etat\nE101;{$fd($d1)} 07:58;Entrée\nE101;{$fd($d1)} 17:02;Sortie\nE101;mauvaise date;in\n";
$as['arh']->page('r=att_import'); $as['arh']->upload('r=att_import',[],'pointages.csv',$csv);
ok((int)$db("SELECT COUNT(*) FROM att_punches WHERE enroll_no='E101' AND source='fichier'")->fetchColumn()===2 && $audited('attendance.import','%pointages.csv : 2 nouveau(x), 0 doublon(s), 1 rejeté(s)'),'import CSV : pointages ajoutés, ligne invalide rejetée, lot journalisé');
$as['arh']->upload('r=att_import',[],'pointages.csv',$csv); ok((int)$db("SELECT COUNT(*) FROM att_punches WHERE enroll_no='E101'")->fetchColumn()===2,'import CSV rejoué sans doublon');
$as['caisse']->page('r=dashboard'); $as['caisse']->upload('r=att_import',[],'p.csv',$csv); ok($as['caisse']->code===403,'import refusé sans permission');
$as['arh']->upload('r=att_import',[],'p.exe',$csv); ok(str_contains($as['arh']->page('r=att_import'),'Fichier CSV ou TXT attendu'),'import : extension contrôlée');

// Calcul des présences (horaire 8 h – 17 h, pause 60 min, tolérance 10 min, heures sup dès 30 min)
$sheet=fn()=>$as['arh']->page("r=attendance&mode=employe&id=$e1&month=".substr($d1,0,7));
$h=$sheet(); $row=fn(string $h,string $d)=>preg_match('#<tr[^>]*><td>'.$d.'(.*?)</tr>#s',$h,$m)?$m[1]:'';
ok(str_contains($row($h,$d1),'Présent') && str_contains($row($h,$d1),'8 h 25') && !str_contains($row($h,$d1),'min'),"jour 1 : présent, 8 h 25 travaillées (pauses déduites), arrivée dans la tolérance");
ok(str_contains($row($h,$d2),'Retard') && str_contains($row($h,$d2),'25 min') && str_contains($row($h,$d2),'Nombre de pointages impair'),'jour 2 : retard de 25 min, pointage parasite signalé');
ok(str_contains($row($h,$d3),'Absent'),'jour 3 : absence (jour ouvré sans pointage ni congé)');
ok(str_contains($row($h,$d4),'Sortie manquante'),'jour 4 : sortie manquante');
ok(str_contains($as['arh']->page("r=attendance&day=$d2&status=Retard"),'Awa Test RH'),'vue journée : filtre des retards');
ok(str_contains($as['arh']->page("r=attendance&mode=brut&unknown=1&from=$d1&to=$d1"),'E999'),'pointages bruts non rattachés consultables');

// Corrections : préparées par l'agent, validées par le responsable, originaux intacts
$raw=fn()=>md5(json_encode($db('SELECT id,employee_id,enroll_no,punched_at,kind,source,device_id FROM att_punches ORDER BY id')->fetchAll()));
$r0=$raw(); $bad=(int)$db("SELECT id FROM att_punches WHERE enroll_no='E100' AND punched_at=?",["$d2 10:00:00"])->fetchColumn();
$P('arh',"r=att_corrections&employee=$e1&day=$d4",['action'=>'prepare','employee_id'=>$e1,'day'=>$d4,'kind'=>'ajout','time'=>'17:00','reason'=>'Oubli de badge à la sortie']);
$c1=(int)$db('SELECT MAX(id) FROM att_corrections')->fetchColumn(); $C=fn($id)=>$db('SELECT * FROM att_corrections WHERE id=?',[$id])->fetch();
ok($C($c1)['status']==='Préparée' && (int)$C($c1)['prepared_by']===$U['arh'] && $audited('attendance.correction_prepare',"#$c1 %"),'correction préparée et journalisée');
$P('arh',"r=att_corrections&employee=$e1&day=$d2",['action'=>'prepare','employee_id'=>$e1,'day'=>$d2,'kind'=>'annulation','punch_id'=>$bad,'reason'=>'Pointage parasite']); $c2=(int)$db('SELECT MAX(id) FROM att_corrections')->fetchColumn();
$P('arh',"r=att_corrections&employee=$e1&day=$d2",['action'=>'prepare','employee_id'=>$e1,'day'=>$d2,'kind'=>'annulation','punch_id'=>$bad,'reason'=>'Doublon']); ok((int)$db('SELECT MAX(id) FROM att_corrections')->fetchColumn()===$c2,'un pointage ne fait l’objet que d’une correction');
$P('arh','r=att_corrections',['action'=>'validate','id'=>$c1]); ok($as['arh']->code===403 && $C($c1)['status']==='Préparée','agent RH : ne valide pas');
$P('rrh','r=att_corrections',['action'=>'refuse','id'=>$c1,'note'=>'']); ok($C($c1)['status']==='Préparée','refus sans motif impossible');
$P('rrh','r=att_corrections',['action'=>'validate','id'=>$c1]); $P('rrh','r=att_corrections',['action'=>'validate','id'=>$c2]);
ok($C($c1)['status']==='Validée' && $C($c2)['status']==='Validée' && (int)$C($c1)['decided_by']===$U['rrh'] && $audited('attendance.correction_validate',"#$c1 %"),'corrections validées par le responsable, journalisées');
ok($raw()===$r0,'les pointages originaux des terminaux ne sont jamais modifiés');
$h=$sheet(); ok(!str_contains($row($h,$d4),'Sortie manquante') && str_contains($row($h,$d4),'17:00*') && !str_contains($row($h,$d2),'impair'),'présences recalculées avec les corrections validées');
ok(str_contains($as['arh']->page("r=attendance&mode=brut&from=$d2&to=$d2"),"neutralisé (correction #$c2)"),'le pointage neutralisé reste visible dans les données brutes');
$P('rrh',"r=att_corrections&employee=$e1&day=$d3",['action'=>'prepare','employee_id'=>$e1,'day'=>$d3,'kind'=>'ajout','time'=>'08:00','reason'=>'Test séparation']); $c3=(int)$db('SELECT MAX(id) FROM att_corrections')->fetchColumn();
$P('rrh','r=att_corrections',['action'=>'validate','id'=>$c3]); ok($C($c3)['status']==='Préparée' && $audited('attendance.correction_refused',"#$c3 : séparation%"),'séparation des fonctions : on ne valide pas sa propre préparation');
$P('rrh','r=att_corrections',['action'=>'cancel','id'=>$c3]); ok($C($c3)['status']==='Annulée','correction retirée par son auteur');

// Congés et absences justifiées
$nl=fn()=>(int)$db('SELECT COUNT(*) FROM hr_leaves')->fetchColumn(); $l0=$nl();
$as['arh']->page('r=leaves'); $as['arh']->upload('r=leaves',['action'=>'record','employee_id'=>$e2,'type'=>'Maladie','start_date'=>$d3,'end_date'=>$d4,'reason'=>'Certificat médical'],'certificat.pdf','%PDF-cert');
$L=$db('SELECT * FROM hr_leaves WHERE employee_id=? ORDER BY id DESC LIMIT 1',[$e2])->fetch(); $lid=(int)$L['id'];
ok($nl()===$l0+1 && $L['status']==='Demandée' && (int)$L['days']===2 && (int)$db('SELECT COUNT(*) FROM attachments WHERE leave_id=?',[$lid])->fetchColumn()===1 && $audited('hr.leave_record',"#$lid %"),'demande de congé reçue avec justificatif, jours ouvrés calculés');
$P('arh','r=leaves',['action'=>'record','employee_id'=>$e2,'type'=>'Congé annuel','start_date'=>$d4,'end_date'=>$d4]); ok($nl()===$l0+1,'chevauchement de congés refusé');
ok(str_contains($as['rrh']->page('r=dashboard&home=1'),'Congés à valider') && !str_contains($as['arh']->page('r=dashboard&home=1'),'Congés à valider'),'tableau de bord : congé à valider signalé au responsable RH seulement');
$P('arh','r=leaves',['action'=>'validate','id'=>$lid]); ok($as['arh']->code===403 && $db('SELECT status FROM hr_leaves WHERE id=?',[$lid])->fetchColumn()==='Demandée','agent RH : ne valide pas un congé');
$P('rrh','r=leaves',['action'=>'validate','id'=>$lid]); ok($db('SELECT status FROM hr_leaves WHERE id=?',[$lid])->fetchColumn()==='Validée' && $audited('hr.leave_validate',"#$lid %"),'congé validé par le responsable et journalisé');
$h=$as['arh']->page("r=attendance&mode=employe&id=$e2&month=".substr($d1,0,7)); ok(str_contains($row($h,$d3),'Congé') && !str_contains($row($h,$d3),'Absent'),'jour de congé validé : pas d’absence');
$P('arh','r=leaves',['action'=>'cancel','id'=>$lid,'note'=>'x']); ok($as['arh']->code===403,'agent RH : un congé validé n’est annulé que par le responsable');
$P('arh','r=leaves',['action'=>'record','employee_id'=>$e3,'type'=>'Congé annuel','start_date'=>date('Y-m-d',strtotime('+30 days')),'end_date'=>date('Y-m-d',strtotime('+31 days'))]); $l3=(int)$db('SELECT MAX(id) FROM hr_leaves')->fetchColumn();
$P('rrh','r=leaves',['action'=>'validate','id'=>$l3]); ok($db('SELECT status FROM hr_leaves WHERE id=?',[$l3])->fetchColumn()==='Demandée' && $audited('hr.leave_refused',"#$l3 : séparation%"),'responsable RH : pas de validation de son propre congé');

// Feuilles de présence mensuelles
$m=substr($d1,0,7);
$P('arh','r=hr_sheets',['action'=>'prepare','month'=>date('Y-m')]); ok(!(int)$db('SELECT COUNT(*) FROM att_sheets WHERE month=?',[date('Y-m')])->fetchColumn(),'feuille du mois en cours refusée');
$P('arh','r=hr_sheets',['action'=>'prepare','month'=>$m]); $S=$db('SELECT * FROM att_sheets WHERE month=? AND agency_id=1',[$m])->fetch(); $sid=(int)$S['id'];
$L1=$db('SELECT * FROM att_sheet_lines WHERE sheet_id=? AND employee_id=?',[$sid,$e1])->fetch();
ok($S['status']==='Préparée' && $L1 && (int)$L1['late_count']>=1 && (int)$L1['absent_days']>=1 && (int)$L1['present_days']>=3 && $audited('attendance.sheet_prepare',"#$sid $m%"),'feuille préparée : totaux par employé');
$P('arh','r=hr_sheets',['action'=>'validate','id'=>$sid]); ok($as['arh']->code===403,'agent RH : ne valide pas la feuille');
$P('rrh','r=hr_sheets',['action'=>'validate','id'=>$sid]); ok($db('SELECT status FROM att_sheets WHERE id=?',[$sid])->fetchColumn()==='Validée' && $audited('attendance.sheet_validate',"#$sid %"),'feuille validée par le responsable');
$P('arh','r=hr_sheets',['action'=>'prepare','month'=>$m]); ok($db('SELECT status FROM att_sheets WHERE id=?',[$sid])->fetchColumn()==='Validée' && (int)$db('SELECT prepared_by FROM att_sheets WHERE id=?',[$sid])->fetchColumn()===$U['arh'],'feuille validée figée (pas de recalcul)');
$as['arh']->req("r=hr_sheets&id=$sid&format=csv"); ok($as['arh']->code===200 && str_starts_with($as['arh']->body,"\xEF\xBB\xBF") && str_contains($as['arh']->body,$E1['number']),'export CSV de la feuille');

// Rapports et exports
$q="r=hr_reports&from=$m-01&to=".date('Y-m-t',strtotime("$m-01")).'&sec[]=mensuel&sec[]=departements&sec[]=retards&sec[]=absences&sec[]=heures_sup&sec[]=effectifs';
$h=$as['arh']->page($q); ok(str_contains($h,$E1['number']) && str_contains($h,'Rapport par département') && str_contains($h,'Heures supplémentaires') && str_contains($h,'Exporter en CSV'),'rapports RH : mensuel, départements, retards, absences, heures sup, effectifs');
$as['arh']->req("$q&format=pdf"); ok($as['arh']->code===200 && str_starts_with($as['arh']->body,'%PDF'),'export PDF');
$as['arh']->req("$q&format=xlsx"); ok($as['arh']->code===200 && str_starts_with($as['arh']->body,'PK'),'export Excel');
$as['arh']->req("$q&format=csv"); ok($as['arh']->code===200 && str_contains($as['arh']->body,'Synthèse mensuelle par employé'),'export CSV');
ok($audited('hr.export','pdf %') && $audited('hr.export','csv %'),'exports RH journalisés');

// Paramètres et conservation limitée
$P('arh','r=hr_settings',['action'=>'params','retention_months'=>'6']); ok($as['arh']->code===403,'agent RH : paramètres RH interdits');
$P('rrh','r=hr_settings',['action'=>'shift_save','name'=>'Équipe du soir','start_time'=>'14:00','end_time'=>'22:00','break_minutes'=>'30','grace_minutes'=>'5','days'=>['1','2','3','4','5','6']]);
ok($db("SELECT work_days FROM hr_shifts WHERE name='Équipe du soir'")->fetchColumn()==='1,2,3,4,5,6' && $audited('hr.shift_save','%Équipe du soir%'),'horaire créé et journalisé');
$old=date('Y-m',strtotime('-30 months')); $db("INSERT INTO att_punches(employee_id,enroll_no,punched_at,source) VALUES(?,'E100',?,'fichier'),(NULL,'E998',?,'fichier')",[$e1,"$old-10 08:00:00","$old-10 08:00:00"]);
$db("INSERT INTO att_sheets(month,agency_id,status,prepared_by,decided_by) VALUES(?,1,'Validée',?,?)",[$old,$U['arh'],$U['rrh']]);
$P('rrh','r=hr_settings',['action'=>'purge','confirm'=>'non']); ok((int)$db('SELECT COUNT(*) FROM att_punches WHERE punched_at<?',["$old-11"])->fetchColumn()===2,'purge refusée sans confirmation');
$p1=$np(); $P('rrh','r=hr_settings',['action'=>'purge','confirm'=>'PURGER']);
ok(!(int)$db('SELECT COUNT(*) FROM att_punches WHERE punched_at<?',["$old-11"])->fetchColumn() && $np()===$p1-2 && $audited('attendance.purge','2 pointage(s)%'),'purge des pointages bruts au-delà de la durée de conservation, journalisée');
ok(str_contains($as['rrh']->page('r=hr'),'TST-001'),'tableau de bord RH : état des terminaux');
