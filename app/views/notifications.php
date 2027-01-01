<?php /* Notifications : regroupées par jour, catégorie d'après la destination, filtres Toutes / Non lues et par catégorie, pagination. */
$cat=$cat??''; $show=get('show')==='unread'?'unread':'';
$labels=array_map(fn($c)=>$c[0],NOTIF_CATEGORIES)+['autre'=>'Général'];
$qs=fn(array $x)=>'?r=notifications'.(($q=http_build_query(array_filter(array_merge(['show'=>$show,'cat'=>$cat],$x),fn($v)=>$v!==''&&$v!==null&&$v!==1)))?'&amp;'.e($q):'');
$today=$today??date('Y-m-d');   /* date du jour de la base : mêmes horloges que created_at */
$day=function(string $d) use($today){ $k=substr($d,0,10); return $k===$today?'Aujourd’hui':($k===date('Y-m-d',strtotime("$today -1 day"))?'Hier':date('d/m/Y',strtotime($k))); };
$ic=['production'=>'<path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/>','stock'=>'<path d="M21 8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4a2 2 0 0 0 1-1.7z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
 'caisse'=>'<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>','commercial'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h4"/>',
 'accueil'=>'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>','rh'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
 'machines'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9 7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>','admin'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
 'autre'=>'<path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 0 0 4 0"/>'];
$nAll=array_sum(array_column($cats,'n')); ?>
<div class="page-head cl-head"><div><h1>Notifications</h1><p class="cl-sub"><?=e($nAll)?> notification<?=$nAll>1?'s':''?> · <?=e($unread)?> nouvelle<?=$unread>1?'s':''?></p></div>
<?php if($unread): ?><div class="cl-actions"><form method="post" class="inline"><?=field()?><input type="hidden" name="action" value="read_all"><button class="ghost dark">Tout marquer comme lu</button></form></div><?php endif ?></div>
<?php if($off): ?><p class="notice">Les notifications ne sont pas encore disponibles : base de données à mettre à jour (migration 008).</p><?php else: ?>
<section class="card wide cl-card nt-card">
<nav class="cl-tabs" aria-label="Filtrer"><a href="<?=$qs(['show'=>''])?>"<?=$show===''?' class="on" aria-current="true"':''?>>Toutes</a><a href="<?=$qs(['show'=>'unread'])?>"<?=$show==='unread'?' class="on" aria-current="true"':''?>>Non lues<?=$unread?' <span class="nt-n">'.e($unread).'</span>':''?></a>
 <span class="cl-count"><?=e($total)?> résultat<?=$total>1?'s':''?></span></nav>
<?php if(count($cats)>1): ?><nav class="nt-cats" aria-label="Catégories"><a href="<?=$qs(['cat'=>''])?>"<?=$cat===''?' class="on" aria-current="true"':''?>>Toutes catégories</a><?php foreach($labels as $k=>$l): if(empty($cats[$k])) continue; ?><a href="<?=$qs(['cat'=>$k])?>"<?=$cat===$k?' class="on" aria-current="true"':''?>><?=e($l)?> <small><?=e($cats[$k]['n'])?></small></a><?php endforeach ?></nav><?php endif ?>
<?php if(!$rows): ?><div class="cl-empty"><b><?=$show==='unread'?'Aucune notification non lue':'Aucune notification'?></b><span>Vous serez prévenu ici quand une tâche vous attend ou qu’une décision concerne vos demandes.</span></div>
<?php else: $cur=''; ?><div class="nt-list">
<?php foreach($rows as $n): $k=notif_category($n['link']); $d=$day($n['created_at']); if($d!==$cur): $cur=$d; ?><h2 class="nt-day"><?=e($d)?></h2><?php endif ?>
<article class="nt-item<?=$n['read_at']?'':' nt-new'?>"><span class="nt-ic nt-<?=e($k)?>" aria-hidden="true"><svg viewBox="0 0 24 24"><?=$ic[$k]?></svg></span>
<div class="nt-body"><p><?=notif_is_urgent($n['message'])?'<b class="nt-urgent">Urgent</b> ':''?><?=e(notif_text($n['message']))?></p><small><span class="nt-cat"><?=e($labels[$k])?></span> · <?=e(date('H:i',strtotime($n['created_at'])))?><?=$n['read_at']?'':' · <b class="nt-badge">Nouveau</b>'?></small></div>
<?php if($n['link']): ?><a class="us-b nt-go" href="?r=<?=e($n['link'])?>">Ouvrir</a><?php endif ?></article><?php endforeach ?></div>
<?php if($show && $total>count($rows)): ?><nav class="nt-pages" aria-label="Pages"><span><?=e($total-count($rows))?> autre<?=$total-count($rows)>1?'s':''?> non lue<?=$total-count($rows)>1?'s':''?></span><a class="us-b" href="<?=$qs([])?>">Afficher les suivantes →</a></nav><?php endif ?>
<?php if($pages>1): ?><nav class="nt-pages" aria-label="Pages"><?php if($page>1): ?><a class="us-b" href="<?=$qs(['page'=>$page-1])?>">← Plus récentes</a><?php endif ?><span>Page <?=e($page)?> / <?=e($pages)?></span><?php if($page<$pages): ?><a class="us-b" href="<?=$qs(['page'=>$page+1])?>">Plus anciennes →</a><?php endif ?></nav><?php endif ?>
<?php endif ?></section><?php endif ?>
