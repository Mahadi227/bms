<?php
/* Scénarios Responsable production, opérateurs, magasin (migration 008). Inclus par tests/authz_test.php après cash_cases.php. */
$U['prod']=$mk('prod@t.ne','production',1); $U['op1']=$mk('op1@t.ne','operateur',1); $U['op2']=$mk('op2@t.ne','operateur',1); $U['mag']=$mk('mag@t.ne','magasinier',1);
foreach(['prod','op1','op2','mag'] as $k){ $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
$pst=fn(int $id)=>$db('SELECT * FROM productions WHERE id=?',[$id])->fetch();
$qst=fn(int $id)=>$db('SELECT status FROM quotes WHERE id=?',[$id])->fetchColumn();
$mkOrder=function(string $status) use($pdo,$cid,$U){ $pdo->prepare("INSERT INTO quotes(agency_id,customer_id,user_id,status,total,number) VALUES(1,?,?,?,500000,?)")->execute([$cid,$U['agent'],$status,'DV-PR-'.mt_rand(1000,9999)]);
  $q=(int)$pdo->lastInsertId(); $pdo->prepare("INSERT INTO quote_items(quote_id,service_id,label,qty,unit_price) VALUES(?,1,'Enseigne lumineuse 3D',2,250000)")->execute([$q]); return $q; };
$o1=$mkOrder('Commande confirmée'); $o2=$mkOrder('Commande confirmée'); $oDraft=$mkOrder('Brouillon');
$did=(int)$db("SELECT id FROM departments WHERE code='PROD'")->fetchColumn();

echo "Production : accès\n";
ok($as['prod']->req('r=dashboard')->loc==='productions','responsable production arrive sur la production');
$routes=['productions'=>['prod'=>200,'op1'=>200,'dir'=>200,'super'=>200,'mag'=>403,'caisse'=>403,'agent'=>403,'acc'=>403],
  'production_new'=>['prod'=>200,'super'=>200,'dir'=>403,'op1'=>403],'stock'=>['mag'=>200,'prod'=>200,'dir'=>200,'op1'=>403,'caisse'=>403,'agent'=>403],'notifications'=>['op1'=>200,'caisse'=>200]];
foreach($routes as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})"); if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"page $rt en $w sans erreur PHP"); }
ok(str_contains($as['prod']->page('r=productions'),'DV-PR-'),'commandes acceptées à planifier listées');

