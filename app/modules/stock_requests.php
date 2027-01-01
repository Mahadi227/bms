<?php
/* Bon de sortie (017) : routes stock_exits (registre des demandes et bons, nouvelle demande) et stock_request (demande : validation, préparation, exécution, clôture).
   Workflow : Brouillon → Demandée (en attente de validation) → Validée (quantités autorisées) ou Refusée → En préparation → Servie (bon BS, mouvements) → Clôturée.
   Le stock ne bouge que par sr_execute() (app/production.php) : verrous, contrôle du disponible, un seul bon par demande. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };
if(!module_on('production')){ audit('access.denied',"$r [module production]"); http_response_code(403); exit('Accès refusé'); }
need('stock_exit.view','stock_exit.create','stock_exit.validate','stock_exit.execute','stock.view','stock.manage','stock.issue','stock.request','dept.supervise');
if(!has_stock_requests()) schema_pending('017');
$full=can('stock_exit.view')||can('stock_exit.validate')||can('stock_exit.execute')||can('stock.view')||can('stock.issue');   // sinon : ses propres demandes
$agency=(int)user()['agency_id'];

/** Lignes saisies (article → quantité), regroupées ; null si un article est invalide. */
$lines=function(): ?array {
  $out=[]; foreach((array)($_POST['material_id']??[]) as $k=>$mid){ $mid=(int)$mid; $v=$_POST['qty'][$k]??''; $v=is_string($v)&&is_numeric($v=str_replace(',','.',trim($v)))?round((float)$v,2):0;
    if($mid && $v>0) $out[$mid]=($out[$mid]??0)+$v; }
  if($out && count(q('SELECT id FROM materials WHERE active=1 AND id IN('.qmarks(array_keys($out)).')',array_keys($out))->fetchAll())!==count($out)) return null;
  return $out;
};
/** En-tête commun (bénéficiaire, catégorie, service, motif, observations) ; message d'erreur ou tableau des valeurs. */
$head=function() {
  $cat=benef_category(post('beneficiary_category')); $dep=(int)post('department_id')?:null;
  if($dep && !q('SELECT 1 FROM departments WHERE id=? AND active=1',[$dep])->fetchColumn()) $dep=null;
  if(!$cat || post('beneficiary')==='' || post('reason')==='') return 'Catégorie du bénéficiaire (Agent, Particulier ou Institution), bénéficiaire et motif de sortie sont obligatoires.';
  return ['beneficiary_category'=>$cat,'beneficiary'=>mb_substr(post('beneficiary'),0,120),'department_id'=>$dep,'reason'=>mb_substr(post('reason'),0,255),'observations'=>mb_substr(post('observations'),0,255)?:null];
};
$executors=fn(int $ag)=>array_keys(users_with('stock_exit.execute',$ag));
$validators=fn(int $ag,?int $dep=null)=>array_values(array_unique([...array_keys(users_with('stock_exit.validate',$ag)),...dept_supervisors((int)$dep,$ag)]));   // + responsables du département bénéficiaire

