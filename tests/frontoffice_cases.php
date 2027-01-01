<?php
/* Scénarios Directeur général, Responsable commercial, Accueil (agent et responsable). Inclus par tests/authz_test.php. */
foreach(['com','agent','agent2','acc','racc'] as $k){ $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
$as['caisse']=(new Client($base))->login('caisse@t.ne',$pw);
$pdo->exec('UPDATE services SET unit_price=100000 WHERE id=1'); $pdo->exec('UPDATE services SET unit_price=300000 WHERE id=2');
$last=fn(string $t)=>(int)$pdo->query("SELECT MAX(id) FROM $t")->fetchColumn();
$P=function(string $who,string $page,array $post) use(&$as){ $as[$who]->page($page); return $as[$who]->req($page,$post); };

echo "Espaces et pages d’accueil\n";
foreach(['dir'=>'direction','com'=>'commercial','racc'=>'reception'] as $who=>$home) ok($as[$who]->req('r=dashboard')->loc===$home,"$who arrive sur son espace ($home)");
$as['acc']->req('r=dashboard'); ok($as['acc']->code===200 && !$as['acc']->loc && str_contains($as['acc']->body,'Accueillir un visiteur'),"l'agent d'accueil arrive sur le tableau de bord (sans redirection vers l'accueil)");
$routes=['direction'=>['super'=>200,'dir'=>200,'com'=>403,'agent'=>403,'acc'=>403,'racc'=>403,'caisse'=>403],
  'commercial'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>403,'acc'=>403,'racc'=>403,'caisse'=>403],
  'reports'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>403,'acc'=>403,'racc'=>403,'caisse'=>403],
  'cash'=>['super'=>200,'dir'=>200,'com'=>403,'agent'=>403,'acc'=>403,'racc'=>403,'caisse'=>403],
  'reception'=>['super'=>200,'dir'=>200,'com'=>403,'agent'=>403,'acc'=>200,'racc'=>200,'caisse'=>403],
  'reception_report'=>['super'=>200,'dir'=>200,'com'=>403,'agent'=>403,'acc'=>403,'racc'=>200,'caisse'=>403],
  'deliveries'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>403,'acc'=>200,'racc'=>200,'caisse'=>200],
  'customers'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>200,'acc'=>200,'racc'=>200,'caisse'=>403],
  'requests'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>200,'acc'=>200,'racc'=>200,'caisse'=>403],
  'quotes'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>200,'acc'=>200,'racc'=>200,'caisse'=>200],
  'quote_new'=>['super'=>200,'dir'=>200,'com'=>200,'agent'=>200,'acc'=>403,'racc'=>403,'caisse'=>403],
  'pos'=>['acc'=>403,'racc'=>403,'agent'=>403],'history'=>['acc'=>403,'racc'=>200,'agent'=>200,'caisse'=>200,'dir'=>200]];
foreach($routes as $rt=>$who) foreach($who as $w=>$code){ $as[$w]->req("r=$rt"); ok($as[$w]->code===$code,"GET $rt en $w → $code (reçu {$as[$w]->code})"); if($code===200) ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$as[$w]->body),"page $rt en $w sans erreur PHP"); }
ok(str_contains($as['dir']->page('r=direction'),'Source indisponible'),'directeur : sources manquantes signalées, aucune valeur inventée');

