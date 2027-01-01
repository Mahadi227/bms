<?php
/* Mon profil : accès pour tout compte connecté, données personnelles seulement, liens depuis la carte utilisateur,
   changement de mot de passe (mot de passe actuel exigé, règles, autres sessions fermées, audit), fermeture des autres sessions. */
echo "Mon profil\n";
ok($anon->req('r=profile')->loc==='login','profil : anonyme redirigé vers la connexion');
$U['pf']=$mk('pf@t.ne','accueil',1); $pfA=(new Client($base))->login('pf@t.ne',$pw); $pfB=(new Client($base))->login('pf@t.ne',$pw);
ok($pfA->loc==='dashboard' && $pfB->loc==='dashboard','profil : deux sessions ouvertes');
$h=$pfA->page('r=profile');
ok($pfA->code===200 && str_contains($h,'pf@t.ne') && str_contains($h,'Informations du compte') && str_contains($h,'Changer mon mot de passe') && !str_contains($h,'super@t.ne'),'profil : page accessible, ses seules données');
ok(substr_count($h,'href="?r=profile"')>=2 && str_contains($h,'class="user-link" aria-current="page"'),'profil : carte de la barre latérale et du haut cliquables');
ok(str_contains($pfA->page('r=dashboard&home=1'),'href="?r=profile" class="user-link"'),'profil : lien présent sur les autres pages');
ok(!str_contains($h,'Sessions ouvertes') && !str_contains($h,'pf-dev') && !str_contains($h,'Activité de sécurité récente'),'profil : sessions et activité de sécurité masquées sans habilitation');
$perm=(string)$db("SELECT COALESCE(p.label,p.code) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE r.code='accueil' LIMIT 1")->fetchColumn();
ok($perm==='' || str_contains($h,htmlspecialchars($perm,ENT_QUOTES)),'profil : droits du rôle affichés');
ok(!str_contains($h,'name="name"') && !str_contains($h,'name="role_id"') && !str_contains($h,'name="email"'),'profil : nom, e-mail et rôle non modifiables');
$hash0=$db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn(); $new='Nouveau-Profil-2026!';
$pfA->req('r=profile',['do'=>'password','current'=>'mauvais','password'=>$new,'password2'=>$new]);
ok($pfA->loc==='profile#password' && $db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()===$hash0 && $audited('user.password_self_fail'),'profil : mot de passe actuel exigé (échec journalisé)');
$pfA->req('r=profile',['do'=>'password','current'=>$pw,'password'=>'court','password2'=>'court']);
ok($db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()===$hash0,'profil : longueur minimale');
$pfA->req('r=profile',['do'=>'password','current'=>$pw,'password'=>$new,'password2'=>$new.'x']);
ok($db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()===$hash0,'profil : confirmation identique exigée');
$pfA->req('r=profile',['do'=>'password','current'=>$pw,'password'=>'pf@t.ne','password2'=>'pf@t.ne']);
ok($db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()===$hash0,'profil : mot de passe différent de l’e-mail');
$pfA->req('r=profile',['do'=>'password','current'=>$pw,'password'=>$pw,'password2'=>$pw]);
ok($db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()===$hash0,'profil : nouveau mot de passe différent de l’actuel');
$pfA->req('r=profile',['do'=>'password','current'=>$pw,'password'=>$new,'password2'=>$new]);
ok($pfA->loc==='profile' && password_verify($new,(string)$db('SELECT password_hash FROM users WHERE id=?',[$U['pf']])->fetchColumn()) && $audited('user.password_self','1 autre%'),'profil : mot de passe changé et journalisé');
ok($pfA->req('r=profile')->code===200,'profil : la session courante reste ouverte');
ok($pfB->req('r=dashboard')->loc==='login','profil : les autres sessions sont fermées');
ok((new Client($base))->login('pf@t.ne',$new)->loc==='dashboard' && (new Client($base))->login('pf@t.ne',$pw)->loc!=='dashboard','profil : connexion avec le nouveau mot de passe seulement');
$pfC=(new Client($base))->login('pf@t.ne',$new); $pfA->page('r=profile'); $pfA->req('r=profile',['do'=>'sessions']);
ok($pfC->req('r=profile')->code===200 && !$audited('session.end_others'),'profil : fermeture des autres sessions refusée sans habilitation');
// Responsable habilité (security.manage, audit.view) : voit ses sessions et son activité de sécurité, peut fermer ses autres sessions.
$U['pfs']=$mk('pfs@t.ne','super_admin',1); $sA=(new Client($base))->login('pfs@t.ne',$pw); $sB=(new Client($base))->login('pfs@t.ne',$pw);
$h=$sA->page('r=profile');
ok(substr_count($h,'class="pf-dev"')>=2 && str_contains($h,'Cette session') && str_contains($h,'Fermer mes autres sessions'),'profil habilité : sessions ouvertes listées, session courante repérée');
ok(str_contains($h,'Activité de sécurité récente') && str_contains($h,'Connexion'),'profil habilité : activité de sécurité visible');
$o=$db('SELECT COUNT(*) FROM user_sessions WHERE user_id<>? AND ended_at IS NULL',[$U['pfs']])->fetchColumn();
$sA->req('r=profile',['do'=>'sessions']);
ok($sA->loc==='profile#sessions' && $sB->req('r=dashboard')->loc==='login' && $sA->req('r=profile')->code===200 && $audited('session.end_others'),'profil habilité : fermer mes autres sessions');
ok($db('SELECT COUNT(*) FROM user_sessions WHERE user_id<>? AND ended_at IS NULL',[$U['pfs']])->fetchColumn()===$o,'profil : n’affecte jamais les sessions des autres comptes');
$pfA->req('r=profile',['do'=>'password','current'=>$new,'password'=>'Autre-Mdp-2026!','password2'=>'Autre-Mdp-2026!'],false);
ok($pfA->code===419,'profil : CSRF exigé');
