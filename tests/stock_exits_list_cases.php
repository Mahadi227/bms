<?php
/* Registre des bons de sortie (stock_exits) : puces par statut, onglet des bons émis, filtres (recherche, service, période), export CSV.
   Inclus par tests/authz_test.php après stock_exit_cases.php (réutilise $d clôturée avec bon, $e validée, $f refusée, $g en attente). */
echo "Bons de sortie : registre, filtres et export\n";
$bs=(string)$db('SELECT number FROM stock_exits WHERE request_id=?',[$d['id']])->fetchColumn();
$b=$as['mag']->page('r=stock_exits');
ok($as['mag']->code===200 && str_contains($b,'class="rq-chips"') && str_contains($b,'Archivées <span>') && str_contains($b,'data-period') && str_contains($b,'Bons émis <span class="sx-n">') && str_contains($b,'class="subnav'),'magasin : puces par statut, période, onglet des bons émis, navigation du stock');
ok(str_contains($b,$g['number']) && str_contains($b,$e['number']) && !str_contains($b,"stock_request&amp;id={$d['id']}\"") && str_contains($b,'class="sx-wait"'),'en cours : demandes ouvertes seulement, attente de validation signalée');
$b=$as['mag']->page('r=stock_exits&status=Demand%C3%A9e'); ok(str_contains($b,$g['number']) && !str_contains($b,$e['number']),'puce de statut : filtre exact');
$b=$as['mag']->page('r=stock_exits&status=nimporte'); ok($as['mag']->code===200 && str_contains($b,$g['number']),'statut inconnu : retour aux demandes en cours');
$b=$as['mag']->page('r=stock_exits&tab=bons'); ok(str_contains($b,'Bons de sortie émis') && str_contains($b,$bs) && str_contains($b,"stock_request&amp;id={$d['id']}\"") && !str_contains($b,$g['number']),'onglet des bons émis : bon, lien vers la demande d’origine');
ok(str_contains($as['mag']->page('r=stock_exits&q='.urlencode($g['number'])),$g['number']) && !str_contains($as['mag']->body,$e['number']),'recherche par numéro de demande');
ok(str_contains($as['mag']->page('r=stock_exits&period=today'),$g['number']) && !str_contains($as['mag']->page('r=stock_exits&period=lastmonth'),$g['number']),'période : raccourcis appliqués');
ok(!str_contains($as['mag']->page('r=stock_exits&tab=bons&period=custom&from=2000-01-01&to=2000-01-31'),$bs),'période personnalisée appliquée aussi aux bons émis');
$dep0=(int)$db('SELECT id FROM departments WHERE active=1 ORDER BY id LIMIT 1')->fetchColumn();
if($dep0){ $db('UPDATE material_requests SET department_id=? WHERE id=?',[$dep0,$e['id']]);
  $b=$as['mag']->page("r=stock_exits&department=$dep0"); ok(str_contains($b,$e['number']) && !str_contains($b,$g['number']),'filtre par service demandeur');
  $db('UPDATE material_requests SET department_id=NULL WHERE id=?',[$e['id']]); }
$as['mag']->req('r=stock_exits&format=csv&status=all'); ok(str_contains($as['mag']->body,$g['number']) && str_contains($as['mag']->body,$d['number']) && $audited('stock_exit.export','%demande(s) de sortie%'),'export CSV des demandes, journalisé');
$as['mag']->req('r=stock_exits&format=csv&tab=bons'); ok(str_contains($as['mag']->body,$bs) && $audited('stock_exit.export','%bon(s) de sortie%'),'export CSV des bons émis, journalisé');
$b=$as['acc']->page('r=stock_exits&tab=bons');
if(!str_contains($b,'Bons émis <span')){ ok(!str_contains($b,'Bons de sortie émis') && !str_contains($b,'Exporter (CSV)') && $as['acc']->req('r=stock_exits&format=csv')->code===403,'demandeur : ni registre des bons émis ni export'); }
ok(str_contains($as['acc']->page('r=stock_exits'),'+ Nouvelle demande de sortie') && str_contains($as['acc']->body,'<details class="card wide paper-form sx-new" id="new"'),'demandeur : bouton et formulaire de nouvelle demande');
/* Corrections de revue : recherche croisée DM / BS, puces Refusé / Clôturé, dates impossibles ignorées */
ok(str_contains($as['mag']->page('r=stock_exits&status=all&q='.urlencode($bs)),"stock_request&amp;id={$d['id']}\""),'recherche d’un n° de bon BS : demande d’origine retrouvée');
ok(str_contains($as['mag']->page('r=stock_exits&tab=bons&q='.urlencode($d['number'])),$bs),'onglet des bons : recherche par n° de demande DM');
$b=$as['mag']->page('r=stock_exits'); ok(str_contains($b,'>Refusé <span>') && str_contains($b,'>Clôturé <span>'),'puces Refusé et Clôturé disponibles');
$b=$as['mag']->page('r=stock_exits&status=Refus%C3%A9e'); ok(str_contains($b,$f['number']) && !str_contains($b,$g['number']) && str_contains($b,'class="off on" href="?r=stock_exits&amp;status=Refus'),'puce Refusé : filtre et état actif');
$b=$as['mag']->page('r=stock_exits&period=custom&from=2026-02-01&to=2026-02-31'); ok(str_contains($b,$g['number']) && !str_contains($b,'03/03/2026'),'date impossible (31 février) ignorée');
/* Formulaire en trois étapes : catégories en choix, stock et unité par article, script dédié */
$b=$as['acc']->page('r=stock_exits&new=1'); ok(substr_count($b,'name="beneficiary_category"')===3 && str_contains($b,'data-stock="') && str_contains($b,'data-sx-add') && str_contains($b,'stock_form.js') && str_contains($b,'Circuit de la demande'),'nouvelle demande : étapes, catégories, stock affiché, circuit');