echo "Accueil : visiteurs, numéros de passage, demandes\n";
$P('acc','r=reception',['action'=>'visit','visitor_name'=>'Moussa Diallo','phone'=>'+227 90 00 00 01','save_customer'=>'1','purpose'=>'Enseigne lumineuse','activity_id'=>0,'department_id'=>0,'make_request'=>'1']);
$v1=$db('SELECT * FROM visits ORDER BY id DESC LIMIT 1')->fetch();
ok($v1 && (int)$v1['ticket_no']===1 && $v1['customer_id'] && $v1['request_id'],'visite : ticket n° 1, fiche client et demande créées');
ok($as['acc']->loc==="ticket&id={$v1['id']}" && str_contains($as['acc']->page("r=ticket&id={$v1['id']}"),'class="num">1<'),'ticket de réception imprimable');
$P('acc','r=reception',['action'=>'visit','visitor_name'=>'Awa','purpose'=>'Renseignement','activity_id'=>0,'department_id'=>0]);
ok((int)$db('SELECT MAX(ticket_no) FROM visits WHERE day=CURDATE()')->fetchColumn()===2,'numéro de passage suivant : 2');
ok($audited('visit.create','ticket 1 %') && $audited('customer.create') && $audited('request.create'),'créations tracées');
$P('acc','r=reception',['action'=>'visit','visitor_name'=>'Doublon','phone'=>'+227 90 00 00 01','save_customer'=>'1','purpose'=>'Retour','activity_id'=>0,'department_id'=>0]);
ok((int)$db("SELECT COUNT(*) FROM customers WHERE phone='+227 90 00 00 01'")->fetchColumn()===1,'pas de doublon de fiche (même téléphone)');
$P('dir','r=reception',['action'=>'call','id'=>$v1['id']]); ok($as['dir']->code===403,'directeur : supervision de l’accueil en lecture seule');
$P('acc','r=reception',['action'=>'call','id'=>$v1['id']]); $P('acc','r=reception',['action'=>'serve','id'=>$v1['id']]);
ok($db('SELECT status FROM visits WHERE id=?',[$v1['id']])->fetchColumn()==='Servi','file d’attente : appel puis service');
$cid=(int)$v1['customer_id']; $rid=(int)$v1['request_id'];
$P('acc','r=customers',['action'=>'update','id'=>$cid,'name'=>'Pirate','kind'=>'client']); ok($as['acc']->code===403,'agent d’accueil : modification complète de fiche refusée');
$P('acc','r=request&id='.$rid,['action'=>'assign','id'=>$rid,'assigned_to'=>$U['agent']]); ok($as['acc']->code===403,'agent d’accueil : affectation refusée');
ok(!preg_match('/FCFA/',$as['acc']->page('r=quotes')),'agent d’accueil : aucun montant affiché dans le suivi des devis');
ok(!preg_match('/FCFA/',$as['acc']->page('r=dashboard&home=1')),'agent d’accueil : aucun montant sur le tableau de bord');
ok($as['acc']->req("r=customer&id=$cid")->code===200 && $as['acc']->req("r=request&id=$rid")->code===200,'agent d’accueil : consulte la fiche et suit sa demande');

echo "Responsable accueil : affectation et supervision\n";
$P('racc','r=request&id='.$rid,['action'=>'assign','id'=>$rid,'assigned_to'=>$U['acc']]);
ok($db('SELECT assigned_to FROM requests WHERE id=?',[$rid])->fetchColumn()===null,'affectation refusée à un agent sans droit de traitement');
$P('racc','r=request&id='.$rid,['action'=>'assign','id'=>$rid,'assigned_to'=>$U['agent'],'department_id'=>0]);
ok((int)$db('SELECT assigned_to FROM requests WHERE id=?',[$rid])->fetchColumn()===$U['agent'] && $db('SELECT status FROM requests WHERE id=?',[$rid])->fetchColumn()==='Affectée','demande affectée au commercial');
$P('racc','r=reception',['action'=>'handover','id'=>$last('visits'),'user_id'=>$U['acc']]); ok((int)$db('SELECT handled_by FROM visits WHERE id=?',[$last('visits')])->fetchColumn()===$U['acc'],'visiteur confié à un agent');
$as['racc']->req('r=reception_report&format=xlsx'); ok(str_starts_with($as['racc']->body,'PK'),'rapport journalier d’accueil exporté en Excel');
$as['racc']->req('r=reception_report&format=pdf'); ok(str_starts_with($as['racc']->body,'%PDF'),'rapport journalier d’accueil exporté en PDF');
ok(!preg_match('/FCFA/',$as['racc']->page('r=reception')),'responsable accueil : pas de données financières par défaut');
ok($as['racc']->req('r=cash')->code===403 && $as['racc']->req('r=pos')->code===403,'responsable accueil : pas d’accès caisse sans permission');

