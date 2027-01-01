<?php
/* Identité centrale et numéros de téléphone (migration 014).
   PhoneNumberService : phone_normalize / phone_display / phone_owner.
   PersonLookupService : person_lookup, person_create, person_set_primary, person_add_phone, person_remove_phone, person_for_user.
   L'unicité est garantie par UNIQUE(person_phones.normalized) ; les contrôles PHP ne servent qu'à produire des messages clairs. */

const PHONE_DEFAULT_CC='227';                 // Niger : pays par défaut
const PHONE_LABELS=['mobile'=>'Mobile','fixe'=>'Fixe','whatsapp'=>'WhatsApp','bureau'=>'Bureau'];

function has_persons(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM person_phones LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }

/** Format E.164 (+22790000000) ou null si invalide. +… / 00… = international (indicatif conservé) ; 8 chiffres = Niger.
    Même règle que la reprise SQL de la migration 014. */
function phone_normalize(?string $raw): ?string {
  $s=trim((string)$raw); if($s==='') return null;
  if(preg_match('#\pL|[/;,|]#u',preg_replace('/^(t[ée]l|phone)\.?\s*:?\s*/iu','',$s))) return null;   // texte libre ou plusieurs numéros (« ou », « / »…) : jamais deviné
  $g=preg_replace('/\D/','',$s);
  $d=match(true){ str_starts_with($s,'+') => $g, str_starts_with($g,'00') => substr($g,2), strlen($g)===8 => PHONE_DEFAULT_CC.$g,
    strlen($g)===11 && str_starts_with($g,PHONE_DEFAULT_CC) => $g, default => null };
  if($d===null || !preg_match('/^[1-9]\d{7,14}$/',$d)) return null;
  if(str_starts_with($d,PHONE_DEFAULT_CC) && !preg_match('/^227[2-9]\d{7}$/',$d)) return null;
  return '+'.$d;
}
/** Affichage lisible : +227 90 00 00 00 pour le Niger, E.164 tel quel pour l'étranger. */
function phone_display(?string $e164): string {
  if(!$e164) return '';
  return preg_match('/^\+227(\d{2})(\d{2})(\d{2})(\d{2})$/',$e164,$m)?"+227 $m[1] $m[2] $m[3] $m[4]":$e164;
}
/** Propriétaire d'un numéro normalisé (verrouillé si $lock, à appeler dans une transaction). */
function phone_owner(string $n,bool $lock=false): ?array {
  return q('SELECT pp.id phone_id,pp.person_id,pp.is_primary,p.full_name,p.first_name,p.last_name,p.email FROM person_phones pp JOIN persons p ON p.id=pp.person_id WHERE pp.normalized=?'.($lock?' FOR UPDATE':''),[$n])->fetch() ?: null;
}
function person_primary_phone(int $pid): ?string { return q('SELECT normalized FROM person_phones WHERE person_id=? AND is_primary=1',[$pid])->fetchColumn() ?: null; }
function person_phones(int $pid): array { return q('SELECT * FROM person_phones WHERE person_id=? ORDER BY is_primary DESC,id',[$pid])->fetchAll(); }
function phone_history(int $pid): array { return q('SELECT h.*,u.name author FROM person_phone_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.person_id=? ORDER BY h.id DESC LIMIT 30',[$pid])->fetchAll(); }
function phone_taken_message(array $o): string { return 'Ce numéro est déjà enregistré pour « '.$o['full_name'].' ».'; }

