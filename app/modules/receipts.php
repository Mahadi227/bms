<?php
/* Reçus et encaissements centralisés (027) : registre des reçus avec synthèse (receipts) et nouvel encaissement guidé (receipt_new).
   Toute écriture passe par receipt_collect() (app/finance.php) ; le reçu imprimable (ticket 80 mm, feuille A4) reste la route receipt (pos.php).
   Périmètre : agence (in_scope) ; supervision caisse ou finance : tous les reçus de l'agence, sinon les reçus émis par l'utilisateur. */
if(!has_receipts()) schema_pending('027');
$me=user(); $sess=open_session();
[$aw,$ap]=in_scope('agency_id');
$deny=function(string $w): never { audit('access.denied',($GLOBALS['r']??'')." $w"); http_response_code(403); exit('Accès refusé'); };

/* ---------- Partage d'un reçu (phase G) : création et révocation d'un lien de consultation (POST, CSRF contrôlé par index.php) ----------
   Reçu du périmètre de l'utilisateur (agence ; Accueil : ses propres reçus), comme la route receipt. Aucun envoi : WhatsApp est ouvert par
   le navigateur avec un message prérempli que l'utilisateur envoie lui-même ; le journal dit « lien créé », jamais « envoyé » ni « lu ». */
if($r==='receipt_share'){
  need('receipts.share');
  if($_SERVER['REQUEST_METHOD']!=='POST'){ http_response_code(405); exit('Méthode non autorisée'); }
  $own=receipt_own_only(); $sc=str_replace('agency_id','r.agency_id',$aw).($own?' AND r.user_id=?':''); $sp=[...$ap,...($own?[uid()]:[])];
  if(post('action')==='revoke'){
    $sh=q("SELECT s.id,s.revoked_at,r.id rid,r.number FROM receipt_shares s JOIN receipts r ON r.id=s.receipt_id WHERE s.id=?$sc",[(int)post('id'),...$sp])->fetch();
    if(!$sh){ http_response_code(404); exit('Lien introuvable'); }
    if(!$sh['revoked_at']){ q('UPDATE receipt_shares SET revoked_at=NOW(),revoked_by=? WHERE id=? AND revoked_at IS NULL',[uid(),$sh['id']]);
      audit('receipt.share_revoke',"{$sh['number']} lien #{$sh['id']}"); flash('Lien de partage révoqué : il ne donne plus accès au reçu.'); }
    unset($_SESSION['rshare'][(int)$sh['id']]); go("receipt&rid={$sh['rid']}");
  }
  $R=q("SELECT r.id,r.number,(SELECT COUNT(*) FROM payments p WHERE p.receipt_id=r.id AND p.status='Validé') n_ok FROM receipts r WHERE r.id=?$sc",[(int)post('rid'),...$sp])->fetch();
  if(!$R){ http_response_code(404); exit('Reçu introuvable'); }
  /* Sous le verrou des lignes du reçu (celles que verrouille payments_cancel) : un lien n'est jamais créé sur un reçu annulé entre-temps */
  $db->beginTransaction();
  $ok=array_filter(q('SELECT status FROM payments WHERE receipt_id=? FOR UPDATE',[$R['id']])->fetchAll(PDO::FETCH_COLUMN),fn($s)=>$s==='Validé');
  if(!$ok){ $db->rollBack(); flash('Reçu annulé : il ne peut pas être partagé.'); go("receipt&rid={$R['id']}"); }
  [$sid,$tok]=receipt_share_create((int)$R['id']); $db->commit(); $_SESSION['rshare'][$sid]=$tok;
  audit('receipt.share',"{$R['number']} lien #$sid WhatsApp, valable ".share_hours().' h (lien créé ; envoi non confirmé)');
  flash('Lien de partage créé. Ouvrez WhatsApp, vérifiez le message puis envoyez-le vous-même au client.');
  go("receipt&rid={$R['id']}");
}

