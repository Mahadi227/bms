<?php
/* Espace Agent financier (022) : RBAC, dépenses enregistrées comme demandes de sortie de caisse, informations de paiement, justificatifs
   (ajout seulement, téléchargement contrôlé), séparation des fonctions, pas de remboursement ni de paramètres, suivi, historique, impression. */
echo "Agent financier\n";
foreach(['afin','afin2'] as $k){ $U[$k]=$mk("$k@t.ne",'agent_financier',1); $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
foreach(['demandes','bons','encaissements','historique'] as $t){ $as['afin']->req("r=fin_agent&tab=$t"); ok($as['afin']->code===200 && !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as['afin']->body),"espace agent financier : onglet $t"); }
ok(str_contains($as['afin']->page('r=dashboard&home=1'),'Mon espace financier'),'menu : espace agent financier');
foreach(['caisse','fin','acc'] as $w){ $as[$w]->req('r=fin_agent'); ok($as[$w]->code===403,"espace agent financier refusé à $w"); }
foreach(['finance','finance_reports','finance_settings','refunds','settings','register'] as $rt){ $as['afin']->req("r=$rt"); ok($as['afin']->code===403,"agent financier : $rt refusé"); }
$cats=(string)$db("SELECT v FROM settings WHERE k='expense.categories'")->fetchColumn();
$as['afin']->page('r=fin_agent'); $as['afin']->req('r=finance_settings',['action'=>'cat_add','name'=>'Pirate']);
ok($as['afin']->code===403 && $db("SELECT v FROM settings WHERE k='expense.categories'")->fetchColumn()===$cats,'agent financier : paramètres financiers non modifiables');
$as['afin']->page('r=fin_agent'); $as['afin']->req('r=refunds',['action'=>'request','receipt_no'=>'RC-0000-000001','amount'=>'100','reason'=>'x']);
ok($as['afin']->code===403,'agent financier : aucun remboursement sans permission spécifique');

// Enregistrement d'une dépense : informations de paiement obligatoires hors espèces
$req=['action'=>'create','beneficiary_category'=>'Institution','beneficiary'=>'Fournisseur AF','category'=>'Divers','line_label[0]'=>'Cartouches','line_amount[0]'=>'12000','reason'=>'Achat cartouches','submit'=>'1'];
$n0=(int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn();
$as['afin']->page('r=cash_vouchers'); $as['afin']->upload('r=cash_vouchers',$req+['planned_method'=>'Mobile Money','payee_account'=>''],'facture.pdf','%PDF-1.4 test');
ok((int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn()===$n0,'paiement hors espèces : coordonnées du bénéficiaire obligatoires');
$as['afin']->upload('r=cash_vouchers',$req+['planned_method'=>'Mobile Money','payee_account'=>'+227 90 00 00 01'],'facture.pdf','%PDF-1.4 test');
$m=(int)$db("SELECT MAX(id) FROM cash_movements WHERE beneficiary='Fournisseur AF'")->fetchColumn(); $M=fn()=>$db('SELECT * FROM cash_movements WHERE id=?',[$m])->fetch();
ok($M()['status']==='Demandée' && (int)$M()['user_id']===$U['afin'] && $M()['planned_method']==='Mobile Money' && $M()['payee_account']==='+227 90 00 00 01' && $M()['cash_session_id']===null,'dépense enregistrée comme demande, informations de paiement conservées');
$F=$db('SELECT * FROM attachments WHERE movement_id=?',[$m])->fetchAll();
ok(count($F)===1 && $F[0]['quote_id']===null && $F[0]['kind']==='justificatif' && $F[0]['name']==='facture.pdf' && $audited('cash.attachment_add',"#$m facture.pdf"),'justificatif joint dès la demande et journalisé');
$fid=(int)$F[0]['id'];
ok(str_contains($as['afin']->page("r=cash_exit&id=$m"),'facture.pdf') && str_contains($as['afin']->body,'Paiement prévu') && !str_contains($as['afin']->body,'Valider et autoriser'),'fiche : justificatifs et paiement prévu, aucune validation proposée');

// Justificatifs : type contrôlé, téléchargement selon le périmètre, jamais via la route des dossiers
$as['afin']->page("r=cash_exit&id=$m"); $as['afin']->upload("r=cash_exit&id=$m",['action'=>'attach','id'=>$m],'virus.exe','MZ');
ok((int)$db('SELECT COUNT(*) FROM attachments WHERE movement_id=?',[$m])->fetchColumn()===1,'justificatif : type de fichier non autorisé refusé');
$as['afin']->req("r=cash_exit_file&id=$fid"); ok($as['afin']->code===200 && $as['afin']->body==='%PDF-1.4 test' && $audited('cash.attachment_download',"#$m %"),'téléchargement du justificatif journalisé');
$as['acc']->req("r=cash_exit_file&id=$fid"); ok($as['acc']->code===404,'justificatif invisible hors périmètre (accueil, demande d’un autre)');
$as['agent']->req("r=cash_exit_file&id=$fid"); ok($as['agent']->code===403,'justificatif refusé sans droit sur les sorties de caisse');
$as['super']->req("r=attachment&id=$fid"); ok($as['super']->code===404,'justificatif non servi par la route des fichiers de dossier');

// Séparation des fonctions : ni le demandeur ni un autre agent ne valident
$P('afin',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'12000']); ok($as['afin']->code===403 && $M()['status']==='Demandée','le demandeur ne valide pas sa demande');
$P('afin2',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'12000']); ok($as['afin2']->code===403 && $M()['status']==='Demandée','un agent financier ne valide aucune demande');
$P('fin',"r=cash_exit&id=$m",['action'=>'validate','id'=>$m,'amount_authorized'=>'12000']); ok($M()['status']==='Approuvée' && (int)$M()['decided_by']===$U['fin'],'validation par le responsable');
$snap=$M(); $as['afin']->page("r=cash_exit&id=$m"); $as['afin']->upload("r=cash_exit&id=$m",['action'=>'attach','id'=>$m],'bon-livraison.jpg','JPEGDATA');
$after=$M(); ok((int)$db('SELECT COUNT(*) FROM attachments WHERE movement_id=?',[$m])->fetchColumn()===2 && $after['status']===$snap['status'] && $after['amount_authorized']===$snap['amount_authorized'],'justificatif ajouté après validation sans modifier l’opération');
$P('afin',"r=cash_exit&id=$m",['action'=>'delete','id'=>$m]); ok($M()!==false && $M()['status']==='Approuvée','aucune suppression possible');
$P('afin',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'method'=>'Mobile Money','reference'=>'X']); ok($as['afin']->code===403 && $M()['status']==='Approuvée','l’agent financier ne paie pas');

