<?php
/* Moteur financier partagé (migration 007) : ventes, encaissements, sessions de caisse, mouvements, factures.
   Toute écriture financière passe par ces fonctions : jamais de modification ni de suppression d'une opération validée. */
const CASH='Espèces';
/** Sorties de caisse décaissées (019 : une sortie clôturée reste décaissée) ; montant effectivement versé. */
const CASH_OUT_DONE="'Décaissée','Clôturée'";
function has_cash_exit(): bool { return has_col('cash_movements','amount_disbursed'); }   // migration 019
function cash_out_amount(string $a='m'): string { return has_cash_exit()?"COALESCE($a.amount_disbursed,$a.amount)":"$a.amount"; }

function has_finance(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM payments LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
/** Moyens de paiement configurés (Paramètres) ; les espèces sont toujours disponibles. */
function pay_methods(): array {
  $m=array_values(array_unique(array_filter(array_map('trim',explode(',',setting('payment.methods','Espèces,Mobile Money,Virement'))))));
  if(!in_array(CASH,$m,true)) array_unshift($m,CASH);
  return $m;
}
function has_cash_lines(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM cash_movement_lines LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
/** Catégories de dépenses configurées (Paramètres). */
/** Seuil de validation caissier (Paramètres) : une sortie de caisse d'un montant demandé strictement inférieur est validée et décaissée
    par le caissier lui-même ; à partir du seuil, un responsable habilité (cash_exit.validate / cash.expense_approve) autorise le paiement. 0 = désactivé. */
function has_cash_adjust(): bool { return has_cash_exit() && has_col('cash_movements','parent_id'); }   // migration 026 : compléments de sortie de caisse
/** Déjà décaissé sur le même dossier (bon d'origine et ses autres compléments) : le seuil caissier s'apprécie sur le cumul,
    pour qu'un complément ne permette pas de contourner l'autorisation d'un responsable habilité. */
function cash_family_paid_sql(string $a='m'): string { return has_cash_adjust()?"COALESCE((SELECT SUM(fx.amount_disbursed) FROM cash_movements fx WHERE $a.parent_id IS NOT NULL AND (fx.id=$a.parent_id OR fx.parent_id=$a.parent_id) AND fx.id<>$a.id),0)":'0'; }
function cash_family_paid(array $m): int { return has_cash_adjust() && !empty($m['parent_id']) ? (int)q('SELECT COALESCE(SUM(amount_disbursed),0) FROM cash_movements WHERE (id=? OR parent_id=?) AND id<>?',[$m['parent_id'],$m['parent_id'],$m['id']])->fetchColumn() : 0; }
function cash_self_limit(): int { return setting_int('cash_exit.self_limit',20000,0,100000000); }
function expense_categories(): array { return array_values(array_unique(array_filter(array_map('trim',explode(',',setting('expense.categories','Fournitures,Transport,Divers')))))); }
/** Montant en toutes lettres (bons de sortie de caisse), ex. 125000 → « cent vingt-cinq mille ». */
function amount_words(int $n): string {
  if($n===0) return 'zéro';
  $u=['','un','deux','trois','quatre','cinq','six','sept','huit','neuf','dix','onze','douze','treize','quatorze','quinze','seize','dix-sept','dix-huit','dix-neuf'];
  $t=[2=>'vingt',3=>'trente',4=>'quarante',5=>'cinquante',6=>'soixante',8=>'quatre-vingt'];
  $lt100=function(int $n) use($u,$t): string {
    if($n<20) return $u[$n];
    $d=intdiv($n,10); $r=$n%10;
    if($d===7||$d===9){ $base=$d===7?'soixante':'quatre-vingt'; $x=10+$r; return $base.($d===7&&$x===11?' et ':'-').$u[$x]; }
    if($r===0) return $t[$d].($d===8?'s':'');
    return $t[$d].($r===1&&$d!==8?' et un':'-'.$u[$r]);
  };
  $lt1000=function(int $n,bool $last) use($lt100): string {
    $c=intdiv($n,100); $r=$n%100; $s=$c===0?'':($c===1?'cent':$lt100($c).' cent'.($r===0&&$last?'s':''));
    $rs=$r?$lt100($r):''; if($rs!=='' && $last===false && $r===80) $rs='quatre-vingt';
    return trim("$s $rs");
  };
  $parts=[]; foreach([[1000000000,'milliard'],[1000000,'million'],[1000,'mille']] as [$v,$w]){ $k=intdiv($n,$v); $n%=$v; if(!$k) continue;
    $parts[]=$w==='mille'?($k===1?'mille':$lt1000($k,false).' mille'):$lt1000($k,true).' '.$w.($k>1?'s':''); }
  if($n) $parts[]=$lt1000($n,true);
  return implode(' ',$parts);
}
/** Sous-requête « montant encaissé » (encaissements validés uniquement). */
/** Remboursements (021) : pièce RB distincte ; un remboursement effectué diminue le montant net encaissé du document. */
function has_refunds(): bool { return has_col('refunds','id'); }
function refunds_on(): bool { return has_refunds() && setting('finance.refunds','0')==='1'; }   // désactivés par défaut
function refunded_sql(string $col,string $on='quote_id'): string { return has_refunds()?"(SELECT COALESCE(SUM(rfx.amount),0) FROM refunds rfx JOIN payments rpx ON rpx.id=rfx.payment_id WHERE rpx.$on=$col AND rpx.status='Validé' AND rfx.status='Remboursé')":'0'; }   // alias propres : $col peut désigner r.* ou p.* de la requête appelante
/** Sous-requête « encaissé net par document » (agrégats de créances). */
function paid_by_sql(string $on): string { $rf=has_refunds()?"-COALESCE((SELECT SUM(r.amount) FROM refunds r WHERE r.payment_id=p.id AND r.status='Remboursé'),0)":''; return "(SELECT p.$on,SUM(p.amount$rf) paid FROM payments p WHERE p.$on IS NOT NULL AND p.status='Validé' GROUP BY p.$on)"; }
function paid_sql(string $col,string $on='quote_id'): string { return "((SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.$on=$col AND p.status='Validé')-".refunded_sql($col,$on).')'; }
function open_session(?int $user=null): ?array { return q("SELECT * FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$user??uid()])->fetch() ?: null; }
/** Numéro de document unique par année (PREFIXE-AAAA-NNNNNN), à appeler dans une transaction. */
function next_doc_number(string $prefix,string $table,string $col): string {
  $y=date('Y'); $start=strlen("$prefix-$y-")+1;
  $n=(int)q("SELECT COALESCE(MAX(CAST(SUBSTRING($col,$start) AS UNSIGNED)),0) FROM $table WHERE $col LIKE ? FOR UPDATE",["$prefix-$y-%"])->fetchColumn();
  return sprintf('%s-%s-%06d',$prefix,$y,$n+1);
}
/* Jeton à usage unique par formulaire de paiement : un double clic ou un renvoi du formulaire ne crée pas de second encaissement. */
function pay_token(string $scope): string { $t=bin2hex(random_bytes(16)); $_SESSION['pay_tok'][$scope]=$t; return $t; }
function pay_token_take(string $scope,string $t): bool { $ok=isset($_SESSION['pay_tok'][$scope]) && $t!=='' && hash_equals($_SESSION['pay_tok'][$scope],$t); unset($_SESSION['pay_tok'][$scope]); return $ok; }

/** Total, déjà payé et reste dû d'une vente ou d'un dossier. $lock verrouille la ligne (à utiliser dans une transaction). */
function doc_due(string $kind,int $id,bool $lock=false): ?array {
  $l=$lock?' FOR UPDATE':'';
  if($kind==='sale') $d=q("SELECT id,agency_id,customer_id,total,status,status='Validée' payable FROM sales WHERE id=?$l",[$id])->fetch();
  else $d=q('SELECT id,agency_id,customer_id,total,status,status IN('.qmarks(q_accepted()).") payable FROM quotes WHERE id=?$l",[...q_accepted(),$id])->fetch();
  if(!$d) return null;
  $on=$kind==='sale'?'sale_id':'quote_id';
  if($lock){
    /* Lecture verrouillante (dernière version validée) : en REPEATABLE READ, une lecture simple verrait l'instantané pris au début de la
       transaction et manquerait un encaissement validé entre-temps par la transaction qui tenait le verrou du document (double paiement). */
    $gross=(int)q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE $on=? AND status='Validé' LOCK IN SHARE MODE",[$id])->fetchColumn();
    $rf=has_refunds()?(int)q("SELECT COALESCE(SUM(r.amount),0) FROM refunds r JOIN payments rp ON rp.id=r.payment_id WHERE rp.$on=? AND rp.status='Validé' AND r.status='Remboursé' LOCK IN SHARE MODE",[$id])->fetchColumn():0;
    $d['paid']=$gross-$rf; $d['gross']=$gross;
  } else $d['paid']=(int)q('SELECT '.paid_sql('?',$on),has_refunds()?[$id,$id]:[$id])->fetchColumn();
  $d['due']=max(0,(int)$d['total']-$d['paid']);
  return $d;
}
/**
 * Encaissement unique (vente comptoir ou dossier). À appeler dans une transaction.
 * Contrôles : caisse ouverte, moyen configuré, référence pour les paiements non espèces, montant ≤ reste dû (pas de double paiement),
 * jeton unique en base. Retourne l'id de l'encaissement.
 */
function record_payment(string $kind,int $id,int $amount,string $method,string $reference,string $token,?int $receiptId=null): int {
  global $db;
  $s=open_session(); if(!$s) throw new DomainException('Ouvrez votre caisse avant d’encaisser.');
  if(!in_array($method,pay_methods(),true)) throw new DomainException('Moyen de paiement non autorisé.');
  if($method!==CASH && trim($reference)==='') throw new DomainException("Référence de transaction obligatoire pour un paiement par $method.");
  $d=doc_due($kind,$id,true);
  if(!$d || !$d['payable']) throw new DomainException('Ce document ne peut pas être encaissé.');
  if($amount<=0) throw new DomainException('Montant invalide.');
  if($amount>$d['due']) throw new DomainException('Le montant dépasse le reste dû ('.fcfa($d['due']).') : paiement déjà enregistré ?');
  $no=next_doc_number('RC','payments','receipt_no');
  $rc=$receiptId!==null && has_receipts();
  q('INSERT INTO payments('.($rc?'receipt_id,':'').'receipt_no,agency_id,cash_session_id,user_id,sale_id,quote_id,method,amount,reference,idem_key) VALUES('.($rc?'?,':'').'?,?,?,?,?,?,?,?,?,?)',
    [...($rc?[$receiptId]:[]),$no,$d['agency_id'],$s['id'],uid(),$kind==='sale'?$id:null,$kind==='quote'?$id:null,$method,$amount,mb_substr(trim($reference),0,60)?:null,$token?:null]);
  $pid=(int)$db->lastInsertId();
  audit('payment.record',"$no ".($kind==='sale'?"vente #$id":"dossier #$id").' '.fcfa($amount)." $method, reste ".fcfa($d['due']-$amount));
  return $pid;
}
/* ---------- Reçus et encaissements centralisés (migration 027) ----------
   Une opération d'encaissement = un reçu BMS-REC-AAAA-NNNNNN qui regroupe une ligne payments par moyen de paiement.
   Tous les parcours (POS, soldes à encaisser, dossier client, Accueil) passent par receipt_collect() : aucun autre code n'écrit un reçu. */
const RECEIPT_PREFIX='BMS-REC';
function has_receipts(): bool { return has_col('payments','receipt_id'); }
/** Refus journalisé hors transaction : un encaissement refusé est annulé (rollback) par l'appelant, le refus doit pourtant rester dans le journal. */
function audit_denied_later(string $details): void {
  static $q=null;
  if($q===null){ $q=[]; register_shutdown_function(function() use(&$q){ global $db; if($db->inTransaction()) $db->rollBack(); foreach($q as $d) audit('access.denied',$d); }); }
  $q[]=$details;
}
/** Plafond de l'encaissement Accueil (payments.collect_limited) : cumul encaissé sur le dossier, paiement compris. 0 = l'Accueil n'encaisse pas. */
function collect_limit(): int { return setting_int('payments.collect_limit',20000,0,100000000); }
/** Droit d'encaisser : caissier (payments.record) ou, après 027, Accueil sous plafond. */
function can_collect(): bool { return can('payments.record') || (has_receipts() && can('payments.collect_limited')); }
/** Accueil (encaissement plafonné, sans accès aux montants) : ne consulte que les reçus qu'il a lui-même émis. */
function receipt_own_only(): bool { return !can('pos.use')&&!can('payments.view')&&!can('payments.record')&&!can('cash.supervise')&&!can('finance.view'); }
/**
 * Numéro séquentiel PREFIXE-AAAA-NNNNNN tiré d'une ligne doc_sequences verrouillée (une par préfixe et par année), à appeler dans une
 * transaction : deux encaissements simultanés sont sérialisés sur cette ligne, jamais numérotés en comptant les lignes. Un numéro émis
 * (reçu validé, même annulé ensuite) n'est jamais réattribué ; si la transaction échoue, rien n'a été émis.
 */
function next_seq_number(string $prefix,string $table,string $col): string {
  $y=(int)date('Y');
  q('INSERT INTO doc_sequences(prefix,year,last) VALUES(?,?,1) ON DUPLICATE KEY UPDATE last=last+1',[$prefix,$y]);
  $n=(int)q('SELECT last FROM doc_sequences WHERE prefix=? AND year=? FOR UPDATE',[$prefix,$y])->fetchColumn();
  $start=strlen("$prefix-$y-")+1;   // garde-fou : jamais en dessous d'un numéro déjà présent dans la table
  $m=(int)q("SELECT COALESCE(MAX(CAST(SUBSTRING($col,$start) AS UNSIGNED)),0) FROM $table WHERE $col LIKE ?",["$prefix-$y-%"])->fetchColumn();
  if($n<=$m){ $n=$m+1; q('UPDATE doc_sequences SET last=? WHERE prefix=? AND year=?',[$n,$prefix,$y]); }
  return sprintf('%s-%d-%06d',$prefix,$y,$n);
}
/** Lignes de paiement d'un formulaire : plusieurs moyens (pay_method[], pay_amount[], pay_ref[]) ou un seul (method, montant, reference). */
function pay_splits_post(string $amountField='amount'): array {
  if(!isset($_POST['pay_method']) || !is_array($_POST['pay_method'])) return [[post('method'),int_post($amountField),post('reference')]];
  $am=is_array($_POST['pay_amount']??null)?$_POST['pay_amount']:[]; $rf=is_array($_POST['pay_ref']??null)?$_POST['pay_ref']:[]; $o=[];
  foreach($_POST['pay_method'] as $k=>$m) $o[]=[is_string($m)?trim($m):'',is_string($am[$k]??null)?(int)preg_replace('/\D/','',$am[$k]):0,is_string($rf[$k]??null)?trim($rf[$k]):''];
  return $o;
}
/**
 * Encaissement central (027), à appeler dans une transaction : crée le reçu puis une ligne payments par moyen (record_payment).
 * $splits : [[moyen, montant, référence], …] ; $tendered : espèces remises par le client (monnaie rendue = remis − part espèces ; 0 = remis exact).
 * Contrôles serveur : droit d'encaisser et plafond Accueil, caisse ouverte, un moyen par ligne, référence hors espèces, document payable
 * verrouillé, total ≤ reste dû, jeton unique (idem_key du reçu et de chaque ligne). Retourne l'id du reçu.
 */
function receipt_collect(string $kind,int $id,array $splits,int $tendered,string $token,string $note=''): int {
  global $db;
  if(!has_receipts()) throw new DomainException('Reçus centralisés indisponibles (migration 027).');
  /* Encaissement sans plafond : payments.record, ou vente comptoir d'un tenant de caisse POS (règle d'avant 027, pos.use + cash.session). */
  $full=can('payments.record') || ($kind==='sale' && can('pos.use') && can('cash.session'));
  if(!$full && !can_collect()){ audit_denied_later("payment.record $kind #$id"); throw new DomainException('Vous n’êtes pas autorisé à encaisser.'); }
  $s=open_session(); if(!$s) throw new DomainException('Ouvrez votre caisse avant d’encaisser.');
  $lines=[]; $seen=[];
  foreach($splits as $sp){ [$m,$a,$ref]=array_pad(array_values((array)$sp),3,''); $m=(string)$m; $a=(int)$a; $ref=trim((string)$ref);
    if($a===0 && $ref==='') continue;   // ligne vide du formulaire
    if($a<=0) throw new DomainException('Montant invalide.');
    if(isset($seen[$m])) throw new DomainException("Moyen « $m » saisi deux fois : regroupez le montant sur une seule ligne.");
    $seen[$m]=true; $lines[]=[$m,$a,$ref]; }
  if(!$lines) throw new DomainException('Saisissez le montant reçu.');
  $sum=array_sum(array_column($lines,1)); $cash=0; foreach($lines as $l) if($l[0]===CASH) $cash=$l[1];
  if($tendered>0 && !$cash) throw new DomainException('Le montant remis ne concerne que la part payée en espèces.');
  if($tendered>0 && $tendered<$cash) throw new DomainException('Le montant remis est inférieur à la part payée en espèces.');
  $d=doc_due($kind,$id,true);
  if(!$d || !$d['payable']) throw new DomainException('Ce document ne peut pas être encaissé.');
  if($sum>$d['due']) throw new DomainException('Le montant dépasse le reste dû ('.fcfa($d['due']).') : paiement déjà enregistré ?');
  // plafond Accueil : cumul brut des encaissements valides du dossier (un remboursement ne libère pas le plafond), ce paiement compris
  if(!$full && $d['gross']+$sum>($lim=collect_limit())){
    audit_denied_later("payment.collect_limited $kind #$id ".fcfa($d['gross']+$sum).' > '.fcfa($lim));
    throw new DomainException($lim?'Encaissement à l’accueil limité à '.fcfa($lim).' par dossier (cumul compris) : orientez le client vers la caisse.':'L’encaissement à l’accueil est désactivé : orientez le client vers la caisse.'); }
  $no=next_seq_number(RECEIPT_PREFIX,'receipts','number');
  q('INSERT INTO receipts(number,agency_id,cash_session_id,user_id,sale_id,quote_id,customer_id,doc_total,paid_before,amount,tendered,change_given,note,idem_key) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$no,$d['agency_id'],$s['id'],uid(),$kind==='sale'?$id:null,$kind==='quote'?$id:null,$d['customer_id']?:null,(int)$d['total'],max(0,$d['paid']),$sum,
     $cash?max($tendered,$cash):null,$cash?max(0,$tendered-$cash):0,mb_substr(trim($note),0,255)?:null,$token?:null]);
  $rid=(int)$db->lastInsertId();
  foreach($lines as $i=>[$m,$a,$ref]) record_payment($kind,$id,$a,$m,$ref,$token!==''?md5("$token#$i"):'',$rid);
  audit('receipt.create',"$no ".($kind==='sale'?"vente #$id":"dossier #$id").' '.fcfa($sum).' ('.implode(' + ',array_map(fn($l)=>fcfa($l[1]).' '.$l[0],$lines)).'), reste '.fcfa($d['due']-$sum));
  return $rid;
}
/** Première ligne de paiement d'un reçu : l'adresse receipt&id=<paiement> reste celle de tous les parcours. */
function receipt_first_payment(int $rid): int { return (int)q('SELECT MIN(id) FROM payments WHERE receipt_id=?',[$rid])->fetchColumn(); }
/** Ligne de paiement d'un reçu, avec caissier, agence, client et document. $where/$params : restrictions (agence, auteur) sur p.* */
function receipt_pay_row(int $pid,string $where='',array $params=[]): ?array {
  return q("SELECT p.*,u.name cashier,a.name agency,q.number qnum,q.total qtotal,COALESCE(cs.name,cq.name) customer,s.total stotal,s.subtotal,s.discount,s.tax,s.tax_rate,s.status sstatus
    FROM payments p JOIN users u ON u.id=p.user_id JOIN agencies a ON a.id=p.agency_id LEFT JOIN sales s ON s.id=p.sale_id LEFT JOIN customers cs ON cs.id=s.customer_id
    LEFT JOIN quotes q ON q.id=p.quote_id LEFT JOIN customers cq ON cq.id=q.customer_id WHERE p.id=?$where",[$pid,...$params])->fetch() ?: null;
}
/** Données d'affichage d'un reçu centralisé (027), figées à l'émission : lignes, montant maintenu (lignes annulées exclues), désignations
    (vente, ou dossier pour la feuille A4), remise et taxe du document, téléphone du client. Partagé par la page du reçu et sa page publique. */
function receipt_sheet_data(array $p,bool $a4): array {
  $R=q('SELECT * FROM receipts WHERE id=?',[$p['receipt_id']])->fetch();
  $rl=q('SELECT * FROM payments WHERE receipt_id=? ORDER BY id',[$R['id']])->fetchAll();
  $live=array_sum(array_map(fn($x)=>$x['status']==='Validé'?(int)$x['amount']:0,$rl));
  $items=$p['sale_id']?q('SELECT * FROM sale_items WHERE sale_id=?',[$p['sale_id']])->fetchAll():[];
  if($a4 && $p['quote_id']) $items=q('SELECT label,qty,unit_price FROM quote_items WHERE quote_id=? ORDER BY id',[$p['quote_id']])->fetchAll();
  $doc=$p['quote_id']?q('SELECT subtotal,discount,tax,tax_rate FROM quotes WHERE id=?',[$p['quote_id']])->fetch():['subtotal'=>$p['subtotal'],'discount'=>$p['discount'],'tax'=>$p['tax'],'tax_rate'=>$p['tax_rate']];
  $phone=$R['customer_id']?(string)q('SELECT phone FROM customers WHERE id=?',[$R['customer_id']])->fetchColumn():'';
  return ['a4'=>$a4,'doc'=>$doc,'phone'=>$phone,'p'=>$p,'R'=>$R,'rlines'=>$rl,'live'=>$live,'items'=>$items,'total'=>(int)$R['doc_total'],
    'paidToDate'=>(int)$R['paid_before']+$live,'change'=>(int)$R['change_given']];
}

/* ---------- Partage d'un reçu (027, phase G) : lien de consultation à jeton, sans envoi automatique ----------
   Le jeton (64 caractères hexadécimaux, aléatoire) n'est jamais stocké : seule son empreinte SHA-256 l'est (receipt_shares.token_hash).
   WhatsApp est ouvert côté navigateur (wa.me) avec un message prérempli ; BMS n'envoie rien et ne sait pas si le message est parti ni lu. */
function share_hours(): int { return setting_int('receipts.share_hours',72,1,720); }
/** Crée un lien de partage ; retourne [id, jeton en clair] (à ne montrer qu'à l'auteur, jamais réenregistré). */
function receipt_share_create(int $rid,string $channel='whatsapp'): array {
  $t=bin2hex(random_bytes(32)); $h=share_hours();
  q('INSERT INTO receipt_shares(receipt_id,token_hash,channel,expires_at,created_by) VALUES(?,?,?,NOW()+INTERVAL ? HOUR,?)',[$rid,hash('sha256',$t),$channel,$h,uid()]);
  return [(int)$GLOBALS['db']->lastInsertId(),$t];
}
/** Lien actif (ni expiré ni révoqué) correspondant au jeton, ou null. */
function receipt_share_find(string $t): ?array {
  if(!preg_match('/^[a-f0-9]{64}$/',$t)) return null;
  return q('SELECT * FROM receipt_shares WHERE token_hash=? AND revoked_at IS NULL AND expires_at>NOW()',[hash('sha256',$t)])->fetch() ?: null;
}
/** Téléphone masqué pour la page publique : indicatif et 2 derniers chiffres visibles (+227 •• •• •• 33). */
function phone_mask(string $ph): string {
  $n=phone_normalize($ph); $d=preg_replace('/\D/','',$n??$ph); if(strlen($d)<4) return '';
  $cc=$n && str_starts_with($n,'+'.PHONE_DEFAULT_CC)?'+'.PHONE_DEFAULT_CC.' ':'';
  return $cc.'•• •• •• '.substr($d,-2);
}
/** Lien WhatsApp (wa.me) avec message prérempli ; sans numéro valide, WhatsApp laisse choisir le destinataire. */
function wa_link(string $phone,string $text): string {
  $n=phone_normalize($phone); return 'https://wa.me/'.($n?substr($n,1):'').'?text='.rawurlencode($text);
}

/* ---------- Annulation d'encaissements et demande de remboursement (phase F) ----------
   Un seul moteur pour l'historique des transactions (pos.php) et la page du reçu (receipts.php). Rien n'est supprimé : les lignes passent
   à « Annulé » avec motif, auteur et date. Règles : motif obligatoire ; séparation des tâches (l'auteur n'annule pas sa propre opération,
   sauf super-administrateur) ; uniquement tant que la session de caisse est ouverte (ensuite : remboursement validé puis versé) ;
   jamais sur une ligne qui porte un remboursement demandé, validé ou versé. Tout est relu sous verrou dans la transaction. */
/** Annule les lignes $pids (et la vente $saleId si elle est annulée avec elles). $author : auteur de l'opération ; $what : libellé du refus
    journalisé. Retourne null si l'annulation est faite, sinon le message à afficher. Les reçus devenus entièrement annulés perdent leurs liens de partage. */
function payments_cancel(array $pids,string $why,?int $saleId,int $author,string $what): ?string {
  global $db; $pids=array_values(array_unique(array_map('intval',$pids))); $why=mb_substr(trim($why),0,255);
  if($why==='') return 'Le motif d’annulation est obligatoire.';
  if(!$pids && !$saleId) return 'Opération introuvable ou déjà annulée.';
  if($author===uid() && !is_super()){ audit('access.denied',"$what : auteur"); return 'Séparation des tâches : une annulation doit être faite par une autre personne que l’auteur de l’opération.'; }
  $ph=implode(',',array_fill(0,max(1,count($pids)),'?'));
  $db->beginTransaction();
  try {
    $sale=$saleId?q('SELECT status,cash_session_id FROM sales WHERE id=? FOR UPDATE',[$saleId])->fetch():null;
    $pays=$pids?q("SELECT * FROM payments WHERE id IN($ph) FOR UPDATE",$pids)->fetchAll():[];
    $err=null;
    if(($saleId && (!$sale || $sale['status']!=='Validée')) || count($pays)!==count($pids) || array_filter($pays,fn($p)=>$p['status']!=='Validé')) $err='Opération introuvable ou déjà annulée.';
    /* Vente : ses encaissements sont relus sous le verrou de la vente (un encaissement enregistré entre-temps n'est pas laissé valide sur une vente annulée) */
    if(!$err && $saleId){ $now=array_map('intval',q("SELECT id FROM payments WHERE sale_id=? AND status='Validé' FOR UPDATE",[$saleId])->fetchAll(PDO::FETCH_COLUMN)); sort($now); $want=$pids; sort($want);
      if($now!==$want) $err='Cette vente a reçu un encaissement entre-temps : rechargez la page avant d’annuler.'; }
    if(!$err){ $sids=array_filter(array_unique([...array_column($pays,'cash_session_id'),...($sale?[$sale['cash_session_id']]:[])]),fn($v)=>$v!==null);
      /* Sessions verrouillées en une seule requête, par identifiant croissant (ordre constant : pas d'interblocage entre deux annulations) */
      $sids=array_map('intval',$sids); sort($sids);
      if($sids && array_diff(q('SELECT id,status FROM cash_sessions WHERE id IN('.implode(',',$sids).') ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR)+array_fill_keys($sids,'?'),['Ouverte'])) $err='Session de caisse clôturée : l’annulation n’est plus possible ici, une régularisation doit passer par la direction financière.';
      if($pays && array_filter($pays,fn($p)=>!$p['cash_session_id'])) $err??='Session de caisse clôturée : l’annulation n’est plus possible ici, une régularisation doit passer par la direction financière.'; }
    if(!$err && $pids && has_refunds() && (int)q("SELECT COUNT(*) FROM refunds WHERE payment_id IN($ph) AND status NOT IN('Refusé','Annulé')",$pids)->fetchColumn())
      $err='Un remboursement est demandé, validé ou versé sur cet encaissement : il ne peut plus être annulé. Annulez d’abord la demande de remboursement, ou menez-la à son terme.';
    if($err){ $db->rollBack(); return $err; }
    if($saleId) q("UPDATE sales SET status='Annulée',cancel_reason=?,cancelled_by=?,cancelled_at=NOW() WHERE id=? AND status='Validée'",[$why,uid(),$saleId]);
    foreach($pays as $p) q("UPDATE payments SET status='Annulé',cancel_reason=?,cancelled_by=?,cancelled_at=NOW() WHERE id=? AND status='Validé'",[$why,uid(),$p['id']]);
    $revoked=[];
    if(has_receipts()) foreach(array_unique(array_filter(array_column($pays,'receipt_id'))) as $rid)
      if(!q("SELECT 1 FROM payments WHERE receipt_id=? AND status='Validé' LIMIT 1",[$rid])->fetchColumn()
         && ($n=q('UPDATE receipt_shares SET revoked_at=NOW(),revoked_by=? WHERE receipt_id=? AND revoked_at IS NULL',[uid(),$rid])->rowCount())) $revoked[(int)$rid]=$n;
    $db->commit();
  } catch(Throwable $e){ if($db->inTransaction()) $db->rollBack(); throw $e; }
  foreach($revoked as $rid=>$n) audit('receipt.share_revoke',q('SELECT number FROM receipts WHERE id=?',[$rid])->fetchColumn()." : $n lien(s) révoqué(s), encaissement annulé");
  return null;
}
/** Montant encore remboursable sur une ligne d'encaissement : montant − remboursements demandés, validés ou versés. */
function refundable(int $pid,bool $lock=false): int {
  return (int)q("SELECT p.amount-COALESCE((SELECT SUM(r.amount) FROM refunds r WHERE r.payment_id=p.id AND r.status NOT IN('Refusé','Annulé')),0) FROM payments p WHERE p.id=?".($lock?' FOR UPDATE':''),[$pid])->fetchColumn();
}
/** Demande de remboursement sur la ligne $pid (déjà contrôlée dans le périmètre de l'appelant). Contrôles relus sous verrou (deux demandes
    simultanées ne dépassent pas le montant encaissé). Retourne l'identifiant de la demande, ou le message d'erreur. La demande doit ensuite
    être validée par une autre personne, puis versée depuis une caisse ouverte (route refund). */
function refund_request(int $pid,int $amt,string $why): int|string {
  global $db; $why=mb_substr(trim($why),0,255);
  if($why==='' || $amt<=0) return 'Montant et motif du remboursement sont obligatoires.';
  $db->beginTransaction();
  try {
    $p=q('SELECT * FROM payments WHERE id=? FOR UPDATE',[$pid])->fetch();
    if(!$p || $p['status']!=='Validé'){ $db->rollBack(); return 'Encaissement introuvable ou annulé : vérifiez le numéro de reçu.'; }
    $av=refundable($pid);
    if($amt>$av){ $db->rollBack(); return 'Le montant dépasse ce qui reste remboursable sur cet encaissement ('.fcfa($av).').'; }
    q('INSERT INTO refunds(agency_id,payment_id,amount,reason,requested_by) VALUES(?,?,?,?,?)',[$p['agency_id'],$p['id'],$amt,$why,uid()]); $id=(int)$db->lastInsertId();
    $db->commit();
  } catch(Throwable $e){ if($db->inTransaction()) $db->rollBack(); throw $e; }
  audit('refund.request',"#$id {$p['receipt_no']} ".fcfa($amt)." : $why");
  notify(array_keys(users_with('refund.approve',(int)$p['agency_id'])),"Remboursement #$id à valider : ".fcfa($amt)." sur {$p['receipt_no']}","refund&id=$id");
  return $id;
}
/** Espèces attendues dans une session : fond + encaissements espèces validés + apports approuvés − sorties décaissées. */
function session_totals(int $sid): array {
  $s=q('SELECT * FROM cash_sessions WHERE id=?',[$sid])->fetch();
  $by=q("SELECT method,COUNT(*) n,SUM(amount) t FROM payments WHERE cash_session_id=? AND status='Validé' GROUP BY method",[$sid])->fetchAll(PDO::FETCH_UNIQUE);
  // seules les sorties versées en espèces diminuent le fond de caisse attendu
  $mv=q("SELECT m.kind,SUM(IF(m.kind='depense',".cash_out_amount().",m.amount)) FROM cash_movements m WHERE m.cash_session_id=? AND ((m.kind='apport' AND m.status='Approuvée') OR (m.kind='depense' AND m.status IN(".CASH_OUT_DONE.") ".(has_cash_exit()?' AND COALESCE(m.payment_method,?)=?':'').")) GROUP BY m.kind",has_cash_exit()?[$sid,CASH,CASH]:[$sid])->fetchAll(PDO::FETCH_KEY_PAIR);
  $cash=(int)($by[CASH]['t']??0);
  $rf=has_refunds()?(int)q("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE cash_session_id=? AND status='Remboursé' AND method=?",[$sid,CASH])->fetchColumn():0;   // remboursements versés en espèces (021)
  return ['methods'=>$by,'cash_in'=>$cash,'apports'=>(int)($mv['apport']??0),'depenses'=>(int)($mv['depense']??0),'refunds'=>$rf,
    'expected'=>(int)$s['opening_float']+$cash+(int)($mv['apport']??0)-(int)($mv['depense']??0)-$rf,
    'total'=>array_sum(array_map(fn($x)=>(int)$x['t'],$by)),
    'sales'=>(int)q("SELECT COUNT(*) FROM sales WHERE cash_session_id=? AND status='Validée'",[$sid])->fetchColumn(),
    'cancelled'=>(int)q("SELECT COUNT(*) FROM payments WHERE cash_session_id=? AND status='Annulé'",[$sid])->fetchColumn()];
}
/** Statut de paiement calculé (jamais saisi). */
function pay_status(int $total,int $paid): string { return $paid<=0?'Non payée':($paid<$total?'Partiellement payée':'Payée'); }
function money_ok_for_session(array $p): bool { return (bool)q("SELECT 1 FROM cash_sessions WHERE id=? AND status='Ouverte'",[$p['cash_session_id']])->fetchColumn(); }
