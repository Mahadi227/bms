<?php
/* Clients : liste refondue (r=customers) et page dédiée « Nouvelle fiche client » (r=customer_new). */
echo "Clients – liste et page Nouvelle fiche client\n";
$cm=(new Client($base))->login('com@t.ne',$pw); $ac=(new Client($base))->login('acc@t.ne',$pw);
$l=$cm->page('r=customers');
ok($cm->code===200 && str_contains($l,'href="?r=customer_new"') && str_contains($l,'+ Nouvelle fiche client') && !str_contains($l,'id="fiche"') && !str_contains($l,'Nouvelle fiche client</h2>'),'liste : bouton « Nouvelle fiche client », formulaire retiré de la liste');
ok(preg_match('/class="cl-sub">\d+ fiches? · \d+ clients? · \d+ prospects?</u',$l) && str_contains($l,'class="cl-tabs"') && str_contains($l,'class="cl-av"'),'liste : totaux, onglets par type, avatars');
ok(str_contains($cm->page('r=customers&kind=client'),'class="on" aria-current="true">Clients</a>'),'liste : onglet du type actif');
$e=$cm->page('r=customers&s=Xyzabcq');
ok(str_contains($e,'Aucune fiche pour « Xyzabcq »') && str_contains($e,'href="?r=customer_new&amp;s=Xyzabcq"'),'recherche sans résultat : création proposée avec la saisie');
$n=$cm->page('r=customer_new');
ok($cm->code===200 && str_contains($n,'<h1>Nouvelle fiche client</h1>') && str_contains($n,'action="?r=customer_new"') && str_contains($n,'name="action" value="create"') && preg_match('/<input name="phone"[^>]*autofocus>/',$n),'page dédiée : formulaire, curseur sur Téléphone');
ok(str_contains($n,'<span>Clients et prospects</span>') && str_contains($n,'<b>Nouvelle fiche client</b>') && str_contains($n,'data-phone-lookup="crm"') && str_contains($n,'phone.js'),'page dédiée : fil d’Ariane, recherche du numéro branchée');
ok(str_contains($n,'name="company"') && str_contains($n,'name="owner_id"'),'gestion commerciale : informations commerciales disponibles');
$a=$ac->page('r=customer_new'); ok($ac->code===200 && !str_contains($a,'name="owner_id"') && !str_contains($a,'name="company"'),'accueil : identité seulement (prospect)');
$p=$cm->page('r=customer_new&s=Adamou'); ok(preg_match('/name="name"[^>]*value="Adamou" autofocus/',$p)===0 && preg_match('/name="name"[^>]*value="Adamou"/',$p) && preg_match('/<input name="phone"[^>]*value=""[^>]*autofocus>/',$p),'depuis un nom : Nom prérempli, curseur sur Téléphone');
$p=$cm->page('r=customer_new&s='.rawurlencode('96 12 34 99')); ok(preg_match('/<input name="phone"[^>]*value="96 12 34 99">/',$p) && preg_match('/name="name"[^>]*value="" autofocus>/',$p),'depuis un numéro : Téléphone prérempli, curseur sur Nom');
// Création depuis la page dédiée ; saisie refusée : retour sur la page, champs conservés une seule fois
$cm->page('r=customer_new'); $cm->req('r=customer_new',['action'=>'create','name'=>'Nana Page Dédiée','phone'=>'+227 93 44 55 66','email'=>'','kind'=>'client','owner_id'=>0,'company'=>'Atelier Nana']);
$nid=(int)$db("SELECT id FROM customers WHERE name='Nana Page Dédiée'")->fetchColumn();
ok($nid>0 && $cm->loc==="customer&id=$nid" && $db('SELECT company FROM customers WHERE id=?',[$nid])->fetchColumn()==='Atelier Nana','page dédiée : fiche créée, dossier ouvert');
$cm->page('r=customer_new'); $cm->req('r=customer_new',['action'=>'create','name'=>'','phone'=>'93 77 88 99','email'=>'','company'=>'Garde Société','kind'=>'prospect','owner_id'=>0]);
$back=$cm->page('r=customer_new');
ok($cm->loc==='' && str_contains($back,'Le nom est obligatoire.') && preg_match('/<input name="phone"[^>]*value="93 77 88 99"/',$back) && str_contains($back,'value="Garde Société"') && preg_match('/name="name"[^>]*autofocus/',$back),'saisie refusée : message, champs conservés, curseur sur Nom');
ok(!str_contains($cm->page('r=customer_new'),'Garde Société'),'champs conservés une seule fois');
ok($as['caisse']->req('r=customer_new')->code===403,'caissier : pas de création de fiche');
ok(str_contains(file_get_contents("$root/public/assets/home_search.js"),"'?r=customer_new&s='"),'tableau de bord : « Créer la fiche » ouvre la page dédiée');
