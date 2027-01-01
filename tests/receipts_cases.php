<?php /* Reçus et encaissements centralisés (027) : une opération = un reçu BMS-REC-AAAA-NNNNNN regroupant une ligne payments par moyen ;
   numérotation atomique (doc_sequences), idempotence, plafond Accueil, annulation partielle, rapprochement caisse, réimpression, état avant 027.
   Inclus en fin de tests/authz_test.php (réutilise $P, $tok, $sess, $cart de frontoffice_cases.php et cash_cases.php). */
echo "Reçus et encaissements centralisés\n";
$y=date('Y'); $err=fn(string $b)=>(bool)preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b);
foreach(['caisse','fin','acc','agent'] as $k) if(!isset($as[$k])) $as[$k]=(new Client($base))->login("$k@t.ne",$pw);
if(!$sess($U['caisse'])) $P('caisse','r=register',['action'=>'open','float'=>'0']);
$cust=function(string $n) use($pdo): int { $pdo->prepare('INSERT INTO customers(agency_id,name) VALUES(1,?)')->execute([$n]); return (int)$pdo->lastInsertId(); };
$quote=function(int $total,int $c) use($pdo,$U): int { $pdo->prepare("INSERT INTO quotes(agency_id,customer_id,user_id,total,subtotal,status) VALUES(1,?,?,?,?,'Accepté')")->execute([$c,$U['com'],$total,$total]); return (int)$pdo->lastInsertId(); };
$dueTok=fn(string $who,string $kind,int $id)=>preg_match('/name="kind" value="'.$kind.'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="token" value="(\w+)"/',$as[$who]->page('r=dues'),$m)?$m[1]:'';
$pay=function(string $who,int $q,array $f) use(&$as,$dueTok){ $t=$dueTok($who,'quote',$q); $as[$who]->req('r=dues',$f+['kind'=>'quote','id'=>$q,'token'=>$t]); return $t; };
$recs=fn(int $q)=>$db('SELECT * FROM receipts WHERE quote_id=? ORDER BY id',[$q])->fetchAll();
$lines=fn(int $rid)=>$db('SELECT * FROM payments WHERE receipt_id=? ORDER BY id',[$rid])->fetchAll();
$cashIn=fn(int $sid)=>(int)$db("SELECT COALESCE(SUM(amount),0) FROM payments WHERE cash_session_id=? AND method='Espèces' AND status='Validé'",[$sid])->fetchColumn();
$seq=fn()=>(int)$db("SELECT last FROM doc_sequences WHERE prefix='BMS-REC' AND year=?",[(int)$y])->fetchColumn();

// Encaissement intégral, un moyen : un reçu BMS-REC, une ligne payments RC rattachée
$c1=$cust('Client Reçus 1'); $q1=$quote(30000,$c1);
$t1=$pay('caisse',$q1,['amount'=>'30000','method'=>'Espèces']); $R=$recs($q1); $L=$R?$lines((int)$R[0]['id']):[];
ok(count($R)===1 && preg_match("/^BMS-REC-$y-\d{6}$/",$R[0]['number']) && (int)$R[0]['amount']===30000 && (int)$R[0]['doc_total']===30000 && (int)$R[0]['paid_before']===0 && (int)$R[0]['customer_id']===$c1,'encaissement intégral : reçu BMS-REC, données figées');
ok(count($L)===1 && preg_match('/^RC-\d{4}-\d{6}$/',$L[0]['receipt_no']) && (int)$L[0]['amount']===30000 && $as['caisse']->loc==="receipt&id={$L[0]['id']}",'une ligne de paiement RC rattachée, redirection vers le reçu');
ok($audited('receipt.create',$R[0]['number'].' dossier #'.$q1.' %') && $audited('payment.record',$L[0]['receipt_no'].'%'),'reçu et ligne journalisés');
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}"); ok(str_contains($b,'Reçu '.$R[0]['number']) && !str_contains($b,'DUPLICATA') && str_contains($b,'Reste dû : <b>0 FCFA') && str_contains($b,'trente mille francs CFA'),'reçu : numéro, solde, somme en toutes lettres');
$pc=fn()=>(int)$db('SELECT print_count FROM receipts WHERE id=?',[$R[0]['id']])->fetchColumn();
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}"); ok($pc()===0 && !str_contains($b,'DUPLICATA') && str_contains($b,'rc-pv') && str_contains($b,'href="?r=receipt&amp;id='.$L[0]['id'].'&amp;print=1">Imprimer'),'aperçu (rechargé) : ni compté ni DUPLICATA, non imprimable, « Imprimer » produit l’exemplaire');
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}&print=1"); ok($pc()===1 && !str_contains($b,'DUPLICATA') && str_contains($b,'data-autoprint') && !str_contains($b,'rc-pv'),'première impression : original, impression ouverte, comptée');
ok(str_contains($as['caisse']->page("r=receipt&rid={$R[0]['id']}&print=1"),'DUPLICATA') && $pc()===2,'réimpression (aussi par numéro de reçu) : DUPLICATA, compteur d’impressions');
ok(str_contains($as['caisse']->page("r=receipt&id={$L[0]['id']}"),'DUPLICATA') && $pc()===2,'aperçu d’un reçu déjà imprimé : DUPLICATA annoncé, non compté');
// Rejeu du même formulaire : rien de plus
$as['caisse']->req('r=dues',['kind'=>'quote','id'=>$q1,'amount'=>'30000','method'=>'Espèces','token'=>$t1]); ok(count($recs($q1))===1,'double clic / renvoi du formulaire : aucun second reçu');

