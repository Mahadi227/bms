<?php
/* Scénarios Machines et équipements (migration 011). Inclus par tests/authz_test.php après operator_cases.php. */
$mach=fn(string $code)=>$db('SELECT * FROM machines WHERE code=?',[$code])->fetch();
$mev=fn(int $mid,string $kind)=>$db('SELECT * FROM machine_events WHERE machine_id=? AND kind=? ORDER BY id DESC LIMIT 1',[$mid,$kind])->fetch();

echo "Machines : accès\n";
foreach(['machines'=>['prod'=>200,'super'=>200,'dir'=>200,'op1'=>403,'caisse'=>403,'mag'=>403,'agent'=>403]] as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})"); if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"page $rt en $w sans erreur PHP"); }
ok(str_contains($as['prod']->page('r=dashboard&home=1'),'>Machines<') && !str_contains($as['op1']->page('r=operator'),'href="?r=machines"'),'menu Machines : visible selon les droits');

echo "Parc : enregistrement\n";
$P('dir','r=machines',['action'=>'create','code'=>'X-1','name'=>'Test']); ok($as['dir']->code===403 && !$mach('X-1'),'directeur : consultation seule, création refusée');
$P('prod','r=machines',['action'=>'create','code'=>'cnc-01','name'=>'Fraiseuse CNC 1325','category'=>'Découpe CNC','brand'=>'Jinan','model'=>'1325','serial_no'=>'SN-7781','acquired_on'=>'2025-03-01','department_id'=>$did,'counter_unit'=>'heures','maintenance_days'=>'30']);
$C=$mach('CNC-01');
ok($C && $C['status']==='Disponible' && $C['next_maintenance']===date('Y-m-d',strtotime('+30 days')) && (int)$C['agency_id']===1 && $audited('machine.create','CNC-01%') && $mev((int)$C['id'],'etat'),'machine enregistrée : code normalisé, maintenance préventive planifiée, historique ouvert');
$n=(int)$db('SELECT COUNT(*) FROM machines')->fetchColumn();
$P('prod','r=machines',['action'=>'create','code'=>'CNC-01','name'=>'Doublon']); ok((int)$db('SELECT COUNT(*) FROM machines')->fetchColumn()===$n,'code machine unique');
$P('prod','r=machines',['action'=>'create','code'=>'Z-9','name'=>'Z','category'=>'Inventée']); ok(!$mach('Z-9'),'catégorie hors paramétrage refusée');
$P('prod','r=machines',['action'=>'create','code'=>'LAS-01','name'=>'Laser CO2','category'=>'Découpe laser']); $L=$mach('LAS-01');
$cid1=(int)$C['id']; $lid=(int)$L['id'];
ok(str_contains($as['prod']->page('r=machines&q=SN-7781'),'CNC-01') && !str_contains($as['prod']->body,'LAS-01'),'recherche par n° de série');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'edit','code'=>'CNC-01','name'=>'Fraiseuse CNC 1325','category'=>'Découpe CNC','brand'=>'Jinan','model'=>'1325 Pro','serial_no'=>'SN-7781','acquired_on'=>'2025-03-01','department_id'=>$did,'counter_unit'=>'heures','maintenance_days'=>'30']);
ok($mach('CNC-01')['model']==='1325 Pro' && str_contains((string)$mev($cid1,'modification')['description'],'1325 → 1325 Pro'),'modification tracée (ancienne → nouvelle valeur)');