echo "Bon de production : création et planification\n";
$P('prod','r=production_new',['quote_id'=>$oDraft]); ok(!(int)$db('SELECT COUNT(*) FROM productions WHERE quote_id=?',[$oDraft])->fetchColumn() && $audited('production.refused',"#$oDraft%"),'production refusée sur une commande non autorisée');
$P('op1','r=production_new',['quote_id'=>$o1]); ok($as['op1']->code===403,'opérateur : création de bon refusée');
$P('prod','r=production_new',['quote_id'=>$o1,'priority'=>'3','instructions'=>"Lettres alu 3D\nFixation murale"]); $b1=(int)$db('SELECT MAX(id) FROM productions')->fetchColumn(); $B=$pst($b1);
ok($B && $B['quote_id']==$o1 && preg_match('/^BP-\d{4}-000001$/',$B['number']) && $B['status']==='Brouillon' && (int)$db('SELECT COUNT(*) FROM production_steps WHERE production_id=?',[$b1])->fetchColumn()===3 && $as['prod']->loc==="production&id=$b1",'bon créé : numéro automatique, étapes par défaut');
$P('prod','r=production_new',['quote_id'=>$o1]); ok((int)$db('SELECT COUNT(*) FROM productions WHERE quote_id=?',[$o1])->fetchColumn()===1,'un seul bon actif par commande');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'validate']); ok($pst($b1)['status']==='Brouillon','validation refusée sans atelier ni échéance');
$yesterday=date('Y-m-d',strtotime('-1 day'));
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'edit','department_id'=>$did,'priority'=>'4','due_date'=>$yesterday,'instructions'=>"Lettres alu 3D\nFixation murale"]);
ok($pst($b1)['department_id']==$did && (int)$pst($b1)['priority']===4,'affectation à l’atelier, priorité et délai');
$steps=$db('SELECT id FROM production_steps WHERE production_id=? ORDER BY position',[$b1])->fetchAll(PDO::FETCH_COLUMN);
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'validate']); ok($pst($b1)['status']==='Brouillon','validation refusée tant que des étapes n’ont pas d’opérateur');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'assign','step_id'=>$steps[0],'operator_id'=>$U['caisse']]); ok(!$db('SELECT operator_id FROM production_steps WHERE id=?',[$steps[0]])->fetchColumn(),'affectation refusée à un non-opérateur');
foreach([$U['op1'],$U['op1'],$U['op2']] as $i=>$op) $P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'assign','step_id'=>$steps[$i],'operator_id'=>$op]);
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'validate']); $B=$pst($b1);
ok($B['status']==='Planifiée' && $B['validated_by']==$U['prod'],'bon validé et planifié');
ok(str_contains($as['op1']->page('r=notifications'),$B['number']) && !(int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$U['op1']])->fetchColumn(),'opérateur notifié (notification lue à la consultation)');
ok(str_contains($as['dir']->page('r=direction'),"Bon de production {$B['number']} en retard"),'retard signalé à la direction (échéance dépassée)');
ok(str_contains($as['prod']->page('r=productions&late=1'),$B['number']),'filtre des bons en retard');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'edit','department_id'=>$did,'priority'=>'4','due_date'=>date('Y-m-d',strtotime('+5 day')),'instructions'=>'x']);
ok($pst($b1)['due_date']===$yesterday,'bon validé : modification refusée sans motif');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'edit','department_id'=>$did,'priority'=>'4','due_date'=>date('Y-m-d',strtotime('+5 day')),'instructions'=>"Lettres alu 3D\nFixation murale",'reason'=>'Report demandé par le client']);
ok($pst($b1)['due_date']!==$yesterday && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND kind='modification' AND reason='Report demandé par le client' AND details LIKE 'Échéance%'",[$b1])->fetchColumn(),'modification d’un bon validé tracée avec motif et ancienne valeur');

echo "Exécution, contrôle qualité, reprise\n";
ok(str_contains($as['op1']->page('r=productions'),'Mes tâches') && str_contains($as['op1']->body,$B['number']),'opérateur : ses tâches');
ok($as['caisse']->req("r=production&id=$b1")->code===403,'caissier : bon de production inaccessible');
$P('op2',"r=production&id=$b1",['id'=>$b1,'action'=>'step_start','step_id'=>$steps[0]]); ok($as['op2']->code===403,'opérateur : étape d’un autre refusée');
$P('op1',"r=production&id=$b1",['id'=>$b1,'action'=>'step_start','step_id'=>$steps[0]]);
ok($pst($b1)['status']==='En cours' && $qst($o1)==='En cours','démarrage : bon et commande « En cours »');
$P('agent',"r=quote&id=$o1",['action'=>'advance','id'=>$o1]); ok($qst($o1)==='En cours','commercial : avancement manuel bloqué, piloté par la production');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'to_qc']); ok($pst($b1)['status']==='En cours','contrôle refusé tant que des étapes sont ouvertes');
$run=function() use($P,$b1,$steps){ $P('op1',"r=production&id=$b1",['id'=>$b1,'action'=>'step_start','step_id'=>$steps[0]]); $P('op1',"r=production&id=$b1",['id'=>$b1,'action'=>'step_done','step_id'=>$steps[0]]);
  foreach([[$steps[1],'op1'],[$steps[2],'op2']] as [$s,$w]){ $P($w,"r=production&id=$b1",['id'=>$b1,'action'=>'step_start','step_id'=>$s]); $P($w,"r=production&id=$b1",['id'=>$b1,'action'=>'step_done','step_id'=>$s]); } };