/* ---------- Annulation et remboursement depuis le reçu (phase F) : POST, CSRF contrôlé par index.php ----------
   Même moteur que l'historique des transactions et que la page des remboursements : payments_cancel() et refund_request() (app/finance.php).
   Annuler : permission pos.cancel, lignes choisies parmi celles du reçu, motif, autre personne que l'auteur, session de caisse ouverte.
   Rembourser : permission refund.request, remboursements activés (paramètre financier) ; la demande suit ensuite le circuit existant
   (validation par une autre personne, versement par un caissier depuis une caisse ouverte). Rien n'est supprimé ni recalculé. */
if($r==='receipt_cancel' || $r==='receipt_refund'){
  if($_SERVER['REQUEST_METHOD']!=='POST'){ http_response_code(405); exit('Méthode non autorisée'); }
  need($r==='receipt_cancel'?'pos.cancel':'refund.request');
  $own=receipt_own_only(); $sc=str_replace('agency_id','r.agency_id',$aw).($own?' AND r.user_id=?':''); $sp=[...$ap,...($own?[uid()]:[])];
  $R=q("SELECT r.* FROM receipts r WHERE r.id=?$sc",[(int)post('rid'),...$sp])->fetch();
  if(!$R){ http_response_code(404); exit('Reçu introuvable'); }
  $rid=(int)$R['id']; $byId=array_column(q('SELECT * FROM payments WHERE receipt_id=? ORDER BY id',[$rid])->fetchAll(),null,'id');
  if($r==='receipt_cancel'){
    $sel=array_values(array_unique(array_map('intval',array_filter((array)($_POST['lines']??[]),'is_scalar'))));
    if($R['sale_id']) flash('Encaissement d’une vente comptoir : l’annulation se fait sur la vente (historique des transactions), qui annule aussi ses encaissements.');
    elseif(!$sel) flash('Choisissez au moins une ligne de paiement à annuler.');
    elseif(array_diff($sel,array_keys($byId))){ audit('access.denied',"receipt.cancel {$R['number']} : ligne étrangère au reçu"); flash('Ligne de paiement introuvable sur ce reçu.'); }
    elseif($err=payments_cancel($sel,post('reason'),null,(int)$R['user_id'],"receipt.cancel {$R['number']}")) flash($err);
    else {
      $why=mb_substr(post('reason'),0,255); $nos=implode(', ',array_map(fn($i)=>$byId[$i]['receipt_no'],$sel));
      $left=(int)q("SELECT COUNT(*) FROM payments WHERE receipt_id=? AND status='Validé'",[$rid])->fetchColumn();
      audit('payment.cancel',"{$R['number']} : $why (".count($sel)." encaissement(s) annulé(s) : $nos)");
      notify([(int)$R['user_id'],...notify_perm('cash.supervise',(int)$R['agency_id'])],"Annulation : {$R['number']} – motif : ".mb_substr($why,0,150),"receipt&rid=$rid");
      flash($left?'Annulation partielle enregistrée : '.count($sel).' ligne(s) annulée(s). Le reçu reste consultable avec le montant maintenu.'
                 :'Annulation enregistrée : le reçu reste consultable, marqué annulé. Ses liens de partage ont été révoqués.');
    }
    go("receipt&rid=$rid");
  }
  if(!refunds_on()){ audit('refund.refused','remboursements désactivés'); flash('Les remboursements sont désactivés (paramètre financier).'); go("receipt&rid=$rid"); }
  $pid=(int)post('line');
  if(!isset($byId[$pid])){ audit('access.denied',"receipt.refund {$R['number']} : ligne étrangère au reçu"); flash('Ligne de paiement introuvable sur ce reçu.'); go("receipt&rid=$rid"); }
  $id=refund_request($pid,int_post('amount'),post('reason'));
  if(is_string($id)){ flash($id); go("receipt&rid=$rid"); }
  flash('Demande de remboursement enregistrée : elle doit être validée par un autre responsable, puis versée par un caissier depuis une caisse ouverte.');
  go("refund&id=$id");
}

