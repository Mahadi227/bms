<?php
/* Scénarios Caissier / POS (migration 007). Inclus par tests/authz_test.php après frontoffice_cases.php (caisse déjà ouverte avec un fond de 10 000). */
$U['fin']=$mk('fin@t.ne','finance',1); $U['caisse2']=$mk('caisse2@t.ne','caissier',1);
foreach(['fin','caisse2'] as $k){ $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
$tok=fn(string $who,string $page)=>preg_match('/name="token" value="(\w+)"/',$as[$who]->page($page),$m)?$m[1]:'';
$cart=function(string $who,array $add) use(&$as,$P){ $P($who,'r=pos',['action'=>'clear']); foreach($add as $id) $P($who,'r=pos',['action'=>'add','service_id'=>$id]); };
$sess=fn(int $u)=>$db("SELECT * FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$u])->fetch();

echo "Caisse : accès et séparation des rôles\n";
$routes=['register'=>['caisse'=>200,'fin'=>200,'agent'=>403,'acc'=>200,'com'=>403],'transactions'=>['caisse'=>200,'fin'=>200,'dir'=>200,'agent'=>403,'acc'=>403],
  'dues'=>['caisse'=>200,'fin'=>403,'agent'=>403,'acc'=>200],'pos'=>['caisse'=>200,'fin'=>403],
  'cash'=>['caisse'=>403,'fin'=>200],'direction'=>['caisse'=>403],'reports'=>['caisse'=>403],'settings'=>['caisse'=>403],'roles'=>['caisse'=>403],'users'=>['caisse'=>403]];
foreach($routes as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})"); if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"page $rt en $w sans erreur PHP"); }
ok(str_contains($as['caisse']->page('r=dashboard&home=1'),'Ma caisse') && !str_contains($as['caisse']->body,'Supervision caisses'),'menu Caisse du caissier, sans supervision');
$s1=$sess($U['caisse']); ok((bool)$s1,'caisse du caissier ouverte');
$P('caisse','r=register',['action'=>'open','float'=>'5000']); ok((int)$db("SELECT COUNT(*) FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn()===1,'une seule caisse ouverte par caissier');

echo "Vente comptoir\n";
$P('caisse2','r=pos',['action'=>'add','service_id'=>1]); $as['caisse2']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'100000','token'=>'x']);
ok(!(int)$db('SELECT COUNT(*) FROM sales WHERE user_id=?',[$U['caisse2']])->fetchColumn(),'vente impossible sans caisse ouverte');
$cart('caisse',[1,1]); ok(str_contains($as['caisse']->page('r=pos'),'200 000 FCFA'),'ticket : quantités et total calculés');
$P('caisse','r=pos',['action'=>'set','service_id'=>1,'qty'=>'3']); ok(str_contains($as['caisse']->page('r=pos'),'300 000 FCFA'),'ticket : quantité modifiable');
$b=$as['caisse']->body; ok(str_contains($b,'<em><span aria-hidden="true">× 3</span><span class="sr">, déjà 3 au ticket</span></em>') && str_contains($b,'<dt>Total</dt>') && str_contains($b,'href="#pos-t"') && str_contains($b,'id="pos-t"') && str_contains($b,'Encaisser · 300 000 FCFA') && substr_count($b,'aria-label="Quantité de')===1,'vente comptoir : quantité sur la tuile, total, accès rapide au ticket, bouton d’encaissement au montant');
$aid=(int)$db('SELECT activity_id FROM services WHERE id=1')->fetchColumn(); if(!$aid){ $db("INSERT INTO activities(code,name,department_id) SELECT 'TPOS','Catégorie POS test',MIN(id) FROM departments"); $aid=(int)$db('SELECT id FROM activities WHERE code='."'TPOS'")->fetchColumn(); $db('UPDATE services SET activity_id=? WHERE id=1',[$aid]); }
$b=$as['caisse']->page("r=pos&cat=$aid"); $other=(int)$db('SELECT id FROM services WHERE active=1 AND (activity_id IS NULL OR activity_id<>?) LIMIT 1',[$aid])->fetchColumn();
ok(str_contains($b,'class="on" aria-current="true"') && str_contains($b,'name="service_id" value="1"') && (!$other || !str_contains($b,'name="action" value="add"><input type="hidden" name="service_id" value="'.$other.'"')) && str_contains($b,"action=\"?r=pos&amp;cat=$aid\"") && str_contains($b,'<input type="hidden" name="action" value="set"><input type="hidden" name="qty" value="0">'),'vente comptoir : filtre par catégorie (les formulaires gardent le filtre), retrait d’une ligne par quantité 0');
$P('caisse',"r=pos&cat=$aid",['action'=>'set','service_id'=>1,'qty'=>'0']); ok(!str_contains($as['caisse']->page('r=pos'),'Retirer une unité de') && $as['caisse']->req('r=pos&cat=99999999')->code===200,'vente comptoir : ligne retirée, catégorie inconnue ignorée');
$P('caisse','r=pos',['action'=>'add','service_id'=>1]); $P('caisse','r=pos',['action'=>'set','service_id'=>1,'qty'=>'3']);
$P('caisse','r=pos',['action'=>'dec','service_id'=>1]);
ok(str_contains($as['caisse']->page('r=pos&q=karapak'),'karapak') && !str_contains($as['caisse']->body,'plasma'),'recherche de produits et services');
$P('caisse','r=pos',['action'=>'discount','discount'=>'1000']); ok($audited('access.denied','pos.discount') && !str_contains($as['caisse']->page('r=pos'),'Remise :'),'remise refusée sans permission pos.discount');
$n0=(int)$db('SELECT COUNT(*) FROM sales')->fetchColumn();
$t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Mobile Money','tendered'=>'250000','reference'=>'MM1','token'=>$t]);
ok((int)$db('SELECT COUNT(*) FROM sales')->fetchColumn()===$n0,'paiement électronique supérieur au total refusé');
$t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Chèque inconnu','tendered'=>'200000','token'=>$t]);
ok((int)$db('SELECT COUNT(*) FROM sales')->fetchColumn()===$n0,'moyen de paiement non configuré refusé');
$t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'50000','token'=>$t]);
ok((int)$db('SELECT COUNT(*) FROM sales')->fetchColumn()===$n0,'paiement partiel refusé sans client identifié');
$t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'250000','token'=>$t]); $sale=$last('sales'); $pay=$last('payments'); $loc=$as['caisse']->loc;
$as['caisse']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'250000','token'=>$t]);
$S=$db('SELECT * FROM sales WHERE id=?',[$sale])->fetch(); $PY=$db('SELECT * FROM payments WHERE id=?',[$pay])->fetch();
ok((int)$db('SELECT COUNT(*) FROM sales')->fetchColumn()===$n0+1,'double validation du même ticket : une seule vente');
ok($S && (int)$S['total']===200000 && $S['cash_session_id']==$s1['id'] && $S['user_id']==$U['caisse'] && $S['created_at'] && (int)$PY['amount']===200000 && $PY['sale_id']==$sale && $PY['cash_session_id']==$s1['id'],'vente et encaissement liés à la session, utilisateur et date enregistrés');
ok(preg_match('/^RC-\d{4}-\d{6}$/',$PY['receipt_no']) && $loc==="receipt&id=$pay",'numéro de reçu unique, redirection vers le reçu');
$rc=$as['caisse']->page("r=receipt&id=$pay&print=1"); ok(str_contains($rc,'thermal') && str_contains($rc,'Monnaie rendue : <b>50 000 FCFA') && !str_contains($rc,'DUPLICATA'),'reçu thermique : monnaie rendue');
ok(str_contains($as['caisse']->page("r=receipt&id=$pay&print=1"),'DUPLICATA'),'réimpression marquée DUPLICATA');
ok($audited('sale.pos',"#$sale %") && $audited('payment.record',$PY['receipt_no'].'%'),'vente et encaissement journalisés');

