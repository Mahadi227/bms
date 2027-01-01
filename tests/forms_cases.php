<?php
/* Formulaires au format des modèles papier BMS (migration 012) : fiche de transmission de travaux, bon de sortie direct, sortie de caisse à lignes.
   Inclus par tests/authz_test.php après machines_cases.php. */

echo "Bon de production : fiche de transmission de travaux\n";
$o5=$mkOrder('Commande confirmée');
$f=$as['prod']->page("r=production_new&quote=$o5");
ok(str_contains($f,'Tâches à exécuter') && str_contains($f,'name="work_types[]"') && str_contains($f,'Nombre à produire') && str_contains($f,'Enseigne lumineuse 3D') && !str_contains($f,'data-step'),'formulaire de création : rubriques du modèle papier, tâches pré-remplies (pas d’étapes)');
$P('prod','r=production_new',['quote_id'=>$o5,'department_id'=>$did,'priority'=>'2','due_date'=>date('Y-m-d',strtotime('+6 day')),'fiche'=>'1',
  'tasks'=>'Enseigne 3D façade','work_types'=>['Lettrage','Impression','Inventé'],'width'=>'250','width_unit'=>'cm','height'=>'1,2','height_unit'=>'m','other_dims'=>'Profondeur 8 cm','qty_to_produce'=>'2','instructions'=>'Rouge BMS','result'=>'Ignoré']);
$b5=(int)$db('SELECT MAX(id) FROM productions')->fetchColumn(); $p5=$pst($b5);
ok($p5['tasks']==='Enseigne 3D façade' && $p5['work_types']==='Lettrage,Impression' && (float)$p5['width']===250.0 && $p5['height_unit']==='m' && (float)$p5['height']===1.2 && (int)$p5['qty_to_produce']===2 && $p5['result']===null,
  'fiche enregistrée : travaux limités au paramétrage, dimensions et unités, résultat non saisissable à la création');
$v=$as['prod']->page("r=production&id=$b5");
ok(str_contains($v,'Modifier la fiche de transmission de travaux') && str_contains($v,'250 cm') && str_contains($v,'1,2 m'),'fiche visible et modifiable sur le bon');
foreach($db('SELECT id FROM production_steps WHERE production_id=?',[$b5])->fetchAll(PDO::FETCH_COLUMN) as $sid) $P('prod',"r=production&id=$b5",['id'=>$b5,'action'=>'assign','step_id'=>$sid,'operator_id'=>$U['op1']]);
$P('prod',"r=production&id=$b5",['id'=>$b5,'action'=>'validate']); ok($pst($b5)['status']==='Planifiée','bon planifié');
$edit=['id'=>$b5,'action'=>'edit','department_id'=>$did,'priority'=>'2','due_date'=>$p5['due_date'],'instructions'=>'Rouge BMS','fiche'=>'1','tasks'=>'Enseigne 3D façade','work_types'=>['Lettrage','Impression','Découpe'],
  'width'=>'250','width_unit'=>'cm','height'=>'1.2','height_unit'=>'m','other_dims'=>'Profondeur 8 cm','qty_to_produce'=>'3','result'=>''];
