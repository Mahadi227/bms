<?php
/* Règles métier partagées : CRM, demandes, accueil, devis et paiements (migration 005). */
const REQ_STATUSES=['Nouvelle','Affectée','En étude','Devis élaboré','Gagnée','Perdue','Annulée'];
const REQ_OPEN=['Nouvelle','Affectée','En étude','Devis élaboré'];
const VISIT_STATUSES=['En attente','Appelé','Servi','Absent'];
const INTERACTION_KINDS=['visite'=>'Visite','appel'=>'Appel','email'=>'E-mail','whatsapp'=>'WhatsApp','note'=>'Note','relance'=>'Relance'];
const CHANNELS=['accueil'=>'Accueil','telephone'=>'Téléphone','whatsapp'=>'WhatsApp','email'=>'E-mail','terrain'=>'Terrain'];

function uid(): int { return (int)($_SESSION['uid']??0); }
/** Montants visibles : commerciaux, direction, caisse. L'accueil ne voit jamais les montants. */
function see_amounts(): bool { return can('quotes.manage')||can('quotes.view_all')||can('payments.view')||can('reports.view'); }
function active_options(string $table): array { return q("SELECT id,name FROM $table WHERE active=1 ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR); }
/** Utilisateurs actifs de l'agence (ou toutes) disposant d'une permission : cibles d'affectation. */
function users_with(string $perm,?int $agency=null): array {
  $sql='SELECT DISTINCT u.id,u.name FROM users u JOIN role_permissions rp ON '.role_of_user_sql().' JOIN permissions p ON p.id=rp.permission_id WHERE u.active=1 AND p.code=?'; $p=[$perm];
  if($agency){ $sql.=' AND u.agency_id=?'; $p[]=$agency; }
  return q("$sql ORDER BY u.name",$p)->fetchAll(PDO::FETCH_KEY_PAIR);
}
function interaction(int $customer,string $kind,string $content,?int $request=null,?int $quote=null): void {
  q('INSERT INTO interactions(customer_id,request_id,quote_id,user_id,kind,content) VALUES(?,?,?,?,?,?)',[$customer,$request,$quote,uid(),$kind,mb_substr($content,0,1000)]);
}

/* ---- Clients ---- */
/** Expression SQL : le téléphone d'une colonne réduit à ses chiffres (espaces, tirets, points, parenthèses et + retirés). */
function phone_digits_sql(string $col): string { return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($col,' ',''),'-',''),'.',''),'(',''),')',''),'+','')"; }
/** Recherche de liste par numéro : chiffres saisis sans 00/227 initial (au-delà de 8 chiffres), ou null si la saisie n'est pas un numéro. */
function phone_search_digits(string $s): ?string { if(!preg_match('/^[\d\s+().-]+$/',$s)||strlen($d=preg_replace('/\D/','',$s))<3) return null; return strlen($d)>8?preg_replace('/^(00)?227/','',$d):$d; }
/** Recherche par téléphone sans l'identité centrale (base antérieure à 014) : fiches clients de l'agence dont le numéro, une fois normalisé,
    est identique. Même format de réponse que person_lookup() ; la fiche la plus ancienne l'emporte si un doublon hérité existe. */
function customer_phone_lookup(string $raw): array {
  $n=phone_normalize($raw);
  if(!$n) return ['success'=>true,'valid'=>false,'exists'=>false,'state'=>'invalid','person'=>null,'message'=>'Numéro invalide : 8 chiffres pour le Niger, ou +indicatif pour l’étranger.'];
  // Pré-filtre SQL sélectif : les 8 derniers chiffres, séparateurs retirés ; la comparaison exacte se fait ensuite sur le numéro normalisé
  $hit=null; foreach(q('SELECT id,name,phone,kind FROM customers WHERE agency_id=? AND '.phone_digits_sql('phone').' LIKE ? ORDER BY id LIMIT 200',[(int)user()['agency_id'],'%'.substr($n,-8)]) as $c)
    if(phone_normalize($c['phone'])===$n){ $hit=$c; break; }
  if(!$hit) return ['success'=>true,'valid'=>true,'exists'=>false,'state'=>'free','phone'=>phone_display($n),'person'=>null,'message'=>'Nouveau numéro : aucun client enregistré.'];
  $full=person_name_ok($hit['name'])?$hit['name']:'';
  return ['success'=>true,'valid'=>true,'exists'=>true,'state'=>'found','phone'=>phone_display($n),'name_missing'=>$full==='',
    'person'=>['id'=>0,'full_name'=>$full,'phone'=>phone_display($n),'secondary'=>false],
    'customer'=>['id'=>(int)$hit['id'],'name'=>$hit['name'],'kind'=>$hit['kind']],'message'=>'Client déjà enregistré.'];
}
function customer_load(int $id): ?array { [$w,$p]=in_scope('c.agency_id'); return q("SELECT c.*,o.name owner FROM customers c LEFT JOIN users o ON o.id=c.owner_id WHERE c.id=?$w",[$id,...$p])->fetch() ?: null; }
/** Crée une fiche avec les seuls champs d'accueil (nom, téléphone, e-mail), rattachée à l'identité centrale (migration 014) :
    - numéro déjà connu avec une fiche dans l'agence → cette fiche est réutilisée ($GLOBALS['customer_reused']=true), aucune création ;
    - numéro connu sans fiche dans l'agence → nouvelle fiche de la même personne, seulement si $confirm désigne cette personne ;
    - numéro inconnu → nouvelle personne. Numéro invalide ou déjà pris : DomainException (aucun enregistrement). */
