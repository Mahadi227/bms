<?php
/* Mot de passe oublié (migration 013) : demandes, liens de réinitialisation à usage unique, envoi facultatif par e-mail.
   Le jeton n'est connu qu'au moment de sa création ; seule son empreinte SHA-256 est stockée. */

function has_pw_reset(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM password_resets LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
function reset_minutes(): int { return setting_int('security.reset_minutes',30,10,1440); }
function pw_min(): int { return setting_int('security.pw_min',10,8,64); }

/** Adresse absolue de l'application (pour les liens envoyés ou transmis). */
function app_url(string $query): string {
  $https=(bool)(($GLOBALS['config']['https']??false) || (($_SERVER['HTTPS']??'')!=='' && $_SERVER['HTTPS']!=='off'));
  $dir=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php')),'/');
  return ($https?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost')."$dir/index.php?$query";
}

/** Envoi d'un e-mail texte, uniquement si l'envoi est activé dans Paramètres (sinon : false, l'administrateur prend le relais). */
function send_mail(string $to,string $subject,string $body): bool {
  if(setting('mail.enabled')!=='1' || !filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
  $from=setting('mail.from'); $h=['MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: 8bit'];
  if(filter_var($from,FILTER_VALIDATE_EMAIL)) $h[]="From: $from";
  return @mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$body,implode("\r\n",$h));
}

/** Crée un lien à usage unique ; les liens précédents encore valides sont révoqués et les demandes en attente marquées traitées. Retourne l'URL. */
function reset_create_link(int $uid,?int $by=null): string {
  $tok=bin2hex(random_bytes(32));
  q('UPDATE password_resets SET expires_at=LEAST(expires_at,NOW()) WHERE user_id=? AND token_hash IS NOT NULL AND used_at IS NULL',[$uid]);
  q('UPDATE password_resets SET handled_at=NOW() WHERE user_id=? AND token_hash IS NULL AND handled_at IS NULL',[$uid]);
  q('INSERT INTO password_resets(user_id,token_hash,requested_ip,created_by,expires_at) VALUES(?,?,?,?,NOW()+INTERVAL ? MINUTE)',[$uid,hash('sha256',$tok),$_SERVER['REMOTE_ADDR']??null,$by,reset_minutes()]);
  return app_url('r=reset&token='.$tok);
}

/** Lien valide (non utilisé, non expiré, compte actif) ou null. */
function reset_find(string $tok): ?array {
  if(!preg_match('/^[a-f0-9]{64}$/',$tok)) return null;
  return q('SELECT pr.id,pr.user_id,u.email,u.name FROM password_resets pr JOIN users u ON u.id=pr.user_id
    WHERE pr.token_hash=? AND pr.used_at IS NULL AND pr.expires_at>NOW() AND u.active=1',[hash('sha256',$tok)])->fetch() ?: null;
}

/** Demande en attente la plus récente pour un utilisateur (affichée sur sa fiche). */
function reset_pending(int $uid): ?array {
  return has_pw_reset()?(q('SELECT * FROM password_resets WHERE user_id=? AND token_hash IS NULL AND handled_at IS NULL ORDER BY id DESC LIMIT 1',[$uid])->fetch() ?: null):null;
}

/** Destinataires d'une demande : gestionnaires des utilisateurs de l'agence du compte et super administrateurs. */
function reset_managers(array $u): array {
  $ids=array_keys(users_with('users.manage',(int)$u['agency_id']));
  $sup=q("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='super_admin' AND u.active=1")->fetchAll(PDO::FETCH_COLUMN);
  if($u['role']==='super_admin') $ids=$sup;   // un compte super administrateur n'est réinitialisable que par un super administrateur
  return array_values(array_diff(array_unique(array_map('intval',array_merge($ids,$sup))),[(int)$u['id']]));
}
