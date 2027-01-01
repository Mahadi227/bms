<?php
/* Demandes – liste de gestion (responsables) : liste par défaut, filtres, pages, export, affectation et annulation groupées, modification. Inclus par tests/authz_test.php. */
echo "Demandes – liste de gestion\n";
$rm=(new Client($base))->login('racc@t.ne',$pw); $ag=$U['agent']; $ag2=$U['agent2'];
$db("INSERT INTO customers(agency_id,name,phone,kind) VALUES(1,'Client Liste Gestion','+227 94 55 55 01','prospect')"); $lc=(int)$db("SELECT id FROM customers WHERE name='Client Liste Gestion'")->fetchColumn();
$mkReq=function(string $subj,string $st='Nouvelle',?int $to=null,?int $by=null) use($db,$lc,$U){ $db("INSERT INTO requests(agency_id,customer_id,subject,channel,status,assigned_to,created_by) VALUES(1,$lc,".$GLOBALS['pdo']->quote($subj).",'accueil','$st',".($to?:'NULL').','.($by?:$U['acc']).')');
  return (int)$db('SELECT MAX(id) FROM requests')->fetchColumn(); };
$r1=$mkReq('Gestion bâche A'); $r2=$mkReq('Gestion bâche B'); $r3=$mkReq('Gestion déjà perdue','Perdue');

$l=$rm->page('r=requests');
ok($rm->code===200 && str_contains($l,'class="cl-table rq-list"') && str_contains($l,'data-bulk') && str_contains($l,'data-check-all') && str_contains($l,'requests.js'),'responsable : liste de gestion par défaut, sélection et actions groupées');
ok(str_contains($l,'Exporter (CSV)') && str_contains($l,'class="rq-chips"') && str_contains($l,'name="agent"') && str_contains($l,'value="'.$r1.'" form="rq-bulk"'),'responsable : export, filtres par statut et par agent, case par demande');
ok(str_contains($l,'href="?r=request_edit&amp;id='.$r1.'"') && !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$l),'responsable : lien « Modifier » par ligne, page sans erreur PHP');
ok(str_contains($rm->page('r=requests&view=board'),'class="rq-col ') && str_contains($rm->body,'class="on" aria-current="true">'),'responsable : tableau par statut toujours disponible');
$f=$rm->page('r=requests&status=Nouvelle&s=Gestion');
ok($rm->code===200 && str_contains($f,'Gestion bâche A') && !str_contains($f,'Gestion déjà perdue'),'filtre statut et recherche appliqués');
ok($rm->page('r=requests&p=999')!=='' && $rm->code===200,'page hors limites : dernière page affichée');
ok(str_contains($rm->page('r=requests&closed=1'),'Gestion déjà perdue') && !str_contains($rm->body,'data-bulk'),'clôturées : listées, sans actions groupées');
$rm->req('r=requests&format=csv&s=Gestion');
ok($rm->code===200 && str_starts_with($rm->body,"\xEF\xBB\xBF") && str_contains($rm->body,'N°;Date;Client;Téléphone;Objet') && str_contains($rm->body,'Gestion bâche A'),'export CSV des demandes filtrées');
ok((bool)$db("SELECT 1 FROM audit_log WHERE action='request.export'")->fetchColumn(),'export journalisé');

// Accueil (sans affectation) : tableau par défaut, liste en lecture seule, ni export ni action groupée
$a=$as['acc']; $b=$a->page('r=requests');
ok(str_contains($b,'class="rq-col ') && !str_contains($b,'Exporter (CSV)') && !str_contains($b,'data-bulk'),'accueil : tableau par défaut, sans export ni action groupée');
$b=$a->page('r=requests&view=list'); ok($a->code===200 && str_contains($b,'class="cl-table rq-list"') && !str_contains($b,'data-check-all'),'accueil : liste en lecture, sans sélection');
ok($a->req('r=requests&format=csv')->code===403,'accueil : export refusé côté serveur');
$a->page('r=requests'); $a->req('r=requests',['action'=>'bulk_assign','ids'=>[$r1],'assigned_to'=>$ag]);
ok($a->code===403 && !(int)$db("SELECT assigned_to FROM requests WHERE id=$r1")->fetchColumn(),'accueil : affectation groupée refusée côté serveur');