function customer_create(string $name,string $phone,string $email='',string $kind='prospect',int $confirm=0): int {
  global $db; $GLOBALS['customer_reused']=false; $ag=(int)user()['agency_id'];
  if(!has_persons()){
    q('INSERT INTO customers(agency_id,name,phone,email,kind,created_by) VALUES(?,?,?,?,?,?)',[$ag,$name,$phone?:null,$email?:null,$kind,uid()]);
    $id=(int)$db->lastInsertId(); audit('customer.create',"#$id $name"); return $id;
  }
  if(!person_name_ok($name)) throw new DomainException(PERSON_NAME_MSG);
  $n=null; if(trim($phone)!==''){ $n=phone_normalize($phone); if(!$n) throw new DomainException("Numéro de téléphone invalide : « $phone ». Saisissez 8 chiffres (Niger) ou +indicatif."); }
  return in_tx(function() use($name,$phone,$email,$kind,$confirm,$n,$ag,$db){
    $pid=0;
    if($n && ($o=phone_owner($n,true))){
      $fid=q('SELECT id FROM customers WHERE person_id=? AND agency_id=? FOR UPDATE',[$o['person_id'],$ag])->fetchColumn();
      if($fid){ $GLOBALS['customer_reused']=true; customer_fill_name((int)$fid,$name); return (int)$fid; }
      if($confirm!==(int)$o['person_id']) throw new DomainException(phone_taken_message($o).' Choisissez « Utiliser cette personne » pour lui créer une fiche dans votre agence, ou corrigez le numéro.');
      $pid=(int)$o['person_id'];
    }
    if(!$pid) $pid=person_create($name,$email,$n,$phone);
    try{ q('INSERT INTO customers(agency_id,person_id,name,phone,email,kind,created_by) VALUES(?,?,?,?,?,?,?)',[$ag,$pid,$name,$n?phone_display($n):null,$email?:null,$kind,uid()]); }
    catch(PDOException $x){ if(($x->errorInfo[1]??0)==1062) throw new DomainException('Cette personne a déjà une fiche client dans votre agence.'); throw $x; }
    $id=(int)$db->lastInsertId(); audit('customer.create',"#$id $name".($n?' '.$n:'').($confirm?" (personne #$pid existante)":'')); return $id;
  });
}

/** Fiche dont le « nom » n'est qu'un numéro (saisie erronée) : complétée par le vrai nom saisi, jamais un vrai nom écrasé. */
function customer_fill_name(int $cid,string $name): void {
  $name=trim($name); if(!person_name_ok($name)) return;
  $c=q('SELECT id,name,person_id FROM customers WHERE id=?',[$cid])->fetch(); if(!$c || person_name_ok($c['name'])) return;
  q('UPDATE customers SET name=? WHERE id=?',[mb_substr($name,0,120),$cid]);
  if($c['person_id']){ [$f,$l]=name_split($name); q('UPDATE persons SET full_name=?,first_name=?,last_name=? WHERE id=? AND full_name NOT REGEXP "[[:alpha:]]"',[mb_substr($name,0,120),$f,$l,$c['person_id']]); }
  audit('customer.name_fixed',"#$cid « {$c['name']} » → « $name »");
}

