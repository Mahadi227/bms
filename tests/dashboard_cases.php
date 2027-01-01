<?php
/* Accueil personnel (r=dashboard&home=1) : contenu selon les permissions. Inclus en dernier par tests/authz_test.php. */
echo "Tableau de bord personnel\n";
foreach(['super','dir','caisse','fin','prod','op1','mag','agent','acc'] as $who){ $b=$as[$who]->page('r=dashboard&home=1');
  ok($as[$who]->code===200 && str_contains($b,'À traiter') && str_contains($b,'Mon activité récente')===($who!=='acc') && !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b),"accueil $who : affiché sans erreur"); }
$b=$as['super']->page('r=dashboard&home=1');
ok(str_contains($b,'Encaissé aujourd’hui') && str_contains($b,'Créances clients') && str_contains($b,'Production en cours') && str_contains($b,'Nouvelle vente'),'super admin : indicateurs globaux et actions rapides');
$b=$as['caisse']->page('r=dashboard&home=1');
ok(str_contains($b,'Mes encaissements aujourd’hui') && !str_contains($b,'Créances clients') && !str_contains($b,'Encaissé ce mois') && str_contains($b,'Nouvelle vente'),'caissier : uniquement ses propres encaissements, pas de données de direction');
ok(str_contains($b,'Caisse · clôture') && !str_contains($b,'login.ok'),'activité récente : libellés lisibles, connexions masquées');
$b=$as['op1']->page('r=dashboard&home=1');
ok(str_contains($b,'Mes tâches') && !str_contains($b,'FCFA') && !str_contains($b,'Planifier la production'),'opérateur : ses tâches, aucun montant, pas d’action de planification');
ok(str_contains($as['prod']->page('r=dashboard&home=1'),'Planifier la production') && str_contains($as['prod']->body,'Machines'),'responsable production : planification et machines');
ok(!str_contains($as['agent']->page('r=dashboard&home=1'),'Créances clients') && !str_contains($as['agent']->body,'Nouvelle vente'),'agent commercial : ni créances globales ni caisse');

/* Bons et documents : un bouton par type de bon, chacun vers sa page dédiée, selon les permissions. */
$b=$as['super']->page('r=dashboard&home=1');
ok(str_contains($b,'Gestion des documents &amp; Bons') && str_contains($b,'href="?r=productions"') && str_contains($b,'href="?r=stock_exits"') && str_contains($b,'href="?r=delivery_notes"') && str_contains($b,'href="?r=cash_vouchers"'),'super admin : boutons des quatre bons');
$b=$as['caisse']->page('r=dashboard&home=1');
ok(str_contains($b,'href="?r=cash_vouchers"') && !str_contains($b,'href="?r=stock_exits"'),'caissier : bon de sortie de caisse, pas de bon de sortie de stock');
$b=$as['op1']->page('r=dashboard&home=1');
ok(!str_contains($b,'href="?r=delivery_notes"') && !str_contains($b,'href="?r=cash_vouchers"'),'opérateur : ni bon de livraison ni bon de caisse');
$b=$as['mag']->page('r=dashboard&home=1');
ok(str_contains($b,'href="?r=stock_exits"') && !str_contains($b,'href="?r=cash_vouchers"'),'magasinier : bon de sortie');
$b=$as['racc']->page('r=dashboard&home=1');
ok(str_contains($b,'href="?r=delivery_notes"') && str_contains($b,'href="?r=cash_vouchers"'),'responsable accueil : bon de livraison et demande de sortie de caisse');
$b=$as['mag']->page('r=stock_exits');
ok($as['mag']->code===200 && str_contains($b,'<h1>Bons de sortie</h1>') && preg_match('/BS-\d{4}-\d{6}/',$b) && str_contains($b,'Nouvelle demande de sortie') && !str_contains($b,'Sortie directe'),'page dédiée des bons de sortie (sans sortie directe)');
ok($as['caisse']->req('r=stock_exits')->code===403,'bons de sortie refusés sans permission stock');
$dq=(int)$db('SELECT id FROM deliveries ORDER BY id LIMIT 1')->fetchColumn();
$b=$as['racc']->page('r=delivery_notes');
ok($as['racc']->code===200 && str_contains($b,'<h1>Bons de livraison</h1>') && str_contains($b,"delivery_note&amp;id=$dq"),'page dédiée des bons de livraison');
$b=$as['racc']->page("r=delivery_note&id=$dq");
ok($as['racc']->code===200 && str_contains($b,'BON DE LIVRAISON') && preg_match('/BL-[\d-]+/',$b) && $audited('delivery.print','%'),'bon de livraison imprimable et tracé');
ok($as['op1']->req("r=delivery_note&id=$dq")->code===403 && $as['racc']->req('r=delivery_note&id=999999')->code===404,'bon de livraison : refusé sans permission, introuvable sinon');