echo "Paiement partiel et solde\n";
$cart('caisse',[2]); $P('caisse','r=pos',['action'=>'customer','customer_id'=>$cid]);
$t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'100000','token'=>$t]); $ps=$last('sales');
ok((int)$db('SELECT customer_id FROM sales WHERE id=?',[$ps])->fetchColumn()===$cid && (int)$db("SELECT SUM(amount) FROM payments WHERE sale_id=?",[$ps])->fetchColumn()===100000,'paiement partiel avec client identifié');
ok(str_contains($as['caisse']->page("r=receipt&id={$last('payments')}"),'Reste dû : <b>200 000 FCFA'),'reçu partiel : reste dû');
ok(str_contains($as['caisse']->page('r=dues'),"#$ps"),'vente partielle dans les soldes à encaisser');
$t=$tok('caisse','r=dues'); preg_match_all('/name="kind" value="sale"><input type="hidden" name="id" value="'.$ps.'"><input type="hidden" name="token" value="(\w+)"/',$as['caisse']->body,$m); $t=$m[1][0]??'';
$as['caisse']->req('r=dues',['kind'=>'sale','id'=>$ps,'amount'=>'250000','method'=>'Espèces','token'=>$t]); ok((int)$db("SELECT SUM(amount) FROM payments WHERE sale_id=?",[$ps])->fetchColumn()===100000,'solde : montant supérieur au reste dû refusé (pas de double paiement)');
$as['caisse']->page('r=dues'); preg_match('/name="id" value="'.$ps.'"><input type="hidden" name="token" value="(\w+)"/',$as['caisse']->body,$m);
$as['caisse']->req('r=dues',['kind'=>'sale','id'=>$ps,'amount'=>'200000','method'=>'Virement','reference'=>'VIR-1','token'=>$m[1]??'']);
ok((int)$db("SELECT SUM(amount) FROM payments WHERE sale_id=? AND status='Validé'",[$ps])->fetchColumn()===300000 && !str_contains($as['caisse']->page('r=dues'),"#$ps<"),'solde encaissé par virement, vente soldée');

