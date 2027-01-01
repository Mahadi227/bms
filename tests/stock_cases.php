<?php /* Espace stock / magasinier (020) : paramètres, catalogue, réceptions et CMP, lots, sorties autorisées et alertes,
   ajustements et inventaires approuvés par un autre responsable, historique, rapports, RBAC. */
echo "Espace stock (020)\n";
$stk=fn(int $id)=>(float)$db('SELECT stock FROM materials WHERE id=?',[$id])->fetchColumn();
$avg=fn(int $id)=>(float)$db('SELECT avg_cost FROM materials WHERE id=?',[$id])->fetchColumn();

// RBAC : pages refusées sans permission de stock ; chaque lien de la sous-navigation du magasinier est accessible
foreach(['stock','materials','stock_moves','stock_receipts','stock_adjustments','inventories','stock_reports','stock_settings'] as $rt) ok($as['op1']->req("r=$rt")->code===403,"opérateur : $rt refusé");
ok($as['acc']->req('r=stock_receipts')->code===403,'accueil : réceptions refusées');
$b=$as['mag']->page('r=stock'); preg_match_all('/<nav class="subnav[^>]*>(.*?)<\/nav>/s',$b,$nv); preg_match_all('/href="\?r=([a-z_]+)"/',$nv[1][0]??'',$mm);
$bad=[]; foreach($mm[1] as $rt) if($as['mag']->req("r=$rt")->code!==200) $bad[]=$rt;
ok(count($mm[1])>=8 && !$bad,'magasinier : sous-navigation complète, chaque lien ouvre sa page'.($bad?' ('.implode(',',$bad).')':''));
ok(str_contains($b,'Valeur du stock (CMP)') && str_contains($b,'Alertes de stock'),'tableau de bord du stock');
ok($as['prod']->req('r=stock_settings')->code===403,'responsable production : paramètres du stock refusés');

// Paramètres : catégorie, unité, fournisseur
$P('mag','r=stock_settings',['action'=>'cat_create','name'=>'Papeterie test']); $cat=(int)$db("SELECT id FROM material_categories WHERE name='Papeterie test'")->fetchColumn();
$P('mag','r=stock_settings',['action'=>'unit_create','unit'=>'paquet','label'=>'Paquet']);
$P('mag','r=stock_settings',['action'=>'sup_create','name'=>'Imprimerie du Sahel','email'=>'pas-un-email']); ok(!$db("SELECT 1 FROM suppliers WHERE name='Imprimerie du Sahel'")->fetchColumn(),'fournisseur : e-mail invalide refusé');
$P('mag','r=stock_settings',['action'=>'sup_create','name'=>'Imprimerie du Sahel','phone'=>'90 00 00 00','nif'=>'NIF-1']); $sup=(int)$db("SELECT id FROM suppliers WHERE name='Imprimerie du Sahel'")->fetchColumn();
$P('mag','r=stock_settings',['action'=>'cat_create','name'=>'Papeterie test']);
ok($cat && $sup && $db("SELECT 1 FROM stock_units WHERE name='paquet'")->fetchColumn() && (int)$db("SELECT COUNT(*) FROM material_categories WHERE name='Papeterie test'")->fetchColumn()===1 && $audited('stock.supplier','Imprimerie du Sahel'),'catégorie, unité et fournisseur créés, doublon refusé');

// Catalogue
$P('mag','r=materials',['action'=>'material','code'=>'pap-a4','name'=>'Papier A4 80 g','category_id'=>$cat,'kind'=>'Consommable','unit'=>'inconnue','min_stock'=>'5']);
ok(!$db("SELECT 1 FROM materials WHERE code='PAP-A4'")->fetchColumn(),'unité hors liste refusée');
$P('mag','r=materials',['action'=>'material','code'=>'pap-a4','name'=>'Papier A4 80 g','category_id'=>$cat,'kind'=>'Consommable','unit'=>'rame','min_stock'=>'5']);
$A=$db("SELECT * FROM materials WHERE code='PAP-A4'")->fetch(); $a=(int)$A['id'];
ok($A && (int)$A['category_id']===$cat && $A['kind']==='Consommable' && $A['unit']==='rame' && (float)$A['min_stock']===5.0 && (float)$A['stock']===0.0 && $as['mag']->loc==="material&id=$a",'article créé : catégorie, type, unité, seuil, stock nul');
$P('prod','r=materials',['action'=>'material','code'=>'pap-a3','name'=>'Papier A3','unit'=>'rame']); ok($as['prod']->code===403,'responsable production : création d’article refusée');
ok(str_contains($as['mag']->page("r=materials&category=$cat"),'PAP-A4') && !str_contains($as['mag']->page('r=materials&kind=Produit+fini'),'PAP-A4'),'catalogue : filtres catégorie et type');

