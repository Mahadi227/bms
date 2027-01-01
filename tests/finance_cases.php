<?php
/* Espace Responsable financier (021) : RBAC, séparation recettes / encaissements / dépenses / solde, comparaison de périodes,
   créances, mouvements référencés, exports, contrôles, motifs de dépenses, circuit des remboursements (désactivé par défaut). */
echo "Espace financier\n";
// 027 accorde refund.disburse aux tenants de caisse ; le circuit ci-dessous part de l'état sans titulaire puis l'accorde explicitement
$db("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE p.code='refund.disburse' AND r.code='caissier'");
$today=date('Y-m-d'); $per="from=$today&to=$today";
$routes=['finance'=>['fin'=>200,'dir'=>200,'caisse'=>403,'acc'=>403,'agent'=>403],'finance_revenue'=>['fin'=>200,'dir'=>200,'caisse'=>403],
  'finance_flows'=>['fin'=>200,'dir'=>200,'acc'=>403],'finance_receivables'=>['fin'=>200,'dir'=>200,'agent'=>403],'finance_expenses'=>['fin'=>200,'caisse'=>403],
  'finance_reports'=>['fin'=>200,'dir'=>200,'caisse'=>403],'finance_controls'=>['fin'=>200,'dir'=>200,'acc'=>403],
  'finance_settings'=>['fin'=>200,'dir'=>403,'caisse'=>403],'refunds'=>['fin'=>200,'caisse'=>403,'acc'=>403,'agent'=>403]];
foreach($routes as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})");
  if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"$rt en $w : aucune erreur PHP"); }
ok(str_contains($as['fin']->page('r=dashboard&home=1'),'Espace financier') && !str_contains($as['caisse']->page('r=dashboard&home=1'),'Espace financier'),'menu : espace financier pour le responsable, pas pour le caissier');
ok($audited('access.denied','finance%'),'accès refusé journalisé');

// Indicateurs : chaque montant recalculé depuis les tables sources (agence 1, journée)
$kpi=function(string $who,string $label,string $q='') use(&$as,$per){ $h=$as[$who]->page("r=finance_reports&$per&sec[]=synthese$q");
  return preg_match('/<td>'.preg_quote($label,'/').'<td>(-?[\d ]+) FCFA/u',$h,$m)?(int)str_replace(' ','',$m[1]):null; };
$enc=(int)$db("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Validé' AND agency_id=1 AND DATE(created_at)=CURDATE()")->fetchColumn();
$dep=(int)$db("SELECT COALESCE(SUM(COALESCE(amount_disbursed,amount)),0) FROM cash_movements WHERE kind='depense' AND status IN('Décaissée','Clôturée') AND agency_id=1 AND DATE(COALESCE(disbursed_at,created_at))=CURDATE()")->fetchColumn();
$ven=(int)$db("SELECT COALESCE(SUM(total),0) FROM sales WHERE status='Validée' AND agency_id=1 AND DATE(created_at)=CURDATE()")->fetchColumn();
ok($kpi('fin','Encaissements validés')===$enc && $enc>0,'encaissements = paiements validés de la période (hors annulés)');
ok($kpi('fin','Dépenses décaissées')===$dep,'dépenses = sorties de caisse décaissées ou clôturées (montant décaissé)');
ok($kpi('fin','… dont ventes comptoir')===$ven,'recettes comptoir = ventes validées');
ok($kpi('fin','Recettes (activité facturable)')===$ven+(int)$kpi('fin','… dont dossiers passés en commande'),'recettes = ventes + dossiers passés en commande, distinctes des encaissements');
ok($kpi('fin','Solde de trésorerie (encaissements nets − dépenses)')===$enc-(int)$kpi('fin','Remboursements effectués')-$dep,'solde = encaissements − remboursements − dépenses');
$h=$as['fin']->page("r=finance_reports&$per&compare=n1");
ok(str_contains($h,'Même période N-1') && str_contains($h,date('Y-m-d',strtotime('-1 year'))),'comparaison avec la même période N-1');
ok(str_contains($as['fin']->page("r=finance_reports&$per"),'Période précédente ('.date('Y-m-d',strtotime('-1 day'))),'comparaison avec la période précédente');