echo "Workflow devis : demande → étude → devis → validation → transmission → décision → commande\n";
ok($as['agent2']->req("r=request&id=$rid")->code===404,'un autre commercial ne voit pas la demande');
$P('agent',"r=request&id=$rid",['action'=>'study','id'=>$rid]); ok($db('SELECT status FROM requests WHERE id=?',[$rid])->fetchColumn()==='En étude','étude du besoin');
$qf=$as['agent']->page("r=quote_new&request=$rid"); ok($as['agent']->code===200 && str_contains($qf,'Demande #'.$rid) && str_contains($qf,'Récapitulatif') && str_contains($qf,'data-lines') && str_contains($qf,'data-add') && str_contains($qf,'name="request_id" value="'.$rid.'"') && substr_count($qf,'name="service[]"')>=5 && str_contains($qf,'— Choisir une prestation —') && str_contains($qf,'quote.js') && !preg_match('/(Warning|Notice|Fatal error)/',$qf),'devis depuis une demande : tableau de prestations, récapitulatif, lignes de secours sans script');
$P('agent',"r=quote_new&request=$rid",['request_id'=>$rid,'service'=>[1,2],'qty'=>[2,1],'discount'=>'100000']);
$q=$db('SELECT * FROM quotes ORDER BY id DESC LIMIT 1')->fetch(); $qid=(int)$q['id'];
ok($q && preg_match('/^DV-\d{4}-\d{4}$/',$q['number']) && (int)$q['subtotal']===500000 && (int)$q['total']===400000 && (int)$q['request_id']===$rid,'devis élaboré depuis la demande, numéro unique '.$q['number']);
ok($db('SELECT status FROM requests WHERE id=?',[$rid])->fetchColumn()==='Devis élaboré' && (int)$db('SELECT COUNT(*) FROM quote_versions WHERE quote_id=?',[$qid])->fetchColumn()===1,'demande « Devis élaboré », version 1 historisée');
$P('agent2',"r=quote_new",['customer_id'=>$cid,'service'=>[1],'qty'=>[1]]); $q2=$db('SELECT number FROM quotes ORDER BY id DESC LIMIT 1')->fetchColumn();
ok($q2!==$q['number'],'numérotation unique entre commerciaux');
ok($as['agent2']->req("r=quote&id=$qid")->code===404,'cloisonnement : un commercial ne voit pas le devis d’un autre');
$P('agent',"r=quote&id=$qid",['action'=>'send','id'=>$qid,'channel'=>'email']); ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Brouillon','remise de 20 % : transmission bloquée sans approbation');
$P('agent',"r=quote&id=$qid",['action'=>'approve','id'=>$qid]); ok($as['agent']->code===403,'agent sans quotes.approve : approbation refusée');
$P('com',"r=quote&id=$qid",['action'=>'approve','id'=>$qid]); ok((int)$db('SELECT approved_by FROM quotes WHERE id=?',[$qid])->fetchColumn()===$U['com'] && $audited('quote.approve',$q['number'].'%'),'responsable commercial approuve (seuil/remise)');
$P('agent',"r=quote&id=$qid",['action'=>'send','id'=>$qid,'channel'=>'email']); ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Devis envoyé','transmission au client après approbation');
$P('agent',"r=quote_edit&id=$qid",['id'=>$qid,'service'=>[1,2],'qty'=>[1,1],'discount'=>'0','reason'=>'']); ok((int)$db('SELECT version FROM quotes WHERE id=?',[$qid])->fetchColumn()===1,'révision sans motif refusée');
$P('agent',"r=quote_edit&id=$qid",['id'=>$qid,'service'=>[1,2],'qty'=>[1,1],'discount'=>'0','reason'=>'Client réduit la quantité']);
$q=$db('SELECT * FROM quotes WHERE id=?',[$qid])->fetch();
ok((int)$q['version']===2 && $q['status']==='Brouillon' && $q['approved_by']===null && (int)$q['total']===400000 && (int)$db('SELECT COUNT(*) FROM quote_versions WHERE quote_id=?',[$qid])->fetchColumn()===2,'révision : version 2, retour en brouillon, approbation annulée, v1 conservée');
$P('agent',"r=quote&id=$qid",['action'=>'send','id'=>$qid]); ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Devis envoyé','v2 sans remise et sous le seuil : transmission sans nouvelle approbation');
$P('com',"r=quote_new",['customer_id'=>$cid,'service'=>[2,1],'qty'=>[2,0]]); $own=$last('quotes');
$P('com',"r=quote&id=$own",['action'=>'approve','id'=>$own]); ok($db('SELECT approved_by FROM quotes WHERE id=?',[$own])->fetchColumn()===null && $audited('quote.approve_refused'),'séparation des tâches : l’auteur ne peut pas approuver son propre devis');
$P('acc',"r=quote&id=$qid",['action'=>'accept','id'=>$qid]); ok($as['acc']->code===403,'agent d’accueil : ne peut pas modifier un devis');
$P('dir',"r=quote&id=$qid",['action'=>'approve','id'=>$qid]); ok($as['dir']->code===403,'directeur : validation soumise à une permission explicite (quotes.approve non attribuée)');