/* ---------- Demande : consultation et workflow ---------- */
if($r==='stock_request'){
  $rq=sr_load((int)(post('id')?:get('id')));
  if(!$rq){ http_response_code(404); exit('Demande introuvable'); }
  $rid=(int)$rq['id']; $num=$rq['number']; $st=$rq['status']; $mine=(int)$rq['user_id']===uid();
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=post('action'); $why=post('reason');
    $move=function(string $to,string $set='',array $p=[]) use($rid,$st,$num): bool {
      $ok=q("UPDATE material_requests SET status=?$set WHERE id=? AND status=?",[$to,...$p,$rid,$st])->rowCount()>0;
      if($ok) audit('stock_exit.status',"$num : $st → $to"); else flash('Demande modifiée entre-temps : rechargez la page.');
      return $ok;
    };
    switch($a){
      case 'update': // brouillon : le demandeur corrige l'en-tête et les lignes
        if(!$mine || !can('stock_exit.create')) $deny("stock_exit.update $num");
        if($st!=='Brouillon'){ flash('Seul un brouillon est modifiable.'); break; }
        $h=$head(); $l=$lines();
        if(is_string($h)){ flash($h); break; } if(!$l){ flash('Au moins une ligne valide (article actif et quantité) est obligatoire.'); break; }
        $db->beginTransaction();
        q('UPDATE material_requests SET beneficiary_category=?,beneficiary=?,department_id=?,reason=?,observations=? WHERE id=? AND status=\'Brouillon\'',[...array_values($h),$rid]);
        q('DELETE FROM material_request_items WHERE request_id=?',[$rid]);
        foreach($l as $m=>$n) q('INSERT INTO material_request_items(request_id,material_id,qty) VALUES(?,?,?)',[$rid,$m,$n]);
        $db->commit(); audit('stock_exit.update',"$num"); flash('Brouillon mis à jour.'); break;
      case 'submit':
        if(!$mine) $deny("stock_exit.submit $num");
        if($st!=='Brouillon'){ flash('Demande déjà soumise.'); break; }
        if($move('Demandée')){ notify($validators((int)$rq['agency_id'],(int)$rq['department_id']),"Demande de sortie $num à valider ({$rq['beneficiary']})","stock_request&id=$rid"); flash('Demande soumise pour validation.'); }
        break;
      case 'validate': case 'refuse':
        if(!can('stock_exit.validate') && !dept_supervises((int)$rq['department_id'],(int)$rq['agency_id'])) $deny("stock_exit.validate $num");   // responsable du département bénéficiaire
        if($st!=='Demandée'){ flash('Aucune validation en attente.'); break; }
        if($mine){ audit('stock_exit.validate_refused',"$num : demandeur"); flash('Séparation des tâches : vous ne pouvez pas valider votre propre demande.'); break; }
        if($a==='refuse'){
          if($why===''){ flash('Le motif du refus est obligatoire.'); break; }
          if($move('Refusée',',decided_by=?,decided_at=NOW(),refusal_reason=?',[uid(),mb_substr($why,0,255)])){
            audit('stock_exit.refuse',"$num : $why"); if($rq['production_id']) prod_event((int)$rq['production_id'],'matières',"Demande $num refusée",$why);
            notify([$rq['user_id']],"Demande de sortie $num refusée : $why","stock_request&id=$rid"); flash('Demande refusée.'); }
          break;
        }
        $items=q('SELECT id,qty FROM material_request_items WHERE request_id=?',[$rid])->fetchAll(PDO::FETCH_KEY_PAIR); $auth=[]; $cut=[];
        foreach($items as $iid=>$asked){ $v=$_POST['auth'][$iid]??(string)$asked; $v=is_string($v)&&is_numeric($v=str_replace(',','.',trim($v)))?round((float)$v,2):-1;
          if($v<0||$v>(float)$asked){ flash('Chaque quantité autorisée doit être comprise entre 0 et la quantité demandée.'); break 2; }
          $auth[$iid]=$v; if($v<(float)$asked) $cut[]=$iid; }
        if(!array_filter($auth)){ flash('Aucune quantité autorisée : refusez la demande avec un motif.'); break; }
        $db->beginTransaction();
        foreach($auth as $iid=>$v) q('UPDATE material_request_items SET qty_authorized=? WHERE id=? AND request_id=?',[$v,$iid,$rid]);
        if(!$move('Validée',',validated_by=?,validated_at=NOW()',[uid()])){ $db->rollBack(); break; }
        $db->commit();
        audit('stock_exit.validate',"$num".($cut?' : '.count($cut).' ligne(s) réduite(s)':'').($why!==''?" ($why)":''));
        notify([$rq['user_id'],...$executors((int)$rq['agency_id'])],"Demande de sortie $num validée : sortie à préparer","stock_request&id=$rid"); flash('Demande validée : transmise au magasin.'); break;
      case 'prepare':
        if(!can('stock_exit.execute')) $deny("stock_exit.prepare $num");
        if($st!=='Validée'){ flash('Seule une demande validée peut être préparée.'); break; }
        if($move('En préparation',',prepared_by=?,prepared_at=NOW()',[uid()])) flash('Sortie en préparation.');
        break;
      case 'execute':
        if(!can('stock_exit.execute') && !($rq['production_id'] && can('stock.issue'))) $deny("stock_exit.execute $num");
        try{ [$xid,$no]=sr_execute($rid); flash("Sortie effectuée : bon de sortie $no."); go("stock_exit&id=$xid"); } catch(DomainException $x){ flash($x->getMessage()); }
        break;
      case 'close':
        if(!can('stock_exit.validate') && !can('stock_exit.execute')) $deny("stock_exit.close $num");
        if($st!=='Servie'){ flash('Seule une sortie effectuée peut être clôturée.'); break; }
        if($move('Clôturée',',closed_by=?,closed_at=NOW()',[uid()])) flash('Demande clôturée et archivée.');
        break;
      default: flash('Action inconnue.');
    }
    go("stock_request&id=$rid");
  }
  $items=q('SELECT i.id,i.material_id,i.qty,i.qty_authorized,m.code,m.name,m.unit,m.stock FROM material_request_items i JOIN materials m ON m.id=i.material_id WHERE i.request_id=? ORDER BY i.id',[$rid])->fetchAll();
  view('stock_request',['rq'=>$rq,'items'=>$items,'mine'=>$mine,
    'exits'=>q('SELECT id,number,created_at FROM stock_exits WHERE request_id=? ORDER BY id',[$rid])->fetchAll(),
    'history'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.action LIKE 'stock_exit.%' OR l.action LIKE 'stock.%') AND l.details LIKE ? ORDER BY l.id",[addcslashes($num,'%_').'%'])->fetchAll(),
    'depts'=>active_options('departments'),'materials'=>$mine&&$rq['status']==='Brouillon'?q('SELECT id,code,name,unit,stock FROM materials WHERE active=1 ORDER BY name')->fetchAll():[]]);
  return;
}