// Réceptions fournisseur : contrôles, brouillon, validation, CMP, lots
$n0=(int)$db('SELECT COUNT(*) FROM stock_receipts')->fetchColumn();
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>'','material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['3000']]);
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['']]);
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'received_on'=>date('Y-m-d',strtotime('+3 days')),'material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['3000']]);
ok((int)$db('SELECT COUNT(*) FROM stock_receipts')->fetchColumn()===$n0,'réception refusée sans fournisseur, sans coût d’acquisition ou datée dans le futur');
$P('op1','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['3000']]); ok($as['op1']->code===403,'opérateur : réception refusée');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'supplier_ref'=>'BL-778','material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['3 000'],'lot'=>['L1'],'expiry'=>['2030-01-31']]);
$r1=(int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn(); $R1=$db('SELECT * FROM stock_receipts WHERE id=?',[$r1])->fetch();
ok($R1['status']==='Brouillon' && preg_match('/^BR-\d{4}-\d{6}$/',$R1['number']) && $stk($a)===0.0 && $as['mag']->loc==="stock_receipt&id=$r1",'réception en brouillon numérotée BR, stock inchangé');
$P('mag',"r=stock_receipt&id=$r1",['id'=>$r1,'action'=>'validate']);
$M1=$db('SELECT * FROM stock_movements WHERE receipt_id=?',[$r1])->fetch();
ok($stk($a)===10.0 && $avg($a)===3000.0 && $M1 && $M1['kind']==='entrée' && (float)$M1['unit_cost']===3000.0 && (float)$M1['balance_after']===10.0 && $M1['lot_number']==='L1' && $M1['expiry_date']==='2030-01-31' && $audited('stock.receipt_validate',$R1['number'].'%'),'validation : stock, CMP, lot et péremption tracés');
$P('mag',"r=stock_receipt&id=$r1",['id'=>$r1,'action'=>'validate']); ok($stk($a)===10.0 && (int)$db('SELECT COUNT(*) FROM stock_movements WHERE receipt_id=?',[$r1])->fetchColumn()===1,'validation non rejouable');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'material_id'=>[$a],'qty'=>['10'],'unit_cost'=>['4000'],'lot'=>['L2']]); $r2=(int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn();
$P('mag',"r=stock_receipt&id=$r2",['id'=>$r2,'action'=>'validate']);
ok($stk($a)===20.0 && $avg($a)===3500.0,'coût moyen pondéré recalculé : (10×3000 + 10×4000) / 20 = 3500');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Retour','notes'=>'','material_id'=>[$a],'qty'=>['2']]); ok((int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn()===$r2,'entrée hors fournisseur sans motif refusée');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Retour','notes'=>'Retour du service commercial','material_id'=>[$a],'qty'=>['2']]); $r3=(int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn();
$P('mag',"r=stock_receipt&id=$r3",['id'=>$r3,'action'=>'validate']); ok($stk($a)===22.0 && $avg($a)===3500.0,'retour sans coût : stock augmenté, CMP inchangé');
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'material_id'=>[$a],'qty'=>['5'],'unit_cost'=>['100']]); $r4=(int)$db('SELECT MAX(id) FROM stock_receipts')->fetchColumn();
$P('mag',"r=stock_receipt&id=$r4",['id'=>$r4,'action'=>'cancel','reason'=>'']); ok($db('SELECT status FROM stock_receipts WHERE id=?',[$r4])->fetchColumn()==='Brouillon','annulation sans motif refusée');
$P('mag',"r=stock_receipt&id=$r4",['id'=>$r4,'action'=>'cancel','reason'=>'Erreur de prix']); $P('mag',"r=stock_receipt&id=$r4",['id'=>$r4,'action'=>'validate']);
ok($db('SELECT status FROM stock_receipts WHERE id=?',[$r4])->fetchColumn()==='Annulée' && $stk($a)===22.0 && $audited('stock.receipt_cancel','%Erreur de prix'),'réception annulée : jamais validée ensuite, stock inchangé');
$pr=$as['mag']->page("r=stock_receipt&id=$r1&format=print");
ok(str_contains($pr,'BON DE RÉCEPTION') && str_contains($pr,$R1['number']) && str_contains($pr,'Imprimerie du Sahel') && str_contains($pr,'L1') && str_contains($pr,'Statut : <b>Validée') && str_contains($pr,'SIGNATURES') && $audited('stock.receipt_print',$R1['number']),'bon de réception imprimable (logo, n°, statut, lots, signatures) et impression journalisée');
$fiche=$as['mag']->page("r=material&id=$a");
ok(str_contains($fiche,'Lots reçus') && str_contains($fiche,'L2') && str_contains($fiche,$R1['number']) && str_contains($fiche,'Historique des mouvements'),'fiche article : lots et historique');

