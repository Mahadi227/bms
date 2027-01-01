<?php
/* Scénarios Opérateur / Technicien (migration 009). Inclus par tests/authz_test.php après production_cases.php. */
$o3=$mkOrder('Commande confirmée');
$P('prod','r=production_new',['quote_id'=>$o3,'department_id'=>$did,'priority'=>'3','due_date'=>date('Y-m-d',strtotime('+3 day')),'instructions'=>'Découpe selon plan DXF fourni']); $b3=(int)$db('SELECT MAX(id) FROM productions')->fetchColumn();
$s3=$db('SELECT id FROM production_steps WHERE production_id=? ORDER BY position',[$b3])->fetchAll(PDO::FETCH_COLUMN);
foreach([$U['op1'],$U['op1'],$U['op2']] as $i=>$op) $P('prod',"r=production&id=$b3",['id'=>$b3,'action'=>'assign','step_id'=>$s3[$i],'operator_id'=>$op]);
$P('prod',"r=production&id=$b3",['id'=>$b3,'action'=>'validate']);
$as['prod']->page("r=production&id=$b3"); $as['prod']->upload('r=attachment',['quote_id'=>$o3,'production_id'=>$b3],'plan-o3.dxf','0\nSECTION');
$N3=$pst($b3)['number']; $step=fn(int $id)=>$db('SELECT * FROM production_steps WHERE id=?',[$id])->fetch();
$O=function(string $who,string $a,int $sid,array $extra=[]) use($P,$b3){ return $P($who,'r=operator',['id'=>$b3,'back'=>'operator','action'=>$a,'step_id'=>$sid]+$extra); };
$Op=function(string $who,string $a,int $sid,array $extra=[]) use(&$as,$b3){ $as[$who]->page('r=operator'); return $as[$who]->req('r=production',['id'=>$b3,'back'=>'operator','action'=>$a,'step_id'=>$sid]+$extra); };
ok($pst($b3)['status']==='Planifiée','bon prêt pour les opérateurs');

echo "Opérateur : accès (RBAC)\n";
ok($as['op1']->req('r=dashboard')->loc==='operator','opérateur arrive sur son espace');
foreach(['op1'=>200,'op2'=>200,'prod'=>200,'caisse'=>403,'agent'=>403,'acc'=>403,'mag'=>403,'dir'=>403] as $w=>$code){ $as[$w]->req('r=operator'); ok($as[$w]->code===$code,"GET operator en $w → $code (reçu {$as[$w]->code})"); if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"page operator en $w sans erreur PHP"); }
$b=$as['op1']->page('r=operator');
ok(str_contains($b,$N3) && str_contains($b,'Découpe selon plan DXF fourni') && str_contains($b,'plan-o3.dxf'),'opérateur : bon affecté, instructions et fichiers');
ok(!str_contains($b,'FCFA') && !str_contains($as['op1']->page("r=production&id=$b3"),'FCFA'),'aucun prix visible par l’opérateur');
$other=$pst((int)$db("SELECT MAX(id) FROM productions WHERE quote_id=? AND status<>'Annulée'",[$o2])->fetchColumn());
ok(!str_contains($b,$other['number']) && $as['op1']->req("r=production&id={$other['id']}")->code===404,'bon non affecté : invisible et inaccessible');
$att=(int)$db('SELECT MAX(id) FROM attachments WHERE quote_id=?',[$o3])->fetchColumn(); ok($as['op1']->page("r=attachment&id=$att")==="0\\nSECTION",'fichier du bon affecté téléchargeable');
foreach(['r=quotes'=>403,"r=quote&id=$o3"=>403,'r=services'=>403,'r=stock'=>403,'r=production_new'=>403,'r=pos'=>403] as $rt=>$code) ok($as['op1']->req($rt)->code===$code,"opérateur : $rt → $code");

