<?php
/* Utilisateurs : liste refondue, page « Nouvel utilisateur » (r=user_new), rôles multiples (migration 024) et moindre privilège. */
echo "Utilisateurs – CRUD et rôles multiples\n";
$sa=(new Client($base))->login('super@t.ne',$pw); $dr=(new Client($base))->login('dir@t.ne',$pw);
$l=$sa->page('r=users');
ok($sa->code===200 && str_contains($l,'href="?r=user_new"') && str_contains($l,'+ Nouvel utilisateur') && str_contains($l,'class="cl-tabs"') && !str_contains($l,'value="create"'),'liste : bouton « Nouvel utilisateur », onglets, formulaire de création retiré');
ok(str_contains($l,'Jamais connectés') && str_contains($l,'class="badge navy"'),'liste : indicateurs et rôle principal affichés');
$n=$sa->page('r=user_new');
ok($sa->code===200 && str_contains($n,'<h1>Nouvel utilisateur</h1>') && str_contains($n,'name="role_id"') && str_contains($n,'name="extra_roles[]"') && str_contains($n,'<b>Nouvel utilisateur</b>'),'page dédiée : formulaire, rôles additionnels, fil d’Ariane');
ok($dr->req('r=user_new')->code===200 && $as['caisse']->req('r=user_new')->code===403,'page dédiée : réservée à la gestion des utilisateurs');