/* ---------- Nouvel encaissement : client → document payable → moyens de paiement ---------- */
if($r==='receipt_new'){
  if(!can_collect()) $deny('receipt_new');
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $kind=post('kind')==='quote'?'quote':'sale'; $id=(int)post('id'); $back='receipt_new&doc='.$kind.'-'.$id;
    if(!pay_token_take("due-$kind-$id",post('token'))){ flash('Formulaire déjà soumis ou expiré : vérifiez les reçus avant de recommencer.'); go($back); }
    $doc=q('SELECT id FROM '.($kind==='sale'?'sales':'quotes').' WHERE id=?'.$aw,[$id,...$ap])->fetch();   // document hors agence : jamais encaissé ici
    if(!$doc){ http_response_code(404); exit('Document introuvable'); }
    $db->beginTransaction();
    try{ $rid=receipt_collect($kind,$id,pay_splits_post(),int_post('tendered'),post('token'),post('note')); $db->commit(); flash('Paiement enregistré.'); go('receipt&id='.receipt_first_payment($rid)); }
    catch(DomainException $x){ $db->rollBack(); flash($x->getMessage()); }
    catch(PDOException){ if($db->inTransaction()) $db->rollBack(); flash('Paiement refusé (doublon ou erreur) : rien n’a été enregistré.'); }
    go($back);
  }
  /* Identification : nom, téléphone (tous formats) ou référence de dossier (DV-…) */
  $s=trim(get('c')); $cid=(int)get('customer'); $doc=get('doc'); $sel=null; $custs=[]; $docs=[];
  if(preg_match('/^(quote|sale)-(\d+)$/',$doc,$m)){
    $d=doc_due($m[1],(int)$m[2]); $src=$d?q('SELECT x.*,c.name customer,c.phone'.($m[1]==='quote'?',x.number':',NULL number').' FROM '.($m[1]==='sale'?'sales':'quotes').' x LEFT JOIN customers c ON c.id=x.customer_id WHERE x.id=?'.str_replace('agency_id','x.agency_id',$aw),[(int)$m[2],...$ap])->fetch():null;
    if($d && $src){ $sel=['kind'=>$m[1],'id'=>(int)$m[2]]+$d+['customer'=>$src['customer']??'Client comptoir','phone'=>$src['phone']??'','number'=>$src['number']??null,'created_at'=>$src['created_at']];
      $cid=(int)($src['customer_id']??0);
      $sel['receipts']=q('SELECT r.number,r.amount,r.created_at,r.user_id,(SELECT MIN(p.id) FROM payments p WHERE p.receipt_id=r.id) pid FROM receipts r WHERE r.'.($m[1]==='sale'?'sale_id':'quote_id').'=? ORDER BY r.id',[(int)$m[2]])->fetchAll(); }
  }
  if($s!=='' && !$sel){
    if(preg_match('/^DV-\d{4}-\d+$/i',$s) && ($qid=q('SELECT id FROM quotes WHERE number=?'.$aw,[mb_strtoupper($s),...$ap])->fetchColumn())) go("receipt_new&doc=quote-$qid");
    $n=has_persons()?phone_normalize($s):null; $like='%'.addcslashes($s,'%_\\').'%';
    $custs=q('SELECT id,name,phone FROM customers WHERE (name LIKE ? OR phone LIKE ?'.($n?' OR person_id IN(SELECT person_id FROM person_phones WHERE normalized=?)':'').")$aw ORDER BY name LIMIT 20",[$like,$like,...($n?[$n]:[]),...$ap])->fetchAll();
    if(count($custs)===1) $cid=(int)$custs[0]['id'];
  }
  $cust=$cid?q('SELECT id,name,phone FROM customers WHERE id=?'.$aw,[$cid,...$ap])->fetch():null;
  if($cust){
    $docs=array_merge(
      q("SELECT 'quote' kind,q.id,q.number,q.status,q.total,q.created_at,".paid_sql('q.id')." paid FROM quotes q WHERE q.customer_id=? AND q.status IN(".qmarks(q_accepted()).')'.str_replace('agency_id','q.agency_id',$aw).' HAVING paid<q.total ORDER BY q.id DESC LIMIT 50',[$cust['id'],...q_accepted(),...$ap])->fetchAll(),
      q("SELECT 'sale' kind,x.id,NULL number,x.status,x.total,x.created_at,".paid_sql('x.id','sale_id')." paid FROM sales x WHERE x.customer_id=? AND x.status='Validée'".str_replace('agency_id','x.agency_id',$aw).' HAVING paid<x.total ORDER BY x.id DESC LIMIT 50',[$cust['id'],...$ap])->fetchAll());
    $other=(int)q("SELECT COUNT(*) FROM quotes q WHERE q.customer_id=? AND q.status NOT IN(".qmarks(q_accepted()).')'.str_replace('agency_id','q.agency_id',$aw),[$cust['id'],...q_accepted(),...$ap])->fetchColumn();
  }
  view('receipt_new',['s'=>$s,'custs'=>$custs,'cust'=>$cust,'docs'=>$docs,'other'=>$other??0,'sel'=>$sel,'sess'=>$sess,'full'=>can('payments.record'),
    'token'=>$sel&&$sel['payable']&&$sel['due']>0?pay_token("due-{$sel['kind']}-{$sel['id']}"):'','methods'=>pay_methods()]);
  return;
}

