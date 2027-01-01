<?php
declare(strict_types=1);
$config = require (getenv('BMS_CONFIG') ?: __DIR__.'/../config.php'); // BMS_CONFIG : base de test (tests/authz_test.php)
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>$config['https']]);
ini_set('session.use_strict_mode','1');
if(($_GET['r']??null)!=='receipt_public') session_start();   // reçu partagé (027) : page publique sans session ni cookie
$db = new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);

function q(string $sql,array $p=[]): PDOStatement { global $db; $s=$db->prepare($sql); $s->execute($p); return $s; }
function e(mixed $v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function post(string $k): string { return is_string($_POST[$k]??null)?trim($_POST[$k]):''; }
function get(string $k): string { return is_string($_GET[$k]??null)?trim($_GET[$k]):''; }
function go(string $r): never { header("Location: ?r=$r"); exit; }
function flash(string $m): void { $_SESSION['flash']=$m; }
function csrf(): string { return $_SESSION['csrf']??=bin2hex(random_bytes(32)); }
function field(): string { return '<input type="hidden" name="csrf" value="'.csrf().'">'; }
function audit(string $a,string $d='',?int $uid=null): void {
  q('INSERT INTO audit_log(user_id,action,details,ip) VALUES(?,?,?,?)',[$uid??($_SESSION['uid']??null),$a,mb_substr($d,0,255),$_SERVER['REMOTE_ADDR']??'']);
}
function user(bool $fresh=false): ?array {
  static $u=false;
  if(empty($_SESSION['uid'])) return null;
  if($fresh||$u===false||($u && $u['id']!=$_SESSION['uid']))
    $u=q('SELECT u.*,r.code role,r.name role_name,a.name agency FROM users u JOIN roles r ON r.id=u.role_id JOIN agencies a ON a.id=u.agency_id WHERE u.id=? AND u.active=1',[$_SESSION['uid']])->fetch() ?: null;
  return $u;
}
/** Paramètres de la table settings (migration 003). Retourne $def si la table n'existe pas encore. */
function setting(string $k,string $def=''): string {
  static $s=null;
  if($s===null){ try{ $s=q('SELECT k,v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR); } catch(PDOException){ $s=[]; } }
  return $s[$k]??$def;
}
function setting_int(string $k,int $def,int $min,int $max): int { return max($min,min($max,(int)setting($k,(string)$def))); }
const TOGGLE_MODULES=['pos'=>'Caisse et encaissements','quotes'=>'Devis et commandes','services'=>'Services et prix','crm'=>'CRM et demandes','reception'=>'Accueil et réception','production'=>'Production et stocks'];
function module_on(string $m): bool { return !isset(TOGGLE_MODULES[$m]) || setting("module.$m",'1')!=='0'; }
/** Codes de permission effectifs d'un rôle ; une permission d'un module désactivé est refusée à tous. */
function role_perms(int $roleId): array {
  static $c=[];
  if(!isset($c[$roleId])){
    try{ $rows=q('SELECT p.code,p.module FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?',[$roleId])->fetchAll(); }
    catch(PDOException){ $rows=array_map(fn($x)=>['code'=>$x,'module'=>'core'],q('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?',[$roleId])->fetchAll(PDO::FETCH_COLUMN)); }
    $c[$roleId]=[]; foreach($rows as $x) if(module_on($x['module'])) $c[$roleId][$x['code']]=true;
  }
  return $c[$roleId];
}
/** Rôles additionnels (migration 024) : absents tant que la base n'est pas migrée, les droits restent alors ceux du seul rôle principal. */
function has_user_roles(): bool { return has_col('user_roles','role_id'); }
/** Identifiants de tous les rôles d'un utilisateur : le rôle principal d'abord, puis les rôles additionnels. */
function user_role_ids(int $uid,int $primary): array {
  static $c=[];
  if(!isset($c[$uid])) $c[$uid]=array_values(array_unique(array_merge([$primary],has_user_roles()?array_map('intval',q('SELECT role_id FROM user_roles WHERE user_id=? ORDER BY role_id',[$uid])->fetchAll(PDO::FETCH_COLUMN)):[])));
  return $c[$uid];
}
/** Permissions effectives d'un utilisateur : union des permissions de tous ses rôles (modules désactivés exclus). */
function user_perms(array $u): array { $p=[]; foreach(user_role_ids((int)$u['id'],(int)$u['role_id']) as $rid) $p+=role_perms($rid); return $p; }
/** Fragment SQL « le rôle $rp.role_id appartient à l'utilisateur $u » (principal ou additionnel), pour les listes d'utilisateurs ayant une permission. */
function role_of_user_sql(string $rp='rp',string $u='u'): string { return has_user_roles()?"($rp.role_id=$u.role_id OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=$u.id AND ur.role_id=$rp.role_id))":"$rp.role_id=$u.role_id"; }
function can(string $perm): bool { $u=user(); return $u && isset(user_perms($u)[$perm]); }
/* Historique personnel : masqué pour l'agent d'accueil ; seuls les responsables habilités (supervision accueil, journal) le consultent. */
/** Colonne présente dans la base ? Permet au code de fonctionner sur une base pas encore migrée (fonction nouvelle masquée, calcul antérieur conservé). */
function has_col(string $t,string $c): bool { static $h=[]; if(!isset($h["$t.$c"])){ try{ q("SELECT `$c` FROM `$t` LIMIT 0"); $h["$t.$c"]=true; } catch(PDOException){ $h["$t.$c"]=false; } } return $h["$t.$c"]; }
/** Écran qui exige une migration non appliquée : retour au tableau de bord avec un message, jamais d'erreur SQL. */
function schema_pending(string $mig): never { flash("Cette fonction nécessite la mise à jour de la base de données (migration $mig)."); go('dashboard&home=1'); }
function can_view_history(): bool { return user() && (!can('reception.queue') || can('reception.supervise') || can('audit.view')); }
function need(string ...$perms): void {
  foreach($perms as $p) if(can($p)) return;
  audit('access.denied',($_GET['r']??'').' ['.implode(',',$perms).']');
  http_response_code(403); exit('Accès refusé');
}
function is_super(): bool { return (user()['role']??'')==='super_admin'; }
function view(string $name,array $data=[]): void {
  extract($data); $me=user();
  ob_start(); require __DIR__."/views/$name.php"; $content=ob_get_clean();
  require __DIR__.'/views/layout.php';
}
/** Fichier statique versionné (date de modification) : le navigateur recharge la feuille de style ou le script dès qu'ils changent. */
function asset(string $f): string { $p=__DIR__.'/../public/assets/'.$f; return 'assets/'.$f.(is_file($p)?'?v='.filemtime($p):''); }
function fcfa(mixed $n): string { return number_format((int)$n,0,',',' ').' FCFA'; }
const QUOTE_STATUSES=['Brouillon','Devis envoyé','Accepté','Commande confirmée','En cours','Contrôle','Prête','Livrée','Terminée'];
/** Restreint à l'agence de l'utilisateur, sauf super admin ou permission scope.all (vue consolidée). */
function in_scope(string $col='agency_id'): array { $m=user(); return ($m['role']==='super_admin'||can('scope.all'))?['',[]]:[" AND $col=?",[$m['agency_id']]]; }
function qnum(array $q): string { return $q['number']??('DV-'.str_pad((string)$q['id'],3,'0',STR_PAD_LEFT)); }
/** Catégories de bénéficiaire des bons (cahier v2.1 : Agent, Particulier, Institution ; référentiel des tiers à venir). */
const BENEF_CATEGORIES=['Agent','Particulier','Institution'];
function benef_category(string $v): ?string { return in_array($v,BENEF_CATEGORIES,true)?$v:null; }
function int_post(string $k): int { return (int)preg_replace('/\D/','',post($k)); }
require __DIR__.'/reporting.php';
require __DIR__.'/frontoffice.php';
require __DIR__.'/notify.php';
require __DIR__.'/finance.php';
require __DIR__.'/fin.php';
require __DIR__.'/production.php';
require __DIR__.'/stock.php';
require __DIR__.'/deliveries.php';
require __DIR__.'/machines.php';
require __DIR__.'/password.php';
require __DIR__.'/phones.php';
require __DIR__.'/hr.php';
require __DIR__.'/dept.php';

/* Sessions suivies en base : expiration par inactivité et révocation par l'administrateur */
function sid_hash(): string { return hash('sha256',session_id()); }
function session_track(int $uid): void {
  try{ q('INSERT INTO user_sessions(sid,user_id,ip,user_agent) VALUES(?,?,?,?)',[sid_hash(),$uid,$_SERVER['REMOTE_ADDR']??'',mb_substr($_SERVER['HTTP_USER_AGENT']??'',0,255)]); } catch(PDOException){}
}
function session_close(string $reason): void {
  try{ q('UPDATE user_sessions SET ended_at=NOW(),end_reason=? WHERE sid=? AND ended_at IS NULL',[$reason,sid_hash()]); } catch(PDOException){}
}
/** Appelée à chaque requête authentifiée. Retourne false si la session doit être fermée. */
/** $touch=false : requête de fond (actualisation de la cloche), qui ne compte pas comme une activité et ne repousse donc pas l’expiration pour inactivité. */
function session_guard(bool $touch=true): bool {
  if(empty($_SESSION['uid'])) return true;
  try{ $s=q('SELECT user_id,ended_at,last_seen_at<NOW()-INTERVAL ? MINUTE idle,last_seen_at<NOW()-INTERVAL 1 MINUTE stale FROM user_sessions WHERE sid=?',[setting_int('security.session_idle',30,5,720),sid_hash()])->fetch(); }
  catch(PDOException){ return true; } // migration 003 non appliquée : comportement d'origine
  $why=match(true){ !$s||$s['user_id']!=$_SESSION['uid'] => 'unknown', $s['ended_at']!==null => 'revoked', (bool)$s['idle'] => 'timeout', default => '' };
  if($why===''){ if($touch && $s['stale']) q('UPDATE user_sessions SET last_seen_at=NOW() WHERE sid=?',[sid_hash()]); return true; }
  if($why==='timeout') session_close('timeout');
  audit('session.'.$why);
  $_SESSION=[]; session_regenerate_id(true);
  return false;
}
function end_user_sessions(int $uid,string $reason): int {
  return q('UPDATE user_sessions SET ended_at=NOW(),end_reason=? WHERE user_id=? AND ended_at IS NULL',[$reason,$uid])->rowCount();
}