// Acompte puis solde, plusieurs moyens dans une même opération
$c2=$cust('Client Reçus 2'); $q2=$quote(100000,$c2);
$pay('caisse',$q2,['amount'=>'40000','method'=>'Espèces']); $R=$recs($q2);
ok(count($R)===1 && (int)$R[0]['amount']===40000 && str_contains($as['caisse']->page('r=dues'),'?r=quote&amp;id='.$q2.'"'),'acompte : reçu partiel, dossier toujours à encaisser');
$n0=$seq();
$pay('caisse',$q2,['pay_method'=>['Mobile Money','Espèces'],'pay_amount'=>['35000',''],'pay_ref'=>['','']]); ok(count($recs($q2))===1 && $seq()===$n0,'Mobile Money sans référence : refusé, aucun numéro consommé');
$pay('caisse',$q2,['pay_method'=>['Espèces','Espèces'],'pay_amount'=>['10000','5000'],'pay_ref'=>['','']]); ok(count($recs($q2))===1,'même moyen sur deux lignes : refusé');
$pay('caisse',$q2,['pay_method'=>['Mobile Money','Espèces'],'pay_amount'=>['50000','20000'],'pay_ref'=>['MM-777','']]); ok(count($recs($q2))===1,'total supérieur au reste dû (60 000) : refusé');
$pay('caisse',$q2,['pay_method'=>['Mobile Money','Espèces',''],'pay_amount'=>['35000','25 000',''],'pay_ref'=>['MM-778','','']]); $R=$recs($q2); $L=count($R)===2?$lines((int)$R[1]['id']):[];
ok(count($R)===2 && (int)$R[1]['amount']===60000 && (int)$R[1]['paid_before']===40000 && count($L)===2 && $L[0]['method']==='Mobile Money' && $L[0]['reference']==='MM-778' && (int)$L[1]['amount']===25000,'solde en deux moyens : un reçu, deux lignes, référence enregistrée');
ok($R[1]['number']===sprintf('BMS-REC-%s-%06d',$y,(int)substr($R[0]['number'],-6)+1) && $seq()===(int)substr($R[1]['number'],-6),'numérotation séquentielle sans trou, tirée de doc_sequences');
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}"); ok(str_contains($b,'Déjà payé avant ce reçu : 40 000') && str_contains($b,'réf. MM-778') && str_contains($b,'Mode : Mobile Money + Espèces') && str_contains($b,'Reste dû : <b>0 FCFA'),'reçu multi-moyens : déjà payé, lignes, solde');
ok(!str_contains($as['caisse']->page('r=dues'),'?r=quote&amp;id='.$q2.'"'),'dossier soldé : retiré des soldes à encaisser');

// Vente comptoir en deux moyens : la monnaie rendue est figée sur le reçu
$cart('caisse',[1]); $t=$tok('caisse','r=pos');
$as['caisse']->req('r=pos',['action'=>'pay','pay_method'=>['Mobile Money','Espèces'],'pay_amount'=>['1000','10000000'],'pay_ref'=>['MM-POS',''],'token'=>$t]);
$sl=$db('SELECT * FROM sales ORDER BY id DESC LIMIT 1')->fetch(); $R=$db('SELECT * FROM receipts WHERE sale_id=?',[$sl['id']])->fetch(); $L=$R?$lines((int)$R['id']):[];
ok($R && $sl['method']==='Mixte' && (int)$R['amount']===(int)$sl['total'] && count($L)===2 && (int)$L[0]['amount']===1000 && (int)$L[1]['amount']===(int)$sl['total']-1000,'POS : espèces + Mobile Money, la part électronique imputée en premier');
ok($R && (int)$R['tendered']===10000000 && (int)$R['change_given']===10000000-((int)$sl['total']-1000) && str_contains($as['caisse']->page("r=receipt&id={$L[0]['id']}"),'Monnaie rendue : <b>'.number_format((int)$R['change_given'],0,',',' ').' FCFA'),'monnaie rendue calculée sur la seule part espèces et imprimée');
$cart('caisse',[1]); $t=$tok('caisse','r=pos'); $nS=(int)$db('SELECT COUNT(*) FROM sales')->fetchColumn();
$as['caisse']->req('r=pos',['action'=>'pay','pay_method'=>['Mobile Money'],'pay_amount'=>['99999999'],'pay_ref'=>['MM-X'],'token'=>$t]); ok((int)$db('SELECT COUNT(*) FROM sales')->fetchColumn()===$nS,'POS : paiement électronique supérieur au total refusé');

