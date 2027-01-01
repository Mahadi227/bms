<?php
/* Identité centrale (migration 014) : recherche par téléphone pour les formulaires (JSON) et résolution des doublons hérités. */
/* Sans 014 : seules les recherches de l'accueil, de la nouvelle fiche client et de la nouvelle demande restent disponibles, sur les fiches clients de l'agence (customer_phone_lookup). */
if(!has_persons() && !($r==='person_lookup' && in_array(get('context'),['reception','crm','request'],true))){ http_response_code(404); exit('Page introuvable'); }

/* ---------- GET ?r=person_lookup&context=…&phone=… : lecture seule, réservée au droit du formulaire concerné ---------- */
if($r==='person_lookup'){
  $contexts=['crm'=>['crm.view','crm.create','crm.manage'],'reception'=>['reception.queue'],'quote'=>['quotes.manage'],'request'=>['requests.create'],'pos'=>['pos.use'],'user'=>['users.manage']];
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  $out=function(int $code,array $body){ http_response_code($code); echo json_encode($body,JSON_UNESCAPED_UNICODE); exit; };
  $ctx=get('context');
  if(!isset($contexts[$ctx])) $out(400,['success'=>false,'message'=>'Contexte inconnu.']);
  if(!array_filter($contexts[$ctx],'can')){ audit('access.denied',"person_lookup $ctx"); $out(403,['success'=>false,'message'=>'Accès refusé.']); }
  // Anti-énumération : fenêtre glissante d'une minute par session, dépassement journalisé
  $max=setting_int('persons.lookup_per_minute',30,5,300); $now=time();
  $_SESSION['lookups']=array_values(array_filter($_SESSION['lookups']??[],fn($t)=>$t>$now-60));
  if(count($_SESSION['lookups'])>=$max){ if(empty($_SESSION['lookup_flagged'])||$_SESSION['lookup_flagged']<$now-60){ audit('person.lookup_limited',"$ctx ($max/min)"); $_SESSION['lookup_flagged']=$now; }
    header('Retry-After: 60'); $out(429,['success'=>false,'message'=>'Trop de recherches : patientez une minute.']); }
  $_SESSION['lookups'][]=$now;
  $phone=get('phone'); if(mb_strlen($phone)>30) $out(422,['success'=>false,'message'=>'Numéro trop long.']);
  try{ $out(200,has_persons()?person_lookup($phone,$ctx):customer_phone_lookup($phone)); } catch(Throwable){ $out(500,['success'=>false,'message'=>'Erreur serveur : réessayez.']); }
}

/* ---------- Doublons de téléphones hérités de la reprise : jamais de fusion automatique ---------- */
need('crm.manage');
/** Fiches dont le téléphone n'est pas porté par leur personne : numéro invalide, déjà pris (conflit) ou redevenu libre. */
function phone_conflicts(): array {
  [$w,$p]=in_scope('c.agency_id'); $out=[];
  foreach(q("SELECT c.id,c.name,c.phone,c.agency_id,c.person_id,a.name agency FROM customers c JOIN agencies a ON a.id=c.agency_id
    WHERE c.phone IS NOT NULL AND TRIM(c.phone)<>'' AND NOT EXISTS(SELECT 1 FROM person_phones pp WHERE pp.person_id=c.person_id)$w ORDER BY c.id",$p) as $c){
    $n=phone_normalize($c['phone']); $o=$n?phone_owner($n):null;
    $c['normalized']=$n; $c['owner']=$o; $c['kind']=!$n?'invalide':($o?'conflit':'libre');
    $c['owner_fiche']=$o?q('SELECT id FROM customers WHERE person_id=? AND agency_id=?',[$o['person_id'],$c['agency_id']])->fetchColumn():false;
    $c['owner_user']=$o?q('SELECT name FROM users WHERE person_id=?',[$o['person_id']])->fetchColumn():false;
    $out[]=$c; }
  return $out;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  $id=(int)post('id'); $c=null; foreach(phone_conflicts() as $x) if($x['id']===$id) $c=$x;
  if(!$c){ flash('Fiche introuvable ou déjà résolue.'); go('phone_conflicts'); }
  try{
    if(post('action')==='link' && $c['kind']==='conflit'){   // même personne : la fiche devient un profil de la personne qui porte le numéro
      if($c['owner_fiche']) throw new DomainException('Cette personne a déjà une fiche dans cette agence : corrigez plutôt le numéro de l’une des deux fiches.');
      in_tx(function() use($c){ $old=(int)$c['person_id'];
        q('UPDATE customers SET person_id=? WHERE id=?',[$c['owner']['person_id'],$c['id']]); person_sync_customers((int)$c['owner']['person_id']);
        if($old && !(int)q('SELECT (SELECT COUNT(*) FROM customers WHERE person_id=?)+(SELECT COUNT(*) FROM users WHERE person_id=?)',[$old,$old])->fetchColumn()) q("UPDATE persons SET status='archived' WHERE id=?",[$old]); });
      audit('person.link',"client #{$c['id']} {$c['name']} → personne #{$c['owner']['person_id']} ({$c['normalized']})"); flash('Fiche rattachée à la personne existante.');
    } elseif(post('action')==='assign' && $c['kind']==='libre'){
      $pid=(int)$c['person_id']; if(!$pid){ $pid=person_create($c['name'],null,null); q('UPDATE customers SET person_id=? WHERE id=?',[$pid,$c['id']]); }
      person_set_primary($pid,$c['normalized'],'Résolution des doublons'); audit('person.phone',"client #{$c['id']} : ∅ → {$c['normalized']}"); flash('Numéro attribué à la fiche.');
    } else flash('Action impossible pour ce cas : corrigez le numéro depuis la fiche.');
  } catch(DomainException $x){ flash($x->getMessage()); }
  go('phone_conflicts');
}
view('phone_conflicts',['list'=>phone_conflicts()]);
