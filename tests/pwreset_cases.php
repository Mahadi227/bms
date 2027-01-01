<?php
/* Mot de passe oublié et réinitialisation (migration 013). Inclus par tests/authz_test.php en dernier. */
echo "Mot de passe oublié\n";
$U['pwr']=$mk('pwr@t.ne','caissier',1);
$anon=new Client($base);
$lg=$anon->page('r=login');
ok(str_contains($lg,'href="?r=forgot"') && str_contains($lg,'data-pw-toggle="password"') && str_contains($lg,'data-caps="password"'),'connexion : lien « Mot de passe oublié ? », bouton afficher et alerte majuscules');
$anon->req('r=login',['email'=>'pwr@t.ne','password'=>'faux']); ok(str_contains($anon->body,'value="pwr@t.ne"') && str_contains($anon->body,'auth-msg err'),'échec de connexion : e-mail conservé, message dans la carte');
ok(str_contains($anon->page('r=forgot'),'Mot de passe oublié') && $anon->code===200,'page mot de passe oublié accessible sans connexion');
$rows=fn()=>(int)$db('SELECT COUNT(*) FROM password_resets')->fetchColumn(); $n0=$rows();
$anon->req('r=forgot',['email'=>'inconnu@t.ne']); $ghost=$anon->loc; $gb=$anon->page('r='.$ghost);
$anon->page('r=forgot'); $anon->req('r=forgot',['email'=>'PWR@t.ne']); $real=$anon->loc; $rb=$anon->page('r='.$real);
ok($ghost==='forgot&sent=1' && $real===$ghost && str_replace('inconnu@t.ne','pwr@t.ne',$gb)===$rb && str_contains($rb,'Demande envoyée'),'réponse identique que le compte existe ou non (pas de divulgation des comptes)');
$req=$db('SELECT * FROM password_resets WHERE user_id=? ORDER BY id DESC LIMIT 1',[$U['pwr']])->fetch();
ok($rows()===$n0+1 && $req && $req['token_hash']===null && $req['handled_at']===null && $audited('password.forgot','pwr@t.ne'),'demande enregistrée sans lien (aucun e-mail configuré), journalisée');
ok((bool)$db("SELECT 1 FROM notifications WHERE user_id=? AND link=? AND message LIKE 'Mot de passe oublié%'",[$U['super'],"user&id={$U['pwr']}"])->fetchColumn(),'administrateurs notifiés avec lien vers la fiche');

echo "Lien de réinitialisation\n";
$P('agent','r=user',['action'=>'reset_link','id'=>$U['pwr']]); ok($as['agent']->code===403,'sans gestion des utilisateurs : génération du lien refusée');
$up=$as['super']->page("r=user&id={$U['pwr']}"); ok(str_contains($up,'Mot de passe oublié : demande reçue') && str_contains($up,'Générer le lien demandé'),'fiche utilisateur : demande en attente visible');
$as['super']->req('r=user',['action'=>'reset_link','id'=>$U['pwr']]); $up=$as['super']->page("r=user&id={$U['pwr']}");
preg_match('/id="reset-url" value="[^"]*token=([a-f0-9]{64})"/',$up,$m); $tok1=$m[1]??'';
ok($tok1!=='' && str_contains($up,'data-copy="reset-url"') && !str_contains($as['super']->page("r=user&id={$U['pwr']}"),'reset-url'),'lien affiché une seule fois avec bouton Copier');
ok(!$db("SELECT 1 FROM password_resets WHERE token_hash=?",[$tok1])->fetchColumn() && (bool)$db("SELECT 1 FROM password_resets WHERE token_hash=?",[hash('sha256',$tok1)])->fetchColumn()
  && $db('SELECT handled_at FROM password_resets WHERE id=?',[$req['id']])->fetchColumn()!==null && $audited('password.reset_link','pwr@t.ne%'),'seule l’empreinte du jeton est stockée ; demande traitée ; journal');