echo "Affectation aux étapes de production\n";
$o4=$mkOrder('Commande confirmée');
$P('prod','r=production_new',['quote_id'=>$o4,'department_id'=>$did,'priority'=>'2','due_date'=>date('Y-m-d',strtotime('+5 day'))]); $b4=(int)$db('SELECT MAX(id) FROM productions')->fetchColumn();
$s4=$db('SELECT id FROM production_steps WHERE production_id=? ORDER BY position',[$b4])->fetchAll(PDO::FETCH_COLUMN);
foreach([$U['op1'],$U['op1'],$U['op2']] as $i=>$op) $P('prod',"r=production&id=$b4",['id'=>$b4,'action'=>'assign','step_id'=>$s4[$i],'operator_id'=>$op]);
$P('op1',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[0],'machine_id'=>$cid1]); ok($as['op1']->code===403,'opérateur : affectation de machine refusée');
$P('prod',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[0],'machine_id'=>$cid1]);
ok((int)$db('SELECT machine_id FROM production_steps WHERE id=?',[$s4[0]])->fetchColumn()===$cid1 && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND kind='affectation' AND details LIKE '%machine ∅ → CNC-01'",[$b4])->fetchColumn(),'machine disponible affectée à une étape, tracée sur le bon');
$P('prod',"r=production&id=$b4",['id'=>$b4,'action'=>'validate']); ok($pst($b4)['status']==='Planifiée','bon planifié');
$op=$as['op1']->page('r=operator'); ok(str_contains($op,'Machine : <b>CNC-01') && str_contains($op,'Signaler une panne sur CNC-01'),'espace opérateur : machine de la tâche et signalement de panne');
ok(str_contains($as['prod']->page("r=production&id=$b4&format=print"),'CNC-01 Fraiseuse'),'bon de production imprimable : machine utilisée');

echo "Pannes\n";
$as['op2']->page('r=operator'); $as['op2']->req('r=machine',['id'=>$cid1,'action'=>'breakdown','description'=>'Bruit','back'=>'operator']);
ok($as['op2']->code===404 && $mach('CNC-01')['status']==='Disponible','opérateur non affecté à la machine : signalement impossible');
$as['op1']->page('r=operator'); $as['op1']->req('r=machine',['id'=>$cid1,'action'=>'breakdown','description'=>'Broche bloquée','back'=>'operator']);
$pn=$mev($cid1,'panne');
ok($mach('CNC-01')['status']==='En panne' && $pn && preg_match('/^FM-\d{4}-\d{6}$/',$pn['number']) && $pn['status']==='Ouverte' && (int)$pn['user_id']===$U['op1'] && $as['op1']->loc==='operator','panne signalée par l’opérateur : machine indisponible, fiche numérotée');
ok((bool)$db("SELECT 1 FROM notifications WHERE user_id=? AND message LIKE 'Panne signalée sur CNC-01%'",[$U['prod']])->fetchColumn() && $audited('machine.breakdown',$pn['number'].'%'),'panne notifiée au responsable et journalisée');
ok($as['op1']->req("r=machine&id=$cid1")->code===404,'opérateur : pas de consultation du parc');

echo "Machine indisponible : affectation contrôlée\n";
$P('prod',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[1],'machine_id'=>$cid1]);
ok(!(int)$db('SELECT machine_id FROM production_steps WHERE id=?',[$s4[1]])->fetchColumn() && $audited('machine.assign_refused','CNC-01 (En panne)%'),'machine en panne : affectation refusée sans autorisation');
$P('super',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[1],'machine_id'=>$cid1,'reason'=>'']);
ok(!(int)$db('SELECT machine_id FROM production_steps WHERE id=?',[$s4[1]])->fetchColumn(),'dérogation sans motif refusée');
$P('super',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[1],'machine_id'=>$cid1,'reason'=>'Seule machine au format, réparation imminente']);
ok((int)$db('SELECT machine_id FROM production_steps WHERE id=?',[$s4[1]])->fetchColumn()===$cid1 && $audited('machine.override','CNC-01 (En panne)%') && (int)$mev($cid1,'derogation')['production_id']===$b4,'dérogation autorisée (machines.override) : motivée, tracée sur la machine et le bon');

