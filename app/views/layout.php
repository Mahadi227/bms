<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BMS Gestion</title><link rel="stylesheet" href="<?=e(asset('app.css'))?>"></head><body class="<?=$me?'shell':''?>">
<?php if($me): $cur=$GLOBALS['r']??''; $alias=['reception_visit'=>'reception','customer_new'=>'customers','request_new'=>'requests','request_edit'=>'requests','bp_new'=>'requests','employees'=>'hr','employee'=>'hr','attendance'=>'hr','att_corrections'=>'hr','leaves'=>'hr','hr_sheets'=>'hr','hr_reports'=>'hr','quote'=>'quotes','quote_new'=>'quotes','quote_edit'=>'quotes','quote_pdf'=>'quotes','quote_print'=>'quotes','user'=>'users','user_new'=>'users','user_delete'=>'users','customer'=>'customers','phone_conflicts'=>'customers','request'=>'requests','ticket'=>'reception','receipt'=>(has_receipts()&&(can_collect()||can('payments.view')||can('cash.supervise')||can('finance.view'))?'receipts':'transactions'),'invoice'=>'transactions','production'=>'productions','production_new'=>'productions','stock_exit'=>'stock','stock_exits'=>'stock','finance_revenue'=>'finance','finance_flows'=>'finance','finance_receivables'=>'finance','finance_expenses'=>'finance','finance_reports'=>'finance','finance_controls'=>'finance','finance_settings'=>'finance','refund'=>'refunds','stock_request'=>'stock','materials'=>'stock','material'=>'stock','stock_moves'=>'stock','stock_receipts'=>'stock','stock_receipt'=>'stock','stock_adjustments'=>'stock','inventories'=>'stock','inventory'=>'stock','stock_reports'=>'stock','stock_settings'=>'stock','delivery_notes'=>'deliveries','delivery_note'=>'deliveries','delivery'=>'deliveries','delivery_new'=>'deliveries','cash_voucher'=>'cash_vouchers','cash_exit'=>'cash_vouchers','machine'=>'machines','machine_sheet'=>'machines'];
$groups=[
 ''=>['dashboard'=>['Tableau de bord',1],'my_sales'=>['Mon espace commercial',can('requests.handle')],'reception'=>['Accueil',can('reception.queue')||can('reception.supervise')],
   'customers'=>['Clients et prospects',can('crm.view')],'requests'=>['Demandes',can('requests.create')||can('requests.handle')||can('requests.view_all')],
   'quotes'=>['Devis et commandes',module_on('quotes')&&(can('quotes.manage')||can('quotes.view_all')||can('tracking.view')||can('payments.view'))],'deliveries'=>['Retraits et livraisons',can('orders.deliver')],
   'history'=>['Mon historique',can_view_history()]],
 'Caisse'=>['fin_agent'=>['Mon espace financier',module_on('pos')&&can('fin_agent.space')&&has_fin_agent()],'pos'=>['Vente (POS)',can('pos.use')],'register'=>['Ma caisse',can('cash.session')||can('cash.expense_approve')||can('payments.collect_limited')],'receipt_new'=>['Nouvel encaissement',has_receipts()&&can_collect()],'receipts'=>['Reçus',has_receipts()&&(can_collect()||can('payments.view')||can('cash.supervise')||can('finance.view'))],'dues'=>['Soldes à encaisser',can_collect()],'refunds'=>['Remboursements',module_on('pos')&&has_refunds()&&(can('refund.request')||can('refund.approve')||can('refund.disburse'))],'cash_vouchers'=>['Bons de sortie de caisse',can('cash.session')||can('cash.expense_approve')||can('cash.supervise')],'transactions'=>['Transactions',can('pos.use')||can('cash.supervise')||can('payments.view')]],
  'Production'=>['dept'=>['Mon département',module_on('production')&&has_operator()&&can('dept.supervise')],'operator'=>['Mon espace opérateur',module_on('production')&&has_operator()&&can('production.work')&&!can('production.manage')],'productions'=>['Production',module_on('production')&&(can('production.view')||can('production.manage')||can('production.work'))],'machines'=>['Machines',module_on('production')&&has_machines()&&(can('machines.view')||can('machines.manage')||can('machines.maintain'))],'stock'=>['Stocks',module_on('production')&&(can('stock.view')||can('stock.manage')||can('stock.issue')||can('stock.request')||can('stock.receive')||can('stock.adjust')||can('stock.adjust_approve'))]],
 'Ressources humaines'=>['hr'=>['Espace RH',has_hr()&&can('hr.view')],'att_import'=>['Import des pointages',has_hr()&&can('attendance.import')&&!can('hr.view')],'hr_settings'=>['Horaires et paramètres RH',has_hr()&&can('hr.settings')&&!can('hr.view')]],
 'Pilotage'=>['direction'=>['Direction générale',can('direction.dashboard')],'finance'=>['Espace financier',module_on('pos')&&can('finance.view')],'commercial'=>['Pilotage commercial',can('commercial.dashboard')],'reports'=>['Rapports',can('reports.view')],'cash'=>['Supervision caisses',can('cash.supervise')],'reception_report'=>['Rapport d’accueil',can('reception.supervise')]],
 'Gestion'=>['users'=>['Utilisateurs',can('users.manage')],'agencies'=>['Agences',can('agencies.manage')],'services'=>['Services et prix',can('services.manage')],'audit'=>['Journal',can('audit.view')]],
 'Administration'=>['admin'=>['Vue d’ensemble',can('admin.dashboard')],'roles'=>['Rôles et permissions',can('roles.manage')],'departments'=>['Départements',can('departments.manage')],'settings'=>['Paramètres',can('settings.manage')||can('modules.manage')||can('security.manage')],'sessions'=>['Sessions',can('security.manage')],'devices'=>['Terminaux de pointage',can('devices.manage')],'system'=>['Système',can('system.view')]]];