$as['super']->req('r=user',['action'=>'reset_link','id'=>$U['pwr']]); $up=$as['super']->page("r=user&id={$U['pwr']}"); preg_match('/token=([a-f0-9]{64})"/',$up,$m); $tok2=$m[1]??'';
ok(str_contains($anon->page("r=reset&token=$tok1"),'Lien expiré ou invalide') && str_contains($anon->page("r=reset&token=$tok2"),'Nouveau mot de passe'),'nouveau lien : l’ancien est révoqué');
ok(str_contains($anon->page('r=reset&token=abc'),'Lien expiré ou invalide'),'jeton mal formé refusé');

echo "Choix du nouveau mot de passe\n";
$victim=(new Client($base))->login('pwr@t.ne',$pw); ok($victim->loc==='dashboard','utilisateur connecté avant la réinitialisation');
$anon->page("r=reset&token=$tok2"); $anon->req('r=reset',['token'=>$tok2,'password'=>'court','password2'=>'court']); ok(str_contains($anon->body,'au moins'),'mot de passe trop court refusé');
$anon->req('r=reset',['token'=>$tok2,'password'=>'Nouveau-Passe-2026','password2'=>'Nouveau-Passe-2027']); ok(str_contains($anon->body,'ne correspondent pas'),'confirmation différente refusée');
$anon->req('r=reset',['token'=>$tok2,'password'=>'pwr@t.ne','password2'=>'pwr@t.ne']); ok(str_contains($anon->body,'adresse e-mail'),'adresse e-mail comme mot de passe refusée');
$anon->req('r=reset',['token'=>$tok2,'password'=>'Nouveau-Passe-2026','password2'=>'Nouveau-Passe-2026']);
ok($anon->loc==='login' && str_contains($anon->page('r=login'),'Mot de passe modifié') && $audited('password.reset','pwr@t.ne%'),'mot de passe modifié, message de confirmation, journal');
ok($victim->req('r=dashboard')->loc==='login' && (bool)$db("SELECT 1 FROM user_sessions WHERE user_id=? AND end_reason='password_reset'",[$U['pwr']])->fetchColumn(),'sessions ouvertes fermées après la réinitialisation');
ok((new Client($base))->login('pwr@t.ne',$pw)->loc!=='dashboard' && (new Client($base))->login('pwr@t.ne','Nouveau-Passe-2026')->loc==='dashboard','ancien mot de passe refusé, nouveau accepté');
ok(str_contains($anon->page("r=reset&token=$tok2"),'Lien expiré ou invalide'),'lien à usage unique');
$as['super']->req('r=user',['action'=>'reset_link','id'=>$U['pwr']]); preg_match('/token=([a-f0-9]{64})"/',$as['super']->page("r=user&id={$U['pwr']}"),$m); $tok3=$m[1];
$db('UPDATE password_resets SET expires_at=NOW()-INTERVAL 1 MINUTE WHERE token_hash=?',[hash('sha256',$tok3)]);
ok(str_contains($anon->page("r=reset&token=$tok3"),'Lien expiré ou invalide'),'lien expiré refusé');
$as['super']->req('r=user',['action'=>'toggle','id'=>$U['pwr']]); $anon->page('r=forgot'); $n1=$rows(); $anon->req('r=forgot',['email'=>'pwr@t.ne']);
ok($rows()===$n1 && $anon->loc==='forgot&sent=1','compte désactivé : aucune demande créée, même réponse');
ok($as['caisse']->req('r=forgot')->loc==='dashboard','utilisateur connecté : redirigé vers le tableau de bord');

echo "Paramètres\n";
$P('super','r=settings',['action'=>'security','security_session_idle'=>'30','security_max_fails'=>'5','security_lock_minutes'=>'15','security_pw_min'=>'10','reset_form'=>'1','reset_minutes'=>'45','mail_from'=>'pas-un-mail']);
ok($db("SELECT v FROM settings WHERE k='security.reset_minutes'")->fetchColumn()==='45' && $db("SELECT v FROM settings WHERE k='mail.from'")->fetchColumn()==='','validité du lien paramétrable ; adresse d’expédition invalide refusée');
