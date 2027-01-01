<?php
/* Identité centrale et unicité des téléphones (migration 014). Inclus par tests/authz_test.php après pwreset_cases.php. */
require_once __DIR__.'/../app/phones.php';   // fonctions pures phone_normalize / phone_display (aucun accès base au chargement)
$lk=function(string $who,string $ctx,string $phone) use(&$as){ $as[$who]->req('r=person_lookup&context='.$ctx.'&phone='.rawurlencode($phone)); return json_decode($as[$who]->body,true); };
$person=fn(string $n)=>$db('SELECT person_id FROM person_phones WHERE normalized=?',[$n])->fetchColumn();
$cust=fn(string $name)=>$db('SELECT * FROM customers WHERE name=? ORDER BY id DESC LIMIT 1',[$name])->fetch();
$count=fn(string $t)=>(int)$db("SELECT COUNT(*) FROM $t")->fetchColumn();

echo "Téléphones : normalisation\n";
$same=['+227 90 12 34 56','0022790123456','90123456','90 12 34 56','227 90 12 34 56','+227-90-12-34-56','Tél : 90 12 34 56'];
ok(count(array_unique(array_map('phone_normalize',$same)))===1 && phone_normalize('90123456')==='+22790123456','formats nigériens équivalents → +22790123456');
ok(phone_normalize('+33 6 12 34 56 78')==='+33612345678' && phone_normalize('0033612345678')==='+33612345678' && phone_normalize('+1 202 555 0123')==='+12025550123','numéros étrangers : indicatif conservé');
ok(array_filter(array_map('phone_normalize',['1234','90 12 / 96 11','90123456 ou 96112233','+227 01 23 45 67','+227 901 234 567','','abc','+0 123456789']))===[],'formats invalides refusés (jamais devinés)');
ok(phone_display('+22790123456')==='+227 90 12 34 56' && phone_display('+33612345678')==='+33612345678','affichage lisible');

echo "Téléphones : recherche (API)\n";
$anon=new Client($base); $anon->req('r=person_lookup&context=crm&phone=90123456'); ok($anon->loc==='login','recherche : connexion obligatoire');
$as['caisse']->req('r=person_lookup&context=user&phone=90123456'); ok($as['caisse']->code===403,'recherche : contexte réservé au droit correspondant');
$as['agent']->req('r=person_lookup&context=xyz&phone=90123456'); ok($as['agent']->code===400,'recherche : contexte inconnu refusé');
$d=$lk('agent','crm','90 12'); ok($d['success'] && $d['state']==='invalid' && !$d['exists'],'recherche : numéro invalide signalé');
$d=$lk('agent','crm','+227 90 11 22 33'); ok($d['success'] && $d['exists']===false && $d['person']===null && $d['state']==='free','numéro inexistant : exists=false, person=null');

echo "Téléphones : création et doublons clients\n";
$n0=$count('persons');
$P('agent','r=customers',['action'=>'create','name'=>'Awa Ibrahim','phone'=>'+227 90 11 22 33','email'=>'awa@client.ne','kind'=>'client','owner_id'=>0]);
$A=$cust('Awa Ibrahim'); $pA=(int)$person('+22790112233');
ok($A && (int)$A['person_id']===$pA && $pA>0 && $A['phone']==='+227 90 11 22 33' && $count('persons')===$n0+1,'client avec numéro inédit : personne centrale et numéro normalisé créés');
$nc=$count('customers');
$P('agent','r=customers',['action'=>'create','name'=>'Awa bis','phone'=>'0022790112233','kind'=>'prospect','owner_id'=>0]);
ok($count('customers')===$nc && $as['agent']->loc==="customer&id={$A['id']}",'doublon client/client (autre format) : fiche existante ouverte, aucune création');
$P('agent','r=requests',['action'=>'create','customer'=>'Awa ter','phone'=>'90112233','subject'=>'Banderole','channel'=>'telephone']);
ok($count('customers')===$nc && (int)$db('SELECT customer_id FROM requests ORDER BY id DESC LIMIT 1')->fetchColumn()===(int)$A['id'],'demande avec nouveau client : la fiche existante est réutilisée');
$d=$lk('agent','crm','90 11 22 33'); ok($d['exists'] && $d['person']['id']===$pA && $d['customer']['id']===(int)$A['id'] && $d['person']['full_name']==='Awa Ibrahim' && $d['person']['email']==='awa@client.ne','recherche automatique : identité et fiche retrouvées (e-mail pour la gestion CRM)');
$d=$lk('acc','reception','90112233'); ok($d['exists'] && !isset($d['person']['email']) && !isset($d['person']['address']) && !isset($d['account']),'accueil : seules les informations nécessaires (pas d’e-mail ni d’adresse)');