echo "Factures\n";
$as['caisse']->page('r=transactions&tab=sales'); $as['caisse']->req('r=invoice',['kind'=>'sale','id'=>$sale]); $inv=$last('invoices'); $l1=$as['caisse']->loc;
$as['caisse']->page('r=transactions&tab=sales'); $as['caisse']->req('r=invoice',['kind'=>'sale','id'=>$sale]);
$I=$db('SELECT * FROM invoices WHERE id=?',[$inv])->fetch();
ok($I && preg_match('/^FA-\d{4}-\d{6}$/',$I['number']) && (int)$I['total']===200000 && $l1==="invoice&id=$inv" && (int)$db('SELECT COUNT(*) FROM invoices WHERE sale_id=?',[$sale])->fetchColumn()===1,'facture numérotée, une seule par vente');
ok(str_contains($as['caisse']->page("r=invoice&id=$inv"),'Statut : Payée'),'facture : statut payé calculé depuis les encaissements');
ok(str_starts_with($as['caisse']->page("r=invoice&id=$inv&format=pdf"),'%PDF'),'facture PDF');
$as['caisse']->page('r=transactions'); $as['caisse']->req('r=invoice',['kind'=>'quote','id'=>$qid]); ok(str_contains($as['caisse']->page('r=invoice&id='.$last('invoices')),'Partiellement payée'),'facture de commande : partiellement payée');

