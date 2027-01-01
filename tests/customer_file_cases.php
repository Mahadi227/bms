<?php
/* Dossier client (r=customer) : en-tête, indicateurs selon les droits, activité, informations, modification réservée à la gestion. */
echo "Clients – dossier client\n";
$fc=(new Client($base))->login('com@t.ne',$pw); $fa=(new Client($base))->login('acc@t.ne',$pw);
$db("INSERT INTO customers(agency_id,name,phone,email,company,address,notes,kind) VALUES(1,'Rakia Dossier Test','+227 92 31 41 59','rakia@dossier.ne','Imprimerie Rakia','Quartier Plateau','Préfère WhatsApp','client')");
$fid=(int)$db("SELECT id FROM customers WHERE name='Rakia Dossier Test'")->fetchColumn();
$fc->page("r=customer&id=$fid"); $fc->req("r=customer&id=$fid",['action'=>'interaction','id'=>$fid,'kind'=>'appel','content'=>"Appel de suivi\nDevis enseigne demandé"]);
$h=$fc->page("r=customer&id=$fid");
ok($fc->code===200 && str_contains($h,'class="cf-av" aria-hidden="true">RT<') && str_contains($h,'<h1 id="cf-name">Rakia Dossier Test') && str_contains($h,'Imprimerie Rakia'),'en-tête : initiales, nom, société');
ok(str_contains($h,'href="tel:+22792314159"') && str_contains($h,'href="mailto:rakia@dossier.ne"'),'coordonnées cliquables (appel, e-mail)');
ok(str_contains($h,'class="cf-kpis"') && str_contains($h,'href="#cf-quotes"') && str_contains($h,'href="#cf-log"') && str_contains($h,'Aujourd’hui'),'indicateurs : liens vers les sections, dernier contact');
ok(str_contains($h,'class="cf-feed"') && str_contains($h,'Appel de suivi') && str_contains($h,'cf-dot k-appel'),'historique : fil chronologique des interactions');
ok(str_contains($h,'name="action" value="update"') && str_contains($h,'<summary>Modifier la fiche</summary>') && str_contains($h,'Préfère WhatsApp'),'gestion commerciale : informations complètes et modification de la fiche');
$fc->req("r=customer&id=$fid",['action'=>'update','id'=>$fid,'name'=>'Rakia Dossier Test','company'=>'Imprimerie Rakia SARL','phone'=>'+227 92 31 41 59','email'=>'rakia@dossier.ne','address'=>'Quartier Plateau','notes'=>'Préfère WhatsApp','kind'=>'client','owner_id'=>0,'phone_reason'=>'']);
ok($db('SELECT company FROM customers WHERE id=?',[$fid])->fetchColumn()==='Imprimerie Rakia SARL','modification depuis le dossier : enregistrée');
$a=$fa->page("r=customer&id=$fid");
ok($fa->code===200 && !str_contains($a,'name="action" value="update"') && !str_contains($a,'Préfère WhatsApp') && str_contains($a,'href="?r=reception_visit&amp;customer='.$fid.'"'),'accueil : consultation sans modification ni notes, visite proposée');
$fa->req("r=customer&id=$fid",['action'=>'update','id'=>$fid,'name'=>'Pirate','kind'=>'client']); ok($fa->code===403,'accueil : modification refusée côté serveur');
$fc->req('r=customer&id=999999'); ok($fc->code===404,'dossier inexistant : 404');
$o=(new Client($base))->login('com2@t.ne',$pw); $o->req("r=customer&id=$fid"); ok($o->code===404,'autre agence : dossier introuvable');
// Relecture : e-mail piégé jamais en lien mailto ; liste trouvée par chiffres comme les suggestions ; devis comptés selon les droits
$db("INSERT INTO customers(agency_id,name,phone,email,kind) VALUES(1,'Bcc Piège Test','97 22 44 66','a?bcc=spy%40evil.ne&x=@ex.ne','prospect')");
$bid=(int)$db("SELECT id FROM customers WHERE name='Bcc Piège Test'")->fetchColumn(); $b=$fc->page("r=customer&id=$bid");
ok(!str_contains($b,'href="mailto:') && str_contains($b,'a?bcc=spy%40evil.ne&amp;x=@ex.ne'),'e-mail avec paramètres : affiché en texte, pas de lien mailto');
ok(str_contains($fc->page('r=customers&s=97224466'),'Bcc Piège Test') && str_contains($fc->page('r=customers&s='.rawurlencode('+227 97 22 44 66')),'Bcc Piège Test'),'liste : numéro trouvé chiffres seuls, avec ou sans indicatif');
$la=$fa->page('r=customers'); $lc=$fc->page('r=customers');
ok(str_contains($lc,'<th class="num">Devis') && (str_contains($la,'<th class="num">Devis') === (bool)$db("SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN users u ON u.role_id=rp.role_id WHERE u.email='acc@t.ne' AND p.code IN('quotes.manage','quotes.view_all','tracking.view','payments.view') LIMIT 1")->fetchColumn()),'liste : colonne Devis selon les droits sur les devis');
