<?php
/* CRM : routes customers (liste, création) et customer (fiche). Aucune suppression : les fiches sont conservées. */
need('crm.view','crm.create');
$manage=can('crm.manage'); $amounts=see_amounts();
$fields=$manage?['name','phone','email','company','address','notes']:['name','phone','email'];

/* GET ?r=customer_suggest&q=… : suggestions de la recherche de l'accueil (JSON, lecture seule, périmètre de l'agence).
   Un numéro est comparé chiffres seuls (espaces, tirets et indicatif 227 ignorés) ; sinon nom, société ou e-mail. */
if($r==='customer_suggest'){
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  $out=function(int $code,array $body){ http_response_code($code); echo json_encode($body,JSON_UNESCAPED_UNICODE); exit; };
  $s=trim(mb_substr(get('q'),0,60)); if(mb_strlen($s)<5) $out(200,['success'=>true,'items'=>[],'more'=>false]);
  // Une recherche par frappe : fenêtre glissante plus large que person_lookup, dépassement journalisé une fois par minute
  $now=time(); $_SESSION['suggests']=array_values(array_filter($_SESSION['suggests']??[],fn($t)=>$t>$now-60));
  if(count($_SESSION['suggests'])>=120){ if(($_SESSION['suggest_flagged']??0)<$now-60){ audit('customer.suggest_limited','120/min'); $_SESSION['suggest_flagged']=$now; }
    header('Retry-After: 60'); $out(429,['success'=>false,'message'=>'Trop de recherches : patientez une minute.']); }
  $_SESSION['suggests'][]=$now;
  [$w,$p]=in_scope('c.agency_id'); $lk=fn($v)=>addcslashes($v,'%_\\');
  if(($d=phone_search_digits($s))!==null){
    $w.=' AND '.phone_digits_sql('c.phone').' LIKE ?'; $p[]='%'.$lk($d).'%'; $order='c.name';
  } else {
    $w.=' AND (c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ?)'; $any='%'.$lk($s).'%'; array_push($p,$any,$any,$any);
    $order='CASE WHEN c.name LIKE ? THEN 0 WHEN c.company LIKE ? THEN 1 ELSE 2 END,c.name'; array_push($p,$lk($s).'%',$lk($s).'%');
  }
  try{ $rows=q("SELECT c.id,c.name,c.company,c.phone,c.kind FROM customers c WHERE 1=1$w ORDER BY $order LIMIT 9",$p)->fetchAll(); }
  catch(Throwable){ $out(500,['success'=>false,'message'=>'Erreur serveur : réessayez.']); }
  $out(200,['success'=>true,'more'=>count($rows)>8,'items'=>array_map(fn($c)=>['id'=>(int)$c['id'],'name'=>$c['name'],'company'=>(string)$c['company'],'phone'=>(string)$c['phone'],'kind'=>$c['kind']],array_slice($rows,0,8))]);
}

