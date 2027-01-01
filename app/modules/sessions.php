<?php
need('security.manage');
$idle=setting_int('security.session_idle',30,5,720);
if($_SERVER['REQUEST_METHOD']==='POST'){
  $s=q('SELECT s.*,u.email FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.ended_at IS NULL',[(int)post('id')])->fetch();
  if(!$s) flash('Session introuvable ou déjà fermée.');
  elseif($s['sid']===sid_hash()) flash('C’est votre session actuelle : utilisez « Se déconnecter ».');
  else { q("UPDATE user_sessions SET ended_at=NOW(),end_reason='revoked' WHERE id=?",[$s['id']]); audit('session.revoke',"{$s['email']} #{$s['id']}");
    notify([(int)$s['user_id']],'Une de vos sessions a été fermée par un administrateur','profile'); flash('Session fermée : l’utilisateur devra se reconnecter.'); }
  go('sessions');
}
view('sessions',['idle'=>$idle,
 'active'=>q('SELECT s.*,u.name,u.email,s.sid=? mine FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.ended_at IS NULL AND s.last_seen_at>NOW()-INTERVAL ? MINUTE ORDER BY s.last_seen_at DESC',[sid_hash(),$idle])->fetchAll(),
 'logins'=>q("SELECT l.*,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action LIKE 'login.%' OR l.action LIKE 'session.%' OR l.action='logout' ORDER BY l.id DESC LIMIT 60")->fetchAll(),
 'fails'=>q("SELECT details email,ip,COUNT(*) n,MAX(created_at) last FROM audit_log WHERE action='login.failed' AND created_at>NOW()-INTERVAL 24 HOUR GROUP BY details,ip ORDER BY n DESC LIMIT 20")->fetchAll(),
 'denied'=>q("SELECT l.*,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action='access.denied' ORDER BY l.id DESC LIMIT 20")->fetchAll()]);
