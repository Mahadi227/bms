<?php
/* API des terminaux de pointage (023) : POST JSON authentifié par numéro de série + jeton (seule son empreinte SHA-256 est en base),
   adresse IP vérifiée si elle est renseignée. Sans session ni CSRF : appelée avant le contrôle des formulaires (public/index.php).
   Aucune donnée biométrique n'est acceptée ni conservée : seuls le numéro d'enrôlement, l'horodatage et le type sont lus.
   Corps : {"punches":[{"enroll":"12","time":"2026-12-23 08:01:00","type":"in"}]} – 5 000 pointages au plus par envoi. */
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$out=function(int $code,array $body): never { http_response_code($code); echo json_encode($body,JSON_UNESCAPED_UNICODE); exit; };
if($_SERVER['REQUEST_METHOD']!=='POST') $out(405,['error'=>'POST attendu']);
if(!has_hr()) $out(503,['error'=>'Fonction indisponible : migration 023 non appliquée']);
$serial=mb_strtoupper(trim((string)($_SERVER['HTTP_X_DEVICE_SERIAL']??'')));
$tok=preg_match('/^Bearer\s+(\S+)$/i',(string)($_SERVER['HTTP_AUTHORIZATION']??''),$m)?$m[1]:(string)($_SERVER['HTTP_X_DEVICE_TOKEN']??'');
$d=$serial!==''?q('SELECT * FROM attendance_devices WHERE serial=?',[$serial])->fetch():null;
if(!$d||!$d['active']||!$d['token_hash']||$tok===''||!hash_equals($d['token_hash'],hash('sha256',$tok))||($d['ip'] && $d['ip']!==($_SERVER['REMOTE_ADDR']??''))){
  audit('attendance.push_denied',mb_substr($serial,0,60).' '.($_SERVER['REMOTE_ADDR']??'')); $out(401,['error'=>'Terminal non autorisé']); }
$body=json_decode((string)file_get_contents('php://input',false,null,0,2*1024*1024),true);
$rows=is_array($body) && is_array($body['punches']??null)?$body['punches']:null;
if($rows===null||count($rows)>5000) $out(422,['error'=>'Format attendu : {"punches":[{"enroll":"12","time":"AAAA-MM-JJ HH:MM:SS","type":"in"}]}, 5000 au plus']);
$n=att_ingest(array_map(fn($p)=>is_array($p)?[is_scalar($p['enroll']??null)?$p['enroll']:'',is_scalar($p['time']??null)?$p['time']:'',is_scalar($p['type']??null)?$p['type']:'']:['','',''],$rows),'terminal',(int)$d['id']);
q('UPDATE attendance_devices SET last_seen_at=NOW() WHERE id=?',[$d['id']]);
audit('attendance.push',"{$d['serial']} lot #{$n['import']} : {$n['inserted']} nouveau(x), {$n['duplicates']} doublon(s), {$n['rejected']} rejeté(s)");
$out(200,['ok'=>true]+$n);
