<?php
/* Caisse / POS : routes pos (vente), register (session, journal, clôture, sorties), transactions (historique, annulation),
   dues (soldes à encaisser), invoice (factures), receipt (reçus thermiques). Écritures financières : app/finance.php uniquement. */
$me=user(); $ag=(int)$me['agency_id']; $sess=open_session(); $sup=can('cash.supervise');
$deny=function(string $w): never { audit('access.denied',($GLOBALS['r']??'')." $w"); http_response_code(403); exit('Accès refusé'); };
[$aw,$ap]=in_scope('agency_id');
$company=q('SELECT name FROM companies WHERE id=1')->fetchColumn() ?: 'Busy Multi Services';

/* ---------- Reçu (format ticket thermique 80 mm) ---------- */
if($r==='receipt'){
  need('pos.use','payments.view','payments.record','cash.supervise','payments.collect_limited','finance.view');
  // Accueil (encaissement plafonné, sans accès aux montants) : seulement les reçus qu'il a lui-même émis
  $ownOnly=receipt_own_only();
  if(get('rid')!=='' && has_receipts()) $_GET['id']=(string)receipt_first_payment((int)get('rid'));   // adresse par numéro de reçu
  $p=receipt_pay_row((int)get('id'),str_replace('agency_id','p.agency_id',$aw).($ownOnly?' AND p.user_id=?':''),[...$ap,...($ownOnly?[uid()]:[])]);
  if(!$p){ http_response_code(404); exit('Reçu introuvable'); }
  /* Reçu centralisé (027) : toutes les lignes de l'opération, données figées à l'émission (total, déjà payé, remis, monnaie rendue) */
  if(has_receipts() && $p['receipt_id']){
    $a4=get('format')==='a4'; $D=receipt_sheet_data($p,$a4); $R=$D['R'];
    /* DUPLICATA : le même format a déjà été imprimé (le ticket puis la feuille A4 d'une même opération restent deux originaux).
       Seule l'impression (bouton « Imprimer » : &print=1) est comptée et journalisée ; l'aperçu (après l'encaissement, changement de format,
       rechargement) ne l'est pas et ne s'imprime pas (CSS). print_count compte les impressions, chacune journalisée avec son format. */
    $fmt=$a4?'A4':'80 mm'; $pr=get('print')==='1';
    $dup=(bool)q("SELECT 1 FROM audit_log WHERE action='receipt.print' AND details=? LIMIT 1",[$R['number']." $fmt"])->fetchColumn();
    if($pr){ q('UPDATE receipts SET print_count=print_count+1 WHERE id=?',[$R['id']]); audit('receipt.print',$R['number']." $fmt"); }
    /* Solde actuel du document (encaissements ultérieurs, annulations, remboursements) : seulement pour proposer « Encaisser le solde » */
    $cur=doc_due($p['sale_id']?'sale':'quote',(int)($p['sale_id']?:$p['quote_id']));
    /* Partage (phase G) : liens du reçu ; le jeton en clair n'est connu que de la session qui l'a créé */
    $shares=can('receipts.share')?q('SELECT s.*,u.name creator,s.expires_at>NOW() alive FROM receipt_shares s JOIN users u ON u.id=s.created_by WHERE s.receipt_id=? ORDER BY s.id DESC',[$R['id']])->fetchAll():[];
    if(!empty($_SESSION['rshare'])){ $ids=array_map('intval',array_keys($_SESSION['rshare']));   // jetons en clair : uniquement ceux des liens encore actifs
      $okIds=array_flip(q('SELECT id FROM receipt_shares WHERE id IN('.implode(',',$ids).') AND revoked_at IS NULL AND expires_at>NOW()')->fetchAll(PDO::FETCH_COLUMN));
      $_SESSION['rshare']=array_intersect_key($_SESSION['rshare'],$okIds); }
    /* Annulation et remboursement (phase F) : état de chaque ligne (session de caisse, montants engagés en remboursement) et demandes liées */
    $ops=null;
    if(!$pr && (can('pos.cancel')||can('refund.request')||can('refund.approve')||can('refund.disburse'))){
      $eng=has_refunds()?"(SELECT COALESCE(SUM(f.amount),0) FROM refunds f WHERE f.payment_id=p.id AND f.status NOT IN('Refusé','Annulé'))":'0';
      $ops=['lines'=>q("SELECT p.id,p.receipt_no,p.method,p.reference,p.amount,p.status,p.cancel_reason,p.cancelled_at,cu.name canceller,cs.status sstatus,$eng engaged
          FROM payments p LEFT JOIN cash_sessions cs ON cs.id=p.cash_session_id LEFT JOIN users cu ON cu.id=p.cancelled_by WHERE p.receipt_id=? ORDER BY p.id",[$R['id']])->fetchAll(),
        'refunds'=>has_refunds()?q('SELECT f.id,f.number,f.amount,f.status,f.requested_at,f.requested_by,p.receipt_no,u.name requester FROM refunds f JOIN payments p ON p.id=f.payment_id JOIN users u ON u.id=f.requested_by WHERE p.receipt_id=? ORDER BY f.id DESC',[$R['id']])->fetchAll():[],
        'on'=>refunds_on(),'author'=>(int)$R['user_id']===uid() && !is_super()];
    }
    view('receipt',$D+['dup'=>$dup,'pr'=>$pr,'openDue'=>$cur&&$cur['payable']?(int)$cur['due']:0,'company'=>$company,'shares'=>$shares,'shareTok'=>$_SESSION['rshare']??[],'ops'=>$ops]);
    return;
  }
  $items=$p['sale_id']?q('SELECT * FROM sale_items WHERE sale_id=?',[$p['sale_id']])->fetchAll():[];
  $on=$p['sale_id']?'sale_id':'quote_id'; $total=(int)($p['sale_id']?$p['stotal']:$p['qtotal']);
  $paid=(int)q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE $on=? AND status='Validé' AND id<=?",[$p[$on],$p['id']])->fetchColumn();
  $dup=(int)q("SELECT COUNT(*) FROM audit_log WHERE action='receipt.print' AND details=?",[$p['receipt_no']])->fetchColumn();
  audit('receipt.print',$p['receipt_no']);
  $change=$_SESSION['change'][$p['id']]??0; unset($_SESSION['change'][$p['id']]);
  view('receipt',['a4'=>false,'p'=>$p,'R'=>null,'items'=>$items,'total'=>$total,'paidToDate'=>$paid,'dup'=>$dup>0,'change'=>$change,'company'=>$company]);
  return;
}

/* ---------- Factures ---------- */
if($r==='invoice'){
  if($_SERVER['REQUEST_METHOD']==='POST'){
    need('invoices.create');
    $kind=post('kind')==='quote'?'quote':'sale'; $id=(int)post('id'); $col=$kind==='sale'?'sale_id':'quote_id';
    if($ex=q("SELECT id FROM invoices WHERE $col=?",[$id])->fetchColumn()) go("invoice&id=$ex");
    $d=doc_due($kind,$id); $src=$d?q('SELECT * FROM '.($kind==='sale'?'sales':'quotes').' WHERE id=?'.$aw,[$id,...$ap])->fetch():null;
    if(!$d||!$src||!$d['payable']){ flash('Facture impossible : la vente doit être validée, ou le devis accepté.'); go($kind==='sale'?'transactions':"quote&id=$id"); }
    $db->beginTransaction();
    try{
      $no=next_doc_number('FA','invoices','number');
      q("INSERT INTO invoices(number,agency_id,customer_id,$col,subtotal,discount,tax_rate,tax,total,user_id) VALUES(?,?,?,?,?,?,?,?,?,?)",[$no,$src['agency_id'],$src['customer_id'],$id,$src['subtotal'],$src['discount'],$src['tax_rate'],$src['tax'],$src['total'],uid()]);
      $iid=(int)$db->lastInsertId(); $db->commit();
    } catch(PDOException){ $db->rollBack(); flash('Échec de la création de la facture.'); go('transactions'); }
    audit('invoice.create',"$no $kind #$id ".fcfa($src['total'])); go("invoice&id=$iid");
  }
  need('invoices.create','payments.view','cash.supervise');
  $inv=q('SELECT i.*,c.name customer,c.phone,c.address,u.name author,a.name agency,s.status sstatus,q.number qnum FROM invoices i LEFT JOIN customers c ON c.id=i.customer_id JOIN users u ON u.id=i.user_id JOIN agencies a ON a.id=i.agency_id LEFT JOIN sales s ON s.id=i.sale_id LEFT JOIN quotes q ON q.id=i.quote_id WHERE i.id=?'.str_replace('agency_id','i.agency_id',$aw),[(int)get('id'),...$ap])->fetch();
  if(!$inv){ http_response_code(404); exit('Facture introuvable'); }
  $on=$inv['sale_id']?'sale_id':'quote_id';
  $items=q('SELECT label,qty,unit_price FROM '.($inv['sale_id']?'sale_items WHERE sale_id':'quote_items WHERE quote_id').'=?',[$inv[$on]])->fetchAll();
  $pays=q("SELECT * FROM payments WHERE $on=? AND status='Validé' ORDER BY id",[$inv[$on]])->fetchAll(); $paid=array_sum(array_column($pays,'amount'));
  $cancelled=$inv['sstatus']==='Annulée';
  if(get('format')==='pdf'){
    audit('invoice.pdf',$inv['number']);
    $tot=[['Sous-total HT',(int)$inv['subtotal']]]; if($inv['discount']) $tot[]=['Remise',-(int)$inv['discount']]; if($inv['tax']) $tot[]=[tax_label().' '.(float)$inv['tax_rate'].' %',(int)$inv['tax']];
    array_push($tot,['TOTAL TTC',(int)$inv['total']],['Déjà payé',$paid],['Reste dû',max(0,$inv['total']-$paid)]);
    $sec=[['title'=>"$company - ".setting('company.address').' - '.setting('company.phone'),'head'=>['Client','Date','Statut'],'money'=>[],'rows'=>[[($inv['customer']??'Client comptoir'),substr($inv['created_at'],0,10),$cancelled?'ANNULÉE':pay_status((int)$inv['total'],$paid)]]],
      ['title'=>'Désignations','head'=>['Désignation','Quantité','Prix unitaire HT','Total HT'],'money'=>[2,3],'rows'=>array_map(fn($i)=>[$i['label'],(int)$i['qty'],(int)$i['unit_price'],$i['qty']*$i['unit_price']],$items)],
      ['title'=>'Totaux','head'=>['',''],'money'=>[1],'rows'=>$tot]];
    export_pdf('Facture '.$inv['number'],$sec,$inv['number'],get('dl')!=='1');
  }
  audit('invoice.view',$inv['number']);
  view('invoice',['inv'=>$inv,'items'=>$items,'pays'=>$pays,'paid'=>$paid,'cancelled'=>$cancelled,'company'=>$company]);
  return;
}

/* ---------- Sessions de caisse : ouverture, journal, sorties, clôture ---------- */
if($r==='register'){
  need('cash.session','cash.supervise','cash.expense_approve','payments.collect_limited');   // Accueil (027) : sa propre caisse pour l'encaissement plafonné
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=post('action');
    if($a==='open'){
      need('cash.session','payments.collect_limited');
      if($sess){ flash('Votre caisse est déjà ouverte.'); go('register'); }
      $f=filter_var(post('float'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
      if($f===false){ flash('Saisissez le fond de caisse (0 ou plus).'); go('register'); }
      try{ q('INSERT INTO cash_sessions(agency_id,user_id,opening_float) VALUES(?,?,?)',[$ag,uid(),$f]); audit('cash.open','#'.$db->lastInsertId().' fond '.fcfa($f)); flash('Caisse ouverte.'); }
      catch(PDOException){ flash('Votre caisse est déjà ouverte.'); }
      go(can('pos.use')?'pos':'dues');
    }
    if($a==='close'){
      need('cash.session','payments.collect_limited');
      if(!$sess){ flash('Aucune caisse ouverte.'); go('register'); }
      $counted=filter_var(post('counted'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
      if($counted===false){ flash('Saisissez le montant d’espèces compté.'); go('register'); }
      /* Attendu calculé sous le verrou de la session : une annulation (payments_cancel, qui verrouille aussi la session) ne peut pas s'intercaler */
      $db->beginTransaction();
      if(q('SELECT status FROM cash_sessions WHERE id=? FOR UPDATE',[$sess['id']])->fetchColumn()!=='Ouverte'){ $db->rollBack(); flash('Aucune caisse ouverte.'); go('register'); }
      $T=session_totals((int)$sess['id']);
      $diff=$counted-$T['expected'];
      if($diff!==0 && post('note')===''){ $db->rollBack(); flash('Écart de '.fcfa($diff).' : la déclaration d’écart (explication) est obligatoire.'); go('register'); }
      q("UPDATE cash_movements SET status='Expirée' WHERE cash_session_id=? AND (status='Demandée' OR (kind='depense' AND status='Approuvée'))",[$sess['id']]);
      q("UPDATE cash_sessions SET status='Clôturée',open_flag=NULL,closed_at=NOW(),expected_cash=?,counted_cash=?,difference=?,difference_note=? WHERE id=? AND status='Ouverte'",[$T['expected'],$counted,$diff,post('note')?:null,$sess['id']]);
      $db->commit();
      audit('cash.close',"#{$sess['id']} attendu ".fcfa($T['expected']).' compté '.fcfa($counted).' écart '.fcfa($diff));
      if($diff!==0){ audit('cash.difference',"#{$sess['id']} ".fcfa($diff).' : '.post('note'));
        notify(notify_perm('cash.supervise',(int)$sess['agency_id']),"Écart de ".fcfa($diff)." à la clôture de la caisse #{$sess['id']} : ".mb_substr(post('note'),0,120),"register&id={$sess['id']}"); }
      flash('Caisse clôturée.'); go("register&id={$sess['id']}");
    }
    if($a==='movement'){
      need('cash.expense_request');
      $kind=post('kind')==='apport'?'apport':'depense'; $amt=int_post('amount');
      /* Lignes du modèle papier (N° d'ordre, nature de l'opération, montant) : le total devient le montant, les natures le motif. */
      $lines=[]; if(has_cash_lines()) foreach((array)($_POST['line_label']??[]) as $k=>$lb){ $lb=is_string($lb)?mb_substr(trim($lb),0,255):''; $la=(int)preg_replace('/\D/','',(string)($_POST['line_amount'][$k]??''));
        if($lb!==''&&$la>0) $lines[]=[$lb,$la]; elseif($lb!==''||$la>0){ flash('Chaque ligne doit avoir une nature et un montant.'); go('register'); } }
      if($lines){ $amt=array_sum(array_column($lines,1)); $_POST['reason']=mb_substr(implode(' ; ',array_column($lines,0)),0,255); }
      $cat=$kind==='depense'?post('category'):null; $ben=$kind==='depense'?mb_substr(post('beneficiary'),0,120):null;
      $dep=(int)post('department_id')?:null; if($dep && !q('SELECT 1 FROM departments WHERE id=? AND active=1',[$dep])->fetchColumn()) $dep=null;
      if(!$sess) flash('Ouvrez votre caisse d’abord.');
      elseif($amt<=0||post('reason')==='') flash('Montant et motif obligatoires.');
      elseif($kind==='depense' && (!in_array($cat,expense_categories(),true) || $ben==='')) flash('Sortie de caisse : catégorie et bénéficiaire obligatoires.');
      else { $ac=has_cash_exit(); q('INSERT INTO cash_movements(cash_session_id,'.($ac?'agency_id,':'').'kind,category,amount,reason,beneficiary,department_id,proof,user_id) VALUES(?,'.($ac?'?,':'').'?,?,?,?,?,?,?,?)',
          [$sess['id'],...($ac?[$sess['agency_id']]:[]),$kind,$cat,$amt,mb_substr(post('reason'),0,255),$ben,$dep,mb_substr(post('proof'),0,120)?:null,uid()]);
        $mvid=(int)$db->lastInsertId(); if(has_cash_lines()) foreach($lines?:[[mb_substr(post('reason'),0,255),$amt]] as $i=>[$lb,$la]) q('INSERT INTO cash_movement_lines(movement_id,position,label,amount) VALUES(?,?,?,?)',[$mvid,$i+1,$lb,$la]);
        audit('cash.movement_request',"#$mvid $kind ".fcfa($amt).' : '.post('reason').($ben?" → $ben":''));
        $ex=$ac&&$kind==='depense'; /* un apport ne s'approuve que depuis la caisse (cash_exit ne liste que les sorties) */
        notify(array_merge(notify_perm('cash.expense_approve',(int)$sess['agency_id']),$ex?notify_perm('cash_exit.validate',(int)$sess['agency_id']):[]),($kind==='depense'?'Sortie':'Apport')." de caisse #$mvid à approuver : ".fcfa($amt).' – '.mb_substr(post('reason'),0,120),$ex?"cash_exit&id=$mvid":'register'); flash($kind==='depense'?'Demande de sortie enregistrée : après approbation, vous effectuerez le décaissement et le bon de sortie de caisse sera généré.':'Demande enregistrée : elle sera prise en compte après approbation.'); }
      go('register');
    }
    if($a==='decide'){
      need('cash.expense_approve');
      $m=q("SELECT m.*,s.status sst,s.user_id owner,s.agency_id FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.id=?",[(int)post('id')])->fetch();
      $ok=post('decision')==='approve';
      if(!$m||$m['status']!=='Demandée'||$m['sst']!=='Ouverte') flash('Demande introuvable ou déjà traitée (caisse clôturée).');
      elseif(!scope_all() && $m['agency_id']!=$ag) $deny('cash.movement other agency');
      elseif($m['user_id']==uid()||$m['owner']==uid()){ audit('cash.movement_refused',"#{$m['id']} : demandeur"); flash('Séparation des tâches : vous ne pouvez pas approuver une sortie de votre propre caisse.'); }
      elseif($ok && $m['kind']==='depense' && $m['amount']>session_totals((int)$m['cash_session_id'])['expected']) flash('Sortie supérieure aux espèces disponibles en caisse.');
      else { q('UPDATE cash_movements SET status=?'.(has_cash_exit()?',amount_authorized=IF('.($ok?1:0).',amount,NULL)':'').',decided_by=?,decided_at=NOW() WHERE id=? AND status=\'Demandée\'',[$ok?'Approuvée':'Refusée',uid(),$m['id']]); audit($ok?'cash.movement_approve':'cash.movement_reject',"#{$m['id']} {$m['kind']} ".fcfa($m['amount']));
        notify([$m['user_id'],$m['owner']],($m['kind']==='depense'?'Sortie':'Apport')." de caisse #{$m['id']} ".($ok?'approuvée':'refusée').' : '.fcfa($m['amount']).($ok&&$m['kind']==='depense'?' – décaissement à effectuer':''),has_cash_exit()&&$m['kind']==='depense'?"cash_exit&id={$m['id']}":'register'); flash($ok?'Mouvement approuvé.':'Mouvement refusé.'); }
      go(post('back')==='cash'?'cash':'register');
    }
    if($a==='disburse'){
      need('cash.session');
      $db->beginTransaction();
      $m=q("SELECT m.*,s.status sst,s.user_id owner FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.id=? FOR UPDATE",[(int)post('id')])->fetch();
      if(!$m||$m['kind']!=='depense'||$m['status']!=='Approuvée'||$m['sst']!=='Ouverte'){ $db->rollBack(); flash('Sortie introuvable, non approuvée ou déjà décaissée.'); go('register'); }
      if($m['owner']!=uid()){ $db->rollBack(); $deny('cash.disburse other session'); }
      if($m['amount']>session_totals((int)$m['cash_session_id'])['expected']){ $db->rollBack(); flash('Espèces insuffisantes en caisse pour ce décaissement.'); go('register'); }
      $no=next_doc_number('BSC','cash_movements','number');
      q("UPDATE cash_movements SET status='Décaissée',number=?".(has_cash_exit()?',amount_disbursed=COALESCE(amount_authorized,amount),payment_method='.$db->quote(CASH):'').",disbursed_by=?,disbursed_at=NOW() WHERE id=? AND status='Approuvée'",[$no,uid(),$m['id']]);
      $db->commit();
      audit('cash.disburse',"$no #{$m['id']} ".fcfa($m['amount']).' → '.$m['beneficiary']);
      flash("Décaissement enregistré : bon de sortie de caisse $no."); go("cash_voucher&id={$m['id']}");
    }
    go('register');
  }
  $id=(int)get('id');
  if($id){
    $s=q('SELECT s.*,u.name cashier,a.name agency FROM cash_sessions s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE s.id=?'.str_replace('agency_id','s.agency_id',$aw),[$id,...$ap])->fetch();
    if(!$s || ($s['user_id']!=uid() && !$sup && !can('cash.expense_approve'))){ http_response_code(404); exit('Session introuvable'); }
    $T=session_totals($id);
    $journal=[[$s['opened_at'],'Ouverture','Fond de caisse',(int)$s['opening_float'],'']];
    foreach(q('SELECT * FROM sales WHERE cash_session_id=?',[$id])->fetchAll() as $x){ $journal[]=[$x['created_at'],'Vente',"Vente #{$x['id']}",(int)$x['total'],$x['status']]; if($x['cancelled_at']) $journal[]=[$x['cancelled_at'],'Annulation',"Vente #{$x['id']} : {$x['cancel_reason']}",-(int)$x['total'],'']; }
    foreach(q('SELECT * FROM payments WHERE cash_session_id=?',[$id])->fetchAll() as $x){ $journal[]=[$x['created_at'],'Encaissement',"{$x['receipt_no']} {$x['method']}".($x['reference']?" réf. {$x['reference']}":''),(int)$x['amount'],$x['status']]; if($x['cancelled_at']) $journal[]=[$x['cancelled_at'],'Annulation',"{$x['receipt_no']} : {$x['cancel_reason']}",-(int)$x['amount'],'']; }
    foreach(q('SELECT * FROM cash_movements WHERE cash_session_id=?',[$id])->fetchAll() as $x) $journal[]=[$x['disbursed_at']??$x['created_at'],$x['kind']==='depense'?'Sortie (dépense)':'Apport',($x['number']?$x['number'].' – ':'').$x['reason'].($x['beneficiary']?' → '.$x['beneficiary']:''),($x['kind']==='depense'?-1:1)*(int)$x['amount'],$x['status']];
    /* Remboursements versés depuis cette caisse (phase F) : ceux en espèces diminuent les espèces attendues */
    if(has_refunds()) foreach(q("SELECT f.*,p.receipt_no FROM refunds f JOIN payments p ON p.id=f.payment_id WHERE f.cash_session_id=? AND f.status='Remboursé'",[$id])->fetchAll() as $x)
      $journal[]=[$x['disbursed_at'],'Remboursement',"{$x['number']} sur {$x['receipt_no']} ({$x['method']}".($x['reference']?" réf. {$x['reference']}":'').") : {$x['reason']}",-(int)$x['amount'],$x['status']];
    if($s['closed_at']) $journal[]=[$s['closed_at'],'Clôture','Compté '.fcfa($s['counted_cash']).', attendu '.fcfa($s['expected_cash']).($s['difference']?' – écart : '.$s['difference_note']:''),(int)$s['difference'],''];
    usort($journal,fn($a,$b)=>strcmp($a[0],$b[0]));
    $report=[['title'=>"Session de caisse #$id – {$s['cashier']} – {$s['agency']}",'head'=>['Rubrique','Montant'],'money'=>[1],'rows'=>array_merge(
      [['Fond de caisse',(int)$s['opening_float']]],array_map(fn($m,$x)=>["Encaissements $m ({$x['n']})",(int)$x['t']],array_keys($T['methods']),$T['methods']),
      [['Apports approuvés',$T['apports']],['Sorties décaissées',-$T['depenses']],...($T['refunds']?[['Remboursements en espèces',-$T['refunds']]]:[]),['Espèces attendues',$s['expected_cash']??$T['expected']],['Espèces comptées',$s['counted_cash']??'—'],['Écart',$s['difference']??'—']])],
      ['title'=>'Journal de caisse','head'=>['Heure','Type','Détail','Montant','Statut'],'money'=>[3],'rows'=>$journal]];
    if(get('format')==='pdf'){ audit('cash.report',"#$id"); export_pdf("Rapport de clôture – caisse #$id",$report,"cloture-caisse-$id"); }
    view('register',['s'=>$s,'T'=>$T,'journal'=>$journal,'sess'=>$sess]);
    return;
  }
  $T=$sess?session_totals((int)$sess['id']):null;
  /* Remboursements (phase F) : validés à verser depuis cette caisse (même agence, circuit de la route refund), et ceux versés depuis elle ;
     annulations d'encaissements de la session. Lecture seule : les actions restent celles des routes refund et receipt_cancel. */
  $rfJoin=' JOIN payments p ON p.id=f.payment_id LEFT JOIN quotes q ON q.id=p.quote_id LEFT JOIN sales sa ON sa.id=p.sale_id LEFT JOIN customers c ON c.id=COALESCE(sa.customer_id,q.customer_id)'.(has_receipts()?' LEFT JOIN receipts rc ON rc.id=p.receipt_id':'');
  $rfCols='f.*,p.receipt_no,p.user_id puid,c.name customer'.(has_receipts()?',rc.id rid,rc.number rnum':',NULL rid,NULL rnum');
  $toPay=$sess && has_refunds() && refunds_on() && can('refund.disburse')
    ?q("SELECT $rfCols,u.name requester,d.name decider FROM refunds f$rfJoin JOIN users u ON u.id=f.requested_by LEFT JOIN users d ON d.id=f.decided_by WHERE f.status='Approuvé' AND f.agency_id=? ORDER BY f.decided_at,f.id",[(int)$sess['agency_id']])->fetchAll():[];
  $sessOps=$sess?['cancelled'=>q("SELECT p.id,p.receipt_no,p.amount,p.method,p.cancel_reason,p.cancelled_at,".(has_receipts()?'p.receipt_id':'NULL receipt_id').",u.name canceller FROM payments p LEFT JOIN users u ON u.id=p.cancelled_by WHERE p.cash_session_id=? AND p.status='Annulé' ORDER BY p.cancelled_at DESC",[$sess['id']])->fetchAll(),
    'refunds'=>has_refunds()?q("SELECT $rfCols FROM refunds f$rfJoin WHERE f.cash_session_id=? AND f.status='Remboursé' ORDER BY f.disbursed_at DESC",[$sess['id']])->fetchAll():[]]:null;
  /* Supervision : caisses ouvertes de l'agence avec leurs espèces attendues en direct, clôtures du jour, remboursements à verser */
  $superv=null;
  if($sup||can('cash.expense_approve')){
    $sw=str_replace('agency_id','s.agency_id',$aw);
    $openS=q("SELECT s.*,u.name cashier FROM cash_sessions s JOIN users u ON u.id=s.user_id WHERE s.status='Ouverte'$sw ORDER BY s.opened_at",$ap)->fetchAll();
    foreach($openS as &$o){ $o['T']=session_totals((int)$o['id']); $o['npend']=(int)q("SELECT COUNT(*) FROM cash_movements WHERE cash_session_id=? AND status='Demandée'",[$o['id']])->fetchColumn(); } unset($o);
    $superv=['open'=>$openS,
      'today'=>q("SELECT COUNT(*) n,COALESCE(SUM(difference<>0),0) nd,COALESCE(SUM(ABS(difference)),0) ad FROM cash_sessions s WHERE s.closed_at>=CURDATE()$sw",$ap)->fetch(),
      'toPay'=>has_refunds() && (can('refund.approve')||can('refund.disburse')||can('finance.view'))?(int)q("SELECT COUNT(*) FROM refunds f WHERE f.status='Approuvé'".str_replace('agency_id','f.agency_id',$aw),$ap)->fetchColumn():null];
  }
  view('register',['s'=>null,'sess'=>$sess,'T'=>$T,'toPay'=>$toPay,'sessOps'=>$sessOps,'superv'=>$superv,'methods'=>pay_methods(),'rfOn'=>has_refunds()&&refunds_on(),'mine'=>q('SELECT * FROM cash_sessions WHERE user_id=? ORDER BY id DESC LIMIT 15',[uid()])->fetchAll(),
    'movements'=>$sess?q('SELECT * FROM cash_movements WHERE cash_session_id=? ORDER BY id DESC',[$sess['id']])->fetchAll():[],'cats'=>expense_categories(),
    'depts'=>q('SELECT id,name FROM departments WHERE active=1 ORDER BY name')->fetchAll(),
    'all'=>$sup||can('cash.expense_approve')?q('SELECT s.*,u.name cashier FROM cash_sessions s JOIN users u ON u.id=s.user_id WHERE 1=1'.str_replace('agency_id','s.agency_id',$aw).' ORDER BY s.id DESC LIMIT 50',$ap)->fetchAll():[],
    /* Reçus (027) de la caisse ouverte : les 10 derniers, montant maintenu (lignes annulées exclues) */
    'rcpts'=>$sess&&has_receipts()?q("SELECT r.id,r.number,r.amount,r.created_at,r.quote_id,r.sale_id,c.name customer,q.number qnum,
      (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.receipt_id=r.id AND p.status='Validé') kept,
      (SELECT GROUP_CONCAT(p.method ORDER BY p.id SEPARATOR ' + ') FROM payments p WHERE p.receipt_id=r.id) methods
      FROM receipts r LEFT JOIN customers c ON c.id=r.customer_id LEFT JOIN quotes q ON q.id=r.quote_id WHERE r.cash_session_id=? ORDER BY r.id DESC LIMIT 10",[$sess['id']])->fetchAll():[],
    'nRc'=>$sess&&has_receipts()?(int)q('SELECT COUNT(*) FROM receipts WHERE cash_session_id=?',[$sess['id']])->fetchColumn():0,
    'pending'=>can('cash.expense_approve')?q("SELECT m.*,u.name requester,s.user_id owner FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id JOIN users u ON u.id=m.user_id WHERE m.status='Demandée' AND s.status='Ouverte'".str_replace('agency_id','s.agency_id',$aw),$ap)->fetchAll():[]]);
  return;
}

/* ---------- Bons de sortie de caisse (BSC) : demandes de décaissement, workflow, impression et archives (010, 019) ----------
   Demande (avec ou sans caisse ouverte) → approbation unique valant autorisation de paiement (jamais le demandeur) → décaissement par un caissier
   (session ouverte, numéro BSC, montant décaissé ≤ autorisé, espèces contrôlées) → clôture. Le solde de caisse ne bouge qu'au décaissement. */
if($r==='cash_voucher' || $r==='cash_vouchers' || $r==='cash_exit' || $r==='cash_exit_file'){
  need('cash.session','cash.expense_approve','cash.supervise','cash_exit.view','cash_exit.create','cash_exit.validate','cash_exit.disburse','cash_exit.print','cash_exit.adjust');
  if(!has_cash_exit()) schema_pending('019');
  $wide=$sup||can('cash.expense_approve')||can('cash_exit.validate')||can('cash_exit.view');
  $canVal=can('cash_exit.validate')||can('cash.expense_approve'); $canPay=can('cash_exit.disburse')||can('cash.session'); $lim=cash_self_limit(); $adj=has_cash_adjust();
  $base="SELECT m.*,".($adj?'pm.number pnumber,':'NULL parent_id,NULL pnumber,')."s.user_id owner,s.status sst,a.name agency,u.name requester,d.name dept,ap.name approver,db.name disburser,cl.name closer
    FROM cash_movements m LEFT JOIN cash_sessions s ON s.id=m.cash_session_id JOIN agencies a ON a.id=m.agency_id JOIN users u ON u.id=m.user_id
    LEFT JOIN departments d ON d.id=m.department_id LEFT JOIN users ap ON ap.id=m.decided_by LEFT JOIN users db ON db.id=m.disbursed_by LEFT JOIN users cl ON cl.id=m.closed_by".($adj?' LEFT JOIN cash_movements pm ON pm.id=m.parent_id':'')."
    WHERE m.kind='depense'".str_replace('agency_id','m.agency_id',$aw).($wide?'':' AND (s.user_id=? OR m.user_id=?'.($canPay?" OR (m.cash_session_id IS NULL AND m.status='Approuvée')".($lim?" OR (m.cash_session_id IS NULL AND m.status='Demandée' AND m.amount+".cash_family_paid_sql('m')."<?)":''):'').')');
  $bp=$wide?$ap:[...$ap,uid(),uid(),...($canPay&&$lim?[$lim]:[])];
  $linesOf=fn(array $v)=>(has_cash_lines()?q('SELECT position,label,amount FROM cash_movement_lines WHERE movement_id=? ORDER BY position',[$v['id']])->fetchAll():[])?:[['position'=>1,'label'=>$v['reason'],'amount'=>$v['amount']]];
  $fa=has_fin_agent();   // 022 : justificatifs et informations de paiement
  /* Justificatif : téléchargé par toute personne qui voit la sortie de caisse, journalisé. */
  if($r==='cash_exit_file'){
    if(!$fa) schema_pending('022');
    $f=q('SELECT * FROM attachments WHERE id=? AND movement_id IS NOT NULL',[(int)get('id')])->fetch();
    if(!$f || !q("$base AND m.id=?",[...$bp,(int)$f['movement_id']])->fetch()){ http_response_code(404); exit('Fichier introuvable'); }
    $file=storage_dir().'/'.basename($f['path']);
    if(!is_file($file)){ http_response_code(404); exit('Fichier absent du stockage'); }
    audit('cash.attachment_download',"#{$f['movement_id']} {$f['name']}");
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($f['name'])); header('Content-Length: '.filesize($file));
    readfile($file); exit;
  }
  /* Impression au format du carnet : bon BSC numéroté (droit d'impression, duplicata compté) ; avant décaissement, feuille provisoire
     sans numéro pour signature, ouverte à qui voit la demande (même périmètre que la fiche). Chaque impression est journalisée. */
  if($r==='cash_voucher'){
    $v=q("$base AND m.id=?",[...$bp,(int)get('id')])->fetch();
    if($v && $v['number'] && !can('cash_exit.print')&&!can('cash.session')&&!can('cash.expense_approve')&&!$sup) $deny('cash_exit.print');
    if(!$v){ http_response_code(404); exit('Bon introuvable'); }
    if(!$v['number']){ audit('cash.request_print',"#{$v['id']} {$v['status']} ".fcfa($v['amount_authorized']??$v['amount'])); view('cash_voucher',['v'=>$v,'dup'=>0,'company'=>$company,'lines'=>$linesOf($v)]); return; }
    $dup=(int)q("SELECT COUNT(*) FROM audit_log WHERE action='cash.voucher_print' AND details=?",[$v['number']])->fetchColumn();
    audit('cash.voucher_print',$v['number']);
    view('cash_voucher',['v'=>$v,'dup'=>$dup,'company'=>$company,'lines'=>$linesOf($v)]); return;
  }
  if($r==='cash_exit'){
    $v=q("$base AND m.id=?",[...$bp,(int)(post('id')?:get('id'))])->fetch();
    if(!$v){ http_response_code(404); exit('Demande introuvable'); }
    $mid=(int)$v['id']; $st=$v['status']; $tag="#$mid"; $mine=(int)$v['user_id']===uid();
    if($_SERVER['REQUEST_METHOD']==='POST'){
      $a=post('action'); $why=mb_substr(post('reason'),0,255);
      switch($a){
        case 'submit':
          if(!$mine) $deny("cash_exit.submit $tag");
          if($st!=='Brouillon'){ flash('Demande déjà soumise.'); break; }
          if(q("UPDATE cash_movements SET status='Demandée' WHERE id=? AND status='Brouillon'",[$mid])->rowCount()){ audit('cash.movement_submit',"$tag depense ".fcfa($v['amount']));
            notify(array_merge(notify_perm('cash_exit.validate',(int)$v['agency_id']),notify_perm('cash.expense_approve',(int)$v['agency_id']),$lim&&(int)$v['amount']+cash_family_paid($v)<$lim?array_merge(notify_perm('cash_exit.disburse',(int)$v['agency_id']),notify_perm('cash.session',(int)$v['agency_id'])):[]),"Sortie de caisse $tag à valider : ".fcfa($v['amount'])." → {$v['beneficiary']}","cash_exit&id=$mid"); flash('Demande soumise pour validation.'); }
          break;
        case 'validate': case 'refuse':
          if(!$canVal) $deny("cash_exit.validate $tag");
          if($st!=='Demandée' || ($v['cash_session_id'] && $v['sst']!=='Ouverte')){ flash('Demande introuvable ou déjà traitée (caisse clôturée).'); break; }
          if($mine || (int)$v['owner']===uid()){ audit('cash.movement_refused',"$tag : demandeur"); flash('Séparation des tâches : vous ne pouvez pas valider votre propre demande.'); break; }
          if($a==='refuse'){
            if($why===''){ flash('Le motif du refus est obligatoire.'); break; }
            if(q("UPDATE cash_movements SET status='Refusée',decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Demandée'",[uid(),$why,$mid])->rowCount()){
              audit('cash.movement_reject',"$tag depense ".fcfa($v['amount'])." : $why"); notify([$v['user_id']],"Sortie de caisse $tag refusée : $why","cash_exit&id=$mid"); flash('Demande refusée.'); }
            break;
          }
          $auth=int_post('amount_authorized')?:(int)$v['amount'];
          if($auth<1||$auth>(int)$v['amount']){ flash('Le montant autorisé doit être compris entre 1 et le montant demandé.'); break; }
          if($v['cash_session_id'] && $auth>session_totals((int)$v['cash_session_id'])['expected']){ flash('Sortie supérieure aux espèces disponibles en caisse.'); break; }
          if(q("UPDATE cash_movements SET status='Approuvée',amount_authorized=?,decided_by=?,decided_at=NOW(),decision_note=? WHERE id=? AND status='Demandée'",[$auth,uid(),$why?:null,$mid])->rowCount()){
            audit('cash.movement_approve',"$tag depense ".fcfa($auth).($auth<(int)$v['amount']?' (demandé '.fcfa($v['amount']).')':''));
            notify([$v['user_id'],...($v['owner']?[$v['owner']]:array_merge(notify_perm('cash_exit.disburse',(int)$v['agency_id']),notify_perm('cash.session',(int)$v['agency_id'])))],"Sortie de caisse $tag autorisée au paiement : ".fcfa($auth),"cash_exit&id=$mid"); flash('Demande validée et autorisée au paiement.'); }
          break;
        case 'disburse': // décaissement effectif : session ouverte du caissier, montant ≤ autorisé, espèces contrôlées, un seul BSC
          if(!$canPay) $deny("cash_exit.disburse $tag");
          if(!$sess){ flash('Ouvrez votre caisse avant de décaisser.'); break; }
          $method=in_array(post('method'),pay_methods(),true)?post('method'):CASH; $amt=int_post('amount_disbursed'); $pref=mb_substr(trim(post('reference')),0,60);
          if($fa && $method!==CASH && $pref===''){ flash("Référence de transaction obligatoire pour un paiement par $method."); break; }
          $db->beginTransaction();
          $m=q('SELECT * FROM cash_movements WHERE id=? FOR UPDATE',[$mid])->fetch(); $auth=(int)($m['amount_authorized']??$m['amount']); $amt=$amt?:$auth;
          $err=$m['status']!=='Approuvée'?'Sortie non autorisée ou déjà décaissée.'
            :((int)$m['agency_id']!==(int)$sess['agency_id']?'Cette sortie relève d’une autre agence.'
            :(($m['cash_session_id'] && (int)$m['cash_session_id']!==(int)$sess['id'])?'Cette sortie est rattachée à la caisse d’un autre caissier.'
            :(($amt<1||$amt>$auth)?'Le montant décaissé ne peut pas dépasser le montant autorisé ('.fcfa($auth).').'
            :(($method===CASH && $amt>session_totals((int)$sess['id'])['expected'])?'Espèces insuffisantes en caisse pour ce décaissement.':null))));
          if($err){ $db->rollBack(); flash($err); break; }
          $no=next_doc_number('BSC','cash_movements','number');
          q("UPDATE cash_movements SET status='Décaissée',number=?,cash_session_id=?,amount_disbursed=?,payment_method=?,disbursed_by=?,disbursed_at=NOW() WHERE id=? AND status='Approuvée'",[$no,$sess['id'],$amt,$method,uid(),$mid]);
          if($fa && $pref!=='') q('UPDATE cash_movements SET payment_reference=? WHERE id=?',[$pref,$mid]);
          $db->commit();
          audit('cash.disburse',"$no $tag ".fcfa($amt)." ($method".($pref!==''?" réf. $pref":'').") → {$m['beneficiary']}");
          notify([$m['user_id']],"Décaissement effectué : bon $no (".fcfa($amt).')',"cash_voucher&id=$mid");
          flash("Décaissement enregistré : bon de sortie de caisse $no."); go("cash_voucher&id=$mid");
        case 'direct': // sous le seuil : le caissier valide et décaisse lui-même (même s'il est le demandeur) ; à partir du seuil, autorisation d'un responsable habilité
          if(!$canPay) $deny("cash_exit.disburse $tag");
          if(!$lim || (int)$v['amount']+cash_family_paid($v)>=$lim){ flash($lim?'À partir de '.fcfa($lim).', un responsable habilité doit autoriser le paiement.':'Paiement direct désactivé : un responsable habilité doit autoriser le paiement.'); break; }
          if(!$sess){ flash('Ouvrez votre caisse avant de décaisser.'); break; }
          $method=in_array(post('method'),pay_methods(),true)?post('method'):CASH; $amt=int_post('amount_disbursed'); $pref=mb_substr(trim(post('reference')),0,60);
          if($fa && $method!==CASH && $pref===''){ flash("Référence de transaction obligatoire pour un paiement par $method."); break; }
          $db->beginTransaction();
          $m=q('SELECT * FROM cash_movements WHERE id=? FOR UPDATE',[$mid])->fetch(); $req=(int)$m['amount']; $amt=$amt?:$req;
          if(!empty($m['parent_id'])) q('SELECT id FROM cash_movements WHERE id=? FOR UPDATE',[$m['parent_id']]);   // sérialise les compléments d'un même bon
          $fp=cash_family_paid($m);
          $err=!($m['status']==='Demandée' || ($m['status']==='Brouillon' && (int)$m['user_id']===uid()))?'Demande introuvable ou déjà traitée.'
            :($req+$fp>=$lim?'À partir de '.fcfa($lim).($fp?' cumulés avec le montant déjà payé sur ce bon ('.fcfa($req+$fp).')':'').', un responsable habilité doit autoriser le paiement.'
            :((int)$m['agency_id']!==(int)$sess['agency_id']?'Cette sortie relève d’une autre agence.'
            :(($m['cash_session_id'] && (int)$m['cash_session_id']!==(int)$sess['id'])?'Cette sortie est rattachée à la caisse d’un autre caissier.'
            :(($amt<1||$amt>$req)?'Le montant décaissé ne peut pas dépasser le montant demandé ('.fcfa($req).').'
            :(($method===CASH && $amt>session_totals((int)$sess['id'])['expected'])?'Espèces insuffisantes en caisse pour ce décaissement.':null)))));
          if($err){ $db->rollBack(); flash($err); break; }
          $no=next_doc_number('BSC','cash_movements','number');
          q("UPDATE cash_movements SET status='Décaissée',amount_authorized=?,decided_by=?,decided_at=NOW(),number=?,cash_session_id=?,amount_disbursed=?,payment_method=?,disbursed_by=?,disbursed_at=NOW() WHERE id=? AND status IN('Brouillon','Demandée')",
            [$amt,uid(),$no,$sess['id'],$amt,$method,uid(),$mid]);
          if($fa && $pref!=='') q('UPDATE cash_movements SET payment_reference=? WHERE id=?',[$pref,$mid]);
          $db->commit();
          audit('cash.movement_approve',"$tag depense ".fcfa($amt).($amt<$req?' (demandé '.fcfa($req).')':'').' – validation caissier sous le seuil de '.fcfa($lim));
          audit('cash.disburse',"$no $tag ".fcfa($amt)." ($method".($pref!==''?" réf. $pref":'').") → {$m['beneficiary']}");
          if((int)$m['user_id']!==uid()) notify([$m['user_id']],"Décaissement effectué : bon $no (".fcfa($amt).')',"cash_voucher&id=$mid");
          flash("Sortie validée et décaissée : bon de sortie de caisse $no."); go("cash_voucher&id=$mid");
        case 'supplement': // complément (026) : après décaissement, prix modifié ou somme à ajouter ; nouvelle sortie rattachée au bon d'origine,
                           // circuit normal (seuil sur le cumul), le bon payé et imprimé n'est jamais modifié
          if(!$adj) schema_pending('026');
          if(!can('cash_exit.adjust')) $deny("cash_exit.adjust $tag");
          if(!in_array($st,['Décaissée','Clôturée'],true)){ flash('Un complément ne se demande que sur une sortie de caisse déjà payée.'); break; }
          $sl=[]; foreach((array)($_POST['line_label']??[]) as $k=>$lb){ $lb=is_string($lb)?mb_substr(trim($lb),0,255):''; $la=(int)preg_replace('/\D/','',(string)($_POST['line_amount'][$k]??''));
            if($lb!==''&&$la>0) $sl[]=[$lb,$la]; elseif($lb!==''||$la>0){ $sl=null; break; } }
          $why=mb_substr(trim(post('reason')),0,200);
          if(!$sl || $why===''){ flash('Nature, montant à ajouter et motif de l’ajustement sont obligatoires.'); break; }
          $root=(int)($v['parent_id']??0)?:$mid; $rn=$root===$mid?($v['number']??"#$mid"):($v['pnumber']??"#$root"); $amt=array_sum(array_column($sl,1));
          $db->beginTransaction();
          q('INSERT INTO cash_movements(parent_id,cash_session_id,agency_id,kind,category,amount,reason,beneficiary,beneficiary_category,department_id,user_id,status) VALUES(?,NULL,?,\'depense\',?,?,?,?,?,?,?,\'Demandée\')',
            [$root,$v['agency_id'],$v['category'],$amt,mb_substr("Complément du bon $rn : $why",0,255),$v['beneficiary'],$v['beneficiary_category'],$v['department_id'],uid()]);
          $nid=(int)$db->lastInsertId(); if(has_cash_lines()) foreach($sl as $i=>[$lb,$la]) q('INSERT INTO cash_movement_lines(movement_id,position,label,amount) VALUES(?,?,?,?)',[$nid,$i+1,$lb,$la]);
          if($fa) q('UPDATE cash_movements SET planned_method=?,payee_account=? WHERE id=?',[$v['planned_method'],$v['payee_account'],$nid]);
          $db->commit();
          audit('cash.adjust_request',"#$nid complément de #$root $rn ".fcfa($amt)." : $why");
          $fp=(int)q('SELECT COALESCE(SUM(amount_disbursed),0) FROM cash_movements WHERE id=? OR parent_id=?',[$root,$root])->fetchColumn();
          notify(array_merge(notify_perm('cash_exit.validate',(int)$v['agency_id']),notify_perm('cash.expense_approve',(int)$v['agency_id']),$lim&&$amt+$fp<$lim?array_merge(notify_perm('cash_exit.disburse',(int)$v['agency_id']),notify_perm('cash.session',(int)$v['agency_id'])):[]),
            "Complément de sortie de caisse #$nid à valider : ".fcfa($amt)." (bon $rn)","cash_exit&id=$nid");
          flash('Complément de '.fcfa($amt)." demandé pour le bon $rn : il suit le circuit de validation."); go("cash_exit&id=$nid");
        case 'attach': // justificatif : ajout seulement (jamais de suppression ni de remplacement), la sortie elle-même n'est pas modifiée
          if(!$fa) schema_pending('022');
          if(!can('cash_exit.attach')) $deny("cash_exit.attach $tag");
          if(in_array($st,['Refusée','Expirée'],true)){ flash('Demande refusée : aucun justificatif ne peut y être ajouté.'); break; }
          $err=attachment_store($_FILES['file']??[],null,null,'justificatif',$mid);
          if(!$err) notify(array_filter([$v['user_id'],$v['decided_by']]),"Justificatif ajouté à la sortie de caisse $tag","cash_exit&id=$mid");
          flash($err??'Justificatif ajouté.'); break;
        case 'close':
          if(!$canVal) $deny("cash_exit.close $tag");
          if($st!=='Décaissée'){ flash('Seule une sortie décaissée peut être clôturée.'); break; }
          if(q("UPDATE cash_movements SET status='Clôturée',closed_by=?,closed_at=NOW() WHERE id=? AND status='Décaissée'",[uid(),$mid])->rowCount()){ audit('cash.movement_close',"{$v['number']} $tag"); flash('Sortie clôturée et archivée (toujours comptée en caisse).'); }
          break;
        default: flash('Action inconnue.');
      }
      go("cash_exit&id=$mid");
    }
    view('cash_exit',['v'=>$v,'company'=>$company,'printed'=>$v['number']?(int)q("SELECT COUNT(*) FROM audit_log WHERE action='cash.voucher_print' AND details=?",[$v['number']])->fetchColumn():0,'canPrint'=>!$v['number']||can('cash_exit.print')||can('cash.session')||can('cash.expense_approve')||$sup,'lines'=>$linesOf($v),'mine'=>$mine,'canVal'=>$canVal,'canPay'=>$canPay,'lim'=>$lim,'famPaid'=>cash_family_paid($v),
      'canAdjust'=>$adj&&can('cash_exit.adjust')&&in_array($st,['Décaissée','Clôturée'],true),
      'family'=>$adj?q("$base AND (m.id=? OR m.parent_id=?) ORDER BY m.id",[...$bp,(int)($v['parent_id']??0)?:$mid,(int)($v['parent_id']??0)?:$mid])->fetchAll():[],'sess'=>$sess,'methods'=>pay_methods(),'fa'=>$fa,
      'files'=>$fa?q('SELECT a.*,u.name uploader FROM attachments a JOIN users u ON u.id=a.user_id WHERE a.movement_id=? ORDER BY a.id',[$mid])->fetchAll():[],
      'canAttach'=>$fa&&can('cash_exit.attach')&&!in_array($st,['Refusée','Expirée'],true),
      'history'=>q("SELECT l.created_at,l.action,l.details,u.name FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.action LIKE 'cash.%' AND (l.details LIKE ? OR l.details LIKE ?".($v['number']?' OR l.details LIKE ?':'').") ORDER BY l.id",
        ["$tag %","% $tag %",...($v['number']?[$v['number'].'%']:[])])->fetchAll()]);
    return;
  }
  /* Nouvelle demande de décaissement (hors caisse) : agent, accueil, service – rattachée à l'agence, sans session tant qu'elle n'est pas payée. */
  if($_SERVER['REQUEST_METHOD']==='POST'){
    if(post('action')!=='create') go('cash_vouchers');
    if(!can('cash_exit.create')) $deny('cash_exit.create');
    $lines=[]; foreach((array)($_POST['line_label']??[]) as $k=>$lb){ $lb=is_string($lb)?mb_substr(trim($lb),0,255):''; $la=(int)preg_replace('/\D/','',(string)($_POST['line_amount'][$k]??''));
      if($lb!==''&&$la>0) $lines[]=[$lb,$la]; elseif($lb!==''||$la>0){ flash('Chaque ligne doit avoir une nature et un montant.'); go('cash_vouchers'); } }
    $cat=post('category'); $ben=mb_substr(post('beneficiary'),0,120); $bc=benef_category(post('beneficiary_category'));
    $dep=(int)post('department_id')?:null; if($dep && !q('SELECT 1 FROM departments WHERE id=? AND active=1',[$dep])->fetchColumn()) $dep=null;
    if(!$lines||!in_array($cat,expense_categories(),true)||$ben===''||!$bc){ flash('Nature et montant (au moins une ligne), catégorie de dépense, bénéficiaire et sa catégorie sont obligatoires.'); go('cash_vouchers'); }
    $amt=array_sum(array_column($lines,1)); $why=mb_substr(post('reason')?:implode(' ; ',array_column($lines,0)),0,255); $submit=post('submit')==='1';
    /* Informations de paiement (022) : moyen prévu et coordonnées du bénéficiaire, obligatoires hors espèces. */
    $pm=in_array(post('planned_method'),pay_methods(),true)?post('planned_method'):null; $acct=mb_substr(trim(post('payee_account')),0,80);
    if($fa && $pm && $pm!==CASH && $acct===''){ flash("Coordonnées de paiement du bénéficiaire obligatoires pour un paiement par $pm (numéro, compte…)."); go('cash_vouchers&new=1'); }
    $file=$_FILES['file']??[]; $hasFile=$fa && can('cash_exit.attach') && ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
    $db->beginTransaction();
    q('INSERT INTO cash_movements(cash_session_id,agency_id,kind,category,amount,reason,beneficiary,beneficiary_category,department_id,proof,user_id,status) VALUES(NULL,?,\'depense\',?,?,?,?,?,?,?,?,?)',
      [$ag,$cat,$amt,$why,$ben,$bc,$dep,mb_substr(post('proof'),0,120)?:null,uid(),$submit?'Demandée':'Brouillon']);
    $mid=(int)$db->lastInsertId(); if(has_cash_lines()) foreach($lines as $i=>[$lb,$la]) q('INSERT INTO cash_movement_lines(movement_id,position,label,amount) VALUES(?,?,?,?)',[$mid,$i+1,$lb,$la]);
    if($fa) q('UPDATE cash_movements SET planned_method=?,payee_account=? WHERE id=?',[$pm,$acct?:null,$mid]);
    $db->commit();
    $ferr=$hasFile?attachment_store($file,null,null,'justificatif',$mid):null;
    audit('cash.movement_request',"#$mid depense ".fcfa($amt)." : $why → $ben ($bc)".($submit?'':' [brouillon]'));
    if($submit) notify(array_merge(notify_perm('cash_exit.validate',(int)$ag),notify_perm('cash.expense_approve',(int)$ag),$lim&&$amt<$lim?array_merge(notify_perm('cash_exit.disburse',(int)$ag),notify_perm('cash.session',(int)$ag)):[]),"Sortie de caisse #$mid à valider : ".fcfa($amt)." → $ben","cash_exit&id=$mid");
    flash(($submit?'Demande de décaissement soumise pour validation.':'Brouillon enregistré.').($ferr?" Justificatif non enregistré : $ferr":'')); go("cash_exit&id=$mid");
  }
  /* Registre : demandes de décaissement (puces par statut) et bons BSC émis (onglet), filtres communs, export CSV. Périmètre : $base / $bp (agence, ses demandes, sa caisse). */
  $depts=active_options('departments'); $dep=(int)get('department'); if(!isset($depts[$dep])) $dep=0;
  $cats=expense_categories(); $cat=in_array(get('category'),$cats,true)?get('category'):'';
  $s=trim(get('q')); $like='%'.addcslashes($s,'%_\\').'%';
  $day=fn(string $k)=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$d=get($k),$g)&&checkdate((int)$g[2],(int)$g[3],(int)$g[1])?$d:'';
  $from=$day('from'); $to=$day('to');
  if(isset($_GET['period']) && get('period')!=='custom'){ [$from,$to]=request_periods()[get('period')]??['','']; }
  if($from && $to && $from>$to) [$from,$to]=[$to,$from];
  $tab=get('tab')==='bons'||get('archives')==='1'?'bons':'demandes';   // archives=1 : ancien lien « Clôturés seulement »
  $users=$wide?q('SELECT DISTINCT u.id,u.name FROM cash_movements m JOIN users u ON u.id IN(m.user_id,m.disbursed_by) WHERE m.kind=\'depense\''.str_replace('agency_id','m.agency_id',$aw).' ORDER BY u.name',$ap)->fetchAll(PDO::FETCH_KEY_PAIR):[];
  $usr=(int)get('user'); if(!isset($users[$usr])) $usr=0;
  $w=''; $p=[];   // filtres communs (hors période et statut)
  if($s!==''){ $id=preg_match('/^#?(\d+)$/',$s,$mm)?(int)$mm[1]:0; $w.=' AND (m.number LIKE ? OR m.beneficiary LIKE ? OR m.reason LIKE ?'.($id?' OR m.id=?':'').')'; array_push($p,$like,$like,$like,...($id?[$id]:[])); }
  if($dep){ $w.=' AND m.department_id=?'; $p[]=$dep; }
  if($cat!==''){ $w.=' AND m.category=?'; $p[]=$cat; }
  if($usr){ $w.=' AND (m.user_id=? OR m.disbursed_by=?)'; array_push($p,$usr,$usr); }
  $period=fn(string $col)=>[($from?" AND $col>=?":'').($to?" AND $col<?+INTERVAL 1 DAY":''),array_values(array_filter([$from,$to]))];
  $own=" AND (m.status<>'Brouillon' OR m.user_id=?)";   // brouillons : visibles par leur auteur seulement
  /* Demandes : compteurs par statut puis liste du statut choisi (par défaut : en cours) */
  $OPEN=['Brouillon','Demandée','Approuvée'];
  [$dw,$dp]=$period('m.created_at');
  $cs=q("SELECT m.status,COUNT(*) n,COALESCE(SUM(COALESCE(m.amount_authorized,m.amount)),0) t FROM ($base$own$w$dw) m GROUP BY m.status",[...$bp,uid(),...$p,...$dp])->fetchAll();
  $counts=array_map('intval',array_column($cs,'n','status')); $sums=array_map('intval',array_column($cs,'t','status'));   // montants : autorisé, sinon demandé
  $st=get('status'); if(!isset($counts[$st]) && !in_array($st,[...$OPEN,'Refusée','Décaissée','Clôturée','Expirée','all'],true)) $st='';
  $sw=$st==='all'?'':($st!==''?' AND m.status=?':' AND m.status IN(\'Brouillon\',\'Demandée\',\'Approuvée\')'); $sp=$st!==''&&$st!=='all'?[$st]:[];
  $selReq="$base$own$w$dw$sw ORDER BY m.status='Demandée' DESC,m.status='Approuvée' DESC,m.id DESC"; $parReq=[...$bp,uid(),...$p,...$dp,...$sp];
  /* Bons BSC : mouvements numérotés, période sur la date de décaissement */
  [$vw,$vp]=$period('m.disbursed_at'); $arch=get('archives')==='1';
  $selV="$base AND m.number IS NOT NULL".($arch?" AND m.status='Clôturée'":'')."$w$vw ORDER BY m.disbursed_at DESC,m.id DESC"; $parV=[...$bp,...$p,...$vp];
  $vTot=q("SELECT COUNT(*) n,COALESCE(SUM(COALESCE(x.amount_disbursed,x.amount)),0) t FROM ($selV) x",$parV)->fetch();
  $perTxt=$from||$to?' – '.($from?'du '.date('d/m/Y',strtotime($from)).' ':'').($to?'au '.date('d/m/Y',strtotime($to)):'jusqu’à aujourd’hui'):'';
  if(get('format')==='csv'){
    if(!$wide){ audit('access.denied','cash_vouchers.export'); http_response_code(403); exit('Accès refusé'); }
    $dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'';
    if($tab==='bons'){
      $all=q("$selV LIMIT 5000",$parV)->fetchAll(); audit('cash.voucher_export',count($all).' bon(s) BSC'.$perTxt);
      export_csv('Bons de sortie de caisse – '.date('d/m/Y'),[['title'=>'Bons BSC'.($arch?' clôturés':'').$perTxt,'head'=>['N° BSC','Décaissé le','Catégorie','Nature','Bénéficiaire','Catégorie bénéficiaire','Service','Montant décaissé (FCFA)','Mode','Décaissé par','Statut'],
        'rows'=>array_map(fn($x)=>[$x['number'],$dt($x['disbursed_at']),$x['category']??'',$x['reason'],$x['beneficiary']??'',$x['beneficiary_category']??'',$x['dept']??'',(int)($x['amount_disbursed']??$x['amount']),$x['payment_method']??CASH,$x['disburser']??'',$x['status']],$all)]],'bons-caisse-'.date('Y-m-d'));
    }
    $all=q("$selReq LIMIT 5000",$parReq)->fetchAll(); audit('cash.voucher_export',count($all).' demande(s) de décaissement'.$perTxt);
    export_csv('Demandes de décaissement – '.date('d/m/Y'),[['title'=>'Demandes de décaissement'.$perTxt,'head'=>['N°','Date','Demandeur','Bénéficiaire','Catégorie bénéficiaire','Service','Catégorie','Nature','Demandé (FCFA)','Autorisé (FCFA)','Statut','N° BSC'],
      'rows'=>array_map(fn($x)=>[$x['id'],$dt($x['created_at']),$x['requester'],$x['beneficiary']??'',$x['beneficiary_category']??'',$x['dept']??'',$x['category']??'',$x['reason'],(int)$x['amount'],$x['amount_authorized']!==null?(int)$x['amount_authorized']:'',$x['status'],$x['number']??''],$all)]],'demandes-caisse-'.date('Y-m-d'));
  }
  view('cash_vouchers',['requests'=>$tab==='demandes'?q("$selReq LIMIT 201",$parReq)->fetchAll():[],'rows'=>$tab==='bons'?q("$selV LIMIT 201",$parV)->fetchAll():[],
    'nV'=>(int)$vTot['n'],'total'=>(int)$vTot['t'],'counts'=>$counts,'sums'=>$sums,'lim'=>$lim,'tab'=>$tab,'st'=>$st,'arch'=>$arch,'s'=>$s,'dep'=>$dep,'cat'=>$cat,'usr'=>$usr,'from'=>$from,'to'=>$to,
    'cats'=>$cats,'wide'=>$wide,'canCreate'=>can('cash_exit.create'),'depts'=>$depts,'fa'=>$fa,'methods'=>pay_methods(),'canAttach'=>can('cash_exit.attach'),'users'=>$users,
    'nav'=>can('finance.view')?fin_nav():[]]);
  return;
}

/* ---------- Historique des transactions et procédure d'annulation ---------- */
if($r==='transactions'){
  need('pos.use','cash.supervise','payments.view');
  if($_SERVER['REQUEST_METHOD']==='POST'){
    need('pos.cancel');
    $type=post('type')==='sale'?'sale':'payment'; $id=(int)post('id'); $why=post('reason');
    $x=q('SELECT * FROM '.($type==='sale'?'sales':'payments').' WHERE id=?'.$aw,[$id,...$ap])->fetch();
    $pays=$type==='sale'?q("SELECT * FROM payments WHERE sale_id=? AND status='Validé'",[$id])->fetchAll():($x?[$x]:[]);
    /* Contrôles et écriture : payments_cancel() (app/finance.php), le même moteur que l'annulation depuis le reçu (phase F) */
    if(!$x || $x['status']!==($type==='sale'?'Validée':'Validé')) flash('Opération introuvable ou déjà annulée.');
    elseif($why==='') flash('Le motif d’annulation est obligatoire.');
    elseif($err=payments_cancel(array_column($pays,'id'),$why,$type==='sale'?$id:null,(int)$x['user_id'],"$type.cancel #$id")) flash($err);
    else {
      audit($type==='sale'?'sale.cancel':'payment.cancel',($type==='sale'?"vente #$id":$x['receipt_no']).' : '.$why.' ('.count($pays).' encaissement(s) annulé(s))');
      notify([$x['user_id'],...notify_perm('cash.supervise',(int)($x['agency_id']??user()['agency_id']))],'Annulation : '.($type==='sale'?"vente #$id":(string)$x['receipt_no']).' – motif : '.mb_substr($why,0,150),'transactions&tab='.($type==='sale'?'sales':'payments'));
      flash('Annulation enregistrée. L’opération reste visible dans l’historique.');
    }
    go('transactions&tab='.($type==='sale'?'sales':'payments'));
  }
  $P=rep_period(); $tab=get('tab')==='sales'?'sales':'payments';
  $w=" AND x.created_at>=? AND x.created_at<?+INTERVAL 1 DAY".str_replace('agency_id','x.agency_id',$aw); $p=[$P['from'],$P['to'],...$ap];
  if(!$sup){ $w.=' AND x.user_id=?'; $p[]=uid(); }
  if(in_array(get('status'),['Validé','Validée','Annulé','Annulée'],true)){ $w.=' AND x.status=?'; $p[]=get('status'); }
  if($tab==='payments' && in_array(get('method'),pay_methods(),true)){ $w.=' AND x.method=?'; $p[]=get('method'); }
  /* Annulable ici (mêmes règles que payments_cancel) : session ouverte, aucun remboursement engagé ; l'auteur est contrôlé dans la vue */
  $rfe=fn(string $on)=>has_refunds()?"(SELECT COUNT(*) FROM refunds f JOIN payments y ON y.id=f.payment_id WHERE y.$on AND y.status='Validé' AND f.status NOT IN('Refusé','Annulé'))":'0';
  $rows=$tab==='payments'
    ?q("SELECT x.*,u.name cashier,q.number qnum,(SELECT id FROM invoices i WHERE i.sale_id=x.sale_id OR i.quote_id=x.quote_id LIMIT 1) inv,cs.status sstatus,".$rfe('id=x.id')." rfe FROM payments x JOIN users u ON u.id=x.user_id LEFT JOIN quotes q ON q.id=x.quote_id LEFT JOIN cash_sessions cs ON cs.id=x.cash_session_id WHERE 1=1$w ORDER BY x.id DESC LIMIT 300",$p)->fetchAll()
    :q("SELECT x.*,u.name cashier,c.name customer,".paid_sql('x.id','sale_id')." paid,(SELECT id FROM invoices i WHERE i.sale_id=x.id) inv,(SELECT GROUP_CONCAT(CONCAT(i.label,' × ',i.qty) SEPARATOR ', ') FROM sale_items i WHERE i.sale_id=x.id) items,ss.status sstatus,".$rfe('sale_id=x.id')." rfe,
      (SELECT COUNT(*) FROM payments y LEFT JOIN cash_sessions s2 ON s2.id=y.cash_session_id WHERE y.sale_id=x.id AND y.status='Validé' AND (s2.status IS NULL OR s2.status<>'Ouverte')) pclosed
      FROM sales x JOIN users u ON u.id=x.user_id LEFT JOIN customers c ON c.id=x.customer_id LEFT JOIN cash_sessions ss ON ss.id=x.cash_session_id WHERE x.channel='pos'$w ORDER BY x.id DESC LIMIT 300",$p)->fetchAll();
  view('transactions',['P'=>$P,'tab'=>$tab,'rows'=>$rows,'sup'=>$sup]);
  return;
}

/* ---------- Soldes à encaisser (ventes partiellement payées, dossiers acceptés) ---------- */
if($r==='dues'){
  need('payments.record','payments.collect_limited');
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $kind=post('kind')==='quote'?'quote':'sale'; $id=(int)post('id');
    if(!pay_token_take("due-$kind-$id",post('token'))){ flash('Formulaire déjà soumis ou expiré : vérifiez l’historique avant de recommencer.'); go('dues'); }
    $db->beginTransaction();
    try{
      if(has_receipts()){ $pid=receipt_first_payment(receipt_collect($kind,$id,pay_splits_post(),0,post('token'),post('note'))); }
      elseif(!can('payments.record')) throw new DomainException('Vous n’êtes pas autorisé à encaisser.');
      else { $pid=record_payment($kind,$id,int_post('amount'),post('method'),post('reference'),post('token')); $_SESSION['change'][$pid]=0; }
      $db->commit(); flash('Paiement enregistré.'); go("receipt&id=$pid"); }
    catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
    catch(PDOException){ $db->rollBack(); flash('Paiement refusé (doublon ou erreur) : rien n’a été enregistré.'); }
    go('dues');
  }
  $s=get('s'); $like='%'.addcslashes($s,'%_').'%';
  $sales=q("SELECT x.id,x.total,x.created_at,c.name customer,c.phone,".paid_sql('x.id','sale_id')." paid FROM sales x JOIN customers c ON c.id=x.customer_id WHERE x.status='Validée'".str_replace('agency_id','x.agency_id',$aw).($s!==''?' AND (c.name LIKE ? OR c.phone LIKE ?)':'')." HAVING paid<x.total ORDER BY x.id DESC LIMIT 100",[...$ap,...($s!==''?[$like,$like]:[])])->fetchAll();
  $quotes=q("SELECT q.id,q.number,q.total,q.status,c.name customer,c.phone,".paid_sql('q.id')." paid FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(q_accepted()).")".str_replace('agency_id','q.agency_id',$aw).($s!==''?' AND (c.name LIKE ? OR c.phone LIKE ? OR q.number LIKE ?)':'')." HAVING paid<q.total ORDER BY q.id DESC LIMIT 100",[...q_accepted(),...$ap,...($s!==''?[$like,$like,$like]:[])])->fetchAll();
  $tokens=[]; foreach($sales as $x) $tokens["sale-{$x['id']}"]=pay_token("due-sale-{$x['id']}"); foreach($quotes as $x) $tokens["quote-{$x['id']}"]=pay_token("due-quote-{$x['id']}");
  view('dues',['sales'=>$sales,'quotes'=>$quotes,'tokens'=>$tokens,'sess'=>$sess]);
  return;
}

/* ---------- Vente au comptoir ---------- */
need('pos.use');
$svc=[]; foreach(q('SELECT s.*,a.name activity FROM services s LEFT JOIN activities a ON a.id=s.activity_id WHERE s.active=1 ORDER BY a.name,s.name')->fetchAll() as $s) $svc[$s['id']]=$s;
$cart=&$_SESSION['cart']; $cart??=[]; $pos=&$_SESSION['pos']; $pos??=['customer'=>0,'discount'=>0];
$maxDisc=setting_int('pos.max_discount',10,0,100);
$lines=[]; foreach($cart as $k=>$n) if(isset($svc[$k])) $lines[]=['service_id'=>$k,'label'=>$svc[$k]['name'],'qty'=>$n,'unit_price'=>(int)$svc[$k]['unit_price'],'taxable'=>(int)$svc[$k]['taxable']];
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $id=(int)post('service_id');
  if($a==='add' && isset($svc[$id])) $cart[$id]=($cart[$id]??0)+1;
  elseif($a==='inc' && isset($cart[$id])) $cart[$id]++;
  elseif($a==='dec' && isset($cart[$id])){ if(--$cart[$id]<=0) unset($cart[$id]); }
  elseif($a==='set' && isset($cart[$id])){ $n=(int)post('qty'); if($n>0 && $n<=10000) $cart[$id]=$n; elseif($n<=0) unset($cart[$id]); }
  elseif($a==='clear'){ $cart=[]; $pos=['customer'=>0,'discount'=>0]; }
  elseif($a==='customer'){ $c=(int)post('customer_id'); $pos['customer']=$c&&q('SELECT 1 FROM customers WHERE id=?'.$aw,[$c,...$ap])->fetchColumn()?$c:0; }
  elseif($a==='discount'){
    $d=int_post('discount'); $sub=lines_total($lines);
    if($d>0 && !can('pos.discount')){ audit('access.denied','pos.discount'); flash('Vous n’êtes pas autorisé à accorder une remise.'); }
    elseif($sub && $d*100>$sub*$maxDisc) flash("Remise limitée à $maxDisc % du ticket.");
    else $pos['discount']=$d;
  }
  elseif($a==='pay'){
    $disc=(can('pos.discount')?(int)$pos['discount']:0);
    $T=quote_totals($lines,$disc);
    /* Un ou plusieurs moyens (027) : les paiements électroniques sont imputés pour leur montant, les espèces remises couvrent le reste
       et la différence est rendue ; jamais de monnaie rendue sur un paiement électronique. */
    $sp=has_receipts()&&isset($_POST['pay_method'])?pay_splits_post():[[post('method'),int_post('tendered'),post('reference')]];
    $non=0; $cashT=0; $used=[];
    foreach($sp as [$m0,$a0,$r0]) if($a0>0){ $used[]=$m0; if($m0===CASH) $cashT+=$a0; else $non+=$a0; }
    $tend=$cashT+$non; $method=count($used)>1?'Mixte':($used[0]??post('method'));
    $cashApplied=max(0,min($cashT,$T['total']-$non)); $amount=$non+$cashApplied; $change=$cashT-$cashApplied;
    if(!pay_token_take('pos',post('token'))) flash('Formulaire déjà soumis ou expiré : vérifiez l’historique avant de recommencer.');
    elseif(!$sess) flash('Ouvrez votre caisse avant de vendre.');
    elseif(!$lines) flash('Le ticket est vide.');
    elseif($T['disc']*100>$T['sub']*$maxDisc) flash("Remise limitée à $maxDisc %.");
    elseif($tend<=0) flash('Saisissez le montant reçu.');
    elseif($non>$T['total']) flash('Un paiement électronique ne peut pas dépasser le montant dû.');
    elseif($cashT && !$cashApplied) flash('Les paiements électroniques couvrent déjà le total : retirez la part en espèces.');
    elseif($amount<$T['total'] && !$pos['customer']) flash('Paiement partiel : sélectionnez le client pour suivre le reste dû.');
    else {
      $db->beginTransaction();
      try{
        q("INSERT INTO sales(agency_id,user_id,channel,method,total,customer_id,cash_session_id,subtotal,discount,tax_rate,tax) VALUES(?,?,'pos',?,?,?,?,?,?,?,?)",[$ag,uid(),mb_substr($method,0,20),$T['total'],$pos['customer']?:null,$sess['id'],$T['sub'],$T['disc'],$T['rate'],$T['tax']]);
        $sid=(int)$db->lastInsertId();
        foreach($lines as $l) q('INSERT INTO sale_items(sale_id,service_id,label,qty,unit_price) VALUES(?,?,?,?,?)',[$sid,$l['service_id'],$l['label'],$l['qty'],$l['unit_price']]);
        if(has_receipts()){
          $final=[]; foreach($sp as [$m0,$a0,$r0]) if($a0>0 && $m0!==CASH) $final[]=[$m0,$a0,$r0];
          if($cashApplied) $final[]=[CASH,$cashApplied,''];
          $pid=receipt_first_payment(receipt_collect('sale',$sid,$final,$cashT,post('token'))); $change=0;   // monnaie rendue figée sur le reçu
        } else $pid=record_payment('sale',$sid,$amount,$method,post('reference'),post('token'));
        $db->commit();
        audit('sale.pos',"#$sid ".fcfa($T['total']).($T['disc']?' remise '.fcfa($T['disc']):'').', payé '.fcfa($amount));
        $cart=[]; $pos=['customer'=>0,'discount'=>0]; $_SESSION['change'][$pid]=$change;
        go("receipt&id=$pid");
      } catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
      catch(PDOException){ $db->rollBack(); flash('Échec de l’enregistrement, aucune vente créée.'); }
    }
  }
  go('pos'.(get('q')!==''?'&q='.urlencode(get('q')):'').((int)get('cat')?'&cat='.(int)get('cat'):''));
}
$search=get('q'); $list=array_filter($svc,fn($s)=>$search===''||mb_stripos($s['name'],$search)!==false||mb_stripos((string)$s['activity'],$search)!==false);
$cats=[]; foreach($list as $s0) if($s0['activity_id']){ $cats[$s0['activity_id']]??=['name'=>(string)($s0['activity']??'Sans catégorie'),'n'=>0]; $cats[$s0['activity_id']]['n']++; }   // catégories = activités des services trouvés
$cat=(int)get('cat'); if(!isset($cats[$cat])) $cat=0; $nAll=count($list); if($cat) $list=array_filter($list,fn($s0)=>(int)$s0['activity_id']===$cat);
$T=quote_totals($lines,can('pos.discount')?(int)$pos['discount']:0);
$cq=get('cq'); $cqn=$cq!==''&&has_persons()?phone_normalize($cq):null;   // un numéro complet retrouve le client quel que soit son format
$custs=$cq!==''?q("SELECT id,name,phone FROM customers WHERE (name LIKE ? OR phone LIKE ?".($cqn?' OR person_id IN(SELECT person_id FROM person_phones WHERE normalized=?)':'').")$aw ORDER BY name LIMIT 15",['%'.addcslashes($cq,'%_').'%','%'.addcslashes($cq,'%_').'%',...($cqn?[$cqn]:[]),...$ap])->fetchAll():[];
view('pos',['sess'=>$sess,'list'=>$list,'cats'=>$cats,'cat'=>$cat,'nAll'=>$nAll,'svcAct'=>array_map(fn($s0)=>(int)$s0['activity_id'],$svc),'lines'=>$lines,'T'=>$T,'search'=>$search,'custs'=>$custs,'maxDisc'=>$maxDisc,'methods'=>pay_methods(),
  'customer'=>$pos['customer']?q('SELECT id,name,phone FROM customers WHERE id=?',[$pos['customer']])->fetch():null,'token'=>$lines&&$sess?pay_token('pos'):'']);
