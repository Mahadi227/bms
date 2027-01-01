<?php
/* Espace Agent commercial : route my_sales. Tout est limité au portefeuille de l'utilisateur connecté. */
need('requests.handle','quotes.manage');
$u=uid(); [$aw,$ap]=in_scope('agency_id'); $m1=date('Y-m-01');
$mineQ='(q.user_id=? OR q.assigned_to=?)';
$myQuotes=fn(array $st,string $extra='',array $p=[])=>q("SELECT q.*,c.name customer,(SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.quote_id=q.id AND p.status='Validé') paid FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE $mineQ AND q.status IN(".qmarks($st).")$extra ORDER BY q.id DESC",[$u,$u,...$st,...$p])->fetchAll();

/* Tâches de suivi : calculées à partir de l'état réel des dossiers (aucune saisie, toujours à jour) */
$tasks=[];
foreach(q("SELECT r.id,r.subject,r.status,c.name FROM requests r JOIN customers c ON c.id=r.customer_id WHERE r.assigned_to=? AND r.status IN('Affectée','En étude') AND NOT EXISTS(SELECT 1 FROM quotes q WHERE q.request_id=r.id) ORDER BY r.id",[$u])->fetchAll() as $x)
  $tasks[]=[$x['status']==='Affectée'?1:2,$x['status']==='Affectée'?'Démarrer l’étude du besoin':'Élaborer le devis',"Demande #{$x['id']} {$x['subject']} ({$x['name']})","request&id={$x['id']}"];
foreach($myQuotes(['Brouillon']) as $x){
  if(needs_approval($x) && !$x['approved_by']) $tasks[]=$x['submitted_at']?[4,'En attente de validation',qnum($x)." ({$x['customer']})","quote&id={$x['id']}"]:[1,'Soumettre au responsable',qnum($x)." ({$x['customer']}) : seuil ou remise dépassé","quote&id={$x['id']}"];
  else $tasks[]=[1,'Transmettre au client',qnum($x)." ({$x['customer']})","quote&id={$x['id']}"];
}
foreach($myQuotes(['Devis envoyé'],' AND COALESCE(q.sent_at,q.created_at)<NOW()-INTERVAL ? DAY',[STALE_DAYS]) as $x) $tasks[]=[2,'Relancer le client',qnum($x)." ({$x['customer']}) envoyé le ".substr((string)($x['sent_at']??$x['created_at']),0,10),"quote&id={$x['id']}"];
foreach($myQuotes(['Accepté']) as $x) $tasks[]=[1,'Convertir en commande',qnum($x)." ({$x['customer']})","quote&id={$x['id']}"];
foreach($myQuotes(['Prête']) as $x) $tasks[]=[2,'Prévenir le client : commande prête',qnum($x)." ({$x['customer']})","quote&id={$x['id']}"];
foreach(q("SELECT c.id,c.name FROM customers c WHERE c.kind='prospect' AND ".my_customers_sql()." AND COALESCE((SELECT MAX(i.created_at) FROM interactions i WHERE i.customer_id=c.id),c.created_at)<NOW()-INTERVAL 30 DAY ORDER BY c.name LIMIT 20",[$u,$u])->fetchAll() as $x)
  $tasks[]=[3,'Recontacter le prospect',$x['name'].' : aucun échange depuis 30 jours',"customer&id={$x['id']}"];
usort($tasks,fn($a,$b)=>$a[0]<=>$b[0]);

$cust=fn(string $kind)=>q("SELECT c.*,(SELECT MAX(i.created_at) FROM interactions i WHERE i.customer_id=c.id) last FROM customers c WHERE c.kind=? AND ".my_customers_sql()."$aw ORDER BY c.id DESC LIMIT 10",[$kind,$u,$u,...$ap])->fetchAll();
$count=fn(string $kind)=>(int)q("SELECT COUNT(*) FROM customers c WHERE c.kind=? AND ".my_customers_sql()."$aw",[$kind,$u,$u,...$ap])->fetchColumn();
$k=q("SELECT COUNT(*) n,COALESCE(SUM(q.status IN(".qmarks(q_accepted()).")),0) acc,COALESCE(SUM(q.status=?),0) ref,COALESCE(SUM(CASE WHEN q.status IN(".qmarks(q_accepted()).") THEN q.total END),0) val FROM quotes q WHERE $mineQ AND q.created_at>=?",[...q_accepted(),Q_REFUSED,...q_accepted(),$u,$u,$m1])->fetch();
view('my_sales',['tasks'=>$tasks,'k'=>$k,'prospects'=>$cust('prospect'),'clients'=>$cust('client'),'nProspects'=>$count('prospect'),'nClients'=>$count('client'),
  'quotes'=>$myQuotes(Q_PENDING),'orders'=>$myQuotes(['Accepté',...Q_ORDERS]),
  'requests'=>q('SELECT r.*,c.name customer FROM requests r JOIN customers c ON c.id=r.customer_id WHERE r.assigned_to=? AND r.status IN('.qmarks(REQ_OPEN).') ORDER BY r.id DESC',[$u,...REQ_OPEN])->fetchAll()]);