echo "Maintenance\n";
$P('op1',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'maintenance','kind'=>'corrective','description'=>'x']); ok($as['op1']->code===403 && !$mev($cid1,'corrective'),'opérateur : ouverture de maintenance refusée');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'maintenance','kind'=>'corrective','description'=>'Remplacement roulement de broche','provider'=>'Atelier Méca Niamey','cost'=>'45 000']);
$mc=$mev($cid1,'corrective');
ok($mc && $mc['status']==='Ouverte' && (int)$mc['cost']===45000 && $mach('CNC-01')['status']==='En maintenance' && $mc['number']!==$pn['number'],'maintenance corrective ouverte : fiche FM distincte, machine en maintenance');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'status','status'=>'Disponible','reason'=>'Test']); ok($mach('CNC-01')['status']==='En maintenance','remise en service refusée tant qu’une intervention est ouverte');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'close_event','event_id'=>$mc['id'],'report'=>'']); ok($db('SELECT status FROM machine_events WHERE id=?',[$mc['id']])->fetchColumn()==='Ouverte','clôture sans compte rendu refusée');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'close_event','event_id'=>$mc['id'],'report'=>'Roulement changé, essais OK','cost'=>'52000']);
ok($db('SELECT status FROM machine_events WHERE id=?',[$mc['id']])->fetchColumn()==='Clôturée' && $mach('CNC-01')['status']==='En maintenance','une panne reste ouverte : machine toujours indisponible');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'close_event','event_id'=>$pn['id'],'report'=>'Panne résolue par FM corrective']);
$E=$db('SELECT * FROM machine_events WHERE id=?',[$mc['id']])->fetch();
ok($mach('CNC-01')['status']==='Disponible' && (int)$E['cost']===52000 && (int)$E['closed_by']===$U['prod'] && str_contains($E['description'],'Compte rendu : Roulement changé'),'interventions clôturées : coût final, auteur, machine de nouveau disponible');
$db("UPDATE machines SET next_maintenance=CURDATE() WHERE id=?",[$cid1]);
ok(str_contains($as['prod']->page('r=productions'),'Machines indisponibles') && str_contains($as['prod']->page('r=machines&due=1'),'CNC-01'),'alerte de maintenance préventive due');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'maintenance','kind'=>'preventive','description'=>'Graissage et contrôle courroies']); $pv=$mev($cid1,'preventive');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'close_event','event_id'=>$pv['id'],'report'=>'Fait']);
ok($mach('CNC-01')['next_maintenance']===date('Y-m-d',strtotime('+30 days')),'maintenance préventive clôturée : prochaine échéance replanifiée');
$sh=$as['prod']->page("r=machine_sheet&id={$mc['id']}");
ok(str_contains($sh,'FICHE DE MAINTENANCE') && str_contains($sh,$mc['number']) && str_contains($sh,'52 000') && str_contains($sh,'Atelier Méca Niamey') && $audited('machine.sheet_print',$mc['number']),'fiche de maintenance imprimable et journalisée');
ok($as['op1']->req("r=machine_sheet&id={$mc['id']}")->code===403,'fiche de maintenance refusée sans droit machines');
ok(str_contains($as['prod']->page("r=machine&id=$cid1"),'52 000') && str_contains($as['prod']->body,$N4=$pst($b4)['number']),'fiche machine : coûts de maintenance et historique d’utilisation');

echo "Compteurs, retrait du parc, tableaux de bord\n";
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'counter','value'=>'120']); $P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'counter','value'=>'50']);
ok((int)$mach('CNC-01')['counter']===120 && (int)$mev($cid1,'compteur')['counter_value']===120,'compteur relevé, jamais en arrière');
$P('prod',"r=machine&id=$cid1",['id'=>$cid1,'action'=>'toggle','reason'=>'Vente']); ok((int)$mach('CNC-01')['active']===1,'machine affectée à des étapes en cours : retrait refusé');
$P('prod',"r=machine&id=$lid",['id'=>$lid,'action'=>'toggle','reason'=>'Réformée']); ok((int)$mach('LAS-01')['active']===0,'machine retirée du parc (historique conservé)');
$P('prod',"r=production&id=$b4",['id'=>$b4,'action'=>'assign_machine','step_id'=>$s4[2],'machine_id'=>$lid]); ok(!(int)$db('SELECT machine_id FROM production_steps WHERE id=?',[$s4[2]])->fetchColumn(),'machine retirée : non affectable');
ok(str_contains($as['dir']->page('r=direction'),'État des machines'),'direction : état des machines');
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'XOF','address'=>'Niamey','phone'=>'+227 00','machine_cats'=>'Découpe CNC, Découpe laser, Impression grand format']);
ok($db("SELECT v FROM settings WHERE k='machines.categories'")->fetchColumn()==='Découpe CNC,Découpe laser,Impression grand format','catégories de machines configurables');
ok((int)$db('SELECT COUNT(*) FROM machine_events')->fetchColumn()===(int)$db('SELECT MAX(id) FROM machine_events')->fetchColumn(),'aucun événement machine supprimé');