// Sortie autorisée (demande validée) : valorisée au CMP ; alerte au franchissement du seuil
$req=function(string $q) use($P,$db,$a){ $P('acc','r=stock_exits',['action'=>'create','beneficiary_category'=>'Agent','beneficiary'=>'Service commercial','department_id'=>'','reason'=>'Impressions','observations'=>'','material_id'=>[$a],'qty'=>[$q],'submit'=>'1']);
  $id=(int)$db('SELECT MAX(id) FROM material_requests')->fetchColumn(); $P('mag',"r=stock_request&id=$id",['id'=>$id,'action'=>'validate']); $P('mag',"r=stock_request&id=$id",['id'=>$id,'action'=>'execute']); return $id; };
$q1=$req('15'); $X1=$db('SELECT s.* FROM stock_movements s JOIN stock_exits x ON x.id=s.exit_id WHERE x.request_id=?',[$q1])->fetch();
ok($stk($a)===7.0 && $X1 && (float)$X1['unit_cost']===3500.0 && (float)$X1['balance_after']===7.0,'sortie autorisée : valorisée au CMP, solde tracé');
$al0=(int)$db("SELECT COUNT(*) FROM audit_log WHERE action='stock.alert' AND details LIKE '%PAP-A4%'")->fetchColumn();
$req('3');
ok($stk($a)===4.0 && (int)$db("SELECT COUNT(*) FROM audit_log WHERE action='stock.alert' AND details LIKE '%PAP-A4%'")->fetchColumn()===$al0+1 && (bool)$db("SELECT 1 FROM notifications WHERE user_id=? AND message LIKE 'Stock sous le seuil : PAP-A4%'",[$U['super']])->fetchColumn(),'alerte au passage sous le seuil, responsables notifiés');
ok(str_contains($as['mag']->page('r=stock'),'PAP-A4') && str_contains($as['mag']->page('r=materials&state=alerte'),'PAP-A4'),'article en alerte visible au tableau de bord et dans le catalogue');
$q3=$req('50'); ok($stk($a)===4.0 && $db('SELECT status FROM material_requests WHERE id=?',[$q3])->fetchColumn()!=='Servie','sortie refusée si stock insuffisant');

