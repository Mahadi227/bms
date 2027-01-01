<?php
/* Production et stocks (migration 008) : statuts, périmètre, historique, synchronisation avec la commande, notifications, fichiers. */
const PROD_STATUSES=['Brouillon','Planifiée','En cours','Contrôle qualité','Reprise','Terminée','Transmise','Livrée','Clôturée','Annulée'];
const PROD_CLOSED=['Livrée','Clôturée','Annulée'];                                               // hors suivi courant (archives)
/* Libellés affichés, alignés sur le workflow du cahier (statuts stockés inchangés, décision 1 de docs/audit-bons.md). */
const PROD_LABELS=['Brouillon'=>'Brouillon','Planifiée'=>'Validé · affecté','En cours'=>'En cours','Contrôle qualité'=>'Contrôle qualité','Reprise'=>'À corriger',
  'Terminée'=>'Qualité validée','Transmise'=>'Prêt à livrer','Livrée'=>'Livré','Clôturée'=>'Clôturé','Annulée'=>'Annulé'];
function prod_label(string $s): string { return PROD_LABELS[$s]??$s; }
/** Permission fine du bon de production (016) ; production.manage reste l'habilitation complète. */
function prod_can(string $act): bool { return can('production.manage') || can("production.$act"); }
const PROD_ACTIVE=['Brouillon','Planifiée','En cours','Contrôle qualité','Reprise','Terminée'];   // non encore remis à l'accueil
const PROD_RUNNING=['Planifiée','En cours','Reprise'];                                          // étapes exécutables
const PRIORITIES=[1=>'Basse',2=>'Normale',3=>'Haute',4=>'Urgente'];
const ORDER_PLANNABLE=['Commande confirmée','En cours'];                                         // commande autorisée pour un bon
const ATTACH_EXT=['pdf','png','jpg','jpeg','gif','svg','ai','eps','cdr','dxf','dwg','psd','tif','tiff','zip'];
const ATTACH_MAX=20*1024*1024;
function storage_dir(): string { return dirname(__DIR__).'/storage/attachments'; }