// Affectation groupée
$rm->page('r=requests'); $rm->req('r=requests',['action'=>'bulk_assign','ids'=>[$r1,$r2],'assigned_to'=>0,'back'=>'s=Gestion']);
ok($rm->loc==='requests&s=Gestion' && !(int)$db("SELECT COUNT(*) FROM requests WHERE id IN($r1,$r2) AND assigned_to IS NOT NULL")->fetchColumn(),'sans agent choisi : rien n’est affecté, retour avec les filtres');
ok(str_contains($rm->page('r=requests&s=Gestion'),'Choisissez l’agent'),'sans agent : message clair');
$rm->req('r=requests',['action'=>'bulk_assign','ids'=>['abc',[$r1]],'assigned_to'=>$ag]); ok(str_contains($rm->page('r=requests'),'Sélectionnez au moins une demande'),'identifiants invalides ignorés');
$rm->req('r=requests',['action'=>'bulk_assign','ids'=>[$r1,$r2,$r3],'assigned_to'=>$ag,'back'=>"view=list&evil=1\r\nX: y"]);
$st=$db("SELECT id,status,assigned_to FROM requests WHERE id IN($r1,$r2,$r3) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
ok((int)$st[0]['assigned_to']===$ag && (int)$st[1]['assigned_to']===$ag && $st[0]['status']==='Affectée' && !$st[2]['assigned_to'],'affectation groupée : demandes ouvertes affectées, demande clôturée laissée');
ok($rm->loc==='requests&view=list','retour : seules les clés connues sont reprises');
ok(str_contains($m=$rm->page('r=requests'),'2 demandes affectées.') && str_contains($m,"#$r3 demande clôturée"),'bilan : affectées et non traitées avec la raison');
ok((int)$db("SELECT COUNT(*) FROM audit_log WHERE action='request.assign' AND details LIKE '#$r1 %'")->fetchColumn()===1 && (int)$db("SELECT COUNT(*) FROM notifications WHERE user_id=$ag AND message LIKE 'Demande #$r2 vous est affectée%'")->fetchColumn()===1,'affectation groupée : historique et notification par demande');
$rm->page('r=requests'); $rm->req('r=requests',['action'=>'bulk_assign','ids'=>[$r1],'assigned_to'=>$ag2]);
ok((int)$db("SELECT assigned_to FROM requests WHERE id=$r1")->fetchColumn()===$ag2 && (int)$db("SELECT COUNT(*) FROM notifications WHERE user_id=$ag AND message LIKE 'Demande #$r1 réaffectée%'")->fetchColumn()===1,'réaffectation groupée : ancien agent prévenu');

// Annulation groupée
$rm->page('r=requests'); $rm->req('r=requests',['action'=>'bulk_cancel','ids'=>[$r2],'reason'=>'']);
ok($db("SELECT status FROM requests WHERE id=$r2")->fetchColumn()==='Affectée','annulation sans motif refusée');
$rm->page('r=requests'); $rm->req('r=requests',['action'=>'bulk_cancel','ids'=>[$r2],'reason'=>'Doublon de saisie']);
ok($db("SELECT status FROM requests WHERE id=$r2")->fetchColumn()==='Annulée' && (bool)$db("SELECT 1 FROM interactions WHERE request_id=$r2 AND content LIKE '%Doublon de saisie%'")->fetchColumn() && (bool)$db("SELECT 1 FROM audit_log WHERE action='request.status' AND details LIKE '#$r2 → Annulée (Doublon%'")->fetchColumn(),'annulation groupée : statut, suivi client et historique (pas de suppression)');
ok((int)$db("SELECT COUNT(*) FROM requests WHERE id=$r2")->fetchColumn()===1,'demande annulée conservée');

// Modification
$e=$a->page("r=request_edit&id=$r1");
ok($a->code===200 && str_contains($e,'Modifier la demande #'.$r1) && str_contains($e,'name="action" value="edit"') && str_contains($e,'value="Gestion bâche A"'),'auteur : page « Modifier la demande »');
ok(str_contains($a->page("r=request&id=$r1"),'href="?r=request_edit&amp;id='.$r1.'"'),'dossier : bouton « Modifier »');
$a->page("r=request_edit&id=$r1"); $a->req("r=request_edit&id=$r1",['action'=>'edit','id'=>$r1,'subject'=>'Gestion bâche A 3x2 m','details'=>'Œillets tous les 50 cm','channel'=>'whatsapp','activity_id'=>0]);
$x=$db("SELECT subject,details,channel FROM requests WHERE id=$r1")->fetch(PDO::FETCH_ASSOC);
ok($a->loc==="request&id=$r1" && $x['subject']==='Gestion bâche A 3x2 m' && $x['details']==='Œillets tous les 50 cm' && $x['channel']==='whatsapp','modification enregistrée, retour au dossier');
ok((bool)$db("SELECT 1 FROM audit_log WHERE action='request.edit' AND details='#$r1 : subject, details, channel'")->fetchColumn(),'modification journalisée (champs seulement, sans leur contenu)');
$a->page("r=request_edit&id=$r1"); $a->req("r=request_edit&id=$r1",['action'=>'edit','id'=>$r1,'subject'=>'','channel'=>'accueil']);
ok($a->loc==="request_edit&id=$r1" && $db("SELECT subject FROM requests WHERE id=$r1")->fetchColumn()==='Gestion bâche A 3x2 m','objet vide refusé, rien modifié');
$a->page("r=request_edit&id=$r1"); $a->req("r=request_edit&id=$r1",['action'=>'edit','id'=>$r1,'subject'=>'Gestion bâche A 3x2 m','details'=>'Œillets tous les 50 cm','channel'=>'whatsapp','activity_id'=>0]);
ok(str_contains($a->page("r=request&id=$r1"),'Aucune modification.'),'rien de changé : aucun enregistrement');
$a->req("r=request_edit&id=$r2"); ok($a->loc==="request&id=$r2",'demande annulée : plus modifiable');
$a->page("r=request&id=$r2"); $a->req('r=requests',['action'=>'edit','id'=>$r2,'subject'=>'Tentative']);
ok($db("SELECT subject FROM requests WHERE id=$r2")->fetchColumn()==='Gestion bâche B','demande annulée : modification refusée côté serveur');
$r4=$mkReq('Gestion autre auteur','Nouvelle',null,$U['racc']);
ok($as['agent2']->req("r=request_edit&id=$r4")->code===404,'hors périmètre : demande introuvable');
ok($as['caisse']->req("r=request_edit&id=$r4")->code===403,'sans droit sur les demandes : refusé');
ok(!str_contains($as['acc']->page('r=requests&view=list'),'request_edit&amp;id='.$r4),'accueil : pas de « Modifier » sur la demande d’un autre');
// Relecture : service désactivé gardé, export sans formule, Entrée dans le motif sans affectation par défaut
$db("INSERT INTO activities(department_id,code,name,active) SELECT id,'RETIRE_T','Service retiré test',0 FROM departments ORDER BY id LIMIT 1"); $oa=(int)$db("SELECT id FROM activities WHERE name='Service retiré test'")->fetchColumn();
$db("UPDATE requests SET activity_id=$oa WHERE id=$r1");
$e=$a->page("r=request_edit&id=$r1"); ok(str_contains($e,'value="'.$oa.'" selected>Service retiré test (désactivé)'),'service désactivé : valeur actuelle proposée');
$a->req("r=request_edit&id=$r1",['action'=>'edit','id'=>$r1,'subject'=>'Gestion bâche A 3x2 m v2','details'=>'Œillets tous les 50 cm','channel'=>'whatsapp','activity_id'=>$oa]);
ok((int)$db("SELECT activity_id FROM requests WHERE id=$r1")->fetchColumn()===$oa && $db("SELECT subject FROM requests WHERE id=$r1")->fetchColumn()==='Gestion bâche A 3x2 m v2','service désactivé : conservé à l’enregistrement');
$r5=$mkReq('=HYPERLINK("http://x","clic")'); $rm->req('r=requests&format=csv&s=HYPERLINK');
ok(str_contains($rm->body,"\"'=HYPERLINK") && !preg_match('/;"?=HYPERLINK/',$rm->body),'export CSV : texte « =… » neutralisé');
$l=$rm->page('r=requests'); ok(preg_match('/data-bulk><button type="submit" disabled hidden/',$l)===1,'Entrée dans un champ du bandeau : aucune action groupée par défaut');
// Période (date de création)
$t=date('Y-m-d'); $b=$rm->page("r=requests&from=$t&to=$t&s=Gestion");
ok($rm->code===200 && str_contains($b,'Gestion bâche A') && str_contains($b,'name="from" value="'.$t.'"') && str_contains($b,'<option value="today" selected>') && str_contains($b,'data-period-dates hidden') && str_contains($b,'créées du '.date('d/m/Y')),'période du jour : demandes du jour, raccourci reconnu dans la liste « Période »');
$b=$rm->page('r=requests&period=7d&s=Gestion'); ok(str_contains($b,'Gestion bâche A') && str_contains($b,'<option value="7d" selected>') && str_contains($b,'name="from" value="'.date('Y-m-d',strtotime('-6 days')).'"'),'liste « Période » : un raccourci impose ses dates');
ok(!str_contains($rm->page('r=requests&period=lastmonth&from='.$t.'&to='.$t.'&s=Gestion'),'Gestion bâche A'),'liste « Période » : le raccourci prime sur Du / Au restés remplis');
ok(str_contains($rm->page('r=requests&period=&from=2000-01-01&to=2000-01-31&s=Gestion'),'Gestion bâche A'),'« Toutes les dates » efface la période');
$b=$rm->page('r=requests&period=custom&from=2000-01-01&to=2000-01-31&s=Gestion'); ok(!str_contains($b,'Gestion bâche A') && str_contains($b,'<option value="custom" selected>') && !str_contains($b,'data-period-dates hidden'),'« Personnalisée » : Du / Au appliqués et affichés');
ok(str_contains($rm->page('r=requests&period=nimporte&from=2000-01-01&s=Gestion'),'Gestion bâche A'),'période inconnue : aucune date appliquée');
$b=$rm->page('r=requests&from=2000-01-01&to=2000-01-31&s=Gestion'); ok(!str_contains($b,'Gestion bâche A') && str_contains($b,'Aucune demande'),'période passée : aucune demande récente');
ok(!str_contains($rm->page('r=requests&from=2000-01-31&to=2000-01-01&s=Gestion'),'Gestion bâche A'),'dates inversées : remises dans l’ordre');
ok(str_contains($rm->page('r=requests&from=pas-une-date&s=Gestion'),'Gestion bâche A'),'date invalide ignorée');
ok(str_contains($rm->page('r=requests&from=2026-02-31&s=Gestion'),'Gestion bâche A') && !str_contains($rm->body,'03/03/2026'),'date impossible (31 février) ignorée');
ok(!str_contains($rm->page('r=requests&view=board&from=2000-01-01&to=2000-01-31&s=Gestion'),'Gestion bâche A'),'période appliquée aussi au tableau par statut');
$rm->req("r=requests&format=csv&from=$t&s=Gestion"); ok(str_contains($rm->body,'créées du '.date('d/m/Y')) && str_contains($rm->body,'Gestion bâche A'),'export CSV : période reprise dans le titre');
$rm->page('r=requests'); $rm->req('r=requests',['action'=>'bulk_assign','ids'=>[$r1],'assigned_to'=>$ag,'back'=>"from=$t&to=$t"]); ok($rm->loc==="requests&from=$t&to=$t",'action groupée : retour avec la période');