/* ---------- Registre des reçus et synthèse ---------- */
need('payments.view','payments.record','payments.collect_limited','cash.supervise','finance.view');
$wide=can('cash.supervise')||can('finance.view');
$sc=str_replace('agency_id','r.agency_id',$aw).($wide?'':' AND r.user_id=?'); $sp=$wide?$ap:[...$ap,uid()];
$base="SELECT r.*,u.name cashier,c.name customer,c.phone,q.number qnum,
  (SELECT GROUP_CONCAT(p.method ORDER BY p.id SEPARATOR ' + ') FROM payments p WHERE p.receipt_id=r.id) methods,
  (SELECT COUNT(*) FROM payments p WHERE p.receipt_id=r.id) n_lines,(SELECT COUNT(*) FROM payments p WHERE p.receipt_id=r.id AND p.status<>'Validé') n_off,
  (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.receipt_id=r.id AND p.status='Validé') kept,(SELECT MIN(p.id) FROM payments p WHERE p.receipt_id=r.id) pid,
  GREATEST(0,CAST(r.doc_total AS SIGNED)-CAST(r.paid_before AS SIGNED)-(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.receipt_id=r.id AND p.status='Validé')) bal,
  GREATEST(0,CAST(r.doc_total AS SIGNED)-CASE WHEN r.quote_id IS NOT NULL THEN ".paid_sql('r.quote_id')." ELSE ".paid_sql('r.sale_id','sale_id')." END) open
  FROM receipts r JOIN users u ON u.id=r.user_id LEFT JOIN customers c ON c.id=r.customer_id LEFT JOIN quotes q ON q.id=r.quote_id WHERE 1=1$sc";