$run(); ok(!(int)$db("SELECT COUNT(*) FROM production_steps WHERE production_id=? AND status<>'Terminée'",[$b1])->fetchColumn(),'suivi des étapes : toutes terminées');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'to_qc']); ok($pst($b1)['status']==='Contrôle qualité' && $qst($o1)==='Contrôle','transmission au contrôle qualité');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'finish']); ok($pst($b1)['status']==='Contrôle qualité','fin de production refusée sans contrôle conforme');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'qc','result'=>'non_conforme','reason'=>'']); ok($pst($b1)['status']==='Contrôle qualité','non-conformité sans motif refusée');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'qc','result'=>'non_conforme','reason'=>'Soudure visible']); $B=$pst($b1);
ok($B['status']==='Reprise' && (int)$B['rework_count']===1 && $B['qc_status']==='Non conforme' && $qst($o1)==='En cours' && !(int)$db("SELECT COUNT(*) FROM production_steps WHERE production_id=? AND status<>'À faire'",[$b1])->fetchColumn(),'reprise avec motif : étapes rouvertes, commande revenue « En cours »');
ok((bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND reason='Soudure visible'",[$b1])->fetchColumn() && $audited('production.rework','%Soudure visible'),'reprise tracée');
$run(); $P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'to_qc']); $P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'qc','result'=>'conforme']);
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'transmit']); ok($pst($b1)['status']==='Contrôle qualité','transmission refusée avant validation de fin');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'finish']); ok($pst($b1)['status']==='Terminée' && $pst($b1)['finished_by']==$U['prod'],'validation de fin de production');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'transmit']); ok($pst($b1)['status']==='Transmise' && $qst($o1)==='Prête','transmission à l’accueil : commande « Prête »');
ok((bool)$db('SELECT 1 FROM notifications WHERE user_id=? AND link=?',[$U['racc'],'deliveries'])->fetchColumn(),'accueil notifié pour la livraison');
$P('racc',"r=quote&id=$o1",['action'=>'deliver','id'=>$o1,'delivered_to'=>'','mode'=>'retrait']); ok($pst($b1)['status']==='Transmise','livraison non confirmée sans destinataire');
$P('racc',"r=quote&id=$o1",['action'=>'deliver','id'=>$o1,'delivered_to'=>'Moussa Diallo','mode'=>'livraison']);
ok($pst($b1)['status']==='Livrée' && $qst($o1)==='Livrée' && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND kind='livraison'",[$b1])->fetchColumn(),'livraison confirmée répercutée sur le bon');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'rework','reason'=>'x']); ok($pst($b1)['status']==='Livrée','reprise impossible après livraison');

/* 016 : clôture / archivage, permissions fines, libellés du workflow */
ok((int)$db("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE r.code='production' AND p.code IN('production.create','production.edit','production.assign','production.close')")->fetchColumn()===4
  && !$db("SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE r.code='operateur' AND p.code LIKE 'production.c%'")->fetchColumn(),'016 : permissions fines accordées aux seuls détenteurs de production.manage');
$P('op1',"r=production&id=$b1",['id'=>$b1,'action'=>'close']); ok($as['op1']->code===403 && $pst($b1)['status']==='Livrée','opérateur : clôture refusée');
$h=$as['prod']->page("r=production&id=$b1"); ok(str_contains($h,'Clôturer et archiver') && str_contains($h,'>Livré</span>'),'bon livré : libellé du cahier et action de clôture');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'close','reason'=>'Dossier complet']);
ok($pst($b1)['status']==='Clôturée' && $pst($b1)['closed_by']==$U['prod'] && $audited('production.status','% Livrée → Clôturée%') && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND details='Livrée → Clôturée' AND reason='Dossier complet'",[$b1])->fetchColumn(),'clôture : statut, auteur, historique et journal');
$P('prod',"r=production&id=$b1",['id'=>$b1,'action'=>'close']); ok($db("SELECT COUNT(*) FROM production_events WHERE production_id=? AND details='Livrée → Clôturée'",[$b1])->fetchColumn()==1,'clôture non rejouable');
$bn=$pst($b1)['number']; ok(!str_contains($as['prod']->page('r=productions'),$bn) && str_contains($as['prod']->page('r=productions&status=archives'),$bn),'bon clôturé : retiré des actifs, visible dans les archives');
echo "Matières premières et bons de sortie\n";
$P('prod','r=materials',['action'=>'material','code'=>'tole','name'=>'Tôle alu 1 mm','unit'=>'m²']); ok($as['prod']->code===403,'responsable production : catalogue de stock non modifiable');
$P('mag','r=materials',['action'=>'material','code'=>'tole','name'=>'Tôle alu 1 mm','unit'=>'m²','min_stock'=>'3']); $mat=(int)$db("SELECT id FROM materials WHERE code='TOLE'")->fetchColumn(); ok($mat>0,'magasin : article créé');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Autre','notes'=>'','material_id'=>[$mat],'qty'=>['10']]); ok((float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==0.0 && !(int)$db('SELECT COUNT(*) FROM stock_receipts')->fetchColumn(),'entrée sans motif refusée');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Autre','notes'=>'BL fournisseur 42','material_id'=>[$mat],'qty'=>['10']]); $br=(int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn(); ok((float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==0.0,'réception en brouillon : stock inchangé');
$P('mag',"r=stock_receipt&id=$br",['id'=>$br,'action'=>'validate']); ok((float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==10.0,'entrée en stock (réception validée)');
$P('prod','r=production_new',['quote_id'=>$o2]); $b2=(int)$db('SELECT MAX(id) FROM productions')->fetchColumn();
$P('prod',"r=production&id=$b2",['id'=>$b2,'action'=>'material','material'=>[$mat],'qty'=>['4'],'reason'=>'']); ok(!(int)$db('SELECT COUNT(*) FROM material_requests WHERE production_id=?',[$b2])->fetchColumn(),'demande de matières sans justification refusée');
$P('prod',"r=production&id=$b2",['id'=>$b2,'action'=>'material','material'=>[$mat],'qty'=>['4'],'reason'=>'Habillage caisson']); $rq=(int)$db('SELECT MAX(id) FROM material_requests')->fetchColumn();
ok(preg_match('/^DM-\d{4}-000001$/',(string)$db('SELECT number FROM material_requests WHERE id=?',[$rq])->fetchColumn()) && (bool)$db('SELECT 1 FROM notifications WHERE user_id=? AND link=?',[$U['mag'],'stock'])->fetchColumn(),'demande de matières numérotée, magasin notifié');
$P('op1','r=stock',['action'=>'issue','id'=>$rq]); ok($as['op1']->code===403,'opérateur : bon de sortie refusé');
$P('mag','r=stock',['action'=>'issue','id'=>$rq]); $x=$db('SELECT * FROM stock_exits WHERE request_id=?',[$rq])->fetch();
ok($x && preg_match('/^BS-\d{4}-000001$/',$x['number']) && str_contains($x['justification'],'Habillage caisson') && (float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==6.0 && $db('SELECT status FROM material_requests WHERE id=?',[$rq])->fetchColumn()==='Servie','bon de sortie justifié, stock décrémenté, demande servie');
ok((float)$db('SELECT qty FROM stock_movements WHERE exit_id=?',[$x['id']])->fetchColumn()==-4.0,'mouvement de sortie rattaché au bon');
ok(str_starts_with($as['mag']->page("r=stock_exit&id={$x['id']}&format=pdf"),'%PDF') && str_contains($as['prod']->page("r=stock_exit&id={$x['id']}"),$x['number']),'bon de sortie imprimable et PDF');
$P('prod',"r=production&id=$b2",['id'=>$b2,'action'=>'material','material'=>[$mat],'qty'=>['100'],'reason'=>'Grand format']); $rq2=(int)$db('SELECT MAX(id) FROM material_requests')->fetchColumn();
$P('mag','r=stock',['action'=>'issue','id'=>$rq2]); ok($db('SELECT status FROM material_requests WHERE id=?',[$rq2])->fetchColumn()==='Demandée' && (float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==6.0,'sortie refusée si stock insuffisant');
$P('mag','r=stock',['action'=>'refuse','id'=>$rq2,'reason'=>'']); ok($db('SELECT status FROM material_requests WHERE id=?',[$rq2])->fetchColumn()==='Demandée','refus sans motif impossible');
$P('mag','r=stock',['action'=>'refuse','id'=>$rq2,'reason'=>'Rupture fournisseur']); ok($db('SELECT status FROM material_requests WHERE id=?',[$rq2])->fetchColumn()==='Refusée','demande refusée avec motif');
$P('mag','r=stock_adjustments',['action'=>'propose','material_id'=>$mat,'qty_counted'=>'2','reason'=>'Inventaire mensuel']); $aj=(int)$db('SELECT MAX(id) FROM stock_adjustments')->fetchColumn(); ok($aj>0 && (float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==6.0,'ajustement proposé : stock inchangé avant approbation');
$P('prod','r=stock_adjustments',['action'=>'approve','id'=>$aj]); ok((float)$db('SELECT stock FROM materials WHERE id=?',[$mat])->fetchColumn()==2.0 && (float)$db("SELECT qty FROM stock_movements WHERE kind='ajustement' AND material_id=?",[$mat])->fetchColumn()==-4.0,'inventaire : écart tracé après approbation par un autre responsable');
ok(str_contains($as['dir']->page('r=direction'),'Stock bas'),'direction : alerte de stock bas');

echo "Fichiers, impression, annulation, archives\n";
$as['agent']->page("r=quote&id=$o2"); $as['agent']->upload('r=attachment',['quote_id'=>$o2],'maquette.pdf','%PDF-1.4 maquette');
$att=(int)$db('SELECT MAX(id) FROM attachments WHERE quote_id=?',[$o2])->fetchColumn(); ok($att>0 && $as['agent']->loc==="quote&id=$o2",'commercial : fichier client déposé sur le dossier');
$as['agent']->page("r=quote&id=$o2"); $as['agent']->upload('r=attachment',['quote_id'=>$o2],'script.php','<?php echo 1;'); ok((int)$db('SELECT COUNT(*) FROM attachments WHERE quote_id=?',[$o2])->fetchColumn()===1,'type de fichier dangereux refusé');
$as['caisse']->page('r=dashboard'); $as['caisse']->upload('r=attachment',['quote_id'=>$o2],'x.pdf','%PDF'); ok($as['caisse']->code===403,'dépôt de fichier refusé sans droit');
ok($as['prod']->page("r=attachment&id=$att")==='%PDF-1.4 maquette' && str_contains($as['prod']->page("r=production&id=$b2"),'maquette.pdf'),'production : fichiers clients consultables');
ok($as['caisse']->req("r=attachment&id=$att")->code===404 && $as['op1']->req("r=attachment&id=$att")->code===404,'fichier refusé hors périmètre');
$as['prod']->page("r=production&id=$b2"); $as['prod']->upload('r=attachment',['quote_id'=>$o2,'production_id'=>$b2],'plan.dxf','0\nSECTION'); ok((bool)$db("SELECT 1 FROM attachments WHERE production_id=? AND kind='technique'",[$b2])->fetchColumn(),'fichier technique joint au bon');
$bpPdf=$as['prod']->page("r=production&id=$b1&format=pdf"); $bpPrn=$as['prod']->page("r=production&id=$b1&format=print");
ok(str_starts_with($bpPdf,'%PDF') && str_contains($bpPrn,'BON DE PRODUCTION'),'bon de production PDF et imprimable');
ok(str_contains($bpPdf,'/Count 1 ') && str_contains($bpPrn,'data-one-page') && str_contains($bpPrn,'print.js'),'bon de production : PDF et version imprimable sur une seule page');
$P('prod',"r=production&id=$b2",['id'=>$b2,'action'=>'cancel','reason'=>'']); ok($pst($b2)['status']==='Brouillon','annulation sans motif refusée');
$P('prod',"r=production&id=$b2",['id'=>$b2,'action'=>'cancel','reason'=>'Commande regroupée']); ok($pst($b2)['status']==='Annulée' && (bool)$pst($b2),'annulation : bon conservé');
ok(str_contains($as['prod']->page('r=productions&status=all'),$pst($b2)['number']) && !str_contains($as['prod']->page('r=productions'),$pst($b2)['number']),'archives : bons clos consultables');
$P('prod','r=production_new',['quote_id'=>$o2]); ok((int)$db("SELECT COUNT(*) FROM productions WHERE quote_id=? AND status<>'Annulée'",[$o2])->fetchColumn()===1,'nouveau bon possible après annulation');
ok(str_contains($as['prod']->page("r=production&id=$b1"),'Historique du bon') && (int)$db('SELECT COUNT(*) FROM production_events WHERE production_id=?',[$b1])->fetchColumn()>=10,'historique complet du bon');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'delete','id'=>$U['op1']]); ok((bool)$db('SELECT 1 FROM users WHERE id=?',[$U['op1']])->fetchColumn(),'opérateur avec historique de production non supprimable');
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'modules','module'=>['pos','quotes','services','crm','reception']]);
ok($as['prod']->req('r=productions')->code===403 && $as['mag']->req('r=stock')->code===403,'module production coupé : refusé côté serveur');
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'modules','module'=>['pos','quotes','services','crm','reception','production']]); ok($as['prod']->req('r=productions')->code===200,'module production réactivé');

// Nettoyage des fichiers déposés par les tests
foreach($db('SELECT path FROM attachments')->fetchAll(PDO::FETCH_COLUMN) as $f) @unlink("$root/storage/attachments/".basename($f));