// Création avec un rôle additionnel : droits = union
$sa->page('r=user_new'); $sa->req('r=users',['action'=>'create','back'=>'user_new','phone'=>'+22791000401','name'=>'Multi Roles','email'=>'multi@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'extra_roles'=>[$role('accueil'),$role('super_admin'),$role('caissier')],'agency_id'=>1,'department_id'=>0]);
$mid=(int)$db("SELECT id FROM users WHERE email='multi@t.ne'")->fetchColumn();
$ex=fn($id)=>array_map('intval',$db('SELECT role_id FROM user_roles WHERE user_id=? ORDER BY role_id',[$id])->fetchAll(PDO::FETCH_COLUMN));
ok($mid>0 && $ex($mid)===[$role('accueil')] && $sa->loc==="user&id=$mid",'création : rôle additionnel enregistré (ni super admin, ni doublon du principal), fiche ouverte');
ok($audited('user.create','multi@t.ne (caissier + accueil)%'),'création journalisée avec les rôles');
$mu=(new Client($base))->login('multi@t.ne',$pw);
ok($mu->req('r=pos')->code===200 && $mu->req('r=reception')->code===200,'droits cumulés : caisse (principal) et accueil (additionnel)');
$pf=$mu->page('r=profile'); ok(str_contains($pf,'<dt>Rôles</dt>') && str_contains($pf,'de vos 2 rôles'),'profil : les deux rôles et leurs droits');
$f=$sa->page("r=user&id=$mid");
ok(str_contains($f,'Rôles et droits') && str_contains($f,'value="roles"') && preg_match('/value="'.$role('accueil').'" checked/',$f) && str_contains($f,'Permissions obtenues'),'fiche : rôles additionnels cochés et permissions obtenues');
ok(str_contains($sa->page('r=users&role='.$role('accueil')),'multi@t.ne'),'filtre par rôle : inclut les rôles additionnels');
$lt=$sa->page('r=users&q='.rawurlencode('91 00 04 01'));
ok(str_contains($lt,'multi@t.ne') && str_contains($lt,'+227 91 00 04 01') && str_contains($lt,'class="us-tel"') && str_contains($lt,'href="tel:+22791000401"') && str_contains($f,'href="tel:+22791000401"'),'téléphone : affiché dans la liste et sur la fiche, recherche par numéro');

// Retrait du rôle additionnel : droit perdu immédiatement
$sa->page("r=user&id=$mid"); $sa->req('r=users',['action'=>'roles','id'=>$mid]);
ok($ex($mid)===[] && $mu->req('r=reception')->code===403 && $mu->req('r=pos')->code===200,'retrait : accès accueil retiré, rôle principal conservé');
ok($audited('user.role_remove','multi@t.ne - accueil%'),'retrait journalisé');
$sa->page("r=user&id=$mid"); $sa->req('r=users',['action'=>'roles','id'=>$mid,'extra_roles'=>[$role('accueil'),$role('super_admin')]]);
ok($ex($mid)===[$role('accueil')] && $audited('user.role_add','multi@t.ne + accueil%'),'ajout : rôle additionnel ajouté, Super Administrateur ignoré');

// Moindre privilège : un compte plus puissant que l'administrateur est consultable, jamais modifiable (rôles, mot de passe)
$hash=(string)$db('SELECT password_hash FROM users WHERE id=?',[$mid])->fetchColumn();
$dr->page("r=user&id=$mid"); $dr->req('r=users',['action'=>'roles','id'=>$mid,'extra_roles'=>[]]);
ok($ex($mid)===[$role('accueil')] && $audited('access.denied','user.roles multi@t.ne (droits supérieurs)'),'directeur : rôles d’un compte plus puissant non modifiables, refus journalisé');
$dr->page("r=user&id=$mid"); $dr->req('r=users',['action'=>'update','id'=>$mid,'phone'=>'+22791000401','name'=>'Multi Roles','email'=>'multi@t.ne','role_id'=>$role('editeur'),'department_id'=>0,'password'=>'Prise-De-Controle-99']);
ok((string)$db('SELECT password_hash FROM users WHERE id=?',[$mid])->fetchColumn()===$hash && (int)$db('SELECT role_id FROM users WHERE id=?',[$mid])->fetchColumn()===$role('caissier'),'directeur : ni mot de passe ni rétrogradation sur un compte plus puissant');
$v=$dr->page("r=user&id=$mid"); ok($dr->code===200 && str_contains($v,'Lecture seule') && !str_contains($v,'value="roles"') && !str_contains($v,'value="reset_link"') && !str_contains($v,'value="toggle"'),'fiche en lecture seule : aucune action proposée');
$dl=$dr->page('r=users'); ok(str_contains($dl,'Voir</a>') && !str_contains($dl,"r=user_delete&amp;id=$mid\"") && !preg_match('/name="id" value="'.$U['super'].'"/',$dl),'liste : « Voir » seul (ni modifier, ni supprimer) sur les comptes non modifiables');
$dr->page('r=user_new'); $dr->req('r=users',['action'=>'create','back'=>'user_new','phone'=>'+22791000403','name'=>'Escalade Extra','email'=>'escx@t.ne','password'=>$pw,'role_id'=>$role('editeur'),'extra_roles'=>[$role('auditeur')],'agency_id'=>1]);
ok(!$db("SELECT 1 FROM users WHERE email='escx@t.ne'")->fetchColumn() && $dr->loc==='user_new' && $audited('access.denied','user.create roles auditeur'),'création par le directeur : rôle additionnel interdit refusé, retour sur la page dédiée');

// Rôles et permissions : on n'élargit ni un rôle que l'on détient, ni au-delà de ses propres droits
$pdo->prepare('INSERT INTO users(agency_id,role_id,name,email,password_hash) VALUES(1,?,?,?,?)')->execute([$role('editeur'),'Gestion Roles','rm@t.ne',password_hash($pw,PASSWORD_DEFAULT)]); $rmid=(int)$pdo->lastInsertId();
$db('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)',[$rmid,$role('auditeur')]);
$rm=(new Client($base))->login('rm@t.ne',$pw); $pid=fn($c)=>(int)$db('SELECT id FROM permissions WHERE code=?',[$c])->fetchColumn();
$cur=fn($r)=>array_map('intval',$db('SELECT permission_id FROM role_permissions WHERE role_id=? ORDER BY permission_id',[$r])->fetchAll(PDO::FETCH_COLUMN));
$a0=$cur($role('auditeur')); $rm->page('r=roles&id='.$role('auditeur')); $rm->req('r=roles',['action'=>'perms','id'=>$role('auditeur'),'perm'=>[...$a0,$pid('users.manage')]]);
ok($rm->code!==403 && $cur($role('auditeur'))===$a0,'rôle additionnel détenu : ses permissions ne sont pas modifiables par son titulaire');
$e0=$cur($role('accueil')); $rm->page('r=roles&id='.$role('accueil')); $rm->req('r=roles',['action'=>'perms','id'=>$role('accueil'),'perm'=>[...$e0,$pid('users.manage')]]);
ok($cur($role('accueil'))===$e0 && $audited('access.denied','role.perms accueil + users.manage'),'rôles et permissions : impossible d’accorder une permission que l’on ne détient pas');
$db('DELETE FROM user_roles WHERE user_id=?',[$rmid]);
$dr->page('r=user_new'); $dr->req('r=users',['action'=>'create','back'=>'user_new','phone'=>'+22791000403','name'=>'Escalade Extra','email'=>'escx@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'extra_roles'=>[$role('auditeur')],'agency_id'=>1]);
ok(!$db("SELECT 1 FROM users WHERE email='escx@t.ne'")->fetchColumn() && $dr->loc==='user_new','création par le directeur : rôle additionnel interdit refusé, retour sur la page dédiée');
$db('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$mid,$role('auditeur')]);

// Personne ne modifie ses propres rôles
$sa->page("r=user&id={$U['super']}"); $sa->req('r=users',['action'=>'roles','id'=>$U['super'],'extra_roles'=>[$role('caissier')]]);
ok($ex($U['super'])===[],'on ne modifie pas ses propres rôles');

// Rôle devenu principal : retiré des additionnels ; rôle encore utilisé en additionnel : suppression refusée
$sa->page("r=user&id=$mid"); $sa->req('r=users',['action'=>'roles','id'=>$mid,'extra_roles'=>[$role('accueil')]]);
$sa->page("r=user&id=$mid"); $sa->req('r=users',['action'=>'update','id'=>$mid,'phone'=>'+22791000401','name'=>'Multi Roles','email'=>'multi@t.ne','role_id'=>$role('accueil'),'agency_id'=>1,'department_id'=>0]);
ok((int)$db('SELECT role_id FROM users WHERE id=?',[$mid])->fetchColumn()===$role('accueil') && $ex($mid)===[],'rôle additionnel devenu principal : pas de doublon');
$pdo->exec("INSERT INTO roles(code,name) VALUES('extra_seul','Extra seul')"); $es=$role('extra_seul');
$sa->page("r=user&id=$mid"); $sa->req('r=users',['action'=>'roles','id'=>$mid,'extra_roles'=>[$es]]);
$sa->page("r=roles&id=$es"); $sa->req('r=roles',['action'=>'delete','id'=>$es]);
ok((bool)$db('SELECT 1 FROM roles WHERE id=?',[$es])->fetchColumn(),'rôle utilisé seulement en additionnel : suppression refusée');

// Suppression d'un compte sans historique : ses rôles additionnels partent avec lui
$sa->page('r=user_new'); $sa->req('r=users',['action'=>'create','phone'=>'+22791000405','name'=>'Jetable Roles','email'=>'jet@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'extra_roles'=>[$role('accueil')],'agency_id'=>1]);
$jid=(int)$db("SELECT id FROM users WHERE email='jet@t.ne'")->fetchColumn(); $db("DELETE FROM audit_log WHERE user_id=?",[$jid]);
$sa->page("r=user&id=$jid"); $sa->req('r=users',['action'=>'delete','id'=>$jid]);
ok($jid>0 && !$db('SELECT 1 FROM users WHERE id=?',[$jid])->fetchColumn() && !$db('SELECT 1 FROM user_roles WHERE user_id=?',[$jid])->fetchColumn(),'suppression : rôles additionnels supprimés avec le compte');
// CRUD de la liste : consulter, modifier, (dés)activer, et « Supprimer » seulement quand la suppression sera acceptée (page de confirmation)
$sa->page('r=user_new'); $sa->req('r=users',['action'=>'create','phone'=>'+22791000406','name'=>'Jamais Utilise','email'=>'neuf@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1]);
$nid=(int)$db("SELECT id FROM users WHERE email='neuf@t.ne'")->fetchColumn(); $db('DELETE FROM audit_log WHERE user_id=?',[$nid]);
$l=$sa->page('r=users');
ok($nid>0 && str_contains($l,"href=\"?r=user_delete&amp;id=$nid\"") && !str_contains($l,"r=user_delete&amp;id=$mid\"") && !str_contains($l,"r=user_delete&amp;id={$U['super']}\"") && str_contains($l,"href=\"?r=user&amp;id=$nid#profil\"") && str_contains($l,'class="us-act-h">Actions'),'liste : « Supprimer » seulement pour un compte jamais utilisé, « Modifier » vers le formulaire');
$c=$sa->page("r=user_delete&id=$mid"); ok($sa->code===200 && str_contains($c,'ne peut pas être supprimé') && str_contains($c,'value="toggle"') && !str_contains($c,'value="delete"'),'confirmation : compte avec historique → désactivation proposée, pas de suppression');
$sa->req('r=users',['action'=>'delete','id'=>$mid,'back'=>'user_delete']);
ok((bool)$db('SELECT 1 FROM users WHERE id=?',[$mid])->fetchColumn() && $sa->loc==="user_delete&id=$mid",'suppression d’un compte avec historique refusée, retour sur la confirmation');
$cd=$sa->page("r=user_delete&id=$nid"); ok(str_contains($cd,'<h1>Supprimer un compte</h1>') && str_contains($cd,'value="delete"') && str_contains($cd,'Supprimer définitivement') && str_contains($cd,'<b>Supprimer un compte</b>'),'confirmation : suppression définitive proposée, fil d’Ariane');
$sa->req('r=users',['action'=>'delete','id'=>$nid,'back'=>'user_delete']);
ok(!$db('SELECT 1 FROM users WHERE id=?',[$nid])->fetchColumn() && $sa->loc==='users' && $audited('user.delete','neuf@t.ne'),'suppression confirmée : compte supprimé, journalisé, retour à la liste');
// Compte jamais utilisé mais avec un lien de réinitialisation : supprimé avec ses liens ; compte lié à une donnée (notification) : pas de « Supprimer »
$sa->page('r=user_new'); $sa->req('r=users',['action'=>'create','phone'=>'+22791000407','name'=>'Lien Reset','email'=>'lien@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1]);
$lid=(int)$db("SELECT id FROM users WHERE email='lien@t.ne'")->fetchColumn(); $db('DELETE FROM audit_log WHERE user_id=?',[$lid]);
$sa->page("r=user&id=$lid"); $sa->req('r=users',['action'=>'reset_link','id'=>$lid]);
ok((bool)$db('SELECT 1 FROM password_resets WHERE user_id=?',[$lid])->fetchColumn() && str_contains($sa->page('r=users'),"r=user_delete&amp;id=$lid\""),'lien de réinitialisation : le compte reste supprimable');
$sa->page("r=user_delete&id=$lid"); $sa->req('r=users',['action'=>'delete','id'=>$lid,'back'=>'user_delete']);
ok($sa->code!==500 && !$db('SELECT 1 FROM users WHERE id=?',[$lid])->fetchColumn() && !$db('SELECT 1 FROM password_resets WHERE user_id=?',[$lid])->fetchColumn(),'suppression : liens de réinitialisation supprimés avec le compte, sans erreur');
$sa->page('r=user_new'); $sa->req('r=users',['action'=>'create','phone'=>'+22791000408','name'=>'Avec Notif','email'=>'notif@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1]);
$wid=(int)$db("SELECT id FROM users WHERE email='notif@t.ne'")->fetchColumn(); $db('DELETE FROM audit_log WHERE user_id=?',[$wid]); $db("INSERT INTO notifications(user_id,message) VALUES(?,'Test')",[$wid]);
$c=$sa->page("r=user_delete&id=$wid");
ok(!str_contains($sa->page('r=users'),"r=user_delete&amp;id=$wid\"") && str_contains($c,'ne peut pas être supprimé') && !str_contains($c,'value="delete"'),'compte lié à une notification : suppression non proposée (clés étrangères lues dans le schéma)');
$sa->page("r=user&id=$wid"); $sa->req('r=users',['action'=>'delete','id'=>$wid]);
ok($sa->code!==500 && (bool)$db('SELECT 1 FROM users WHERE id=?',[$wid])->fetchColumn() && $audited('user.delete_refused','notif@t.ne%'),'suppression forcée d’un compte lié : refus propre et journalisé');
$c=$sa->page("r=user_delete&id={$U['super']}"); ok(str_contains($c,'propre compte') && !str_contains($c,'value="delete"'),'confirmation : impossible de supprimer son propre compte');
$c=$dr->page("r=user_delete&id={$U['caisse']}"); ok($dr->code===200 && str_contains($c,'Suppression non autorisée') && !str_contains($c,'value="delete"') && !str_contains($c,'value="toggle"'),'directeur : aucune action sur un compte plus puissant');
ok($dr->req("r=user_delete&id={$U['super']}")->code===404 && $as['caisse']->req("r=user_delete&id=$mid")->code===403,'confirmation : hors périmètre introuvable, réservée à la gestion des utilisateurs');
ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$cd),'page r=user_delete sans erreur PHP');
foreach(['r=users','r=user_new',"r=user&id=$mid"] as $r){ $b=$sa->page($r); ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b),"page $r sans erreur PHP"); }
