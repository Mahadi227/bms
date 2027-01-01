<?php
/* Registre des bons de livraison (delivery_notes) : puces par statut, recherche, mode, période, export CSV, panneau « Nouveau bon ».
   Inclus par tests/authz_test.php après delivery_cases.php (réutilise $b1 clôturé, $b2 et la commande $hq). */
echo "Registre des bons de livraison\n";
$n1=$b1['number']; $B2=$db('SELECT * FROM deliveries WHERE id=?',[$b2['id']])->fetch();
$b=$as['racc']->page('r=delivery_notes');
ok(str_contains($b,'<h1>Bons de livraison</h1>') && str_contains($b,'aria-label="Filtrer par statut"') && str_contains($b,'>Archivés <span>') && !str_contains($b,"delivery&amp;id={$b1['id']}\"") && str_contains($b,'class="cl-table dp-stack sx-list dl-list"') && str_contains($b,'stack.js'),'registre : puces par statut, bons en cours, tableau empilable');
$b=$as['racc']->page('r=delivery_notes&status='.urlencode('Clôturé')); ok(str_contains($b,"delivery&amp;id={$b1['id']}\"") && !str_contains($b,"delivery&amp;id={$b2['id']}\""),'filtre par statut Clôturé');
$b=$as['racc']->page('r=delivery_notes&status=archives'); ok(str_contains($b,"delivery&amp;id={$b1['id']}\"") && str_contains($b,'class="off on"'),'puce Archivés : filtre et état actif');
$b=$as['racc']->page('r=delivery_notes&status=all&q='.urlencode($n1)); ok(str_contains($b,"delivery&amp;id={$b1['id']}\"") && !str_contains($b,"delivery&amp;id={$b2['id']}\""),'recherche par n° de bon');
ok(!str_contains($as['racc']->page('r=delivery_notes&status=all&mode=retrait'),"delivery&amp;id={$b1['id']}\"") && str_contains($as['racc']->page('r=delivery_notes&status=all&mode=livraison'),"delivery&amp;id={$b1['id']}\""),'filtre par mode (livraison / retrait)');
ok(!str_contains($as['racc']->page('r=delivery_notes&status=all&period=custom&from=2000-01-01&to=2000-01-31'),"delivery&amp;id={$b1['id']}\"") && str_contains($as['racc']->page('r=delivery_notes&status=all&period=today'),"delivery&amp;id={$b1['id']}\"") && str_contains($as['racc']->page('r=delivery_notes&status=all&period=custom&from=2026-02-31&to=2026-02-31'),"delivery&amp;id={$b1['id']}\""),'période sur la date d’établissement ; date impossible ignorée');
$as['racc']->req('r=delivery_notes&format=csv&status=all'); ok(str_contains($as['racc']->body,$n1) && str_contains($as['racc']->body,'N° BL') && $audited('delivery.export','%bon(s) de livraison%'),'export CSV des bons de livraison, journalisé');
$b=$as['racc']->page('r=delivery_notes&new=1&status=all'); ok(str_contains($b,'<details class="card wide dl-new" id="new" open') && str_contains($b,'Nouveau bon de livraison') && str_contains($b,"delivery_note&amp;id={$B2['id']}") ,'panneau « Nouveau bon » ouvert, impression depuis le registre');
$b=$as['acc']->page('r=delivery_notes'); ok($as['acc']->code===200 && !str_contains($b,'id="new"') && !str_contains($b,'+ Nouveau bon de livraison'),'consultation seule : pas de création proposée');