/** Exécute $f dans une transaction (réutilise celle de l'appelant si elle existe). */
function in_tx(callable $f): mixed {
  global $db; if($db->inTransaction()) return $f();
  $db->beginTransaction();
  try{ $r=$f(); $db->commit(); return $r; } catch(Throwable $x){ $db->rollBack(); throw $x; }
}
/** Erreur d'unicité MySQL (1062) → message métier : deux enregistrements simultanés ne créent jamais de doublon. */
function phone_insert(int $pid,string $n,string $raw,bool $primary,string $label='mobile'): void {
  try{ q('INSERT INTO person_phones(person_id,normalized,raw,is_primary,label,created_by) VALUES(?,?,?,?,?,?)',[$pid,$n,mb_substr($raw,0,30)?:null,$primary?1:0,$label,uid()]); }
  catch(PDOException $x){ if(($x->errorInfo[1]??0)==1062){ $o=phone_owner($n); throw new DomainException(($o?phone_taken_message($o):'Ce numéro vient d’être enregistré pour une autre personne.').' Aucun doublon n’a été créé.'); } throw $x; }
}
function phone_log(int $pid,?string $old,?string $new,string $action,string $reason=''): void {
  q('INSERT INTO person_phone_history(person_id,old_normalized,new_normalized,action,user_id,reason) VALUES(?,?,?,?,?,?)',[$pid,$old,$new,$action,uid(),mb_substr($reason,0,255)?:null]);
}
/** Recopie le numéro principal (format lisible) sur les fiches clients de la personne : écrans, recherches et PDF existants inchangés. */
function person_sync_customers(int $pid): void { q('UPDATE customers SET phone=? WHERE person_id=?',[phone_display(person_primary_phone($pid))?:null,$pid]); }

function person_create(string $name,?string $email,?string $n,string $raw=''): int {
  global $db; [$first,$last]=name_split($name);
  q('INSERT INTO persons(full_name,first_name,last_name,email,created_by) VALUES(?,?,?,?,?)',[mb_substr($name,0,120),$first,$last,$email?:null,uid()]); $pid=(int)$db->lastInsertId();
  if($n){ phone_insert($pid,$n,$raw,true); phone_log($pid,null,$n,'ajout'); }
  return $pid;
}
/** Prénom / nom indicatifs (premier mot / reste) : le nom complet reste la référence. */
/** Un nom doit contenir au moins une lettre : refuse un numéro saisi (ou prérempli) à la place du nom. */
function person_name_ok(?string $name): bool { return (bool)preg_match('/\p{L}/u',(string)$name); }
const PERSON_NAME_MSG='Le nom doit contenir des lettres : ne saisissez pas le numéro de téléphone à la place du nom.';
function name_split(string $name): array { $p=preg_split('/\s+/u',trim($name),2); return [mb_substr($p[0]??'',0,60)?:null,mb_substr($p[1]??'',0,60)?:null]; }

/** Change le numéro principal : refus s'il appartient à une autre personne ; un numéro secondaire de la même personne devient principal ; historique et auteur. */
function person_set_primary(int $pid,?string $new,string $reason=''): bool {
  return in_tx(function() use($pid,$new,$reason){
    $old=q('SELECT normalized FROM person_phones WHERE person_id=? AND is_primary=1 FOR UPDATE',[$pid])->fetchColumn() ?: null;
    if($old===$new) return false;
    if($new){ $o=phone_owner($new,true); if($o && (int)$o['person_id']!==$pid) throw new DomainException(phone_taken_message($o).' Modification refusée.'); }
    if($old) q('DELETE FROM person_phones WHERE person_id=? AND is_primary=1',[$pid]);
    if($new){ if(isset($o)&&$o) q('UPDATE person_phones SET is_primary=1 WHERE id=?',[$o['phone_id']]); else phone_insert($pid,$new,phone_display($new),true); }
    phone_log($pid,$old,$new,$new?($old?'modification':'ajout'):'retrait',$reason);
    person_sync_customers($pid); return true;
  });
}
function person_add_phone(int $pid,string $n,string $label,string $reason=''): void {
  in_tx(function() use($pid,$n,$label,$reason){ $o=phone_owner($n,true); if($o) throw new DomainException((int)$o['person_id']===$pid?'Ce numéro est déjà enregistré sur cette fiche.':phone_taken_message($o));
    $primary=!person_primary_phone($pid); phone_insert($pid,$n,phone_display($n),$primary,isset(PHONE_LABELS[$label])?$label:'mobile'); phone_log($pid,null,$n,'ajout',$reason?:($primary?'':'Numéro secondaire'));
    if($primary) person_sync_customers($pid); });
}
function person_remove_phone(int $pid,int $phoneId,string $reason=''): void {
  in_tx(function() use($pid,$phoneId,$reason){ $p=q('SELECT * FROM person_phones WHERE id=? AND person_id=? FOR UPDATE',[$phoneId,$pid])->fetch();
    if(!$p) throw new DomainException('Numéro introuvable.'); if($p['is_primary']) throw new DomainException('Le numéro principal se modifie dans la fiche (il ne peut pas être retiré ici).');
    q('DELETE FROM person_phones WHERE id=?',[$phoneId]); phone_log($pid,$p['normalized'],null,'retrait',$reason?:'Numéro secondaire retiré'); });
}