// Paiement par le caissier : référence obligatoire hors espèces
if(!$sess($U['caisse'])) $P('caisse','r=register',['action'=>'open','float'=>'20000']);
ok(str_contains($as['caisse']->page("r=cash_exit&id=$m"),'<option selected>Mobile Money</option>'),'caissier : moyen prévu proposé par défaut');
$P('caisse',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'method'=>'Mobile Money','reference'=>'']); ok($M()['status']==='Approuvée','paiement hors espèces refusé sans référence de transaction');
$P('caisse',"r=cash_exit&id=$m",['action'=>'disburse','id'=>$m,'method'=>'Mobile Money','reference'=>'MM-AF-001']); $X=$M();
ok($X['status']==='Décaissée' && $X['payment_reference']==='MM-AF-001' && $X['payment_method']==='Mobile Money' && $audited('cash.disburse',$X['number'].'%réf. MM-AF-001%'),'paiement : référence conservée et journalisée');

// Suivi, consultation et impression
ok(str_contains($as['afin']->page('r=fin_agent'),"#$m") && str_contains($as['afin']->body,$X['number']) && str_contains($as['afin']->body,'MM-AF-001'),'mes demandes : statut, bon et référence de paiement');
ok(str_contains($as['afin']->page('r=fin_agent&tab=bons'),$X['number']),'bons de sortie de l’agence consultables');
$rc=$db("SELECT id,receipt_no FROM payments WHERE agency_id=1 AND DATE(created_at)=CURDATE() ORDER BY id DESC LIMIT 1")->fetch();
ok(str_contains($as['afin']->page('r=fin_agent&tab=encaissements'),$rc['receipt_no']) && !str_contains($as['afin']->body,'Annuler'),'encaissements de l’agence en lecture seule');
$as['afin']->req("r=receipt&id={$rc['id']}"); ok($as['afin']->code===200,'reçu consultable');
$h=$as['afin']->page('r=fin_agent&tab=historique'); ok(str_contains($h,'cash.movement_request') && str_contains($h,'cash.attachment_add') && !str_contains($h,'cash.movement_approve'),'historique personnel : ses seules actions');
ok(str_contains($as['afin']->page("r=cash_voucher&id=$m"),$X['number']) && $audited('cash.voucher_print',$X['number']),'impression du bon');

// Demande refusée : plus de justificatif ; brouillon signalé au tableau de bord
$as['afin']->upload('r=cash_vouchers',['submit'=>'0','beneficiary'=>'Brouillon AF']+$req,'devis.pdf','%PDF');
$b=(int)$db("SELECT MAX(id) FROM cash_movements WHERE beneficiary='Brouillon AF'")->fetchColumn();
ok($db('SELECT status FROM cash_movements WHERE id=?',[$b])->fetchColumn()==='Brouillon' && str_contains($as['afin']->page('r=dashboard&home=1'),'Mes dépenses en brouillon à soumettre'),'brouillon signalé au tableau de bord');
$P('afin',"r=cash_exit&id=$b",['action'=>'submit','id'=>$b]); $P('fin',"r=cash_exit&id=$b",['action'=>'refuse','id'=>$b,'reason'=>'Hors budget']);
$as['afin']->page("r=cash_exit&id=$b"); $as['afin']->upload("r=cash_exit&id=$b",['action'=>'attach','id'=>$b],'autre.pdf','%PDF');
ok($db('SELECT status FROM cash_movements WHERE id=?',[$b])->fetchColumn()==='Refusée' && (int)$db('SELECT COUNT(*) FROM attachments WHERE movement_id=?',[$b])->fetchColumn()===1,'demande refusée : aucun justificatif ajouté');
ok(str_contains($as['afin']->page('r=fin_agent&status='.rawurlencode('Refusée')),'Hors budget'),'motif du refus visible dans le suivi');
