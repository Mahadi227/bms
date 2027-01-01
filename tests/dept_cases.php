<?php
/* Espace « Responsable de département » (migration 025) : accès, isolation par département et par agence, actions journalisées. Inclus par tests/authz_test.php. */
echo "Responsable de département – accès et isolation\n";
$pdo->exec("INSERT INTO departments(code,name) VALUES('DPA','Atelier Alpha'),('DPB','Atelier Bravo')");
$dA=(int)$db("SELECT id FROM departments WHERE code='DPA'")->fetchColumn(); $dB=(int)$db("SELECT id FROM departments WHERE code='DPB'")->fetchColumn();
$U['respA']=$mk('respa@t.ne','resp_departement',1); $U['respX']=$mk('respx@t.ne','resp_departement',2); $U['respN']=$mk('respn@t.ne','resp_departement',1);
$U['opA']=$mk('opa@t.ne','operateur',1); $U['opB']=$mk('opb@t.ne','operateur',1);
$pdo->exec("UPDATE users SET name='Ouvrier Alpha' WHERE id={$U['opA']}"); $pdo->exec("UPDATE users SET name='Ouvrier Bravo' WHERE id={$U['opB']}");
foreach(['respA'=>$dA,'respX'=>$dA,'opA'=>$dA,'opB'=>$dB] as $k=>$d) $pdo->exec("UPDATE users SET department_id=$d WHERE id={$U[$k]}");
foreach(['respA'=>'respa','respX'=>'respx','respN'=>'respn','opA'=>'opa','opB'=>'opb'] as $k=>$e) $as[$k]=(new Client($base))->login("$e@t.ne",$pw);
ok((bool)$db("SELECT 1 FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.code='resp_departement' AND p.code='dept.supervise'")->fetchColumn(),'025 : rôle « Responsable de département » avec la permission dept.supervise');