echo "Acceptation, verrouillage, paiements, retrait\n";
$pdo->exec("UPDATE settings SET v='1000000' WHERE k='quotes.approval_threshold'");
$P('agent',"r=quote&id=$qid",['action'=>'send','id'=>$qid]); $P('agent',"r=quote&id=$qid",['action'=>'accept','id'=>$qid]);
ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Accepté' && $db('SELECT kind FROM customers WHERE id=?',[$cid])->fetchColumn()==='client' && $db('SELECT status FROM requests WHERE id=?',[$rid])->fetchColumn()==='Gagnée','acceptation : prospect → client, demande gagnée');
$P('agent',"r=quote_edit&id=$qid",['id'=>$qid,'service'=>[1],'qty'=>[9],'reason'=>'tentative']);
ok((int)$db('SELECT total FROM quotes WHERE id=?',[$qid])->fetchColumn()===400000 && $audited('quote.edit_refused',$q['number'].'%'),'devis accepté verrouillé : modification refusée et journalisée');
$P('agent',"r=quote&id=$qid",['action'=>'advance','id'=>$qid]); ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Commande confirmée','conversion du devis accepté en commande');
$P('dir',"r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'100000','method'=>'Espèces']); ok($as['dir']->code===403,'directeur : encaissement refusé sans payments.record');
$np=fn()=>(int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn(); $n0=$np();
$P('acc',"r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'100000','method'=>'Espèces']); ok($np()===$n0,'agent d’accueil : encaissement plafonné (027), 100 000 sans caisse ouverte refusé');
$tok=fn(string $who,string $page)=>preg_match('/name="token" value="(\w+)"/',$as[$who]->page($page),$m)?$m[1]:'';
$as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'100000','method'=>'Espèces','token'=>$tok('caisse',"r=quote&id=$qid")]); ok(!(int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn(),'encaissement refusé tant que la caisse n’est pas ouverte');
$P('caisse','r=register',['action'=>'open','float'=>'10000']); ok((bool)$db("SELECT 1 FROM cash_sessions WHERE user_id=? AND status='Ouverte'",[$U['caisse']])->fetchColumn(),'caissier : ouverture de caisse');
$as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'500000','method'=>'Espèces','token'=>$tok('caisse',"r=quote&id=$qid")]); ok(!(int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn(),'paiement supérieur au reste dû refusé');
$as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'150000','method'=>'Mobile Money','reference'=>'','token'=>$tok('caisse',"r=quote&id=$qid")]); ok(!(int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn(),'Mobile Money sans référence refusé');
$t=$tok('caisse',"r=quote&id=$qid"); $as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'150000','method'=>'Mobile Money','reference'=>'MM-778899','token'=>$t]); $sid=$last('payments'); $loc=$as['caisse']->loc;
$as['caisse']->req("r=quote&id=$qid",['action'=>'pay','id'=>$qid,'amount'=>'150000','method'=>'Mobile Money','reference'=>'MM-778899','token'=>$t]);
ok((int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$qid])->fetchColumn()===1,'double soumission du même formulaire : un seul encaissement');
ok((int)$db('SELECT amount FROM payments WHERE id=? AND quote_id=?',[$sid,$qid])->fetchColumn()===150000 && $loc==="receipt&id=$sid",'paiement partiel enregistré, redirection vers le reçu');
ok(str_contains($as['caisse']->page("r=receipt&id=$sid"),'Reste dû : <b>250 000 FCFA'),'reçu : montant et reste dû');
ok(str_contains($as['caisse']->page("r=quote&id=$qid"),'Partiellement payé') && str_contains($as['caisse']->body,'Commande confirmée'),'statut financier séparé du statut commercial');
foreach(['En cours','Contrôle','Prête'] as $_) $P('agent',"r=quote&id=$qid",['action'=>'advance','id'=>$qid]);
ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Prête','suivi de production jusqu’à « Prête »');
$P('acc',"r=quote&id=$qid",['action'=>'deliver','id'=>$qid,'delivered_to'=>'Moussa']); ok($as['acc']->code===403,'agent d’accueil : retrait non autorisé par défaut');
$P('racc',"r=quote&id=$qid",['action'=>'deliver','id'=>$qid,'delivered_to'=>'Moussa Diallo','mode'=>'retrait']);
ok($db('SELECT status FROM quotes WHERE id=?',[$qid])->fetchColumn()==='Livrée' && $audited('quote.deliver_unpaid',$q['number'].'%'),'retrait enregistré par l’accueil, solde impayé signalé');
ok(!$pdo->query("SELECT 1 FROM payments WHERE id=$sid AND (amount<>150000 OR status<>'Validé')")->fetch(),'aucune transaction validée modifiée');
$P('agent2',"r=quote_new",['customer_id'=>$cid,'service'=>[1],'qty'=>[1]]); $rq=$last('quotes');
$P('agent2',"r=quote&id=$rq",['action'=>'refuse','id'=>$rq,'reason'=>'']); ok($db('SELECT status FROM quotes WHERE id=?',[$rq])->fetchColumn()==='Brouillon','refus sans motif impossible');
$P('agent2',"r=quote&id=$rq",['action'=>'refuse','id'=>$rq,'reason'=>'Trop cher']); ok($db('SELECT status FROM quotes WHERE id=?',[$rq])->fetchColumn()==='Refusé','refus enregistré avec motif');