/** Responsables commerciaux proposés : détenteurs de crm.manage de l'agence de la fiche (le responsable actuel reste affiché). */
$ownersFor=function(int $ag,?array $c=null): array { $o=users_with('crm.manage',$ag?:null); if($c && $c['owner_id'] && !isset($o[$c['owner_id']])) $o[(int)$c['owner_id']]=(string)$c['owner']; return $o; };
/** Nouveau responsable d'une fiche : lien vers la fiche s'il peut l'ouvrir (crm.view ou crm.create dans l'agence). */
$notifyOwner=function(int $owner,int $ag,int $cid,string $name): void {
  $open=isset(users_with('crm.view',$ag?:null)[$owner])||isset(users_with('crm.create',$ag?:null)[$owner]);
  notify([$owner],"Fiche client « $name » vous est attribuée",$open?"customer&id=$cid":null);
};
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action');
  if($a==='create'){
    need('crm.create','crm.manage');
    if(post('name')==='') flash('Le nom est obligatoire.');
    elseif(!person_name_ok(post('name'))) flash(PERSON_NAME_MSG);
    elseif(post('email')!=='' && !filter_var(post('email'),FILTER_VALIDATE_EMAIL)) flash('E-mail invalide.');
    else try{
      $id=customer_create(post('name'),post('phone'),post('email'),$manage&&post('kind')==='client'?'client':'prospect',(int)post('person_id'));
      if($GLOBALS['customer_reused']){ flash('Ce numéro existe déjà : voici la fiche existante.'); go("customer&id=$id"); }
      if($manage){ $cAg=(int)q('SELECT agency_id FROM customers WHERE id=?',[$id])->fetchColumn(); $own=(int)post('owner_id'); if($own && !isset(users_with('crm.manage',$cAg)[$own])) $own=0;
        q('UPDATE customers SET company=?,address=?,notes=?,owner_id=? WHERE id=?',[post('company')?:null,post('address')?:null,post('notes')?:null,$own?:null,$id]);
        if($own) $notifyOwner($own,$cAg,$id,post('name')); }
      flash('Fiche créée.'); go(post('back')==='visit'?"reception_visit&customer=$id":"customer&id=$id");
    } catch(DomainException $x){ flash($x->getMessage()); }
    // Saisie refusée : retour sur la page dédiée, champs conservés (une seule fois, jamais de mot de passe ni de donnée d'un autre)
    $_SESSION['cust_form']=array_intersect_key($_POST,array_flip(['name','phone','email','company','address','notes','kind','owner_id']));
    go('customer_new');
  }
  $c=customer_load((int)post('id'));
  if(!$c){ http_response_code(404); exit('Fiche introuvable'); }
  if($a==='update'){
    if(!$manage){ audit('access.denied',"customer.update #{$c['id']}"); http_response_code(403); exit('Accès refusé'); }
    if(post('name')===''||(post('email')!=='' && !filter_var(post('email'),FILTER_VALIDATE_EMAIL))) flash('Nom obligatoire et e-mail valide.');
    elseif(!person_name_ok(post('name'))) flash(PERSON_NAME_MSG);
    elseif(post('phone')!=='' && has_persons() && !phone_normalize(post('phone'))) flash('Numéro de téléphone invalide : 8 chiffres (Niger) ou +indicatif.');
    else try{
      /* Téléphone : porté par l'identité centrale (unicité globale, historique) ; un conflit hérité de la reprise n'empêche pas d'éditer le reste. */
      $phone=post('phone')?:null;
      if(has_persons()){
        $n=phone_normalize(post('phone')); $pid=(int)$c['person_id']; $cur=$pid?person_primary_phone($pid):null;
        $legacy=!$cur && $n && $n===phone_normalize((string)$c['phone']) && ($o=phone_owner($n)) && (int)$o['person_id']!==$pid;
        if($legacy) $phone=$c['phone'];
        elseif($n!==$cur){
          if($cur && $n && post('phone_reason')===''){ flash('Indiquez le motif du changement de numéro (l’ancien numéro est conservé dans l’historique).'); go("customer&id={$c['id']}"); }
          if(!$pid){ $pid=person_create($c['name'],$c['email'],null); q('UPDATE customers SET person_id=? WHERE id=?',[$pid,$c['id']]); }
          person_set_primary($pid,$n,post('phone_reason'));
          audit('person.phone',"client #{$c['id']} : ".($cur??'∅').' → '.($n??'∅').(post('phone_reason')!==''?' ('.post('phone_reason').')':''));
        }
        $phone=$legacy?$c['phone']:($n?phone_display($n):null);
        if($pid && post('name')!==$c['name']) q('UPDATE persons SET full_name=? WHERE id=?',[mb_substr(post('name'),0,120),$pid]);
      }
      $new=['name'=>post('name'),'phone'=>$phone,'email'=>post('email')?:null,'company'=>post('company')?:null,'address'=>post('address')?:null,'notes'=>post('notes')?:null,'kind'=>post('kind')==='client'?'client':'prospect','owner_id'=>(int)post('owner_id')?:null];
      if($new['owner_id'] && $new['owner_id']!==(int)$c['owner_id'] && !isset(users_with('crm.manage',(int)$c['agency_id'])[$new['owner_id']])) $new['owner_id']=$c['owner_id']?(int)$c['owner_id']:null;   // responsable hors agence ou sans crm.manage : l'ancien est conservé
      $chg=array_keys(array_filter($new,fn($v,$k)=>(string)$c[$k]!==(string)$v,ARRAY_FILTER_USE_BOTH));
      if($chg){ q('UPDATE customers SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($new))).' WHERE id=?',[...array_values($new),$c['id']]); audit('customer.update',"#{$c['id']} {$c['name']} : ".implode(',',$chg));
        if(in_array('owner_id',$chg,true) && $new['owner_id']) $notifyOwner((int)$new['owner_id'],(int)$c['agency_id'],(int)$c['id'],$new['name']); }
      flash($chg?'Fiche enregistrée.':'Aucun changement.');
    } catch(DomainException $x){ flash($x->getMessage()); }
  } elseif(($a==='phone_add'||$a==='phone_remove') && has_persons()){
    if(!$manage){ audit('access.denied',"customer.$a #{$c['id']}"); http_response_code(403); exit('Accès refusé'); }
    try{
      $pid=(int)$c['person_id']; if(!$pid){ $pid=person_create($c['name'],$c['email'],null); q('UPDATE customers SET person_id=? WHERE id=?',[$pid,$c['id']]); }
      if($a==='phone_add'){ $n=phone_normalize(post('phone')); if(!$n) throw new DomainException('Numéro invalide : 8 chiffres (Niger) ou +indicatif.');
        person_add_phone($pid,$n,post('label')); audit('person.phone_add',"client #{$c['id']} $n"); flash('Numéro ajouté.'); }
      else { person_remove_phone($pid,(int)post('phone_id'),post('reason')); audit('person.phone_remove',"client #{$c['id']} #".(int)post('phone_id')); flash('Numéro retiré (conservé dans l’historique).'); }
    } catch(DomainException $x){ flash($x->getMessage()); }
  } elseif($a==='interaction'){
    if(!isset(INTERACTION_KINDS[post('kind')])||post('content')==='') flash('Type et contenu obligatoires.');
    else { interaction((int)$c['id'],post('kind'),post('content')); audit('interaction.create',"client #{$c['id']} ".post('kind')); flash('Interaction enregistrée.'); }
  }
  go("customer&id={$c['id']}");
}