function has_production(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM productions LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
/* Notifications : voir app/notify.php (communes à tous les modules). */
/** Périmètre : responsables (agence ou global), opérateurs limités aux bons où une étape leur est affectée. */
function prod_scope(): array {
  if(can('production.view')||can('production.manage')||prod_readonly_access()){ [$w,$p]=in_scope('p.agency_id'); return [$w,$p]; }
  $op=' EXISTS(SELECT 1 FROM production_steps s WHERE s.production_id=p.id AND s.operator_id=?)';
  if(dept_mine()){ [$dw,$dp]=dept_scope_sql('p'); return [' AND ((1=1'.$dw.') OR'.$op.')',[...$dp,uid()]]; }   // responsable de département : bons de son atelier
  return [' AND'.$op,[uid()]];
}
function prod_load(int $id): ?array {
  [$w,$p]=prod_scope();
  return q("SELECT p.*,q.number qnum,q.status qstatus,q.user_id q_author,q.assigned_to q_assignee,q.customer_id,c.name customer,c.phone,d.name dept,u.name author,v.name validator
    FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id LEFT JOIN departments d ON d.id=p.department_id JOIN users u ON u.id=p.created_by
    LEFT JOIN users v ON v.id=p.validated_by WHERE p.id=?$w",[$id,...$p])->fetch() ?: null;
}
function prod_event(int $pid,string $kind,string $details='',?string $reason=null): void {
  q('INSERT INTO production_events(production_id,user_id,kind,details,reason) VALUES(?,?,?,?,?)',[$pid,uid(),$kind,mb_substr($details,0,1000),$reason!==null?mb_substr($reason,0,255):null]);
}
/** Délai jusqu'à une date (Y-m-d) compté en jours : « 24 h », « 48 h », puis « 3 jours », « 4 jours »… ; en retard au-delà de la date.
    Retourne [texte, classe] avec classe '' (au moins 3 jours), 'soon' (sous 48 h) ou 'late' ; ['',''] sans date valide.
    $today : date du jour (Y-m-d) à utiliser, par exemple CURDATE() de la base pour rester d'accord avec les retards calculés en SQL. */
function due_delay(?string $d,?string $today=null): array {
  if(!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$d) || !($t=strtotime($d))) return ['',''];
  $t0=$today&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$today)?strtotime($today):strtotime(date('Y-m-d'));
  $n=(int)round(($t-$t0)/86400); $lab=fn(int $k)=>$k===1?'24 h':($k===2?'48 h':"$k jours");
  return $n<0?['En retard de '.$lab(-$n),'late']:($n===0?['Aujourd’hui','soon']:[$lab($n),$n<=2?'soon':'']);
}
function prod_late_sql(string $a='p'): string { return "$a.due_date<CURDATE() AND $a.status IN('".implode("','",PROD_ACTIVE)."')"; }
/** Fait avancer la commande liée sans jamais la faire reculer au-delà de l'étape demandée (sauf $force pour une reprise). */
function quote_follow(int $qid,string $to,bool $force=false): void {
  $st=q('SELECT status,number FROM quotes WHERE id=?',[$qid])->fetch(); if(!$st) return;
  $i=array_search($st['status'],QUOTE_STATUSES,true); $j=array_search($to,QUOTE_STATUSES,true);
  if($i===false||$j===false||$i===$j||(!$force&&$j<$i)||in_array($st['status'],['Livrée','Terminée'],true)) return;
  q('UPDATE quotes SET status=? WHERE id=? AND status=?',[$to,$qid,$st['status']]);
  audit('quote.status',"#$qid ".($st['number']??'')." : {$st['status']} → $to (production)");
}
function prod_steps_default(): array { return array_values(array_filter(array_map('trim',explode(',',setting('production.steps','Préparation,Fabrication,Finition'))))); }
/** Accès à un fichier : dossier visible (devis) ou bon de production visible. */
function attachment_allowed(array $a): bool {
  if(($qt=quote_load((int)$a['quote_id'])) && (quote_mine($qt)||can('quotes.view_all'))) return true;
  if(!can('production.view')&&!can('production.manage')&&!can('production.work')) return false;
  [$w,$p]=prod_scope(); return (bool)q("SELECT 1 FROM productions p WHERE p.quote_id=?$w LIMIT 1",[$a['quote_id'],...$p])->fetchColumn();
}
/** Enregistre un fichier envoyé ; retourne un message d'erreur ou null. */
/** $movement : justificatif d'une sortie de caisse (022), sans dossier. */
function attachment_store(array $f,?int $quote,?int $prod,string $kind,?int $movement=null,array $hr=[]): ?string {
  if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'Fichier manquant ou envoi interrompu.';
  $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
  if(!in_array($ext,ATTACH_EXT,true)) return 'Type de fichier non autorisé ('.implode(', ',ATTACH_EXT).').';
  if($f['size']<=0||$f['size']>ATTACH_MAX) return 'Fichier vide ou trop volumineux (20 Mo maximum).';
  $dir=storage_dir(); if(!is_dir($dir)) mkdir($dir,0750,true);
  $path=bin2hex(random_bytes(16)).".$ext";
  if(!move_uploaded_file($f['tmp_name'],"$dir/$path")) return 'Enregistrement du fichier impossible.';
  $name=mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u','_',basename($f['name'])),0,160);
  if($hr){ /* document RH (023) : employé, congé ou correction de pointage, échéance facultative */
    q('INSERT INTO attachments(quote_id,production_id,employee_id,leave_id,correction_id,expires_on,kind,name,path,size,user_id) VALUES(NULL,NULL,?,?,?,?,?,?,?,?,?)',[$hr['employee_id']??null,$hr['leave_id']??null,$hr['correction_id']??null,$hr['expires_on']??null,$kind,$name,$path,$f['size'],uid()]);
    audit('hr.document_add','#'.($hr['employee_id']??'')." $kind $name"); return null; }
  if($movement){ q('INSERT INTO attachments(quote_id,production_id,movement_id,kind,name,path,size,user_id) VALUES(NULL,NULL,?,?,?,?,?,?)',[$movement,$kind,$name,$path,$f['size'],uid()]); audit('cash.attachment_add',"#$movement $name"); return null; }
  q('INSERT INTO attachments(quote_id,production_id,kind,name,path,size,user_id) VALUES(?,?,?,?,?,?,?)',[$quote,$prod,$kind,$name,$path,$f['size'],uid()]);
  audit('attachment.upload',"#$quote $name");
  if($prod) prod_event($prod,'fichier',"Fichier ajouté : $name");
  return null;
}