// Ajustements : motif, approbation par un autre responsable, séparation des tâches
$P('mag','r=stock_adjustments',['action'=>'propose','material_id'=>$a,'qty_counted'=>'3','reason'=>'']); ok(!(int)$db('SELECT COUNT(*) FROM stock_adjustments WHERE material_id=?',[$a])->fetchColumn(),'ajustement sans motif refusé');
$P('mag','r=stock_adjustments',['action'=>'propose','material_id'=>$a,'qty_counted'=>'4','reason'=>'Contrôle']); ok(!(int)$db('SELECT COUNT(*) FROM stock_adjustments WHERE material_id=?',[$a])->fetchColumn(),'ajustement sans écart refusé');
$P('op1','r=stock_adjustments',['action'=>'propose','material_id'=>$a,'qty_counted'=>'3','reason'=>'Casse']); ok($as['op1']->code===403,'opérateur : ajustement refusé');
$P('super','r=stock_adjustments',['action'=>'propose','material_id'=>$a,'qty_counted'=>'3','reason'=>'Rame abîmée']); $j=$db('SELECT * FROM stock_adjustments WHERE material_id=? ORDER BY id DESC',[$a])->fetch();
ok($j && $j['status']==='Proposé' && (float)$j['delta']===-1.0 && preg_match('/^AJ-\d{4}-\d{6}$/',$j['number']) && $stk($a)===4.0,'ajustement proposé (AJ), stock inchangé');
$P('mag','r=stock_adjustments',['action'=>'propose','material_id'=>$a,'qty_counted'=>'2','reason'=>'Autre']); ok((int)$db("SELECT COUNT(*) FROM stock_adjustments WHERE material_id=? AND status='Proposé'",[$a])->fetchColumn()===1,'un seul ajustement en attente par article');
$P('mag','r=stock_adjustments',['action'=>'approve','id'=>$j['id']]); ok($as['mag']->code===403 && $stk($a)===4.0,'magasinier : approbation refusée (permission)');
$P('super','r=stock_adjustments',['action'=>'approve','id'=>$j['id']]); ok($stk($a)===4.0 && $audited('stock.adjust_refused',$j['number'].'%'),'séparation des tâches : l’auteur ne peut pas approuver');
$P('prod','r=stock_adjustments',['action'=>'refuse','id'=>$j['id'],'note'=>'']); ok($db('SELECT status FROM stock_adjustments WHERE id=?',[$j['id']])->fetchColumn()==='Proposé','refus sans motif impossible');
$P('prod','r=stock_adjustments',['action'=>'approve','id'=>$j['id'],'note'=>'Constaté']); $J=$db('SELECT * FROM stock_adjustments WHERE id=?',[$j['id']])->fetch();
ok($J['status']==='Approuvé' && (int)$J['decided_by']===$U['prod'] && $stk($a)===3.0 && (float)$db('SELECT qty FROM stock_movements WHERE adjustment_id=?',[$j['id']])->fetchColumn()===-1.0 && $audited('stock.adjust',$j['number'].'%'),'ajustement approuvé par un autre responsable : stock corrigé, mouvement et journal');
$P('prod','r=stock_adjustments',['action'=>'approve','id'=>$j['id']]); ok($stk($a)===3.0,'approbation non rejouable');

// Inventaire : ouverture, comptage, soumission, refus, recomptage, validation
$P('mag','r=inventories',['action'=>'open','category_id'=>$cat]); $inv=(int)$db('SELECT MAX(id) FROM inventories')->fetchColumn(); $I=$db('SELECT * FROM inventories WHERE id=?',[$inv])->fetch();
$ln=(int)$db('SELECT id FROM inventory_lines WHERE inventory_id=? AND material_id=?',[$inv,$a])->fetchColumn();
ok($I && $I['status']==='En cours' && preg_match('/^INV-\d{4}-\d{6}$/',$I['number']) && (float)$db('SELECT qty_system FROM inventory_lines WHERE id=?',[$ln])->fetchColumn()===3.0,'inventaire ouvert : photo du stock enregistré');
$P('mag','r=inventories',['action'=>'open']); ok((int)$db('SELECT MAX(id) FROM inventories')->fetchColumn()===$inv,'un seul inventaire ouvert à la fois');
ok(!str_contains($as['mag']->page("r=inventory&id=$inv"),'Enregistré'),'comptage à l’aveugle : stock enregistré masqué pendant le comptage');
$P('mag',"r=inventory&id=$inv",['id'=>$inv,'action'=>'submit','counted'=>[$ln=>'']]); ok($db('SELECT status FROM inventories WHERE id=?',[$inv])->fetchColumn()==='En cours','soumission refusée tant qu’un article n’est pas compté');
$P('mag',"r=inventory&id=$inv",['id'=>$inv,'action'=>'submit','counted'=>[$ln=>'2'],'note'=>[$ln=>'Une rame manquante']]);
ok($db('SELECT status FROM inventories WHERE id=?',[$inv])->fetchColumn()==='Soumis' && $stk($a)===3.0,'inventaire soumis, stock inchangé');
$P('mag',"r=inventory&id=$inv",['id'=>$inv,'action'=>'validate']); ok($as['mag']->code===403,'magasinier : validation d’inventaire refusée (permission)');
$P('prod',"r=inventory&id=$inv",['id'=>$inv,'action'=>'refuse','note'=>'Recompter le rayon B']); ok($db('SELECT status FROM inventories WHERE id=?',[$inv])->fetchColumn()==='Refusé','inventaire refusé : retour au comptage');
$P('mag',"r=inventory&id=$inv",['id'=>$inv,'action'=>'submit','counted'=>[$ln=>'2']]); $P('prod',"r=inventory&id=$inv",['id'=>$inv,'action'=>'validate']);
$IM=$db('SELECT * FROM stock_movements WHERE inventory_id=?',[$inv])->fetch();
ok($db('SELECT status FROM inventories WHERE id=?',[$inv])->fetchColumn()==='Validé' && $stk($a)===2.0 && $IM && $IM['kind']==='inventaire' && (float)$IM['qty']===-1.0 && $audited('stock.inventory_validate',$I['number'].'%'),'inventaire validé : écart appliqué en mouvement « inventaire »');
$P('prod',"r=inventory&id=$inv",['id'=>$inv,'action'=>'validate']); ok($stk($a)===2.0,'validation d’inventaire non rejouable');
ok(str_contains($as['mag']->page("r=inventory&id=$inv&format=print"),'INVENTAIRE') && $audited('stock.inventory_print',$I['number']),'feuille d’inventaire imprimable et journalisée');