// Mouvements et créances : références conservées
$rc=$db("SELECT receipt_no FROM payments WHERE status='Validé' AND agency_id=1 AND DATE(created_at)=CURDATE() ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_contains($as['fin']->page("r=finance_flows&$per&type=encaissement"),$rc) && !str_contains($as['fin']->body,'>Dépense<'),'mouvements : encaissements avec leur numéro de reçu, filtre par type');
$due=$db("SELECT q.number FROM quotes q WHERE q.agency_id=1 AND q.status IN('Accepté','Commande confirmée','En cours','Contrôle','Prête','Livrée') AND q.total>(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.quote_id=q.id AND p.status='Validé') LIMIT 1")->fetchColumn();
if($due) ok(str_contains($as['fin']->page('r=finance_receivables'),$due),'créances : dossier non soldé listé');
ok(str_contains($as['fin']->page('r=finance_receivables&state=partial'),'Paiements partiels'),'créances : filtre des paiements partiels');
ok(str_contains($as['fin']->page('r=finance_controls'),'Documents encaissés au-delà de leur total') && str_contains($as['fin']->body,'Remboursements supérieurs'),'contrôles de cohérence affichés');

// Exports
$as['fin']->req("r=finance_reports&$per&format=pdf"); ok($as['fin']->code===200 && str_starts_with($as['fin']->body,'%PDF'),'export PDF du rapport financier');
$as['fin']->req("r=finance_flows&$per&format=xlsx"); ok($as['fin']->code===200 && str_starts_with($as['fin']->body,'PK'),'export Excel des mouvements');
ok($audited('finance.export','pdf %') && $audited('finance.export','xlsx %'),'exports journalisés');

echo "Motifs de dépenses\n";
$cats=fn()=>(string)$db("SELECT v FROM settings WHERE k='expense.categories'")->fetchColumn();
$P('fin','r=finance_settings',['action'=>'cat_add','name'=>'Carburant test']);
ok(str_contains($cats(),'Carburant test') && $audited('finance.expense_category','ajout : Carburant test'),'ajout d’un motif journalisé');
$n=substr_count($cats(),','); $P('fin','r=finance_settings',['action'=>'cat_add','name'=>'carburant TEST']); ok(substr_count($cats(),',')===$n,'motif en double refusé');
$P('fin','r=finance_settings',['action'=>'cat_rename','old'=>'Carburant test','name'=>'Carburant véhicules']);
ok(str_contains($cats(),'Carburant véhicules') && !str_contains($cats(),'Carburant test') && $audited('finance.expense_category','renommage : Carburant test%'),'renommage journalisé');
ok(str_contains($as['acc']->page('r=cash_vouchers'),'Carburant véhicules'),'motif proposé sur les demandes de sortie de caisse');
$P('fin','r=finance_settings',['action'=>'cat_disable','old'=>'Carburant véhicules']);
ok(!str_contains($cats(),'Carburant véhicules') && $audited('finance.expense_category','désactivation : Carburant véhicules'),'désactivation journalisée');
$as['dir']->page('r=finance'); $as['dir']->req('r=finance_settings',['action'=>'cat_add','name'=>'Pirate']); ok($as['dir']->code===403 && !str_contains($cats(),'Pirate'),'paramètres financiers interdits sans finance.settings');

echo "Remboursements\n";
// Un encaissement en espèces dans la caisse ouverte du caissier
if(!$sess($U['caisse'])) $P('caisse','r=register',['action'=>'open','float'=>'20000']);
$sid=(int)$sess($U['caisse'])['id']; $cart('caisse',[1]); $t=$tok('caisse','r=pos'); $as['caisse']->req('r=pos',['action'=>'pay','method'=>'Espèces','tendered'=>'5000000','token'=>$t]); if($as['caisse']->loc!=="receipt&id=".$last('payments')) echo '    [pos] '.(preg_match('/class="flash[^>]*>([^<]+)/',$as['caisse']->page('r=pos'),$fm)?$fm[1]:'?')."\n";
$pay=$last('payments'); $PY=$db('SELECT * FROM payments WHERE id=?',[$pay])->fetch(); $sale=(int)$PY['sale_id'];
ok($PY['status']==='Validé' && (int)$PY['cash_session_id']===$sid,'encaissement de référence en caisse');
$nr=fn()=>(int)$db('SELECT COUNT(*) FROM refunds')->fetchColumn(); $n0=$nr();
ok(!$db("SELECT v FROM settings WHERE k='finance.refunds'")->fetchColumn() && str_contains($as['fin']->page('r=refunds'),'désactivés'),'remboursements désactivés par défaut');
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>'30000','reason'=>'Erreur de facturation']);
ok($nr()===$n0 && $audited('refund.refused','remboursements désactivés'),'demande refusée tant que les remboursements sont désactivés');
$P('fin','r=finance_settings',['action'=>'refunds_toggle']);
ok($db("SELECT v FROM settings WHERE k='finance.refunds'")->fetchColumn()==='1' && $audited('finance.refunds_on','%'),'activation des remboursements journalisée');