/* ---- Demandes ---- */
function request_scope(string $a='r'): array {
  [$w,$p]=in_scope("$a.agency_id");
  if(!is_super() && !can('requests.view_all')){ $d=dept_mine(); $w.=" AND ($a.assigned_to=? OR $a.created_by=?".($d?" OR $a.department_id=?":'').')'; array_push($p,uid(),uid(),...($d?[$d]:[])); }   // + demandes de son département (responsable)
  return [$w,$p];
}
function request_load(int $id): ?array {
  [$w,$p]=request_scope();
  return q("SELECT r.*,c.name customer,c.phone,a.name activity,d.name department,u.name assignee,cr.name creator FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN activities a ON a.id=r.activity_id LEFT JOIN departments d ON d.id=r.department_id LEFT JOIN users u ON u.id=r.assigned_to JOIN users cr ON cr.id=r.created_by WHERE r.id=?$w",[$id,...$p])->fetch() ?: null;
}
function request_set_status(int $id,string $status,string $why=''): void {
  q('UPDATE requests SET status=? WHERE id=?',[$status,$id]); audit('request.status',"#$id → $status".($why?" ($why)":''));
}
/** Données d'une demande utiles aux notifications ; urgent = délai de livraison le jour même ou sous 24 h (fiche, migration 015). */
function request_notif_row(int $id): ?array {
  return q('SELECT r.id,r.agency_id,r.department_id,r.assigned_to,r.created_by,r.subject,c.name customer,d.name dep,u.name assignee,'
    .(has_request_fiche()?'(r.due_date IS NOT NULL AND r.due_date<=CURDATE()+INTERVAL 1 DAY)':'0').' urgent
    FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN departments d ON d.id=r.department_id LEFT JOIN users u ON u.id=r.assigned_to WHERE r.id=?',[$id])->fetch() ?: null;
}
/** Envoi aux responsables (requests.assign) : lien vers le dossier pour qui voit toutes les demandes, sinon vers la liste (pas de lien qu'ils ne pourraient ouvrir). */
function request_notify_managers(array $ids,int $ag,int $id,string $msg,bool $urgent=false): int {
  $see=array_flip(notify_perm('requests.view_all',$ag));
  return notify(array_filter($ids,fn($u)=>isset($see[$u])),$msg,"request&id=$id",$urgent)+notify(array_filter($ids,fn($u)=>!isset($see[$u])),$msg,'requests',$urgent);
}
/** Demande enregistrée (Demandes, Bon de production, Accueil) : agent affecté ; responsables du département ; responsables de l'affectation
    de l'agence si personne n'est affecté, ou si la demande est urgente. Chaque destinataire ne reçoit qu'une notification. */
function request_notify_new(int $id,bool $fiche=false): int {
  $x=request_notif_row($id); if(!$x) return 0;
  $ag=(int)$x['agency_id']; $u=(bool)$x['urgent']; $to=(int)$x['assigned_to']; $n=0; $sent=[uid()];
  $txt=mb_substr($x['subject'],0,150)." ({$x['customer']})"; $new=$fiche?"Nouveau bon de production (demande #$id)":"Nouvelle demande #$id";
  if($to){ $n+=notify([$to],"Demande #$id vous est affectée : $txt","request&id=$id",$u); $sent[]=$to; }
  if($d=array_values(array_diff(notify_dept((int)$x['department_id'],$ag),$sent))){ $n+=request_notify_managers($d,$ag,$id,"$new pour le département {$x['dep']}".($to?" (affectée à {$x['assignee']})":' à affecter')." : $txt",$u); $sent=array_merge($sent,$d); }
  if(!$to || $u){ $m=array_values(array_diff(notify_perm('requests.assign',$ag),$sent)); $n+=request_notify_managers($m,$ag,$id,$to?"$new affectée à {$x['assignee']} : $txt":"$new à affecter : $txt",$u); }
  return $n;
}
/** Affectation d'une demande ouverte à un agent (et, au besoin, à un département) : historique et notifications dans une même transaction.
    Utilisée par le dossier et par l'affectation groupée de la liste. Renvoie [modifiée, message]. */
function request_assign(array $x,int $to,int $dep): array {
  global $db;
  if(!in_array($x['status'],REQ_OPEN,true)) return [false,'Demande clôturée.'];
  $hs=users_with('requests.handle',(int)$x['agency_id']);
  if(!isset($hs[$to])) return [false,'Agent invalide : il doit pouvoir traiter des demandes.'];
  if($dep && !isset(active_options('departments')[$dep])) return [false,'Département invalide.'];
  if((int)$x['assigned_to']===$to && (!$dep || $dep===(int)$x['department_id'])) return [false,"Demande déjà affectée à {$hs[$to]} : rien n’a changé."];   // pas de notification répétée
  $old=(int)$x['assigned_to']; $newDep=$dep && $dep!==(int)$x['department_id'];
  $db->beginTransaction();
  try{
    q('UPDATE requests SET assigned_to=?,department_id=COALESCE(?,department_id),status=IF(status=\'Nouvelle\',\'Affectée\',status) WHERE id=?',[$to,$dep?:null,$x['id']]);
    audit('request.assign',"#{$x['id']} ".($old?"#$old → ":'')."#$to".($newDep?" (département #".(int)$x['department_id']." → #$dep)":''));   // historique des affectations
    $n=request_notif_row((int)$x['id']); $u=(bool)$n['urgent']; $txt=mb_substr($x['subject'],0,150)." ({$x['customer']})"; $sent=[uid()];
    if($old!==$to){ notify([$to],"Demande #{$x['id']} vous est affectée : $txt","request&id={$x['id']}",$u); $sent[]=$to;
      if($old){ notify([$old],"Demande #{$x['id']} réaffectée à {$hs[$to]}",null); $sent[]=$old; } }
    if(!in_array((int)$x['created_by'],$sent,true)){ notify([$x['created_by']],"Votre demande #{$x['id']} est affectée à {$hs[$to]}".($newDep?" (département {$n['dep']})":'')." : $txt","request&id={$x['id']}",$u); $sent[]=(int)$x['created_by']; }
    if($newDep && ($d=array_values(array_diff(notify_dept($dep,(int)$x['agency_id']),$sent))))
      request_notify_managers($d,(int)$x['agency_id'],(int)$x['id'],"Demande #{$x['id']} affectée au département {$n['dep']} ({$hs[$to]}) : $txt",$u);
    $db->commit(); return [true,'Demande affectée.'];
  } catch(PDOException $e){ if($db->inTransaction()) $db->rollBack(); error_log('request.assign: '.$e->getMessage()); return [false,'Affectation impossible, rien n’a été modifié : réessayez.']; }
}
/** Annulation tracée d'une demande ouverte (jamais de suppression) : statut, suivi client et notifications ensemble. Renvoie [annulée, message]. */
function request_cancel(array $x,string $why): array {
  global $db;
  if(!in_array($x['status'],REQ_OPEN,true)) return [false,'Demande déjà clôturée.'];
  if($why==='') return [false,'Le motif est obligatoire.'];
  $why=mb_substr($why,0,255);
  $db->beginTransaction();
  try{
    request_set_status((int)$x['id'],'Annulée',$why); interaction((int)$x['customer_id'],'note',"Demande #{$x['id']} annulée : $why",(int)$x['id']);
    notify([$x['assigned_to'],$x['created_by']],"Demande #{$x['id']} annulée : ".mb_substr($why,0,150),"request&id={$x['id']}");
    $db->commit(); return [true,'Demande annulée (conservée dans l’historique).'];
  } catch(PDOException $e){ if($db->inTransaction()) $db->rollBack(); error_log('request.cancel: '.$e->getMessage()); return [false,'Annulation impossible, rien n’a été modifié : réessayez.']; }
}
/** Droit de modifier une demande (objet, détails, canal, service, délai) : demande ouverte, et responsable des affectations, agent affecté ou auteur. */
function request_can_edit(array $x): bool {
  return in_array($x['status'],REQ_OPEN,true) && (can('requests.assign') || (int)$x['assigned_to']===uid() || (int)$x['created_by']===uid());
}
/** Droit d'annuler : mêmes personnes, demande ouverte. */
function request_can_cancel(array $x): bool { return request_can_edit($x); }
/* Raccourcis de période de la liste des demandes (date de création) : clé => [du, au, libellé] */
function request_periods(): array { $t=date('Y-m-d'); return [
  'today'=>[$t,$t,'Aujourd’hui'],'7d'=>[date('Y-m-d',strtotime('-6 days')),$t,'7 derniers jours'],'30d'=>[date('Y-m-d',strtotime('-29 days')),$t,'30 derniers jours'],
  'month'=>[date('Y-m-01'),$t,'Ce mois-ci'],'lastmonth'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('last day of last month')),'Mois dernier']]; }

