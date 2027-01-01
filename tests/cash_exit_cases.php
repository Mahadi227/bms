<?php /* Étape 4 – Bon de sortie de caisse (019) : demande hors caisse par l'accueil, validation = autorisation de paiement (jamais le demandeur),
   montant autorisé réduit, refus motivé, décaissement unique par un caissier en caisse ouverte, clôture neutre pour la caisse, impression et RBAC. */
$newReq=function(string $who,array $x=[]) use($P,$db){ $P($who,'r=cash_vouchers',$x+['action'=>'create','beneficiary_category'=>'Institution','beneficiary'=>'Mairie Test BSC','category'=>'Divers',
  'line_label'=>['Timbres fiscaux','Frais de dossier'],'line_amount'=>['3 000','2000'],'reason'=>'Dossier BSC test','submit'=>'1']);
  return (int)$db("SELECT MAX(id) FROM cash_movements WHERE kind='depense' AND beneficiary=?",[$x['beneficiary']??'Mairie Test BSC'])->fetchColumn(); };

// Droits : l'accueil initie, l'agent commercial non ; le caissier voit le module
ok($as['acc']->req('r=cash_vouchers')->code===200 && str_contains($as['acc']->body,'Nouvelle demande de décaissement'),'accueil : peut initier une demande de sortie de caisse');
ok($as['agent']->req('r=cash_exit&id=1')->code===403,'agent commercial : sortie de caisse refusée');
ok($as['caisse']->req('r=cash_vouchers')->code===200 && str_contains($as['caisse']->body,'Nouvelle demande de décaissement'),'caissier : accès au module (demande via cash.expense_request)');

// Validation de saisie : catégorie du bénéficiaire obligatoire
$before=(int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn();
$P('acc','r=cash_vouchers',['action'=>'create','beneficiary_category'=>'Inconnue','beneficiary'=>'X','category'=>'Divers','line_label'=>['a'],'line_amount'=>['100'],'submit'=>'1']);
ok((int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn()===$before,'demande refusée sans catégorie de bénéficiaire valide');

// Brouillon puis soumission
$d=$newReq('acc',['beneficiary'=>'Brouillon BSC','submit'=>'0']);
$D=$db('SELECT * FROM cash_movements WHERE id=?',[$d])->fetch();
ok($D && $D['status']==='Brouillon' && $D['cash_session_id']===null && (int)$D['amount']===5000 && $D['beneficiary_category']==='Institution' && (int)$D['agency_id']>0,'brouillon hors caisse : montant total des lignes, agence, catégorie');
ok((int)$db('SELECT COUNT(*) FROM cash_movement_lines WHERE movement_id=?',[$d])->fetchColumn()===2,'lignes de la demande enregistrées');
ok($as['fin']->req("r=cash_exit&id=$d")->code===200 && !str_contains($as['fin']->body,'Valider et autoriser'),'brouillon non validable');
$P('acc',"r=cash_exit&id=$d",['action'=>'submit','id'=>$d]);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$d])->fetchColumn()==='Demandée' && $audited('cash.movement_submit',"#$d %"),'soumission du brouillon journalisée');

// Refus : motif obligatoire
$P('fin',"r=cash_exit&id=$d",['action'=>'refuse','id'=>$d,'reason'=>'']);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$d])->fetchColumn()==='Demandée','refus sans motif impossible');
$P('fin',"r=cash_exit&id=$d",['action'=>'refuse','id'=>$d,'reason'=>'Pièce manquante']);
$D=$db('SELECT * FROM cash_movements WHERE id=?',[$d])->fetch();
ok($D['status']==='Refusée' && $D['decision_note']==='Pièce manquante' && (int)$D['decided_by']===$U['fin'] && $audited('cash.movement_reject',"#$d %"),'refus motivé et journalisé');
ok(str_contains($as['acc']->page("r=cash_exit&id=$d"),'Pièce manquante'),'le demandeur voit le motif du refus');

// Demande soumise directement, validée avec montant réduit
$m=$newReq('acc');
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Demandée','demande soumise directement');
ok(str_contains($as['fin']->page('r=cash_vouchers'),"cash_exit&amp;id=$m"),'le valideur voit la demande en cours');
$P('acc',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'5000']);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Demandée','le demandeur ne peut pas valider (403 ou refus)');
$P('fin',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'9000']);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Demandée','montant autorisé supérieur au demandé refusé');
$P('fin',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'4000']);
$M=$db('SELECT * FROM cash_movements WHERE id=?',[$m])->fetch();
ok($M['status']==='Approuvée' && (int)$M['amount_authorized']===4000 && (int)$M['decided_by']===$U['fin'] && $audited('cash.movement_approve',"#$m %"),'validation = autorisation de paiement pour 4 000');

