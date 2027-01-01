<?php
/* Accueil personnel : salutation, actions rapides, travail à traiter, indicateurs, notifications et activité récente. */
$h=(int)date('G'); $hello=$h<5||$h>=18?'Bonsoir':'Bonjour';
$jours=['dimanche','lundi','mardi','mercredi','jeudi','vendredi','samedi']; $mois=['','janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
$today=ucfirst($jours[(int)date('w')]).' '.date('j').' '.$mois[(int)date('n')].' '.date('Y');
$ic=['cart'=>'<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2 2h3l2.7 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
 'file'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M12 18v-6M9 15h6"/>',
 'home'=>'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
 'users'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
 'wallet'=>'<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
 'factory'=>'<path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/>',
 'wrench'=>'<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/>',
 'package'=>'<path d="M21 8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4a2 2 0 0 0 1-1.7z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
 'cog'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9 7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>',
 'bars'=>'<path d="M3 3v18h18M18 17V9M13 17V5M8 17v-3"/>','pie'=>'<path d="M21.2 15.9A10 10 0 1 1 8 2.8"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
 'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
 'truck'=>'<path d="M10 17h4V5H2v12h3M14 9h4l4 4v4h-2"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
 'clip'=>'<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M9 12h6M9 16h4"/>'];
$mods=['cash'=>'Caisse','quote'=>'Devis','visit'=>'Accueil','ticket'=>'Accueil','payment'=>'Encaissement','receipt'=>'Reçu','invoice'=>'Facture','sale'=>'Vente','production'=>'Production',
 'machine'=>'Machine','stock'=>'Stock','material'=>'Matières','setting'=>'Paramètres','module'=>'Modules','user'=>'Utilisateur','role'=>'Rôle','request'=>'Demande','customer'=>'Client','crm'=>'Client',
 'session'=>'Session','delivery'=>'Livraison','order'=>'Commande','service'=>'Service','report'=>'Rapport','export'=>'Export','attachment'=>'Fichier','agency'=>'Agence','department'=>'Département','device'=>'Terminal','password'=>'Mot de passe'];
$verbs=['open'=>'ouverture','close'=>'clôture','create'=>'création','update'=>'modification','edit'=>'modification','print'=>'impression','view'=>'consultation','status'=>'changement de statut',
 'approve'=>'approbation','reject'=>'refus','cancel'=>'annulation','record'=>'enregistrement','submit'=>'soumission','difference'=>'écart déclaré','report'=>'rapport','movement_request'=>'demande de sortie',
 'movement_approve'=>'sortie approuvée','movement_reject'=>'sortie refusée','disburse'=>'décaissement','voucher_print'=>'impression du bon','breakdown'=>'panne signalée','maintenance'=>'maintenance ouverte',
 'counter'=>'relevé de compteur','assign'=>'affectation','step'=>'étape','rework'=>'reprise','deliver'=>'remise','delete'=>'suppression','toggle'=>'activation / désactivation','upload'=>'dépôt','download'=>'téléchargement',
 'call'=>'appel','pdf'=>'PDF','send'=>'envoi','accept'=>'acceptation','refuse'=>'refus','convert'=>'conversion','entry'=>'entrée','adjust'=>'inventaire','issue'=>'bon de sortie','request'=>'demande','sheet_print'=>'impression de fiche','override'=>'dérogation'];
$act=function(string $a) use($mods,$verbs): string { [$m,$v]=array_pad(explode('.',$a,2),2,''); return ($mods[$m]??ucfirst($m)).($v!==''?' · '.($verbs[$v]??str_replace('_',' ',$v)):''); };
$svg=fn($n)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.($ic[$n]??$ic['file']).'</svg>';
?>
<section class="home-hero<?=$phoneSearch?' has-search':''?>" aria-labelledby="home-hello"><div class="hero-main"><p class="home-date"><?=e($today)?></p><h1 id="home-hello"><?=$hello?>, <?=e(strtok($me['name'],' '))?></h1>
<p class="home-sub"><span class="hero-chip"><?=e($me['role_name'])?></span><span class="hero-chip"><?=e($me['agency'])?></span><?=$todo?'<a class="hero-status warn" href="#todo">'.count($todo).' point(s) à traiter</a>':'<span class="hero-status ok">Tout est à jour</span>'?></p></div>
<?php if($phoneSearch): ?><form method="get" class="home-search" role="search" data-suggest<?=can('crm.create')||can('crm.manage')?' data-can-create':''?>><input type="hidden" name="r" value="customers"><label for="home-q" class="home-search-lbl"><b>1</b> Client – Numéro</label>
<div class="search-field"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="home-q" name="s" type="search" autocomplete="off" spellcheck="false" placeholder="Numéro, nom ou société" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="home-q-list" aria-describedby="home-q-hint"><button class="red">Rechercher</button>
<div id="home-q-list" class="suggest" role="listbox" aria-label="Clients correspondants" hidden></div></div>
<p id="home-q-status" class="sr-only" role="status" aria-live="polite"></p>
<small class="hero-hint" id="home-q-hint">Tapez au moins 5 caractères, puis choisissez le client pour ouvrir son dossier. ↑ ↓ pour parcourir, Entrée pour ouvrir.</small></form><?php endif ?><span class="hero-deco" aria-hidden="true"></span></section>
<?php if($phoneSearch): ?><script src="<?=e(asset('home_search.js'))?>" defer></script><?php endif ?>

<?php if($actions): ?><nav class="quick" aria-label="Actions rapides"><?php foreach($actions as [,$label,$route,$icon]): ?><a href="?r=<?=e($route)?>" class="quick-item<?=$icon==='clip'?' primary':''?>"><?=$svg($icon)?><span><?=e($label)?></span></a><?php endforeach ?></nav><?php endif ?>

<?php if($bons): ?><section class="home-docs" aria-labelledby="home-docs-t"><h2 id="home-docs-t">Gestion des documents &amp; Bons</h2><nav class="quick docs"><?php foreach($bons as [,$label,$route,$icon,$sub]): ?><a href="?r=<?=e($route)?>" class="quick-item"><?=$svg($icon)?><span><?=e($label)?><?php if($sub!==''): ?><small><?=e($sub)?></small><?php endif ?></span></a><?php endforeach ?></nav></section><?php endif ?>

<?php if($kpi): ?><div class="row"><?php foreach($kpi as [$label,$value,$sub,$link]): ?><div class="card kpi"><span><?=e($label)?></span><b><?=$link?'<a href="?r='.e($link).'">'.e($value).'</a>':e($value)?></b><small><?=e($sub)?></small></div><?php endforeach ?></div><?php endif ?>

<?php if($bps || $bpNew): ?><section class="card wide bp-track"><div class="paper-form-head"><div><p class="paper-title">Bons de production</p><small><?=$bpFull?'En cours dans votre périmètre, par délai de livraison':'Suivi pour informer le client · consultation seule'?></small></div>
<?php if($bpNew): ?><a class="btn navy" href="?r=bp_new">+ Nouveau bon</a><?php endif ?></div>
<?php if(!$bps): ?><p class="empty-state">Aucun bon de production en cours.</p><?php else: ?><ul class="bp-list"><?php foreach($bps as $b): $done=in_array($b['status'],['Terminée','Transmise'],true); $late=$b['due_date']&&$b['due_date']<date('Y-m-d');
$href='?r=production&amp;id='.(int)$b['id'].($bpFull?'':'&amp;format=print'); ?>
<li><a href="<?=$href?>"><span class="bp-no"><?=e($b['number'])?></span><span class="bp-main"><b><?=e($b['customer'])?></b><small><?=e(mb_strimwidth(($b['tasks']??'')?:str_replace(',',', ',(string)$b['work_types']),0,70,'…')?:'—')?></small></span>
<span class="bp-state"><span class="chk<?=$done?'':' on'?>">en cours</span><span class="chk<?=$done?' on':''?>">terminé</span></span>
<span class="bp-due<?=$late?' late':''?>"><small>Délai</small><b><?=e($b['due_date']?date('d/m',strtotime($b['due_date'])):'—')?></b><?=$late?'<em>en retard</em>':''?></span><span class="todo-go" aria-hidden="true">›</span></a></li><?php endforeach ?></ul><?php endif ?></section><?php endif ?>

<div class="home-grid">
<section class="card wide" id="todo"><h2>À traiter</h2>
<?php if(!$todo): ?><p class="empty-state">Rien en attente pour vous. Bon travail !</p><?php else: ?><ul class="todo"><?php foreach($todo as [$label,$count,$link,$warn]): ?>
<li><a href="?r=<?=e($link)?>"><span class="todo-count<?=$warn?' warn':''?>"><?=e($count)?></span><span class="todo-label"><?=e($label)?></span><span class="todo-go" aria-hidden="true">›</span></a></li><?php endforeach ?></ul><?php endif ?></section>

<section class="card wide"><h2>Notifications <?php if($notifs): ?><small><a href="?r=notifications">tout voir</a></small><?php endif ?></h2>
<?php if(!$notifs): ?><p class="empty-state">Aucune notification.</p><?php else: ?><ul class="feed"><?php foreach($notifs as $x): ?>
<li class="<?=$x['read_at']?'':'unread'?>"><?=$x['link']?'<a href="?r='.e($x['link']).'">'.e($x['message']).'</a>':e($x['message'])?><small><?=e(substr($x['created_at'],0,16))?></small></li><?php endforeach ?></ul><?php endif ?></section>
</div>

<div class="home-grid">
<?php if($recent): ?><section class="card wide"><h2>Derniers devis et commandes <small><a href="?r=quotes">tout voir</a></small></h2><div class="scroll"><table><tr><th>N°<th>Client<th>Statut<?php if($money): ?><th>Montant<?php endif ?></tr>
<?php foreach($recent as $d): ?><tr><td><a href="?r=quote&amp;id=<?=e($d['id'])?>"><?=e(qnum($d))?></a><td><?=e($d['customer'])?><td><span class="badge"><?=e($d['status'])?></span><?php if($money): ?><td><?=fcfa($d['total'])?><?php endif ?></tr><?php endforeach ?></table></div></section><?php endif ?>
<?php if(can_view_history()): ?><section class="card wide"><h2>Mon activité récente <small><a href="?r=history">mon historique</a></small></h2>
<?php if(!$activity): ?><p class="empty-state">Aucune action enregistrée.</p><?php else: ?><ul class="feed"><?php foreach($activity as $x): ?>
<li><span><b><?=e($act($x['action']))?></b><?=$money&&$x['details']!==''?' – '.e(mb_strimwidth($x['details'],0,90,'…')):''?></span><small><?=e(substr($x['created_at'],0,16))?></small></li><?php endforeach ?></ul><?php endif ?></section><?php endif ?>
</div>