/* Page dédiée « Nouvelle fiche client » : préremplie depuis une recherche (s : numéro → Téléphone, nom → Nom) ou après une saisie refusée. */
if($r==='customer_new'){
  need('crm.create','crm.manage');
  $old=$_SESSION['cust_form']??null; unset($_SESSION['cust_form']);
  $s=trim(mb_substr(get('s'),0,120)); $tel=$s!==''&&!person_name_ok($s);
  $v=is_array($old)?array_map(fn($x)=>is_string($x)?$x:'',$old):['name'=>$tel?'':$s,'phone'=>$tel?$s:''];
  [$w,$p]=in_scope('c.agency_id');
  view('customer_new',['title'=>'Nouvelle fiche client','manage'=>$manage,'owners'=>$manage?$ownersFor((int)user()['agency_id']):[],'v'=>$v,'focus'=>($v['phone']??'')!==''&&($v['name']??'')===''?'name':'phone',
    'stats'=>q("SELECT COUNT(*) n,SUM(c.kind='client') clients,SUM(c.created_at>=CURDATE()) today FROM customers c WHERE 1=1$w",$p)->fetch()]);
  return;
}

if($r==='customer'){
  $c=customer_load((int)get('id'));
  if(!$c){ http_response_code(404); exit('Fiche introuvable'); }
  [$rw,$rp]=request_scope(); [$qw,$qp]=quote_scope();
  $pid=has_persons()?(int)$c['person_id']:0;
  /* Les indicateurs du dossier ne comptent que ce que l'utilisateur a le droit de voir (aucun « 0 » trompeur) */
  $seeReq=can('requests.create')||can('requests.handle')||can('requests.view_all'); $seeQuotes=can('quotes.manage')||can('quotes.view_all')||can('tracking.view')||can('payments.view');
  view('customer',['c'=>$c,'seeReq'=>$seeReq,'seeQuotes'=>$seeQuotes,'seeProds'=>has_production(),'accepted'=>q_accepted(),'manage'=>$manage,'prods'=>customer_productions((int)$c['id']),'phones'=>$pid?person_phones($pid):[],'phist'=>$pid&&$manage?phone_history($pid):[],
    'profiles'=>$pid?(int)q('SELECT (SELECT COUNT(*) FROM customers WHERE person_id=?)+(SELECT COUNT(*) FROM users WHERE person_id=?)',[$pid,$pid])->fetchColumn():1,'amounts'=>$amounts,'owners'=>$manage?$ownersFor((int)$c['agency_id'],$c):[],
    'interactions'=>q('SELECT i.*,u.name FROM interactions i JOIN users u ON u.id=i.user_id WHERE i.customer_id=? ORDER BY i.id DESC LIMIT 101',[$c['id']])->fetchAll(),
    'requests'=>$seeReq?q("SELECT r.*,u.name assignee FROM requests r LEFT JOIN users u ON u.id=r.assigned_to WHERE r.customer_id=?$rw ORDER BY r.id DESC",[$c['id'],...$rp])->fetchAll():[],
    'quotes'=>$seeQuotes?q("SELECT q.*,(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.quote_id=q.id AND p.status='Validé') paid FROM quotes q WHERE q.customer_id=?$qw ORDER BY q.id DESC",[$c['id'],...$qp])->fetchAll():[],
    'visits'=>q('SELECT v.*,d.name dept FROM visits v LEFT JOIN departments d ON d.id=v.department_id WHERE v.customer_id=? ORDER BY v.id DESC LIMIT 21',[$c['id']])->fetchAll()]);
} else {
  [$w,$p]=in_scope('c.agency_id');
  $stats=q("SELECT COUNT(*) n,COALESCE(SUM(c.kind='client'),0) clients FROM customers c WHERE 1=1$w",$p)->fetch();   // totaux du périmètre, hors filtres
  if(($s=get('s'))!==''){ $sn=has_persons()?phone_normalize($s):null; $sd=phone_search_digits($s);   // numéro : comparé chiffres seuls, comme les suggestions du tableau de bord
    $w.=' AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.company LIKE ?'.($sd!==null?' OR '.phone_digits_sql('c.phone').' LIKE ?':'').($sn?' OR c.person_id IN(SELECT person_id FROM person_phones WHERE normalized=?)':'').')'; $s='%'.addcslashes($s,'%_\\').'%'; array_push($p,$s,$s,$s,$s); if($sd!==null) $p[]='%'.$sd.'%'; if($sn) $p[]=$sn; }
  if(in_array(get('kind'),['client','prospect'],true)){ $w.=' AND c.kind=?'; $p[]=get('kind'); }
  if((int)get('owner')===uid()){ $w.=' AND '.my_customers_sql(); array_push($p,uid(),uid()); }
  elseif((int)get('owner')){ $w.=' AND c.owner_id=?'; $p[]=(int)get('owner'); }
  $bpForm=has_request_fiche()&&can('requests.create');
  /* Devis : comptés seulement pour qui peut les voir, et dans son périmètre (quote_scope) */
  $seeQuotes=can('quotes.manage')||can('quotes.view_all')||can('tracking.view')||can('payments.view'); [$qw,$qp]=quote_scope();
  view('customers',['bpForm'=>$bpForm,'manage'=>$manage,'amounts'=>$amounts,'fields'=>$fields,'owners'=>users_with('crm.manage'),'stats'=>$stats,'canNew'=>can('crm.create')||$manage,'seeQuotes'=>$seeQuotes,
    'list'=>q("SELECT c.*,o.name owner,".($seeQuotes?"(SELECT COUNT(*) FROM quotes q WHERE q.customer_id=c.id$qw) nq,(SELECT COALESCE(SUM(q.total),0) FROM quotes q WHERE q.customer_id=c.id AND q.status IN(".qmarks(q_accepted()).")$qw) won,":"0 nq,0 won,")."
      (SELECT MAX(i.created_at) FROM interactions i WHERE i.customer_id=c.id) last FROM customers c LEFT JOIN users o ON o.id=c.owner_id WHERE 1=1$w ORDER BY c.name LIMIT 301",$seeQuotes?[...$qp,...q_accepted(),...$qp,...$p]:$p)->fetchAll()]);
}