$I=['grid'=>'<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
 'briefcase'=>'<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
 'home'=>'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
 'users'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
 'clipboard'=>'<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M9 12h6M9 16h4"/>',
 'file'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
 'truck'=>'<path d="M10 17h4V5H2v12h3M14 9h4l4 4v4h-2"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
 'tag'=>'<path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
 'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
 'building'=>'<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
 'list'=>'<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
 'clock'=>'<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
 'cart'=>'<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2 2h3l2.7 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
 'wallet'=>'<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
 'hourglass'=>'<path d="M5 22h14M5 2h14M17 22v-4.2a2 2 0 0 0-.6-1.4L12 12l-4.4 4.4a2 2 0 0 0-.6 1.4V22M7 2v4.2a2 2 0 0 0 .6 1.4L12 12l4.4-4.4a2 2 0 0 0 .6-1.4V2"/>',
 'swap'=>'<path d="m16 3 4 4-4 4M20 7H4M8 21l-4-4 4-4M4 17h16"/>',
 'wrench'=>'<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/>',
 'factory'=>'<path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><path d="M17 18h1M12 18h1M7 18h1"/>',
 'package'=>'<path d="M21 8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4a2 2 0 0 0 1-1.7z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
 'bars'=>'<path d="M3 3v18h18M18 17V9M13 17V5M8 17v-3"/>',
 'trend'=>'<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
 'pie'=>'<path d="M21.2 15.9A10 10 0 1 1 8 2.8"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
 'bank'=>'<path d="M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2l8 5H4z"/>',
 'report'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 18v-2M12 18v-5M16 18v-3"/>',
 'gauge'=>'<path d="m12 14 4-4"/><path d="M3.3 19a10 10 0 1 1 17.4 0"/>',
 'shield'=>'<path d="M20 13c0 5-3.5 7.5-7.7 9a1 1 0 0 1-.7 0C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.2-2.7a1.2 1.2 0 0 1 1.6 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
 'network'=>'<rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3M12 12V8"/>',
 'sliders'=>'<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
 'key'=>'<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
 'scan'=>'<path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 12h10"/>',
 'server'=>'<rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><path d="M6 6h.01M6 18h.01"/>',
 'cog'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9 7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>',
 'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
 'chev'=>'<path d="m6 9 6 6 6-6"/>','x'=>'<path d="M18 6 6 18M6 6l12 12"/>'];
$icon=fn($n,$c='ic')=>'<svg class="'.$c.'" viewBox="0 0 24 24" aria-hidden="true">'.($I[$n]??$I['file']).'</svg>';
$map=['dashboard'=>'grid','my_sales'=>'briefcase','reception'=>'home','customers'=>'users','requests'=>'clipboard','quotes'=>'file','deliveries'=>'truck','services'=>'tag','users'=>'user','agencies'=>'building','audit'=>'list','history'=>'clock',
 'pos'=>'cart','register'=>'wallet','dues'=>'hourglass','transactions'=>'swap','finance'=>'wallet','fin_agent'=>'wallet','hr'=>'users','att_import'=>'clock','hr_settings'=>'clock','refunds'=>'swap','cash_vouchers'=>'file','dept'=>'network','operator'=>'wrench','productions'=>'factory','stock'=>'package','machines'=>'cog',
 'direction'=>'bars','commercial'=>'trend','reports'=>'pie','cash'=>'bank','reception_report'=>'report','admin'=>'gauge','roles'=>'shield','departments'=>'network','settings'=>'sliders','sessions'=>'key','devices'=>'scan','system'=>'server'];
