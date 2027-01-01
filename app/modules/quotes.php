<?php
/* Devis et commandes : routes quotes, quote, quote_new, quote_edit (reçus et factures : pos.php). */
if(!module_on('quotes')){ audit('access.denied',"$r [module quotes]"); http_response_code(403); exit('Accès refusé'); }
$me=user();
$svc=[]; foreach(q('SELECT * FROM services WHERE active=1 ORDER BY name')->fetchAll() as $s) $svc[$s['id']]=$s;
$deny=function(string $what) use($r): never { audit('access.denied',"$r $what"); http_response_code(403); exit('Accès refusé'); };

need('quotes.manage','quotes.view_all','tracking.view','payments.view');
$amounts=see_amounts();
/** Notification sur un devis : lien vers le devis pour qui peut l'ouvrir (auteur, affecté, vue complète de l'agence), sinon $alt. */
$qNotify=function(array $qt,array $users,string $msg,?string $alt=null): void {
  $ag=(int)$qt['agency_id'];
  $see=array_flip(array_merge([(int)$qt['user_id'],(int)$qt['assigned_to']],notify_perm('quotes.view_all',$ag),notify_perm('tracking.view',$ag),notify_perm('payments.view',$ag)));
  $in=[]; $out=[]; foreach($users as $u){ $u=(int)$u; if($u>0){ if(isset($see[$u])) $in[]=$u; else $out[]=$u; } }
  notify($in,$msg,"quote&id={$qt['id']}"); notify(array_diff($out,$in),$msg,$alt);
};