/* ---------- Fiche de transmission de travaux (migration 012, modèle papier du bon de production) ---------- */
function prod_work_types(): array { return array_values(array_unique(array_filter(array_map('trim',explode(',',setting('production.work_types','Impression,Découpe,Autre')))))); }
function has_prod_fiche(): bool { static $h=null; if($h===null){ try{ q('SELECT work_types FROM productions LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
/** Rubriques de la fiche saisies dans le formulaire (création ou modification). */
function prod_fiche_post(): array {
  $dec=fn(string $k)=>is_numeric($v=str_replace(',','.',post($k)))&&(float)$v>=0?round((float)$v,2):null;
  $unit=fn(string $k)=>post($k)==='m'?'m':'cm';
  $types=array_values(array_intersect(prod_work_types(),array_filter((array)($_POST['work_types']??[]),'is_string')));
  $w=$dec('width'); $h=$dec('height'); $n=filter_var(post('qty_to_produce'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
  $f=['tasks'=>mb_substr(post('tasks'),0,500)?:null,'work_types'=>$types?mb_substr(implode(',',$types),0,255):null,
    'width'=>$w,'width_unit'=>$w!==null?$unit('width_unit'):null,'height'=>$h,'height_unit'=>$h!==null?$unit('height_unit'):null,
    'other_dims'=>mb_substr(post('other_dims'),0,255)?:null,'qty_to_produce'=>$n===false?null:$n,'result'=>mb_substr(post('result'),0,500)?:null];
  /* Tâches cochées dans le catalogue (page « Nouveau bon de production ») : elles forment le texte des tâches, le nombre total et, pour une seule mesure, largeur × hauteur. */
  if(is_array($_POST['tk']??null)){
    /* Tâche cochée sous un type non coché (sans JavaScript, tout le catalogue est affiché) : le type est ajouté plutôt que la tâche perdue. */
    $cat=prod_task_catalog();
    foreach($_POST['tk'] as $row) if(is_array($row) && is_string($row['k']??null) && str_contains($row['k'],'|')){
      [$tt,$tl]=explode('|',$row['k'],2);
      if(!in_array($tt,$types,true) && in_array($tl,array_column($cat[$tt]??[],'label'),true)) $types[]=$tt; }
    $types=array_values(array_intersect(prod_work_types(),$types)); $f['work_types']=$types?mb_substr(implode(',',$types),0,255):null;
  }
  if(($t=prod_task_post($types))!==null){
    /* Les précisions saisies restent entières : la liste des tâches est raccourcie (à une tâche complète) pour tenir dans les 500 caractères. */
    $free=mb_substr(trim(post('tasks')),0,500); $room=500-($free!==''?mb_strlen($free)+3:0); $txt=$t['text'];
    while(mb_strlen($txt)>$room && ($cut=mb_strrpos($txt,' ; '))!==false) $txt=mb_substr($txt,0,$cut).' …';
    if(mb_strlen($txt)>$room) $txt=$room>1?mb_substr($txt,0,$room-1).'…':'';
    $f['tasks']=implode(' ; ',array_filter([$txt,$free]))?:null;
    if($t['qty']!==null) $f['qty_to_produce']=$t['qty'];
    if($t['wh']) [$f['width'],$f['width_unit'],$f['height'],$f['height_unit']]=$t['wh'];
  }
  return $f;
}

/* ---- Catalogue des tâches par type de travaux : proposées à l'étape 3 selon les travaux choisis à l'étape 2.
   Un réglage par type (« production.tasks.<clé> », 255 caractères au plus), modifiable dans Paramètres ; à défaut, la liste ci-dessous.
   « [format] » : format papier (A0…A6, carte de visite, roll-up) ou sur mesure ; « [dim] » : largeur × hauteur ; sans mention : pas de dimension. ---- */
const PROD_FORMATS=['A0'=>'84,1 × 118,9 cm','A1'=>'59,4 × 84,1 cm','A2'=>'42 × 59,4 cm','A3'=>'29,7 × 42 cm','A4'=>'21 × 29,7 cm','A5'=>'14,8 × 21 cm','A6'=>'10,5 × 14,8 cm',
  'Carte de visite'=>'8,5 × 5,5 cm','Roll-up'=>'85 × 200 cm'];
const PROD_TASK_DEFAULTS=[
  'Panneau'=>'Panneau publicitaire [dim], Enseigne lumineuse [dim], Caisson lumineux [dim], Panneau directionnel [dim]',
  'Lettrage'=>'Lettres découpées [dim], Lettres 3D / boîtiers [dim], Adhésif vitrine [dim], Marquage véhicule',
  'Affichage / décoration'=>'Bâche [dim], Roll-up / kakémono [format], Habillage vitrine [dim], Décoration murale [dim]',
  'Conception'=>'Logo, Maquette graphique, Retouche photo',
  'Impression'=>'Cartes de visite [format], Flyers [format], Affiches [format], Dépliants [format], Autocollants [dim], Calendriers [format]',
  'Broderie'=>'Broderie tee-shirt, Broderie casquette, Écusson [dim]',
  'Création'=>'Identité visuelle, Création graphique',
  'Maquette'=>'Maquette 3D [dim], Prototype',
  'Gravure'=>'Gravure sur plaque [dim], Gravure sur trophée, Gravure sur bracelet, Tampon / cachet',
  'Charte graphique'=>'Charte graphique complète, Papeterie (en-tête, chemise) [format]',
  'Découpe'=>'Découpe bois / contreplaqué [dim], Découpe plexiglas [dim], Découpe vinyle [dim]'];
function prod_task_key(string $type): string { return 'production.tasks.'.substr(md5(mb_strtolower(trim($type))),0,12); }
/** « Tâche [format], Tâche [dim], Tâche » → [['label'=>…,'kind'=>'format'|'dim'|''], …] (doublons et libellés vides retirés). */
function prod_task_parse(string $s): array {
  $out=[];
  foreach(explode(',',$s) as $p){
    $p=trim($p); $kind='';
    if(preg_match('/^(.*?)\s*\[(format|dim)\]$/u',$p,$m)){ $p=trim($m[1]); $kind=$m[2]; }
    $p=mb_substr(trim(str_replace(['[',']','|'],'',$p)),0,60);
    if($p!=='' && !isset($out[mb_strtolower($p)])) $out[mb_strtolower($p)]=['label'=>$p,'kind'=>$kind];
  }
  return array_values($out);
}
function prod_task_unparse(array $tasks): string { return implode(', ',array_map(fn($t)=>$t['label'].($t['kind']?' ['.$t['kind'].']':''),$tasks)); }
/** Tâches proposées pour chaque type de travaux paramétré (types sans tâche : saisie libre seulement). */
function prod_task_catalog(): array {
  $c=[]; foreach(prod_work_types() as $t) $c[$t]=prod_task_parse(setting(prod_task_key($t),PROD_TASK_DEFAULTS[$t]??''));
  return $c;
}
/** Tâches cochées (tk[i][k] = « type|tâche », [f] format, [w]/[h]/[u] mesure, [n] nombre), limitées aux travaux choisis et au catalogue.
    null si le formulaire n'envoie pas de catalogue ; sinon texte des tâches, nombre total (null si aucun nombre) et mesure unique éventuelle. */
function prod_task_post(array $types): ?array {
  if(!isset($_POST['tk']) || !is_array($_POST['tk'])) return null;
  $cat=prod_task_catalog(); $parts=[]; $qty=null; $whs=[];
  $dec=fn($v)=>is_string($v)&&is_numeric($v=str_replace(',','.',trim($v)))&&(float)$v>0&&(float)$v<1e7?round((float)$v,2):null;
  foreach($_POST['tk'] as $row){
    if(!is_array($row) || !is_string($row['k']??null) || !str_contains($row['k'],'|')) continue;
    [$type,$label]=explode('|',$row['k'],2);
    if(!in_array($type,$types,true)) continue;
    $task=null; foreach($cat[$type]??[] as $x) if($x['label']===$label){ $task=$x; break; }
    if(!$task) continue;
    $dim='';
    $fmt=is_string($row['f']??null)?$row['f']:'';
    if($task['kind']==='format' && isset(PROD_FORMATS[$fmt])) $dim=str_starts_with($fmt,'A')?$fmt:$fmt.' '.PROD_FORMATS[$fmt];
    elseif($task['kind']==='dim' || ($task['kind']==='format' && $fmt==='mesure')){
      $w=$dec($row['w']??null); $h=$dec($row['h']??null); $u=($row['u']??'')==='m'?'m':'cm';
      $num=fn(?float $v)=>$v===null?'?':rtrim(rtrim(number_format($v,2,',',' '),'0'),',');
      if($w!==null||$h!==null){ $dim=$num($w).' × '.$num($h).' '.$u; $whs[]=[$w,$w!==null?$u:null,$h,$h!==null?$u:null]; }
    }
    $n=filter_var($row['n']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
    if($n!==false){ $qty=min(1000000,($qty??0)+$n); }
    $parts[]=$label.($dim!==''?" ($dim)":'').($n!==false?" × $n":'');
  }
  return ['text'=>implode(' ; ',$parts),'qty'=>$qty,'wh'=>count($whs)===1?$whs[0]:null,'count'=>count($parts)];
}
const PROD_FICHE_LABELS=['tasks'=>'Tâches à exécuter','work_types'=>'Travaux','width'=>'Largeur','width_unit'=>'Unité largeur','height'=>'Hauteur','height_unit'=>'Unité hauteur',
  'other_dims'=>'Autres dimensions','qty_to_produce'=>'Nombre à produire','result'=>'Résultat'];
function dim_txt(?string $v,?string $u): string { return $v===null?'':rtrim(rtrim(number_format((float)$v,2,',',' '),'0'),',').' '.($u?:'cm'); }

/* ---- Bon de production saisi à l'accueil (migration 015) : la fiche voyage avec la demande jusqu'à la création du bon. ---- */
function has_request_fiche(): bool { static $h=null; if($h===null){ try{ q('SELECT work_types FROM requests LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
/** Rubriques de fiche d'une demande (mêmes règles que le bon) + délai souhaité. */
function request_fiche_post(): array {
  $f=prod_fiche_post(); unset($f['result']);
  $d=post('due_date'); $f['due_date']=preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)&&strtotime($d)?$d:null;
  return $f;
}
function request_has_fiche(array $x): bool { foreach(['tasks','work_types','width','height','other_dims','qty_to_produce','due_date'] as $k) if(($x[$k]??null)!==null && $x[$k]!=='') return true; return false; }
/** Bons de production d'un client, pour consultation (fiche client, accueil). */
function customer_productions(int $cid): array {
  if(!has_production()) return [];
  [$w,$p]=in_scope('p.agency_id');
  return q("SELECT p.id,p.number,p.status,p.due_date,p.qc_status,p.created_at,p.delivered_at,q.number qnum,q.id qid FROM productions p JOIN quotes q ON q.id=p.quote_id WHERE q.customer_id=?$w ORDER BY p.id DESC LIMIT 50",[$cid,...$p])->fetchAll();
}
/** Consultation en lecture seule (accueil) : impression du bon uniquement, jamais d'action. */
function prod_readonly_access(): bool { return !can('production.view') && !can('production.manage') && !can('production.work') && can('crm.view'); }

/* ---------- Bon de sortie (017) : demande de sortie de stock, validation hiérarchique, exécution par le magasin ---------- */
function has_operator(): bool { return has_production() && has_col('task_reports','id'); }   // migration 009 : espace opérateur, acceptation, progression, signalements
function has_stock_requests(): bool { return has_col('material_requests','agency_id'); }   // migration 017
function has_prod_close(): bool { return has_col('productions','closed_by'); }          // migration 016
const SR_LABELS=['Brouillon'=>'Brouillon','Demandée'=>'En attente de validation','Validée'=>'Validé','Refusée'=>'Refusé','En préparation'=>'En préparation','Servie'=>'Sortie effectuée','Clôturée'=>'Clôturé'];
function sr_label(string $s): string { return SR_LABELS[$s]??$s; }
/** Une demande liée à un bon de production est validée par la hiérarchie de production dès sa création (flux 008 inchangé). */
function sr_executable(array $rq): bool { return in_array($rq['status'],['Validée','En préparation'],true) || ($rq['status']==='Demandée' && $rq['production_id']); }
/** Demande visible : agence (ou toutes), ou demandeur lui-même. */
function sr_load(int $id): ?array {
  [$w,$p]=in_scope('m.agency_id');
  $own=can('stock_exit.view')||can('stock_exit.validate')||can('stock_exit.execute')||can('stock.issue')||can('stock.view');
  return q("SELECT m.*,p.number pnum,p.status pst,u.name requester,d.name dept,v.name validator,pp.name preparer,dc.name decider,a.name agency
    FROM material_requests m LEFT JOIN productions p ON p.id=m.production_id JOIN users u ON u.id=m.user_id LEFT JOIN departments d ON d.id=m.department_id
    LEFT JOIN users v ON v.id=m.validated_by LEFT JOIN users pp ON pp.id=m.prepared_by LEFT JOIN users dc ON dc.id=m.decided_by JOIN agencies a ON a.id=m.agency_id
    WHERE m.id=?".($own?$w:(dept_mine()?' AND (m.user_id=? OR (1=1'.dept_scope_sql('m')[0].'))':' AND m.user_id=?')),[$id,...($own?$p:(dept_mine()?[uid(),...dept_scope_sql('m')[1]]:[uid()]))])->fetch() ?: null;
}
/**
 * Exécute une demande validée : un seul bon de sortie, mouvements tracés, stock jamais négatif.
 * Verrou sur la demande puis sur les articles : deux confirmations simultanées ne produisent qu'une sortie.
 * @return array{0:int,1:string} [id du bon, numéro BS]
 */
function sr_execute(int $rid): array {
  global $db;
  $db->beginTransaction();
  try{
    $rq=q('SELECT m.*,p.number pnum,p.status pst FROM material_requests m LEFT JOIN productions p ON p.id=m.production_id WHERE m.id=? FOR UPDATE',[$rid])->fetch();
    if(!$rq || !sr_executable($rq)) throw new DomainException('Demande introuvable, non validée ou déjà servie.');
    if($rq['production_id'] && in_array($rq['pst'],PROD_CLOSED,true)) throw new DomainException('Le bon de production est clos : sortie impossible.');
    $items=q("SELECT i.material_id,".(has_stock_requests()?"COALESCE(i.qty_authorized,i.qty)":"i.qty")." qty,m.code,m.unit,m.stock,m.active FROM material_request_items i JOIN materials m ON m.id=i.material_id WHERE i.request_id=? ORDER BY m.id FOR UPDATE",[$rid])->fetchAll();
    $items=array_values(array_filter($items,fn($i)=>(float)$i['qty']>0));
    if(!$items) throw new DomainException('Aucune quantité autorisée à sortir.');
    foreach($items as $i){ if(!$i['active']) throw new DomainException("Article {$i['code']} désactivé.");
      if((float)$i['stock']<(float)$i['qty']) throw new DomainException("Stock insuffisant pour {$i['code']} ({$i['stock']} {$i['unit']} disponibles)."); }
    $no=next_doc_number('BS','stock_exits','number');
    $just=mb_substr($rq['production_id']?"{$rq['number']} / {$rq['pnum']} : {$rq['reason']}":"{$rq['number']} : {$rq['reason']}",0,255);
    $ben=($rq['beneficiary']??null)?:($rq['production_id']?(q('SELECT c.name FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id WHERE p.id=?',[$rq['production_id']])->fetchColumn()?:null):null);
    $xc=['number'=>$no,'request_id'=>$rid,'production_id'=>$rq['production_id'],'user_id'=>uid(),'justification'=>$just];   // colonnes 015/017 seulement si migrées
    if(has_col('stock_exits','beneficiary')) $xc['beneficiary']=$ben;
    if(has_col('stock_exits','beneficiary_category')) $xc['beneficiary_category']=$rq['beneficiary_category']??null;
    q('INSERT INTO stock_exits('.implode(',',array_keys($xc)).') VALUES('.implode(',',array_fill(0,count($xc),'?')).')',array_values($xc));
    $xid=(int)$db->lastInsertId();
    foreach($items as $i){ if(has_stock_v2()){ stock_move((int)$i['material_id'],'sortie',-(float)$i['qty'],$just,['exit_id'=>$xid]); continue; }   // 020 : CMP, solde, alertes
      q('UPDATE materials SET stock=stock-? WHERE id=?',[$i['qty'],$i['material_id']]);
      q("INSERT INTO stock_movements(material_id,kind,qty,exit_id,reason,user_id) VALUES(?,'sortie',?,?,?,?)",[$i['material_id'],-$i['qty'],$xid,$just,uid()]); }
    if(!q("UPDATE material_requests SET status='Servie',decided_by=?,decided_at=NOW() WHERE id=? AND status=?",[uid(),$rid,$rq['status']])->rowCount()) throw new DomainException('Demande modifiée entre-temps.');
    $db->commit();
  } catch(Throwable $x){ if($db->inTransaction()) $db->rollBack(); throw $x; }
  if($rq['production_id']) prod_event((int)$rq['production_id'],'matières',"Bon de sortie $no pour la demande {$rq['number']}");
  audit('stock.exit',"$no {$rq['number']}".($rq['pnum']?" {$rq['pnum']}":'').($ben?" → $ben":''));
  notify([$rq['user_id']],"Sortie effectuée : bon de sortie $no ({$rq['number']})","stock_exit&id=$xid");
  return [$xid,$no];
}