echo "Téléphones : même personne dans une autre agence\n";
$d=$lk('com2','crm','90112233'); ok($d['exists'] && $d['customer']===null && $d['person']['id']===$pA,'autre agence : personne connue, sans fiche dans l’agence');
$P('com2','r=customers',['action'=>'create','name'=>'Awa Ibrahim','phone'=>'90112233','kind'=>'client','owner_id'=>0]);
ok($count('customers')===$nc,'autre agence sans confirmation : enregistrement bloqué (pas de seconde personne)');
$P('com2','r=customers',['action'=>'create','name'=>'Awa Ibrahim','phone'=>'90112233','kind'=>'client','owner_id'=>0,'person_id'=>$pA]);
$A2=$db('SELECT * FROM customers WHERE person_id=? AND agency_id=2',[$pA])->fetch();
ok($A2 && $count('customers')===$nc+1 && (int)$db('SELECT COUNT(*) FROM persons WHERE id=?',[$pA])->fetchColumn()===1,'autre agence avec « Utiliser cette personne » : fiche de la même personne');
$P('com2','r=customers',['action'=>'create','name'=>'Awa Ibrahim','phone'=>'90112233','kind'=>'client','owner_id'=>0,'person_id'=>$pA]); ok($count('customers')===$nc+1,'une seule fiche par personne et par agence');