echo "Sorties de caisse\n";
$nb=(int)$db('SELECT COUNT(*) FROM cash_movements')->fetchColumn();
$P('caisse','r=register',['action'=>'movement','kind'=>'depense','amount'=>'5000','reason'=>'Achat encre','category'=>'Fournitures','beneficiary'=>'']);
ok((int)$db('SELECT COUNT(*) FROM cash_movements')->fetchColumn()===$nb,'sortie de caisse sans bénéficiaire refusée');
$P('caisse','r=register',['action'=>'movement','kind'=>'depense','amount'=>'5000','reason'=>'Achat encre','category'=>'Inventée','beneficiary'=>'Papeterie Niamey']);
ok((int)$db('SELECT COUNT(*) FROM cash_movements')->fetchColumn()===$nb,'sortie de caisse : catégorie hors paramétrage refusée');
$P('caisse','r=register',['action'=>'movement','kind'=>'depense','amount'=>'5000','reason'=>'Achat encre','category'=>'Fournitures','beneficiary'=>'Papeterie Niamey','proof'=>'Facture 118']); $mv=$last('cash_movements');
ok($db('SELECT status FROM cash_movements WHERE id=?',[$mv])->fetchColumn()==='Demandée','demande de sortie enregistrée, en attente');
$P('caisse','r=register',['action'=>'decide','id'=>$mv,'decision'=>'approve']); ok($as['caisse']->code===403 && $db('SELECT status FROM cash_movements WHERE id=?',[$mv])->fetchColumn()==='Demandée','caissier : approbation de sa propre sortie refusée');
ok(str_contains($as['fin']->page('r=cash'),'Achat encre'),'responsable financier : demandes visibles en supervision');
$P('fin','r=register',['action'=>'decide','id'=>$mv,'decision'=>'approve']); ok($db('SELECT status FROM cash_movements WHERE id=?',[$mv])->fetchColumn()==='Approuvée' && $audited('cash.movement_approve',"#$mv%"),'sortie approuvée par le responsable financier');
ok($db('SELECT number FROM cash_movements WHERE id=?',[$mv])->fetchColumn()===null && (int)$db("SELECT COUNT(*) FROM cash_movements WHERE cash_session_id=? AND status='Décaissée'",[$s1['id']])->fetchColumn()===0,'sortie approuvée : pas encore décaissée ni numérotée');
$P('caisse2','r=register',['action'=>'disburse','id'=>$mv]); ok($as['caisse2']->code===403 && $db('SELECT status FROM cash_movements WHERE id=?',[$mv])->fetchColumn()==='Approuvée','décaissement par un autre caissier refusé');
$as['caisse']->page('r=register'); $as['caisse']->req('r=register',['action'=>'disburse','id'=>$mv]);
$M=$db('SELECT * FROM cash_movements WHERE id=?',[$mv])->fetch();
ok($M['status']==='Décaissée' && preg_match('/^BSC-\d{4}-\d{6}$/',(string)$M['number']) && (int)$M['disbursed_by']===$U['caisse'] && $M['disbursed_at'] && $audited('cash.disburse',$M['number'].'%') && $as['caisse']->loc==="cash_voucher&id=$mv",'décaissement par le caissier : bon de sortie de caisse numéroté et tracé');
$P('caisse','r=register',['action'=>'disburse','id'=>$mv]); ok($db('SELECT number FROM cash_movements WHERE id=?',[$mv])->fetchColumn()===$M['number'] && (int)$db("SELECT COUNT(*) FROM audit_log WHERE action='cash.disburse' AND details LIKE ?",["%#$mv %"])->fetchColumn()===1,'double décaissement impossible');
$bv=$as['caisse']->page("r=cash_voucher&id=$mv");
ok(str_contains($bv,'SORTIE DE CAISSE') && str_contains($bv,$M['number']) && str_contains($bv,'Cinq mille francs CFA') && str_contains($bv,'Papeterie Niamey') && str_contains($bv,'Directeur général') && str_contains($bv,'Comptable') && str_contains($bv,'TOTAL SORTIE DE CAISSE') && !str_contains($bv,'DUPLICATA'),'bon de sortie de caisse : montant en lettres, bénéficiaire, signatures');
ok(str_contains($as['caisse']->page("r=cash_voucher&id=$mv"),'DUPLICATA') && (int)$db("SELECT COUNT(*) FROM audit_log WHERE action='cash.voucher_print' AND details=?",[$M['number']])->fetchColumn()===2,'réimpression journalisée et marquée duplicata');
ok($as['caisse2']->req("r=cash_voucher&id=$mv")->code===404 && !str_contains($as['caisse2']->page('r=cash_vouchers&tab=bons'),$M['number']) && !str_contains($as['caisse2']->page('r=cash_vouchers&status=all'),$M['number']),'un autre caissier ne voit pas ce bon');
ok(str_contains($as['fin']->page('r=cash_vouchers&tab=bons&q='.urlencode($M['number'])),$M['number']) && !str_contains($as['fin']->page('r=cash_vouchers&tab=bons&category=Transport'),$M['number']),'archives des bons : recherche par numéro et par catégorie');
ok($as['agent']->req('r=cash_vouchers')->code===403,'bons de sortie de caisse refusés hors caisse/finance');
$P('caisse','r=register',['action'=>'movement','kind'=>'depense','amount'=>'1000','reason'=>'Taxi','category'=>'Transport','beneficiary'=>'Chauffeur']); $mv3=$last('cash_movements');
$P('fin','r=register',['action'=>'decide','id'=>$mv3,'decision'=>'approve']);
$P('caisse','r=register',['action'=>'movement','kind'=>'depense','amount'=>'999999999','reason'=>'Trop','category'=>'Divers','beneficiary'=>'X']); $mv2=$last('cash_movements');
$P('fin','r=register',['action'=>'decide','id'=>$mv2,'decision'=>'approve']); ok($db('SELECT status FROM cash_movements WHERE id=?',[$mv2])->fetchColumn()==='Demandée','sortie supérieure aux espèces disponibles refusée');