$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>(string)((int)$PY['amount']+1),'reason'=>'Trop']); ok($nr()===$n0,'montant supérieur à l’encaissement refusé');
$P('fin','r=refunds',['action'=>'request','receipt_no'=>'RC-0000-999999','amount'=>'100','reason'=>'X']); ok($nr()===$n0,'reçu inconnu refusé');
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>'30000','reason'=>'']); ok($nr()===$n0,'motif obligatoire');
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>'30000','reason'=>'Erreur de facturation']);
$rf=$last('refunds'); $R=fn()=>$db('SELECT * FROM refunds WHERE id=?',[$rf])->fetch();
ok($nr()===$n0+1 && $R()['status']==='Demandé' && (int)$R()['requested_by']===$U['fin'] && $R()['number']===null && $audited('refund.request',"#$rf %"),'demande enregistrée et journalisée, sans numéro avant versement');
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>(string)((int)$PY['amount']-29999),'reason'=>'Cumul']); ok($nr()===$n0+1,'cumul des demandes plafonné au montant encaissé');
ok(str_contains($as['super']->page('r=dashboard&home=1'),'Remboursements à valider') && !str_contains($as['fin']->page('r=dashboard&home=1'),'Remboursements à valider'),'tableau de bord : remboursement à valider signalé au valideur, pas au demandeur');

$P('fin',"r=refund&id=$rf",['action'=>'approve','id'=>$rf]);
ok($R()['status']==='Demandé' && $audited('refund.refused',"#$rf : demandeur"),'séparation des tâches : le demandeur ne valide pas sa demande');
$P('super',"r=refund&id=$rf",['action'=>'refuse','id'=>$rf,'note'=>'']); ok($R()['status']==='Demandé','refus sans motif impossible');
$P('super',"r=refund&id=$rf",['action'=>'approve','id'=>$rf,'note'=>'Justifié']);
ok($R()['status']==='Approuvé' && (int)$R()['decided_by']===$U['super'] && $audited('refund.approve',"#$rf %"),'validation par un autre responsable, journalisée');

