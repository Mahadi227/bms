<?php
/* Tableau de bord : suggestions de la recherche client (r=customer_suggest) – numéro, nom ou société, périmètre de l'agence, lien vers le dossier. */
echo "Tableau de bord – suggestions de recherche client\n";
$db("INSERT INTO customers(agency_id,name,phone,company,kind) VALUES(1,'Zeinabou Suggest','+227 97 11 22 33','Imprimerie Sahel Suggest','client'),(1,'Moussa Prospect Suggest','97-55-66-77',NULL,'prospect'),(2,'Zeinabou Agence Deux','+227 97 11 22 44','Sahel Suggest Deux','client')");
$zid=(int)$db("SELECT id FROM customers WHERE name='Zeinabou Suggest'")->fetchColumn();
$sc=(new Client($base))->login('com@t.ne',$pw);
$sg=function(string $q) use($sc){ $sc->req('r=customer_suggest&q='.rawurlencode($q)); return json_decode($sc->body,true)?:[]; };
$names=fn(array $j)=>array_column($j['items']??[],'name');
$h=$sc->page('r=dashboard&home=1');
ok(str_contains($h,'data-suggest') && str_contains($h,'role="combobox"') && str_contains($h,'aria-controls="home-q-list"') && str_contains($h,'home_search.js'),'accueil : barre de recherche avec suggestions (combobox)');
$j=$sg('97112233'); ok(($j['success']??false) && $names($j)===['Zeinabou Suggest'] && (int)$j['items'][0]['id']===$zid,'numéro saisi sans espaces : fiche trouvée');
ok($names($sg('+227 97 11 22 33'))===['Zeinabou Suggest'],'numéro avec indicatif et espaces : fiche trouvée');
ok(in_array('Moussa Prospect Suggest',$names($sg('97 55 66')),true),'numéro partiel : tirets ignorés dans la fiche');
ok($names($sg('zeinab'))===['Zeinabou Suggest'],'nom partiel : fiche trouvée, autre agence exclue');
$j=$sg('Sahel Sugg'); ok($names($j)===['Zeinabou Suggest'] && ($j['items'][0]['company']??'')==='Imprimerie Sahel Suggest' && ($j['items'][0]['kind']??'')==='client','société : fiche trouvée avec société et type');
ok(($sg('z')['items']??null)===[] && ($sg('Zein')['items']??null)===[],'moins de 5 caractères : aucune suggestion');
ok(($sg('%%%%%')['items']??null)===[] && ($sg('_____')['items']??null)===[],'jokers SQL neutralisés');
$sc->req('r=customer&id='.$zid); ok($sc->code===200 && str_contains($sc->body,'Zeinabou Suggest'),'suggestion choisie : le dossier du client s’ouvre');
$as['caisse']->req('r=customer_suggest&q=zeinab'); ok($as['caisse']->code===403 || $as['caisse']->loc!=='' ,'caissier sans droit CRM : suggestions refusées');
ok(!str_contains($as['caisse']->body,'Zeinabou'),'caissier : aucune donnée client renvoyée');
