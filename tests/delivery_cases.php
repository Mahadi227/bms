<?php
/* Bon de livraison (018) : bons partiels, reste à livrer, workflow, commande livrée, impression, droits. Inclus par tests/authz_test.php. */
echo "Bon de livraison : partiels, workflow, impression\n";
$svc=(int)$db('SELECT id FROM services ORDER BY id LIMIT 1')->fetchColumn();
$db("INSERT INTO customers(agency_id,name,phone) VALUES(1,'Hôtel Ténéré','+22790001777')"); $hc=(int)$pdo->lastInsertId();
$db("INSERT INTO quotes(agency_id,customer_id,user_id,status,total,number) VALUES(1,?,?,'Commande confirmée',120000,'DV-BL-0001')",[$hc,$U['super']]); $hq=(int)$pdo->lastInsertId();
$db("INSERT INTO quote_items(quote_id,service_id,label,qty,unit_price) VALUES(?,?,'Kakémono 80x200',10,10000),(?,?,'Pose sur site',2,10000)",[$hq,$svc,$hq,$svc]);
[$l1,$l2]=$db('SELECT id FROM quote_items WHERE quote_id=? ORDER BY id',[$hq])->fetchAll(PDO::FETCH_COLUMN);
$dl=fn()=>$db('SELECT * FROM deliveries ORDER BY id DESC LIMIT 1')->fetch();
$nb=fn()=>(int)$db('SELECT COUNT(*) FROM deliveries WHERE quote_id=?',[$hq])->fetchColumn();
$fin0=(int)$db('SELECT (SELECT COUNT(*) FROM invoices)+(SELECT COUNT(*) FROM payments)')->fetchColumn();
$head=['mode'=>'livraison','beneficiary_category'=>'Institution','planned_date'=>date('Y-m-d'),'address'=>'Route de Tillabéri','driver'=>'','observations'=>''];

ok($as['acc']->req('r=delivery_notes')->code===200 && $as['acc']->req("r=delivery_new&quote=$hq")->code===403,'accueil : consultation des bons, création refusée');
ok($as['op1']->req('r=delivery_notes')->code===403,'opérateur : bons de livraison refusés');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'11',$l2=>'0']]+$head); ok($nb()===0,'quantité prévue supérieure au commandé refusée');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'6',$l2=>'2']]+$head); $b1=$dl();
ok($b1 && $b1['status']==='Brouillon' && preg_match('/^BL-\d{4}-\d{6}$/',$b1['number']) && $b1['beneficiary_category']==='Institution' && (int)$b1['agency_id']===1 && $as['racc']->loc==="delivery&id={$b1['id']}" && $audited('delivery.create',$b1['number'].'%'),'bon de livraison numéroté, brouillon, rattaché à la commande');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'5',$l2=>'0']]+$head); ok($nb()===1,'double livraison évitée : reste à livrer dépassé');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'4',$l2=>'0']]+$head); $b2=$dl(); ok($nb()===2 && (int)$db('SELECT qty_planned FROM delivery_items WHERE delivery_id=?',[$b2['id']])->fetchColumn()===4,'second bon partiel sur le reste');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'1',$l2=>'0']]+$head); ok($nb()===2,'commande entièrement prévue : plus de bon possible');

