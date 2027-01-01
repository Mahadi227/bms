<?php
if($r==='system'){
  need('system.view');
  $dbName=q('SELECT DATABASE()')->fetchColumn();
  $tables=q('SELECT table_name t,table_rows n,ROUND((data_length+index_length)/1024) kb FROM information_schema.tables WHERE table_schema=? ORDER BY table_name',[$dbName])->fetchAll();
  $dump=null; foreach(['/usr/bin/mysqldump','C:/xampp/mysql/bin/mysqldump.exe'] as $p) if(@is_file($p)) $dump=$p;
  view('system',['tables'=>$tables,'dump'=>$dump,'info'=>[
    'Version PHP'=>PHP_VERSION.' ('.PHP_SAPI.')',
    'Serveur de base de données'=>q('SELECT VERSION()')->fetchColumn(),
    'Base'=>$dbName.' : '.number_format(array_sum(array_column($tables,'kb'))/1024,1,',',' ').' Mo',
    'Heure PHP / base'=>date('Y-m-d H:i:s').' / '.q('SELECT NOW()')->fetchColumn(),
    'Fuseau PHP'=>date_default_timezone_get(),
    'Extensions requises'=>implode(', ',array_map(fn($x)=>$x.(extension_loaded($x)?' ✓':' ✗ MANQUANTE'),['pdo_mysql','mbstring','openssl'])),
    'Cookies sécurisés (https)'=>$GLOBALS['config']['https']?'Oui':'Non : à activer en production',
    'Affichage des erreurs'=>ini_get('display_errors')?'Activé : à désactiver en production':'Désactivé',
    'Limite mémoire / envoi'=>ini_get('memory_limit').' / '.ini_get('upload_max_filesize'),
    'Espace disque libre'=>($f=@disk_free_space(__DIR__))!==false?number_format($f/1073741824,1,',',' ').' Go':'Inconnu',
  ]]);
} else {
  need('admin.dashboard');
  $idle=setting_int('security.session_idle',30,5,720);
  $n=fn(string $sql,array $p=[])=>(int)q($sql,$p)->fetchColumn();
  view('admin',['k'=>[
    'users'=>$n('SELECT COUNT(*) FROM users WHERE active=1'),'users_off'=>$n('SELECT COUNT(*) FROM users WHERE active=0'),
    'roles'=>$n('SELECT COUNT(*) FROM roles'),'agencies'=>$n('SELECT COUNT(*) FROM agencies'),'depts'=>$n('SELECT COUNT(*) FROM departments WHERE active=1'),
    'sessions'=>$n('SELECT COUNT(*) FROM user_sessions WHERE ended_at IS NULL AND last_seen_at>NOW()-INTERVAL ? MINUTE',[$idle]),
    'logins'=>$n("SELECT COUNT(*) FROM audit_log WHERE action='login.ok' AND created_at>NOW()-INTERVAL 24 HOUR"),
    'fails'=>$n("SELECT COUNT(*) FROM audit_log WHERE action='login.failed' AND created_at>NOW()-INTERVAL 24 HOUR"),
    'denied'=>$n("SELECT COUNT(*) FROM audit_log WHERE action='access.denied' AND created_at>NOW()-INTERVAL 24 HOUR"),
    'devices'=>$n('SELECT COUNT(*) FROM attendance_devices WHERE active=1'),
    'devices_silent'=>$n('SELECT COUNT(*) FROM attendance_devices WHERE active=1 AND (last_seen_at IS NULL OR last_seen_at<NOW()-INTERVAL 24 HOUR)'),
    'never'=>$n("SELECT COUNT(*) FROM users u WHERE u.active=1 AND NOT EXISTS(SELECT 1 FROM audit_log l WHERE l.user_id=u.id AND l.action='login.ok')")],
   'recent'=>q("SELECT l.*,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action NOT IN('login.ok','logout','login.failed') ORDER BY l.id DESC LIMIT 15")->fetchAll()]);
}