echo "Annulations\n";
$P('caisse','r=transactions',['type'=>'sale','id'=>$sale,'reason'=>'Erreur']); ok($as['caisse']->code===403 && $db('SELECT status FROM sales WHERE id=?',[$sale])->fetchColumn()==='Validée','caissier : annulation refusée (permission pos.cancel)');
$P('fin','r=transactions',['type'=>'sale','id'=>$sale,'reason'=>'']); ok($db('SELECT status FROM sales WHERE id=?',[$sale])->fetchColumn()==='Validée','annulation sans motif refusée');
$P('fin','r=transactions',['type'=>'sale','id'=>$sale,'reason'=>'Double saisie client']);
ok($db('SELECT status FROM sales WHERE id=?',[$sale])->fetchColumn()==='Annulée' && $db('SELECT status FROM payments WHERE id=?',[$pay])->fetchColumn()==='Annulé' && (int)$db('SELECT cancelled_by FROM payments WHERE id=?',[$pay])->fetchColumn()===$U['fin'] && $audited('sale.cancel',"vente #$sale%"),'annulation tracée : vente et encaissement conservés, marqués annulés');
ok(str_contains($as['caisse']->page("r=receipt&id=$pay"),'ENCAISSEMENT ANNULÉ') && str_contains($as['caisse']->page("r=invoice&id=$inv"),'VENTE ANNULÉE'),'reçu et facture signalent l’annulation');
$t=$tok('caisse','r=quote&id='.$qid); ok($t!=='' && str_contains($as['caisse']->body,'Encaisser'),'dossier encore payable');