// Décaissement : caisse ouverte exigée, montant ≤ autorisé, unique
if(!(int)$db("SELECT COUNT(*) FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn()) $P('caisse','r=register',['action'=>'open','float'=>'20000']);
$sid=(int)$db("SELECT id FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn();
$exp0=session_totals_test($db,$sid);
if($exp0<4000){ $P('caisse','r=register',['action'=>'close','counted'=>(string)$exp0]); $P('caisse','r=register',['action'=>'open','float'=>'20000']);
  $sid=(int)$db("SELECT id FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn(); $exp0=session_totals_test($db,$sid); }
ok($as['caisse']->req("r=cash_exit&id=$m")->code===200 && str_contains($as['caisse']->body,'Décaisser et générer le bon'),'le caissier voit la sortie autorisée hors caisse');
$P('acc',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m]);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Approuvée','l\'accueil ne peut pas décaisser');
$P('caisse',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'amount_disbursed'=>'4500','method'=>'Espèces']);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Approuvée','décaissement au-delà du montant autorisé refusé');
$P('caisse',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'amount_disbursed'=>'4000','method'=>'Espèces']);
$M=$db('SELECT * FROM cash_movements WHERE id=?',[$m])->fetch();
ok($M['status']==='Décaissée' && preg_match('/^BSC-\d{4}-\d{6}$/',(string)$M['number']) && (int)$M['cash_session_id']===$sid && (int)$M['amount_disbursed']===4000 && $M['payment_method']==='Espèces' && (int)$M['disbursed_by']===$U['caisse'],'décaissement : BSC numéroté, rattaché à la caisse ouverte');
ok($audited('cash.disburse',$M['number'].'%') && $as['caisse']->loc==="cash_voucher&id=$m",'décaissement journalisé, redirection vers le bon');
$exp1=session_totals_test($db,$sid);
ok($exp1===$exp0-4000,'espèces attendues diminuées du montant décaissé (et non du demandé)');
$P('caisse',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'amount_disbursed'=>'4000']);
ok((int)$db("SELECT COUNT(*) FROM audit_log WHERE action='cash.disburse' AND details LIKE ?",["%#$m %"])->fetchColumn()===1 && session_totals_test($db,$sid)===$exp1,'décaissement non rejouable');

// Impression : montants, catégorie, statut ; accueil (demandeur) n'imprime pas
$bv=$as['caisse']->page("r=cash_voucher&id=$m");
ok(str_contains($bv,$M['number']) && str_contains($bv,'Quatre mille') && str_contains($bv,'(Institution)') && str_contains($bv,'Mode de paiement') && str_contains($bv,'autorisé') && str_contains($bv,'Statut'),'bon imprimé : montant décaissé, catégorie, mode, statut');
ok($audited('cash.voucher_print',$M['number']),'impression journalisée');

// Clôture : archive sans changer la caisse
$P('caisse',"r=cash_exit&id=$m",['action'=>'close','id'=>$m]);
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Décaissée','le caissier ne clôture pas (validation requise)');
$P('fin',"r=cash_exit&id=$m",['action'=>'close','id'=>$m]);
$M=$db('SELECT * FROM cash_movements WHERE id=?',[$m])->fetch();
ok($M['status']==='Clôturée' && (int)$M['closed_by']===$U['fin'] && $audited('cash.movement_close',$M['number'].'%'),'clôture journalisée');
ok(session_totals_test($db,$sid)===$exp1,'une sortie clôturée reste comptée en caisse');
ok(str_contains($as['fin']->page('r=cash_vouchers&archives=1'),$M['number']) && str_contains($as['fin']->page("r=cash_exit&id=$m"),'cash.movement_close'),'archives et historique de la sortie');

// Cloisonnement
ok($as['caisse2']->req("r=cash_exit&id=$d")->code===404,'un autre caissier ne voit pas une demande refusée qui ne le concerne pas');
// Clôture de la caisse : l'attendu calculé par l'application intègre la sortie clôturée
$T=session_totals_test($db,$sid); $P('caisse','r=register',['action'=>'close','counted'=>(string)$T]);
ok((int)$db('SELECT expected_cash FROM cash_sessions WHERE id=?',[$sid])->fetchColumn()===$T && $db('SELECT status FROM cash_sessions WHERE id=?',[$sid])->fetchColumn()==='Clôturée','clôture de caisse : attendu applicatif = fond + espèces − sorties décaissées (clôturées incluses)');
ok($db('SELECT status FROM cash_movements WHERE id=?',[$m])->fetchColumn()==='Clôturée','la clôture de caisse ne modifie pas un bon déjà archivé');
