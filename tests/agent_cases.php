<?php
/* Scénarios Agent commercial (migration 006). Inclus par tests/authz_test.php après frontoffice_cases.php. */
echo "Agent commercial : espace, prospects, taxes, PDF, validation, suivi\n";
$qrow=fn(int $id)=>$db('SELECT * FROM quotes WHERE id=?',[$id])->fetch();
ok($as['agent']->req('r=dashboard')->loc==='my_sales','agent commercial arrive sur « Mon espace commercial »');
foreach(['agent'=>200,'agent2'=>200,'acc'=>403,'caisse'=>403,'racc'=>403] as $w=>$code){ $as[$w]->req('r=my_sales'); ok($as[$w]->code===$code,"GET my_sales en $w → $code (reçu {$as[$w]->code})"); }
ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/',$as['agent']->page('r=my_sales')),'espace agent sans erreur PHP');
ok($as['agent']->req('r=stocks')->code===404,'aucune route de mouvement de stock (module inexistant)');

// Prospect créé par l'agent → dans son portefeuille, pas dans celui d'un collègue
$P('agent','r=customers',['action'=>'create','name'=>'Prospect Agent','phone'=>'+227 96 11 22 33','kind'=>'prospect','owner_id'=>0]);
$pid=(int)$db("SELECT id FROM customers WHERE name='Prospect Agent'")->fetchColumn();
ok($pid && str_contains($as['agent']->page('r=my_sales'),'Prospect Agent') && !str_contains($as['agent2']->page('r=my_sales'),'Prospect Agent'),'prospect dans « mes prospects » de son créateur uniquement');
ok(str_contains($as['agent']->page('r=customers&s=96+11'),'Prospect Agent'),'recherche de client par téléphone');