// Article désactivé : plus de réception
$P('mag',"r=material&id=$a",['id'=>$a,'action'=>'toggle']); $n1=(int)$db('SELECT COUNT(*) FROM stock_receipts')->fetchColumn();
$P('mag','r=stock_receipts',['action'=>'create','source'=>'Fournisseur','supplier_id'=>$sup,'material_id'=>[$a],'qty'=>['1'],'unit_cost'=>['3000']]);
ok((int)$db('SELECT COUNT(*) FROM stock_receipts')->fetchColumn()===$n1,'article désactivé : réception refusée');
$P('mag',"r=material&id=$a",['id'=>$a,'action'=>'toggle']);
$P('mag',"r=material&id=$a",['id'=>$a,'action'=>'update','name'=>'Papier A4 80 g','category_id'=>$cat,'kind'=>'Consommable','unit'=>'paquet','min_stock'=>'5']);
ok($db('SELECT unit FROM materials WHERE id=?',[$a])->fetchColumn()==='rame','unité verrouillée dès qu’il existe des mouvements');

// Historique, rapports, valeur
$mv=$as['mag']->page("r=stock_moves&material=$a&kind=entr%C3%A9e");
ok(str_contains($mv,'Retour du service commercial') && !str_contains($mv,'Impressions'),'historique : filtres article et type');
ok(str_starts_with($as['mag']->page("r=stock_moves&material=$a&format=pdf"),'%PDF') && str_starts_with($as['prod']->page('r=stock_reports&format=pdf'),'%PDF'),'exports PDF des mouvements et du rapport');
$rp=$as['prod']->page('r=stock_reports');
$val=(int)round((float)$db('SELECT SUM(stock*avg_cost) FROM materials WHERE active=1')->fetchColumn());
ok(str_contains($rp,'Valorisation au coût moyen pondéré') && str_contains($rp,number_format($val,0,',',' ').' FCFA') && str_contains($rp,'PAP-A4') && str_contains($rp,'Imprimerie du Sahel'),'rapport : valorisation totale, consommations et réceptions par fournisseur');
ok((float)$db('SELECT stock FROM materials WHERE id=?',[$a])->fetchColumn()===(float)$db('SELECT balance_after FROM stock_movements WHERE material_id=? ORDER BY id DESC LIMIT 1',[$a])->fetchColumn()
  && (float)$db('SELECT SUM(qty) FROM stock_movements WHERE material_id=?',[$a])->fetchColumn()===2.0,'grand livre cohérent : stock = somme des mouvements = dernier solde');
ok(str_contains($as['mag']->page('r=dashboard&home=1'),'Articles en rupture ou sous le seuil') && str_contains($as['mag']->body,'materials&amp;state=alerte'),'accueil du magasinier : alerte de stock dans les tâches');
