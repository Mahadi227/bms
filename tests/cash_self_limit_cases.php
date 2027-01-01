<?php /* Seuil de validation caissier (Paramètres cash_exit.self_limit, 20 000 par défaut) : sous le seuil, le caissier en caisse valide et décaisse
   lui-même en une opération (y compris sa propre demande) ; à partir du seuil, seul un responsable habilité autorise le paiement.
   Inclus par tests/authz_test.php après cash_vouchers_list_cases.php (réutilise $newReq). */
echo "Seuil de validation caissier\n";
$st=fn(int $id)=>$db('SELECT * FROM cash_movements WHERE id=?',[$id])->fetch();
if(!(int)$db("SELECT COUNT(*) FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn()) $P('caisse','r=register',['action'=>'open','float'=>'100000']);
$sid=(int)$db("SELECT id FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn();
$e0=session_totals_test($db,$sid);
ok($sid>0 && $e0>=25000,'caisse ouverte avec assez d’espèces');

// Sous le seuil : demande de l'accueil, payée directement par le caissier
$s1=$newReq('acc',['beneficiary'=>'Seuil petit','line_label'=>['Timbres'],'line_amount'=>['19 999']]);
$b=$as['caisse']->page("r=cash_exit&id=$s1");
ok($as['caisse']->code===200 && str_contains($b,'id="cx-direct"') && str_contains($b,'Valider et décaisser') && str_contains($as['caisse']->page('r=cash_vouchers'),"cash_exit&amp;id=$s1\""),'sous le seuil : le caissier voit la demande et peut la valider et la décaisser');
ok(str_contains($as['caisse']->page('r=dashboard'),'Sorties à décaisser') && str_contains($as['caisse']->page('r=cash_vouchers'),'le caissier valide et paie directement'),'tableau de bord du caissier et circuit affiché');
ok(!str_contains($as['acc']->page("r=cash_exit&id=$s1"),'id="cx-direct"') && str_contains($as['acc']->body,'un caissier peut la valider'),'le demandeur sans caisse : pas de paiement direct, circuit expliqué');
$P('acc',"r=cash_exit&id=$s1",['action'=>'direct','id'=>$s1]); ok($st($s1)['status']==='Demandée','paiement direct refusé sans droit de caisse');
$P('caisse',"r=cash_exit&id=$s1",['action'=>'direct','id'=>$s1,'amount_disbursed'=>'20000','method'=>'Espèces']); ok($st($s1)['status']==='Demandée','paiement direct au-delà du montant demandé refusé');
$P('caisse',"r=cash_exit&id=$s1",['action'=>'direct','id'=>$s1,'amount_disbursed'=>'19999','method'=>'Espèces']); $S=$st($s1);
ok($S['status']==='Décaissée' && (int)$S['decided_by']===$U['caisse'] && (int)$S['disbursed_by']===$U['caisse'] && (int)$S['amount_authorized']===19999 && (int)$S['amount_disbursed']===19999 && (int)$S['cash_session_id']===$sid && preg_match('/^BSC-\d{4}-\d{6}$/',(string)$S['number']),'validé et décaissé par le caissier : BSC numéroté, rattaché à sa caisse');
ok($audited('cash.movement_approve',"#$s1 %validation caissier sous le seuil%") && $audited('cash.disburse',$S['number']." #$s1 %") && $as['caisse']->loc==="cash_voucher&id=$s1",'validation et décaissement journalisés, redirection vers le bon');
ok(session_totals_test($db,$sid)===$e0-19999,'espèces attendues diminuées du montant payé');
$P('caisse',"r=cash_exit&id=$s1",['action'=>'direct','id'=>$s1]); ok((int)$db("SELECT COUNT(*) FROM audit_log WHERE action='cash.disburse' AND details LIKE ?",["% #$s1 %"])->fetchColumn()===1,'paiement direct non rejouable');

// Propre demande du caissier sous le seuil (brouillon) : autorisée par la règle
$s2=$newReq('caisse',['beneficiary'=>'Seuil propre','line_label'=>['Eau'],'line_amount'=>['1500'],'submit'=>'0']);
ok($st($s2)['status']==='Brouillon' && str_contains($as['caisse']->page("r=cash_exit&id=$s2"),'même pour votre propre demande'),'brouillon du caissier : paiement direct proposé');
$P('caisse',"r=cash_exit&id=$s2",['action'=>'direct','id'=>$s2,'method'=>'Espèces']); ok($st($s2)['status']==='Décaissée' && (int)$st($s2)['amount_disbursed']===1500,'le caissier paie sa propre petite dépense');

// À partir du seuil : responsable habilité obligatoire
$s3=$newReq('acc',['beneficiary'=>'Seuil atteint','line_label'=>['Matériel'],'line_amount'=>['20000']]);
ok($as['caisse']->req("r=cash_exit&id=$s3")->code===404 && !str_contains($as['caisse']->page('r=cash_vouchers'),"cash_exit&amp;id=$s3\""),'20 000 et plus : demande non visible du caissier avant autorisation');
$s3c=$newReq('caisse',['beneficiary'=>'Seuil exact caisse','line_label'=>['Matériel'],'line_amount'=>['20000']]);
$P('caisse',"r=cash_exit&id=$s3c",['action'=>'direct','id'=>$s3c,'method'=>'Espèces']); ok($st($s3c)['status']==='Demandée' && $as['caisse']->req("r=cash_exit&id=$s3c")->code===200 && !str_contains($as['caisse']->body,'id="cx-direct"'),'20 000 exactement (demande visible du caissier) : paiement direct refusé');
$b=$as['fin']->page("r=cash_exit&id=$s3"); ok(str_contains($b,'Valider et autoriser le paiement') && !str_contains($b,'id="cx-direct"'),'20 000 : validation par le responsable habilité');
ok(str_contains($as['acc']->page("r=cash_exit&id=$s3"),'un responsable habilité doit autoriser'),'20 000 : le demandeur voit que l’autorisation est requise');
$s4=$newReq('caisse',['beneficiary'=>'Seuil propre gros','line_label'=>['Pièces'],'line_amount'=>['35000']]);
$P('caisse',"r=cash_exit&id=$s4",['action'=>'direct','id'=>$s4,'method'=>'Espèces']); ok($st($s4)['status']==='Demandée' && !str_contains($as['caisse']->page("r=cash_exit&id=$s4"),'id="cx-direct"'),'35 000 du caissier lui-même : autorisation requise');

// Seuil paramétrable (0 = désactivé), lu à chaque requête
ok(str_contains($as['super']->page('r=settings'),'name="cash_self_limit"'),'seuil modifiable dans les paramètres');
$db("REPLACE INTO settings(k,v) VALUES('cash_exit.self_limit','0')");
$s5=$newReq('caisse',['beneficiary'=>'Seuil coupé','line_label'=>['Taxi'],'line_amount'=>['1000']]);
$P('caisse',"r=cash_exit&id=$s5",['action'=>'direct','id'=>$s5,'method'=>'Espèces']); ok($st($s5)['status']==='Demandée' && str_contains($as['caisse']->page("r=cash_exit&id=$s5"),'Un responsable habilité doit autoriser') && !str_contains($as['caisse']->body,'0 FCFA ou plus'),'seuil à 0 : aucun paiement direct, même pour sa propre demande');
$db("DELETE FROM settings WHERE k='cash_exit.self_limit'");
