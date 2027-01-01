<?php
/* Accueil : page dédiée « Enregistrer un visiteur » (r=reception_visit). La page Accueil ne contient plus le formulaire, elle y renvoie. */
echo "Accueil – page Enregistrer un visiteur\n";
$h=$as['acc']->page('r=reception');
ok(!str_contains($h,'name="visitor_name"') && !str_contains($h,'Enregistrer un visiteur') && str_contains($h,'href="?r=reception_visit"'),'accueil : formulaire retiré, bouton « Nouveau visiteur » vers la page dédiée');
ok(str_contains($h,'File d’attente du jour'),'accueil : la file d’attente reste sur la page');
$v=$as['acc']->page('r=reception_visit');
ok($as['acc']->code===200 && str_contains($v,'<h1>Enregistrer un visiteur</h1>') && str_contains($v,'name="action" value="visit"') && str_contains($v,'action="?r=reception_visit"'),'page dédiée : formulaire d’enregistrement');
ok(str_contains($v,'name="phone"') && str_contains($v,'name="visitor_name"') && str_contains($v,'name="purpose"') && str_contains($v,'name="department_id"') && str_contains($v,'File du jour'),'page dédiée : visiteur, visite et repères de la file');
ok(str_contains($v,'<span>Accueil</span>') && str_contains($v,'<b>Nouveau visiteur</b>'),'page dédiée : fil d’Ariane Accueil › Nouveau visiteur');
// Accès : réservé à reception.queue (le directeur supervise sans enregistrer)
ok($as['dir']->req('r=reception_visit')->code===403,'directeur : pas d’enregistrement de visiteur');
ok($as['caisse']->req('r=reception_visit')->code===403,'caissier : pas d’accès à la page');
// Enregistrement depuis la page dédiée : ticket attribué ; erreur de saisie : retour sur la page dédiée
$n0=(int)$db('SELECT COUNT(*) FROM visits')->fetchColumn();
$as['acc']->page('r=reception_visit'); $as['acc']->req('r=reception_visit',['action'=>'visit','visitor_name'=>'Fatou Issa','phone'=>'+227 96 12 34 56','save_customer'=>'1','purpose'=>'Retrait commande','activity_id'=>0,'department_id'=>0]);
ok(str_starts_with($as['acc']->loc,'ticket&id=') && (int)$db('SELECT COUNT(*) FROM visits')->fetchColumn()===$n0+1,'page dédiée : visiteur enregistré, ticket attribué');
$as['acc']->page('r=reception_visit'); $as['acc']->req('r=reception_visit',['action'=>'visit','visitor_name'=>'','purpose'=>'','activity_id'=>0,'department_id'=>0]);
ok($as['acc']->loc==='reception_visit' && (int)$db('SELECT COUNT(*) FROM visits')->fetchColumn()===$n0+1,'saisie incomplète : retour sur la page dédiée, rien enregistré');
// Depuis une fiche client : visite pré-remplie avec le client
$cid=(int)$db("SELECT id FROM customers WHERE agency_id=1 ORDER BY id LIMIT 1")->fetchColumn();
if($cid){ $c=$as['acc']->page("r=customer&id=$cid");
  ok(!str_contains($c,'Enregistrer une visite') || str_contains($c,'href="?r=reception_visit&amp;customer='.$cid.'"'),'fiche client : « Enregistrer une visite » ouvre la page dédiée');
  $p=$as['acc']->page("r=reception_visit&customer=$cid"); ok(str_contains($p,'name="customer_id" value="'.$cid.'"') && !str_contains($p,'name="visitor_name"'),'page dédiée : client pré-rempli'); }
// Numéro unique : saisi à l'accueil, un numéro connu remplit le nom (data-autofill) à partir de la fiche existante
ok(str_contains($v,'data-phone-lookup="reception" data-autofill') && str_contains($v,'phone.js'),'page dédiée : recherche par téléphone avec remplissage automatique du nom');
$as['acc']->req('r=person_lookup&context=reception&phone='.rawurlencode('96123456')); $j=json_decode($as['acc']->body,true);
ok(($j['state']??'')==='found' && ($j['person']['full_name']??'')==='Fatou Issa' && (int)($j['customer']['id']??0)>0,'numéro connu (saisi sans indicatif) : nom et fiche client retrouvés');
$as['acc']->req('r=person_lookup&context=reception&phone='.rawurlencode('96999871')); $j=json_decode($as['acc']->body,true);
ok(($j['state']??'')==='free' && empty($j['exists']),'numéro inconnu : rien à remplir');
ok(str_contains($as['acc']->page('r=dashboard&home=1'),'href="?r=reception_visit"'),'tableau de bord : « Accueillir un visiteur » ouvre la page dédiée');
