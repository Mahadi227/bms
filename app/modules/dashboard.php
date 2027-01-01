<?php
$me=user();
if($r==='audit'){
  need('audit.view');
  $w=['1=1']; $p=[];
  if($me['role']!=='super_admin'){ $w[]='u.agency_id=?'; $p[]=$me['agency_id']; }
  if((int)get('user')){ $w[]='l.user_id=?'; $p[]=(int)get('user'); }
  if(get('action')!==''){ $w[]='l.action LIKE ?'; $p[]=addcslashes(get('action'),'%_').'%'; }
  if(get('q')!==''){ $w[]='(l.details LIKE ? OR l.ip LIKE ?)'; $p[]='%'.addcslashes(get('q'),'%_').'%'; $p[]=end($p); }
  if(preg_match('/^\d{4}-\d{2}-\d{2}$/',get('from'))){ $w[]='l.created_at>=?'; $p[]=get('from'); }
  if(preg_match('/^\d{4}-\d{2}-\d{2}$/',get('to'))){ $w[]='l.created_at<?+INTERVAL 1 DAY'; $p[]=get('to'); }
  $from='FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE '.implode(' AND ',$w);
  $total=(int)q("SELECT COUNT(*) $from",$p)->fetchColumn(); $per=50; $page=max(1,min((int)get('page'),(int)ceil($total/$per)));
  view('audit',['rows'=>q("SELECT l.*,u.name $from ORDER BY l.id DESC LIMIT $per OFFSET ".(($page-1)*$per),$p)->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/$per)),
   'users'=>q('SELECT id,name FROM users'.($me['role']!=='super_admin'?' WHERE agency_id='.(int)$me['agency_id']:'').' ORDER BY name')->fetchAll(),
   'actions'=>q('SELECT DISTINCT action FROM audit_log ORDER BY action')->fetchAll(PDO::FETCH_COLUMN)]);
} else {
  // Page d'accueil selon l'espace principal de l'utilisateur
  foreach(['direction.dashboard'=>'direction','commercial.dashboard'=>'commercial','reception.supervise'=>'reception','requests.handle'=>'my_sales','production.manage'=>'productions','production.work'=>'operator'] as $perm=>$route) if(get('home')!=='1' && can($perm) && ($route!=='operator'||has_operator())) go($route);   // espace opérateur : migration 009
  /* Accueil personnel : actions rapides, travail à traiter, indicateurs (chaque bloc n'apparaît qu'avec la permission correspondante, calculs sur opérations validées). */
  $money=see_amounts(); $quotesOk=module_on('quotes')&&(can('quotes.manage')||can('quotes.view_all')||can('tracking.view'));
  $prodOn=module_on('production')&&has_production(); $uid=uid(); $ag=scope_all()?0:(int)$me['agency_id'];
  [$w,$p]=in_scope(); [$wq,$pq]=quote_scope(); $agw=fn($c)=>$ag?" AND $c=$ag":'';
  $n=fn(string $sql,array $p=[])=>(int)q($sql,$p)->fetchColumn();
  $todo=[];   // [libellé, nombre, lien, alerte]
  $add=function(bool $ok,string $label,callable $count,string $link,bool $warn=false) use(&$todo){ if($ok && ($c=$count())>0) $todo[]=[$label,$c,$link,$warn]; };
  $add(module_on('reception')&&can('reception.queue'),'Visiteurs en attente à l’accueil',fn()=>$n("SELECT COUNT(*) FROM visits WHERE day=CURDATE() AND status='En attente'".$agw('agency_id')),'reception');
  $add(module_on('crm')&&can('requests.assign'),'Demandes à affecter',fn()=>$n("SELECT COUNT(*) FROM requests WHERE status='Nouvelle' AND assigned_to IS NULL".$agw('agency_id')),'requests');
  $add(module_on('crm')&&can('requests.handle'),'Mes demandes en cours',fn()=>$n("SELECT COUNT(*) FROM requests WHERE assigned_to=? AND status IN('".implode("','",REQ_OPEN)."')",[$uid]),'my_sales');
  $add($quotesOk&&can('quotes.approve'),'Devis soumis à valider',fn()=>$n("SELECT COUNT(*) FROM quotes q WHERE q.status='Brouillon' AND q.submitted_at IS NOT NULL AND q.approved_at IS NULL$wq",$pq),'quotes',true);
  $add($quotesOk&&can('orders.deliver'),'Commandes prêtes à remettre',fn()=>$n("SELECT COUNT(*) FROM quotes q WHERE q.status='Prête'$wq",$pq),'deliveries');
  $add(module_on('pos')&&has_finance()&&(can('cash.expense_approve')||can('cash_exit.validate')),'Sorties de caisse à approuver',fn()=>has_cash_exit()
    ?$n("SELECT COUNT(*) FROM cash_movements m LEFT JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.status='Demandée' AND (s.id IS NULL OR s.status='Ouverte') AND COALESCE(s.user_id,0)<>? AND m.user_id<>?".$agw('m.agency_id'),[$uid,$uid])
    :$n("SELECT COUNT(*) FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.status='Demandée' AND s.status='Ouverte' AND s.user_id<>? AND m.user_id<>?".$agw('s.agency_id'),[$uid,$uid]),has_cash_exit()?'cash_vouchers':'cash',true);
  $add(module_on('pos')&&has_finance()&&can('cash.session'),'Sorties à décaisser',fn()=>has_cash_exit()
    ?$n("SELECT COUNT(*) FROM cash_movements m LEFT JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.kind='depense' AND (m.status='Approuvée'".(cash_self_limit()?" OR (m.status='Demandée' AND m.amount+".cash_family_paid_sql('m')."<".cash_self_limit().")":'').") AND ((s.status='Ouverte' AND s.user_id=?) OR (m.cash_session_id IS NULL AND m.agency_id=?))",[$uid,(int)$me['agency_id']])
    :$n("SELECT COUNT(*) FROM cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id WHERE m.kind='depense' AND m.status='Approuvée' AND s.status='Ouverte' AND s.user_id=?",[$uid]),has_cash_exit()?'cash_vouchers':'register');
  $rfOn=module_on('pos')&&has_finance()&&has_refunds()&&refunds_on();   // remboursements (021), seulement s'ils sont activés
  $add($rfOn&&can('refund.approve'),'Remboursements à valider',fn()=>$n("SELECT COUNT(*) FROM refunds WHERE status='Demandé' AND requested_by<>?".$agw('agency_id'),[$uid]),'refunds&status=Demandé',true);
  $add($rfOn&&can('refund.disburse'),'Remboursements validés à verser',fn()=>$n("SELECT COUNT(*) FROM refunds WHERE status='Approuvé' AND requested_by<>? AND decided_by<>?".$agw('agency_id'),[$uid,$uid]),'refunds&status=Approuvé');
  $add(module_on('pos')&&has_finance()&&has_fin_agent()&&can('fin_agent.space'),'Mes dépenses en brouillon à soumettre',fn()=>$n("SELECT COUNT(*) FROM cash_movements WHERE kind='depense' AND status='Brouillon' AND user_id=?",[$uid]),'fin_agent&status=Brouillon');
  $add(module_on('pos')&&has_finance()&&has_fin_agent()&&can('fin_agent.space'),'Mes dépenses refusées',fn()=>$n("SELECT COUNT(*) FROM cash_movements WHERE kind='depense' AND status='Refusée' AND user_id=? AND decided_at>=NOW()-INTERVAL 30 DAY",[$uid]),'fin_agent&status=Refusée',true);
  $hrOn=has_hr()&&can('hr.validate');   // RH (023) : validations du responsable, jamais ses propres préparations
  $add($hrOn,'Congés à valider',fn()=>$n("SELECT COUNT(*) FROM hr_leaves l JOIN employees e ON e.id=l.employee_id WHERE l.status='Demandée' AND l.recorded_by<>? AND COALESCE(e.user_id,0)<>?".$agw('e.agency_id'),[$uid,$uid]),'leaves&status=Demandée',true);
  $add($hrOn,'Corrections de pointage à valider',fn()=>$n("SELECT COUNT(*) FROM att_corrections c JOIN employees e ON e.id=c.employee_id WHERE c.status='Préparée' AND c.prepared_by<>? AND COALESCE(e.user_id,0)<>?".$agw('e.agency_id'),[$uid,$uid]),'att_corrections&status=Préparée',true);
  $add($hrOn,'Feuilles de présence à valider',fn()=>$n("SELECT COUNT(*) FROM att_sheets WHERE status='Préparée' AND prepared_by<>?".$agw('agency_id'),[$uid]),'hr_sheets');
  $stk2=$prodOn&&has_stock_v2();   // espace stock (020) : corrections et réceptions en attente
  $add($stk2&&can('stock.adjust_approve'),'Ajustements de stock à approuver',fn()=>$n("SELECT COUNT(*) FROM stock_adjustments WHERE status='Proposé' AND proposed_by<>?",[$uid]),'stock_adjustments',true);
  $add($stk2&&can('stock.adjust_approve'),'Inventaires à valider',fn()=>$n("SELECT COUNT(*) FROM inventories WHERE status='Soumis' AND created_by<>? AND COALESCE(submitted_by,0)<>?",[$uid,$uid]),'inventories',true);
  $add($stk2&&can('stock.receive'),'Réceptions de stock à valider',fn()=>$n("SELECT COUNT(*) FROM stock_receipts WHERE status='Brouillon'"),'stock_receipts');
  $add($stk2&&(can('stock.manage')||can('stock.receive')),'Articles en rupture ou sous le seuil',fn()=>count(stock_alerts(500)),'materials&state=alerte',true);
  $add($prodOn&&can('production.manage'),'Commandes à planifier en production',fn()=>$n("SELECT COUNT(*) FROM quotes q WHERE q.status IN('".implode("','",ORDER_PLANNABLE)."') AND NOT EXISTS(SELECT 1 FROM productions p WHERE p.quote_id=q.id AND p.status<>'Annulée')".$agw('q.agency_id')),'productions');
  $add($prodOn&&(can('production.manage')||can('production.view')),'Bons de production en retard',fn()=>$n('SELECT COUNT(*) FROM productions p WHERE '.prod_late_sql().$agw('p.agency_id')),'productions&late=1',true);
  $add($prodOn&&can('production.quality'),'Bons en contrôle qualité',fn()=>$n("SELECT COUNT(*) FROM productions p WHERE p.status='Contrôle qualité'".$agw('p.agency_id')),'productions&status=Contrôle+qualité');
  $add($prodOn&&has_operator()&&can('production.work'),'Mes tâches de production',fn()=>$n("SELECT COUNT(*) FROM production_steps s JOIN productions p ON p.id=s.production_id WHERE s.operator_id=? AND s.status<>'Terminée' AND p.status IN('".implode("','",PROD_RUNNING)."')",[$uid]),'operator');
  $add($prodOn&&can('stock.issue'),'Demandes de matières à servir',fn()=>$n("SELECT COUNT(*) FROM material_requests WHERE status='Demandée'"),'stock');
  $add($prodOn&&(can('stock.view')||can('stock.manage')),'Articles sous le seuil d’alerte',fn()=>$n('SELECT COUNT(*) FROM materials WHERE active=1 AND min_stock>0 AND stock<=min_stock'),'stock',true);
  /* Bons de production saisis à l'accueil (015) qui attendent encore leur commande confirmée. */
  $bpOn=$prodOn&&has_request_fiche()&&module_on('crm');
  if($bpOn && can('requests.create')){ [$rw,$rp]=request_scope('r'); $add(true,'Bons de production en attente de commande',fn()=>$n("SELECT COUNT(*) FROM requests r WHERE (r.tasks IS NOT NULL OR r.work_types IS NOT NULL) AND r.status IN('".implode("','",REQ_OPEN)."') AND NOT EXISTS(SELECT 1 FROM quotes q JOIN productions p ON p.quote_id=q.id WHERE q.request_id=r.id AND p.status<>'Annulée')$rw",$rp),'requests'); }
  $mk=$prodOn&&(can('machines.view')||can('machines.maintain'))?machine_kpis($ag?:null):[];
  if($mk){ if($mk['down']) $todo[]=['Machines en panne',$mk['down'],'machines&status=En+panne',true]; if($mk['due']) $todo[]=['Maintenances préventives à prévoir',$mk['due'],'machines&due=1',false]; }

  $kpi=[];   // [libellé, valeur, détail, lien]
  /* Vue globale des encaissements réservée au pilotage ; un caissier ou un agent ne voit que ses propres encaissements. */
  $global=can('direction.dashboard')||can('cash.supervise')||can('reports.view');
  if(($money||can('payments.record')) && has_finance()){
    [$pw,$pp]=$global?[$w,$p]:[' AND user_id=?',[$uid]]; $pre=$global?'Encaissé':'Mes encaissements';
    $kpi[]=["$pre aujourd’hui",fcfa($n("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Validé' AND created_at>=CURDATE()$pw",$pp)),'paiements validés',can('payments.view')||can('cash.supervise')||can('pos.use')?'transactions':null];
    $kpi[]=["$pre ce mois",fcfa($n("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Validé' AND created_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')$pw",$pp)),date('m/Y'),$global&&can('reports.view')?'reports':null];
  }
  if(can('pos.use') && has_finance() && ($sess=open_session())) $kpi[]=['Ma caisse',fcfa(session_totals((int)$sess['id'])['expected']),'espèces attendues · ouverte à '.substr($sess['opened_at'],11,5),'register'];
  if($quotesOk) $kpi[]=['Devis et commandes en cours',(string)$n("SELECT COUNT(*) FROM quotes q WHERE q.status NOT IN('Livrée','Terminée','Refusé','Annulé')$wq",$pq),'dossiers ouverts','quotes'];
  if($money && $global && ($rc=rep_receivables($ag))) $kpi[]=['Créances clients',fcfa($rc['due']),$rc['n'].' dossier(s) non soldé(s)',can('payments.record')?'dues':null];
  if($prodOn && (can('production.view')||can('production.manage'))) $kpi[]=['Production en cours',(string)$n("SELECT COUNT(*) FROM productions p WHERE p.status IN('".implode("','",PROD_RUNNING)."')".$agw('p.agency_id')),'bons planifiés ou en cours','productions'];

  $actions=array_values(array_filter([
    [$bpOn&&can('requests.create'),'Bon de production','bp_new','clip'],
    [module_on('pos')&&can('pos.use'),'Nouvelle vente','pos','cart'],[module_on('quotes')&&can('quotes.manage'),'Nouveau devis','quote_new','file'],
    [module_on('reception')&&can('reception.queue'),'Accueillir un visiteur','reception_visit','home'],[module_on('crm')&&can('crm.view'),'Clients et prospects','customers','users'],
    [module_on('pos')&&can('cash.session'),'Ma caisse','register','wallet'],[$prodOn&&can('production.manage'),'Planifier la production','productions','factory'],
    [$prodOn&&has_operator()&&can('production.work'),'Mes tâches','operator','wrench'],[$prodOn&&(can('stock.view')||can('stock.issue')),'Stocks','stock','package'],
    [$prodOn&&has_machines()&&can('machines.view'),'Machines','machines','cog'],[can('direction.dashboard'),'Direction générale','direction','bars'],
    [can('reports.view'),'Rapports','reports','pie'],[can('users.manage'),'Utilisateurs','users','user']],fn($x)=>$x[0]));

  /* Bons et documents : un bouton par type de bon, vers sa page dédiée (selon les permissions). */
  $bpView=$prodOn&&(can('production.view')||can('production.manage')||can('production.work'));
  $bons=array_values(array_filter([
    [$bpView||($bpOn&&can('requests.create')),'Bon de production',$bpView?'productions':'bp_new','clip',
      $bpView?$n("SELECT COUNT(*) FROM productions p WHERE p.status NOT IN('".implode("','",PROD_CLOSED)."')".$agw('p.agency_id')).' en cours':'Nouveau bon'],
    [$prodOn&&has_stock_requests()&&(can('stock_exit.view')||can('stock_exit.create')||can('stock_exit.validate')||can('stock_exit.execute')||can('stock.view')||can('stock.issue')),'Bon de sortie','stock_exits','package',
      $prodOn&&can('stock_exit.validate')?$n("SELECT COUNT(*) FROM material_requests m WHERE m.status='Demandée' AND m.production_id IS NULL".$agw('m.agency_id')).' à valider':($prodOn&&can('stock_exit.execute')?$n("SELECT COUNT(*) FROM material_requests m WHERE m.status IN('Validée','En préparation')".$agw('m.agency_id')).' à sortir':'Demandes et bons')],
    [module_on('quotes')&&has_deliveries()&&(can('delivery.view')||can('delivery.create')||can('delivery.validate')||can('delivery.confirm')),'Bon de livraison','delivery_notes','truck',
      $n("SELECT COUNT(*) FROM quotes q WHERE q.status='Prête'".$agw('q.agency_id')).' commande(s) prête(s)'],
    [module_on('pos')&&has_cash_exit()&&(can('cash.session')||can('cash.expense_approve')||can('cash.supervise')||can('cash_exit.view')||can('cash_exit.create')||can('cash_exit.validate')||can('cash_exit.disburse')),'Bon de sortie de caisse','cash_vouchers','wallet','Demandes et décaissements']],fn($x)=>$x[0]));

  /* Suivi des bons (production : écran complet ; accueil : consultation seule du bon imprimable). */
  $bpFull=can('production.view')||can('production.manage');
  $bps=$prodOn&&has_prod_fiche()&&($bpFull||($bpOn&&prod_readonly_access()))?q("SELECT p.id,p.number,p.status,p.due_date,p.tasks,p.work_types,c.name customer,c.phone FROM productions p JOIN quotes q ON q.id=p.quote_id JOIN customers c ON c.id=q.customer_id
     WHERE p.status NOT IN('".implode("','",PROD_CLOSED)."')".$agw('p.agency_id')." ORDER BY p.due_date IS NULL,p.due_date,p.id DESC LIMIT 6")->fetchAll():[];
  view('dashboard',['money'=>$money,'bps'=>$bps,'bpFull'=>$bpFull,'bpNew'=>$bpOn&&can('requests.create'),'phoneSearch'=>module_on('crm')&&can('crm.view'),'todo'=>$todo,'kpi'=>$kpi,'actions'=>array_slice($actions,0,9),'bons'=>$bons,
   'notifs'=>has_notifications()?q('SELECT * FROM notifications WHERE user_id=? ORDER BY read_at IS NULL DESC,id DESC LIMIT 6',[$uid])->fetchAll():[],
   'activity'=>!can_view_history()?[]:q('SELECT created_at,action,details FROM audit_log WHERE user_id=? AND action NOT LIKE \'access.%\' AND action NOT LIKE \'login.%\' ORDER BY id DESC LIMIT 6',[$uid])->fetchAll(),
   'recent'=>$quotesOk?q("SELECT q.*,c.name customer FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE 1=1$wq ORDER BY q.id DESC LIMIT 6",$pq)->fetchAll():[]]);
}