$D=fn(int $id,array $x)=>$P('racc',"r=delivery&id=$id",['id'=>$id]+$x); $dst=fn(int $id)=>$db('SELECT * FROM deliveries WHERE id=?',[$id])->fetch();
$D((int)$b1['id'],['action'=>'deliver','receiver'=>'M. Ali']); ok($dst((int)$b1['id'])['status']==='Brouillon','remise impossible avant validation');
$P('acc',"r=delivery&id={$b1['id']}",['id'=>$b1['id'],'action'=>'validate']); ok($as['acc']->code===403,'accueil : validation refusée');
$D((int)$b1['id'],['action'=>'validate']); ok($dst((int)$b1['id'])['status']==='Validé' && (int)$dst((int)$b1['id'])['validated_by']===$U['racc'],'bon validé');
$D((int)$b1['id'],['action'=>'ship','driver'=>'']); ok($dst((int)$b1['id'])['status']==='Validé','départ en livraison sans livreur refusé');
$D((int)$b1['id'],['action'=>'ship','driver'=>'Ibrahim']); ok($dst((int)$b1['id'])['status']==='En cours' && $dst((int)$b1['id'])['driver']==='Ibrahim','livraison en cours, livreur enregistré');
$it=$db('SELECT quote_item_id,id FROM delivery_items WHERE delivery_id=?',[$b1['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$D((int)$b1['id'],['action'=>'deliver','receiver'=>'','delivered'=>[$it[$l1]=>'5',$it[$l2]=>'2']]); ok($dst((int)$b1['id'])['status']==='En cours','réceptionnaire obligatoire');
$D((int)$b1['id'],['action'=>'deliver','receiver'=>'M. Ali','delivered'=>[$it[$l1]=>'7',$it[$l2]=>'2']]); ok($dst((int)$b1['id'])['status']==='En cours','livré au-delà du prévu refusé');
$D((int)$b1['id'],['action'=>'deliver','receiver'=>'M. Ali','reserves'=>'1 kakémono déchiré, repris','delivered'=>[$it[$l1]=>'5',$it[$l2]=>'2']]); $x=$dst((int)$b1['id']);
ok($x['status']==='Livré partiellement' && $x['receiver']==='M. Ali' && $x['reserves']==='1 kakémono déchiré, repris' && (int)$db('SELECT qty_delivered FROM delivery_items WHERE id=?',[$it[$l1]])->fetchColumn()===5
  && $db('SELECT status FROM quotes WHERE id=?',[$hq])->fetchColumn()==='Commande confirmée','livraison partielle : quantités réelles, réserves, commande non soldée');
$D((int)$b1['id'],['action'=>'deliver','receiver'=>'M. Ali']); ok((int)$db("SELECT COUNT(*) FROM audit_log WHERE action='delivery.status' AND details LIKE ?",[$b1['number'].' : En cours → Livré%'])->fetchColumn()===1,'remise non rejouable');
$D((int)$b2['id'],['action'=>'cancel','reason'=>'']); ok($dst((int)$b2['id'])['status']==='Brouillon','annulation sans motif refusée');
$D((int)$b2['id'],['action'=>'cancel','reason'=>'Regroupé avec le reliquat']); ok($dst((int)$b2['id'])['status']==='Annulé','bon annulé avant remise');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'6',$l2=>'0']]+$head); ok($nb()===2,'reliquat : 5 restants seulement (1 non livré + 4 libérés)');
$P('racc',"r=delivery_new&quote=$hq",['quote_id'=>$hq,'qty'=>[$l1=>'5',$l2=>'0'],'mode'=>'retrait']+$head); $b3=$dl(); ok($nb()===3 && $b3['mode']==='retrait','bon du reliquat (retrait)');
$D((int)$b3['id'],['action'=>'validate']); $D((int)$b3['id'],['action'=>'deliver','receiver'=>'Mme Zara']);
$q=$db('SELECT status,delivered_to FROM quotes WHERE id=?',[$hq])->fetch();
ok($dst((int)$b3['id'])['status']==='Livré' && $q['status']==='Livrée' && $q['delivered_to']==='Mme Zara' && $audited('quote.status',"#$hq % → Livrée (livraison)"),'tout est livré : commande « Livrée »');
ok((int)$db('SELECT (SELECT COUNT(*) FROM invoices)+(SELECT COUNT(*) FROM payments)')->fetchColumn()===$fin0,'aucune facture ni encaissement créé par la livraison');
$P('acc',"r=delivery&id={$b1['id']}",['id'=>$b1['id'],'action'=>'confirm']); ok($as['acc']->code===403,'accueil : confirmation refusée');
$D((int)$b1['id'],['action'=>'close']); ok($dst((int)$b1['id'])['status']==='Livré partiellement','clôture impossible avant confirmation');
$D((int)$b1['id'],['action'=>'confirm']); $D((int)$b1['id'],['action'=>'close']); $x=$dst((int)$b1['id']);
ok($x['status']==='Clôturé' && (int)$x['confirmed_by']===$U['racc'] && (int)$x['closed_by']===$U['racc'],'réception confirmée puis bon clôturé');
ok(!str_contains($as['racc']->page('r=delivery_notes'),"delivery&amp;id={$b1['id']}\"") && str_contains($as['racc']->page('r=delivery_notes&status=archives'),"delivery&amp;id={$b1['id']}\""),'bon clôturé : dans les archives');
$h=$as['acc']->page("r=delivery_note&id={$b1['id']}");
ok($as['acc']->code===200 && str_contains($h,'BON DE LIVRAISON') && str_contains($h,$b1['number']) && str_contains($h,'DV-BL-0001') && str_contains($h,'Ibrahim') && str_contains($h,'1 kakémono déchiré') && str_contains($h,'Clôturé') && $audited('delivery.print',$b1['number']),'bon imprimable : références, livreur, réserves, statut ; impression tracée');
ok($as['op1']->req("r=delivery_note&id={$b1['id']}")->code===403 && $as['racc']->req('r=delivery_note&id=999999')->code===404,'impression : refusée sans droit, introuvable sinon');
$h=$as['racc']->page("r=delivery&id={$b1['id']}"); ok(str_contains($h,'Validé → En cours') && str_contains($h,'Confirmé → Clôturé'),'historique du bon');
$o=(int)$db("SELECT id FROM quotes WHERE number IS NOT NULL AND delivered_at IS NOT NULL AND id<>? ORDER BY id LIMIT 1",[$hq])->fetchColumn();
ok($o && (bool)$db("SELECT 1 FROM deliveries WHERE quote_id=? AND status='Livré'",[$o])->fetchColumn(),'remise depuis la commande : bon de livraison « Livré » créé');
