<?php
/* Demandes de service et opportunités : routes requests (tableau + création) et request (dossier). Jamais supprimées : annulation tracée. */
need('requests.create','requests.handle','requests.view_all','requests.assign','dept.supervise');
$me=user();
/* Filtres de la liste repris au retour d'une action groupée : clés connues, valeurs courtes, jamais de saut de ligne. */
$backQs=function(string $b): string { parse_str($b,$v);
  $v=array_filter(array_intersect_key($v,array_flip(['s','department','mine','closed','status','agent','view','sort','p','from','to'])),fn($x)=>is_string($x)&&$x!==''&&strlen($x)<=80&&!preg_match('/[\r\n]/',$x));
  return $v?'&'.http_build_query($v):''; };
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action');
  if($a==='create'){
    need('requests.create');
    $fromBp=in_array(post('back'),['bp_new','customers'],true); /* Saisie refusée : retour au formulaire d'origine (page « Nouveau bon de production » ou « Nouvelle demande »), champs conservés une fois */
    $typed=is_string($_POST['subject']??null)?$_POST['subject']:'';   // objet saisi par l'agent, avant l'objet automatique repris des tâches
    $retry=function(int $c=0) use($fromBp,$typed){
      if($fromBp){ $k=['subject'=>$typed]+array_intersect_key($_POST,array_flip(['phone','customer','department_id','due_date','tasks','other_dims','qty_to_produce','width','width_unit','height','height_unit']));
        $k=array_map(fn($x)=>is_string($x)?$x:'',$k); $k['instructions']=is_string($_POST['details']??null)?$_POST['details']:'';
        $k['work_types']=implode(',',array_filter((array)($_POST['work_types']??[]),'is_string'));
        foreach(['width','height'] as $d) if(!is_numeric(str_replace(',','.',$k[$d]??''))) unset($k[$d]); else $k[$d]=str_replace(',','.',$k[$d]);
        /* Tâches cochées à l'étape 3 : seulement des valeurs courtes, au plus 200 lignes */
        if(is_array($_POST['tk']??null)) foreach(array_slice($_POST['tk'],0,200,true) as $i=>$row) if(is_int($i) && is_array($row))
          foreach(['k','f','w','h','u','n'] as $c) if(is_string($row[$c]??null)) $k['tk'][$i][$c]=mb_substr($row[$c],0,120);
        $_SESSION['bp_form']=$k; }
      else $_SESSION['req_form']=array_intersect_key($_POST,array_flip(['phone','customer','subject','details','channel','activity_id','department_id','estimate','assigned_to']));
      return ($fromBp?'bp_new':'request_new').($c?"&customer=$c":''); };
    $fiche=has_request_fiche()&&post('fiche')==='1'?request_fiche_post():null;
    /* Bon de production saisi à l'accueil : l'objet reprend les tâches (ou les travaux) si l'agent ne l'a pas précisé. */
    if($fiche && post('subject')==='') $_POST['subject']=mb_substr('Bon de production : '.($fiche['tasks']??str_replace(',',', ',(string)$fiche['work_types'])),0,160);
    if($fiche && trim(post('subject'))==='Bon de production :'){ flash('Indiquez au moins les tâches à exécuter ou les travaux.'); go($retry((int)post('customer_id'))); }
    $cid=(int)post('customer_id');
    if($cid && !($cl=customer_load($cid))) $cid=0;
    /* Fiche reprise par le numéro : si le numéro envoyé n'est plus celui de cette fiche (numéro changé juste avant l'envoi), on ne l'utilise pas */
    if($cid && post('phone')!=='' && ($pn=phone_normalize(post('phone')))){
      $cn=phone_normalize((string)$cl['phone']);
      $same=$cn===$pn || (has_persons()&&(int)$cl['person_id']?(bool)q('SELECT 1 FROM person_phones WHERE person_id=? AND normalized=?',[(int)$cl['person_id'],$pn])->fetchColumn():$cn===null);
      if(!$same) $cid=0; }
    /* Base sans identité centrale (014) : le serveur refait la recherche par numéro, la reprise ne dépend pas du navigateur */
    if(!$cid && !has_persons() && post('phone')!=='' && (($hit=customer_phone_lookup(post('phone')))['exists']??false)) $cid=(int)$hit['customer']['id'];
    if($cid && post('customer')!=='') customer_fill_name($cid,post('customer'));
    if(!$cid && post('customer')!=='' && !can('crm.create') && !can('crm.manage')){ flash('Client introuvable : sa fiche doit d’abord être créée par l’accueil ou un commercial.'); go($retry()); }
    if(!$cid && post('customer')!=='' && (can('crm.create')||can('crm.manage'))){
      try{ $cid=customer_create(post('customer'),post('phone'),'','prospect',(int)post('person_id')); }
      catch(DomainException $x){ flash($x->getMessage()); go($retry()); }
    }
    $act=(int)post('activity_id'); $dep=(int)post('department_id'); $to=(int)post('assigned_to');
    if(!$cid||post('subject')===''){ flash('Client et objet de la demande obligatoires.'); go($retry($cid)); }
    if($act && !isset(active_options('activities')[$act])) $act=0;
    if($dep && !isset(active_options('departments')[$dep])) $dep=0;
    if($to && (!can('requests.assign') || !isset(users_with('requests.handle',(int)$me['agency_id'])[$to]))) $to=0;
    $ch=isset(CHANNELS[post('channel')])?post('channel'):'accueil';
    /* Demande, fiche, suivi et notifications enregistrés ensemble : une demande validée a toujours ses notifications, un échec n'enregistre rien. */
    $db->beginTransaction();
    try{
      q('INSERT INTO requests(agency_id,customer_id,activity_id,department_id,subject,details,channel,estimate,assigned_to,status,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$me['agency_id'],$cid,$act?:null,$dep?:null,mb_substr(post('subject'),0,160),mb_substr(post('details'),0,2000)?:null,$ch,(can('crm.manage')&&int_post('estimate'))?int_post('estimate'):null,$to?:null,$to?'Affectée':'Nouvelle',uid()]);
      $id=(int)$db->lastInsertId(); audit('request.create',"#$id ".post('subject').($to?" → #$to":'').($fiche?' (bon de production)':''));
      if($fiche) q('UPDATE requests SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($fiche))).' WHERE id=?',[...array_values($fiche),$id]);
      interaction($cid,$ch==='accueil'?'visite':($ch==='telephone'?'appel':'note'),'Demande #'.$id.' : '.post('subject'),$id);
      request_notify_new($id,(bool)$fiche);
      $db->commit();
    } catch(PDOException $x){ if($db->inTransaction()) $db->rollBack(); error_log('request.create: '.$x->getMessage()); flash('Enregistrement impossible, rien n’a été enregistré : réessayez.'); go($retry($cid)); }
    flash($fiche?"Bon de production enregistré (demande #$id) : il sera repris par la production après confirmation de la commande.":"Demande #$id enregistrée."); go(post('back')==='reception'?'reception':"request&id=$id");
  }
  /* Actions groupées de la liste (responsable des affectations) : chaque demande est rechargée dans le périmètre de l'utilisateur
     et passe par la même fonction que le dossier (contrôles, transaction, historique, notifications). Au plus 100 à la fois. */
  if($a==='bulk_assign'||$a==='bulk_cancel'){
    need('requests.assign');
    $back='requests'.$backQs(post('back'));
    $ids=array_slice(array_values(array_unique(array_filter(array_map('intval',array_filter((array)($_POST['ids']??[]),'is_string'))))),0,100);
    $to=(int)post('assigned_to'); $dep=(int)post('department_id');
    if(!$ids){ flash('Sélectionnez au moins une demande.'); go($back); }
    if($a==='bulk_assign' && !$to){ flash('Choisissez l’agent à qui affecter les demandes sélectionnées.'); go($back); }
    if($a==='bulk_cancel' && post('reason')===''){ flash('Le motif d’annulation est obligatoire.'); go($back); }
    $done=0; $skip=[];
    foreach($ids as $i){
      $x=request_load($i);
      if(!$x){ $skip[]="#$i introuvable"; continue; }
      [$did,$msg]=$a==='bulk_assign'?request_assign($x,$to,$dep):request_cancel($x,post('reason'));
      if($did) $done++; else $skip[]="#$i ".mb_strtolower(mb_substr(rtrim($msg,'.'),0,1)).mb_substr(rtrim($msg,'.'),1);
    }
    flash(($a==='bulk_assign'?($done>1?"$done demandes affectées.":"$done demande affectée."):($done>1?"$done demandes annulées (conservées dans l’historique).":"$done demande annulée (conservée dans l’historique)."))
      .($skip?' Non traitée'.(count($skip)>1?'s':'').' : '.implode(' ; ',array_slice($skip,0,5)).(count($skip)>5?' …':'').'.':''));
    go($back);
  }
  $x=request_load((int)post('id'));
  if(!$x){ http_response_code(404); exit('Demande introuvable'); }
  $own=$x['assigned_to']==uid(); $back="request&id={$x['id']}";
  $forbid=function(string $w) use($x): never { audit('access.denied',"request.$w #{$x['id']}"); http_response_code(403); exit('Accès refusé'); };
  switch($a){
    case 'assign':
      if(!can('requests.assign')) $forbid('assign');
      flash(request_assign($x,(int)post('assigned_to'),(int)post('department_id'))[1]);
      break;
    case 'study':
      if(!$own && !can('requests.assign')) $forbid('study');
      if(in_array($x['status'],['Nouvelle','Affectée'],true)){ request_set_status((int)$x['id'],'En étude'); notify([$x['created_by']],"Votre demande #{$x['id']} est en étude (".user()['name'].') : '.mb_substr($x['subject'],0,150),"request&id={$x['id']}"); flash('Étude du besoin démarrée.'); }
      break;
    case 'estimate':
      if(!can('crm.manage') || (!$own && !can('requests.view_all'))) $forbid('estimate');
      q('UPDATE requests SET estimate=? WHERE id=?',[int_post('estimate')?:null,$x['id']]); audit('request.estimate',"#{$x['id']} ".fcfa(int_post('estimate'))); flash('Estimation enregistrée.');
      break;
    case 'cancel':
      if(!can('requests.assign') && $x['created_by']!=uid() && !$own) $forbid('cancel');
      flash(request_cancel($x,post('reason'))[1]);
      break;
    /* Modification du dossier : objet, détails, canal, service, délai (bon de production) et estimation (droits commerciaux).
       Le département et l'agent passent par l'affectation (notifications) ; le statut suit le parcours (étude, devis, annulation). */
    case 'edit':
      if(!can('requests.assign') && $x['created_by']!=uid() && !$own) $forbid('edit');
      if(!in_array($x['status'],REQ_OPEN,true)){ flash('Demande clôturée : elle n’est plus modifiable.'); break; }
      $subj=mb_substr(post('subject'),0,160);
      if($subj===''){ flash('L’objet de la demande est obligatoire.'); go("request_edit&id={$x['id']}"); }
      $act=(int)post('activity_id'); if($act && $act!==(int)$x['activity_id'] && !isset(active_options('activities')[$act])) $act=(int)$x['activity_id'];   // service désactivé depuis : gardé tel quel
      $new=['subject'=>$subj,'details'=>mb_substr(post('details'),0,2000)?:null,'channel'=>isset(CHANNELS[post('channel')])?post('channel'):$x['channel'],'activity_id'=>$act?:null];
      if(has_request_fiche() && request_has_fiche($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/',$d=post('due_date')) && strtotime($d)) $new['due_date']=$d;
      if(can('crm.manage') && ($own || can('requests.view_all'))) $new['estimate']=int_post('estimate')?:null;
      $chg=array_keys(array_filter($new,fn($v,$k)=>(string)$v!==(string)($x[$k]??''),ARRAY_FILTER_USE_BOTH));
      if(!$chg){ flash('Aucune modification.'); break; }
      q('UPDATE requests SET '.implode(',',array_map(fn($k)=>"$k=?",$chg)).' WHERE id=?',[...array_values(array_intersect_key($new,array_flip($chg))),$x['id']]);
      audit('request.edit',"#{$x['id']} : ".implode(', ',$chg));   // champs modifiés seulement, jamais leur contenu
      flash('Demande modifiée.');
      break;
    case 'note':
      if(!isset(INTERACTION_KINDS[post('kind')])||post('content')==='') flash('Type et contenu obligatoires.');
      else { interaction((int)$x['customer_id'],post('kind'),post('content'),(int)$x['id']); audit('interaction.create',"demande #{$x['id']} ".post('kind')); flash('Suivi enregistré.'); }
      break;
  }
  go($back);
}
/* Page dédiée « Nouvelle demande » : client (fiche existante ou numéro), besoin, suivi ; repères de la file des demandes ouvertes. */
if($r==='request_new'){
  need('requests.create');
  $old=$_SESSION['req_form']??null; unset($_SESSION['req_form']);
  $v=is_array($old)?array_map(fn($x)=>is_string($x)?$x:'',$old):[];
  [$w,$p]=request_scope();
  $open=[]; foreach(q("SELECT r.status,COUNT(*) n FROM requests r JOIN customers c ON c.id=r.customer_id WHERE r.status IN(".qmarks(REQ_OPEN).")$w GROUP BY r.status",[...REQ_OPEN,...$p]) as $s) $open[$s['status']]=(int)$s['n'];
  view('request_new',['title'=>'Nouvelle demande','cust'=>(int)get('customer')?customer_load((int)get('customer')):null,'v'=>$v,'acts'=>active_options('activities'),'depts'=>active_options('departments'),
    'agents'=>can('requests.assign')?users_with('requests.handle',(int)$me['agency_id']):[],'open'=>$open]);
  return;
}
/* Page dédiée « Nouveau bon de production » : fiche de travaux saisie avec le client (migration 015), enregistrée comme une demande. */
if($r==='bp_new'){
  need('requests.create');
  if(!has_request_fiche()){ http_response_code(404); exit('Bon de production indisponible : base de données à mettre à jour (migration 015).'); }
  $old=$_SESSION['bp_form']??null; unset($_SESSION['bp_form']);
  view('bp_new',['title'=>'Nouveau bon de production','cust'=>(int)get('customer')?customer_load((int)get('customer')):null,'v'=>is_array($old)?$old:[],'depts'=>active_options('departments')]);
  return;
}
/* Page « Modifier la demande » : demande ouverte, responsable des affectations, agent affecté ou auteur. */
if($r==='request_edit'){
  $x=request_load((int)get('id'));
  if(!$x){ http_response_code(404); exit('Demande introuvable'); }
  if(!can('requests.assign') && $x['created_by']!=uid() && $x['assigned_to']!=uid()){ audit('access.denied',"request.edit #{$x['id']}"); http_response_code(403); exit('Accès refusé'); }
  if(!in_array($x['status'],REQ_OPEN,true)){ flash('Demande clôturée : elle n’est plus modifiable.'); go("request&id={$x['id']}"); }
  view('request_edit',['title'=>'Modifier la demande #'.$x['id'],'x'=>$x,'acts'=>active_options('activities'),
    'estimate'=>can('crm.manage') && ($x['assigned_to']==uid() || can('requests.view_all')),'due'=>has_request_fiche() && request_has_fiche($x)]);
  return;
}
if($r==='request'){
  $x=request_load((int)get('id'));
  if(!$x){ http_response_code(404); exit('Demande introuvable'); }
  [$qw,$qp]=quote_scope();
  $bp=has_production()?q("SELECT p.id,p.number,p.status FROM productions p JOIN quotes q ON q.id=p.quote_id WHERE q.request_id=? AND p.status<>'Annulée' ORDER BY p.id DESC LIMIT 1",[$x['id']])->fetch():false;
  /* Aperçu imprimable du bon de production de la demande (modèle papier) : seulement pour une demande qui porte une fiche. */
  if(get('format')==='print'){
    if(!has_request_fiche() || !request_has_fiche($x)){ http_response_code(404); exit('Aucun bon de production pour cette demande'); }
    view('request_print',['title'=>'Bon de production – demande #'.$x['id'],'x'=>$x,'bp'=>$bp]); return;
  }
  view('request',['x'=>$x,'bp'=>$bp,'own'=>$x['assigned_to']==uid(),'amounts'=>see_amounts(),'agents'=>can('requests.assign')?users_with('requests.handle',(int)$x['agency_id']):[],'depts'=>active_options('departments'),
    'quotes'=>q("SELECT q.* FROM quotes q WHERE q.request_id=?$qw ORDER BY q.id DESC",[$x['id'],...$qp])->fetchAll(),
    'notes'=>q('SELECT i.*,u.name FROM interactions i JOIN users u ON u.id=i.user_id WHERE i.request_id=? ORDER BY i.id DESC',[$x['id']])->fetchAll()]);
} else {
  [$w,$p]=request_scope();
  if(get('mine')==='1'){ $w.=' AND r.assigned_to=?'; $p[]=uid(); }
  if((int)get('department')){ $w.=' AND r.department_id=?'; $p[]=(int)get('department'); }
  if(($s=get('s'))!==''){ $sd=phone_search_digits($s); $w.=' AND (r.subject LIKE ? OR c.name LIKE ? OR c.phone LIKE ?'.($sd!==null?' OR '.phone_digits_sql('c.phone').' LIKE ?':'').')'; $s='%'.addcslashes($s,'%_\\').'%'; array_push($p,$s,$s,$s); if($sd!==null) $p[]='%'.$sd.'%'; }
  /* Période : date de création de la demande, bornes incluses (Du … au …) */
  $day=fn(string $k)=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$d=get($k),$g)&&checkdate((int)$g[2],(int)$g[3],(int)$g[1])?$d:'';   // date réelle seulement (pas de 31 février)
  $from=$day('from'); $to=$day('to');
  /* Liste « Période » du filtre : un raccourci impose ses dates, « Toutes les dates » les efface, « Personnalisée » garde Du / Au */
  if(isset($_GET['period']) && get('period')!=='custom'){ [$from,$to]=request_periods()[get('period')]??['','']; }
  if($from && $to && $from>$to) [$from,$to]=[$to,$from];
  if($from){ $w.=' AND r.created_at>=?'; $p[]=$from; }
  if($to){ $w.=' AND r.created_at<?+INTERVAL 1 DAY'; $p[]=$to; }
  $seeAll=can('requests.assign')||can('requests.view_all');
  if($seeAll && ($ag=get('agent'))!==''){ if($ag==='none') $w.=' AND r.assigned_to IS NULL'; elseif((int)$ag){ $w.=' AND r.assigned_to=?'; $p[]=(int)$ag; } }
  $closed=get('closed')==='1';
  $sts=$closed?array_values(array_diff(REQ_STATUSES,REQ_OPEN)):REQ_OPEN;
  $view=in_array(get('view'),['list','board'],true)?get('view'):(can('requests.assign')?'list':'board');
  if($closed) $view='list';
  /* Liste (responsables) et export : statut, tri et pages ; le tableau par statut garde son affichage. */
  if($view==='list' || get('format')==='csv'){
    $st=in_array(get('status'),$sts,true)?get('status'):'';
    $sort=in_array(get('sort'),['old','due'],true)&&(get('sort')!=='due'||has_request_fiche())?get('sort'):'recent';
    $lw=$w.' AND r.status IN('.qmarks($st?[$st]:$sts).')'; $lp=[...$p,...($st?[$st]:$sts)];
    $order=['recent'=>'r.id DESC','old'=>'r.id ASC','due'=>'r.due_date IS NULL,r.due_date,r.id DESC'][$sort];
    $sel="SELECT r.*,c.name customer,c.phone,u.name assignee,d.name dept,a.name activity FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN users u ON u.id=r.assigned_to LEFT JOIN departments d ON d.id=r.department_id LEFT JOIN activities a ON a.id=r.activity_id WHERE 1=1$lw ORDER BY $order";
    if(get('format')==='csv'){
      if(!$seeAll){ audit('access.denied','requests.export'); http_response_code(403); exit('Accès refusé'); }
      $all=q("$sel LIMIT 5000",$lp)->fetchAll(); $amt=see_amounts(); $fiche=has_request_fiche();
      audit('request.export',count($all).' demande(s)'.($closed?' clôturées':' en cours'));
      $per_=$from||$to?' – créées '.($from?'du '.date('d/m/Y',strtotime($from)).' ':'').($to?'au '.date('d/m/Y',strtotime($to)):'jusqu’à aujourd’hui'):'';
      export_csv('Demandes et opportunités – '.date('d/m/Y'),[['title'=>($closed?'Demandes clôturées':'Demandes en cours').$per_,
        'head'=>array_merge(['N°','Date','Client','Téléphone','Objet','Statut','Département','Service','Agent','Canal'],$fiche?['Délai']:[],$amt?['Estimation (FCFA)']:[]),
        'rows'=>array_map(fn($x)=>array_merge([$x['id'],date('d/m/Y',strtotime($x['created_at'])),$x['customer'],$x['phone']??'',$x['subject'],$x['status'],$x['dept']??'',$x['activity']??'',$x['assignee']??'',CHANNELS[$x['channel']]??$x['channel']],
          $fiche?[$x['due_date']?date('d/m/Y',strtotime($x['due_date'])):'']:[],$amt?[$x['estimate']??'']:[]),$all)]],'demandes-'.date('Y-m-d'));
    }
    $per=50; $total=(int)q("SELECT COUNT(*) FROM requests r JOIN customers c ON c.id=r.customer_id WHERE 1=1$lw",$lp)->fetchColumn();
    $pages=max(1,(int)ceil($total/$per)); $page=min($pages,max(1,(int)get('p')));
    $list=q("$sel LIMIT $per OFFSET ".(($page-1)*$per),$lp)->fetchAll();
  }
  /* Totaux par statut sur tout le périmètre filtré (le tableau, lui, est limité aux 300 dernières) */
  $counts=[]; foreach(q("SELECT r.status,COUNT(*) n FROM requests r JOIN customers c ON c.id=r.customer_id WHERE 1=1$w GROUP BY r.status",$p) as $t) $counts[$t['status']]=(int)$t['n'];
  $rows=$view==='list'?[]:q("SELECT r.*,c.name customer,u.name assignee,d.name dept,a.name activity FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN users u ON u.id=r.assigned_to LEFT JOIN departments d ON d.id=r.department_id LEFT JOIN activities a ON a.id=r.activity_id WHERE r.status IN(".qmarks($closed?array_diff(REQ_STATUSES,REQ_OPEN):REQ_OPEN).")$w ORDER BY r.id DESC LIMIT 301",[...($closed?array_values(array_diff(REQ_STATUSES,REQ_OPEN)):REQ_OPEN),...$p])->fetchAll();
  $cust=(int)get('customer')?customer_load((int)get('customer')):null;
  view('requests',['rows'=>$rows,'closed'=>$closed,'cust'=>$cust,'acts'=>active_options('activities'),'depts'=>active_options('departments'),
    'agents'=>can('requests.assign')?users_with('requests.handle',(int)$me['agency_id']):[],'amounts'=>see_amounts(),'counts'=>$counts,
    'view'=>$view,'list'=>$list??[],'total'=>$total??0,'page'=>$page??1,'pages'=>$pages??1,'st'=>$st??'','sort'=>$sort??'recent',
    'handlers'=>$seeAll?users_with('requests.handle',(int)$me['agency_id']):[],'canBulk'=>can('requests.assign')&&!$closed,'seeAll'=>$seeAll,'backQs'=>$backQs,'from'=>$from,'to'=>$to]);
}