$P('prod',"r=production&id=$b5",$edit); ok($pst($b5)['qty_to_produce']==2,'bon validé : modification de la fiche sans motif refusée');
$P('prod',"r=production&id=$b5",$edit+['reason'=>'Client ajoute une pièce']);
ok((int)$pst($b5)['qty_to_produce']===3 && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND kind='modification' AND details LIKE '%Nombre à produire : 2 → 3%' AND details LIKE '%Travaux : Lettrage,Impression → Lettrage,Impression,Découpe%'",[$b5])->fetchColumn(),'modification de la fiche tracée (ancienne → nouvelle valeur, motif)');
$P('prod',"r=production&id=$b5",['id'=>$b5,'action'=>'edit','department_id'=>$did,'priority'=>'2','due_date'=>$p5['due_date'],'instructions'=>'Rouge BMS','reason'=>'Planification seule']);
ok($pst($b5)['tasks']==='Enseigne 3D façade' && (int)$pst($b5)['qty_to_produce']===3,'modification sans la fiche : rubriques de la fiche conservées (pas d’effacement implicite)');
$pp=$as['prod']->page("r=production&id=$b5&format=print");
ok(str_contains($pp,'BON DE PRODUCTION') && str_contains($pp,'FICHE DE TRANSMISSION DE TRAVAUX') && str_contains($pp,'chk on">Découpe') && str_contains($pp,'chk">Gravure') && str_contains($pp,'Signature responsable technique') && str_contains($pp,'AGENCE BMS SAS') && str_contains($pp,'NIF 99523/R'),
  'bon de production imprimable au modèle papier : travaux cochés, signatures, en-tête et pied légaux');

echo "Bon de sortie hors production (020 : plus de sortie directe)\n";
$mat=(int)$db("SELECT id FROM materials WHERE code='TOLE'")->fetchColumn(); $st0=(float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn();
$P('op1','r=stock',['action'=>'direct_exit','beneficiary'=>'Client X','reason'=>'Remise','material_id'=>[$mat],'qty'=>['1']]); ok($as['op1']->code===403,'opérateur : bon de sortie direct refusé');
$n=(int)$db('SELECT COUNT(*) FROM stock_exits')->fetchColumn();
$P('mag','r=stock',['action'=>'direct_exit','beneficiary'=>'Client X','reason'=>'Remise','material_id'=>[$mat],'qty'=>['1']]);
ok((int)$db('SELECT COUNT(*) FROM stock_exits')->fetchColumn()===$n && (float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()===$st0 && $as['mag']->loc==='stock_exits&new=1' && $audited('stock.exit_direct_refused','Client X%'),'sortie directe supprimée : aucune sortie sans demande validée');
ok(!str_contains($as['mag']->page('r=stock_exits'),'Sortie directe'),'plus de lien de sortie directe');
$P('acc','r=stock_exits',['action'=>'create','beneficiary_category'=>'Institution','beneficiary'=>'Hôtel Gaweye','department_id'=>'','reason'=>'Échantillons','observations'=>'','material_id'=>[$mat,$mat,''],'qty'=>['0,5','0.5',''],'submit'=>'1']);
$dm=$last('material_requests'); $P('mag',"r=stock_request&id=$dm",['id'=>$dm,'action'=>'validate']); $P('mag',"r=stock_request&id=$dm",['id'=>$dm,'action'=>'execute']);
$X=$db('SELECT * FROM stock_exits WHERE request_id=?',[$dm])->fetch();
ok($X && $X['production_id']===null && $X['beneficiary']==='Hôtel Gaweye' && preg_match('/^BS-\d{4}-\d{6}$/',$X['number']) && (float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()===$st0-1.0
  && (float)$db('SELECT SUM(qty) FROM stock_movements WHERE exit_id=?',[$X['id']])->fetchColumn()===-1.0,'sortie hors production après validation : numéro BS, lignes regroupées, stock décrémenté');
$bs=$as['mag']->page("r=stock_exit&id={$X['id']}");
ok(str_contains($bs,'BON DE SORTIE') && str_contains($bs,'Doit :') && str_contains($bs,'Hôtel Gaweye') && str_contains($bs,'RP Commercial et administratif') && str_contains($bs,'Assistance de direction') && str_contains($bs,'Tôle alu'),'bon de sortie imprimable au modèle papier');
$as['mag']->req("r=stock_exit&id={$X['id']}&format=pdf"); ok($as['mag']->code===200,'bon de sortie en PDF');

echo "Sortie de caisse à lignes\n";
if(!$db("SELECT 1 FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse2']])->fetchColumn()) $P('caisse2','r=register',['action'=>'open','float'=>'20000']);
ok(str_contains($as['caisse2']->page('r=register'),'TOTAL SORTIE DE CAISSE') && str_contains($as['caisse2']->body,'assets/forms.js'),'demande de sortie : tableau N° d’ordre / nature / montant avec total');
$P('caisse2','r=register',['action'=>'movement','kind'=>'depense','line_label'=>['Carburant groupe','',''],'line_amount'=>['','','']]);
$P('caisse2','r=register',['action'=>'movement','kind'=>'depense','line_label'=>['Carburant groupe','Ticket parking',''],'line_amount'=>['3000','','' ],'category'=>'Transport','beneficiary'=>'Garage Sahel']);
$c0=(int)$db('SELECT COUNT(*) FROM cash_movements')->fetchColumn();
$P('caisse2','r=register',['action'=>'movement','kind'=>'depense','amount'=>'1','reason'=>'x','line_label'=>['Carburant groupe','Ticket parking',''],'line_amount'=>['3 000','500',''],'category'=>'Transport','beneficiary'=>'Garage Sahel']);
$CM=$db('SELECT * FROM cash_movements WHERE id=?',[$last('cash_movements')])->fetch(); $cl=$db('SELECT position,label,amount FROM cash_movement_lines WHERE movement_id=? ORDER BY position',[$CM['id']])->fetchAll();
ok($c0===(int)$db("SELECT COUNT(*) FROM cash_movements WHERE id<?",[$CM['id']])->fetchColumn() && (int)$CM['amount']===3500 && $CM['reason']==='Carburant groupe ; Ticket parking' && count($cl)===2 && (int)$cl[1]['amount']===500 && (int)$cl[1]['position']===2,
  'lignes : total calculé par le serveur (montant saisi ignoré), motif, lignes numérotées ; ligne incomplète refusée');
$P('caisse2','r=register',['action'=>'movement','kind'=>'apport','line_label'=>['Fonds de caisse','',''],'line_amount'=>['10000','','']]); $ap=$last('cash_movements'); $P('fin','r=register',['action'=>'decide','id'=>$ap,'decision'=>'approve']);
$P('fin','r=register',['action'=>'decide','id'=>$CM['id'],'decision'=>'approve']); $as['caisse2']->page('r=register'); $as['caisse2']->req('r=register',['action'=>'disburse','id'=>$CM['id']]);
$cv=$as['caisse2']->page("r=cash_voucher&id={$CM['id']}");
ok(str_contains($cv,'Ticket parking') && str_contains($cv,'TOTAL SORTIE DE CAISSE') && str_contains($cv,'3 500 FCFA') && str_contains($cv,'Trois mille cinq cents francs CFA') && str_contains($cv,'Directeur général') && str_contains($cv,'Bénéficiaire'),'sortie de caisse imprimée : lignes, total, montant en lettres, signatures');

echo "Paramètres des documents\n";
$P('super','r=settings',['action'=>'general','company'=>'BMS','currency'=>'XOF','tax_label'=>'TVA','tax_rate'=>'19','validity'=>'30','legal_name'=>'AGENCE BMS SAS','nif'=>'99523/R-bis','work_types'=>'Panneau, Lettrage, Panneau']);
ok($db("SELECT v FROM settings WHERE k='company.nif'")->fetchColumn()==='99523/R-bis' && $audited('setting.update','company.nif%') && $db("SELECT v FROM settings WHERE k='production.work_types'")->fetchColumn()==='Panneau,Lettrage','paramètres : identifiants légaux tracés, types de travaux dédoublonnés');
