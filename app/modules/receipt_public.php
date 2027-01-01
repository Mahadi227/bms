<?php
/* Page publique d'un reçu partagé (027, phase G) : ?r=receipt_public&t=<jeton>. Appelée avant le contrôle de session et de formulaire
   (public/index.php), en lecture seule et en GET uniquement. Le jeton (64 caractères aléatoires) n'est comparé qu'à son empreinte SHA-256 ;
   expiré, révoqué ou inconnu : même réponse « lien invalide » (rien n'indique si un reçu existe). Chaque refus est journalisé avec l'adresse IP,
   et au-delà de 20 refus en 15 minutes depuis la même adresse, les jetons invalides sont bloqués (un lien valable reste toujours servi) (sur le modèle du verrouillage de connexion).
   Le téléphone du client est masqué ; aucune donnée n'est modifiable ; aucune confirmation de réception n'est déduite d'une consultation. */
header('Cache-Control: no-store, private'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow');
$company=has_receipts()?(q('SELECT name FROM companies WHERE id=1')->fetchColumn() ?: 'Busy Multi Services'):'Busy Multi Services';
$ip=$_SERVER['REMOTE_ADDR']??'';
$fail=function(int $code,string $title,string $msg) use($company): void { http_response_code($code); $err=[$title,$msg]; require __DIR__.'/../views/receipt_public.php'; exit; };
if($_SERVER['REQUEST_METHOD']!=='GET') $fail(405,'Méthode non autorisée','Cette page se consulte uniquement.');
if(!has_receipts()) $fail(404,'Lien invalide ou expiré','Ce lien ne donne accès à aucun reçu.');
$sh=receipt_share_find(get('t'));
$p=$sh?receipt_pay_row(receipt_first_payment((int)$sh['receipt_id'])):null;
if(!$sh || !$p){ if((int)q("SELECT COUNT(*) FROM audit_log WHERE action='receipt.public_denied' AND ip=? AND created_at>NOW()-INTERVAL 15 MINUTE",[$ip])->fetchColumn()>=20)
    $fail(429,'Trop de tentatives','Réessayez dans quelques minutes.'); audit('receipt.public_denied',get('t')===''?'jeton absent':'jeton invalide, expiré ou révoqué',null);
  $fail(404,'Lien invalide ou expiré','Ce lien de consultation n’est plus valable. Demandez un nouveau lien à '.$company.'.'); }
$D=receipt_sheet_data($p,true); $D['phone']=phone_mask($D['phone']);
/* Les robots d aperçu de lien (WhatsApp, réseaux sociaux, moteurs) ne sont pas comptés comme des ouvertures. */
$bot=(bool)preg_match('/WhatsApp|facebookexternalhit|Facebot|TelegramBot|Twitterbot|Slackbot|LinkedInBot|Discordbot|SkypeUriPreview|bot\\b|crawler|spider|preview/i',$_SERVER['HTTP_USER_AGENT']??'');
if(!$bot) q('UPDATE receipt_shares SET views=views+1,last_view_at=NOW() WHERE id=?',[$sh['id']]);
audit('receipt.public_view',"{$D['R']['number']} lien #{$sh['id']}".($bot?' (aperçu automatique)':''),null);
extract($D); $dup=false; $pv=false; $err=null;
require __DIR__.'/../views/receipt_public.php';