echo "Pilotage, rapports et CRM\n";
ok(str_contains($as['dir']->page('r=direction'),'250 000 FCFA'),'directeur : créances clients calculées (reste dû)');
$as['dir']->req('r=reports&format=xlsx'); ok(str_starts_with($as['dir']->body,'PK') && $audited('report.export','xlsx%'),'rapport Excel exporté et journalisé');
$as['dir']->req('r=reports&format=pdf'); ok(str_starts_with($as['dir']->body,'%PDF') && str_contains($as['dir']->body,'%%EOF'),'rapport PDF exporté');
ok(str_contains($as['dir']->page('r=reports&sec[]=synthese&sec[]=activites'),'Variation'),'comparaison de périodes et analyse par activité');
$z=new ZipArchive(); $tmpx=tempnam(sys_get_temp_dir(),'x'); $as['com']->req('r=reports&format=xlsx'); file_put_contents($tmpx,$as['com']->body);
ok($z->open($tmpx)===true && str_contains((string)$z->getFromName('xl/workbook.xml'),'<sheet ') && $z->close(),'fichier Excel valide (classeur lisible)'); @unlink($tmpx);
ok(str_contains($as['com']->page('r=commercial'),'Agent'),'tableau commercial : performance par commercial');
$P('com',"r=customer&id=$cid",['action'=>'interaction','id'=>$cid,'kind'=>'appel','content'=>'Relance satisfaction']); ok($audited('interaction.create',"client #$cid%"),'interaction ajoutée et tracée');
ok(str_contains($as['com']->page("r=customer&id=$cid"),'Relance satisfaction'),'historique des interactions sur la fiche');
$P('acc',"r=request&id=$rid",['action'=>'cancel','id'=>$rid,'reason'=>'x']); ok($db('SELECT status FROM requests WHERE id=?',[$rid])->fetchColumn()==='Gagnée','demande clôturée non annulable');
ok($as['acc']->req('r=history')->code===403 && !str_contains($as['acc']->page('r=reception'),'Mon historique') && !str_contains($as['acc']->page('r=dashboard&home=1'),'Mon activité récente'),'agent d’accueil : historique personnel masqué et refusé');
ok($as['racc']->req('r=history')->code===200 && str_contains($as['racc']->page('r=reception'),'Mon historique'),'responsable accueil : historique personnel visible');
$P('super','r=settings',['action'=>'modules','module'=>['pos','quotes','services','reception','production']]);
ok($as['com']->req('r=customers')->code===403 && $as['acc']->req('r=requests')->code===403,'module CRM coupé : refusé côté serveur');
$P('super','r=settings',['action'=>'modules','module'=>['pos','quotes','services','crm','reception','production']]); ok($as['com']->req('r=customers')->code===200,'module CRM réactivé');