/* bal : reste dû juste après ce reçu (lignes annulées exclues) ; open : reste dû actuel du document (encaissements ultérieurs, annulations, remboursements) */
$ST=['valid'=>'Validés','partial'=>'Dossiers non soldés','cancelled'=>'Annulés'];
$s=trim(get('q')); $like='%'.addcslashes($s,'%_\\').'%';
$day=fn(string $k)=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$d=get($k),$g)&&checkdate((int)$g[2],(int)$g[3],(int)$g[1])?$d:'';
$from=$day('from'); $to=$day('to');
if(isset($_GET['period']) && get('period')!=='custom'){ [$from,$to]=request_periods()[get('period')]??['','']; }
if($from && $to && $from>$to) [$from,$to]=[$to,$from];
$users=$wide?q('SELECT DISTINCT u.id,u.name FROM receipts r JOIN users u ON u.id=r.user_id WHERE 1=1'.str_replace('agency_id','r.agency_id',$aw).' ORDER BY u.name',$ap)->fetchAll(PDO::FETCH_KEY_PAIR):[];
$usr=(int)get('user'); if(!isset($users[$usr])) $usr=0;
$meth=in_array(get('method'),pay_methods(),true)?get('method'):''; $st=isset($ST[get('status')])?get('status'):'';
$w=''; $p=[];
if($s!==''){ $w.=' AND (x.number LIKE ? OR x.customer LIKE ? OR x.phone LIKE ? OR x.qnum LIKE ? OR EXISTS(SELECT 1 FROM payments p WHERE p.receipt_id=x.id AND (p.receipt_no LIKE ? OR p.reference LIKE ?)))'; array_push($p,$like,$like,$like,$like,$like,$like); }
if($from){ $w.=' AND x.created_at>=?'; $p[]=$from; } if($to){ $w.=' AND x.created_at<?+INTERVAL 1 DAY'; $p[]=$to; }
if($usr){ $w.=' AND x.user_id=?'; $p[]=$usr; }
if($meth!==''){ $w.=' AND EXISTS(SELECT 1 FROM payments p WHERE p.receipt_id=x.id AND p.method=?)'; $p[]=$meth; }
$sw=['valid'=>' AND x.n_off=0','partial'=>' AND x.open>0 AND x.n_off<x.n_lines','cancelled'=>' AND x.n_off>0'][$st]??'';
$sel="SELECT x.* FROM ($base) x WHERE 1=1$w$sw";
$per=fn()=>($from||$to)?' – '.($from?'du '.date('d/m/Y',strtotime($from)).' ':'').($to?'au '.date('d/m/Y',strtotime($to)):'jusqu’à aujourd’hui'):'';
if(get('format')==='csv'){
  if(!$wide){ audit('access.denied','receipts.export'); http_response_code(403); exit('Accès refusé'); }
  $all=q("$sel ORDER BY x.id DESC LIMIT 5000",[...$sp,...$p])->fetchAll(); audit('receipt.export',count($all).' reçu(s)'.$per());
  export_csv('Reçus – '.date('d/m/Y'),[['title'=>'Reçus'.$per(),'head'=>['N° reçu','Date','Client','Téléphone','Référence','Encaissé (FCFA)','Maintenu (FCFA)','Moyens','Caissier','Reste dû après ce reçu (FCFA)','Reste dû actuel (FCFA)','Statut'],
    'rows'=>array_map(fn($x)=>[$x['number'],date('d/m/Y H:i',strtotime($x['created_at'])),$x['customer']??'Client comptoir',$x['phone']??'',$x['qnum']??($x['sale_id']?'Vente #'.$x['sale_id']:''),(int)$x['amount'],(int)$x['kept'],$x['methods'],$x['cashier'],(int)$x['bal'],(int)$x['open'],
      $x['n_off']==0?'Validé':($x['n_off']==$x['n_lines']?'Annulé':'Partiellement annulé')],$all)]],'recus-'.date('Y-m-d'));
}
$per_page=50; $n=(int)q("SELECT COUNT(*) FROM ($sel) y",[...$sp,...$p])->fetchColumn(); $pages=max(1,(int)ceil($n/$per_page));
$page=min($pages,max(1,(int)get('page'))); $rows=q("$sel ORDER BY x.id DESC LIMIT $per_page OFFSET ".(($page-1)*$per_page),[...$sp,...$p])->fetchAll();
/* Synthèse (périmètre, hors filtres) : encaissé net des lignes annulées ; remboursements versés sur des reçus du périmètre */
$k=fn(string $since)=>q("SELECT COUNT(*) n,COALESCE(SUM(x.kept),0) t,COUNT(DISTINCT CASE WHEN x.open>0 AND x.n_off<x.n_lines THEN CONCAT(IF(x.quote_id IS NULL,'s','q'),COALESCE(x.quote_id,x.sale_id)) END) part FROM ($base) x WHERE x.created_at>=?",[...$sp,$since])->fetch();
$kD=$k(date('Y-m-d')); $kM=$k(date('Y-m-01'));
$rfM=has_refunds()?q("SELECT COUNT(*) n,COALESCE(SUM(f.amount),0) t FROM refunds f JOIN payments p ON p.id=f.payment_id JOIN receipts r ON r.id=p.receipt_id WHERE f.status='Remboursé' AND f.disbursed_at>=?$sc",[date('Y-m-01'),...$sp])->fetch():['n'=>0,'t'=>0];
view('receipts',['rows'=>$rows,'n'=>$n,'page'=>$page,'pages'=>$pages,'kD'=>$kD,'kM'=>$kM,'rfM'=>$rfM,'ST'=>$ST,'st'=>$st,'s'=>$s,'from'=>$from,'to'=>$to,'users'=>$users,'usr'=>$usr,'meth'=>$meth,'wide'=>$wide,
  'nav'=>can('finance.view')?fin_nav():[]]);