echo "Clôture et écarts\n";
$T=session_totals_test($db,(int)$s1['id']);
ok($T===10000+(int)$db("SELECT COALESCE(SUM(amount),0) FROM payments WHERE cash_session_id=? AND method='Espèces' AND status='Validé'",[$s1['id']])->fetchColumn()-5000,'espèces attendues = fond + espèces validées − sorties décaissées');
$P('caisse','r=register',['action'=>'close','counted'=>(string)($T-1000),'note'=>'']); ok((bool)$sess($U['caisse']),'clôture avec écart refusée sans déclaration');
$P('caisse','r=register',['action'=>'close','counted'=>(string)($T-1000),'note'=>'Billet de 1000 manquant']);
$C=$db('SELECT * FROM cash_sessions WHERE id=?',[$s1['id']])->fetch();
ok($C['status']==='Clôturée' && (int)$C['expected_cash']===$T && (int)$C['difference']===-1000 && $audited('cash.difference',"#{$s1['id']}%"),'clôture : attendu, compté et écart déclarés et journalisés');
ok($db('SELECT status FROM cash_movements WHERE id=?',[$mv2])->fetchColumn()==='Expirée' && $db('SELECT status FROM cash_movements WHERE id=?',[$mv3])->fetchColumn()==='Expirée','demandes non traitées et sorties approuvées non décaissées expirées à la clôture');
ok(str_starts_with($as['caisse']->page("r=register&id={$s1['id']}&format=pdf"),'%PDF') && str_contains($as['caisse']->page("r=register&id={$s1['id']}"),'Journal de caisse'),'rapport de clôture (PDF) et journal');
$pq=(int)$db('SELECT id FROM payments WHERE quote_id=? ORDER BY id LIMIT 1',[$qid])->fetchColumn();
$P('fin','r=transactions',['type'=>'payment','id'=>$pq,'reason'=>'test']); ok($db('SELECT status FROM payments WHERE id=?',[$pq])->fetchColumn()==='Validé','annulation impossible après clôture de la caisse');
$as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'1000','method'=>'Espèces','token'=>$t]); ok((int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn()===1,'encaissement impossible caisse clôturée');
ok($as['caisse2']->req("r=register&id={$s1['id']}")->code===404,'un caissier ne consulte pas la caisse d’un autre');

echo "Supervision, rapports, historique\n";
ok(str_contains($as['dir']->page('r=direction'),'Caisses ouvertes') && str_contains($as['dir']->body,'Écarts de caisse'),'direction : caisses et écarts');
ok(str_contains($as['dir']->page('r=cash'),$PY['receipt_no']) && str_contains($as['dir']->body,'Billet de 1000 manquant'),'supervision : encaissements et déclarations d’écart');
ok(str_contains($as['dir']->page('r=reports&sec[]=synthese&sec[]=caisses'),'Encaissements'),'rapports : encaissements distincts des ventes');
ok(!str_contains($as['caisse2']->page('r=transactions'),$PY['receipt_no']) && str_contains($as['caisse']->page('r=transactions'),$PY['receipt_no']),'historique : le caissier ne voit que ses opérations');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'delete','id'=>$U['caisse']]); ok((bool)$db('SELECT 1 FROM users WHERE id=?',[$U['caisse']])->fetchColumn(),'caissier avec historique financier non supprimable');
ok((int)$db('SELECT COUNT(*) FROM payments')->fetchColumn()===(int)$db('SELECT MAX(id) FROM payments')->fetchColumn(),'aucun encaissement supprimé');

echo "Paramètres de caisse\n";
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'XOF','address'=>'Niamey','phone'=>'+227 00','pay_methods'=>'Mobile Money, Carte bancaire','pos_discount'=>'5','expense_cats'=>'Fournitures, Transport, Divers, Loyer']);
ok($db("SELECT v FROM settings WHERE k='expense.categories'")->fetchColumn()==='Fournitures,Transport,Divers,Loyer','catégories de dépenses configurables');
ok($db("SELECT v FROM settings WHERE k='payment.methods'")->fetchColumn()==='Espèces,Mobile Money,Carte bancaire' && $db("SELECT v FROM settings WHERE k='pos.max_discount'")->fetchColumn()==='5','moyens de paiement configurables, espèces toujours inclus');
$P('caisse2','r=register',['action'=>'open','float'=>'0']); $cart('caisse2',[1]); ok(str_contains($as['caisse2']->page('r=pos'),'<option>Carte bancaire</option>') && !str_contains($as['caisse2']->body,'<option>Virement</option>'),'caisse : moyens configurés proposés');

function session_totals_test(callable $db,int $sid): int {
  $s=$db('SELECT opening_float FROM cash_sessions WHERE id=?',[$sid])->fetchColumn();
  $c=$db("SELECT COALESCE(SUM(amount),0) FROM payments WHERE cash_session_id=? AND method='Espèces' AND status='Validé'",[$sid])->fetchColumn();
  $m=$db("SELECT COALESCE(SUM(CASE kind WHEN 'apport' THEN amount ELSE -COALESCE(amount_disbursed,amount) END),0) FROM cash_movements WHERE cash_session_id=? AND ((kind='apport' AND status='Approuvée') OR (kind='depense' AND status IN('Décaissée','Clôturée') AND COALESCE(payment_method,'Espèces')='Espèces'))",[$sid])->fetchColumn();
  $r=(int)$db("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE cash_session_id=? AND status='Remboursé' AND method='Espèces'",[$sid])->fetchColumn(); /* 021 : remboursements en espèces versés */
  return (int)$s+(int)$c+(int)$m-$r;
}
