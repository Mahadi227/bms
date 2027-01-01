<?php
/* Registre des bons de sortie de caisse (cash_vouchers) : puces par statut, onglet des bons BSC, filtres (recherche, catégorie, service, période), export CSV, formulaire en étapes.
   Inclus par tests/authz_test.php après cash_exit_cases.php (réutilise $m clôturée avec bon $M, $d refusée). */
echo "Bons de sortie de caisse : registre, filtres et export\n";
$b=$as['fin']->page('r=cash_vouchers');
ok($as['fin']->code===200 && str_contains($b,'class="rq-chips"') && str_contains($b,'Bons BSC émis <span class="sx-n">') && str_contains($b,'data-period') && str_contains($b,'Exporter (CSV)'),'valideur : puces, onglet des bons BSC, période, export');
ok(!str_contains($b,"cash_exit&amp;id=$d\"") && !str_contains($b,"cash_exit&amp;id=$m\""),'en cours : ni refusée ni clôturée');
$b=$as['fin']->page('r=cash_vouchers&status=Refus%C3%A9e'); ok(str_contains($b,"cash_exit&amp;id=$d\"") && !str_contains($b,"cash_exit&amp;id=$m\"") && str_contains($b,'class="off on"'),'puce Refusé : filtre et état actif');
$b=$as['fin']->page('r=cash_vouchers&status=all&q='.urlencode('#'.$m)); ok(str_contains($b,"cash_exit&amp;id=$m\"") && str_contains($b,$M['number']) && !str_contains($b,"cash_exit&amp;id=$d\""),'recherche par n° de demande (#id) : bon BSC affiché');
$b=$as['fin']->page('r=cash_vouchers&tab=bons'); ok(str_contains($b,'Bons BSC émis</h2>') && str_contains($b,$M['number']) && str_contains($b,'total décaissé'),'onglet des bons BSC : bon et total');
$b=$as['fin']->page('r=cash_vouchers&archives=1'); ok(str_contains($b,$M['number']) && str_contains($b,'Clôturés seulement</a>') && str_contains($b,'class="ok on"'),'ancien lien « Clôturés seulement » : onglet des bons, filtre actif');
ok(!str_contains($as['fin']->page('r=cash_vouchers&tab=bons&period=custom&from=2000-01-01&to=2000-01-31'),$M['number']) && str_contains($as['fin']->page('r=cash_vouchers&tab=bons&period=today'),$M['number']),'période sur la date de décaissement');
$b=$as['fin']->page('r=cash_vouchers&tab=bons&period=custom&from=2026-02-01&to=2026-02-31'); ok(!str_contains($b,'03/03/2026'),'date impossible (31 février) ignorée');
$as['fin']->req('r=cash_vouchers&format=csv&status=all'); ok(str_contains($as['fin']->body,'Mairie Test BSC') && str_contains($as['fin']->body,$M['number']) && $audited('cash.voucher_export','%demande(s) de décaissement%'),'export CSV des demandes, journalisé');
$as['fin']->req('r=cash_vouchers&format=csv&tab=bons'); ok(str_contains($as['fin']->body,$M['number']) && $audited('cash.voucher_export','%bon(s) BSC%'),'export CSV des bons BSC, journalisé');
$b=$as['acc']->page('r=cash_vouchers');
if(!str_contains($b,'Exporter (CSV)')) ok($as['acc']->req('r=cash_vouchers&format=csv')->code===403,'demandeur sans droit de consultation : export refusé');
$b=$as['acc']->page('r=cash_vouchers&new=1'); ok(substr_count($b,'name="beneficiary_category"')===3 && str_contains($b,'data-sum-total') && str_contains($b,'data-sx-add') && str_contains($b,'cash_form.js') && str_contains($b,'Circuit de la demande') && str_contains($b,'id="new" open'),'nouvelle demande : étapes, total en direct, circuit');
// Impression façon carnet papier : en-tête, N°, tableau à filets, total surligné, grille de signatures, choix A5 / A4
$b=$as['fin']->page("r=cash_voucher&id=$m");
ok(str_contains($b,'class="paper bsc" data-bsc') && str_contains($b,'SORTIE DE CAISSE N° <b>'.$M['number'].'</b>') && str_contains($b,'class="bsc-amt bsc-total"') && str_contains($b,'<th>Service demandeur</th><th>Directeur général</th><th>Comptable</th><th>Bénéficiaire</th>') && substr_count($b,'data-bsc-format')===2 && str_contains($b,'bsc_print.js') && str_contains($b,'class="bsc-no">3<'),'bon BSC imprimé au format du carnet papier, A5 ou A4');
ok(is_file(__DIR__.'/../public/assets/bsc_print.js') && str_contains((string)file_get_contents(__DIR__.'/../public/assets/app.css'),'@page bsc-a5{size:A5 landscape'),'feuille A5 paysage déclarée');
// Fiche d'une sortie de caisse : circuit à 4 étapes, historique lisible (code d'audit en info-bulle), refus mis en évidence
$b=$as['fin']->page("r=cash_exit&id=$m");
ok(str_contains($b,'class="rq-flow cx-flow"') && substr_count($b,'<li class="done"')===4 && str_contains($b,'title="cash.movement_close">Clôturée et archivée</b>') && str_contains($b,'Intervenants') && !str_contains($b,'Valider et autoriser'),'fiche clôturée : circuit complet, historique lisible, aucune action de validation');
$b=$as['acc']->page("r=cash_exit&id=$d");
ok(str_contains($b,'class="cx-note off"') && str_contains($b,'Motif du refus') && str_contains($b,'<li class="stop" aria-current="step">') && !str_contains($b,'name="action" value="validate"'),'fiche refusée : motif en évidence, circuit arrêté à la validation');
// Aperçu et impression depuis la fiche : aperçu sans journalisation ; impression journalisée ; feuille provisoire avant décaissement
$np=fn()=>(int)$db("SELECT COUNT(*) FROM audit_log WHERE action='cash.voucher_print' AND details=?",[$M['number']])->fetchColumn(); $n0=$np();
$b=$as['fin']->page("r=cash_exit&id=$m");
ok(str_contains($b,'data-preview="cx-preview"') && str_contains($b,'<dialog class="cx-dialog" id="cx-preview"') && str_contains($b,"cash_voucher&amp;id=$m&amp;print=1") && str_contains($b,'Imprimer le bon '.$M['number']) && str_contains($b,'SORTIE DE CAISSE N° <b>'.$M['number'].'</b>') && str_contains($b,'cx_preview.js') && $np()===$n0,'fiche : aperçu du bon dans la page, sans impression journalisée');
ok(str_contains($as['fin']->page("r=cash_voucher&id=$m&print=1"),'data-autoprint') && $np()===$n0+1,'imprimer depuis la fiche : impression directe, journalisée');
$b=$as['acc']->page("r=cash_voucher&id=$d");
ok($as['acc']->code===200 && str_contains($b,'data-mark="REFUSÉ"') && str_contains($b,'ne vaut pas bon de sortie de caisse') && str_contains($b,'SORTIE DE CAISSE N° <span class="bsc-blankno">') && !str_contains($b,'DUPLICATA') && $audited('cash.request_print',"#$d %"),'demande non décaissée : feuille provisoire imprimable par le demandeur, journalisée');
ok(str_contains($as['acc']->page("r=cash_exit&id=$d"),'Feuille provisoire imprimée') && $as['caisse2']->req("r=cash_voucher&id=$d")->code===404,'impression provisoire dans l’historique ; hors périmètre : introuvable');
$b=$as['fin']->page("r=cash_exit&id=$m");
ok(str_contains($b,'data-mark="APERÇU"') && str_contains($b,'<button type="button" class="ghost dark" data-preview="cx-preview" hidden>') && str_contains($b,'DUPLICATA n° '.$np()) && str_contains((string)file_get_contents(__DIR__.'/../public/assets/app.css'),'@media print{.cx-dialog{display:none!important}}'),'aperçu d’un bon : filigrane APERÇU, duplicata à venir affiché, jamais imprimé, bouton masqué sans JavaScript');
$b=$as['acc']->page("r=cash_voucher&id=$d"); ok(str_contains($b,'Demande refusée – ne vaut pas bon de sortie de caisse') && !str_contains($b,'attribué au décaissement'),'feuille d’une demande refusée : aucun décaissement annoncé');
