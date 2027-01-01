<?php
/* Production : routes productions (tableau de bord + liste), production (bon), production_new, stock, stock_exit, attachment. Notifications : app/modules/notifications.php. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };

if(!module_on('production')){ audit('access.denied',"$r [module production]"); http_response_code(403); exit('Accès refusé'); }

/* ---------- Fichiers clients et techniques ---------- */
if($r==='attachment'){
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $qid=(int)post('quote_id'); $pid=(int)post('production_id')?:null;
    $qt=quote_load($qid);
    $okQuote=$qt && quote_mine($qt) && can('quotes.manage');
    $prod=$pid?prod_load($pid):null;
    if(!$okQuote && !($prod && can('production.manage') && (int)$prod['quote_id']===$qid)) $deny("attachment.upload #$qid");
    $err=attachment_store($_FILES['file']??[],$qid,$pid,$prod?'technique':'client');
    flash($err??'Fichier ajouté au dossier.');
    go($pid?"production&id=$pid":"quote&id=$qid");
  }
  $a=q('SELECT * FROM attachments WHERE id=?',[(int)get('id')])->fetch();
  if(!$a || !attachment_allowed($a)){ http_response_code(404); exit('Fichier introuvable'); }
  $file=storage_dir().'/'.basename($a['path']);
  if(!is_file($file)){ http_response_code(404); exit('Fichier absent du stockage'); }
  audit('attachment.download',"#{$a['quote_id']} {$a['name']}");
  header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
  header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($a['name'])); header('Content-Length: '.filesize($file));
  readfile($file); exit;
}

