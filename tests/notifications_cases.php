<?php
/* Notifications communes à tout le système (app/notify.php, r=notifications) : page, filtres, lecture, pagination.
   Inclus par tests/authz_test.php en dernier (utilise les comptes créés par les cas précédents). */
echo "Notifications : page commune\n";
$nu=$U['caisse']; $db('DELETE FROM notifications WHERE user_id=?',[$nu]);
$ins=fn(string $msg,?string $link,bool $read=false)=>$db('INSERT INTO notifications(user_id,message,link,read_at) VALUES(?,?,?,'.($read?'NOW()':'NULL').')',[$nu,$msg,$link]);
$ins('Stock bas : PAP-A4','stock'); $ins('Remboursement #9 validé','refund&id=9'); $ins('Message général <script>x</script>',null,true);
$np=$as['caisse']->page('r=notifications');
ok($as['caisse']->code===200 && str_contains($np,'<h1>Notifications</h1>') && str_contains($np,'Stock bas : PAP-A4') && str_contains($np,'Remboursement #9 validé') && !preg_match('/(Warning|Notice|Deprecated|Fatal error)/',$np),'page : notifications de l’utilisateur, sans erreur PHP');
ok(substr_count($np,'nt-item nt-new')===2 && str_contains($np,'2 nouvelles') && str_contains($np,'Tout marquer comme lu'),'nouvelles mises en avant et comptées');
ok(str_contains($np,'>Stock <small>') && str_contains($np,'>Caisse et finance <small>') && str_contains($np,'>Général <small>') && str_contains($np,'href="?r=refund&amp;id=9"'),'catégories d’après la destination, lien « Ouvrir »');
ok(!str_contains($np,'<script>x</script>') && str_contains($np,'&lt;script&gt;'),'message échappé');
ok((int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$nu])->fetchColumn()===0,'notifications affichées marquées lues');
$ins('Nouvelle sortie à valider','cash_exit&id=4');
$un=$as['caisse']->page('r=notifications&show=unread'); ok(str_contains($un,'Nouvelle sortie à valider') && !str_contains($un,'Stock bas : PAP-A4'),'filtre « Non lues »');
$ins('Inventaire INV-1 à valider','inventory&id=1');
$ct=$as['caisse']->page('r=notifications&cat=stock'); ok(str_contains($ct,'Stock bas : PAP-A4') && str_contains($ct,'Inventaire INV-1 à valider') && !str_contains($ct,'Remboursement #9') && str_contains($ct,'aria-current="true">Stock'),'filtre par catégorie');
$ot=$as['caisse']->page('r=notifications&cat=autre'); ok(str_contains($ot,'Message général') && !str_contains($ot,'Stock bas'),'catégorie « Général » (sans lien)');
ok($as['caisse']->page('r=notifications&cat=inconnue') && $as['caisse']->code===200,'catégorie inconnue ignorée');
$ins('Non lue A','stock'); $ins('Non lue B','stock');
$as['caisse']->page('r=dashboard&home=1'); $as['caisse']->req('r=notifications',['action'=>'read_all']);
ok($as['caisse']->loc==='notifications' && (int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$nu])->fetchColumn()===0,'« Tout marquer comme lu »');
$as['caisse']->req('r=notifications',['action'=>'read_all'],false); ok($as['caisse']->code===419,'« Tout marquer comme lu » : jeton CSRF exigé');
for($i=1;$i<=35;$i++) $ins("Notification de masse $i",'stock',true);
$p1=$as['caisse']->page('r=notifications'); $p2=$as['caisse']->page('r=notifications&page=2');
ok(str_contains($p1,'Page 1 / 2') && str_contains($p1,'Notification de masse 35') && !str_contains($p1,'Notification de masse 1<') && str_contains($p2,'Page 2 / 2') && str_contains($p2,'Plus récentes'),'pagination (30 par page)');
$as['dir']->page('r=notifications'); ok($as['dir']->code===200 && !str_contains($as['dir']->body,'Notification de masse'),'chacun ne voit que ses notifications');
$db('DELETE FROM notifications WHERE user_id=?',[$nu]); for($i=1;$i<=35;$i++) $ins("Non lue $i",'stock');
$u1=$as['caisse']->page('r=notifications&show=unread'); $u2=$as['caisse']->page('r=notifications&show=unread&page=2');
ok(substr_count($u1,'nt-new')>=30 && str_contains($u1,'5 autres non lues') && !str_contains($u1,'Page 1') && substr_count($u2,'Non lue ')===5 && str_contains($u2,'Non lue 1<') && (int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$nu])->fetchColumn()===0,'Non lues : aucune sautée (toujours la 1re page de ce qui reste)');
$db('DELETE FROM notifications WHERE user_id=?',[$nu]);