echo "Restrictions sur le bon officiel\n";
foreach(['edit'=>['department_id'=>$did,'priority'=>'1','due_date'=>'2030-01-01','instructions'=>'pirate','reason'=>'x'],'validate'=>[],'cancel'=>['reason'=>'x'],'assign'=>['step_id'=>$s3[2],'operator_id'=>$U['op1']],'add_step'=>['name'=>'Pirate','reason'=>'x'],
  'qc'=>['result'=>'conforme'],'finish'=>[],'transmit'=>[],'rework'=>['reason'=>'x'],'material'=>['material'=>[$mat],'qty'=>['1'],'reason'=>'x']] as $a=>$extra){
  $P('op1',"r=production&id=$b3",['id'=>$b3,'action'=>$a]+$extra); ok($as['op1']->code===403,"opérateur : action « $a » refusée"); }
ok((int)$pst($b3)['priority']===3 && $db('SELECT operator_id FROM production_steps WHERE id=?',[$s3[2]])->fetchColumn()==$U['op2'],'bon officiel inchangé');
$rqn=(int)$db('SELECT COUNT(*) FROM material_requests')->fetchColumn();
$as['op1']->page('r=dashboard'); $as['op1']->req('r=stock',['action'=>'issue','id'=>$rqn]); ok($as['op1']->code===403,'opérateur : sortie de stock refusée');
$as['op1']->page('r=dashboard'); $as['op1']->req('r=services',['action'=>'price','id'=>1,'price'=>'1']); ok($as['op1']->code===403 && (int)$db('SELECT unit_price FROM services WHERE id=1')->fetchColumn()===100000,'opérateur : prix non modifiables');

