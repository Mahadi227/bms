<?php
/* Espace stock / magasinier (020) : tableau de bord, catalogue, fiche article, mouvements, réceptions (BR), ajustements (AJ),
   inventaires (INV), rapports, paramètres (catégories, unités, fournisseurs).
   Règles : aucune sortie sans demande validée (stock_requests.php) ; toute variation passe par stock_move() en transaction ;
   toute correction (ajustement, écart d'inventaire) a un motif et est approuvée par un autre utilisateur habilité. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };
if(!module_on('production')||!has_production()){ audit('access.denied',"$r [module production]"); http_response_code(403); exit('Accès refusé'); }
need('stock.view','stock.manage','stock.issue','stock.request','stock.receive','stock.adjust','stock.adjust_approve');
if(!has_stock_v2()) schema_pending('020');
$cats=active_options('material_categories');
$units=q('SELECT name FROM stock_units WHERE active=1 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
$isPost=$_SERVER['REQUEST_METHOD']==='POST'; $a=post('action');
$date=fn(string $v)=>preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)&&strtotime($v)?$v:'';
$matOpts=fn()=>q('SELECT id,code,name,unit,stock,avg_cost FROM materials WHERE active=1 ORDER BY code')->fetchAll();

/* ---------- Tableau de bord du stock (et traitement des demandes de matières liées à la production) ---------- */
if($r==='stock'){
  if($isPost){
    if($a==='direct_exit'){   // supprimée (020) : aucune sortie sans autorisation
      audit('stock.exit_direct_refused',mb_substr(post('beneficiary').' : '.post('reason'),0,200));
      flash('La sortie directe n’existe plus : toute sortie passe par une demande validée par un autre responsable habilité.'); go('stock_exits&new=1');
    }
    if($a==='issue' || $a==='refuse'){
      need('stock.issue','stock_exit.execute');
      [$w,$p]=in_scope('p.agency_id');
      $rq=q("SELECT m.*,p.number pnum,p.status pst FROM material_requests m JOIN productions p ON p.id=m.production_id WHERE m.id=?$w",[(int)post('id'),...$p])->fetch();
      if(!$rq||$rq['status']!=='Demandée') flash('Demande introuvable ou déjà traitée.');
      elseif($a==='refuse'){
        if(post('reason')==='') flash('Le motif du refus est obligatoire.');
        else { q("UPDATE material_requests SET status='Refusée',decided_by=?,decided_at=NOW(),refusal_reason=? WHERE id=? AND status='Demandée'",[uid(),mb_substr(post('reason'),0,255),$rq['id']]);
          prod_event((int)$rq['production_id'],'matières',"Demande {$rq['number']} refusée",post('reason')); audit('stock.request_refuse',"{$rq['number']} : ".post('reason'));
          notify([$rq['user_id']],"Demande de matières {$rq['number']} refusée : ".post('reason'),"production&id={$rq['production_id']}"); flash('Demande refusée.'); }
      } elseif(in_array($rq['pst'],PROD_CLOSED,true)) flash('Le bon de production est clos : sortie impossible.');
      else { try{ [$xid,$no]=sr_execute((int)$rq['id']); flash("Bon de sortie $no généré."); go("stock_exit&id=$xid"); } catch(DomainException $x){ flash($x->getMessage()); } }
      go('stock');
    }
    flash('Action inconnue.'); go('stock');
  }
  $uid=uid(); $sr=has_stock_requests(); [$w,$p]=in_scope('p.agency_id');
  $k=q('SELECT COUNT(*) n,COALESCE(SUM(stock*avg_cost),0) value,SUM(stock<=0) out_,SUM(stock>0 AND min_stock>0 AND stock<=min_stock) low FROM materials WHERE active=1')->fetch();
  $todo=array_filter([
    [$sr&&can('stock_exit.validate'),'Demandes de sortie à valider',fn()=>(int)q("SELECT COUNT(*) FROM material_requests WHERE status='Demandée' AND production_id IS NULL AND user_id<>?",[$uid])->fetchColumn(),'stock_exits'],
    [can('stock_exit.execute')||can('stock.issue'),'Sorties autorisées à exécuter',fn()=>(int)q("SELECT COUNT(*) FROM material_requests WHERE status IN('Validée','En préparation') OR (status='Demandée' AND production_id IS NOT NULL)")->fetchColumn(),'stock_exits'],
    [can('stock.receive'),'Réceptions en brouillon',fn()=>(int)q("SELECT COUNT(*) FROM stock_receipts WHERE status='Brouillon'")->fetchColumn(),'stock_receipts'],
    [can('stock.adjust_approve'),'Ajustements à approuver',fn()=>(int)q("SELECT COUNT(*) FROM stock_adjustments WHERE status='Proposé' AND proposed_by<>?",[$uid])->fetchColumn(),'stock_adjustments'],
    [can('stock.adjust_approve'),'Inventaires à valider',fn()=>(int)q("SELECT COUNT(*) FROM inventories WHERE status='Soumis' AND created_by<>? AND COALESCE(submitted_by,0)<>?",[$uid,$uid])->fetchColumn(),'inventories'],
    [can('stock.adjust'),'Inventaires en cours de comptage',fn()=>(int)q("SELECT COUNT(*) FROM inventories WHERE status IN('En cours','Refusé')")->fetchColumn(),'inventories']],fn($x)=>$x[0]);
  view('stock',['nav'=>stock_nav(),'k'=>$k,'todo'=>array_map(fn($x)=>[$x[1],($x[2])(),$x[3]],$todo),'alerts'=>stock_alerts(15),
    'issue'=>can('stock.issue')||can('stock_exit.execute'),
    'requests'=>q("SELECT m.*,p.number pnum,p.id pid,u.name requester,(SELECT GROUP_CONCAT(CONCAT(x.code,' ',i.qty+0,' ',x.unit) SEPARATOR ', ') FROM material_request_items i JOIN materials x ON x.id=i.material_id WHERE i.request_id=m.id) items
      FROM material_requests m JOIN productions p ON p.id=m.production_id JOIN users u ON u.id=m.user_id WHERE m.status='Demandée'$w ORDER BY m.id LIMIT 50",$p)->fetchAll(),
    'exits'=>q("SELECT x.*,p.number pnum FROM stock_exits x LEFT JOIN productions p ON p.id=x.production_id ORDER BY x.id DESC LIMIT 10")->fetchAll(),
    'moves'=>q('SELECT s.*,m.code,m.name mname,m.unit,u.name FROM stock_movements s JOIN materials m ON m.id=s.material_id JOIN users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 15')->fetchAll()]);
  return;
}

/* ---------- Catalogue des articles (produits et matières premières) ---------- */
if($r==='materials' || $r==='material'){
  $head=function() use($cats,$units): array|string {
    $cat=(int)post('category_id')?:null; if($cat && !isset($cats[$cat])) return 'Catégorie inconnue ou désactivée.';
    $kind=post('kind')?:'Matière première'; if(!in_array($kind,MAT_KINDS,true)) return 'Type d’article inconnu.';
    $unit=post('unit')?:'u'; if(!in_array($unit,$units,true)) return 'Unité inconnue : ajoutez-la d’abord dans les paramètres du stock.';
    $min=post('min_stock')===''?0.0:stock_qty(post('min_stock')); if($min===null||$min<0) return 'Le seuil minimum doit être un nombre positif ou nul.';
    if(post('name')==='') return 'La désignation est obligatoire.';
    return ['name'=>mb_substr(post('name'),0,120),'category_id'=>$cat,'kind'=>$kind,'unit'=>$unit,'min_stock'=>$min];
  };
  if($r==='materials'){
    if($isPost){
      if($a!=='material') go('materials');
      if(!can('stock.manage')) $deny('stock.manage material');
      $code=mb_strtoupper(post('code')); $h=$head();
      if(!preg_match('/^[A-Z0-9_-]{2,20}$/',$code)) flash('Code (2 à 20 caractères : lettres, chiffres, - ou _) obligatoire.');
      elseif(is_string($h)) flash($h);
      elseif(q('SELECT 1 FROM materials WHERE code=?',[$code])->fetchColumn()) flash('Ce code existe déjà.');
      else { q('INSERT INTO materials(code,name,category_id,kind,unit,min_stock) VALUES(?,?,?,?,?,?)',[$code,$h['name'],$h['category_id'],$h['kind'],$h['unit'],$h['min_stock']]);
        $id=(int)$db->lastInsertId(); audit('stock.material',"$code {$h['name']}"); flash('Article créé. Son stock entre uniquement par une réception.'); go("material&id=$id"); }
      go('materials');
    }
    $w=''; $p=[];
    if(get('q')!==''){ $w.=' AND (m.code LIKE ? OR m.name LIKE ?)'; array_push($p,'%'.get('q').'%','%'.get('q').'%'); }
    if((int)get('category')){ $w.=' AND m.category_id=?'; $p[]=(int)get('category'); }
    if(in_array(get('kind'),MAT_KINDS,true)){ $w.=' AND m.kind=?'; $p[]=get('kind'); }
    $state=get('state');
    $w.=match($state){ 'alerte'=>' AND m.active=1 AND (m.stock<=0 OR (m.min_stock>0 AND m.stock<=m.min_stock))','rupture'=>' AND m.active=1 AND m.stock<=0','inactif'=>' AND m.active=0','tous'=>'',default=>' AND m.active=1' };
    view('materials',['nav'=>stock_nav(),'cats'=>$cats,'units'=>$units,'canManage'=>can('stock.manage'),
      'rows'=>q("SELECT m.*,c.name category,m.stock*m.avg_cost value FROM materials m LEFT JOIN material_categories c ON c.id=m.category_id WHERE 1=1$w ORDER BY m.code LIMIT 500",$p)->fetchAll()]);
    return;
  }
  $m=q('SELECT m.*,c.name category FROM materials m LEFT JOIN material_categories c ON c.id=m.category_id WHERE m.id=?',[(int)(post('id')?:get('id'))])->fetch();
  if(!$m){ http_response_code(404); exit('Article introuvable'); }
  $id=(int)$m['id'];
  if($isPost){
    if(!can('stock.manage')) $deny("stock.manage material #$id");
    if($a==='update'){
      $h=$head(); $moved=(bool)q('SELECT 1 FROM stock_movements WHERE material_id=? LIMIT 1',[$id])->fetchColumn();
      if(is_string($h)) flash($h);
      elseif($moved && $h['unit']!==$m['unit']) flash('L’unité ne peut plus changer : des mouvements existent dans l’ancienne unité.');
      else { q('UPDATE materials SET name=?,category_id=?,kind=?,unit=?,min_stock=? WHERE id=?',[$h['name'],$h['category_id'],$h['kind'],$h['unit'],$h['min_stock'],$id]);
        audit('stock.material_update',"{$m['code']} seuil ".stock_fmt($h['min_stock'])); flash('Article mis à jour.'); }
    } elseif($a==='toggle'){
      q('UPDATE materials SET active=1-active WHERE id=?',[$id]); audit('stock.material_toggle',"{$m['code']} ".($m['active']?'désactivé':'réactivé')); flash($m['active']?'Article désactivé : il ne peut plus être demandé ni reçu.':'Article réactivé.');
    }
    go("material&id=$id");
  }
  view('material',['nav'=>stock_nav(),'m'=>$m,'cats'=>$cats,'units'=>$units,'canManage'=>can('stock.manage'),
    'moves'=>q('SELECT s.*,u.name,r.number rnum,x.number xnum,j.number jnum,i.number inum FROM stock_movements s JOIN users u ON u.id=s.user_id LEFT JOIN stock_receipts r ON r.id=s.receipt_id
      LEFT JOIN stock_exits x ON x.id=s.exit_id LEFT JOIN stock_adjustments j ON j.id=s.adjustment_id LEFT JOIN inventories i ON i.id=s.inventory_id WHERE s.material_id=? ORDER BY s.id DESC LIMIT 300',[$id])->fetchAll(),
    'lots'=>q("SELECT ri.lot_number,ri.expiry_date,ri.qty,ri.unit_cost,r.number,r.received_on,s.name supplier FROM stock_receipt_items ri JOIN stock_receipts r ON r.id=ri.receipt_id LEFT JOIN suppliers s ON s.id=r.supplier_id
      WHERE ri.material_id=? AND r.status='Validée' ORDER BY r.received_on DESC,ri.id DESC LIMIT 50",[$id])->fetchAll()]);
  return;
}

/* ---------- Historique des mouvements (filtres, export PDF) ---------- */
if($r==='stock_moves'){
  $w=''; $p=[]; $from=$date(get('from')); $to=$date(get('to'));
  if((int)get('material')){ $w.=' AND s.material_id=?'; $p[]=(int)get('material'); }
  if(isset(MOVE_KINDS[get('kind')])){ $w.=' AND s.kind=?'; $p[]=get('kind'); }
  if($from){ $w.=' AND s.created_at>=?'; $p[]=$from; } if($to){ $w.=' AND s.created_at<?'; $p[]=date('Y-m-d',strtotime("$to +1 day")); }
  if((int)get('user')){ $w.=' AND s.user_id=?'; $p[]=(int)get('user'); }
  if(get('q')!==''){ $w.=' AND (s.reason LIKE ? OR s.lot_number LIKE ?)'; array_push($p,'%'.get('q').'%','%'.get('q').'%'); }
  $rows=q("SELECT s.*,m.code,m.name mname,m.unit,u.name FROM stock_movements s JOIN materials m ON m.id=s.material_id JOIN users u ON u.id=s.user_id WHERE 1=1$w ORDER BY s.id DESC LIMIT 1000",$p)->fetchAll();
  if(get('format')==='pdf'){
    audit('stock.moves_pdf',count($rows).' mouvements');
    export_pdf('Mouvements de stock',[['title'=>'Mouvements'.($from||$to?" du $from au $to":''),'head'=>['Date','Article','Type','Quantité','Solde','Coût unitaire','Motif','Par'],'money'=>[5],
      'rows'=>array_map(fn($x)=>[substr($x['created_at'],0,16),$x['code'],MOVE_KINDS[$x['kind']]??$x['kind'],stock_fmt($x['qty']).' '.$x['unit'],$x['balance_after']===null?'—':stock_fmt($x['balance_after']),(int)round((float)$x['unit_cost']),$x['reason'],$x['name']],$rows)]],'mouvements-stock',get('dl')!=='1');
  }
  view('stock_moves',['nav'=>stock_nav(),'rows'=>$rows,'mats'=>q('SELECT id,code,name FROM materials ORDER BY code')->fetchAll(),
    'users'=>q('SELECT DISTINCT u.id,u.name FROM stock_movements s JOIN users u ON u.id=s.user_id ORDER BY u.name')->fetchAll()]);
  return;
}

/* ---------- Réceptions et entrées de stock (bons de réception BR) ---------- */
if($r==='stock_receipts' || $r==='stock_receipt'){
  $canRec=can('stock.receive');
  if($r==='stock_receipts'){
    if($isPost){
      if($a!=='create') go('stock_receipts');
      if(!$canRec) $deny('stock.receive create');
      $src=post('source'); $sup=(int)post('supplier_id')?:null; $on=$date(post('received_on'))?:date('Y-m-d');
      $lines=[]; $err='';
      foreach((array)($_POST['material_id']??[]) as $i=>$mid){ $mid=(int)$mid; $qv=stock_qty($_POST['qty'][$i]??''); $cv=trim((string)($_POST['unit_cost'][$i]??''));
        if(!$mid && ($qv===null||$qv==0.0)) continue;
        $cost=$cv===''?null:stock_qty($cv);
        if(!$mid||$qv===null||$qv<=0){ $err='Chaque ligne doit avoir un article et une quantité positive.'; break; }
        if($cv!=='' && ($cost===null||$cost<0)){ $err='Coût unitaire invalide.'; break; }
        if($src==='Fournisseur' && ($cost===null||$cost<=0)){ $err='Réception fournisseur : le coût d’acquisition unitaire est obligatoire sur chaque ligne.'; break; }
        $exp=$date((string)($_POST['expiry'][$i]??''));
        $lines[]=[$mid,$qv,$cost,mb_substr(trim((string)($_POST['lot'][$i]??'')),0,40)?:null,$exp?:null]; }
      if(!$err && !in_array($src,RCPT_SOURCES,true)) $err='Origine de l’entrée inconnue.';
      if(!$err && $src==='Fournisseur' && (!$sup || !q('SELECT 1 FROM suppliers WHERE id=? AND active=1',[$sup])->fetchColumn())) $err='Choisissez le fournisseur (ajoutez-le dans les paramètres du stock s’il n’existe pas).';
      if(!$err && $src!=='Fournisseur' && post('notes')==='') $err='Une entrée hors fournisseur exige un motif.';
      if(!$err && $on>date('Y-m-d')) $err='La date de réception ne peut pas être dans le futur.';
      if(!$err && !$lines) $err='Ajoutez au moins une ligne.';
      if(!$err){ $ids=array_unique(array_column($lines,0)); if((int)q('SELECT COUNT(*) FROM materials WHERE active=1 AND id IN('.qmarks($ids).')',$ids)->fetchColumn()!==count($ids)) $err='Article introuvable ou désactivé.'; }
      if($err){ flash($err); go('stock_receipts&new=1'); }
      $db->beginTransaction();
      $no=next_doc_number('BR','stock_receipts','number');
      q('INSERT INTO stock_receipts(number,source,supplier_id,supplier_ref,received_on,notes,created_by) VALUES(?,?,?,?,?,?,?)',[$no,$src,$src==='Fournisseur'?$sup:null,mb_substr(post('supplier_ref'),0,60)?:null,$on,mb_substr(post('notes'),0,255)?:null,uid()]);
      $rid=(int)$db->lastInsertId();
      foreach($lines as [$mid,$qv,$cost,$lot,$exp]) q('INSERT INTO stock_receipt_items(receipt_id,material_id,qty,unit_cost,lot_number,expiry_date) VALUES(?,?,?,?,?,?)',[$rid,$mid,$qv,$cost??0,$lot,$exp]);
      $db->commit();
      audit('stock.receipt_create',"$no $src ".count($lines).' ligne(s)');
      flash("Réception $no enregistrée en brouillon : vérifiez-la puis validez-la pour faire entrer le stock."); go("stock_receipt&id=$rid");
    }
    $w=''; $p=[];
    if(in_array(get('status'),['Brouillon','Validée','Annulée'],true)){ $w.=' AND r.status=?'; $p[]=get('status'); }
    if((int)get('supplier')){ $w.=' AND r.supplier_id=?'; $p[]=(int)get('supplier'); }
    if(get('q')!==''){ $w.=' AND (r.number LIKE ? OR r.supplier_ref LIKE ?)'; array_push($p,'%'.get('q').'%','%'.get('q').'%'); }
    view('stock_receipts',['nav'=>stock_nav(),'canRec'=>$canRec,'mats'=>$matOpts(),'sups'=>active_options('suppliers'),
      'rows'=>q("SELECT r.*,s.name supplier,u.name creator,(SELECT COUNT(*) FROM stock_receipt_items i WHERE i.receipt_id=r.id) n,(SELECT SUM(i.qty*i.unit_cost) FROM stock_receipt_items i WHERE i.receipt_id=r.id) value
        FROM stock_receipts r LEFT JOIN suppliers s ON s.id=r.supplier_id JOIN users u ON u.id=r.created_by WHERE 1=1$w ORDER BY r.status='Brouillon' DESC,r.id DESC LIMIT 300",$p)->fetchAll()]);
    return;
  }
  $rc=q('SELECT r.*,s.name supplier,s.phone sphone,u.name creator,v.name validator,c.name canceller FROM stock_receipts r LEFT JOIN suppliers s ON s.id=r.supplier_id JOIN users u ON u.id=r.created_by
    LEFT JOIN users v ON v.id=r.validated_by LEFT JOIN users c ON c.id=r.cancelled_by WHERE r.id=?',[(int)(post('id')?:get('id'))])->fetch();
  if(!$rc){ http_response_code(404); exit('Réception introuvable'); }
  $rid=(int)$rc['id']; $no=$rc['number'];
  if($isPost){
    if(!$canRec) $deny("stock.receive $no");
    if($a==='validate'){
      $db->beginTransaction();
      try{
        if(q('SELECT status FROM stock_receipts WHERE id=? FOR UPDATE',[$rid])->fetchColumn()!=='Brouillon') throw new DomainException('Réception déjà validée ou annulée.');
        $items=q('SELECT i.*,m.code,m.active FROM stock_receipt_items i JOIN materials m ON m.id=i.material_id WHERE i.receipt_id=? ORDER BY i.material_id,i.id',[$rid])->fetchAll();
        foreach($items as $i){ if(!$i['active']) throw new DomainException("Article {$i['code']} désactivé : réception impossible.");
          $cost=(float)$i['unit_cost']>0||$rc['source']==='Fournisseur'?(float)$i['unit_cost']:null;   // hors fournisseur sans coût : CMP inchangé
          stock_move((int)$i['material_id'],'entrée',(float)$i['qty'],"$no ".($rc['supplier']?:$rc['source']).($rc['supplier_ref']?" ({$rc['supplier_ref']})":'').($rc['notes']?" : {$rc['notes']}":''),
            ['receipt_id'=>$rid,'lot_number'=>$i['lot_number'],'expiry_date'=>$i['expiry_date']],$cost); }
        q("UPDATE stock_receipts SET status='Validée',validated_by=?,validated_at=NOW() WHERE id=? AND status='Brouillon'",[uid(),$rid]);
        $db->commit();
      } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); go("stock_receipt&id=$rid"); }
      audit('stock.receipt_validate',"$no ".count($items).' ligne(s)');
      /* Demandes à servir (même périmètre que « Sorties autorisées à exécuter » du tableau de bord) : prévenir ceux qui exécutent les sorties. */
      if(q("SELECT 1 FROM material_requests WHERE status IN('Validée','En préparation') OR (status='Demandée' AND production_id IS NOT NULL) LIMIT 1")->fetchColumn())
        notify([...notify_perm('stock.issue'),...notify_perm('stock_exit.execute')],"Réception $no validée : stock mis à jour, demandes en attente à servir",has_stock_requests()?'stock_exits':'stock');
      flash("Réception $no validée : stock et coût moyen mis à jour.");
    } elseif($a==='cancel'){
      $why=mb_substr(post('reason'),0,255);
      if($why==='') flash('Le motif d’annulation est obligatoire.');
      elseif(q("UPDATE stock_receipts SET status='Annulée',cancelled_by=?,cancelled_at=NOW(),cancel_reason=? WHERE id=? AND status='Brouillon'",[uid(),$why,$rid])->rowCount()){ audit('stock.receipt_cancel',"$no : $why");
        notify([(int)$rc['created_by']],"Réception $no annulée : ".mb_substr($why,0,150),"stock_receipt&id=$rid"); flash('Réception annulée (aucun mouvement de stock).'); }
      else flash('Seule une réception en brouillon peut être annulée.');
    }
    go("stock_receipt&id=$rid");
  }
  $items=q('SELECT i.*,m.code,m.name,m.unit FROM stock_receipt_items i JOIN materials m ON m.id=i.material_id WHERE i.receipt_id=? ORDER BY i.id',[$rid])->fetchAll();
  if(get('format')==='print') audit('stock.receipt_print',$no);
  view('stock_receipt',['nav'=>stock_nav(),'rc'=>$rc,'items'=>$items,'canRec'=>$canRec,'print'=>get('format')==='print']);
  return;
}

/* ---------- Ajustements de stock : proposés avec motif, approuvés par un autre utilisateur habilité ---------- */
if($r==='stock_adjustments'){
  $canAdj=can('stock.adjust'); $canApp=can('stock.adjust_approve');
  if(!$canAdj && !$canApp && !can('stock.view')) $deny('stock.adjust');
  if($isPost){
    if($a==='propose'){
      if(!$canAdj) $deny('stock.adjust propose');
      $m=q('SELECT * FROM materials WHERE id=? AND active=1',[(int)post('material_id')])->fetch(); $cnt=stock_qty(post('qty_counted')); $why=mb_substr(post('reason'),0,255);
      if(!$m||$cnt===null||$cnt<0||$why==='') flash('Article, stock réellement constaté (positif ou nul) et motif sont obligatoires.');
      elseif(round($cnt-(float)$m['stock'],2)==0.0) flash('Aucun écart avec le stock enregistré : rien à ajuster.');
      elseif(q("SELECT 1 FROM stock_adjustments WHERE material_id=? AND status='Proposé'",[$m['id']])->fetchColumn()) flash('Un ajustement est déjà en attente d’approbation pour cet article.');
      else {
        $db->beginTransaction(); $no=next_doc_number('AJ','stock_adjustments','number'); $d=round($cnt-(float)$m['stock'],2);
        q('INSERT INTO stock_adjustments(number,material_id,qty_system,qty_counted,delta,reason,proposed_by) VALUES(?,?,?,?,?,?,?)',[$no,$m['id'],$m['stock'],$cnt,$d,$why,uid()]);
        $db->commit();
        audit('stock.adjust_propose',"$no {$m['code']} ".($d>0?'+':'').stock_fmt($d)." {$m['unit']} : $why");
        notify(array_keys(users_with('stock.adjust_approve')),"Ajustement $no à approuver : {$m['code']} ".($d>0?'+':'').stock_fmt($d)." {$m['unit']}",'stock_adjustments');
        flash("Ajustement $no proposé : le stock ne changera qu’après approbation par un autre responsable.");
      }
    } elseif($a==='approve' || $a==='refuse'){
      if(!$canApp) $deny("stock.adjust_approve $a");
      $j=q('SELECT j.*,m.code,m.unit FROM stock_adjustments j JOIN materials m ON m.id=j.material_id WHERE j.id=?',[(int)post('id')])->fetch(); $note=mb_substr(post('note'),0,255);
      if(!$j||$j['status']!=='Proposé') flash('Ajustement introuvable ou déjà traité.');
      elseif((int)$j['proposed_by']===uid()){ audit('stock.adjust_refused',"{$j['number']} : auteur"); flash('Séparation des tâches : vous ne pouvez pas approuver votre propre ajustement.'); }
      elseif($a==='refuse'){
        if($note==='') flash('Le motif du refus est obligatoire.');
        elseif(q("UPDATE stock_adjustments SET status='Refusé',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Proposé'",[uid(),$note,$j['id']])->rowCount()){
          audit('stock.adjust_reject',"{$j['number']} : $note"); notify([$j['proposed_by']],"Ajustement {$j['number']} refusé : $note",'stock_adjustments'); flash('Ajustement refusé.'); }
      } else {
        $db->beginTransaction();
        try{
          if(!q("UPDATE stock_adjustments SET status='Approuvé',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Proposé'",[uid(),$note?:null,$j['id']])->rowCount()) throw new DomainException('Ajustement déjà traité.');
          stock_move((int)$j['material_id'],'ajustement',(float)$j['delta'],"{$j['number']} : {$j['reason']}",['adjustment_id'=>$j['id']]);
          $db->commit();
          audit('stock.adjust',"{$j['number']} {$j['code']} ".((float)$j['delta']>0?'+':'').stock_fmt($j['delta'])." {$j['unit']} : {$j['reason']}");
          notify([$j['proposed_by']],"Ajustement {$j['number']} approuvé",'stock_adjustments'); flash("Ajustement {$j['number']} approuvé et appliqué au stock.");
        } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
      }
    }
    go('stock_adjustments');
  }
  $w=''; $p=[]; if(isset(ADJ_LABELS[get('status')])){ $w=' AND j.status=?'; $p[]=get('status'); }
  view('stock_adjustments',['nav'=>stock_nav(),'canAdj'=>$canAdj,'canApp'=>$canApp,'mats'=>$matOpts(),
    'rows'=>q("SELECT j.*,m.code,m.name mname,m.unit,m.stock cur,pu.name proposer,du.name decider FROM stock_adjustments j JOIN materials m ON m.id=j.material_id JOIN users pu ON pu.id=j.proposed_by LEFT JOIN users du ON du.id=j.decided_by
      WHERE 1=1$w ORDER BY j.status='Proposé' DESC,j.id DESC LIMIT 300",$p)->fetchAll()]);
  return;
}

/* ---------- Inventaires : ouverture (photo du stock théorique), comptage, soumission, validation par un autre responsable ---------- */
if($r==='inventories' || $r==='inventory'){
  $canAdj=can('stock.adjust'); $canApp=can('stock.adjust_approve');
  if($r==='inventories'){
    if($isPost){
      if($a!=='open') go('inventories');
      if(!$canAdj) $deny('stock.adjust inventory');
      $cat=(int)post('category_id')?:null;
      if($cat && !isset($cats[$cat])) flash('Catégorie inconnue.');
      elseif(q("SELECT 1 FROM inventories WHERE status IN('En cours','Soumis','Refusé')")->fetchColumn()) flash('Un inventaire est déjà ouvert : terminez-le avant d’en ouvrir un autre.');
      else {
        $db->beginTransaction();
        $mats=q('SELECT id,stock FROM materials WHERE active=1'.($cat?' AND category_id=?':'').' ORDER BY code FOR UPDATE',$cat?[$cat]:[])->fetchAll();
        if(!$mats){ $db->rollBack(); flash('Aucun article actif à inventorier.'); go('inventories'); }
        $no=next_doc_number('INV','inventories','number');
        q('INSERT INTO inventories(number,category_id,notes,created_by) VALUES(?,?,?,?)',[$no,$cat,mb_substr(post('notes'),0,255)?:null,uid()]); $iid=(int)$db->lastInsertId();
        foreach($mats as $x) q('INSERT INTO inventory_lines(inventory_id,material_id,qty_system) VALUES(?,?,?)',[$iid,$x['id'],$x['stock']]);
        $db->commit(); audit('stock.inventory_open',"$no ".count($mats).' article(s)'.($cat?' '.$cats[$cat]:'')); flash("Inventaire $no ouvert : saisissez les quantités comptées."); go("inventory&id=$iid");
      }
      go('inventories');
    }
    view('inventories',['nav'=>stock_nav(),'canAdj'=>$canAdj,'cats'=>$cats,
      'rows'=>q("SELECT i.*,c.name category,u.name creator,d.name decider,(SELECT COUNT(*) FROM inventory_lines l WHERE l.inventory_id=i.id) n,
        (SELECT COUNT(*) FROM inventory_lines l WHERE l.inventory_id=i.id AND l.qty_counted IS NOT NULL AND l.qty_counted<>l.qty_system) gaps
        FROM inventories i LEFT JOIN material_categories c ON c.id=i.category_id JOIN users u ON u.id=i.created_by LEFT JOIN users d ON d.id=i.decided_by ORDER BY i.id DESC LIMIT 100")->fetchAll()]);
    return;
  }
  $inv=q('SELECT i.*,c.name category,u.name creator,s.name submitter,d.name decider FROM inventories i LEFT JOIN material_categories c ON c.id=i.category_id JOIN users u ON u.id=i.created_by
    LEFT JOIN users s ON s.id=i.submitted_by LEFT JOIN users d ON d.id=i.decided_by WHERE i.id=?',[(int)(post('id')?:get('id'))])->fetch();
  if(!$inv){ http_response_code(404); exit('Inventaire introuvable'); }
  $iid=(int)$inv['id']; $no=$inv['number']; $st=$inv['status']; $counting=in_array($st,['En cours','Refusé'],true);
  if($isPost){
    switch($a){
      case 'count': case 'submit':
        if(!$canAdj) $deny("stock.adjust $no");
        if(!$counting){ flash('Comptage clos pour cet inventaire.'); break; }
        foreach((array)($_POST['counted']??[]) as $lid=>$v){ $v=trim((string)$v); $c=$v===''?null:stock_qty($v);
          if($v!=='' && ($c===null||$c<0)){ flash('Quantité comptée invalide.'); go("inventory&id=$iid"); }
          q('UPDATE inventory_lines SET qty_counted=?,note=? WHERE id=? AND inventory_id=?',[$c,mb_substr(trim((string)($_POST['note'][$lid]??'')),0,120)?:null,(int)$lid,$iid]); }
        if($a==='count'){ audit('stock.inventory_count',$no); flash('Comptage enregistré.'); break; }
        $miss=(int)q('SELECT COUNT(*) FROM inventory_lines WHERE inventory_id=? AND qty_counted IS NULL',[$iid])->fetchColumn();
        if($miss){ flash("$miss article(s) non compté(s) : saisissez toutes les quantités avant de soumettre."); break; }
        q("UPDATE inventories SET status='Soumis',submitted_by=?,submitted_at=NOW() WHERE id=? AND status IN('En cours','Refusé')",[uid(),$iid]);
        audit('stock.inventory_submit',$no); notify(array_keys(users_with('stock.adjust_approve')),"Inventaire $no à valider","inventory&id=$iid"); flash('Inventaire soumis pour validation.');
        break;
      case 'validate': case 'refuse':
        if(!$canApp) $deny("stock.adjust_approve $no");
        if($st!=='Soumis'){ flash('Seul un inventaire soumis peut être validé ou refusé.'); break; }
        if(in_array(uid(),[(int)$inv['created_by'],(int)$inv['submitted_by']],true)){ audit('stock.adjust_refused',"$no : auteur"); flash('Séparation des tâches : l’inventaire doit être validé par une autre personne que celle qui l’a compté.'); break; }
        $note=mb_substr(post('note'),0,255);
        if($a==='refuse'){
          if($note===''){ flash('Le motif du refus est obligatoire.'); break; }
          q("UPDATE inventories SET status='Refusé',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Soumis'",[uid(),$note,$iid]);
          audit('stock.inventory_reject',"$no : $note"); notify([$inv['submitted_by'],$inv['created_by']],"Inventaire $no refusé (à recompter) : $note","inventory&id=$iid"); flash('Inventaire refusé : il revient au comptage.'); break;
        }
        $db->beginTransaction(); $n=0;
        try{
          if(!q("UPDATE inventories SET status='Validé',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Soumis'",[uid(),$note?:null,$iid])->rowCount()) throw new DomainException('Inventaire déjà traité.');
          foreach(q('SELECT l.*,m.code FROM inventory_lines l JOIN materials m ON m.id=l.material_id WHERE l.inventory_id=? AND l.qty_counted<>l.qty_system ORDER BY l.material_id',[$iid])->fetchAll() as $l){
            stock_move((int)$l['material_id'],'inventaire',round((float)$l['qty_counted']-(float)$l['qty_system'],2),"$no : écart d’inventaire".($l['note']?" ({$l['note']})":''),['inventory_id'=>$iid]); $n++; }
          $db->commit();
        } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); break; }
        audit('stock.inventory_validate',"$no $n écart(s) appliqué(s)"); notify([$inv['submitted_by'],$inv['created_by']],"Inventaire $no validé","inventory&id=$iid"); flash("Inventaire validé : $n écart(s) appliqué(s) au stock.");
        break;
      case 'cancel':
        if(!$canAdj) $deny("stock.adjust $no");
        if(!$counting){ flash('Seul un inventaire en comptage peut être annulé.'); break; }
        if(post('note')===''){ flash('Le motif d’annulation est obligatoire.'); break; }
        q("UPDATE inventories SET status='Annulé',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=?",[uid(),mb_substr(post('note'),0,255),$iid]); audit('stock.inventory_cancel',"$no : ".post('note')); flash('Inventaire annulé (aucun mouvement de stock).');
        break;
      default: flash('Action inconnue.');
    }
    go("inventory&id=$iid");
  }
  if(get('format')==='print') audit('stock.inventory_print',$no);
  view('inventory',['nav'=>stock_nav(),'inv'=>$inv,'canAdj'=>$canAdj,'canApp'=>$canApp,'counting'=>$counting,'print'=>get('format')==='print',
    'lines'=>q('SELECT l.*,m.code,m.name,m.unit,m.avg_cost,m.stock cur FROM inventory_lines l JOIN materials m ON m.id=l.material_id WHERE l.inventory_id=? ORDER BY m.code',[$iid])->fetchAll()]);
  return;
}

/* ---------- Rapports de stock : valorisation, consommations, réceptions, écarts, dormants ---------- */
if($r==='stock_reports'){
  $from=$date(get('from'))?:date('Y-m-01'); $to=$date(get('to'))?:date('Y-m-d'); $end=date('Y-m-d',strtotime("$to +1 day"));
  $val=q('SELECT COALESCE(c.name,\'Sans catégorie\') category,COUNT(*) n,SUM(m.stock*m.avg_cost) value,SUM(m.stock<=0) out_,SUM(m.stock>0 AND m.min_stock>0 AND m.stock<=m.min_stock) low
    FROM materials m LEFT JOIN material_categories c ON c.id=m.category_id WHERE m.active=1 GROUP BY c.id,c.name ORDER BY c.name')->fetchAll();
  $use=q("SELECT m.code,m.name,m.unit,SUM(-s.qty) qty,SUM(-s.qty*COALESCE(s.unit_cost,m.avg_cost)) value,COUNT(DISTINCT s.exit_id) exits FROM stock_movements s JOIN materials m ON m.id=s.material_id
    WHERE s.kind='sortie' AND s.created_at>=? AND s.created_at<? GROUP BY m.id ORDER BY value DESC,qty DESC LIMIT 100",[$from,$end])->fetchAll();
  $rec=q("SELECT COALESCE(s.name,r.source) supplier,COUNT(DISTINCT r.id) n,SUM(i.qty*i.unit_cost) value FROM stock_receipts r JOIN stock_receipt_items i ON i.receipt_id=r.id LEFT JOIN suppliers s ON s.id=r.supplier_id
    WHERE r.status='Validée' AND r.received_on>=? AND r.received_on<=? GROUP BY supplier ORDER BY value DESC",[$from,$to])->fetchAll();
  $gaps=q("SELECT s.kind,COUNT(*) n,SUM(s.qty*COALESCE(s.unit_cost,0)) value FROM stock_movements s WHERE s.kind IN('ajustement','inventaire') AND s.created_at>=? AND s.created_at<? GROUP BY s.kind",[$from,$end])->fetchAll();
  $dormant=q("SELECT m.code,m.name,m.unit,m.stock,m.stock*m.avg_cost value,(SELECT MAX(s.created_at) FROM stock_movements s WHERE s.material_id=m.id AND s.kind='sortie') last_out
    FROM materials m WHERE m.active=1 AND m.stock>0 AND NOT EXISTS(SELECT 1 FROM stock_movements s WHERE s.material_id=m.id AND s.kind='sortie' AND s.created_at>=NOW()-INTERVAL 90 DAY) ORDER BY value DESC LIMIT 50")->fetchAll();
  $alerts=stock_alerts(100);
  if(get('format')==='pdf'){
    audit('stock.report_pdf',"$from → $to");
    export_pdf("Rapport de stock du $from au $to",[
      ['title'=>'Valorisation au coût moyen pondéré (CMP)','head'=>['Catégorie','Articles','Ruptures','Sous le seuil','Valeur'],'money'=>[4],'rows'=>array_map(fn($x)=>[$x['category'],$x['n'],$x['out_'],$x['low'],(int)round((float)$x['value'])],$val)],
      ['title'=>'Consommations (sorties) de la période','head'=>['Code','Article','Quantité','Bons','Valeur'],'money'=>[4],'rows'=>array_map(fn($x)=>[$x['code'],$x['name'],stock_fmt($x['qty']).' '.$x['unit'],$x['exits'],(int)round((float)$x['value'])],$use)],
      ['title'=>'Réceptions validées par fournisseur','head'=>['Fournisseur / origine','Réceptions','Valeur'],'money'=>[2],'rows'=>array_map(fn($x)=>[$x['supplier'],$x['n'],(int)round((float)$x['value'])],$rec)],
      ['title'=>'Écarts (ajustements et inventaires)','head'=>['Type','Mouvements','Valeur'],'money'=>[2],'rows'=>array_map(fn($x)=>[MOVE_KINDS[$x['kind']]??$x['kind'],$x['n'],(int)round((float)$x['value'])],$gaps)],
      ['title'=>'Alertes de stock','head'=>['Code','Article','Stock','Seuil','Niveau'],'money'=>[],'rows'=>array_map(fn($x)=>[$x['code'],$x['name'],stock_fmt($x['stock']).' '.$x['unit'],stock_fmt($x['min_stock']),$x['level']],$alerts)],
      ['title'=>'Articles sans sortie depuis 90 jours','head'=>['Code','Article','Stock','Valeur'],'money'=>[3],'rows'=>array_map(fn($x)=>[$x['code'],$x['name'],stock_fmt($x['stock']).' '.$x['unit'],(int)round((float)$x['value'])],$dormant)]],
      "rapport-stock-$from-$to",get('dl')!=='1');
  }
  view('stock_reports',['nav'=>stock_nav(),'from'=>$from,'to'=>$to,'val'=>$val,'use'=>$use,'rec'=>$rec,'gaps'=>$gaps,'dormant'=>$dormant,'alerts'=>$alerts]);
  return;
}

/* ---------- Paramètres : catégories et unités (stock.manage), fournisseurs (stock.receive / stock.manage) ---------- */
if($r==='stock_settings'){
  $canCat=can('stock.manage'); $canSup=can('stock.receive')||can('stock.manage');
  if(!$canCat && !$canSup) $deny('stock_settings');
  if($isPost){
    $id=(int)post('id'); $name=mb_substr(post('name'),0,120);
    try{
      switch($a){
        case 'cat_create': case 'cat_rename': case 'cat_toggle': case 'unit_create': case 'unit_toggle':
          if(!$canCat) $deny("stock.manage $a");
          if($a==='cat_create'){ if($name===''){ flash('Nom obligatoire.'); break; } q('INSERT INTO material_categories(name) VALUES(?)',[mb_substr($name,0,80)]); audit('stock.category',$name); flash('Catégorie créée.'); }
          elseif($a==='cat_rename'){ if($name!==''&&q('UPDATE material_categories SET name=? WHERE id=?',[mb_substr($name,0,80),$id])->rowCount()){ audit('stock.category_rename',"#$id → $name"); flash('Catégorie renommée.'); } }
          elseif($a==='cat_toggle'){ q('UPDATE material_categories SET active=1-active WHERE id=?',[$id]); audit('stock.category_toggle',"#$id"); flash('Statut modifié.'); }
          elseif($a==='unit_create'){ $u=mb_substr(trim(post('unit')),0,12); if($u===''){ flash('Unité obligatoire.'); break; } q('INSERT INTO stock_units(name,label) VALUES(?,?)',[$u,mb_substr(post('label'),0,60)?:null]); audit('stock.unit',$u); flash('Unité ajoutée.'); }
          else { $u=q('SELECT name FROM stock_units WHERE id=?',[$id])->fetchColumn();
            if($u!==false && q('SELECT 1 FROM materials WHERE unit=? AND active=1',[$u])->fetchColumn() && q('SELECT active FROM stock_units WHERE id=?',[$id])->fetchColumn()) { flash('Unité utilisée par des articles actifs : désactivation impossible.'); break; }
            q('UPDATE stock_units SET active=1-active WHERE id=?',[$id]); audit('stock.unit_toggle',"#$id"); flash('Statut modifié.'); }
          break;
        case 'sup_create': case 'sup_update': case 'sup_toggle':
          if(!$canSup) $deny("stock.receive $a");
          if($a==='sup_toggle'){ q('UPDATE suppliers SET active=1-active WHERE id=?',[$id]); audit('stock.supplier_toggle',"#$id"); flash('Statut modifié.'); break; }
          if($name===''){ flash('Nom du fournisseur obligatoire.'); break; }
          $em=post('email'); if($em!=='' && !filter_var($em,FILTER_VALIDATE_EMAIL)){ flash('E-mail invalide.'); break; }
          $vals=[$name,mb_substr(post('phone'),0,30)?:null,$em?:null,mb_substr(post('address'),0,255)?:null,mb_substr(post('nif'),0,40)?:null];
          if($a==='sup_create'){ q('INSERT INTO suppliers(name,phone,email,address,nif) VALUES(?,?,?,?,?)',$vals); audit('stock.supplier',$name); flash('Fournisseur ajouté.'); }
          else { q('UPDATE suppliers SET name=?,phone=?,email=?,address=?,nif=? WHERE id=?',[...$vals,$id]); audit('stock.supplier_update',"#$id $name"); flash('Fournisseur mis à jour.'); }
          break;
        default: flash('Action inconnue.');
      }
    } catch(PDOException $x){ if($x->getCode()!=='23000') throw $x; flash('Ce nom existe déjà.'); }
    go('stock_settings');
  }
  view('stock_settings',['nav'=>stock_nav(),'canCat'=>$canCat,'canSup'=>$canSup,
    'catRows'=>q('SELECT c.*,(SELECT COUNT(*) FROM materials m WHERE m.category_id=c.id) n FROM material_categories c ORDER BY c.active DESC,c.name')->fetchAll(),
    'unitRows'=>q('SELECT u.*,(SELECT COUNT(*) FROM materials m WHERE m.unit=u.name) n FROM stock_units u ORDER BY u.active DESC,u.name')->fetchAll(),
    'sups'=>q('SELECT s.*,(SELECT COUNT(*) FROM stock_receipts r WHERE r.supplier_id=s.id) n FROM suppliers s ORDER BY s.active DESC,s.name')->fetchAll()]);
  return;
}
http_response_code(404); exit('Page introuvable');