// Numérotation simultanée : deux transactions sont sérialisées sur la ligne de séquence (pas de doublon, pas d'échec silencieux)
$pdo2=new PDO($server.";dbname=$test",$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction(); $pdo->exec("UPDATE doc_sequences SET last=last+1 WHERE prefix='BMS-REC' AND year=$y");
$pdo2->exec('SET SESSION innodb_lock_wait_timeout=1'); $pdo2->beginTransaction(); $blocked=false;
try{ $pdo2->exec("INSERT INTO doc_sequences(prefix,year,last) VALUES('BMS-REC',$y,1) ON DUPLICATE KEY UPDATE last=last+1"); } catch(PDOException $x){ $blocked=str_contains($x->getMessage(),'Lock wait timeout'); }
$pdo2->rollBack(); $pdo->rollBack();
ok($blocked,'encaissements simultanés : le second attend la ligne de séquence du premier');

// Accueil & Réception : sa propre caisse, cumul du dossier plafonné (20 000 par défaut)
$c3=$cust('Client Accueil'); $q3=$quote(30000,$c3);
$pay('acc',$q3,['amount'=>'5000','method'=>'Espèces']); ok(!$recs($q3),'Accueil sans caisse ouverte : encaissement refusé');
$P('acc','r=register',['action'=>'open','float'=>'0']); ok((bool)$sess($U['acc']) && $as['acc']->loc==='dues','Accueil : ouvre sa propre caisse, renvoyé vers les soldes à encaisser');
ok(str_contains($as['acc']->page('r=dues'),'limité à <b>20 000 FCFA</b>') && !$err($as['acc']->body),'Accueil : plafond affiché');
$pay('acc',$q3,['amount'=>'15000','method'=>'Espèces']); $R=$recs($q3); ok(count($R)===1 && (int)$R[0]['user_id']===$U['acc'],'Accueil : encaissement sous le plafond');
$pay('acc',$q3,['amount'=>'6000','method'=>'Espèces']); ok(count($recs($q3))===1 && $audited('access.denied',"payment.collect_limited quote #$q3 %"),'Accueil : cumul au-delà du plafond refusé et journalisé');
$pay('caisse',$q3,['amount'=>'15000','method'=>'Espèces']); ok(count($recs($q3))===2,'au-delà du plafond, le caissier encaisse');
ok($as['acc']->req("r=receipt&id={$lines((int)$recs($q3)[1]['id'])[0]['id']}")->code===404 && $as['acc']->req("r=receipt&id={$lines((int)$recs($q3)[0]['id'])[0]['id']}")->code===200,'Accueil : ne consulte que les reçus qu’il a émis');
ok($as['agent']->req('r=dues',['kind'=>'quote','id'=>$q3,'amount'=>'1','method'=>'Espèces','token'=>'x'])->code===403,'sans droit d’encaissement : refusé');
$q5=$quote(2000,$c3); $t=$dueTok('acc','quote',$q5); $P('acc','r=register',['action'=>'close','counted'=>'15000']);
$as['acc']->req('r=dues',['kind'=>'quote','id'=>$q5,'amount'=>'2000','method'=>'Espèces','token'=>$t]); ok($t!=='' && !$sess($U['acc']) && !$recs($q5),'Accueil : caisse clôturée, plus d’encaissement');

// Annulation d'une ligne : reçu partiellement annulé, solde recalculé, la caisse ne compte plus la ligne
$R=$recs($q2)[1]; $L=$lines((int)$R['id']); $sid=(int)$L[1]['cash_session_id']; $before=$cashIn($sid);
$P('fin','r=transactions',['type'=>'payment','id'=>$L[1]['id'],'reason'=>'Billet refusé']);
ok($db('SELECT status FROM payments WHERE id=?',[$L[1]['id']])->fetchColumn()==='Annulé' && str_contains($as['caisse']->page("r=receipt&id={$L[0]['id']}"),'PARTIELLEMENT ANNULÉ – montant maintenu : 35 000'),'annulation d’une ligne : reçu partiellement annulé, jamais supprimé');
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}"); ok(str_contains($b,'(hors lignes annulées) : 75 000 FCFA') && str_contains($b,'Reste dû : <b>25 000 FCFA') && str_contains($b,'>Encaisser le solde<'),'reçu partiellement annulé : soldes hors ligne annulée, « Encaisser le solde » proposé');
$b=$as['caisse']->page("r=receipt&id={$L[0]['id']}&format=a4"); ok(str_contains($b,'Dont annulé') && str_contains($b,'<b>25 000 FCFA</b>'),'feuille A4 partiellement annulée : montant annulé, reste dû');
ok(str_contains($as['caisse']->page('r=dues'),'?r=quote&amp;id='.$q2.'"') && (int)$db('SELECT amount FROM receipts WHERE id=?',[$R['id']])->fetchColumn()===60000,'solde recalculé depuis les lignes, reçu d’origine inchangé');
ok($cashIn($sid)===$before-25000,'rapprochement : les espèces de la caisse ne comptent plus la ligne annulée');
// Rapprochement : chaque ligne de reçu est un encaissement de caisse, et la somme des lignes valides égale les montants des reçus non annulés
$gap=(int)$db("SELECT COUNT(*) FROM receipts r WHERE r.amount<>(SELECT SUM(p.amount) FROM payments p WHERE p.receipt_id=r.id) OR EXISTS(SELECT 1 FROM payments p WHERE p.receipt_id=r.id AND p.cash_session_id<>r.cash_session_id)")->fetchColumn();
ok($gap===0,'rapprochement : montant du reçu = somme de ses lignes, même caisse');