/* ---------- Stocks : catalogue, entrées, inventaire, demandes de matières, bons de sortie ---------- */
if($r==='stock_exit'){   // impression du bon de sortie ; l'espace stock (tableau de bord, catalogue, réceptions…) est dans app/modules/stock.php (020)
    /* Bon de sortie : magasin et habilités (agence de l'émetteur) ; le demandeur consulte le bon de sa propre demande. */
    need('stock.view','stock.manage','stock.issue','stock.request','stock_exit.view','stock_exit.execute','stock_exit.validate','stock_exit.create');
    $full=can('stock.view')||can('stock.manage')||can('stock.issue')||can('stock.request')||can('stock_exit.view')||can('stock_exit.execute')||can('stock_exit.validate');
    [$w,$p]=$full?in_scope('u.agency_id'):[' AND m.user_id=?',[uid()]];
    $sr=has_stock_requests();   // avant 017 : ni observations, ni valideur, ni service
    $x=q("SELECT x.*,p.number pnum,p.id pid,m.id mid,m.number mnum,m.reason,m.status mstatus,".($sr?"m.observations,v.name validator,dp.name dept":"NULL observations,NULL validator,NULL dept").",u.name issuer,r.name requester,q.number qnum,c.name customer FROM stock_exits x LEFT JOIN productions p ON p.id=x.production_id LEFT JOIN material_requests m ON m.id=x.request_id
      JOIN users u ON u.id=x.user_id LEFT JOIN users r ON r.id=m.user_id ".($sr?"LEFT JOIN users v ON v.id=m.validated_by LEFT JOIN departments dp ON dp.id=m.department_id ":"")."LEFT JOIN quotes q ON q.id=p.quote_id LEFT JOIN customers c ON c.id=q.customer_id WHERE x.id=?$w",[(int)get('id'),...$p])->fetch();
    if(!$x){ http_response_code(404); exit('Bon de sortie introuvable'); }
    $items=q('SELECT m.id,m.code,m.name,m.unit,-s.qty qty FROM stock_movements s JOIN materials m ON m.id=s.material_id WHERE s.exit_id=?',[$x['id']])->fetchAll();
    $asked=$x['mid']?q('SELECT material_id,qty FROM material_request_items WHERE request_id=?',[$x['mid']])->fetchAll(PDO::FETCH_KEY_PAIR):[];
    if(get('format')!=='pdf') audit('stock_exit.print',$x['number']);
    if(get('format')==='pdf'){
      audit('stock_exit.pdf',$x['number']);
      export_pdf('Bon de sortie '.$x['number'],[
        ['title'=>'Références','head'=>['Doit','Bon de production','Demande','Commande','Date'],'money'=>[],'rows'=>[[($x['beneficiary']??'')?:($x['customer']??'—'),$x['pnum']??'—',$x['mnum']??'—',$x['qnum']??'—',$x['created_at']]]],
        ['title'=>'Justification','head'=>['Motif','Demandé par','Délivré par'],'money'=>[],'rows'=>[[$x['justification'],$x['requester']??$x['issuer'],$x['issuer']]]],
        ['title'=>'Désignation','head'=>['Code','Désignation','Quantités','Unité'],'money'=>[],'rows'=>array_map(fn($i)=>[$i['code'],$i['name'],(float)$i['qty'],$i['unit']],$items)],
        ['title'=>'Signatures','head'=>['RP Commercial et administratif','Assistance de direction','Client'],'money'=>[],'rows'=>[['','','']]]],
        $x['number'],get('dl')!=='1');
    }
    view('stock_exit',['x'=>$x,'items'=>$items,'asked'=>$asked]); return;
}

/* Accueil : consultation du bon imprimable d'un client de son agence, sans aucune action (pas de POST, pas de PDF). */
$prodRead=$r==='production' && get('format')==='print' && $_SERVER['REQUEST_METHOD']==='GET' && prod_readonly_access();
/* Responsable de département : le bon de son atelier seulement (prod_load filtre sur le département), ni liste ni tableau de bord de la production */
if(!$prodRead && !($r==='production' && dept_mine())) need('production.view','production.manage','production.work');

/* ---------- Espace opérateur / technicien : uniquement les tâches qui lui sont affectées ---------- */
$opOn=has_operator();   // 009 absente : démarrer / terminer une étape restent possibles ; espace opérateur, acceptation, progression et signalements attendent la migration
if($r==='operator'){
  need('production.work');
  if(!$opOn) schema_pending('009');
  $me=uid(); $run="'".implode("','",PROD_RUNNING)."'";
  $mj=has_machines(); $tasks=q("SELECT s.*,p.id pid,p.number,p.status pst,p.priority,p.due_date,p.instructions,p.quote_id,d.name dept,".prod_late_sql()." late".($mj?',mc.code mcode,mc.name machine,mc.status mstatus':'')."
    FROM production_steps s JOIN productions p ON p.id=s.production_id LEFT JOIN departments d ON d.id=p.department_id".($mj?' LEFT JOIN machines mc ON mc.id=s.machine_id':'')."
    WHERE s.operator_id=? AND s.status<>'Terminée' AND p.status IN($run) ORDER BY p.priority DESC,p.due_date IS NULL,p.due_date,s.position",[$me])->fetchAll();
  $files=[]; foreach(array_unique(array_column($tasks,'quote_id')) as $qid) $files[$qid]=q('SELECT id,name,kind FROM attachments WHERE quote_id=? ORDER BY id',[$qid])->fetchAll();
  view('operator',['tasks'=>$tasks,'files'=>$files,
    'toSubmit'=>q("SELECT p.id,p.number FROM productions p WHERE p.status IN('En cours','Reprise') AND EXISTS(SELECT 1 FROM production_steps s WHERE s.production_id=p.id AND s.operator_id=?) AND NOT EXISTS(SELECT 1 FROM production_steps s WHERE s.production_id=p.id AND s.status<>'Terminée')",[$me])->fetchAll(),
    'k'=>q("SELECT SUM(s.status='À faire') todo,SUM(s.status='Acceptée') acc,SUM(s.status='En cours') run FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.operator_id=? AND p.status IN($run)",[$me])->fetch(),
    'doneToday'=>(int)q("SELECT COUNT(*) FROM production_steps WHERE operator_id=? AND status='Terminée' AND finished_at>=CURDATE()",[$me])->fetchColumn(),
    'done'=>q("SELECT s.name,s.finished_at,p.id pid,p.number,p.status pst FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.operator_id=? AND s.status='Terminée' ORDER BY s.finished_at DESC LIMIT 15",[$me])->fetchAll(),
    'reports'=>q("SELECT t.*,p.number,s.name step FROM task_reports t JOIN productions p ON p.id=t.production_id JOIN production_steps s ON s.id=t.step_id WHERE t.user_id=? ORDER BY t.id DESC LIMIT 20",[$me])->fetchAll(),
    'history'=>q("SELECT e.created_at,e.kind,e.details,e.reason,p.id pid,p.number FROM production_events e JOIN productions p ON p.id=e.production_id WHERE e.user_id=? ORDER BY e.id DESC LIMIT 50",[$me])->fetchAll(),
    'notifs'=>q('SELECT * FROM notifications WHERE user_id=? AND read_at IS NULL ORDER BY id DESC LIMIT 5',[$me])->fetchAll()]);
  return;
}

/* ---------- Création d'un bon depuis une commande autorisée ---------- */
if($r==='production_new'){
  need('production.manage','production.create');
  [$wq,$pq]=in_scope('q.agency_id');
  $qid=(int)(post('quote_id')?:get('quote'));
  $qt=$qid?q("SELECT q.*,c.name customer,c.phone FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.id=?$wq",[$qid,...$pq])->fetch():null;
  if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$qt || !in_array($qt['status'],ORDER_PLANNABLE,true)){ audit('production.refused',"#$qid commande non autorisée"); flash('Une production doit être liée à une commande confirmée (devis accepté et converti).'); go('productions'); }
    if(q("SELECT id FROM productions WHERE quote_id=? AND status<>'Annulée'",[$qid])->fetchColumn()){ flash('Un bon de production actif existe déjà pour cette commande.'); go('productions'); }
    $dept=(int)post('department_id')?:null; $due=post('due_date'); $prio=(int)post('priority');
    if($due!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$due)) $due='';
    $db->beginTransaction();
    $no=next_doc_number('BP','productions','number');
    q('INSERT INTO productions(number,quote_id,agency_id,department_id,priority,due_date,instructions,created_by) VALUES(?,?,?,?,?,?,?,?)',[$no,$qid,$qt['agency_id'],$dept,isset(PRIORITIES[$prio])?$prio:2,$due?:null,mb_substr(post('instructions'),0,5000),uid()]);
    $pid=(int)$db->lastInsertId();
    if(has_prod_fiche()){ $fi=prod_fiche_post(); unset($fi['result']); q('UPDATE productions SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($fi))).' WHERE id=?',[...array_values($fi),$pid]); }
    foreach(prod_steps_default() as $i=>$s) q('INSERT INTO production_steps(production_id,position,name) VALUES(?,?,?)',[$pid,$i+1,mb_substr($s,0,80)]);
    $db->commit();
    prod_event($pid,'création',"Bon $no créé pour la commande ".($qt['number']??"#$qid")); audit('production.create',"$no commande #$qid");
    go("production&id=$pid");
  }
  $rq=$qt&&has_request_fiche()&&$qt['request_id']?q('SELECT * FROM requests WHERE id=?',[$qt['request_id']])->fetch():null;
  view('production_new',['qt'=>$qt,'rq'=>$rq&&request_has_fiche($rq)?$rq:null,'depts'=>active_options('departments'),'items'=>$qt?q('SELECT label,qty FROM quote_items WHERE quote_id=? ORDER BY id',[$qt['id']])->fetchAll():[],
    'orders'=>q("SELECT q.id,q.number,q.status,c.name customer FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(ORDER_PLANNABLE).")$wq AND NOT EXISTS(SELECT 1 FROM productions p WHERE p.quote_id=q.id AND p.status<>'Annulée') ORDER BY q.id",[...ORDER_PLANNABLE,...$pq])->fetchAll()]);
  return;
}

/* ---------- Bon de production : consultation et actions ---------- */
if($r==='production'){
  $pr=prod_load((int)(post('id')?:get('id')));
  if(!$pr){ http_response_code(404); exit('Bon de production introuvable'); }
  $pid=(int)$pr['id']; $st=$pr['status']; $num=$pr['number']; $mgr=can('production.manage');
  /* Responsable du département (atelier) du bon : affecte les étapes à son équipe, valide l'avancement et traite les signalements ; ni validation du bon, ni contrôle, ni clôture. */
  $dmgr=!$mgr && dept_supervises((int)$pr['department_id'],(int)$pr['agency_id']);
  $assignOps=function() use($pr,$dmgr){ $o=users_with('production.work',(int)$pr['agency_id']); return prod_can('assign')?$o:($dmgr?array_intersect_key($o,dept_members((int)$pr['department_id'])):[]); };
  $mj=has_machines(); $steps=q('SELECT s.*,u.name operator,'.($opOn?'ub.name updater':"NULL updater,IF(s.status='Terminée',100,0) progress,NULL note,NULL updated_at").($mj?',mc.code mcode,mc.name machine,mc.status mstatus':'').' FROM production_steps s LEFT JOIN users u ON u.id=s.operator_id'.($opOn?' LEFT JOIN users ub ON ub.id=s.updated_by':'').($mj?' LEFT JOIN machines mc ON mc.id=s.machine_id':'').' WHERE s.production_id=? ORDER BY s.position,s.id',[$pid])->fetchAll();
  $setSt=function(string $to,string $extra='',array $p=[],?string $reason=null) use($pid,$st,$num){ q("UPDATE productions SET status=?$extra WHERE id=? AND status=?",[$to,...$p,$pid,$st]); prod_event($pid,'statut',"$st → $to",$reason); audit('production.status',"$num : $st → $to".($reason?" ($reason)":'')); };
  $operators=fn()=>array_filter(array_column($steps,'operator_id'));
  /* Reprise : motif obligatoire, étapes rouvertes, commande ramenée « En cours », opérateurs notifiés. */
  $rework=function(bool $qc) use($pid,$st,$num,$pr,$setSt,$operators,$db,$opOn){
    $reason=post('reason');
    if(!in_array($st,['Contrôle qualité','Terminée','Transmise'],true)) { flash('Reprise possible uniquement après contrôle, fin de production ou transmission non livrée.'); return; }
    if($reason===''){ flash('Toute reprise de production doit avoir un motif.'); return; }
    $db->beginTransaction();
    $setSt('Reprise',",rework_count=rework_count+1,qc_status=?,qc_note=?,qc_by=?,qc_at=NOW(),finished_by=NULL,finished_at=NULL,transmitted_at=NULL",[$qc?'Non conforme':null,mb_substr($reason,0,255),$qc?uid():null],$reason);
    if($opOn) q("UPDATE production_steps SET status='À faire',accepted_at=NULL,progress=0,started_at=NULL,finished_at=NULL,updated_by=?,updated_at=NOW() WHERE production_id=?",[uid(),$pid]);
    else q("UPDATE production_steps SET status='À faire',started_at=NULL,finished_at=NULL WHERE production_id=?",[$pid]);
    quote_follow((int)$pr['quote_id'],'En cours',true);
    $db->commit();
    audit('production.rework',"$num : $reason"); notify($operators(),"Reprise du bon $num : $reason","production&id=$pid"); flash('Reprise de production enregistrée.');
  };
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=post('action'); $reason=post('reason');
    switch($a){
      case 'edit': // planification : atelier, priorité, échéance, instructions
        if(!prod_can('edit')) $deny("production.edit $num");
        if(!in_array($st,PROD_ACTIVE,true)){ flash('Bon clos : modification impossible.'); break; }
        $new=['department_id'=>(int)post('department_id')?:null,'priority'=>isset(PRIORITIES[(int)post('priority')])?(int)post('priority'):2,
          'due_date'=>preg_match('/^\d{4}-\d{2}-\d{2}$/',post('due_date'))?post('due_date'):null,'instructions'=>mb_substr(post('instructions'),0,5000)];
        if(has_prod_fiche() && post('fiche')==='1') $new+=prod_fiche_post();   // seulement si la fiche a été envoyée : jamais d'effacement implicite
        $lab=['department_id'=>'Atelier','priority'=>'Priorité','due_date'=>'Échéance','instructions'=>'Instructions']+PROD_FICHE_LABELS; $diff=[];
        $norm=fn($k,$v)=>$v===null?'':(in_array($k,['width','height'],true)?(string)((float)$v):(string)$v);
        foreach($new as $k=>$v) if($norm($k,$pr[$k])!==$norm($k,$v)) $diff[]=$lab[$k].' : '.(in_array($k,['instructions','tasks','result'],true)?'modifié(es)':(($pr[$k]??'∅').' → '.($v??'∅')));
        if(!$diff){ flash('Aucune modification.'); break; }
        if($st!=='Brouillon' && $reason===''){ flash('Bon validé : le motif de la modification est obligatoire.'); break; }
        q('UPDATE productions SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($new))).' WHERE id=?',[...array_values($new),$pid]);
        prod_event($pid,'modification',implode(' ; ',$diff),$reason?:null); audit('production.edit',"$num ".implode(' ; ',$diff).($reason?" ($reason)":''));
        flash('Bon mis à jour.'); break;
      case 'add_step':
        if(!prod_can('edit')) $deny("production.step $num");
        if(!in_array($st,['Brouillon','Planifiée','En cours','Reprise'],true)||post('name')===''){ flash('Nom d’étape obligatoire, bon modifiable uniquement avant le contrôle.'); break; }
        if($st!=='Brouillon' && $reason===''){ flash('Bon validé : le motif est obligatoire.'); break; }
        q('INSERT INTO production_steps(production_id,position,name) VALUES(?,?,?)',[$pid,count($steps)+1,mb_substr(post('name'),0,80)]);
        prod_event($pid,'modification','Étape ajoutée : '.post('name'),$reason?:null); flash('Étape ajoutée.'); break;
      case 'assign': // affectation d'un opérateur à une étape
        if(!prod_can('assign') && !$dmgr) $deny("production.assign $num");
        $s=array_values(array_filter($steps,fn($x)=>$x['id']==post('step_id')))[0]??null; $op=(int)post('operator_id');
        $ops=$assignOps();   // responsable de département : membres de son équipe seulement
        if(!$s||$s['status']==='Terminée'||!in_array($st,PROD_ACTIVE,true)) flash('Étape introuvable ou terminée.');
        elseif($op && !isset($ops[$op])) flash('Opérateur invalide.');
        else { q('UPDATE production_steps SET operator_id=? WHERE id=?',[$op?:null,$s['id']]); prod_event($pid,'affectation',"{$s['name']} : ".($s['operator']??'∅').' → '.($ops[$op]??'∅'));
          audit('production.assign',"$num {$s['name']} : ".($s['operator_id']?'#'.(int)$s['operator_id']:'∅').' → '.($op?"#$op":'∅').($dmgr?' (responsable de département)':''));
          if($op && $st!=='Brouillon') notify([$op],"Étape « {$s['name']} » du bon $num vous est affectée","production&id=$pid"); flash('Affectation enregistrée.'); }
        break;
      case 'assign_machine': // affectation d'une machine à une étape : machine indisponible refusée, sauf dérogation autorisée et motivée
        if(!prod_can('assign')) $deny("production.assign_machine $num");
        $s=array_values(array_filter($steps,fn($x)=>$x['id']==post('step_id')))[0]??null; $mid=(int)post('machine_id'); $avail=machines_for((int)$pr['agency_id']); $mc=$avail[$mid]??null;
        if(!$mj||!$s||$s['status']==='Terminée'||!in_array($st,PROD_ACTIVE,true)){ flash('Étape introuvable ou terminée.'); break; }
        if($mid && !$mc){ flash('Machine invalide (autre agence ou retirée du parc).'); break; }
        if($mid===(int)$s['machine_id']){ flash('Aucune modification.'); break; }
        if($mc && !in_array($mc['status'],MACHINE_USABLE,true)){
          if(!can('machines.override')){ audit('machine.assign_refused',"{$mc['code']} ({$mc['status']}) → $num {$s['name']}"); flash("Machine {$mc['code']} indisponible ({$mc['status']}) : affectation refusée. Une dérogation nécessite une autorisation (machines.override)."); break; }
          if($reason===''){ flash("Machine {$mc['code']} indisponible ({$mc['status']}) : le motif de la dérogation est obligatoire."); break; }
          machine_event($mid,'derogation',"Affectée malgré l’état « {$mc['status']} » à $num – {$s['name']} : $reason",['production_id'=>$pid]);
          audit('machine.override',"{$mc['code']} ({$mc['status']}) → $num {$s['name']} : $reason");
        }
        q('UPDATE production_steps SET machine_id=? WHERE id=?',[$mid?:null,$s['id']]);
        prod_event($pid,'affectation',"{$s['name']} : machine ".($s['mcode']??'∅').' → '.($mc['code']??'∅'),$reason?:null);
        if($mid && $s['operator_id'] && $st!=='Brouillon') notify([$s['operator_id']],"Machine {$mc['code']} affectée à l’étape « {$s['name']} » du bon $num","production&id=$pid");
        flash('Machine affectée.'); break;
      case 'validate': // Brouillon → Planifiée
        if(!$mgr) $deny("production.validate $num");
        if($st!=='Brouillon') flash('Seul un brouillon peut être validé.');
        elseif(!$pr['department_id']||!$pr['due_date']) flash('Atelier et échéance obligatoires avant validation.');
        elseif(!$steps||count($operators())<count($steps)) flash('Chaque étape doit avoir un opérateur avant validation.');
        else { $setSt('Planifiée',',validated_by=?,validated_at=NOW()',[uid()]); notify($operators(),"Nouveau bon de production $num (échéance {$pr['due_date']})","production&id=$pid"); flash('Bon validé et planifié. Les opérateurs sont notifiés.'); }
        break;
      case 'step_accept': case 'step_start': case 'step_progress': case 'step_done': case 'report':
        $s=array_values(array_filter($steps,fn($x)=>$x['id']==post('step_id')))[0]??null;
        if(!$s) { flash('Étape introuvable.'); break; }
        if(!($mgr || $dmgr || (can('production.work') && (int)$s['operator_id']===uid()))) $deny("production.step $num");
        if(!in_array($st,PROD_RUNNING,true)){ flash('Le bon doit être validé (et hors contrôle) pour exécuter les étapes.'); break; }
        if(!$opOn && in_array($a,['step_accept','step_progress','report'],true)) schema_pending('009');
        /* Chaque changement d'étape enregistre l'auteur et l'horodatage (étape + historique du bon + journal ; sur l'étape à partir de 009). */
        $step=function(string $from,string $set,array $p,string $txt,?string $reason=null) use($s,$pid,$num,$opOn){
          $n=q("UPDATE production_steps SET $set".($opOn?',updated_by=?,updated_at=NOW()':'')." WHERE id=? AND status IN($from)",$opOn?[...$p,uid(),$s['id']]:[...$p,$s['id']])->rowCount();
          if($n){ prod_event($pid,'étape',"{$s['name']} : $txt",$reason); audit('production.step',"$num {$s['name']} : $txt"); }
          return $n>0;
        };
        $back=post('back')==='operator'?'operator':(post('back')==='dept'&&dept_mine()?'dept&tab=taches':"production&id=$pid");
        switch($a){
          case 'step_accept':
            flash($step("'À faire'","status='Acceptée',accepted_at=NOW()",[],'acceptée')?'Tâche acceptée.':'Tâche déjà acceptée ou commencée.'); break;
          case 'step_start':
            if(!$step("'À faire','Acceptée'","status='En cours',".($opOn?'accepted_at=COALESCE(accepted_at,NOW()),':'').'started_at=NOW()',[],'démarrée')){ flash('Étape déjà commencée.'); break; }
            if($st!=='En cours') $setSt('En cours',$st==='Planifiée'?',started_at=NOW()':'');
            quote_follow((int)$pr['quote_id'],'En cours'); flash('Démarrage signalé.'); break;
          case 'step_progress':
            $pc=max(0,min(99,(int)post('progress')));
            flash($step("'En cours'",'progress=?,note=?',[$pc,mb_substr(post('note'),0,255)?:null],"progression $pc %".(post('note')!==''?' – '.post('note'):''))?'Progression enregistrée.':'L’étape doit être en cours.'); break;
          case 'step_done':
            if(!$step("'En cours'","status='Terminée',".($opOn?'progress=100,':'').'finished_at=NOW()',[],'terminée')){ flash('L’étape doit être commencée.'); break; }
            if((int)q("SELECT COUNT(*) FROM production_steps WHERE production_id=? AND status<>'Terminée'",[$pid])->fetchColumn()===0) notify(array_keys(users_with('production.manage',(int)$pr['agency_id'])),"Toutes les étapes du bon $num sont terminées : à soumettre au contrôle qualité","production&id=$pid");
            flash('Tâche déclarée terminée.'); break;
          case 'report': // difficulté ou besoin de matériel : information du responsable, jamais une sortie de stock
            $kind=post('kind')==='matériel'?'matériel':'difficulté';
            if(post('content')===''){ flash('Décrivez la difficulté ou le besoin.'); break; }
            q('INSERT INTO task_reports(production_id,step_id,user_id,kind,content) VALUES(?,?,?,?,?)',[$pid,$s['id'],uid(),$kind,mb_substr(post('content'),0,500)]);
            prod_event($pid,$kind,"{$s['name']} : ".post('content')); audit('production.report',"$num $kind : ".mb_substr(post('content'),0,150));
            notify(array_values(array_unique([...array_keys(users_with('production.manage',(int)$pr['agency_id'])),...dept_supervisors((int)$pr['department_id'],(int)$pr['agency_id'])])),($kind==='matériel'?'Besoin de matériel':'Difficulté')." signalé(e) sur $num ({$s['name']})","production&id=$pid");
            flash($kind==='matériel'?'Besoin de matériel transmis au responsable (la demande officielle reste à sa charge).':'Difficulté signalée au responsable.'); break;
        }
        go($back);
      case 'report_close':
        if(!$mgr && !$dmgr) $deny("production.report_close $num");
        if(!$opOn) schema_pending('009');
        $rp=q("SELECT * FROM task_reports WHERE id=? AND production_id=? AND status='Ouvert'",[(int)post('report_id'),$pid])->fetch();
        if(!$rp) flash('Signalement introuvable ou déjà traité.');
        else { q("UPDATE task_reports SET status='Traité',handled_by=?,handled_at=NOW(),response=? WHERE id=?",[uid(),mb_substr(post('response'),0,255)?:null,$rp['id']]);
          prod_event($pid,'signalement',"Signalement #{$rp['id']} traité".(post('response')!==''?' : '.post('response'):'')); audit('production.report_close',"$num signalement #{$rp['id']} traité"); notify([$rp['user_id']],"Votre signalement sur $num a été traité".(post('response')!==''?' : '.post('response'):''),'operator'); flash('Signalement traité.'); }
        break;
      case 'to_qc':
        if(!$mgr && !(can('production.work') && in_array(uid(),array_map('intval',$operators()),true))) $deny("production.qc $num");
        if(!in_array($st,['En cours','Reprise'],true)) flash('Le bon doit être en cours.');
        elseif(array_filter($steps,fn($x)=>$x['status']!=='Terminée')) flash('Toutes les étapes doivent être terminées.');
        else { $setSt('Contrôle qualité',',qc_status=NULL'); if(post('back')==='operator'){ quote_follow((int)$pr['quote_id'],'Contrôle'); notify(array_keys(users_with('production.quality',(int)$pr['agency_id'])),"Bon $num soumis au contrôle qualité","production&id=$pid"); flash('Travail soumis au contrôle qualité.'); go('operator'); } quote_follow((int)$pr['quote_id'],'Contrôle'); notify(array_keys(users_with('production.quality',(int)$pr['agency_id'])),"Bon $num à contrôler","production&id=$pid"); flash('Transmis au contrôle qualité.'); }
        break;
      case 'qc':
        if(!can('production.quality')) $deny("production.quality $num");
        $okq=post('result')==='conforme';
        if($st!=='Contrôle qualité'||$pr['qc_status']==='Conforme') flash('Aucun contrôle en attente.');
        elseif(!$okq && $reason==='') flash('Non-conformité : le motif de reprise est obligatoire.');
        elseif($okq){ q("UPDATE productions SET qc_status='Conforme',qc_note=?,qc_by=?,qc_at=NOW() WHERE id=?",[mb_substr($reason,0,255)?:null,uid(),$pid]); prod_event($pid,'contrôle','Conforme',$reason?:null); audit('production.qc',"$num conforme");
          notify(array_keys(users_with('production.validate',(int)$pr['agency_id'])),"Bon $num conforme : fin de production à valider","production&id=$pid"); flash('Contrôle conforme enregistré.'); }
        else $rework(true);
        break;
      case 'rework':
        if(!$mgr) $deny("production.rework $num");
        $rework(false);
        break;
      case 'finish':
        if(!can('production.validate')) $deny("production.finish $num");
        if($st!=='Contrôle qualité'||$pr['qc_status']!=='Conforme') flash('La fin de production exige un contrôle qualité conforme.');
        else { $setSt('Terminée',',finished_by=?,finished_at=NOW()',[uid()]); flash('Fin de production validée.'); }
        break;
      case 'transmit':
        if(!can('production.validate')) $deny("production.transmit $num");
        if($st!=='Terminée') flash('Seule une production terminée peut être transmise.');
        else { $setSt('Transmise',',transmitted_at=NOW()'); quote_follow((int)$pr['quote_id'],'Prête');
          $qPeople=array_values(array_filter([(int)$pr['q_author'],(int)$pr['q_assignee']]));
          notify(array_diff(array_keys(users_with('orders.deliver',(int)$pr['agency_id'])),$qPeople),"Commande {$pr['qnum']} prête ({$num}) : retrait ou livraison à confirmer","deliveries");
          notify($qPeople,"Commande {$pr['qnum']} prête ({$num}) : prévenez le client",module_on('quotes')?"quote&id={$pr['quote_id']}":null);
          flash('Transmis à l’accueil pour livraison.'); }
        break;
      case 'cancel':
        if(!$mgr) $deny("production.cancel $num");
        if(!in_array($st,['Brouillon','Planifiée'],true)) flash('Seul un bon non commencé peut être annulé.');
        elseif($reason==='') flash('Le motif d’annulation est obligatoire.');
        else { $setSt('Annulée',',cancel_reason=?',[mb_substr($reason,0,255)],$reason); flash('Bon annulé (conservé dans l’historique).'); }
        break;
      case 'close': // Livré → Clôturé : archivage, plus aucune action sur le bon (016)
        if(!can('production.close')) $deny("production.close $num");
        if(!has_prod_close()) schema_pending('016');
        if($st!=='Livrée') flash('Seul un bon livré peut être clôturé.');
        else { $setSt('Clôturée',',closed_by=?,closed_at=NOW()',[uid()],$reason?:null); flash('Bon clôturé et archivé.'); }
        break;
      case 'material':
        if(!can('stock.request')) $deny("stock.request $num");
        $ids=(array)($_POST['material']??[]); $qs=(array)($_POST['qty']??[]); $lines=[];
        foreach($ids as $i=>$m){ $n=round((float)str_replace(',','.',(string)($qs[$i]??0)),2); if((int)$m && $n>0) $lines[(int)$m]=($lines[(int)$m]??0)+$n; }
        $valid=$lines?q('SELECT id FROM materials WHERE active=1 AND id IN('.qmarks(array_keys($lines)).')',array_keys($lines))->fetchAll(PDO::FETCH_COLUMN):[];
        if(in_array($st,[...PROD_CLOSED,'Transmise'],true)) flash('Bon clos : aucune demande possible.');
        elseif(!$lines||count($valid)!==count($lines)) flash('Choisissez au moins un article et une quantité.');
        elseif($reason==='') flash('La justification de la demande est obligatoire.');
        else { $db->beginTransaction(); $no=next_doc_number('DM','material_requests','number');
          q('INSERT INTO material_requests(number,agency_id,production_id,user_id,reason) VALUES(?,?,?,?,?)',[$no,$pr['agency_id'],$pid,uid(),mb_substr($reason,0,255)]); $rid=(int)$db->lastInsertId();
          foreach($lines as $m=>$n) q('INSERT INTO material_request_items(request_id,material_id,qty) VALUES(?,?,?)',[$rid,$m,$n]);
          $db->commit(); prod_event($pid,'matières',"Demande $no",$reason); audit('stock.request',"$no $num");
          notify(array_keys(users_with('stock.issue',(int)$pr['agency_id'])),"Demande de matières $no pour $num","stock"); flash("Demande $no envoyée au magasin."); }
        break;
      default: flash('Action inconnue.');
    }
    go(post('back')==='dept'&&dept_mine()?'dept&tab='.(in_array(post('tab'),['taches','incidents'],true)?post('tab'):'taches'):"production&id=$pid");
  }
  $items=q('SELECT label,qty FROM quote_items WHERE quote_id=?',[$pr['quote_id']])->fetchAll();
  $events=q('SELECT e.*,u.name FROM production_events e JOIN users u ON u.id=e.user_id WHERE e.production_id=? ORDER BY e.id DESC',[$pid])->fetchAll();
  $exits=q('SELECT x.id,x.number,x.created_at,(SELECT GROUP_CONCAT(CONCAT(m.code,\' \',-s.qty+0,\' \',m.unit) SEPARATOR \', \') FROM stock_movements s JOIN materials m ON m.id=s.material_id WHERE s.exit_id=x.id) items FROM stock_exits x WHERE x.production_id=? ORDER BY x.id',[$pid])->fetchAll();
  $files=q('SELECT a.*,u.name uploader FROM attachments a JOIN users u ON u.id=a.user_id WHERE a.quote_id=? ORDER BY a.id',[$pr['quote_id']])->fetchAll();
  if(in_array(get('format'),['pdf','print'],true)){
    audit('production.print',"$num ".get('format'));
    if(get('format')==='pdf') export_pdf("Bon de production $num",[
      ['title'=>'Commande','head'=>['Commande','Client','Atelier','Priorité','Échéance','Statut'],'money'=>[],'rows'=>[[$pr['qnum']??'#'.$pr['quote_id'],$pr['customer'],$pr['dept']??'—',PRIORITIES[$pr['priority']]??'',$pr['due_date']??'—',prod_label($st)]]],
      ['title'=>'Articles à produire','head'=>['Désignation','Quantité'],'money'=>[],'rows'=>array_map(fn($i)=>[$i['label'],(int)$i['qty']],$items)],
      ...(has_prod_fiche()?[['title'=>'Fiche de transmission de travaux','head'=>['Rubrique','Valeur'],'money'=>[],'rows'=>[['Travaux',str_replace(',',', ',$pr['work_types']??'—')],['Tâches à exécuter',$pr['tasks']??'—'],
        ['Largeur × hauteur',trim(dim_txt($pr['width'],$pr['width_unit']).' × '.dim_txt($pr['height'],$pr['height_unit']),' ×')?:'—'],['Autres dimensions',$pr['other_dims']??'—'],['Nombre à produire',(string)($pr['qty_to_produce']??'—')],['Résultat',$pr['result']??($pr['qc_note']??'—')]]]]:[]),
      ['title'=>'Étapes','head'=>['Étape','Opérateur','Machine','Statut','Début','Fin'],'money'=>[],'rows'=>array_map(fn($s)=>[$s['name'],$s['operator']??'—',isset($s['mcode'])?$s['mcode'].' '.$s['machine']:'—',$s['status'],$s['started_at']??'',$s['finished_at']??''],$steps)],
      ['title'=>'Instructions techniques','head'=>['Instructions'],'money'=>[],'rows'=>array_map(fn($l)=>[$l],array_filter(preg_split('/\R/',(string)$pr['instructions']))?:['—'])],
      ['title'=>'Sorties de stock','head'=>['Bon de sortie','Date','Articles'],'money'=>[],'rows'=>array_map(fn($x)=>[$x['number'],$x['created_at'],$x['items']],$exits)]],$num,get('dl')!=='1',true);   // bon : une seule page
    view('production_print',['pr'=>$pr,'items'=>$items,'steps'=>$steps,'exits'=>$exits]); return;
  }
  $reports=!$opOn?[]:q('SELECT t.*,u.name author,s.name step FROM task_reports t JOIN users u ON u.id=t.user_id JOIN production_steps s ON s.id=t.step_id WHERE t.production_id=? ORDER BY t.status=\'Ouvert\' DESC,t.id DESC',[$pid])->fetchAll();
  $canEdit=prod_can('edit'); $canAssign=prod_can('assign')||$dmgr;
  view('production',['pr'=>$pr,'reports'=>$reports,'steps'=>$steps,'items'=>$items,'events'=>$events,'exits'=>$exits,'files'=>$files,'mgr'=>$mgr,'dmgr'=>$dmgr,'canEdit'=>$canEdit,'canAssign'=>$canAssign,
    'depts'=>active_options('departments'),'ops'=>$canAssign?$assignOps():[],'machines'=>prod_can('assign')?machines_for((int)$pr['agency_id']):[],
    'materials'=>can('stock.request')?q('SELECT id,code,name,unit,stock FROM materials WHERE active=1 ORDER BY name')->fetchAll():[],
    'requests'=>q("SELECT m.*,(SELECT GROUP_CONCAT(CONCAT(x.code,' ',i.qty+0,' ',x.unit) SEPARATOR ', ') FROM material_request_items i JOIN materials x ON x.id=i.material_id WHERE i.request_id=m.id) items FROM material_requests m WHERE m.production_id=? ORDER BY m.id",[$pid])->fetchAll()]);
  return;
}

/* ---------- Tableau de bord et liste ---------- */
[$w,$p]=prod_scope(); $f=$w; $fp=$p;
if(in_array(get('status'),PROD_STATUSES,true)){ $f.=' AND p.status=?'; $fp[]=get('status'); }
elseif(get('status')==='archives') $f.=" AND p.status IN('Clôturée','Annulée')";
elseif(get('status')!=='all') $f.=" AND p.status NOT IN('".implode("','",PROD_CLOSED)."')";
if((int)get('dept')){ $f.=' AND p.department_id=?'; $fp[]=(int)get('dept'); }
if(get('late')==='1') $f.=' AND '.prod_late_sql();
$list=q("SELECT p.*,q.number qnum,c.name customer,d.name dept,".prod_late_sql()." late,(SELECT COUNT(*) FROM production_steps s WHERE s.production_id=p.id) nsteps,(SELECT COUNT(*) FROM production_steps s WHERE s.production_id=p.id AND s.status='Terminée') ndone
  FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id LEFT JOIN departments d ON d.id=p.department_id WHERE 1=1$f ORDER BY p.status IN('".implode("','",PROD_CLOSED)."'),p.priority DESC,p.due_date IS NULL,p.due_date,p.id LIMIT 301",$fp)->fetchAll();   // 301 lignes lues : la 301e indique seulement qu'il y en a d'autres
$mgr=can('production.manage')||can('production.view'); $data=['list'=>$list,'mgr'=>$mgr,'depts'=>active_options('departments'),'today'=>(string)q('SELECT CURDATE()')->fetchColumn()];   // même « aujourd'hui » que les calculs de retard SQL
$data['mine']=can('production.work')?q("SELECT s.*,p.number,p.id pid,p.status pst,p.due_date,p.priority FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.operator_id=? AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_RUNNING)."') ORDER BY p.priority DESC,p.due_date",[uid()])->fetchAll():[];
if($mgr){
  [$wq,$pq]=in_scope('q.agency_id');
  $data['toPlan']=q("SELECT q.id,q.number,q.status,c.name customer,q.created_at FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(ORDER_PLANNABLE).")$wq AND NOT EXISTS(SELECT 1 FROM productions p WHERE p.quote_id=q.id AND p.status<>'Annulée') ORDER BY q.id",[...ORDER_PLANNABLE,...$pq])->fetchAll();
  $data['counts']=q("SELECT p.status,COUNT(*) FROM productions p WHERE 1=1$w GROUP BY p.status",$p)->fetchAll(PDO::FETCH_KEY_PAIR);
  $data['late']=(int)q('SELECT COUNT(*) FROM productions p WHERE '.prod_late_sql().$w,$p)->fetchColumn();
  $data['soon']=(int)q("SELECT COUNT(*) FROM productions p WHERE p.due_date BETWEEN CURDATE() AND CURDATE()+INTERVAL 2 DAY AND p.status IN('".implode("','",PROD_ACTIVE)."')$w",$p)->fetchColumn();
  $data['pendingMat']=(int)q("SELECT COUNT(*) FROM material_requests m JOIN productions p ON p.id=m.production_id WHERE m.status='Demandée'$w",$p)->fetchColumn();
  $data['load']=q("SELECT COALESCE(d.name,'Sans atelier') atelier,COUNT(*) n,SUM(".prod_late_sql().") late FROM productions p LEFT JOIN departments d ON d.id=p.department_id WHERE p.status IN('".implode("','",PROD_ACTIVE)."')$w GROUP BY d.id,d.name ORDER BY n DESC",$p)->fetchAll();
  /* Bons de production saisis à l'accueil (015) pas encore repris par la production (demande ouverte, ou gagnée avec devis accepté / commande en attente du bon) : fiche lisible ici, lien vers la demande seulement si l'utilisateur peut l'ouvrir. */
  if(has_request_fiche()){ [$wr,$pr]=in_scope('r.agency_id'); $reqAny=can('requests.create')||can('requests.handle')||can('requests.view_all')||can('requests.assign');
    $data['fiches']=array_map(function($x) use($reqAny){ $x['open']=$reqAny&&(is_super()||can('requests.view_all')||(int)$x['assigned_to']===uid()||(int)$x['created_by']===uid()); return $x; },
      q("SELECT r.id,r.status,r.created_at,r.tasks,r.work_types,r.qty_to_produce,r.width,r.width_unit,r.height,r.height_unit,r.other_dims,r.due_date,r.assigned_to,r.created_by,c.name customer,c.phone,d.name dept,
        (SELECT q.number FROM quotes q WHERE q.request_id=r.id ORDER BY q.id DESC LIMIT 1) qnum,(SELECT q.status FROM quotes q WHERE q.request_id=r.id ORDER BY q.id DESC LIMIT 1) qstatus
        FROM requests r JOIN customers c ON c.id=r.customer_id LEFT JOIN departments d ON d.id=r.department_id
        WHERE (r.tasks IS NOT NULL OR r.work_types IS NOT NULL OR r.width IS NOT NULL OR r.height IS NOT NULL OR r.other_dims IS NOT NULL OR r.qty_to_produce IS NOT NULL OR r.due_date IS NOT NULL)
          AND (r.status IN(".qmarks(REQ_OPEN).") OR (r.status='Gagnée' AND EXISTS(SELECT 1 FROM quotes q WHERE q.request_id=r.id AND q.status IN('Accepté','Commande confirmée','En cours'))))$wr AND NOT EXISTS(SELECT 1 FROM quotes q JOIN productions p ON p.quote_id=q.id WHERE q.request_id=r.id AND p.status<>'Annulée')
        ORDER BY r.due_date IS NULL,r.due_date,r.id LIMIT 100",[...REQ_OPEN,...$pr])->fetchAll()); }
  $data['opLoad']=q("SELECT u.name,COUNT(*) n FROM production_steps s JOIN productions p ON p.id=s.production_id JOIN users u ON u.id=s.operator_id WHERE s.status<>'Terminée' AND p.status IN('".implode("','",PROD_RUNNING)."')$w GROUP BY u.id,u.name ORDER BY n DESC",$p)->fetchAll();
}
view('productions',$data);