echo "Notifications : événements du système\n";
$got=fn(int $u,string $like,?string $link=null)=>(bool)$db('SELECT 1 FROM notifications WHERE user_id=? AND message LIKE ?'.($link!==null?' AND link=?':''),$link!==null?[$u,$like,$link]:[$u,$like])->fetchColumn();
/* Demande saisie à l'accueil sans agent : les responsables d'affectation sont prévenus */
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Banderole notif','channel'=>'accueil']);
$nr=(int)$db("SELECT id FROM requests WHERE subject='Banderole notif' ORDER BY id DESC LIMIT 1")->fetchColumn();
ok($nr && $got($U['com'],"Nouvelle demande #$nr à affecter%","request&id=$nr") && !$got($U['acc'],"%#$nr%"),'demande sans agent : responsables d’affectation prévenus (pas l’auteur)');
/* Affectation : l'agent est prévenu ; réaffectation : l'ancien agent aussi */
$P('com',"r=request&id=$nr",['action'=>'assign','id'=>$nr,'assigned_to'=>$U['agent']]);
ok($got($U['agent'],"Demande #$nr vous est affectée%","request&id=$nr"),'affectation : agent prévenu avec lien vers la demande');
$P('com',"r=request&id=$nr",['action'=>'assign','id'=>$nr,'assigned_to'=>$U['agent2']]);
ok($got($U['agent2'],"Demande #$nr vous est affectée%") && $got($U['agent'],"Demande #$nr réaffectée%"),'réaffectation : nouvel et ancien agent prévenus');
ok($as['agent2']->page("r=request&id=$nr") && $as['agent2']->code===200,'le lien de la notification s’ouvre pour l’agent');
/* Annulation : créateur et agent prévenus */
$P('com',"r=request&id=$nr",['action'=>'cancel','id'=>$nr,'reason'=>'Client injoignable']);
ok($got($U['acc'],"Demande #$nr annulée : Client injoignable") && $got($U['agent2'],"Demande #$nr annulée%"),'annulation : créateur et agent prévenus');
/* Sessions fermées par un administrateur : l'intéressé est prévenu (lien vers son profil) */
$as['super']->page("r=user&id={$U['dir']}"); $as['super']->req("r=user&id={$U['dir']}",['action'=>'logout_all','id'=>$U['dir']]);
ok($got($U['dir'],'Vos sessions ont été fermées par un administrateur','profile'),'sessions fermées : utilisateur prévenu');
/* Aucune notification vers un compte désactivé (le responsable d'affectation désactivé n'est pas prévenu, l'autre oui) */
$db('UPDATE users SET active=0 WHERE id=?',[$U['com']]); $n0=(int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=?',[$U['com']])->fetchColumn();
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Inactif notif','channel'=>'accueil']);
$ni=(int)$db("SELECT id FROM requests WHERE subject='Inactif notif' ORDER BY id DESC LIMIT 1")->fetchColumn();
ok($ni && (int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=?',[$U['com']])->fetchColumn()===$n0 && $got($U['racc'],"Nouvelle demande #$ni à affecter%"),'compte désactivé : jamais notifié');
$db('UPDATE users SET active=1 WHERE id=?',[$U['com']]);
ok(!$db("SELECT 1 FROM notifications WHERE link LIKE '%\"%' OR link LIKE '% %'")->fetchColumn(),'liens enregistrés : routes internes seulement');

echo "Notifications : demandes de l'accueil (doublons, département, statut, urgence, transaction)\n";
$cnt=fn(int $u,string $like)=>(int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND message LIKE ?',[$u,$like])->fetchColumn();
$last=fn(string $subj)=>(int)$db('SELECT id FROM requests WHERE subject=? ORDER BY id DESC LIMIT 1',[$subj])->fetchColumn();
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Dossier suivi notif','channel'=>'accueil']);
$nd=$last('Dossier suivi notif');
ok($nd && $got($U['racc'],"Nouvelle demande #$nd à affecter%"),'création à l’accueil : responsable accueil prévenu');
$P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent']]);
ok($got($U['agent'],"Demande #$nd vous est affectée%","request&id=$nd") && $got($U['acc'],"Votre demande #$nd est affectée à %","request&id=$nd"),'affectation à un employé : agent et auteur (accueil) prévenus');
$a0=(int)$db("SELECT COUNT(*) FROM audit_log WHERE action='request.assign' AND details LIKE ?",["#$nd %"])->fetchColumn();
$P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent']]);
ok($cnt($U['agent'],"Demande #$nd vous est affectée%")===1 && $cnt($U['acc'],"Votre demande #$nd%")===1 && (int)$db("SELECT COUNT(*) FROM audit_log WHERE action='request.assign' AND details LIKE ?",["#$nd %"])->fetchColumn()===$a0,'même affectation renvoyée (double clic) : aucun doublon');
$dd=(int)$db('SELECT id FROM departments WHERE active=1 ORDER BY id LIMIT 1')->fetchColumn(); $db('UPDATE users SET department_id=? WHERE id=?',[$dd,$U['racc']]);
$P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent'],'department_id'=>$dd]);
ok($dd && $got($U['racc'],"Demande #$nd affectée au département %") && $cnt($U['agent'],"Demande #$nd vous est affectée%")===1,'affectation à un service : responsable du département prévenu (agent inchangé non renotifié)');
$P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent2']]);
ok($got($U['agent2'],"Demande #$nd vous est affectée%") && $got($U['agent'],"Demande #$nd réaffectée%") && $db("SELECT 1 FROM audit_log WHERE action='request.assign' AND details=?",["#$nd #{$U['agent']} → #{$U['agent2']}"])->fetchColumn(),'réaffectation : ancien et nouvel agent prévenus, historique des affectations conservé');
$P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent']]); $P('com',"r=request&id=$nd",['action'=>'assign','id'=>$nd,'assigned_to'=>$U['agent2']]);
ok($cnt($U['agent'],"Demande #$nd réaffectée%")===2 && $cnt($U['agent2'],"Demande #$nd vous est affectée%")===2 && $cnt($U['acc'],"Votre demande #$nd est affectée à %")>=4,'aller-retour A → B → A → B : chaque réaffectation réelle notifiée (pas prise pour un doublon)');
$P('agent2',"r=request&id=$nd",['action'=>'study','id'=>$nd]);
ok($got($U['acc'],"Votre demande #$nd est en étude%","request&id=$nd"),'changement de statut (en étude) : auteur prévenu');
$today=(string)$db('SELECT CURDATE()')->fetchColumn();
$as['acc']->page('r=bp_new'); $as['acc']->req('r=bp_new',['action'=>'create','back'=>'bp_new','channel'=>'accueil','fiche'=>'1','phone'=>'+227 96 55 44 33','customer'=>'Client Notif','subject'=>'Urgence notif','tasks'=>'Kakemono urgent','due_date'=>$today,'department_id'=>0]);
$ng=$last('Urgence notif');
ok($ng && $got($U['racc'],"Urgent · Nouveau bon de production (demande #$ng) à affecter%"),'demande urgente (livraison le jour même) : notification prioritaire');
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Normale notif','channel'=>'accueil']);
ok(($nn=$last('Normale notif')) && $got($U['racc'],"Nouvelle demande #$nn à affecter%") && !$got($U['racc'],"Urgent · %#$nn %"),'demande sans délai : pas de mention urgente');
/* Transaction : si la notification ne peut être enregistrée, la demande non plus (rien de partiel), puis nouvel essai réussi */
$db("ALTER TABLE notifications ADD CONSTRAINT chk_notif_test CHECK (message NOT LIKE '%Echec notif%')");
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Echec notif','channel'=>'accueil']);
$failLoc=$as['acc']->loc; $db('ALTER TABLE notifications DROP CONSTRAINT chk_notif_test');
ok(!$last('Echec notif') && str_starts_with($failLoc,'request_new') && !$db("SELECT 1 FROM interactions WHERE content LIKE '%Echec notif%'")->fetchColumn(),'échec d’enregistrement d’une notification : demande annulée en entier (transaction)');
$P('acc','r=request_new',['action'=>'create','customer'=>'Client Notif','phone'=>'+227 96 55 44 33','subject'=>'Echec notif','channel'=>'accueil']);
ok(($ne=$last('Echec notif')) && $got($U['racc'],"Nouvelle demande #$ne à affecter%"),'nouvel essai : demande et notifications enregistrées');

echo "Notifications : cloche (actualisation automatique)\n";
$unr=fn(int $u)=>(int)$db('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$u])->fetchColumn();
$f=json_decode($as['racc']->page('r=notif_feed'),true);
ok($as['racc']->code===200 && is_array($f) && $f['unread']===$unr($U['racc']) && count($f['items'])>=1 && count($f['items'])<=8 && str_starts_with($f['items'][0]['href'],'?r=notif_open&id=') && isset($f['items'][0]['module'],$f['items'][0]['time']),'cloche : compteur, récentes, module, heure, lien');
ok(in_array(true,array_column($f['items'],'urgent'),true) && !preg_grep('/^Urgent · /',array_column($f['items'],'text')),'cloche : priorité transmise séparément du texte');
$fa=json_decode($as['acc']->page('r=notif_feed'),true);
ok(is_array($fa) && !array_intersect(array_column($f['items'],'id'),array_column($fa['items'],'id')) && $fa['unread']===$unr($U['acc']),'cloche : isolation entre deux comptes');
$x=$f['items'][0]['id']; $xl=(string)$db('SELECT link FROM notifications WHERE id=?',[$x])->fetchColumn();
$as['acc']->req("r=notif_open&id=$x");
ok($as['acc']->loc==='notifications' && $db('SELECT read_at FROM notifications WHERE id=?',[$x])->fetchColumn()===null,'ouvrir la notification d’un autre compte : refusé, rien modifié');
$as['racc']->req("r=notif_open&id=$x");
ok($as['racc']->loc===($xl?:'notifications') && $db('SELECT read_at FROM notifications WHERE id=?',[$x])->fetchColumn()!==null,'ouvrir une notification : marquée lue et redirigée vers la demande');
$y=(int)$db('SELECT id FROM notifications WHERE user_id=? AND read_at IS NULL ORDER BY id LIMIT 1',[$U['racc']])->fetchColumn(); $before=$unr($U['racc']);
$as['acc']->req('r=notifications',['action'=>'read','id'=>$y,'ajax'=>'1']);
ok($db('SELECT read_at FROM notifications WHERE id=?',[$y])->fetchColumn()===null,'marquer lue la notification d’un autre compte : sans effet');
$as['racc']->req('r=notifications',['action'=>'read','id'=>$y,'ajax'=>'1']); $j=json_decode($as['racc']->body,true);
ok($y && $as['racc']->code===200 && ($j['unread']??-1)===$before-1 && $unr($U['racc'])===$before-1,'marquer une notification comme lue : compteur actualisé');
$as['racc']->req('r=notifications',['action'=>'read_all','ajax'=>'1'],false); ok($as['racc']->code===419 && $unr($U['racc'])===$before-1,'lecture depuis la cloche : jeton CSRF exigé');
$as['racc']->req('r=notifications',['action'=>'read_all','ajax'=>'1']); $j=json_decode($as['racc']->body,true);
ok(($j['unread']??-1)===0 && $unr($U['racc'])===0,'tout marquer comme lu depuis la cloche');
$db("UPDATE user_sessions SET last_seen_at=NOW()-INTERVAL 5 MINUTE WHERE user_id=? AND ended_at IS NULL",[$U['racc']]);
$as['racc']->req('r=notif_feed');
ok((bool)$db('SELECT MAX(last_seen_at)<NOW()-INTERVAL 4 MINUTE FROM user_sessions WHERE user_id=? AND ended_at IS NULL',[$U['racc']])->fetchColumn(),'actualisation de la cloche : ne prolonge pas la session (expiration pour inactivité respectée)');
$as['racc']->req('r=dashboard&home=1');
ok((bool)$db('SELECT MAX(last_seen_at)>=NOW()-INTERVAL 1 MINUTE FROM user_sessions WHERE user_id=? AND ended_at IS NULL',[$U['racc']])->fetchColumn(),'navigation normale : session prolongée');
$an=new Client($base); $an->req('r=notif_feed');
ok($an->code===401 && json_decode($an->body,true)===['error'=>'session'] && $an->loc==='','cloche sans session : 401 JSON (pas de redirection)');
$hp=$as['racc']->page('r=dashboard&home=1');
ok(str_contains($hp,'data-nb') && str_contains($hp,'notif.js') && str_contains($hp,'id="nb-panel"') && str_contains($hp,'data-nb-count hidden'),'cloche : panneau et script présents, compteur masqué à zéro');
$db('UPDATE users SET department_id=NULL WHERE id=?',[$U['racc']]);