// Écrans (phases D/E) : registre, synthèse, filtres, export, nouvel encaissement guidé, feuille A4
$R1=$recs($q1)[0]; $R2=$recs($q2); $RA=$recs($q3)[0];
$b=$as['caisse']->page('r=receipts'); ok($as['caisse']->code===200 && !$err($b) && str_contains($b,'Encaissé aujourd’hui') && str_contains($b,$R1['number']),'registre des reçus : synthèse et liste');
ok(!str_contains($b,$RA['number']) && str_contains($as['fin']->page('r=receipts'),$RA['number']),'caissier : ses reçus seulement ; finance : tous les reçus de l’agence');
$b=$as['fin']->page('r=receipts&q='.urlencode($R1['number'])); ok(str_contains($b,$R1['number']) && !str_contains($b,$R2[1]['number']),'recherche par numéro de reçu');
$b=$as['fin']->page('r=receipts&method='.urlencode('Mobile Money')); ok(str_contains($b,$R2[1]['number']) && !str_contains($b,$R1['number']),'filtre par moyen de paiement');
$b=$as['fin']->page('r=receipts&status=cancelled'); ok(str_contains($b,$R2[1]['number']) && str_contains($b,'Partiellement annulé') && !str_contains($b,$R1['number']),'filtre des reçus annulés');
$b=$as['fin']->page('r=receipts&status=partial&period=month'); ok(str_contains($b,$R2[0]['number']) && !str_contains($b,$R1['number']),'filtre des dossiers non soldés');
// Dossier réglé en deux reçus : le premier n’est plus « non soldé » ; la synthèse compte les dossiers, pas les reçus
$c7=$cust('Client Deux Reçus'); $q7=$quote(9000,$c7); $pay('caisse',$q7,['amount'=>'4000','method'=>'Espèces']);
$kp=fn()=>preg_match('/Dossiers non soldés \(mois\)<\/span><b>(\d+)<\/b>/',$as['fin']->page('r=receipts'),$g)?(int)$g[1]:-1; $k0=$kp();
$pay('caisse',$q7,['amount'=>'5000','method'=>'Espèces']); $R7=$recs($q7);
$b=$as['fin']->page('r=receipts&status=partial&period=month'); ok(count($R7)===2 && !str_contains($b,$R7[0]['number']) && $kp()===$k0-1,'dossier soldé par un second reçu : retiré des non soldés, synthèse par dossier');
ok(!$err($as['fin']->page('r=receipts&page=99')) && $as['fin']->code===200,'pagination serveur : page hors limite ramenée à la dernière');
$as['fin']->req('r=receipts&format=csv'); ok($as['fin']->code===200 && str_contains($as['fin']->body,$R1['number']) && $audited('receipt.export','%'),'export CSV journalisé');
ok($as['caisse']->req('r=receipts&format=csv')->code===403,'export réservé à la supervision');
ok(str_contains($as['caisse']->page('r=dashboard&home=1'),'?r=receipt_new"') && str_contains($as['caisse']->body,'?r=receipts"'),'menu Caisse : nouvel encaissement et reçus');
ok($as['agent']->req('r=receipt_new')->code===403 && $as['agent']->req('r=receipts')->code===403,'sans droit d’encaissement : écrans refusés');
// Nouvel encaissement guidé : recherche du client, choix du dossier, espèces remises
$c6=$cust('Client Guichet Unique'); $q6=$quote(12000,$c6);
$b=$as['caisse']->page('r=receipt_new&c='.urlencode('Guichet Unique')); ok(!$err($b) && str_contains($b,'Client Guichet Unique') && str_contains($b,'doc=quote-'.$q6),'recherche client : dossiers à encaisser proposés');
$b=$as['caisse']->page("r=receipt_new&doc=quote-$q6"); ok(str_contains($b,'Reste dû') && str_contains($b,'12 000 FCFA') && str_contains($b,'data-rc-submit') && preg_match('/name="token" value="(\w+)"/',$b,$mm),'dossier choisi : montants et formulaire d’encaissement');
$as['caisse']->req('r=receipt_new',['kind'=>'quote','id'=>$q6,'token'=>$mm[1]??'','pay_method'=>['Espèces','Mobile Money'],'pay_amount'=>['12000',''],'pay_ref'=>['',''],'tendered'=>'20000','note'=>'Payé au guichet']);
$R6=$recs($q6)[0]??null; ok($R6 && (int)$R6['amount']===12000 && (int)$R6['tendered']===20000 && (int)$R6['change_given']===8000 && $R6['note']==='Payé au guichet' && str_starts_with($as['caisse']->loc,'receipt&id='),'encaissement guidé : reçu, espèces remises, monnaie rendue, observation');
$as['caisse']->req('r=receipt_new',['kind'=>'quote','id'=>$q6,'token'=>$mm[1]??'','pay_method'=>['Espèces'],'pay_amount'=>['12000'],'pay_ref'=>['']]); ok(count($recs($q6))===1,'encaissement guidé : renvoi du formulaire refusé');
ok(str_contains($as['caisse']->page("r=receipt_new&doc=quote-$q6"),'Ce document est soldé'),'dossier soldé : plus de formulaire');
// Feuille A4 au format du carnet ; DUPLICATA par format
$pid6=$lines((int)$R6['id'])[0]['id'];
ok(!str_contains($as['caisse']->page("r=receipt&id=$pid6&format=a4"),'DUPLICATA') && !$audited('receipt.print',$R6['number'].' A4'),'feuille A4 : l’aperçu n’est pas une impression');
$b=$as['caisse']->page("r=receipt&id=$pid6&format=a4&print=1"); ok(str_contains($b,'class="paper rcs"') && str_contains($b,'N° '.$R6['number']) && str_contains($b,'Quantités') && str_contains($b,'Arrêté le présent reçu à la somme de : <b>Douze mille francs CFA') && !str_contains($b,'DUPLICATA'),'feuille A4 : modèle du carnet, somme en toutes lettres, original');
ok(str_contains($as['caisse']->page("r=receipt&id=$pid6&format=a4&print=1"),'DUPLICATA') && $audited('receipt.print',$R6['number'].' A4'),'feuille A4 réimprimée : DUPLICATA, production journalisée');
ok(str_contains($as['caisse']->page("r=receipt&id=$pid6"),'Feuille A4') && str_contains($as['caisse']->body,'Enregistrer au format PDF'),'reçu : choix ticket 80 mm / A4, PDF par le navigateur');
// Partage WhatsApp (phase G) : lien à jeton (seule l'empreinte est en base), page publique en lecture seule, expiration, révocation, refus journalisés
$rid6=(int)$R6['id']; $as['caisse']->req('r=receipt_share',['rid'=>$rid6]);
$S=$db('SELECT * FROM receipt_shares WHERE receipt_id=? ORDER BY id DESC',[$rid6])->fetchAll();
ok(count($S)===1 && strlen($S[0]['token_hash'])===64 && $as['caisse']->loc==="receipt&rid=$rid6" && (strtotime($S[0]['expires_at'])-time())>71*3600 && $audited('receipt.share',$R6['number'].' lien #'.$S[0]['id'].' WhatsApp, valable 72 h (lien créé ; envoi non confirmé)'),'lien de partage créé (72 h), journalisé sans confirmation d’envoi');
$b=$as['caisse']->page("r=receipt&rid=$rid6"); $tk=preg_match('/receipt_public&amp;t=([a-f0-9]{64})/',$b,$tm)?$tm[1]:'';
ok($tk!=='' && hash('sha256',$tk)===$S[0]['token_hash'] && !$db('SELECT 1 FROM receipt_shares WHERE token_hash=?',[$tk])->fetchColumn() && str_contains($b,'href="https://wa.me/') && str_contains($b,'Ouvrir WhatsApp') && str_contains($b,'BMS ne sait pas si le message est parti'),'page du reçu : lien, WhatsApp prérempli, jeton jamais stocké en clair');
$pub=new Client($base); $b=$pub->page("r=receipt_public&t=$tk");
ok($pub->code===200 && str_contains($b,'N° '.$R6['number']) && str_contains($b,'class="paper rcs"') && !str_contains($b,'nav-toggle') && !str_contains($b,'name="csrf"') && !$err($b),'page publique : feuille du reçu en lecture seule, sans menu ni formulaire');
$h=curl_init("$base/index.php?r=receipt_public&t=$tk"); curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true]); $raw=(string)curl_exec($h); curl_close($h);
ok(stripos($raw,'Set-Cookie')===false && stripos($raw,'Cache-Control: no-store')!==false && stripos($raw,'Referrer-Policy: no-referrer')!==false && stripos($raw,'X-Robots-Tag: noindex')!==false,'page publique : sans session ni cookie, non mise en cache, sans référent, non indexée');
ok((int)$db('SELECT views FROM receipt_shares WHERE id=?',[$S[0]['id']])->fetchColumn()===2 && $audited('receipt.public_view',$R6['number'].' lien #'.$S[0]['id']),'consultations comptées et journalisées');
$h=curl_init("$base/index.php?r=receipt_public&t=$tk"); curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_USERAGENT=>'WhatsApp/2.24.1 A']); curl_exec($h); $hc=curl_getinfo($h,CURLINFO_RESPONSE_CODE); curl_close($h);
ok($hc===200 && (int)$db('SELECT views FROM receipt_shares WHERE id=?',[$S[0]['id']])->fetchColumn()===2 && $audited('receipt.public_view',$R6['number'].' lien #'.$S[0]['id'].' (aperçu automatique)'),'aperçu automatique de WhatsApp : servi, journalisé, non compté comme ouverture');
$pub->req('r=receipt_public&t='.str_repeat('a',64)); ok($pub->code===404 && str_contains($pub->body,'Lien invalide ou expiré') && $audited('receipt.public_denied','jeton invalide, expiré ou révoqué'),'jeton inconnu : refusé et journalisé');
$db('UPDATE receipt_shares SET expires_at=NOW()-INTERVAL 1 MINUTE WHERE id=?',[$S[0]['id']]); ok($pub->req("r=receipt_public&t=$tk")->code===404,'lien expiré : refusé');
$db('UPDATE receipt_shares SET expires_at=NOW()+INTERVAL 1 HOUR WHERE id=?',[$S[0]['id']]); ok($pub->req("r=receipt_public&t=$tk")->code===200,'lien encore valable : accessible');
ok($as['agent']->req('r=receipt_share',['rid'=>$rid6])->code===403 && $as['caisse']->req('r=receipt_share')->code===405,'partage : permission et méthode contrôlées');
$as['caisse']->req('r=receipt_share',['action'=>'revoke','id'=>$S[0]['id']]);
ok($db('SELECT revoked_at FROM receipt_shares WHERE id=?',[$S[0]['id']])->fetchColumn()!==null && $pub->req("r=receipt_public&t=$tk")->code===404 && $audited('receipt.share_revoke',$R6['number'].' lien #'.$S[0]['id']) && str_contains($as['caisse']->page("r=receipt&rid=$rid6"),'Révoqué'),'révocation : le lien ne donne plus accès');
$as['caisse']->req('r=receipt_share',['rid'=>$rid6]); $tk2=preg_match('/receipt_public&amp;t=([a-f0-9]{64})/',$as['caisse']->page("r=receipt&rid=$rid6"),$tm)?$tm[1]:'';
$pdo->exec("INSERT INTO audit_log(action,details,ip) SELECT 'receipt.public_denied','test-limite','127.0.0.1' FROM (SELECT 1 FROM information_schema.columns LIMIT 20) x");
$pub->req('r=receipt_public&t='.str_repeat('c',64)); $lim=$pub->code; $okv=$pub->req("r=receipt_public&t=$tk2")->code; $pdo->exec("DELETE FROM audit_log WHERE action='receipt.public_denied' AND details='test-limite'");
ok($tk2!=='' && $lim===429 && $okv===200 && $pub->req('r=receipt_public&t='.str_repeat('c',64))->code===404,'tentatives répétées depuis une adresse : jetons invalides bloqués (20 refus en 15 min), lien valable toujours servi');
$db("UPDATE payments SET status='Annulé' WHERE receipt_id=?",[$rid6]); $b=$as['caisse']->page("r=receipt&rid=$rid6"); $pb=$pub->page("r=receipt_public&t=$tk2"); $as['caisse']->req('r=receipt_share',['rid'=>$rid6]); $nS=(int)$db('SELECT COUNT(*) FROM receipt_shares WHERE receipt_id=?',[$rid6])->fetchColumn();
$db("UPDATE payments SET status='Validé' WHERE receipt_id=?",[$rid6]);
ok(str_contains($b,'ce reçu ne peut pas être partagé. Un lien est encore actif') && !str_contains($b,'Ouvrir WhatsApp') && str_contains($b,'Révoquer') && str_contains($pb,'Encaissement annulé.') && $nS===2,'reçu annulé : plus de message WhatsApp ni de nouveau lien, le lien actif se révoque, la page publique le signale');
// Annulation et remboursement depuis le reçu (phase F) : moteur unique avec l'historique des transactions (payments_cancel) et les remboursements (refund_request)
$st=fn(int $pid)=>$db('SELECT status FROM payments WHERE id=?',[$pid])->fetchColumn(); $nRf=fn()=>(int)$db('SELECT COUNT(*) FROM refunds')->fetchColumn();
$c9=$cust('Client Reçus F'); $q9=$quote(50000,$c9);
$pay('caisse',$q9,['pay_method'=>['Mobile Money','Espèces'],'pay_amount'=>['15000','20000'],'pay_ref'=>['MM-901','']]);
$R9=$recs($q9)[0]??null; $rid9=(int)($R9['id']??0); $L9=$lines($rid9); [$la,$lb]=[(int)($L9[0]['id']??0),(int)($L9[1]['id']??0)];
$b=$as['fin']->page("r=receipt&rid=$rid9");
ok($R9 && count($L9)===2 && str_contains($b,'Annulation et remboursement') && str_contains($b,'action="?r=receipt_cancel"') && str_contains($b,'Les remboursements sont désactivés') && !$err($b),'reçu : panneau d’annulation pour la finance, remboursements désactivés annoncés');
ok(!str_contains($as['caisse']->page("r=receipt&rid=$rid9"),'action="?r=receipt_cancel"') && $as['caisse']->req('r=receipt_cancel',['rid'=>$rid9,'lines'=>[$la],'reason'=>'x'])->code===403 && $st($la)==='Validé','caissier : ni formulaire ni annulation (permission pos.cancel)');
ok($as['fin']->req('r=receipt_cancel')->code===405 && $as['agent']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$lb,'amount'=>'1','reason'=>'x'])->code===403,'annulation et remboursement : méthode et permission contrôlées');
$as['fin']->req('r=receipt_cancel',['rid'=>$rid9,'lines'=>[$la],'reason'=>'']); ok($st($la)==='Validé','annulation sans motif refusée');
$as['fin']->req('r=receipt_cancel',['rid'=>$rid9,'lines'=>[$la,$pid6],'reason'=>'Test']); ok($st($la)==='Validé' && $st((int)$pid6)==='Validé' && $audited('access.denied','receipt.cancel '.$R9['number'].' : ligne étrangère au reçu'),'ligne d’un autre reçu : refusée et journalisée');
$as['fin']->req('r=receipt_cancel',['rid'=>$rid9,'lines'=>[$la],'reason'=>'Doublon Mobile Money']);
$paidQ=fn(int $q)=>(int)$db("SELECT COALESCE(SUM(p.amount),0)-COALESCE((SELECT SUM(f.amount) FROM refunds f JOIN payments x ON x.id=f.payment_id WHERE x.quote_id=? AND x.status='Validé' AND f.status='Remboursé'),0) FROM payments p WHERE p.quote_id=? AND p.status='Validé'",[$q,$q])->fetchColumn();
$b=$as['fin']->page("r=receipt&rid=$rid9");
ok($st($la)==='Annulé' && $st($lb)==='Validé' && $paidQ($q9)===20000 && $audited('payment.cancel',$R9['number'].' : Doublon Mobile Money (1 encaissement(s) annulé(s) : '.$L9[0]['receipt_no'].')') && str_contains($b,'PARTIELLEMENT ANNULÉ') && str_contains($b,'Doublon Mobile Money'),'annulation partielle depuis le reçu : ligne annulée avec motif, solde du dossier recalculé, journalisée');
$n00=$nRf(); $as['fin']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$lb,'amount'=>'5000','reason'=>'Geste commercial']); ok($nRf()===$n00 && !$db('SELECT 1 FROM refunds WHERE payment_id=?',[$lb])->fetchColumn(),'remboursements désactivés : aucune demande');
$rfOld=$db("SELECT v FROM settings WHERE k='finance.refunds'")->fetchColumn(); $db("INSERT INTO settings(k,v) VALUES('finance.refunds','1') ON DUPLICATE KEY UPDATE v='1'");
$n0=$nRf(); $as['fin']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$lb,'amount'=>'25000','reason'=>'Trop']); $as['fin']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$la,'amount'=>'1000','reason'=>'Ligne annulée']);
$as['fin']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$lb,'amount'=>'5000','reason'=>'']); ok($nRf()===$n0,'remboursement : montant supérieur au remboursable, ligne annulée, motif manquant refusés');
$as['fin']->req('r=receipt_refund',['rid'=>$rid9,'line'=>$lb,'amount'=>'8000','reason'=>'Erreur de quantité']); $F=$db('SELECT * FROM refunds WHERE payment_id=? ORDER BY id DESC',[$lb])->fetch();
ok($F && (int)$F['amount']===8000 && $F['status']==='Demandé' && $as['fin']->loc==="refund&id={$F['id']}" && $audited('refund.request',"#{$F['id']} {$L9[1]['receipt_no']} % : Erreur de quantité"),'demande de remboursement depuis le reçu : circuit existant (en attente de validation), journalisée');
$b=$as['fin']->page("r=receipt&rid=$rid9");
ok(str_contains($b,'Remboursements liés à ce reçu') && str_contains($b,'En attente de validation') && str_contains($b,'remboursable 12 000') && str_contains($b,'Aucune ligne annulable'),'reçu : remboursement en cours affiché, reste remboursable, plus d’annulation possible');
ok(str_contains($b,'data-max="12000"') && str_contains($b,'max="12000"') && str_contains($as['fin']->page('r=transactions&tab=payments'),'Remboursement engagé'),'plafond du remboursement propre à la ligne ; historique : plus de formulaire d’annulation sur une ligne remboursée');
$as['fin']->req('r=receipt_cancel',['rid'=>$rid9,'lines'=>[$lb],'reason'=>'Annuler malgré tout']); ok($st($lb)==='Validé','ligne portant un remboursement engagé : annulation refusée');
$db("INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='refund.disburse' WHERE r.code='caissier'");   // droit accordé par 027 (retiré puis rendu par finance_cases)
$as['super']->req('r=refund',['id'=>$F['id'],'action'=>'approve','note'=>'']);
$b=$as['caisse']->page('r=register');
ok(!$err($b) && str_contains($b,'Remboursements à verser') && str_contains($b,'action="?r=refund" class="rg-pay"') && str_contains($b,'name="id" value="'.$F['id'].'"') && str_contains($b,'Erreur de quantité'),'Ma caisse : remboursement validé à verser, formulaire de versement du circuit existant');
$as['caisse']->req('r=refund',['id'=>$F['id'],'action'=>'disburse','method'=>'Espèces','reference'=>'']);
$RB=(string)$db('SELECT number FROM refunds WHERE id=?',[$F['id']])->fetchColumn(); $b=$as['caisse']->page('r=register'); $sid9=(int)$db('SELECT cash_session_id FROM refunds WHERE id=?',[$F['id']])->fetchColumn();
ok($RB!=='' && str_contains($b,'Annulations et remboursements') && str_contains($b,$RB) && str_contains($b,$L9[0]['receipt_no']) && str_contains($b,'Doublon Mobile Money') && str_contains($as['caisse']->page("r=register&id=$sid9"),'Remboursement</b>') && str_contains($as['caisse']->body,$RB),'Ma caisse et journal de la session : remboursement versé et annulation affichés');
$b=$as['fin']->page('r=register'); $os=(string)strstr((string)strstr($b,'id="rg-os"'),'</section>',true); $nOpen=(int)$db("SELECT COUNT(*) FROM cash_sessions WHERE status='Ouverte'")->fetchColumn(); ok($nOpen>0 && str_contains($os,'href="?r=register&amp;id='.$sid9.'"') && str_contains($os,'<span class="badge warn">'.$nOpen.'</span>'),'supervision : la caisse ouverte figure dans « Caisses ouvertes » avec le bon nombre');
$b=$as['fin']->page('r=register'); ok(!$err($b) && str_contains($b,'Caisses ouvertes') && str_contains($b,'Clôtures du jour') && str_contains($b,'Historique des sessions') && str_contains($b,'href="?r=register&amp;id='.$sid9.'"'),'supervision : caisses ouvertes en direct, clôtures du jour, historique');
$F=$db('SELECT * FROM refunds WHERE id=?',[$F['id']])->fetch(); $b=$as['fin']->page("r=receipt&rid=$rid9");
ok($F['status']==='Remboursé' && str_starts_with((string)$F['number'],'RB-') && $paidQ($q9)===12000 && str_contains($b,(string)$F['number']) && str_contains($b,'badge ok">Remboursé'),'remboursement validé puis versé par le caissier : solde du dossier diminué, affiché sur le reçu');
// Annulation totale : liens de partage révoqués ; séparation des tâches ; vente comptoir renvoyée à l'annulation de la vente
$c10=$cust('Client Reçus F2'); $q10=$quote(9000,$c10); $pay('caisse',$q10,['amount'=>'9000','method'=>'Espèces']); $R10=$recs($q10)[0]??null; $rid10=(int)($R10['id']??0); $L10=$lines($rid10);
$as['caisse']->req('r=receipt_share',['rid'=>$rid10]);
$db('UPDATE receipts SET user_id=? WHERE id=?',[$U['fin']??0,$rid10]); $db('UPDATE payments SET user_id=? WHERE receipt_id=?',[$U['fin']??0,$rid10]);
$b=$as['fin']->page("r=receipt&rid=$rid10"); $as['fin']->req('r=receipt_cancel',['rid'=>$rid10,'lines'=>[$L10[0]['id']],'reason'=>'Erreur']);
ok(str_contains($b,'Vous avez émis ce reçu') && $st((int)$L10[0]['id'])==='Validé' && $audited('access.denied','receipt.cancel '.$R10['number'].' : auteur'),'séparation des tâches : l’auteur du reçu ne peut pas l’annuler');
$db('UPDATE receipts SET user_id=? WHERE id=?',[$U['caisse'],$rid10]); $db('UPDATE payments SET user_id=? WHERE receipt_id=?',[$U['caisse'],$rid10]);
$as['fin']->req('r=receipt_cancel',['rid'=>$rid10,'lines'=>[$L10[0]['id']],'reason'=>'Client parti sans payer']);
ok($st((int)$L10[0]['id'])==='Annulé' && !$db('SELECT 1 FROM receipt_shares WHERE receipt_id=? AND revoked_at IS NULL',[$rid10])->fetchColumn() && $db('SELECT 1 FROM receipt_shares WHERE receipt_id=?',[$rid10])->fetchColumn() && $audited('receipt.share_revoke',$R10['number'].' : 1 lien(s) révoqué(s), encaissement annulé') && str_contains($as['fin']->page("r=receipt&rid=$rid10"),'ENCAISSEMENT ANNULÉ'),'annulation totale : reçu marqué annulé, liens de partage révoqués et journalisés');
$rs=(int)$db('SELECT id FROM receipts WHERE sale_id IS NOT NULL ORDER BY id LIMIT 1')->fetchColumn(); $Ls=$rs?$lines($rs):[];
$as['fin']->req('r=receipt_cancel',['rid'=>$rs,'lines'=>array_column($Ls,'id'),'reason'=>'Test vente']);
ok($rs && $Ls && !array_filter($Ls,fn($x)=>$st((int)$x['id'])!==$x['status']) && str_contains($as['fin']->page("r=receipt&rid=$rs"),'l’annulation se fait sur la vente'),'reçu de vente comptoir : annulation renvoyée à la vente (historique), aucune ligne modifiée');
if($rfOld===false) $db("DELETE FROM settings WHERE k='finance.refunds'"); else $db("UPDATE settings SET v=? WHERE k='finance.refunds'",[$rfOld]);