/* ---------- Registre : demandes et bons de sortie, nouvelle demande ---------- */
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(post('action')!=='create') go('stock_exits');
  if(!can('stock_exit.create')) $deny('stock_exit.create');
  $h=$head(); $l=$lines();
  if(is_string($h)){ flash($h); go('stock_exits'); }
  if(!$l){ flash('Au moins une ligne valide (article actif et quantité) est obligatoire.'); go('stock_exits'); }
  $submit=post('submit')==='1';
  $db->beginTransaction();
  $no=next_doc_number('DM','material_requests','number');
  q('INSERT INTO material_requests(number,agency_id,user_id,beneficiary_category,beneficiary,department_id,reason,observations,status) VALUES(?,?,?,?,?,?,?,?,?)',
    [$no,$agency,uid(),...array_values($h),$submit?'Demandée':'Brouillon']);
  $rid=(int)$db->lastInsertId();
  foreach($l as $m=>$n) q('INSERT INTO material_request_items(request_id,material_id,qty) VALUES(?,?,?)',[$rid,$m,$n]);
  $db->commit();
  audit('stock_exit.create',"$no → {$h['beneficiary']} ({$h['beneficiary_category']}) : {$h['reason']}".($submit?' [soumise]':' [brouillon]'));
  if($submit) notify($validators($agency,$h['department_id']),"Demande de sortie $no à valider ({$h['beneficiary']})","stock_request&id=$rid");
  flash($submit?"Demande $no soumise pour validation.":"Brouillon $no enregistré : soumettez-le quand il est complet."); go("stock_request&id=$rid");
}
[$w,$p]=$full?in_scope('m.agency_id'):(dept_mine()?[' AND (m.user_id=? OR (1=1'.dept_scope_sql('m')[0].'))',[uid(),...dept_scope_sql('m')[1]]]:[' AND m.user_id=?',[uid()]]);
/* Filtres communs aux deux onglets : recherche, service demandeur, période de création (mêmes raccourcis que la liste des demandes) */
$depts=active_options('departments'); $dep=(int)get('department'); if(!isset($depts[$dep])) $dep=0;
$s=trim(get('q')); $like='%'.addcslashes($s,'%_\\').'%';
$day=fn(string $k)=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$d=get($k),$g)&&checkdate((int)$g[2],(int)$g[3],(int)$g[1])?$d:'';   // date réelle seulement (pas de 31 février)
$from=$day('from'); $to=$day('to');
if(isset($_GET['period']) && get('period')!=='custom'){ [$from,$to]=request_periods()[get('period')]??['','']; }
if($from && $to && $from>$to) [$from,$to]=[$to,$from];
$tab=$full && get('tab')==='bons'?'bons':'demandes';
$st=get('status'); if(!isset(SR_LABELS[$st]) && !in_array($st,['archives','all'],true)) $st='';
$period=fn(string $col)=>[($from?" AND $col>=?":'').($to?" AND $col<?+INTERVAL 1 DAY":''),array_values(array_filter([$from,$to]))];