/** Personne d'un compte utilisateur, créée à la volée pour les comptes antérieurs à la migration. */
function person_for_user(array $u): int {
  if(!empty($u['person_id'])) return (int)$u['person_id'];
  $pid=person_create($u['name'],$u['email'],null); q('UPDATE users SET person_id=? WHERE id=?',[$pid,$u['id']]); return $pid;
}

/** Rattache ou crée la personne d'un compte selon son numéro (obligatoire) : refus si le numéro appartient déjà à un autre compte,
    ou à une personne non confirmée ($confirm = id de personne choisi dans le formulaire). */
function user_phone_apply(array $u,string $n,int $confirm,string $reason=''): void {
  in_tx(function() use($u,$n,$confirm,$reason){
    $o=phone_owner($n,true); $pid=(int)($u['person_id']??0);
    if($o && (int)$o['person_id']!==$pid){
      $acc=q('SELECT name FROM users WHERE person_id=? AND id<>?',[$o['person_id'],$u['id']])->fetchColumn();
      if($acc!==false) throw new DomainException("Ce numéro est déjà attribué au compte de « $acc ».");
      if($confirm!==(int)$o['person_id']) throw new DomainException(phone_taken_message($o).' Choisissez « Utiliser cette personne » pour rattacher le compte à sa fiche.');
      if($pid && person_primary_phone($pid)) throw new DomainException('Ce compte a déjà un numéro : retirez-le avant de le rattacher à une autre personne.');
      q('UPDATE users SET person_id=? WHERE id=?',[$o['person_id'],$u['id']]); audit('person.link',"compte {$u['email']} → personne #{$o['person_id']}"); return;
    }
    person_set_primary($pid?:person_for_user($u),$n,$reason);
  });
}

/** Recherche pour les formulaires : seules les informations utiles au contexte sont renvoyées. */
function person_lookup(string $raw,string $ctx): array {
  $n=phone_normalize($raw);
  if(!$n) return ['success'=>true,'valid'=>false,'exists'=>false,'state'=>'invalid','person'=>null,'message'=>'Numéro invalide : 8 chiffres pour le Niger, ou +indicatif pour l’étranger.'];
  $o=phone_owner($n);
  if(!$o) return ['success'=>true,'valid'=>true,'exists'=>false,'state'=>'free','phone'=>phone_display($n),'person'=>null,'message'=>'Nouveau numéro : aucune personne enregistrée.'];
  $ag=(int)(user()['agency_id']??0);
  $cust=q('SELECT id,name,email,address,kind FROM customers WHERE person_id=? AND agency_id=?',[$o['person_id'],$ag])->fetch() ?: null;
  $full=$cust['name']??$o['full_name']; if(!person_name_ok($full)) $full=person_name_ok($o['full_name'])?$o['full_name']:'';
  $res=['success'=>true,'valid'=>true,'exists'=>true,'state'=>'found','phone'=>phone_display($n),'name_missing'=>$full==='',
    'person'=>['id'=>(int)$o['person_id'],'full_name'=>$full,'first_name'=>$o['first_name'],'last_name'=>$o['last_name'],'phone'=>phone_display($n),'secondary'=>!$o['is_primary']],
    'customer'=>$cust?['id'=>(int)$cust['id'],'name'=>$cust['name'],'kind'=>$cust['kind']]:null,'message'=>'Personne déjà enregistrée.'];
  if($ctx==='crm' && $cust && can('crm.manage')){ $res['person']['email']=$cust['email']; $res['person']['address']=$cust['address']; }
  if($ctx==='user'){ $acc=q('SELECT id,name FROM users WHERE person_id=?',[$o['person_id']])->fetch(); $res['account']=$acc?['id'=>(int)$acc['id'],'name'=>$acc['name']]:null;
    if($acc){ $res['state']='taken'; $res['message']="Numéro déjà attribué au compte de « {$acc['name']} »."; } }
  return $res;
}