// Avant la migration 027 : les parcours d'encaissement d'origine fonctionnent sans les reçus
run_sql($pdo,"$root/database/027_recus_down.sql");
$c4=$cust('Client Avant 027'); $q4=$quote(5000,$c4); $t=$dueTok('caisse','quote',$q4); $as['caisse']->req('r=dues',['kind'=>'quote','id'=>$q4,'amount'=>'5000','method'=>'Espèces','token'=>$t]);
$legacy=(int)$db('SELECT MIN(id) FROM payments WHERE quote_id=?',[$q4])->fetchColumn();
ok((int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$q4])->fetchColumn()===1,'avant 027 : encaissement d’origine (un reçu RC)');
$okp=true; foreach([['r=dues','caisse'],['r=pos','caisse'],["r=receipt&id=$legacy",'caisse'],['r=register','caisse'],['r=dashboard','caisse']] as [$rt,$who]){ $bb=$as[$who]->page($rt); if($as[$who]->code!==200||$err($bb)){ $okp=false; echo "    $rt ($who) : {$as[$who]->code}\n"; } }
ok($okp,'avant 027 : pages de caisse sans erreur');
ok($as['acc']->req('r=dues')->code===403,'avant 027 : l’Accueil n’encaisse pas');
ok((new Client($base))->req('r=receipt_public&t='.str_repeat('a',64))->code===404,'avant 027 : aucun lien public');
run_sql($pdo,"$root/database/027_recus.sql");
ok(str_contains($as['caisse']->page("r=receipt&id=$legacy"),'Reçu RC-'),'après 027 : un ancien reçu RC s’affiche toujours');
// Gestion de caisse : synthèse de la caisse ouverte, reçus de la caisse, fiche de session
$sc=$sess($U['caisse']); $b=$as['caisse']->page('r=register'); $rc1=$sc?$db('SELECT id FROM receipts WHERE cash_session_id=? ORDER BY id DESC LIMIT 1',[$sc['id']])->fetchColumn():false;
ok($as['caisse']->code===200 && !$err($b) && str_contains($b,'Reçus de cette caisse') && str_contains($b,'Espèces attendues') && str_contains($b,'name="counted"') && ($rc1===false || str_contains($b,'?r=receipt&amp;rid='.$rc1.'"')),'Ma caisse : synthèse, reçus de la caisse ouverte, clôture');
$b=$sc?$as['caisse']->page('r=register&id='.$sc['id']):''; ok($sc && !$err($b) && str_contains($b,'cf-hero') && str_contains($b,'Résumé de clôture') && str_contains($b,'Journal de caisse') && str_contains($b,'format=pdf'),'fiche de session : en-tête, journal, résumé, rapport PDF');
ok(str_contains($as['super']->page('r=settings'),'name="collect_limit" min="0" max="100000000" step="1" value="20000"'),'Paramètres : plafond de l’encaissement Accueil réglable');
ok(str_contains($as['super']->body,'name="share_hours" min="1" max="720" step="1" value="72"'),'Paramètres : validité des liens de partage réglable');