/* ---------- Création et révision ---------- */
if($r==='quote_new' || $r==='quote_edit'){
  need('quotes.manage');
  $qt=null; $req=null;
  if($r==='quote_edit'){
    $qt=quote_load((int)($_GET['id']??post('id')));
    if(!$qt) { http_response_code(404); exit('Devis introuvable'); }
    if(!quote_mine($qt)) $deny("quote.edit #{$qt['id']}");
    if(quote_locked($qt)){ audit('quote.edit_refused',qnum($qt)." ({$qt['status']})"); flash("Le devis est « {$qt['status']} » : il ne peut plus être modifié. Toute évolution passe par un nouveau devis."); go("quote&id={$qt['id']}"); }
  } elseif((int)get('request')||(int)post('request_id')){
    $req=request_load((int)(get('request')?:post('request_id')));
    if(!$req || (!can('requests.view_all') && $req['assigned_to']!=uid() && !is_super())) $deny('quote.new request');
  }
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $lines=posted_lines($svc); $T=quote_totals($lines,int_post('discount')); $disc=$T['disc'];
    if($disc>0 && !can('quotes.discount')){ audit('access.denied','quote.discount'); flash('Vous n’êtes pas autorisé à accorder une remise.'); go($qt?"quote_edit&id={$qt['id']}":'quote_new'); }
    if(!$lines){ flash('Ajoutez au moins une prestation avec une quantité.'); go($qt?"quote_edit&id={$qt['id']}":'quote_new'.($req?"&request={$req['id']}":'')); }
    if($qt && post('reason')===''){ flash('Indiquez le motif de la révision : il est conservé dans l’historique des versions.'); go("quote_edit&id={$qt['id']}"); }
    $db->beginTransaction();
    try{
      if($qt){
        $v=(int)$qt['version']+1;
        q("UPDATE quotes SET subtotal=?,discount=?,tax_rate=?,tax=?,total=?,version=?,approved_by=NULL,approved_at=NULL,submitted_at=NULL,status='Brouillon',sent_at=NULL WHERE id=?",[$T['sub'],$disc,$T['rate'],$T['tax'],$T['total'],$v,$qt['id']]);
        quote_write_lines((int)$qt['id'],$v,$lines,$T,post('reason'));
        $db->commit();
        audit('quote.revise',qnum($qt)." v$v : ".fcfa($qt['total']).' → '.fcfa($T['total']).' ('.post('reason').')');
        interaction((int)$qt['customer_id'],'note','Devis '.qnum($qt)." révisé (version $v) : ".post('reason'),$qt['request_id']?(int)$qt['request_id']:null,(int)$qt['id']);
        flash("Version $v enregistrée. Le devis repasse en brouillon".(needs_approval(['total'=>$T['total'],'subtotal'=>$T['sub'],'discount'=>$disc])?' et doit être approuvé avant envoi.':'.'));
        go("quote&id={$qt['id']}");
      }
      $cid=$req?(int)$req['customer_id']:(int)post('customer_id');
      if($cid && !customer_load($cid)) throw new DomainException('Client introuvable.');
      if(!$cid){ if(!post('customer')) throw new DomainException('Choisissez un client existant ou saisissez un nouveau nom.'); $cid=customer_create(post('customer'),post('phone'),'','prospect',(int)post('person_id')); }
      $num=next_quote_number();
      q('INSERT INTO quotes(agency_id,customer_id,user_id,assigned_to,request_id,number,subtotal,discount,tax_rate,tax,total) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$req['agency_id']??$me['agency_id'],$cid,$me['id'],$me['id'],$req['id']??null,$num,$T['sub'],$disc,$T['rate'],$T['tax'],$T['total']]);
      $qid=(int)$db->lastInsertId(); quote_write_lines($qid,1,$lines,$T,'Version initiale');
      if($req) request_set_status((int)$req['id'],'Devis élaboré',$num);
      $db->commit();
      audit('quote.create',"$num ".fcfa($T['total']).($disc?' remise '.fcfa($disc):'').($T['tax']?' dont '.tax_label().' '.fcfa($T['tax']):''));
      interaction($cid,'note',"Devis $num élaboré",$req['id']??null,$qid);
      if($req) notify([$req['created_by']],"Demande #{$req['id']} : devis $num élaboré","request&id={$req['id']}");
      go("quote&id=$qid");
    } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
    catch(PDOException $x){ if($db->inTransaction()) $db->rollBack(); flash('Échec de l’enregistrement du devis, rien n’a été modifié.'); }
    go($qt?"quote_edit&id={$qt['id']}":'quote_new'.($req?"&request={$req['id']}":''));
  }
  [$cw,$cp]=in_scope('agency_id');
  view('quote_form',['qt'=>$qt,'req'=>$req,'svc'=>$svc,'items'=>$qt?q('SELECT * FROM quote_items WHERE quote_id=?',[$qt['id']])->fetchAll():[],
    'customers'=>$qt||$req?[]:q("SELECT id,name,phone FROM customers WHERE 1=1$cw ORDER BY name LIMIT 500",$cp)->fetchAll(),
    'threshold'=>quote_threshold(),'maxDisc'=>quote_max_discount(),'taxRate'=>tax_rate(),
    'acts'=>q('SELECT id,name FROM activities ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR)]);
  return;
}

/* ---------- PDF et impression du devis (montants : réservé aux profils autorisés) ---------- */
if($r==='quote_pdf' || $r==='quote_print'){
  $qt=quote_load((int)get('id'));
  if(!$qt){ http_response_code(404); exit('Devis introuvable'); }
  if(!$amounts) $deny('quote.document '.qnum($qt));
  $items=q('SELECT * FROM quote_items WHERE quote_id=?',[$qt['id']])->fetchAll();
  $company=q('SELECT name FROM companies WHERE id=1')->fetchColumn() ?: 'Busy Multi Services';
  $draft=$qt['status']==='Brouillon'; $valid=date('Y-m-d',strtotime(substr($qt['sent_at']??$qt['created_at'],0,10).' +'.setting_int('quotes.validity_days',30,1,365).' day'));
  audit($r==='quote_pdf'?'quote.pdf':'quote.print',qnum($qt)." v{$qt['version']}");
  if($r==='quote_print'){ view('quote_print',['qt'=>$qt,'items'=>$items,'company'=>$company,'draft'=>$draft,'valid'=>$valid]); return; }
  $tot=[['Sous-total HT',(int)$qt['subtotal']]];
  if($qt['discount']) $tot[]=['Remise',-(int)$qt['discount']];
  if($qt['tax']) $tot[]=[tax_label().' '.rtrim(rtrim(number_format((float)$qt['tax_rate'],2,',',''),'0'),',').' %',(int)$qt['tax']];
  $tot[]=['TOTAL TTC',(int)$qt['total']];
  $sections=[
    ['title'=>$company.' - '.setting('company.address').' - '.setting('company.phone'),'head'=>['Client','Commercial','Date','Validité'],'money'=>[],
     'rows'=>[[$qt['customer'].($qt['phone']?' ('.$qt['phone'].')':''),$qt['assignee']??$qt['author'],substr($qt['created_at'],0,10),"jusqu'au $valid"]]],
    ['title'=>'Prestations','head'=>['Désignation','Quantité','Prix unitaire HT','Total HT'],'money'=>[2,3],'rows'=>array_map(fn($i)=>[$i['label'],(int)$i['qty'],(int)$i['unit_price'],$i['qty']*$i['unit_price']],$items)],
    ['title'=>'Totaux','head'=>['',''],'money'=>[1],'rows'=>$tot]];
  if($draft) array_unshift($sections,['title'=>'BROUILLON - document non transmis, sans valeur contractuelle','head'=>[''],'money'=>[],'rows'=>[]]);
  export_pdf('Devis '.qnum($qt).' (version '.$qt['version'].')',$sections,qnum($qt).'-v'.$qt['version'],get('dl')!=='1');
}

/* ---------- Actions sur un devis ---------- */
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $qt=quote_load((int)post('id'));
  if(!$qt){ http_response_code(404); exit('Devis introuvable'); }
  $back="quote&id={$qt['id']}"; $num=qnum($qt); $st=$qt['status']; $cid=(int)$qt['customer_id']; $rid=$qt['request_id']?(int)$qt['request_id']:null;
  $set=function(string $to,string $extra='',array $p=[]) use($qt,$num,$st){ q("UPDATE quotes SET status=?$extra WHERE id=? AND status=?",[$to,...$p,$qt['id'],$st]); audit('quote.status',"#{$qt['id']} $num : $st → $to"); };
  switch($a){
    case 'approve':
      if(!can('quotes.approve')) $deny("quote.approve $num");
      if($st!=='Brouillon'||$qt['approved_by']) flash('Rien à approuver.');
      elseif($qt['user_id']==uid()){ audit('quote.approve_refused',"$num : auteur"); flash('Séparation des tâches : l’auteur d’un devis ne peut pas l’approuver lui-même.'); }
      else { q('UPDATE quotes SET approved_by=?,approved_at=NOW() WHERE id=?',[uid(),$qt['id']]); audit('quote.approve',"$num v{$qt['version']} ".fcfa($qt['total'])); $qNotify($qt,[$qt['user_id'],$qt['assigned_to']],"Devis $num approuvé : vous pouvez le transmettre au client"); flash('Devis approuvé : il peut être transmis au client.'); }
      break;
    case 'submit': // transmission au responsable pour validation hiérarchique
      if(!quote_mine($qt)) $deny("quote.submit $num");
      if($st!=='Brouillon'||$qt['approved_by']||!needs_approval($qt)) flash('Ce devis ne nécessite pas de validation.');
      elseif($qt['submitted_at']) flash('Déjà soumis, en attente de validation.');
      else { q('UPDATE quotes SET submitted_at=NOW() WHERE id=?',[$qt['id']]); audit('quote.submit',"$num v{$qt['version']} ".fcfa($qt['total'])); $qNotify($qt,notify_perm('quotes.approve',(int)$qt['agency_id']),"Devis $num à approuver : ".fcfa($qt['total'])." ({$qt['customer']})"); flash('Devis soumis au responsable pour validation.'); }
      break;
    case 'feedback': // retour client sans décision (questions, négociation…)
      if(!quote_mine($qt)) $deny("quote.feedback $num");
      if(post('content')==='') flash('Saisissez le retour du client.');
      else { interaction($cid,isset(INTERACTION_KINDS[post('kind')])?post('kind'):'appel','Retour client sur '.$num.' : '.post('content'),$rid,(int)$qt['id']); audit('quote.feedback',"$num"); flash('Retour client enregistré.'); }
      break;
    case 'send':
      if(!quote_mine($qt)) $deny("quote.send $num");
      if($st!=='Brouillon') flash('Seul un brouillon peut être transmis.');
      elseif(needs_approval($qt) && !$qt['approved_by']) flash('Ce devis dépasse le seuil ou la remise autorisée : il doit être approuvé avant transmission.');
      else { $set('Devis envoyé',',sent_at=NOW()'); interaction($cid,post('channel')&&isset(INTERACTION_KINDS[post('channel')])?post('channel'):'email',"Devis $num transmis au client",$rid,(int)$qt['id']); flash('Devis transmis au client.'); }
      break;
    case 'accept':
      if(!quote_mine($qt)) $deny("quote.accept $num");
      if($st!=='Devis envoyé') flash('Le devis doit d’abord être transmis au client.');
      else { $set('Accepté',',decided_at=NOW()'); q("UPDATE customers SET kind='client' WHERE id=?",[$cid]); if($rid) request_set_status($rid,'Gagnée',$num); interaction($cid,'note',"Devis $num accepté par le client",$rid,(int)$qt['id']);
        $qNotify($qt,[$qt['user_id'],$qt['assigned_to'],...($rid?[(int)q('SELECT created_by FROM requests WHERE id=?',[$rid])->fetchColumn()]:[])],"Devis $num accepté par le client : à convertir en commande",$rid?"request&id=$rid":null); flash('Devis accepté. Convertissez-le en commande pour lancer la production.'); }
      break;
    case 'refuse':
      if(!quote_mine($qt)) $deny("quote.refuse $num");
      if(!in_array($st,Q_PENDING,true)) flash('Seul un devis en attente peut être refusé.');
      elseif(post('reason')==='') flash('Le motif du refus est obligatoire.');
      else { $set(Q_REFUSED,',decided_at=NOW(),refusal_reason=?',[mb_substr(post('reason'),0,255)]); if($rid) request_set_status($rid,'Perdue',$num); interaction($cid,'note',"Devis $num refusé : ".post('reason'),$rid,(int)$qt['id']);
        $qNotify($qt,[$qt['user_id'],$qt['assigned_to'],...($rid?[(int)q('SELECT created_by FROM requests WHERE id=?',[$rid])->fetchColumn()]:[])],"Devis $num refusé : ".mb_substr(post('reason'),0,150),$rid?"request&id=$rid":null); flash('Refus enregistré.'); }
      break;
    case 'advance': // Accepté → Commande confirmée (conversion en dossier de commande) → production → Prête ; Livrée → Terminée
      if(!quote_mine($qt)) $deny("quote.advance $num");
      $i=array_search($st,QUOTE_STATUSES,true);
      if($i===false || $i<2 || $st==='Prête' || !isset(QUOTE_STATUSES[$i+1])) flash('Étape non disponible ici.');
      elseif($i>=3 && $st!=='Livrée' && has_production() && q("SELECT 1 FROM productions WHERE quote_id=? AND status<>'Annulée'",[$qt['id']])->fetchColumn()) flash('Un bon de production est actif : l’avancement est piloté par la production.');
      else { $set(QUOTE_STATUSES[$i+1]); if($st==='Accepté') interaction($cid,'note',"Devis $num converti en commande",$rid,(int)$qt['id']);
        if($st==='Accepté' && has_production() && module_on('production')) notify(notify_perm('production.manage',(int)$qt['agency_id']),"Commande $num confirmée ({$qt['customer']}) : bon de production à établir","production_new&quote={$qt['id']}"); flash('Statut : '.QUOTE_STATUSES[$i+1].'.'); }
      break;
    case 'deliver':
      if(!can('orders.deliver') && !quote_mine($qt)) $deny("quote.deliver $num");
      if($st!=='Prête') flash('Seule une commande prête peut être retirée ou livrée.');
      elseif(post('delivered_to')==='') flash('Indiquez le nom de la personne qui retire ou réceptionne.');
      else { $due=$qt['total']-$qt['paid']; $mode=post('mode')==='livraison'?'livraison':'retrait';
        if(has_deliveries()){ // remise immédiate = bon de livraison « Livré » pour tout le reste à livrer (018)
          try{ [$did,$bl]=dlv_create($qt,array_map(fn($l)=>$l['remaining'],dlv_remaining((int)$qt['id'])),['mode'=>$mode],['receiver'=>post('delivered_to')]); }
          catch(DomainException $x){ flash($x->getMessage()); break; }
          if(q('SELECT status FROM quotes WHERE id=?',[$qt['id']])->fetchColumn()!=='Livrée'){ flash("Bon $bl enregistré : une autre remise reste ouverte sur cette commande."); break; }
        } else { $set('Livrée',',delivered_to=?,delivered_at=NOW()',[mb_substr(post('delivered_to'),0,120)]);
          if(has_production()) foreach(q("SELECT id FROM productions WHERE quote_id=? AND status='Transmise'",[$qt['id']])->fetchAll(PDO::FETCH_COLUMN) as $pid){ q("UPDATE productions SET status='Livrée',delivered_at=NOW() WHERE id=?",[$pid]); prod_event((int)$pid,'livraison',($mode==='livraison'?'Livraison':'Retrait').' confirmé(e), remis à '.post('delivered_to')); } }
        if($due>0) audit('quote.deliver_unpaid',"$num solde restant ".fcfa($due));
        interaction($cid,'visite',($mode==='livraison'?'Livraison':'Retrait')." de la commande $num par ".post('delivered_to').($due>0?' (solde restant dû)':''),$rid,(int)$qt['id']);
        $qNotify($qt,[$qt['user_id'],$qt['assigned_to']],"Commande $num remise ".($mode==='livraison'?'(livraison)':'(retrait)').' à '.mb_substr(post('delivered_to'),0,120).($due>0?' : solde '.fcfa($due).' restant dû':''));
        if($due>0) $qNotify($qt,array_diff(notify_perm('payments.record',(int)$qt['agency_id']),[(int)$qt['user_id'],(int)$qt['assigned_to']]),"Commande $num remise avec un solde de ".fcfa($due)." à encaisser ({$qt['customer']})");
        flash('Retrait / livraison enregistré'.(isset($bl)?" : bon de livraison $bl.":'.')); }
      break;
    case 'assign':
      if(!can('quotes.view_all')||!can('quotes.manage')) $deny("quote.assign $num");
      $to=(int)post('user_id');
      if(!isset(users_with('quotes.manage',(int)$qt['agency_id'])[$to])) flash('Commercial invalide.');
      else { q('UPDATE quotes SET assigned_to=? WHERE id=?',[$to,$qt['id']]); audit('quote.assign',"$num → #$to"); notify([$to],"Devis $num vous est affecté ({$qt['customer']})","quote&id={$qt['id']}"); flash('Devis affecté.'); }
      break;
    case 'pay':
      if(!can_collect()) $deny("payment.record $num");
      if(!pay_token_take("due-quote-{$qt['id']}",post('token'))){ flash('Formulaire déjà soumis ou expiré : vérifiez les paiements avant de recommencer.'); break; }
      $db->beginTransaction();
      try{
        if(has_receipts()){ $rid=receipt_collect('quote',(int)$qt['id'],pay_splits_post(),0,post('token'),post('note')); $pid=receipt_first_payment($rid); $got=(int)q('SELECT amount FROM receipts WHERE id=?',[$rid])->fetchColumn(); }
        else { $pid=record_payment('quote',(int)$qt['id'],int_post('amount'),post('method'),post('reference'),post('token')); $got=int_post('amount'); }
        $db->commit(); $qNotify($qt,[$qt['user_id'],$qt['assigned_to']],"Paiement reçu sur $num : ".fcfa($got)); flash('Paiement enregistré.'); go("receipt&id=$pid"); }
      catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
      catch(PDOException){ if($db->inTransaction()) $db->rollBack(); flash('Paiement refusé (doublon ou erreur) : rien n’a été enregistré.'); }
      break;
    default: flash('Action inconnue.');
  }
  go($back);
}

/* ---------- Consultation ---------- */
if($r==='quote'){
  $qt=quote_load((int)get('id'));
  if(!$qt){ http_response_code(404); exit('Devis introuvable'); }
  view('quote',['qt'=>$qt,'amounts'=>$amounts,'mine'=>quote_mine($qt),'items'=>q('SELECT * FROM quote_items WHERE quote_id=?',[$qt['id']])->fetchAll(),
    'feedbacks'=>q('SELECT i.*,u.name FROM interactions i JOIN users u ON u.id=i.user_id WHERE i.quote_id=? ORDER BY i.id DESC',[$qt['id']])->fetchAll(),
    'versions'=>$amounts?q('SELECT v.*,u.name FROM quote_versions v JOIN users u ON u.id=v.user_id WHERE quote_id=? ORDER BY version DESC',[$qt['id']])->fetchAll():[],
    'payments'=>can('payments.view')||can('payments.record')||$amounts?q('SELECT p.*,u.name FROM payments p JOIN users u ON u.id=p.user_id WHERE p.quote_id=? ORDER BY p.id',[$qt['id']])->fetchAll():[],
    'payToken'=>can_collect()?pay_token("due-quote-{$qt['id']}"):'','files'=>has_production()?q('SELECT a.*,u.name uploader FROM attachments a JOIN users u ON u.id=a.user_id WHERE a.quote_id=? ORDER BY a.id',[$qt['id']])->fetchAll():[],
    'production'=>has_production()?q("SELECT id,number,status FROM productions WHERE quote_id=? AND status<>'Annulée' ORDER BY id DESC LIMIT 1",[$qt['id']])->fetch():null,
    'deliveries'=>has_deliveries()?q('SELECT id,number,status FROM deliveries WHERE quote_id=? ORDER BY id',[$qt['id']])->fetchAll():[],
    'invoiceId'=>q('SELECT id FROM invoices WHERE quote_id=?',[$qt['id']])->fetchColumn(),
    'history'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.action LIKE 'quote.%' OR l.action LIKE 'payment.%') AND (l.details LIKE ? OR l.details LIKE ?) ORDER BY l.id DESC LIMIT 50",['#'.$qt['id'].' %',qnum($qt).'%'])->fetchAll(),
    'sellers'=>can('quotes.view_all')&&can('quotes.manage')?users_with('quotes.manage',(int)$qt['agency_id']):[],
    'needsApproval'=>needs_approval($qt)]);
} else {
  [$w,$p]=quote_scope();
  if(get('status')!==''){ $w.=' AND q.status=?'; $p[]=get('status'); }
  if(get('s')!==''){ $w.=' AND (q.number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)'; $s='%'.addcslashes(get('s'),'%_').'%'; array_push($p,$s,$s,$s); }
  if((int)get('agent')){ $w.=' AND (q.user_id=? OR q.assigned_to=?)'; array_push($p,(int)get('agent'),(int)get('agent')); }
  if(get('todo')==='approve'){ $w.=" AND q.status='Brouillon' AND q.approved_by IS NULL AND (q.total>=? OR q.discount*100>q.subtotal*?)"; array_push($p,quote_threshold(),quote_max_discount()); }
  if(get('todo')==='due' && has_payments()){ $w.=' AND q.status IN('.qmarks(q_accepted()).') AND q.total>'.paid_sql('q.id'); array_push($p,...q_accepted()); }
  view('quotes',['amounts'=>$amounts,'list'=>q("SELECT q.*,c.name customer,COALESCE(au.name,u.name) agent,".paid_sql('q.id')." paid FROM quotes q JOIN customers c ON c.id=q.customer_id JOIN users u ON u.id=q.user_id LEFT JOIN users au ON au.id=q.assigned_to WHERE 1=1$w ORDER BY q.id DESC LIMIT 200",$p)->fetchAll(),
    'agents'=>can('quotes.view_all')?users_with('quotes.manage'):[]]);
}