/* Demandes de sortie : compteurs par statut (filtres hors statut), puis liste du statut choisi */
$fw=''; $fp=[];
if($s!==''){ $fw.=' AND (m.number LIKE ? OR m.beneficiary LIKE ? OR m.reason LIKE ? OR p.number LIKE ? OR EXISTS(SELECT 1 FROM stock_exits e WHERE e.request_id=m.id AND e.number LIKE ?))'; array_push($fp,$like,$like,$like,$like,$like); }   // N° de bon BS aussi
if($dep){ $fw.=' AND m.department_id=?'; $fp[]=$dep; }
[$pw,$pp]=$period('m.created_at'); $fw.=$pw; array_push($fp,...$pp);
$counts=q("SELECT m.status,COUNT(*) FROM material_requests m LEFT JOIN productions p ON p.id=m.production_id WHERE 1=1$w$fw GROUP BY m.status",[...$p,...$fp])->fetchAll(PDO::FETCH_KEY_PAIR);
$sw=isset(SR_LABELS[$st])?' AND m.status=?':($st==='archives'?" AND m.status IN('Clôturée','Refusée')":($st==='all'?'':" AND m.status NOT IN('Clôturée','Refusée')"));
$sp=isset(SR_LABELS[$st])?[$st]:[];
$selReq="SELECT m.*,p.number pnum,u.name requester,d.name dept,(SELECT GROUP_CONCAT(CONCAT(x.code,' ',COALESCE(i.qty_authorized,i.qty)+0,' ',x.unit) SEPARATOR ', ') FROM material_request_items i JOIN materials x ON x.id=i.material_id WHERE i.request_id=m.id) items,
   (SELECT MAX(id) FROM stock_exits WHERE request_id=m.id) xid,(SELECT number FROM stock_exits WHERE request_id=m.id ORDER BY id DESC LIMIT 1) xnum
  FROM material_requests m LEFT JOIN productions p ON p.id=m.production_id JOIN users u ON u.id=m.user_id LEFT JOIN departments d ON d.id=m.department_id WHERE 1=1$w$fw$sw ORDER BY m.status='Demandée' DESC,m.status='Validée' DESC,m.status='En préparation' DESC,m.id DESC";