$active=$alias[$cur]??$cur; $crumb=['','BMS Gestion']; $visible=[]; $total=0;
foreach($groups as $g=>$items){ $ok=array_filter($items,fn($x)=>$x[1]); if(!$ok) continue; $visible[$g]=$ok; $total+=count($ok); if(isset($ok[$active])) $crumb=[$g,$ok[$active][0]]; }
if($cur==='profile') $crumb=['','Mon profil'];
if($cur==='reception_visit') $crumb=['Accueil','Nouveau visiteur'];
if($cur==='customer_new') $crumb=['Clients et prospects','Nouvelle fiche client'];
if($cur==='request_new') $crumb=['Demandes','Nouvelle demande'];
if($cur==='request_edit') $crumb=['Demandes','Modifier la demande'];
if($cur==='bp_new') $crumb=['Demandes','Nouveau bon de production'];
if($cur==='notifications') $crumb=['','Notifications'];
if($cur==='user_new') $crumb=['Utilisateurs','Nouvel utilisateur'];
if($cur==='user_delete') $crumb=['Utilisateurs','Supprimer un compte'];
$link=fn($k,$l)=>'<a href="?r='.$k.($k==='dashboard'?'&amp;home=1':'').'"'.($active===$k?' class="on" aria-current="page"':'').'>'.$icon($map[$k]??'file').'<span>'.e($l).'</span></a>';
$ini=fn($n)=>e(mb_strtoupper(implode('',array_map(fn($w)=>mb_substr($w,0,1),array_slice(preg_split('/\s+/',trim($n)),0,2))))); ?>
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Ouvrir le menu">
<aside id="sidebar"><div class="side-head"><a href="?r=dashboard&amp;home=1" class="brand"><img src="assets/logo.png" alt="" class="logo"><span class="brand-txt"><b>BMS <em>Gestion</em></b><small>Busy Multi Services</small></span></a>
<label for="nav-toggle" class="side-close" title="Fermer le menu"><?=$icon('x')?><span class="sr">Fermer le menu</span></label></div>
<nav class="side-nav" aria-label="Menu principal">
<?php // liste simple : liens principaux, séparateur, puis tous les autres liens autorisés (les groupes servent au fil d'Ariane)
$rest=array_diff_key($visible,[''=>1]);
if(isset($visible[''])){ echo '<div class="nav-group'.($rest?' nav-main':'').'">'; foreach($visible[''] as $k=>[$l]) echo $link($k,$l); echo '</div>'; }
if($rest){ echo '<div class="nav-group">'; foreach($rest as $ok) foreach($ok as $k=>[$l]) echo $link($k,$l); echo '</div>'; } ?></nav>
<div class="nav-foot"><div class="user-card"><a href="?r=profile" class="user-link"<?=$cur==='profile'?' aria-current="page"':''?> title="Mon profil"><span class="avatar"><?=$ini($me['name'])?></span><span class="user-meta"><b><?=e($me['name'])?></b><small><?=e($me['role_name'])?> · <?=e($me['agency'])?></small></span></a>
<form method="post" action="?r=logout"><?=field()?><button class="logout" title="Se déconnecter"><?=$icon('logout')?><span class="sr">Se déconnecter</span></button></form></div></div></aside>
<label for="nav-toggle" class="nav-overlay" aria-hidden="true"></label>
<div class="app"><header class="topbar"><label for="nav-toggle" class="burger" title="Menu"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span class="sr">Menu</span></label>
<nav class="crumbs" aria-label="Fil d’Ariane"><?=$crumb[0]!==''?'<span>'.e($crumb[0]).'</span><svg class="sep" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>':''?><b><?=e($crumb[1])?></b></nav>
<?php $nn=unread_notifications(); /* Cloche : lien vers l'historique (sans JS) ; avec JS, panneau des récentes actualisé automatiquement (notif.js, ?r=notif_feed) */ ?><div class="nb"<?=has_notifications()?' data-nb':''?>><a href="?r=notifications" class="notif" id="nb-btn" title="Notifications" aria-controls="nb-panel" aria-expanded="false"><svg viewBox="0 0 24 24" width="21" height="21" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 0 0 4 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="sr">Notifications</span><span class="dot" data-nb-count<?=$nn?'':' hidden'?>><?=$nn>99?'99+':($nn?:'')?></span><span class="sr" data-nb-sr><?=$nn?e($nn).' non lue(s)':''?></span></a>
<?php if(has_notifications()): ?><div class="nb-panel" id="nb-panel" role="region" aria-label="Notifications récentes" hidden><div class="nb-head"><b>Notifications</b><form method="post" action="?r=notifications" data-nb-readall><?=field()?><input type="hidden" name="action" value="read_all"><button class="nb-link">Tout marquer comme lu</button></form></div>
<div class="nb-list" data-nb-list aria-live="polite" tabindex="-1"><p class="nb-empty">Chargement…</p></div><p class="nb-err" data-nb-err hidden></p><a class="nb-all" href="?r=notifications">Voir tout l’historique</a></div><script src="<?=e(asset('notif.js'))?>" defer></script><?php endif ?></div>
<a href="?r=profile" class="top-user" title="Mon profil"><span class="avatar"><?=$ini($me['name'])?></span><span class="user-meta"><b><?=e($me['name'])?></b><small><?=e($me['role_name'])?></small></span></a></header>
<?php endif ?>
<main><?php if(!empty($_SESSION['flash'])): ?><p class="flash" role="status"><?=e($_SESSION['flash'])?></p><?php unset($_SESSION['flash']); endif ?><?=$content?></main><?=$me?'</div>':''?></body></html>