// Prestations : activité et taxe (réservé à services.manage)
$P('agent','r=services',['action'=>'meta','id'=>3,'activity_id'=>0]); ok($as['agent']->code===403,'agent : ne peut pas modifier les prestations');
$act=(int)$db("SELECT id FROM activities WHERE code='CNC'")->fetchColumn();
$pdo->exec('UPDATE services SET unit_price=50000 WHERE id=3');
$P('super','r=services',['action'=>'meta','id'=>3,'activity_id'=>$act]); $P('super','r=services',['action'=>'meta','id'=>1,'activity_id'=>$act,'taxable'=>'1']);
ok((int)$db('SELECT taxable FROM services WHERE id=3')->fetchColumn()===0 && (int)$db('SELECT activity_id FROM services WHERE id=3')->fetchColumn()===$act && $audited('service.meta'),'prestation rattachée à une activité, non taxable, tracé');
ok(str_contains($as['agent']->page('r=quote_new'),'<optgroup label="Découpe CNC">'),'formulaire : prestations groupées par activité');
$P('super','r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'XOF','address'=>'Niamey','phone'=>'+227 00','tax_label'=>'TVA','tax_rate'=>'150','validity'=>'30']);
ok(tax_ok($db)==='0','taux de taxe hors bornes refusé');
$P('super','r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'XOF','address'=>'Niamey','phone'=>'+227 00','tax_label'=>'TVA','tax_rate'=>'19','validity'=>'30']);
ok(tax_ok($db)==='19' && $audited('setting.update','tax.rate%'),'taux de TVA paramétré (19 %) et journalisé');

// Calcul automatique : 100 000 taxable + 50 000 non taxable, remise 15 000 (10 %) → TVA 19 % sur 90 000 = 17 100 → TTC 152 100
$P('agent','r=quote_new',['customer_id'=>$pid,'service'=>[1,3],'qty'=>[1,1],'discount'=>'15000']); $q1=$last('quotes'); $q=$qrow($q1);
ok((int)$q['subtotal']===150000 && (int)$q['discount']===15000 && (float)$q['tax_rate']===19.0 && (int)$q['tax']===17100 && (int)$q['total']===152100,'calcul automatique : sous-total, remise au prorata, TVA sur la part taxable, total TTC');
ok((int)$db('SELECT tax FROM quote_versions WHERE quote_id=? AND version=1',[$q1])->fetchColumn()===17100,'taxe figée dans la version');
$P('agent','r=quote_new',['customer_id'=>$pid,'service'=>[1],'qty'=>[1],'discount'=>'999999']); ok((int)$qrow($last('quotes'))['discount']===100000,'remise plafonnée au sous-total');
$P('acc','r=quote_new',['customer_id'=>$pid,'service'=>[1],'qty'=>[1]]); ok($as['acc']->code===403,'agent d’accueil : création de devis refusée');

// PDF et impression
$as['agent']->req("r=quote_pdf&id=$q1"); $pdf=$as['agent']->body;
ok(str_starts_with($pdf,'%PDF') && str_contains($pdf,'BROUILLON') && str_contains($pdf,'TVA 19 %') && str_contains($pdf,'TOTAL TTC'),'PDF du devis : lignes, TVA, total, mention brouillon');
ok($as['agent']->req("r=quote_print&id=$q1")->code===200 && str_contains($as['agent']->body,'TOTAL TTC') && str_contains($as['agent']->body,'sans valeur contractuelle'),'version imprimable');
ok($as['acc']->req("r=quote_pdf&id=$q1")->code===403 && $as['agent2']->req("r=quote_pdf&id=$q1")->code===404,'PDF refusé sans accès aux montants ou hors portefeuille');
ok($audited('quote.pdf',$q['number'].'%'),'génération PDF tracée');
$P('agent',"r=quote&id=$q1",['action'=>'submit','id'=>$q1]); ok($qrow($q1)['submitted_at']===null,'soumission inutile refusée (remise 10 % ≤ limite)');

// Remise 20 % : validation hiérarchique requise
$P('agent','r=quote_new',['customer_id'=>$pid,'service'=>[2],'qty'=>[1],'discount'=>'60000']); $q2=$last('quotes');
ok((int)$qrow($q2)['total']===285600,'300 000 − 60 000 + TVA 45 600 = 285 600');
$P('agent',"r=quote&id=$q2",['action'=>'send','id'=>$q2]); ok($qrow($q2)['status']==='Brouillon','transmission client bloquée avant validation');
$P('agent',"r=quote&id=$q2",['action'=>'approve','id'=>$q2]); ok($as['agent']->code===403,'l’agent ne valide pas son propre devis');
$P('agent',"r=quote&id=$q2",['action'=>'submit','id'=>$q2]); ok($qrow($q2)['submitted_at']!==null && $audited('quote.submit'),'devis transmis au responsable pour validation');
ok(str_contains($as['agent']->page('r=my_sales'),'En attente de validation'),'tâche « en attente de validation »');
$P('com',"r=quote&id=$q2",['action'=>'approve','id'=>$q2]); $P('agent',"r=quote&id=$q2",['action'=>'send','id'=>$q2,'channel'=>'whatsapp']);
ok($qrow($q2)['status']==='Devis envoyé','validé par le responsable puis transmis au client');
$P('agent',"r=quote&id=$q2",['action'=>'feedback','id'=>$q2,'kind'=>'appel','content'=>'Demande un délai de 2 semaines']);
ok((bool)$db("SELECT 1 FROM interactions WHERE quote_id=? AND content LIKE '%délai de 2 semaines%'",[$q2])->fetchColumn() && str_contains($as['agent']->page("r=quote&id=$q2"),'délai de 2 semaines'),'retour client enregistré sur le devis');
$pdo->exec("UPDATE quotes SET sent_at=NOW()-INTERVAL 10 DAY WHERE id=$q2");
ok(str_contains($as['agent']->page('r=my_sales'),'Relancer le client'),'tâche de relance après 7 jours sans réponse');

// Acceptation → conversion ; contrôles financiers
$P('agent',"r=quote&id=$q2",['action'=>'accept','id'=>$q2]); ok(str_contains($as['agent']->page('r=my_sales'),'Convertir en commande'),'tâche « convertir en commande »');
$P('agent',"r=quote_edit&id=$q2",['id'=>$q2,'service'=>[2],'qty'=>[5],'reason'=>'modif']); ok((int)$qrow($q2)['total']===285600,'devis accepté non modifiable sans révision');
$P('agent',"r=quote&id=$q2",['action'=>'advance','id'=>$q2]); $num2=$qrow($q2)['number'];
ok($qrow($q2)['status']==='Commande confirmée' && str_contains($as['agent']->page('r=my_sales'),$num2),'converti en commande, visible dans « mes commandes »');
$P('agent',"r=quote&id=$q2",['action'=>'pay','id'=>$q2,'amount'=>'1000','method'=>'Espèces']); ok($as['agent']->code===403,'agent : encaissement refusé');
$P('agent',"r=quote&id=$q2",['action'=>'mark_paid','id'=>$q2]); $P('agent',"r=quote&id=$q2",['action'=>'paid','id'=>$q2,'paid'=>'285600']);
ok(!(int)$db('SELECT COUNT(*) FROM payments WHERE quote_id=?',[$q2])->fetchColumn() && str_contains($as['agent']->page("r=quote&id=$q2"),'Non payé'),'impossible de marquer payé sans transaction réelle');

// Taux modifié ensuite : les devis existants gardent leur taxe
$P('super','r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'XOF','address'=>'Niamey','phone'=>'+227 00','tax_label'=>'TVA','tax_rate'=>'0','validity'=>'30']);
ok((int)$qrow($q1)['total']===152100 && (int)$qrow($q2)['total']===285600,'changement de taux sans effet sur les devis existants');

function tax_ok($db): string { return (string)$db("SELECT v FROM settings WHERE k='tax.rate'")->fetchColumn(); }