/* Bons de sortie émis (magasin et responsables) : mêmes filtres, service lu sur la demande d'origine */
$nExits=0; $selX='';
if($full){
  [$xw,$xp]=in_scope('u.agency_id');
  if($s!==''){ $b=has_prod_fiche(); $xw.=' AND (x.number LIKE ?'.($b?' OR x.beneficiary LIKE ?':'').' OR p.number LIKE ? OR x.justification LIKE ? OR r.number LIKE ?)'; array_push($xp,...array_fill(0,$b?5:4,$like)); }   // N° de demande DM aussi
  if($dep){ $xw.=' AND r.department_id=?'; $xp[]=$dep; }
  [$pw,$pp]=$period('x.created_at'); $xw.=$pw; array_push($xp,...$pp);
  $fromX="FROM stock_exits x LEFT JOIN productions p ON p.id=x.production_id JOIN users u ON u.id=x.user_id LEFT JOIN material_requests r ON r.id=x.request_id LEFT JOIN departments d ON d.id=r.department_id WHERE 1=1$xw";
  $nExits=(int)q("SELECT COUNT(*) $fromX",$xp)->fetchColumn();
  $selX="SELECT x.*,p.number pnum,u.name issuer,d.name dept,r.number rnum,(SELECT GROUP_CONCAT(CONCAT(m.code,' ',-s.qty+0,' ',m.unit) SEPARATOR ', ') FROM stock_movements s JOIN materials m ON m.id=s.material_id WHERE s.exit_id=x.id) items
    $fromX ORDER BY x.id DESC";
}
$perTxt=$from||$to?' – créé(e)s '.($from?'du '.date('d/m/Y',strtotime($from)).' ':'').($to?'au '.date('d/m/Y',strtotime($to)):'jusqu’à aujourd’hui'):'';

if(get('format')==='csv'){
  if(!$full){ audit('access.denied','stock_exits.export'); http_response_code(403); exit('Accès refusé'); }
  $d=fn(string $v)=>date('d/m/Y H:i',strtotime($v));
  if($tab==='bons'){
    $all=q("$selX LIMIT 5000",$xp)->fetchAll(); audit('stock_exit.export',count($all).' bon(s) de sortie'.$perTxt);
    export_csv('Bons de sortie émis – '.date('d/m/Y'),[['title'=>'Bons de sortie'.$perTxt,'head'=>['N°','Date','Catégorie','Doit','Service','Demande','Production','Articles','Motif','Délivré par'],
      'rows'=>array_map(fn($x)=>[$x['number'],$d($x['created_at']),$x['beneficiary_category']??'',$x['beneficiary']??'',$x['dept']??'',$x['rnum']??'',$x['pnum']??'',$x['items']??'',$x['justification'],$x['issuer']],$all)]],'bons-sortie-'.date('Y-m-d'));
  }
  $all=q("$selReq LIMIT 5000",[...$p,...$fp,...$sp])->fetchAll(); audit('stock_exit.export',count($all).' demande(s) de sortie'.$perTxt);
  export_csv('Demandes de sortie – '.date('d/m/Y'),[['title'=>'Demandes de sortie'.$perTxt,'head'=>['N°','Date','Demandeur','Catégorie','Bénéficiaire','Service','Production','Articles','Motif','Statut','Bon de sortie'],
    'rows'=>array_map(fn($x)=>[$x['number'],$d($x['created_at']),$x['requester'],$x['beneficiary_category']??'',$x['beneficiary']??'',$x['dept']??'',$x['pnum']??'',$x['items']??'',$x['reason'],sr_label($x['status']),$x['xnum']??''],$all)]],'demandes-sortie-'.date('Y-m-d'));
}
$requests=$tab==='demandes'?q("$selReq LIMIT 201",[...$p,...$fp,...$sp])->fetchAll():[];
$exits=$tab==='bons'?q("$selX LIMIT 201",$xp)->fetchAll():[];
$stockPerms=['stock.view','stock.manage','stock.issue','stock.request','stock.receive','stock.adjust','stock.adjust_approve'];
view('stock_exits',['requests'=>$requests,'rows'=>$exits,'full'=>$full,'canCreate'=>can('stock_exit.create'),'counts'=>$counts,'nExits'=>$nExits,
  'tab'=>$tab,'st'=>$st,'s'=>$s,'dep'=>$dep,'from'=>$from,'to'=>$to,
  'nav'=>has_stock_v2()&&array_filter($stockPerms,'can')?stock_nav():[],
  'materials'=>can('stock_exit.create')?q('SELECT id,code,name,unit,stock FROM materials WHERE active=1 ORDER BY name')->fetchAll():[],'depts'=>$depts]);
