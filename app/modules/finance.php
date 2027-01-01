<?php
/* Espace Responsable financier (021) : tableau de bord, recettes, mouvements de trésorerie, créances et paiements partiels,
   dépenses et bons de sortie de caisse, situation des caisses, rapports comparés (PDF / Excel), contrôles de cohérence,
   motifs de dépenses et remboursements (désactivés par défaut). Lecture du moteur partagé : aucune transaction POS n'est recréée ici.
   Les validations restent celles des modules d'origine (sorties de caisse, annulations) ; les remboursements ont leur propre circuit. */
$deny=function(string $w) use($r): never { audit('access.denied',"$r $w"); http_response_code(403); exit('Accès refusé'); };
if(!module_on('pos')||!has_finance()){ audit('access.denied',"$r [module caisse]"); http_response_code(403); exit('Accès refusé'); }
if(!has_fin_space()) schema_pending('021');
$me=user(); $ag=rep_agency(); $agencies=scope_all()?q('SELECT id,name FROM agencies ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR):[];
$isPost=$_SERVER['REQUEST_METHOD']==='POST'; $a=post('action');
$nav=fin_nav();
/** Export commun (PDF ou Excel) d'un ensemble de sections, journalisé. */
$export=function(string $title,array $sections,string $file): void {
  if(!in_array(get('format'),['pdf','xlsx'],true)) return;
  if(!can('finance.export')){ audit('access.denied',($GLOBALS['r']??'').' finance.export'); http_response_code(403); exit('Accès refusé'); }
  audit('finance.export',get('format')." $file");
  get('format')==='xlsx'?export_xlsx($title,$sections,$file):export_pdf($title,$sections,$file);
};
$agLabel=fn()=>$ag?' – '.($agencies[$ag]??$me['agency']):($agencies?' – toutes agences':'');

/* ---------- Espace Agent financier (022) : ses demandes et leur suivi, opérations autorisées de l'agence (bons, encaissements) en lecture,
   historique personnel. Aucune écriture ici : demandes et justificatifs passent par le circuit des sorties de caisse (validation par un autre). ---------- */
if($r==='fin_agent'){
  need('fin_agent.space');
  if(!has_fin_agent()) schema_pending('022');
  $tab=in_array(get('tab'),['bons','encaissements','historique'],true)?get('tab'):'demandes'; $P=rep_period(); $myAg=(int)$me['agency_id'];
  $per=fn(string $c)=>" AND $c>=? AND $c<?+INTERVAL 1 DAY";
  $mine=q("SELECT m.status,COUNT(*) n,COALESCE(SUM(m.amount),0) t FROM cash_movements m WHERE m.kind='depense' AND m.user_id=? GROUP BY m.status",[uid()])->fetchAll(PDO::FETCH_UNIQUE);
  $rows=[]; $st=get('status');
  if($tab==='demandes'){
    $w=''; $p=[uid()]; if(in_array($st,['Brouillon','Demandée','Approuvée','Refusée','Décaissée','Clôturée'],true)){ $w=' AND m.status=?'; $p[]=$st; }
    $rows=q("SELECT m.*,d.name approver,(SELECT COUNT(*) FROM attachments a WHERE a.movement_id=m.id) files FROM cash_movements m LEFT JOIN users d ON d.id=m.decided_by
      WHERE m.kind='depense' AND m.user_id=?$w ORDER BY m.status='Brouillon' DESC,m.status='Refusée' DESC,m.id DESC LIMIT 300",$p)->fetchAll();
  } elseif($tab==='bons'){
    $rows=q("SELECT m.*,u.name requester,b.name disburser,(SELECT COUNT(*) FROM attachments a WHERE a.movement_id=m.id) files FROM cash_movements m JOIN users u ON u.id=m.user_id LEFT JOIN users b ON b.id=m.disbursed_by
      WHERE m.kind='depense' AND m.number IS NOT NULL AND m.agency_id=?".$per('m.disbursed_at').' ORDER BY m.disbursed_at DESC LIMIT 500',[$myAg,$P['from'],$P['to']])->fetchAll();
  } elseif($tab==='encaissements'){
    $rows=q("SELECT x.id,x.created_at,x.receipt_no,x.method,x.reference,x.amount,x.status,u.name cashier,COALESCE(qt.number,CONCAT('Vente #',x.sale_id)) doc FROM payments x JOIN users u ON u.id=x.user_id LEFT JOIN quotes qt ON qt.id=x.quote_id
      WHERE x.agency_id=?".$per('x.created_at').' ORDER BY x.id DESC LIMIT 500',[$myAg,$P['from'],$P['to']])->fetchAll();
  } else {
    $rows=q("SELECT l.created_at,l.action,l.details FROM audit_log l WHERE l.user_id=? AND (l.action LIKE 'cash.%' OR l.action LIKE 'refund.%' OR l.action LIKE 'finance.%')".$per('l.created_at').' ORDER BY l.id DESC LIMIT 500',[uid(),$P['from'],$P['to']])->fetchAll();
  }
  view('fin_agent',['tab'=>$tab,'P'=>$P,'mine'=>$mine,'rows'=>$rows,'status'=>$st,'canCreate'=>can('cash_exit.create'),'title'=>'Mon espace financier']);
  return;
}

/* ---------- Remboursements : demande → validation (autre personne) → remboursement en caisse ouverte (permission spécifique) ---------- */
if($r==='refunds' || $r==='refund'){
  need('refund.request','refund.approve','refund.disburse','finance.view');
  $on=refunds_on(); [$rw,$rp]=in_scope('x.agency_id');
  $avail=fn(int $pid)=>refundable($pid);
  if($r==='refunds'){
    if($isPost){
      if($a!=='request') go('refunds');
      if(!can('refund.request')) $deny('refund.request');
      if(!$on){ audit('refund.refused','remboursements désactivés'); flash('Les remboursements sont désactivés (paramètre financier).'); go('refunds'); }
      $p=q("SELECT x.* FROM payments x WHERE x.receipt_no=?$rw",[mb_strtoupper(post('receipt_no')),...$rp])->fetch(); $amt=int_post('amount'); $why=mb_substr(post('reason'),0,255);
      if(!$p||$p['status']!=='Validé') flash('Encaissement introuvable ou annulé : vérifiez le numéro de reçu.');
      elseif(is_string($id=refund_request((int)$p['id'],$amt,$why))) flash($id);   // même moteur que la demande depuis le reçu (app/finance.php)
      else { flash('Demande de remboursement enregistrée : elle doit être validée par un autre responsable.'); go("refund&id=$id"); }
      go('refunds');
    }
    $w=''; $p=$rp; if(isset(REFUND_LABELS[get('status')])){ $w=' AND x.status=?'; $p[]=get('status'); }
    if(!can('finance.view')&&!can('refund.approve')&&!can('refund.disburse')){ $w.=' AND x.requested_by=?'; $p[]=uid(); }
    view('refunds',['nav'=>$nav,'on'=>$on,'canReq'=>can('refund.request'),
      'rows'=>q("SELECT x.*,p.receipt_no,p.method pmethod,u.name requester FROM refunds x JOIN payments p ON p.id=x.payment_id JOIN users u ON u.id=x.requested_by WHERE 1=1$rw$w ORDER BY x.status='Demandé' DESC,x.status='Approuvé' DESC,x.id DESC LIMIT 300",$p)->fetchAll()]);
    return;
  }
  $x=q("SELECT x.*,p.receipt_no,p.amount pamount,p.method pmethod,p.created_at pdate,p.quote_id,p.sale_id,u.name requester,d.name decider,b.name disburser,a.name agency FROM refunds x JOIN payments p ON p.id=x.payment_id
    JOIN users u ON u.id=x.requested_by LEFT JOIN users d ON d.id=x.decided_by LEFT JOIN users b ON b.id=x.disbursed_by JOIN agencies a ON a.id=x.agency_id WHERE x.id=?$rw",[(int)(post('id')?:get('id')),...$rp])->fetch();
  if(!$x){ http_response_code(404); exit('Remboursement introuvable'); }
  $id=(int)$x['id']; $st=$x['status']; $mine=(int)$x['requested_by']===uid(); $sess=open_session();
  if(!$mine && !can('finance.view') && !can('refund.approve') && !can('refund.disburse')) $deny("refund #$id");
  if($isPost){
    if(!$on && $a!=='cancel'){ audit('refund.refused',"#$id remboursements désactivés"); flash('Les remboursements sont désactivés (paramètre financier).'); go("refund&id=$id"); }
    $note=mb_substr(post('note'),0,255);
    switch($a){
      case 'approve': case 'refuse':
        if(!can('refund.approve')) $deny("refund.approve #$id");
        if($st!=='Demandé'){ flash('Remboursement déjà traité.'); break; }
        if($mine){ audit('refund.refused',"#$id : demandeur"); flash('Séparation des tâches : vous ne pouvez pas valider votre propre demande.'); break; }
        if($a==='refuse' && $note===''){ flash('Le motif du refus est obligatoire.'); break; }
        if(q("UPDATE refunds SET status=?,decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Demandé'",[$a==='approve'?'Approuvé':'Refusé',uid(),$note?:null,$id])->rowCount()){
          audit($a==='approve'?'refund.approve':'refund.reject',"#$id ".fcfa($x['amount']).($note?" : $note":''));
          notify([$x['requested_by'],...($a==='approve'?array_keys(users_with('refund.disburse',(int)$x['agency_id'])):[])],"Remboursement #$id ".($a==='approve'?'validé':'refusé'),"refund&id=$id");
          flash($a==='approve'?'Remboursement validé : il peut être versé par un utilisateur habilité.':'Remboursement refusé.'); }
        break;
      case 'disburse':
        if(!can('refund.disburse')) $deny("refund.disburse #$id");
        if(!$sess){ flash('Ouvrez votre caisse avant de rembourser.'); break; }
        $method=in_array(post('method'),pay_methods(),true)?post('method'):''; $ref=mb_substr(trim(post('reference')),0,60);
        if($method===''){ flash('Moyen de remboursement non autorisé.'); break; }
        if($method!==CASH && $ref===''){ flash("Référence de transaction obligatoire pour un remboursement par $method."); break; }
        $db->beginTransaction();
        $y=q('SELECT * FROM refunds WHERE id=? FOR UPDATE',[$id])->fetch(); q('SELECT id FROM payments WHERE id=? FOR UPDATE',[$y['payment_id']]);
        $err=$y['status']!=='Approuvé'?'Remboursement non validé ou déjà versé.'
          :((int)$y['decided_by']===uid()||(int)$y['requested_by']===uid()?'Séparation des tâches : le remboursement est versé par une autre personne que le demandeur et le valideur.'
          :((int)$y['agency_id']!==(int)$sess['agency_id']?'Ce remboursement relève d’une autre agence.'
          :($method===CASH && (int)$y['amount']>session_totals((int)$sess['id'])['expected']?'Espèces insuffisantes en caisse.':null)));
        if($err){ $db->rollBack(); audit('refund.refused',"#$id : $err"); flash($err); break; }
        $no=next_doc_number('RB','refunds','number');
        q("UPDATE refunds SET status='Remboursé',number=?,method=?,reference=?,cash_session_id=?,disbursed_by=?,disbursed_at=NOW() WHERE id=? AND status='Approuvé'",[$no,$method,$ref?:null,$sess['id'],uid(),$id]);
        $db->commit();
        audit('refund.disburse',"$no #$id ".fcfa($y['amount'])." $method sur {$x['receipt_no']}"); notify([$x['requested_by'],$x['decided_by']],"Remboursement $no versé (".fcfa($y['amount']).")","refund&id=$id");
        flash("Remboursement $no versé."); break;
      case 'cancel':
        if(!in_array($st,['Demandé','Approuvé'],true)){ flash('Ce remboursement ne peut plus être annulé.'); break; }
        if(!$mine && !can('refund.approve')) $deny("refund.cancel #$id");
        if($note===''){ flash('Le motif d’annulation est obligatoire.'); break; }
        q("UPDATE refunds SET status='Annulé',decision_note=?,decided_by=COALESCE(decided_by,?),decided_at=COALESCE(decided_at,NOW()) WHERE id=? AND status IN('Demandé','Approuvé')",[$note,uid(),$id]);
        audit('refund.cancel',"#$id : $note");
        notify([$x['requested_by'],...($st==='Approuvé'?notify_perm('refund.disburse',(int)$x['agency_id']):notify_perm('refund.approve',(int)$x['agency_id']))],"Remboursement #$id annulé : ".mb_substr($note,0,150),"refund&id=$id"); flash('Remboursement annulé.'); break;
      default: flash('Action inconnue.');
    }
    go("refund&id=$id");
  }
  if(get('format')==='print'){ if($st!=='Remboursé') go("refund&id=$id"); audit('refund.print',$x['number']); }
  view('refund',['nav'=>$nav,'x'=>$x,'on'=>$on,'mine'=>$mine,'sess'=>$sess,'methods'=>pay_methods(),'avail'=>$avail((int)$x['payment_id']),'print'=>get('format')==='print',
    'history'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action LIKE 'refund.%' AND (l.details LIKE ? OR l.details LIKE ?) ORDER BY l.id",["#$id %","% #$id %"])->fetchAll()]);
  return;
}

/* ---------- Motifs de dépenses et paramètres financiers ---------- */
if($r==='finance_settings'){
  need('finance.settings');
  if($isPost){
    $cats=expense_categories(); $name=mb_substr(trim(str_replace(',',' ',post('name'))),0,60); $old=post('old');
    switch($a){
      case 'cat_add': case 'cat_enable':
        if($name===''){ flash('Libellé obligatoire.'); break; }
        if(in_array(mb_strtolower($name),array_map('mb_strtolower',$cats),true)){ flash('Ce motif existe déjà.'); break; }
        exp_cats_save([...$cats,$name]); audit('finance.expense_category',($a==='cat_add'?'ajout':'réactivation')." : $name"); flash('Motif de dépense '.($a==='cat_add'?'ajouté.':'réactivé.')); break;
      case 'cat_rename':
        if(!in_array($old,$cats,true)||$name===''){ flash('Motif introuvable ou libellé vide.'); break; }
        if($name!==$old && in_array(mb_strtolower($name),array_map('mb_strtolower',$cats),true)){ flash('Ce motif existe déjà.'); break; }
        exp_cats_save(array_map(fn($c)=>$c===$old?$name:$c,$cats)); audit('finance.expense_category',"renommage : $old → $name (les sorties existantes gardent « $old »)"); flash('Motif renommé pour les nouvelles sorties ; l’historique garde le libellé d’origine.'); break;
      case 'cat_disable':
        if(!in_array($old,$cats,true)){ flash('Motif introuvable.'); break; }
        if(count($cats)<2){ flash('Au moins un motif de dépense doit rester actif.'); break; }
        exp_cats_save(array_values(array_filter($cats,fn($c)=>$c!==$old))); audit('finance.expense_category',"désactivation : $old"); flash('Motif désactivé : il n’est plus proposé, l’historique est conservé.'); break;
      case 'refunds_toggle':
        $v=refunds_on()?'0':'1';
        q('INSERT INTO settings(k,v,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v),updated_by=VALUES(updated_by)',['finance.refunds',$v,uid()]);
        audit($v==='1'?'finance.refunds_on':'finance.refunds_off','Remboursements '.($v==='1'?'activés':'désactivés')); flash('Remboursements '.($v==='1'?'activés.':'désactivés.')); break;
      default: flash('Action inconnue.');
    }
    go('finance_settings');
  }
  $use=exp_cats_usage(); $cats=expense_categories();
  view('finance_settings',['nav'=>$nav,'cats'=>$cats,'use'=>$use,'off'=>array_values(array_diff(array_keys($use),$cats)),'refundsOn'=>refunds_on()]);
  return;
}

need('finance.view');

/* ---------- Tableau de bord financier ---------- */
if($r==='finance'){
  $P=fin_period(); $k=fin_kpis($P['from'],$P['to'],$ag); $c=fin_kpis($P['pfrom'],$P['pto'],$ag); $rec=fin_receivables($ag);
  [$sw,$sp]=fin_ag('s',$ag);
  $open=array_map(fn($s)=>$s+['t'=>session_totals((int)$s['id'])],q("SELECT s.*,u.name cashier,a.name agency FROM cash_sessions s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE s.status='Ouverte'$sw ORDER BY s.opened_at",$sp)->fetchAll());
  $ca=fin_cash_agency();
  $pend=q("SELECT SUM(m.status='Demandée') req,SUM(m.status='Approuvée') appr,COALESCE(SUM(CASE WHEN m.status='Approuvée' THEN ".(has_cash_exit()?'COALESCE(m.amount_authorized,m.amount)':'m.amount')." END),0) appr_t FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='depense'".($ag?" AND $ca=?":''),$ag?[$ag]:[])->fetch();
  view('finance',['nav'=>$nav,'P'=>$P,'k'=>$k,'c'=>$c,'agencies'=>$agencies,'open'=>$open,'pend'=>$pend,'refundsOn'=>refunds_on(),
    'rec'=>['n'=>count($rec),'due'=>array_sum(array_column($rec,'due')),'partial'=>count(array_filter($rec,fn($x)=>(int)$x['paid']>0)),'old'=>count(array_filter($rec,fn($x)=>$x['age']>60))],
    'refundsPending'=>(int)q("SELECT COUNT(*) FROM refunds x WHERE x.status IN('Demandé','Approuvé')".fin_ag('x',$ag)[0],fin_ag('x',$ag)[1])->fetchColumn(),
    'anomalies'=>array_sum(array_map(fn($x)=>count($x[2]),fin_controls($ag))),'title'=>'Tableau de bord financier'.$agLabel()]);
  return;
}

/* ---------- Recettes : ventes comptoir validées et dossiers passés en commande (payés ou non) ---------- */
if($r==='finance_revenue'){
  $P=fin_period(); [$aw,$ap]=fin_ag('x',$ag);
  $rows=[...q("SELECT x.created_at d,'Vente comptoir' type,CONCAT('Vente #',x.id) ref,c.name customer,x.total,".paid_sql('x.id','sale_id')." paid,NULL qid FROM sales x LEFT JOIN customers c ON c.id=x.customer_id
      WHERE x.status='Validée' AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY$aw",[$P['from'],$P['to'],...$ap])->fetchAll(),
    ...q("SELECT o.d,'Commande' type,x.number ref,c.name customer,x.total,".paid_sql('x.id')." paid,x.id qid FROM quotes x JOIN customers c ON c.id=x.customer_id JOIN ".fin_orders_sql()." o ON o.qid=x.id
      WHERE x.status IN(".qmarks(FIN_ORDER_STATUSES).") AND o.d>=? AND o.d<?+INTERVAL 1 DAY$aw",[...FIN_ORDER_STATUSES,$P['from'],$P['to'],...$ap])->fetchAll()];
  usort($rows,fn($a,$b)=>strcmp((string)$b['d'],(string)$a['d']));
  $sec=['recettes'=>['title'=>'Recettes du '.$P['from'].' au '.$P['to'],'head'=>['Date','Origine','Référence','Client','Montant','Encaissé (net)','Reste dû','Statut de paiement'],'money'=>[4,5,6],
    'rows'=>array_map(fn($x)=>[substr($x['d'],0,16),$x['type'],$x['ref'],$x['customer']??'—',(int)$x['total'],(int)$x['paid'],max(0,(int)$x['total']-(int)$x['paid']),pay_status((int)$x['total'],(int)$x['paid'])],$rows)]];
  $export('Recettes'.$agLabel(),$sec,"recettes-{$P['from']}-{$P['to']}");
  view('finance_list',['nav'=>$nav,'title'=>'Recettes','hint'=>'Recettes = activité facturable de la période (ventes comptoir validées, dossiers passés en commande à la date de confirmation), qu’elles soient encaissées ou non. Les encaissements sont suivis séparément.',
    'P'=>$P,'agencies'=>$agencies,'route'=>'finance_revenue','sections'=>$sec,'links'=>array_map(fn($x)=>$x['qid']?"quote&id={$x['qid']}":null,$rows),'filters'=>'']);
  return;
}

/* ---------- Mouvements de trésorerie : encaissements, remboursements, dépenses, apports (références conservées) ---------- */
if($r==='finance_flows'){
  $P=fin_period(); $type=in_array(get('type'),['encaissement','remboursement','depense','apport'],true)?get('type'):'';
  $rows=fin_flows($P['from'],$P['to'],$ag,$type);
  $in=array_sum(array_column($rows,'in')); $out=array_sum(array_column($rows,'out'));
  $sec=['flux'=>['title'=>"Mouvements du {$P['from']} au {$P['to']} · entrées ".fcfa($in).' · sorties '.fcfa($out).' · solde '.fcfa($in-$out),'head'=>['Date','Type','Référence','Libellé','Entrée','Sortie','Statut','Par','Agence'],'money'=>[4,5],
    'rows'=>array_map(fn($x)=>[substr((string)$x['d'],0,16),$x['type'],$x['ref'],$x['label'],$x['in'],$x['out'],$x['status'],$x['who'],$x['agency']],$rows)]];
  $export('Mouvements financiers'.$agLabel(),$sec,"mouvements-{$P['from']}-{$P['to']}");
  $f='<label>Type<select name="type"><option value="">Tous</option>'; foreach(['encaissement'=>'Encaissements','remboursement'=>'Remboursements','depense'=>'Dépenses','apport'=>'Apports de caisse'] as $v=>$l) $f.='<option value="'.$v.'"'.($type===$v?' selected':'').'>'.$l.'</option>'; $f.='</select></label>';
  view('finance_list',['nav'=>$nav,'title'=>'Mouvements financiers','hint'=>'Journal de trésorerie : chaque ligne garde sa pièce d’origine (reçu RC, bon BSC, remboursement RB). Les encaissements annulés restent visibles, sans montant.',
    'P'=>$P,'agencies'=>$agencies,'route'=>'finance_flows','sections'=>$sec,'links'=>array_column($rows,'link'),'filters'=>$f]);
  return;
}

/* ---------- Créances clients et paiements partiels ---------- */
if($r==='finance_receivables'){
  $filter=in_array(get('state'),['partial','unpaid'],true)?get('state'):''; $rows=fin_receivables($ag,$filter);
  $sec=['creances'=>['title'=>count($rows).' document(s) · reste dû '.fcfa(array_sum(array_column($rows,'due'))),'head'=>['Document','Client','Téléphone','Date','Ancienneté','Total','Encaissé (net)','Reste dû','Statut','Dernier paiement'],'money'=>[5,6,7],
    'rows'=>array_map(fn($x)=>[$x['ref'],$x['customer']??'—',$x['phone']??'',substr($x['created_at'],0,10),$x['age'].' j ('.fin_age_bucket($x['age']).')',(int)$x['total'],(int)$x['paid'],$x['due'],$x['state'],$x['last_pay']?substr($x['last_pay'],0,10):'—'],$rows)]];
  $export('Créances clients'.$agLabel(),$sec,'creances-'.date('Y-m-d'));
  $f='<label>Statut<select name="state"><option value="">Toutes les créances</option><option value="partial"'.($filter==='partial'?' selected':'').'>Paiements partiels</option><option value="unpaid"'.($filter==='unpaid'?' selected':'').'>Non payées</option></select></label>';
  view('finance_list',['nav'=>$nav,'title'=>'Créances et paiements partiels','hint'=>'Situation à date (montants nets des remboursements). Les paiements s’enregistrent dans « Soldes à encaisser » par un caissier, caisse ouverte : aucun encaissement n’est saisi ici.',
    'P'=>null,'agencies'=>$agencies,'route'=>'finance_receivables','sections'=>$sec,'links'=>array_map(fn($x)=>$x['kind']==='quote'?"quote&id={$x['id']}":null,$rows),'filters'=>$f,'extraLink'=>can('payments.record')?['dues','Soldes à encaisser']:null]);
  return;
}

/* ---------- Dépenses : sorties de caisse par motif, demandes en cours, bons ---------- */
if($r==='finance_expenses'){
  $P=fin_period(); $s=fin_sections($P,$ag,['depenses','bons']); $ca=fin_cash_agency();
  $pending=q("SELECT m.id,m.created_at,m.status,m.category,m.beneficiary,m.amount,u.name requester FROM cash_movements m LEFT JOIN cash_sessions cs ON cs.id=m.cash_session_id JOIN users u ON u.id=m.user_id
    WHERE m.kind='depense' AND m.status IN('Demandée','Approuvée')".($ag?" AND $ca=?":'').' ORDER BY m.id',$ag?[$ag]:[])->fetchAll();
  $s=['attente'=>['title'=>'Demandes de sortie de caisse en cours','head'=>['Demande','Date','Statut','Motif','Bénéficiaire','Montant demandé','Demandeur'],'money'=>[5],
    'rows'=>array_map(fn($x)=>['#'.$x['id'],substr($x['created_at'],0,16),$x['status']==='Demandée'?'En attente de validation':'Autorisée · à décaisser',$x['category']??'—',$x['beneficiary']??'—',(int)$x['amount'],$x['requester']],$pending)]]+$s;
  $export('Dépenses'.$agLabel(),$s,"depenses-{$P['from']}-{$P['to']}");
  view('finance_list',['nav'=>$nav,'title'=>'Dépenses et bons de sortie de caisse','hint'=>'Les demandes se valident dans « Bons de sortie de caisse » (jamais par le demandeur) et se décaissent par un caissier en caisse ouverte. Seules les sorties décaissées sont des dépenses.',
    'P'=>$P,'agencies'=>$agencies,'route'=>'finance_expenses','sections'=>$s,'links'=>[],'filters'=>'','extraLink'=>['cash_vouchers','Bons de sortie de caisse']]);
  return;
}

/* ---------- Rapports financiers comparés ---------- */
if($r==='finance_reports'){
  $P=fin_period(); $want=array_values(array_intersect(array_keys(FIN_SECTIONS),(array)($_GET['sec']??array_keys(FIN_SECTIONS))));
  $sections=fin_sections($P,$ag,$want?:['synthese']);
  $title='Rapport financier du '.$P['from'].' au '.$P['to'].$agLabel();
  $export($title,$sections,"bms-finance-{$P['from']}-{$P['to']}");
  $extra='<label>Comparer à<select name="compare"><option value="prev">Période précédente</option><option value="n1"'.($P['cmp']==='n1'?' selected':'').'>Même période N-1</option></select></label><fieldset class="perm-group grow"><legend>Sections</legend>';
  foreach(FIN_SECTIONS as $k=>$l) $extra.='<label class="check"><input type="checkbox" name="sec[]" value="'.$k.'"'.(in_array($k,$want,true)?' checked':'').'> '.e($l).'</label>'; $extra.='</fieldset>';
  view('report',['navFile'=>'_fin_nav','nav'=>$nav,'title'=>$title,'sections'=>$sections,'route'=>'finance_reports','filters'=>['from'=>$P['from'],'to'=>$P['to'],'compare'=>$P['cmp'],'sec'=>$want],'agencies'=>$agencies,'canExport'=>can('finance.export'),'extraForm'=>$extra]);
  return;
}

/* ---------- Contrôles de cohérence ---------- */
if($r==='finance_controls'){
  view('finance_controls',['nav'=>$nav,'checks'=>fin_controls($ag),'agencies'=>$agencies,'title'=>'Contrôles de cohérence'.$agLabel()]);
  return;
}
http_response_code(404); exit('Page introuvable');
