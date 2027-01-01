<?php
if($r==='logout'){
  if($_SERVER['REQUEST_METHOD']==='POST'){ audit('logout'); session_close('logout'); $_SESSION=[]; session_destroy(); }
  go('login');
}
if(user()) go('dashboard');

/* ---------- Mot de passe oublié : réponse identique que le compte existe ou non (pas de divulgation des comptes) ---------- */
if($r==='forgot'){
  if(!has_pw_reset()) go('login');
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $email=mb_strtolower(mb_substr(post('email'),0,190));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)){ view('auth_forgot',['sent'=>false,'email'=>$email,'error'=>'Saisissez une adresse e-mail valide.']); return; }
    $ip=$_SERVER['REMOTE_ADDR']??'';
    $byMail=(int)q("SELECT COUNT(*) FROM audit_log WHERE action='password.forgot' AND details=? AND created_at>NOW()-INTERVAL 15 MINUTE",[$email])->fetchColumn();
    $byIp=(int)q("SELECT COUNT(*) FROM audit_log WHERE action='password.forgot' AND ip=? AND created_at>NOW()-INTERVAL 15 MINUTE",[$ip])->fetchColumn();
    audit('password.forgot',$email);
    $u=q('SELECT u.*,r.code role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=? AND u.active=1',[$email])->fetch();
    if($u && $byMail<3 && $byIp<10){
      $mailed=false;
      if(setting('mail.enabled')==='1'){ $url=reset_create_link((int)$u['id']); $mailed=send_mail($u['email'],'BMS Gestion – réinitialisation du mot de passe',"Bonjour {$u['name']},\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable ".reset_minutes()." minutes, utilisable une seule fois) :\n$url\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.\n\nBMS Gestion"); }
      if($mailed) audit('password.reset_mailed',$u['email'],(int)$u['id']);
      else {   // pas d'envoi d'e-mail : le lien n'est pas conservé, la demande est transmise aux administrateurs
        if(isset($url)) q('UPDATE password_resets SET expires_at=LEAST(expires_at,NOW()) WHERE user_id=? AND token_hash IS NOT NULL AND used_at IS NULL',[$u['id']]);   // envoi échoué : le lien créé n'est jamais révélé
        q('INSERT INTO password_resets(user_id,requested_ip) VALUES(?,?)',[$u['id'],$ip]);
        notify(reset_managers($u),"Mot de passe oublié : {$u['name']} ({$u['email']}) demande un lien de réinitialisation.","user&id={$u['id']}");
      }
    }
    $_SESSION['forgot_email']=$email; go('forgot&sent=1');
  }
  $sent=get('sent')==='1'; $email=$sent?($_SESSION['forgot_email']??''):'';
  view('auth_forgot',['sent'=>$sent,'email'=>$email,'error'=>'','mail'=>setting('mail.enabled')==='1']); return;
}

/* ---------- Choix du nouveau mot de passe à partir d'un lien à usage unique ---------- */
if($r==='reset'){
  if(!has_pw_reset()) go('login');
  $tok=is_string($_POST['token']??null)?$_POST['token']:(is_string($_GET['token']??null)?$_GET['token']:'');
  $link=reset_find($tok); $error='';
  if($link && $_SERVER['REQUEST_METHOD']==='POST'){
    $pw=(string)($_POST['password']??''); $pw2=(string)($_POST['password2']??'');
    if(mb_strlen($pw)<pw_min()) $error='Le mot de passe doit contenir au moins '.pw_min().' caractères.';
    elseif($pw!==$pw2) $error='Les deux mots de passe ne correspondent pas.';
    elseif(mb_strtolower($pw)===mb_strtolower($link['email'])) $error='Le mot de passe ne peut pas être votre adresse e-mail.';
    else {
      $db->beginTransaction();
      $ok=q('UPDATE password_resets SET used_at=NOW() WHERE id=? AND used_at IS NULL AND expires_at>NOW()',[$link['id']])->rowCount()===1;
      if($ok){
        q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$link['user_id']]);
        q('UPDATE password_resets SET expires_at=LEAST(expires_at,NOW()) WHERE user_id=? AND used_at IS NULL AND token_hash IS NOT NULL',[$link['user_id']]);
        q('UPDATE password_resets SET handled_at=NOW() WHERE user_id=? AND handled_at IS NULL',[$link['user_id']]);
        $n=end_user_sessions((int)$link['user_id'],'password_reset');
        $db->commit(); audit('password.reset',"{$link['email']} ($n session(s) fermée(s))",(int)$link['user_id']);
        flash('Mot de passe modifié. Connectez-vous avec votre nouveau mot de passe.'); go('login');
      }
      $db->rollBack(); $link=null;
    }
  }
  if(!$link && $tok!=='') audit('password.reset_invalid',substr(hash('sha256',$tok),0,12));
  view('auth_reset',['link'=>$link,'token'=>$tok,'error'=>$error,'min'=>pw_min()]); return;
}

/* ---------- Connexion ---------- */
$error=''; $email='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $email=mb_strtolower(post('email'));
  $lock=setting_int('security.lock_minutes',15,1,1440);
  $fails=q("SELECT COUNT(*) FROM audit_log WHERE action='login.failed' AND details=? AND created_at>NOW()-INTERVAL ? MINUTE",[$email,$lock])->fetchColumn();
  $u=q('SELECT * FROM users WHERE email=? AND active=1',[$email])->fetch();
  if($fails>=setting_int('security.max_fails',5,3,20)){ $error="Trop de tentatives. Réessayez dans $lock minutes."; audit('login.locked',$email); }
  elseif($u && password_verify((string)($_POST['password']??''),$u['password_hash'])){
    session_regenerate_id(true); $_SESSION['uid']=(int)$u['id']; session_track((int)$u['id']); audit('login.ok'); go('dashboard');
  } else { audit('login.failed',$email); $error='E-mail ou mot de passe incorrect.'; }
}
view('login',['error'=>$error,'email'=>$email]);
