<?php
/* Demandes : tableau refondu (r=requests) et page dédiée « Nouvelle demande » (r=request_new). */
echo "Demandes – tableau et page Nouvelle demande\n";
$ra=(new Client($base))->login('acc@t.ne',$pw);
$l=$ra->page('r=requests');
ok($ra->code===200 && str_contains($l,'href="?r=request_new"') && str_contains($l,'+ Nouvelle demande') && !str_contains($l,'Nouvelle demande</h2>') && !str_contains($l,'name="action" value="create"'),'tableau : bouton « Nouvelle demande », formulaire retiré');
ok(substr_count($l,'class="rq-col ')===4 && str_contains($l,'class="cl-tabs"') && str_contains($l,'>En cours</a>'),'tableau : 4 colonnes par statut, onglets En cours / Clôturées');
$k=$ra->page('r=requests&closed=1'); ok($ra->code===200 && str_contains($k,'class="on" aria-current="true">Clôturées</a>') && (str_contains($k,'class="cl-table rq-list"') || str_contains($k,'Aucune demande clôturée')),'onglet Clôturées : liste des demandes clôturées');
$n=$ra->page('r=request_new');
ok($ra->code===200 && str_contains($n,'<h1>Nouvelle demande</h1>') && str_contains($n,'action="?r=request_new"') && str_contains($n,'data-phone-lookup="request" data-autofill') && str_contains($n,'phone.js'),'page dédiée : formulaire, numéro reconnu et nom rempli automatiquement');
ok(str_contains($n,'<span>Demandes</span>') && str_contains($n,'<b>Nouvelle demande</b>') && str_contains($n,'Demandes en cours'),'page dédiée : fil d’Ariane et repères des demandes ouvertes');
$db("INSERT INTO customers(agency_id,name,phone,kind) VALUES(1,'Issa Demande Test','+227 93 12 12 12','client')"); $qc=(int)$db("SELECT id FROM customers WHERE name='Issa Demande Test'")->fetchColumn();
$p=$ra->page("r=request_new&customer=$qc"); ok(str_contains($p,'name="customer_id" value="'.$qc.'"') && str_contains($p,'Issa Demande Test') && !str_contains($p,'name="customer" required'),'depuis la fiche client : client prérempli');
$ra->page("r=request_new&customer=$qc"); $ra->req('r=request_new',['action'=>'create','customer_id'=>$qc,'subject'=>'Kakémono 2 m','details'=>'Recto seul','channel'=>'accueil','activity_id'=>0,'department_id'=>0]);
$rid=(int)$db("SELECT id FROM requests WHERE subject='Kakémono 2 m'")->fetchColumn(); ok($rid>0 && $ra->loc==="request&id=$rid",'page dédiée : demande créée, dossier ouvert');
$ra->page('r=request_new'); $ra->req('r=request_new',['action'=>'create','customer_id'=>$qc,'subject'=>'','details'=>'Détail gardé','channel'=>'whatsapp']);
$b=$ra->page("r=request_new&customer=$qc");
ok($ra->code===200 && str_contains($b,'Client et objet de la demande obligatoires.') && str_contains($b,'Détail gardé') && str_contains($b,'value="whatsapp" selected'),'saisie refusée : retour sur la page dédiée, champs conservés');
ok(!str_contains($ra->page("r=request_new&customer=$qc"),'Détail gardé'),'champs conservés une seule fois');
ok($as['caisse']->req('r=request_new')->code===403,'caissier : pas de création de demande');
ok(str_contains($ra->page("r=customer&id=$qc"),'href="?r=request_new&amp;customer='.$qc.'"') || !str_contains($ra->body,'Nouvelle demande'),'dossier client : « Nouvelle demande » ouvre la page dédiée');
// Relecture : numéro changé juste avant l'envoi → l'ancienne fiche n'est pas reprise ; compteurs sur tout le périmètre
$db("INSERT INTO customers(agency_id,name,phone,kind) VALUES(1,'Autre Client Num','+227 93 45 45 45','client')");
$ra->page('r=request_new'); $ra->req('r=request_new',['action'=>'create','customer_id'=>$qc,'phone'=>'+227 93 99 88 01','customer'=>'Nouveau Num Changé','subject'=>'Envoi numéro changé','channel'=>'accueil']);
$rc=(int)$db("SELECT customer_id FROM requests WHERE subject='Envoi numéro changé'")->fetchColumn();
ok($rc>0 && $rc!==$qc,'numéro modifié avant l’envoi : la demande ne part pas sur la fiche reconnue précédemment');
$ra->page('r=request_new'); $ra->req('r=request_new',['action'=>'create','customer_id'=>$qc,'phone'=>'93 12 12 12','customer'=>'Issa Demande Test','subject'=>'Même numéro reformaté','channel'=>'accueil']);
ok((int)$db("SELECT customer_id FROM requests WHERE subject='Même numéro reformaté'")->fetchColumn()===$qc,'même numéro autrement écrit : fiche reconnue conservée');
ok(preg_match('/Nouvelle <span class="rq-n">\d+<span class="sr-only"> demandes?<\/span><\/span>/u',$ra->page('r=requests')),'colonnes : total lisible aussi par lecteur d’écran');
