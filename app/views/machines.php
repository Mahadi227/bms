<?php $badge=fn($s)=>'<span class="badge'.(in_array($s,MACHINE_USABLE,true)?' ok':($s==='Hors service'?'':' off')).'">'.e($s).'</span>'; ?>
<h1>Machines et équipements</h1>
<div class="row"><div class="card kpi"><span>Parc actif</span><b><?=e($k['total'])?></b><small><?=e($k['by']['Disponible']??0)?> disponible(s) · <?=e($k['by']['En service']??0)?> en service</small></div>
<div class="card kpi<?=$k['down']?' warn':''?>"><span>En panne</span><b><a href="?r=machines&amp;status=En+panne"><?=e($k['down'])?></a></b><small>indisponibles pour la production</small></div>
<div class="card kpi"><span>En maintenance</span><b><a href="?r=machines&amp;status=En+maintenance"><?=e($k['maint'])?></a></b><small>intervention ouverte</small></div>
<div class="card kpi<?=$k['due']?' warn':''?>"><span>Maintenance préventive</span><b><a href="?r=machines&amp;due=1"><?=e($k['due'])?></a></b><small>à faire sous 7 jours ou en retard</small></div></div>
<form class="row filters" method="get"><input type="hidden" name="r" value="machines">
<label class="grow">Recherche<input name="q" value="<?=e(get('q'))?>" placeholder="Code, désignation, n° de série, marque"></label>
<label>État<select name="status"><option value="">Tous</option><?php foreach(MACHINE_STATUSES as $s): ?><option<?=get('status')===$s?' selected':''?>><?=e($s)?></option><?php endforeach ?></select></label>
<label>Catégorie<select name="category"><option value="">Toutes</option><?php foreach($cats as $c): ?><option<?=get('category')===$c?' selected':''?>><?=e($c)?></option><?php endforeach ?></select></label>
<label class="check"><input type="checkbox" name="all" value="1"<?=get('all')==='1'?' checked':''?>> Inclure retirées</label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><h2>Parc (<?=count($rows)?>)</h2>
<?php if(!$rows): ?><p>Aucune machine pour ces critères.</p><?php else: ?><div class="scroll"><table><tr><th>Code<th>Désignation<th>Catégorie<th>Atelier<th>État<th>Compteur<th>Prochaine maintenance<th>Étapes en cours</tr>
<?php foreach($rows as $x): $late=$x['next_maintenance'] && $x['next_maintenance']<=date('Y-m-d',strtotime('+7 days')); ?><tr><td><a href="?r=machine&amp;id=<?=e($x['id'])?>"><?=e($x['code'])?></a><td><?=e($x['name'])?><?=$x['brand']?' <small>'.e($x['brand'].' '.$x['model']).'</small>':''?><?=$x['active']?'':' <span class="badge">Retirée</span>'?><td><?=e($x['category']??'—')?><td><?=e($x['dept']??'—')?><td><?=$badge($x['status'])?><td><?=e($x['counter'])?> <?=e($x['counter_unit']??'')?><td><?=$x['next_maintenance']?($late?'<span class="badge off">'.e($x['next_maintenance']).'</span>':e($x['next_maintenance'])):'—'?><td><?=e($x['busy'])?></tr><?php endforeach ?></table></div><?php endif ?></section>
<?php if(can('machines.manage')): ?><section class="card wide"><h2>Enregistrer une machine</h2><form method="post"><?=field()?><input type="hidden" name="action" value="create">
<div class="row"><label>Code<input name="code" required maxlength="30" placeholder="CNC-01"></label><label class="grow">Désignation<input name="name" required maxlength="120"></label>
<label>Catégorie<select name="category"><option value="">—</option><?php foreach($cats as $c): ?><option><?=e($c)?></option><?php endforeach ?></select></label>
<label>Atelier<select name="department_id"><option value="">—</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
<?php if($agencies): ?><label>Agence<select name="agency_id"><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"<?=$id==user()['agency_id']?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?></div>
<div class="row"><label>Marque<input name="brand" maxlength="60"></label><label>Modèle<input name="model" maxlength="60"></label><label>N° de série<input name="serial_no" maxlength="80"></label><label>Date d’acquisition<input type="date" name="acquired_on"></label></div>
<div class="row"><label>Unité du compteur<input name="counter_unit" maxlength="20" placeholder="heures, impressions…"></label><label>Maintenance préventive tous les (jours)<input type="number" name="maintenance_days" min="0" max="3650"></label><label class="grow">Observations<input name="notes" maxlength="500"></label></div>
<button class="navy">Enregistrer</button></form></section><?php endif ?>