echo "Cycle de la tâche et traçabilité\n";
$Op('op2','step_accept',$s3[0]); ok($as['op2']->code===403 && $step($s3[0])['status']==='À faire','tâche d’un autre opérateur : acceptation refusée');
$Op('op1','step_accept',$s3[0]); $S=$step($s3[0]);
ok($S['status']==='Acceptée' && $S['accepted_at'] && $S['updated_by']==$U['op1'] && $S['updated_at'] && $as['op1']->loc==='operator','tâche acceptée : auteur, date et heure enregistrés');
ok((bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND user_id=? AND details LIKE '%acceptée' AND created_at IS NOT NULL",[$b3,$U['op1']])->fetchColumn() && $audited('production.step',"$N3 %acceptée"),'acceptation tracée dans l’historique et le journal');
$Op('op1','step_done',$s3[0]); ok($step($s3[0])['status']==='Acceptée','fin refusée avant démarrage');
$Op('op1','step_start',$s3[0]); ok($step($s3[0])['status']==='En cours' && $step($s3[0])['started_at'] && $pst($b3)['status']==='En cours','démarrage signalé, bon « En cours »');
$Op('op1','step_progress',$s3[0],['progress'=>'150','note'=>'Découpe à moitié']); $S=$step($s3[0]);
ok((int)$S['progress']===99 && $S['note']==='Découpe à moitié' && (bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND user_id=? AND details LIKE '%progression 99 %'",[$b3,$U['op1']])->fetchColumn(),'progression mise à jour (bornée) et tracée');
$Op('op1','report',$s3[0],['kind'=>'difficulté','content'=>'']); ok(!(int)$db('SELECT COUNT(*) FROM task_reports')->fetchColumn(),'signalement vide refusé');
$Op('op1','report',$s3[0],['kind'=>'difficulté','content'=>'Fraise usée']); $Op('op1','report',$s3[0],['kind'=>'matériel','content'=>'2 plaques alu supplémentaires']);
ok((int)$db("SELECT COUNT(*) FROM task_reports WHERE user_id=? AND status='Ouvert'",[$U['op1']])->fetchColumn()===2 && (bool)$db("SELECT 1 FROM notifications WHERE user_id=? AND message LIKE 'Difficulté%'",[$U['prod']])->fetchColumn(),'difficulté et besoin de matériel signalés, responsable notifié');
ok((int)$db('SELECT COUNT(*) FROM material_requests')->fetchColumn()===$rqn,'besoin de matériel : aucune demande ni sortie de stock officielle créée');
$rep=(int)$db("SELECT id FROM task_reports WHERE kind='matériel'")->fetchColumn();
$P('op1',"r=production&id=$b3",['id'=>$b3,'action'=>'report_close','report_id'=>$rep]); ok($as['op1']->code===403,'opérateur : traitement des signalements refusé');
$P('prod',"r=production&id=$b3",['id'=>$b3,'action'=>'report_close','report_id'=>$rep,'response'=>'Demande DM envoyée au magasin']);
ok($db('SELECT status FROM task_reports WHERE id=?',[$rep])->fetchColumn()==='Traité' && str_contains($as['op1']->page('r=operator'),'Demande DM envoyée au magasin'),'signalement traité, réponse visible par l’opérateur');
$Op('op1','step_done',$s3[0]); ok($step($s3[0])['status']==='Terminée' && (int)$step($s3[0])['progress']===100,'tâche déclarée terminée');
$Op('op1','step_start',$s3[1]); $Op('op1','step_done',$s3[1]);
$as['op1']->page('r=operator'); $as['op1']->req('r=production',['id'=>$b3,'back'=>'operator','action'=>'to_qc']); ok($pst($b3)['status']==='En cours','soumission au contrôle refusée tant qu’une étape est ouverte');
$Op('op2','step_start',$s3[2]); $Op('op2','step_done',$s3[2]);
ok(str_contains($as['op1']->page('r=operator'),'Soumettre au contrôle qualité'),'travail prêt à soumettre signalé');
$as['caisse']->page('r=dashboard'); $as['caisse']->req('r=production',['id'=>$b3,'action'=>'to_qc']); ok($as['caisse']->code===403,'soumission refusée hors production');
$as['op1']->page('r=operator'); $as['op1']->req('r=production',['id'=>$b3,'back'=>'operator','action'=>'to_qc']);
ok($pst($b3)['status']==='Contrôle qualité' && $qst($o3)==='Contrôle' && $as['op1']->loc==='operator','opérateur : travail soumis au contrôle qualité');
ok((bool)$db("SELECT 1 FROM production_events WHERE production_id=? AND user_id=? AND details LIKE '% → Contrôle qualité'",[$b3,$U['op1']])->fetchColumn(),'soumission tracée avec son auteur');
ok((bool)$db("SELECT 1 FROM notifications WHERE user_id=? AND message LIKE '%soumis au contrôle qualité'",[$U['prod']])->fetchColumn(),'contrôle qualité notifié');
$P('op1',"r=production&id=$b3",['id'=>$b3,'action'=>'qc','result'=>'conforme']); ok($as['op1']->code===403 && $pst($b3)['qc_status']===null,'opérateur : validation du contrôle qualité refusée');
$P('prod',"r=production&id=$b3",['id'=>$b3,'action'=>'qc','result'=>'non_conforme','reason'=>'Bords à reprendre']);
ok(!(int)$db("SELECT COUNT(*) FROM production_steps WHERE production_id=? AND (status<>'À faire' OR progress<>0 OR accepted_at IS NOT NULL)",[$b3])->fetchColumn() && str_contains($as['op1']->page('r=notifications'),'Bords à reprendre'),'reprise : tâches à réaccepter, opérateur notifié');
ok((int)$db("SELECT COUNT(*) FROM production_events WHERE production_id=? AND kind='étape' AND user_id IS NOT NULL AND created_at IS NOT NULL",[$b3])->fetchColumn()===(int)$db("SELECT COUNT(*) FROM production_events WHERE production_id=? AND kind='étape'",[$b3])->fetchColumn(),'chaque changement de statut a un auteur et un horodatage');

echo "Historique personnel\n";
$h=$as['op1']->page('r=operator'); ok(str_contains($h,'Mon historique de production') && str_contains($h,'acceptée') && str_contains($h,'Fraise usée'),'historique personnel : actions et signalements');
ok(!str_contains($as['op2']->page('r=operator'),'Fraise usée'),'historique strictement personnel');
ok(str_contains($as['op1']->page('r=history'),'production.step'),'journal personnel des actions');
foreach($db('SELECT path FROM attachments')->fetchAll(PDO::FETCH_COLUMN) as $f) @unlink("$root/storage/attachments/".basename($f));