echo "Téléphones : utilisateurs\n";
$nu=$count('users');
$P('super','r=users',['action'=>'create','name'=>'Sans Tel','email'=>'sanstel@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1]); ok($count('users')===$nu,'utilisateur sans téléphone refusé (obligatoire)');
$P('super','r=users',['action'=>'create','name'=>'Employé Neuf','email'=>'emp@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1,'phone'=>'96 55 44 33']);
$E=$db("SELECT * FROM users WHERE email='emp@t.ne'")->fetch(); $pE=(int)$person('+22796554433');
ok($E && (int)$E['person_id']===$pE && $pE>0,'utilisateur avec numéro inédit : personne et numéro créés');
$P('super','r=users',['action'=>'create','name'=>'Copie','email'=>'copie@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1,'phone'=>'+22796554433','person_id'=>$pE]);
ok(!$db("SELECT 1 FROM users WHERE email='copie@t.ne'")->fetchColumn(),'doublon utilisateur/utilisateur refusé, même en forçant la personne');
$d=$lk('super','user','96554433'); ok($d['state']==='taken' && $d['account']['name']==='Employé Neuf','recherche (utilisateurs) : numéro déjà attribué à un compte');
$P('super','r=users',['action'=>'create','name'=>'Awa Ibrahim','email'=>'awa@bms.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1,'phone'=>'90112233']);
ok(!$db("SELECT 1 FROM users WHERE email='awa@bms.ne'")->fetchColumn(),'doublon utilisateur/client sans confirmation : refusé');
$P('super','r=users',['action'=>'create','name'=>'Awa Ibrahim','email'=>'awa@bms.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1,'phone'=>'90112233','person_id'=>$pA]);
ok((int)$db("SELECT person_id FROM users WHERE email='awa@bms.ne'")->fetchColumn()===$pA,'même personne, plusieurs rôles : compte rattaché à la personne cliente');
$P('acc','r=customers',['action'=>'create','name'=>'Faux Client','phone'=>'96554433','kind'=>'prospect']); ok(!$cust('Faux Client'),'doublon client/employé sans confirmation : refusé');
$d=$lk('acc','crm','96554433'); ok($d['exists'] && $d['person']['full_name']==='Employé Neuf' && !isset($d['account']) && !isset($d['person']['email']),'numéro d’un employé vu du CRM : nom seul, ni compte ni e-mail');
$as['super']->page("r=user&id={$E['id']}"); $as['super']->req('r=users',['action'=>'update','id'=>$E['id'],'name'=>'Employé Neuf','email'=>'emp@t.ne','role_id'=>$role('caissier'),'agency_id'=>1,'department_id'=>0,'phone'=>'']);
ok($person('+22796554433')==$pE,'modification d’un compte sans téléphone refusée');

echo "Téléphones : modification et historique\n";
$upd=['action'=>'update','id'=>$A['id'],'name'=>'Awa Ibrahim','phone'=>'+227 90 99 88 77','email'=>'awa@client.ne','company'=>'','address'=>'','notes'=>'','kind'=>'client','owner_id'=>0];
$P('agent',"r=customer&id={$A['id']}",$upd); ok($person('+22790112233')==$pA && !$person('+22790998877'),'changement de numéro sans motif refusé');
$P('agent',"r=customer&id={$A['id']}",$upd+['phone_reason'=>'Nouveau numéro de la cliente']);
$h=$db("SELECT * FROM person_phone_history WHERE person_id=? AND action='modification' ORDER BY id DESC LIMIT 1",[$pA])->fetch();
ok($person('+22790998877')==$pA && !$person('+22790112233') && $h && $h['old_normalized']==='+22790112233' && $h['new_normalized']==='+22790998877' && (int)$h['user_id']===$U['agent'] && $h['reason']==='Nouveau numéro de la cliente','numéro modifié : ancien conservé dans l’historique avec auteur, date et motif');
ok($db('SELECT phone FROM customers WHERE id=?',[$A2['id']])->fetchColumn()==='+227 90 99 88 77' && $cust('Awa Ibrahim')['phone']==='+227 90 99 88 77','toutes les fiches de la personne affichent le nouveau numéro');
ok($lk('agent','crm','90112233')['exists']===false,'ancien numéro libéré');
$P('agent',"r=customer&id={$A['id']}",['phone'=>'96554433','phone_reason'=>'test']+$upd); ok($person('+22796554433')==$pE && $person('+22790998877')==$pA,'modification vers le numéro d’une autre personne refusée');
ok(str_contains($as['agent']->page("r=customer&id={$A['id']}"),'Historique des numéros') && str_contains($as['agent']->body,'Même personne : 3 profils'),'fiche : historique des numéros et profils de la personne');

echo "Téléphones : numéros secondaires\n";
$P('agent',"r=customer&id={$A['id']}",['action'=>'phone_add','id'=>$A['id'],'phone'=>'+227 80 00 00 01','label'=>'whatsapp']);
ok((int)$db("SELECT is_primary FROM person_phones WHERE normalized='+22780000001' AND person_id=?",[$pA])->fetchColumn()===0,'numéro secondaire ajouté');
$d=$lk('acc','reception','80000001'); ok($d['exists'] && $d['person']['id']===$pA && $d['person']['secondary']===true,'recherche par numéro secondaire');
$P('agent',"r=customer&id={$A['id']}",['action'=>'phone_add','id'=>$A['id'],'phone'=>'96554433','label'=>'mobile']); ok($person('+22796554433')==$pE,'numéro secondaire déjà pris : refusé');
$P('acc','r=customers',['action'=>'create','name'=>'Pirate','phone'=>'80000001','kind'=>'prospect']); ok(!$cust('Pirate'),'un numéro secondaire bloque aussi les doublons');
$sid=(int)$db("SELECT id FROM person_phones WHERE normalized='+22780000001'")->fetchColumn();
$P('agent',"r=customer&id={$A['id']}",['action'=>'phone_remove','id'=>$A['id'],'phone_id'=>$sid,'reason'=>'Plus utilisé']);
ok(!$person('+22780000001') && (bool)$db("SELECT 1 FROM person_phone_history WHERE person_id=? AND action='retrait' AND old_normalized='+22780000001' AND reason='Plus utilisé'",[$pA])->fetchColumn(),'numéro secondaire retiré, conservé dans l’historique');

echo "Téléphones : accueil, caisse, préremplissage\n";
$as['acc']->page('r=reception'); $as['acc']->req('r=reception',['action'=>'visit','visitor_name'=>'Awa','phone'=>'90998877','customer_id'=>$A['id'],'person_id'=>$pA,'purpose'=>'Retrait','activity_id'=>0,'department_id'=>0]);
$v=$db('SELECT * FROM visits ORDER BY id DESC LIMIT 1')->fetch(); ok((int)$v['customer_id']===(int)$A['id'] && $v['visitor_name']==='Awa Ibrahim','accueil : visiteur identifié par son numéro, ticket rattaché à la fiche');
$as['acc']->page('r=reception'); $as['acc']->req('r=reception',['action'=>'visit','visitor_name'=>'Nouveau Visiteur','phone'=>'0022791234567','save_customer'=>'1','purpose'=>'Devis','activity_id'=>0,'department_id'=>0]);
$v=$db('SELECT * FROM visits ORDER BY id DESC LIMIT 1')->fetch(); ok($v['phone']==='+227 91 23 45 67' && $person('+22791234567') && (int)$v['customer_id']>0,'accueil : nouveau visiteur, numéro normalisé et fiche créée');
ok(str_contains($as['caisse']->page('r=pos&cq=00227+90998877'),'Awa Ibrahim'),'caisse : client retrouvé par numéro quel que soit le format');
$pages=['agent'=>['r=customer_new'=>'data-phone-lookup="crm"','r=request_new'=>'data-phone-lookup="request"','r=quote_new'=>'data-phone-lookup="quote"'],'acc'=>['r=reception_visit'=>'data-phone-lookup="reception"'],'caisse'=>['r=pos'=>'data-phone-lookup="pos"'],'super'=>['r=user_new'=>'data-phone-lookup="user"']];
$okp=true; foreach($pages as $w=>$l) foreach($l as $pg=>$needle){ $b=$as[$w]->page($pg); $okp=$okp && str_contains($b,$needle) && str_contains($b,'phone.js'); }
ok($okp && str_contains($as['agent']->page('r=customer_new'),'data-person-name') && str_contains($as['acc']->page('r=reception_visit'),'data-person-customer'),'formulaires : recherche et préremplissage branchés (clients, demandes, devis, accueil, caisse, utilisateurs)');

echo "Téléphones : concurrence et base de données\n";
$c1=new PDO($server.";dbname=$test",$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $c2=new PDO($server.";dbname=$test",$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$c1->beginTransaction(); $c2->beginTransaction();
$free2=!$c2->query("SELECT 1 FROM person_phones WHERE normalized='+22799000001'")->fetchColumn();   // la 2e transaction voit le numéro libre…
$c1->exec("INSERT INTO persons(full_name) VALUES('Course 1')"); $c1->exec("INSERT INTO person_phones(person_id,normalized,is_primary) VALUES(LAST_INSERT_ID(),'+22799000001',1)"); $c1->commit();
$c2->exec("INSERT INTO persons(full_name) VALUES('Course 2')"); $dup=false; try{ $c2->exec("INSERT INTO person_phones(person_id,normalized,is_primary) VALUES(LAST_INSERT_ID(),'+22799000001',1)"); } catch(PDOException $x){ $dup=$x->errorInfo[1]==1062; } $c2->rollBack();
ok($free2 && $dup && (int)$db("SELECT COUNT(*) FROM person_phones WHERE normalized='+22799000001'")->fetchColumn()===1,'deux créations simultanées : la contrainte UNIQUE refuse la seconde');
$mh=curl_multi_init(); $hs=[];
foreach(['agent','agent2'] as $i=>$w){ $as[$w]->page('r=customers'); preg_match('/name="csrf" value="(\w+)"/',$as[$w]->body,$m);
  $h=curl_init("$base/index.php?r=customers"); curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POSTFIELDS=>http_build_query(['csrf'=>$m[1],'action'=>'create','name'=>"Simultané $i",'phone'=>'+227 99 00 00 02','kind'=>'prospect','owner_id'=>0]),CURLOPT_COOKIEFILE=>$as[$w]->jarFile()]);
  curl_multi_add_handle($mh,$h); $hs[]=$h; }
do{ curl_multi_exec($mh,$running); curl_multi_select($mh); } while($running>0);
ok((int)$db("SELECT COUNT(*) FROM customers WHERE phone='+227 99 00 00 02'")->fetchColumn()===1 && (int)$db("SELECT COUNT(*) FROM person_phones WHERE normalized='+22799000002'")->fetchColumn()===1,'deux formulaires envoyés en même temps : une seule personne et une seule fiche');

echo "Téléphones : anti-énumération\n";
$db("UPDATE settings SET v='5' WHERE k='persons.lookup_per_minute'"); $codes=[];
$burst=(new Client($base))->login('agent2@t.ne',$pw); for($i=0;$i<7;$i++){ $burst->req('r=person_lookup&context=crm&phone=9000000'.$i); $codes[]=$burst->code; }
ok(in_array(429,$codes,true) && $codes[0]===200 && $audited('person.lookup_limited','crm%'),'recherches limitées par minute (429 et journal)');
$db("UPDATE settings SET v='30' WHERE k='persons.lookup_per_minute'");

echo "Téléphones : doublons hérités\n";
$db("INSERT INTO persons(full_name) VALUES('Héritée')"); $hp=(int)$db('SELECT MAX(id) FROM persons')->fetchColumn();
$db("INSERT INTO customers(agency_id,person_id,name,phone) VALUES(1,?,'Fiche héritée','96 55 44 33'),(1,NULL,'Fiche invalide','90 00 / 96')",[$hp]);
$hid=(int)$db("SELECT id FROM customers WHERE name='Fiche héritée'")->fetchColumn();
$as['acc']->req('r=phone_conflicts'); ok($as['acc']->code===403,'écran des doublons réservé à la gestion CRM');
$pc=$as['agent']->page('r=phone_conflicts'); ok(str_contains($pc,'Fiche héritée') && str_contains($pc,'Déjà enregistré') && str_contains($pc,'Format invalide') && str_contains($as['agent']->page('r=customers'),'r=phone_conflicts'),'conflits listés (doublon, format invalide), signalés sur la liste des clients');
$P('agent','r=phone_conflicts',['action'=>'link','id'=>$hid]);
ok((int)$db('SELECT person_id FROM customers WHERE id=?',[$hid])->fetchColumn()===$pE && $db('SELECT status FROM persons WHERE id=?',[$hp])->fetchColumn()==='archived' && $audited('person.link',"client #$hid%"),'résolution manuelle : fiche rattachée à la personne existante (aucune suppression)');

echo "Téléphones : nom jamais remplacé par le numéro\n";
$s1=$as['agent']->page('r=customer_new&s='.rawurlencode('91 77 66 55'));
ok(preg_match('/name="phone"[^>]*value="91 77 66 55"/',$s1) && preg_match('/name="name"[^>]*value=""/',$s1),'recherche par numéro : le numéro préremplit Téléphone, pas Nom');
$s2=$as['agent']->page('r=customer_new&s=Moussa'); ok(preg_match('/name="name"[^>]*value="Moussa"/',$s2),'recherche par nom : préremplit Nom');
$nc=$count('customers'); $P('agent','r=customers',['action'=>'create','name'=>'91 77 66 55','phone'=>'91776655','kind'=>'prospect','owner_id'=>0]);
ok($count('customers')===$nc,'création refusée si le nom n’est qu’un numéro');
$P('super','r=users',['action'=>'create','name'=>'90 00 00 01','email'=>'numnom@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1,'phone'=>'+22791000901']);
ok(!$db("SELECT id FROM users WHERE email='numnom@t.ne'")->fetchColumn(),'compte refusé si le nom n’est qu’un numéro');
$db("INSERT INTO persons(full_name) VALUES('91 55 44 22')"); $bp=(int)$db('SELECT MAX(id) FROM persons')->fetchColumn();
$db("INSERT INTO person_phones(person_id,normalized,raw,is_primary) VALUES(?,'+22791554422','91 55 44 22',1)",[$bp]);
$db("INSERT INTO customers(agency_id,person_id,name,phone) VALUES(1,?,'91 55 44 22','+227 91 55 44 22')",[$bp]); $bc=(int)$db('SELECT MAX(id) FROM customers')->fetchColumn();
$fresh=(new Client($base))->login('agent2@t.ne',$pw); $fresh->req('r=person_lookup&context=crm&phone=91554422'); $d=json_decode($fresh->body,true); ok($d['exists'] && $d['person']['full_name']==='' && $d['name_missing']===true,'recherche : un « nom » numérique n’est jamais renvoyé pour le remplissage');
$P('agent','r=customers',['action'=>'create','name'=>'Halima Souley','phone'=>'91554422','kind'=>'prospect','owner_id'=>0]);
ok($db('SELECT name FROM customers WHERE id=?',[$bc])->fetchColumn()==='Halima Souley' && $db('SELECT full_name FROM persons WHERE id=?',[$bp])->fetchColumn()==='Halima Souley' && $audited('customer.name_fixed',"#$bc%"),'fiche au nom numérique complétée par le vrai nom (tracé), sans doublon');
$P('agent','r=customers',['action'=>'create','name'=>'Autre Nom','phone'=>'91554422','kind'=>'prospect','owner_id'=>0]);
ok($db('SELECT name FROM customers WHERE id=?',[$bc])->fetchColumn()==='Halima Souley','un vrai nom existant n’est jamais écrasé');
