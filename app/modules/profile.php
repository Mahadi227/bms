<?php
/* Mon profil : tout utilisateur connecté consulte son compte (identité, rôle, droits accordés, sessions, connexions récentes),
   change son propre mot de passe (mot de passe actuel exigé) et ferme ses autres sessions ouvertes.
   Le nom, l'e-mail, le rôle, l'agence et le département restent gérés par un administrateur (Utilisateurs) : aucune élévation possible ici. */
$me=user(true); $uid=(int)$me['id']; $min=pw_min(); $tracked=true;
try{ q('SELECT 1 FROM user_sessions LIMIT 0'); } catch(PDOException){ $tracked=false; }

if($_SERVER['REQUEST_METHOD']==='POST'){
  $do=post('do');
  if($do==='password'){
    $cur=(string)($_POST['current']??''); $pw=(string)($_POST['password']??''); $pw2=(string)($_POST['password2']??'');
    $hash=(string)q('SELECT password_hash FROM users WHERE id=?',[$uid])->fetchColumn();
    if(!password_verify($cur,$hash)){ audit('user.password_self_fail'); flash('Mot de passe actuel incorrect. Rien n’a été modifié.'); go('profile#password'); }
    if(mb_strlen($pw)<$min){ flash("Le nouveau mot de passe doit contenir au moins $min caractères."); go('profile#password'); }
    if($pw!==$pw2){ flash('Les deux saisies du nouveau mot de passe ne correspondent pas.'); go('profile#password'); }
    if(mb_strtolower($pw)===mb_strtolower($me['email'])){ flash('Le mot de passe ne peut pas être votre adresse e-mail.'); go('profile#password'); }
    if(password_verify($pw,$hash)){ flash('Le nouveau mot de passe doit être différent de l’actuel.'); go('profile#password'); }
    $n=in_tx(function() use($uid,$pw,$tracked){
      q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$uid]);
      $n=$tracked?q('UPDATE user_sessions SET ended_at=NOW(),end_reason=? WHERE user_id=? AND ended_at IS NULL AND sid<>?',['password',$uid,sid_hash()])->rowCount():0;
      audit('user.password_self',$n?"$n autre(s) session(s) fermée(s)":''); return $n;
    });
    flash('Mot de passe modifié.'.($n?" $n autre(s) session(s) ont été fermée(s).":'')); go('profile');
  }
  if($do==='sessions' && $tracked && can('security.manage')){
    $n=q('UPDATE user_sessions SET ended_at=NOW(),end_reason=? WHERE user_id=? AND ended_at IS NULL AND sid<>?',['self',$uid,sid_hash()])->rowCount();
    audit('session.end_others',"$n session(s)"); flash($n?"$n autre(s) session(s) fermée(s).":'Aucune autre session ouverte.'); go('profile#sessions');
  }
  go('profile');
}

$dept=has_col('users','department_id') && $me['department_id'] ? q('SELECT name FROM departments WHERE id=?',[$me['department_id']])->fetchColumn() : null;
$phone=null;
if(has_col('users','person_id') && $me['person_id']){
  $p=q('SELECT normalized,raw FROM person_phones WHERE person_id=? ORDER BY is_primary DESC,id LIMIT 1',[$me['person_id']])->fetch();
  if($p) $phone=function_exists('phone_display')?phone_display($p['normalized']):($p['raw']?:$p['normalized']);
}
$rids=user_role_ids((int)$me['id'],(int)$me['role_id']);   // rôle principal + rôles additionnels (migration 024)
$perms=q('SELECT DISTINCT p.code,COALESCE(p.label,p.code) label,p.module FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id IN('.qmarks($rids).') ORDER BY p.module,label',$rids)->fetchAll();
$roleNames=q('SELECT name FROM roles WHERE id IN('.qmarks($rids).') ORDER BY id='.(int)$me['role_id'].' DESC,name',$rids)->fetchAll(PDO::FETCH_COLUMN);
$byMod=[]; foreach($perms as $p) $byMod[$p['module']][]=$p['label'];
$seeSess=$tracked && can('security.manage'); $seeLog=can('audit.view');
$sessions=$seeSess?q('SELECT sid,ip,user_agent,created_at,last_seen_at FROM user_sessions WHERE user_id=? AND ended_at IS NULL ORDER BY last_seen_at DESC LIMIT 20',[$uid])->fetchAll():[];
$logins=!$seeLog?[]:q("SELECT action,ip,created_at FROM audit_log WHERE user_id=? AND action IN('login.ok','user.password_self','user.password_self_fail') ORDER BY id DESC LIMIT 8",[$uid])->fetchAll();
view('profile',['title'=>'Mon profil','u'=>$me,'dept'=>$dept,'phone'=>$phone,'byMod'=>$byMod,'nPerms'=>count($perms),'roleNames'=>$roleNames,'sessions'=>$sessions,'seeSess'=>$seeSess,'seeLog'=>$seeLog,'logins'=>$logins,'min'=>$min,'sid'=>sid_hash()]);