// Jeu : un bon par atelier (A en retard), étapes, signalements, demandes de sortie, demandes clients
$mkBp=function(string $no,int $dep,string $due) use($pdo,$cid,$U){ $pdo->prepare("INSERT INTO quotes(agency_id,customer_id,user_id,status,total,number) VALUES(1,?,?,'En cours',100000,?)")->execute([$cid,$U['agent'],"DV-$no"]); $q=(int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO productions(number,quote_id,agency_id,department_id,priority,due_date,status,created_by) VALUES(?,?,1,?,2,?,'Planifiée',?)")->execute([$no,$q,$dep,$due,$U['super']]); return (int)$pdo->lastInsertId(); };
$pA=$mkBp('BP-DEPT-A',$dA,date('Y-m-d',strtotime('-1 day'))); $pB=$mkBp('BP-DEPT-B',$dB,date('Y-m-d',strtotime('+5 day')));
$st=function(int $p,int $pos,string $n,?int $op) use($pdo){ $pdo->prepare('INSERT INTO production_steps(production_id,position,name,operator_id) VALUES(?,?,?,?)')->execute([$p,$pos,$n,$op]); return (int)$pdo->lastInsertId(); };
$sA1=$st($pA,1,'Découpe alpha',null); $sA2=$st($pA,2,'Assemblage alpha',$U['opA']); $sB1=$st($pB,1,'Impression bravo',$U['opB']);
$pdo->exec("INSERT INTO task_reports(production_id,step_id,user_id,kind,content) VALUES($pA,$sA2,{$U['opA']},'difficulté','Lame usée atelier alpha'),($pB,$sB1,{$U['opB']},'matériel','Encre manquante bravo')");
$tA=(int)$db("SELECT id FROM task_reports WHERE content LIKE 'Lame usée%'")->fetchColumn(); $tB=(int)$db("SELECT id FROM task_reports WHERE content LIKE 'Encre%'")->fetchColumn();
$pdo->exec("INSERT INTO materials(code,name,unit,stock) VALUES('DPT-MAT','Plaque test département','u',50)"); $mat=(int)$db("SELECT id FROM materials WHERE code='DPT-MAT'")->fetchColumn();
$mr=function(string $no,int $dep,int $by) use($pdo,$mat){ $pdo->prepare("INSERT INTO material_requests(number,agency_id,user_id,beneficiary_category,beneficiary,department_id,reason,status) VALUES(?,1,?,'Agent','Équipe',?,'Fabrication','Demandée')")->execute([$no,$by,$dep]);
  $id=(int)$pdo->lastInsertId(); $pdo->prepare('INSERT INTO material_request_items(request_id,material_id,qty) VALUES(?,?,4)')->execute([$id,$mat]); return $id; };
$mA=$mr('DM-DEPT-A',$dA,$U['opA']); $mB=$mr('DM-DEPT-B',$dB,$U['opB']); $mOwn=$mr('DM-DEPT-OWN',$dA,$U['respA']);
$pdo->exec("INSERT INTO requests(agency_id,customer_id,department_id,subject,channel,status,created_by) VALUES(1,$cid,$dA,'Demande atelier alpha','accueil','Nouvelle',{$U['acc']}),(1,$cid,$dB,'Demande atelier bravo','accueil','Nouvelle',{$U['acc']})");
$qA=(int)$db("SELECT id FROM requests WHERE subject='Demande atelier alpha'")->fetchColumn(); $qB=(int)$db("SELECT id FROM requests WHERE subject='Demande atelier bravo'")->fetchColumn();

$ra=$as['respA'];
foreach(['apercu','equipe','taches','incidents','validations','demandes','rapports'] as $t){ $b=$ra->page("r=dept&tab=$t");
  ok($ra->code===200 && !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b) && str_contains($b,'Atelier Alpha'),"onglet $t : page sans erreur PHP");
  ok(!str_contains($b,'FCFA'),"onglet $t : aucun montant affiché"); }
$b=$ra->page('r=dept'); ok(str_contains($b,'href="?r=dept"') && str_contains($b,'Mon département'),'lien « Mon département » dans le menu');
ok(str_contains($b,'BP-DEPT-A') && !str_contains($b,'BP-DEPT-B') && str_contains($b,'Découpe alpha'),'vue d’ensemble : bon en retard et tâche à affecter de son atelier seulement');
$b=$ra->page('r=dept&tab=taches'); ok(str_contains($b,'Assemblage alpha') && !str_contains($b,'Impression bravo') && !str_contains($b,'BP-DEPT-B'),'tâches : uniquement les étapes de son atelier');
ok(str_contains($b,'name="operator_id"') && preg_match('/name="operator_id">(?:(?!<\/select>).)*value="'.$U['opA'].'"/s',$b) && !str_contains($b,'<option value="'.$U['opB'].'"'),'tâches : affectation proposée aux seuls membres de l’équipe');
$b=$ra->page('r=dept&tab=equipe'); ok(str_contains($b,'Ouvrier Alpha') && !str_contains($b,'Ouvrier Bravo'),'équipe : membres de son département seulement');
$b=$ra->page('r=dept&tab=incidents'); ok(str_contains($b,'Lame usée atelier alpha') && !str_contains($b,'Encre manquante bravo'),'incidents : ceux de son atelier seulement');
$b=$ra->page('r=dept&tab=validations'); ok(str_contains($b,'DM-DEPT-A') && !str_contains($b,'DM-DEPT-B'),'validations : demandes de sortie de son département seulement');
$b=$ra->page('r=dept&tab=demandes'); ok(str_contains($b,'Demande atelier alpha') && !str_contains($b,'Demande atelier bravo'),'demandes : celles orientées vers son département seulement');
ok(str_contains($as['respN']->page('r=dept'),'Aucun département rattaché') && $as['respN']->code===200 && !str_contains($as['respN']->body,'BP-DEPT-A'),'sans département rattaché : message, aucune donnée');
ok($as['opA']->req('r=dept')->code===403 && $as['caisse']->req('r=dept')->code===403,'sans dept.supervise : espace refusé côté serveur');
$b=$as['respX']->page('r=dept&tab=taches'); ok($as['respX']->code===200 && !str_contains($b,'BP-DEPT-A') && !str_contains($as['respX']->page('r=dept&tab=incidents'),'Lame usée'),'autre agence, même département : aucune donnée de l’agence 1');

echo "Responsable de département – dossiers et actions\n";
ok($ra->req("r=production&id=$pA")->code===200 && $ra->req("r=production&id=$pB")->code===404,'bon de son atelier consultable, bon d’un autre atelier introuvable');
ok($ra->req('r=productions')->code===403,'liste et tableau de bord de la production non accordés');
ok($ra->req("r=request&id=$qA")->code===200 && $ra->req("r=request&id=$qB")->code===404,'demande client de son département consultable, autre département introuvable');
ok($ra->req("r=stock_request&id=$mA")->code===200 && str_contains($ra->body,'name="action" value="validate"') && $ra->req("r=stock_request&id=$mB")->code===404,'demande de sortie de son département : validation proposée ; autre département introuvable');
$ra->page('r=dept&tab=taches');
$ra->req('r=production',['action'=>'assign','id'=>$pA,'step_id'=>$sA1,'operator_id'=>$U['opB'],'back'=>'dept','tab'=>'taches']);
ok($ra->loc==='dept&tab=taches' && !$db("SELECT operator_id FROM production_steps WHERE id=$sA1")->fetchColumn() && str_contains($ra->page('r=dept&tab=taches'),'Opérateur invalide'),'affectation à un membre d’un autre département refusée (hors équipe)');
$ra->req('r=production',['action'=>'assign','id'=>$pA,'step_id'=>$sA1,'operator_id'=>$U['opA'],'back'=>'dept','tab'=>'taches']);
ok($ra->loc==='dept&tab=taches' && (int)$db("SELECT operator_id FROM production_steps WHERE id=$sA1")->fetchColumn()===$U['opA'],'affectation d’une étape à un membre de l’équipe, retour à l’espace');
ok($audited('production.assign','BP-DEPT-A Découpe alpha%responsable de département%') && (bool)$db("SELECT 1 FROM notifications WHERE user_id={$U['opA']} AND message LIKE '%Découpe alpha%'")->fetchColumn(),'affectation journalisée, membre prévenu');
$ra->req('r=production',['action'=>'assign','id'=>$pB,'step_id'=>$sB1,'operator_id'=>$U['opA']]); ok($ra->code===404 && (int)$db("SELECT operator_id FROM production_steps WHERE id=$sB1")->fetchColumn()===$U['opB'],'étape d’un autre atelier : rien modifié');
$ra->req('r=production',['action'=>'step_start','id'=>$pA,'step_id'=>$sA2,'back'=>'dept']);
ok($ra->loc==='dept&tab=taches' && $db("SELECT status FROM production_steps WHERE id=$sA2")->fetchColumn()==='En cours','démarrage d’une étape de l’équipe');
$ra->req('r=production',['action'=>'step_done','id'=>$pA,'step_id'=>$sA2,'back'=>'dept']);
ok($db("SELECT status FROM production_steps WHERE id=$sA2")->fetchColumn()==='Terminée' && $audited('production.step','BP-DEPT-A Assemblage alpha : terminée'),'validation de la fin d’étape, journalisée');
$ra->req('r=production',['action'=>'step_start','id'=>$pB,'step_id'=>$sB1]); ok($ra->code===404 && $db("SELECT status FROM production_steps WHERE id=$sB1")->fetchColumn()==='À faire','étape d’un autre atelier : avancement refusé');
foreach(['validate','to_qc','cancel'] as $a){ $ra->req('r=production',['action'=>$a,'id'=>$pA,'reason'=>'Test']); ok($ra->code===403,"bon de l’atelier : « $a » réservé à la production (403)"); }
$ra->req('r=production',['action'=>'report_close','id'=>$pA,'report_id'=>$tA,'response'=>'Lame changée','back'=>'dept','tab'=>'incidents']);
ok($ra->loc==='dept&tab=incidents' && $db("SELECT status FROM task_reports WHERE id=$tA")->fetchColumn()==='Traité' && $audited('production.report_close','BP-DEPT-A signalement #'.$tA.'%'),'incident traité depuis l’espace, journalisé');
$ra->req('r=production',['action'=>'report_close','id'=>$pB,'report_id'=>$tB]); ok($ra->code===404 && $db("SELECT status FROM task_reports WHERE id=$tB")->fetchColumn()==='Ouvert','incident d’un autre atelier : refusé');
$ra->page("r=stock_request&id=$mA"); $ra->req('r=stock_request',['action'=>'validate','id'=>$mA]);
ok($db("SELECT status FROM material_requests WHERE id=$mA")->fetchColumn()==='Validée' && $audited('stock_exit.validate','DM-DEPT-A%'),'demande de sortie de son département validée, journalisée');
$ra->req('r=stock_request',['action'=>'validate','id'=>$mOwn]); ok($db("SELECT status FROM material_requests WHERE id=$mOwn")->fetchColumn()==='Demandée','sa propre demande : validation refusée (séparation des tâches)');
$ra->req('r=stock_request',['action'=>'validate','id'=>$mB]); ok($ra->code===404 && $db("SELECT status FROM material_requests WHERE id=$mB")->fetchColumn()==='Demandée','demande d’un autre département : refusée');
$ra->req('r=stock_request',['action'=>'prepare','id'=>$mA]); ok($ra->code===403,'préparation magasin non accordée');
$ra->page('r=dept&tab=taches'); $ra->req('r=dept',['action'=>'priority','id'=>$pA,'priority'=>4]);
ok((int)$db("SELECT priority FROM productions WHERE id=$pA")->fetchColumn()===4 && $audited('dept.priority','BP-DEPT-A : Priorité : Normale → Urgente') && (bool)$db("SELECT 1 FROM production_events WHERE production_id=$pA AND details LIKE 'Priorité : Normale → Urgente%'")->fetchColumn(),'priorité d’un bon de l’atelier modifiée, journalisée et historisée');
$ra->req('r=dept',['action'=>'priority','id'=>$pB,'priority'=>4]); ok($ra->code===403 && (int)$db("SELECT priority FROM productions WHERE id=$pB")->fetchColumn()===2,'priorité d’un bon d’un autre atelier : refusée');
$ra->req('r=dept',['action'=>'priority','id'=>$pA,'priority'=>9]); ok(str_contains($ra->page('r=dept&tab=taches'),'Priorité invalide') && (int)$db("SELECT priority FROM productions WHERE id=$pA")->fetchColumn()===4,'priorité invalide ignorée');
$ra->req('r=dept&tab=rapports&format=csv');
ok($ra->code===200 && str_contains($ra->body,'Étapes terminées') && str_contains($ra->body,'Ouvrier Alpha') && !str_contains($ra->body,'Ouvrier Bravo') && $audited('dept.report.export','Atelier Alpha%'),'rapport de performance exporté (son équipe), journalisé');
ok(str_contains($ra->page('r=dept&tab=validations'),'Mes dernières actions journalisées') && str_contains($ra->body,'Incident traité'),'validations : historique de ses actions');

echo "Responsable de département – notifications\n";
$as['opA']->page("r=production&id=$pA"); $as['opA']->req('r=production',['action'=>'report','id'=>$pA,'step_id'=>$sA1,'kind'=>'difficulté','content'=>'Panne scie alpha']);
ok((bool)$db("SELECT 1 FROM notifications WHERE user_id={$U['respA']} AND message LIKE 'Difficulté signalé(e) sur BP-DEPT-A%'")->fetchColumn() && !$db("SELECT 1 FROM notifications WHERE user_id={$U['respX']} AND message LIKE '%BP-DEPT-A%'")->fetchColumn(),'incident signalé : responsable de l’atelier prévenu (pas celui d’une autre agence)');
$as['racc']->page('r=request_new'); $as['racc']->req('r=request_new',['action'=>'create','customer_id'=>$cid,'subject'=>'Nouvelle demande pour alpha','channel'=>'accueil','department_id'=>$dA]);
ok((bool)$db("SELECT 1 FROM notifications WHERE user_id={$U['respA']} AND message LIKE '%pour le département Atelier Alpha%'")->fetchColumn(),'nouvelle demande orientée vers le département : responsable prévenu');