/* ---- Devis ---- */
/** Visibilité : agence (sauf vue consolidée) ; un commercial sans quotes.view_all ne voit que ses devis et ceux qui lui sont affectés. */
function quote_scope(string $a='q'): array {
  [$w,$p]=in_scope("$a.agency_id");
  if(!is_super() && !can('quotes.view_all') && !can('tracking.view') && !can('payments.view')){ $w.=" AND ($a.user_id=? OR $a.assigned_to=?)"; array_push($p,uid(),uid()); }
  return [$w,$p];
}
function quote_load(int $id): ?array {
  [$w,$p]=quote_scope();
  return q("SELECT q.*,c.name customer,c.phone,c.kind,u.name author,au.name assignee,ap.name approver,(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.quote_id=q.id AND p.status='Validé') paid
    FROM quotes q JOIN customers c ON c.id=q.customer_id JOIN users u ON u.id=q.user_id LEFT JOIN users au ON au.id=q.assigned_to LEFT JOIN users ap ON ap.id=q.approved_by WHERE q.id=?$w",[$id,...$p])->fetch() ?: null;
}
/** Droit d'agir commercialement sur ce devis (auteur, affecté, ou superviseur). */
function quote_mine(array $qt): bool { return can('quotes.manage') && (is_super()||can('quotes.view_all')||$qt['user_id']==uid()||$qt['assigned_to']==uid()); }
/** Un devis n'est modifiable qu'avant la décision du client. Accepté, refusé ou en commande : verrouillé. */
function quote_locked(array $qt): bool { return !in_array($qt['status'],Q_PENDING,true); }
function quote_threshold(): int { return setting_int('quotes.approval_threshold',500000,0,2000000000); }
function quote_max_discount(): int { return setting_int('quotes.max_discount',10,0,100); }
function needs_approval(array $qt): bool { return $qt['total']>=quote_threshold() || ($qt['subtotal']>0 && $qt['discount']*100>$qt['subtotal']*quote_max_discount()); }
function fin_status(array $qt): string {
  if(!in_array($qt['status'],q_accepted(),true)) return '—';
  return $qt['paid']<=0?'Non payé':($qt['paid']<$qt['total']?'Partiellement payé':'Soldé');
}
function next_quote_number(): string {
  $y=date('Y'); $n=(int)q("SELECT COALESCE(MAX(CAST(SUBSTRING(number,9) AS UNSIGNED)),0) FROM quotes WHERE number LIKE ? FOR UPDATE",["DV-$y-%"])->fetchColumn();
  return sprintf('DV-%s-%04d',$y,$n+1);
}
/** Lignes postées (service[], qty[]) → [[service_id,label,qty,unit_price]] au tarif actif. */
function posted_lines(array $svc): array {
  $items=[]; foreach((array)($_POST['service']??[]) as $i=>$sid){ $n=(int)($_POST['qty'][$i]??0); $sid=(int)$sid; if($n>0 && isset($svc[$sid])) $items[$sid]=($items[$sid]??0)+$n; }
  $lines=[]; foreach($items as $sid=>$n) $lines[]=['service_id'=>$sid,'label'=>$svc[$sid]['name'],'qty'=>$n,'unit_price'=>(int)$svc[$sid]['unit_price'],'taxable'=>(int)($svc[$sid]['taxable']??1)];
  return $lines;
}
function lines_total(array $lines): int { return array_sum(array_map(fn($l)=>$l['qty']*$l['unit_price'],$lines)); }
function tax_rate(): float { return max(0.0,min(100.0,(float)str_replace(',','.',setting('tax.rate','0')))); }
function tax_label(): string { return setting('tax.label','TVA')?:'TVA'; }
/** Calcul automatique : sous-total HT, remise (plafonnée au sous-total, répartie au prorata), taxe sur la part taxable après remise, total TTC. */
function quote_totals(array $lines,int $disc): array {
  $sub=lines_total($lines); $disc=max(0,min($disc,$sub)); $rate=tax_rate();
  $taxable=array_sum(array_map(fn($l)=>($l['taxable']??1)?$l['qty']*$l['unit_price']:0,$lines));
  $base=$sub?$taxable-$disc*$taxable/$sub:0; $tax=(int)round($base*$rate/100);
  return ['sub'=>$sub,'disc'=>$disc,'rate'=>$rate,'tax'=>$tax,'total'=>$sub-$disc+$tax];
}
function quote_write_lines(int $qid,int $version,array $lines,array $T,string $reason): void {
  q('DELETE FROM quote_items WHERE quote_id=?',[$qid]);
  foreach($lines as $l) q('INSERT INTO quote_items(quote_id,service_id,label,qty,unit_price) VALUES(?,?,?,?,?)',[$qid,$l['service_id'],$l['label'],$l['qty'],$l['unit_price']]);
  q('INSERT INTO quote_versions(quote_id,version,items,subtotal,discount,tax_rate,tax,total,reason,user_id) VALUES(?,?,?,?,?,?,?,?,?,?)',[$qid,$version,json_encode($lines,JSON_UNESCAPED_UNICODE),$T['sub'],$T['disc'],$T['rate'],$T['tax'],$T['total'],$reason?:null,uid()]);
}
/** Portefeuille d'un commercial : fiches dont il est responsable, ou qu'il a créées sans responsable désigné. */
function my_customers_sql(string $a='c'): string { return "($a.owner_id=? OR ($a.owner_id IS NULL AND $a.created_by=?))"; }