$as['caisse']->req("r=refund&id=$rf"); ok($as['caisse']->code===403,'caissier sans permission spécifique : remboursement inaccessible');
$P('fin',"r=refund&id=$rf",['action'=>'disburse','id'=>$rf,'method'=>'Espèces']); ok($R()['status']==='Approuvé','versement refusé sans refund.disburse');
$db("INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='refund.disburse' WHERE r.code='caissier'");
$exp0=session_totals_test($db,$sid);
$P('caisse',"r=refund&id=$rf",['action'=>'disburse','id'=>$rf,'method'=>'Mobile Money','reference'=>'']); ok($R()['status']==='Approuvé','référence obligatoire hors espèces');
$P('caisse',"r=refund&id=$rf",['action'=>'disburse','id'=>$rf,'method'=>'Espèces']); $X=$R();
ok($X['status']==='Remboursé' && preg_match('/^RB-\d{4}-\d{6}$/',(string)$X['number']) && (int)$X['cash_session_id']===$sid && (int)$X['disbursed_by']===$U['caisse'] && $audited('refund.disburse',$X['number'].'%'),'versement en caisse ouverte : pièce RB, session, auteur, journal');
$P('caisse',"r=refund&id=$rf",['action'=>'disburse','id'=>$rf,'method'=>'Espèces']);
ok((int)$db("SELECT COUNT(*) FROM audit_log WHERE action='refund.disburse' AND details LIKE ?",["% #$rf %"])->fetchColumn()===1,'versement non rejouable');
ok(session_totals_test($db,$sid)===$exp0-30000,'espèces attendues diminuées du remboursement');
$PY2=$db('SELECT * FROM payments WHERE id=?',[$pay])->fetch(); ok($PY2['status']==='Validé' && (int)$PY2['amount']===(int)$PY['amount'],'l’encaissement d’origine n’est jamais modifié');
ok(str_contains($as['fin']->page('r=finance_receivables'),"Vente #$sale"),'la vente partiellement remboursée redevient une créance (montant net)');
ok(str_contains($as['fin']->page("r=finance_flows&$per&type=remboursement"),$X['number']),'mouvements : remboursement avec sa pièce RB');
ok($kpi('fin','Remboursements effectués')===(int)$db("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE status='Remboursé' AND agency_id=1 AND DATE(disbursed_at)=CURDATE()")->fetchColumn(),'indicateur des remboursements versés');
ok(str_contains($as['caisse']->page("r=refund&id=$rf&format=print"),'PIÈCE DE REMBOURSEMENT') && str_contains($as['caisse']->body,$X['number']) && $audited('refund.print',$X['number']),'pièce de remboursement imprimable et journalisée');

// Annulation motivée d'une seconde demande ; désactivation : plus aucune demande
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>'1000','reason'=>'Deuxième']); $rf2=$last('refunds');
$P('fin',"r=refund&id=$rf2",['action'=>'cancel','id'=>$rf2,'note'=>'']); ok($db('SELECT status FROM refunds WHERE id=?',[$rf2])->fetchColumn()==='Demandé','annulation sans motif impossible');
$P('fin',"r=refund&id=$rf2",['action'=>'cancel','id'=>$rf2,'note'=>'Doublon']); ok($db('SELECT status FROM refunds WHERE id=?',[$rf2])->fetchColumn()==='Annulé' && $audited('refund.cancel',"#$rf2 %"),'annulation motivée et journalisée');
$P('fin','r=finance_settings',['action'=>'refunds_toggle']); $n1=$nr();
$P('fin','r=refunds',['action'=>'request','receipt_no'=>$PY['receipt_no'],'amount'=>'1000','reason'=>'Après coupure']);
ok($nr()===$n1 && $audited('finance.refunds_off','%'),'remboursements désactivés : plus aucune demande');
$db("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE p.code='refund.disburse' AND r.code='caissier'");

// La clôture de caisse intègre le remboursement versé
$T=session_totals_test($db,$sid); $P('caisse','r=register',['action'=>'close','counted'=>(string)$T]);
ok((int)$db('SELECT expected_cash FROM cash_sessions WHERE id=?',[$sid])->fetchColumn()===$T && $db('SELECT status FROM cash_sessions WHERE id=?',[$sid])->fetchColumn()==='Clôturée','clôture : attendu applicatif net des remboursements en espèces');
ok(str_contains($as['fin']->page('r=finance'),'Tableau de bord financier') && !preg_match('/(Warning|Notice|Fatal error)/',$as['fin']->body),'tableau de bord financier après remboursement');
