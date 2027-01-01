<?php /* Production : liste des bons en premier (filtres, délai en 24 h / 48 h / jours, avancement), puis mes tâches, commandes à planifier,
   bons saisis à l'accueil en attente de commande et charge des ateliers. Mêmes actions qu'avant (step_start, step_done, production_new). */
$c=$counts??[]; $toPlan=$toPlan??[]; $fiches=$fiches??[]; $late=$late??0; $soon=$soon??0; $today=$today??null;
$badge=fn($s)=>'<span class="badge'.(in_array($s,['Reprise','Annulée'],true)?' off':(in_array($s,['Terminée','Transmise','Clôturée'],true)?' ok':'')).'">'.e(prod_label($s)).'</span>';
$fmt=fn(?string $d)=>$d&&strtotime($d)?date('d/m/Y',strtotime($d)):'—';
/* Délai affiché seulement pour un bon encore actif (un bon terminé n'est plus « en retard »). */
$due=function(?string $d,bool $active=true) use($fmt,$today){ [$t,$k]=$active?due_delay($d,$today):['',''];
  return '<span class="pr-due"><b>'.e($fmt($d)).'</b>'.($t!==''?'<span class="pr-delay'.($k?" $k":'').'">'.e($t).'</span>':'').'</span>'; };

$running=($c['Planifiée']??0)+($c['En cours']??0)+($c['Reprise']??0);
$filtered=get('status')!==''||(int)get('dept')||get('late')==='1'; $more=count($list)>300; $list=array_slice($list,0,300); $n=count($list);   /* 301 lignes lues : la 301e indique seulement qu'il y en a d'autres */ ?>
<div class="page-head cl-head"><div><h1>Production</h1><p class="cl-sub"><?=e($n)?><?=$more?'+':''?> bon<?=$n>1?'s':''?> <?=$filtered?'pour ces filtres':'actif'.($n>1?'s':'')?><?php if($mgr && !$filtered): ?> · <?=e($late)?> en retard · <?=e($soon)?> sous 48 h<?php endif ?></p></div>
<?php if($toPlan || $fiches): ?><div class="cl-actions"><?php if($fiches): ?><a class="btn ghost dark" href="#accueil">Saisis à l’accueil (<?=e(count($fiches))?>)</a><?php endif ?><?php if($toPlan): ?><a class="btn" href="#plan">À planifier (<?=e(count($toPlan))?>)</a><?php endif ?></div><?php endif ?></div>

<?php if($mgr): ?><div class="row pr-kpis"><div class="card kpi"><span>Commandes à planifier</span><b><?=$toPlan?'<a href="#plan">'.e(count($toPlan)).'</a>':'0'?></b><small>commandes acceptées</small></div>
<div class="card kpi"><span>En cours</span><b><?=e($running)?></b><small><?=e($c['Reprise']??0)?> en reprise</small></div>
<div class="card kpi<?=$late?' warn':''?>"><span>En retard</span><b><a href="?r=productions&amp;late=1"><?=e($late)?></a></b><small><?=e($soon)?> échéance(s) sous 48 h</small></div>
<div class="card kpi"><span>Contrôle qualité</span><b><?=e($c['Contrôle qualité']??0)?></b><small><?=e($c['Terminée']??0)?> à transmettre</small></div>
<div class="card kpi<?=$pendingMat?' warn':''?>"><span>Demandes de matières</span><b><?=can('stock.view')||can('stock.issue')?'<a href="?r=stock">'.e($pendingMat).'</a>':e($pendingMat)?></b><small>en attente</small></div>
<?php if((can('machines.view')||can('machines.maintain')) && ($mk=machine_kpis(scope_all()?null:(int)user()['agency_id']))): ?><div class="card kpi<?=$mk['down']?' warn':''?>"><span>Machines indisponibles</span><b><a href="?r=machines"><?=e($mk['down']+$mk['maint'])?></a></b><small><?=e($mk['down'])?> en panne · <?=e($mk['due'])?> maintenance(s) à prévoir</small></div><?php endif ?></div><?php endif ?>

<section class="card wide cl-card pr-card" aria-labelledby="pr-t"><div class="dp-head"><h2 id="pr-t">Bons de production</h2><small class="muted">Triés par priorité puis par délai de livraison</small></div>
<form method="get" class="cl-tools pr-tools"><input type="hidden" name="r" value="productions">
 <label class="pr-f"><span>Statut</span><select name="status"><option value="">Actifs</option><option value="archives"<?=get('status')==='archives'?' selected':''?>>Archivés (clôturés, annulés)</option><option value="all"<?=get('status')==='all'?' selected':''?>>Tous</option><?php foreach(PROD_STATUSES as $s): ?><option value="<?=e($s)?>"<?=get('status')===$s?' selected':''?>><?=e(prod_label($s))?></option><?php endforeach ?></select></label>
 <label class="pr-f"><span>Atelier</span><select name="dept"><option value="">Tous</option><?php foreach($depts as $id=>$dn): ?><option value="<?=e($id)?>"<?=(int)get('dept')===$id?' selected':''?>><?=e($dn)?></option><?php endforeach ?></select></label>
 <label class="check pr-late"><input type="checkbox" name="late" value="1"<?=get('late')==='1'?' checked':''?>> En retard</label>
 <button class="navy">Filtrer</button><?php if($filtered): ?><a class="cl-reset" href="?r=productions">Effacer les filtres</a><?php endif ?></form>
<?php if(!$list): ?><div class="cl-empty"><b><?=$filtered?'Aucun bon pour ces filtres':'Aucun bon de production actif'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':($toPlan?'Des commandes acceptées attendent d’être planifiées.':'Les bons créés à partir des commandes acceptées apparaîtront ici.')?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table pr-list"><thead><tr><th>Bon<th>Client<th>Atelier<th>Priorité<th>Délai de livraison<th>Avancement<th>Statut</tr></thead><tbody>
<?php foreach($list as $x): $href='?r=production&amp;id='.e($x['id']); $act=in_array($x['status'],PROD_ACTIVE,true); ?><tr<?=$x['late']?' class="pr-is-late"':''?>>
<td class="pr-no"><a href="<?=$href?>"><b><?=e($x['number'])?></b></a><small><?=e($x['qnum']??'#'.$x['quote_id'])?></small>
<td class="pr-cust"><?=e($x['customer'])?><td class="pr-dept<?=$x['dept']?'':' pr-nodept'?>" data-label="Atelier"><?=e($x['dept']??'—')?><td class="pr-prio" data-label="Priorité"><span class="pr-p pr-p<?=e((int)$x['priority'])?>"><?=e(PRIORITIES[$x['priority']]??'')?></span>
<td class="pr-when" data-label="Délai"><?=$due($x['due_date'],$act)?>
<td class="pr-prog" data-label="Avancement"><?php $ns=(int)$x['nsteps']; $nd=(int)$x['ndone']; ?><?php if($ns): ?><progress max="<?=e($ns)?>" value="<?=e($nd)?>" aria-label="<?=e($nd)?> étape(s) terminée(s) sur <?=e($ns)?>"></progress><small><?=e($nd)?>/<?=e($ns)?> étapes</small><?php else: ?><small>Aucune étape</small><?php endif ?>
<td class="pr-st"><?=$badge($x['status'])?></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 300 premiers bons : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>

<?php if($mine): ?><section class="card wide cl-card pr-card" aria-labelledby="pr-mine"><div class="dp-head"><h2 id="pr-mine">Mes tâches</h2><small class="muted"><?=e(count($mine))?> étape(s) à traiter</small></div>
<div class="scroll"><table class="cl-table pr-list pr-mine"><thead><tr><th>Bon<th>Étape<th>Statut<th>Priorité<th>Délai de livraison<th><span class="sr-only">Action</span></tr></thead><tbody>
<?php foreach($mine as $s): ?><tr><td class="pr-no"><a href="?r=production&amp;id=<?=e($s['pid'])?>"><b><?=e($s['number'])?></b></a><td class="pr-cust" data-label="Étape"><?=e($s['name'])?><td class="pr-st"><span class="badge"><?=e($s['status'])?></span><td class="pr-prio" data-label="Priorité"><span class="pr-p pr-p<?=e((int)$s['priority'])?>"><?=e(PRIORITIES[$s['priority']]??'')?></span><td class="pr-when" data-label="Délai"><?=$due($s['due_date'])?>
<td class="pr-act"><form method="post" action="?r=production" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($s['pid'])?>"><input type="hidden" name="step_id" value="<?=e($s['id'])?>"><?php if(in_array($s['status'],['À faire','Acceptée'],true)): ?><button name="action" value="step_start" class="navy">Commencer</button><?php else: ?><button name="action" value="step_done" class="navy">Terminer</button><?php endif ?></form></tr><?php endforeach ?>
</tbody></table></div></section><?php endif ?>

<?php if($mgr): ?>
<div class="pr-two">
<section class="card cl-card pr-card" id="plan" aria-labelledby="pr-plan"><div class="dp-head"><h2 id="pr-plan">Commandes acceptées à planifier</h2><small class="muted"><?=e(count($toPlan))?> commande(s)</small></div>
<?php if(!$toPlan): ?><div class="cl-empty"><b>Aucune commande à planifier</b><span>Les commandes confirmées sans bon de production apparaîtront ici.</span></div>
<?php else: ?><ul class="pr-items"><?php foreach($toPlan as $q): ?><li><span class="pr-it-main"><b><?=e($q['number']??'#'.$q['id'])?></b><span><?=e($q['customer'])?></span><small><?=e($q['status'])?> · <?=e($fmt(substr($q['created_at'],0,10)))?></small></span>
<?php if(can('production.manage')): ?><a class="us-b us-b-edit" href="?r=production_new&amp;quote=<?=e($q['id'])?>">Créer le bon</a><?php endif ?></li><?php endforeach ?></ul><?php endif ?></section>

<?php if(has_request_fiche()): ?><section class="card cl-card pr-card" id="accueil" aria-labelledby="pr-acc"><div class="dp-head"><h2 id="pr-acc">Bons saisis à l’accueil</h2><small class="muted">en attente de la création du bon</small></div>
<?php if(!$fiches): ?><div class="cl-empty"><b>Aucun bon en attente</b><span>Les fiches saisies avec le client à l’accueil apparaîtront ici jusqu’à la création du bon.</span></div>
<?php else: ?><ul class="pr-items"><?php foreach($fiches as $f): $what=trim((string)($f['tasks']??''))?:trim(str_replace(',',', ',(string)$f['work_types']));
  if($what==='') $what=trim(dim_txt($f['width'],$f['width_unit']).' × '.dim_txt($f['height'],$f['height_unit']),' ×')?:($f['other_dims']?:'Tâches à préciser'); ?><li><span class="pr-it-main"><b><?=e($f['customer'])?><?=$f['phone']?' <small class="pr-ph">'.e($f['phone']).'</small>':''?></b>
<span><?=e(mb_strimwidth($what,0,90,'…'))?><?=$f['qty_to_produce']?' · '.e((int)$f['qty_to_produce']).' pièce(s)':''?></span>
<small>Demande #<?=e($f['id'])?> · <?=e($f['status'])?><?=$f['dept']?' · '.e($f['dept']):''?> · saisie le <?=e($fmt(substr($f['created_at'],0,10)))?><?=$f['qnum']?' · devis '.e($f['qnum']).' ('.e($f['qstatus']).')':' · devis à établir'?></small></span>
<span class="pr-it-side"><?=$f['due_date']?$due($f['due_date']):'<span class="pr-due"><small>Délai non précisé</small></span>'?><?php if($f['open']): ?><a class="us-b" href="?r=request&amp;id=<?=e($f['id'])?>">Voir la demande</a><?php endif ?></span></li><?php endforeach ?></ul><?php endif ?></section><?php endif ?>
</div>

<div class="pr-two">
<section class="card cl-card pr-card" aria-labelledby="pr-ld"><div class="dp-head"><h2 id="pr-ld">Charge par atelier</h2></div>
<?php if(!$load): ?><div class="cl-empty"><b>Aucun bon actif</b></div><?php else: ?><table class="cl-table"><thead><tr><th>Atelier<th class="num">Bons actifs<th class="num">En retard</tr></thead><tbody><?php foreach($load as $l): ?><tr><td><?=e($l['atelier'])?><td class="num"><?=e($l['n'])?><td class="num"><?=(int)$l['late']?'<span class="pr-delay late">'.e($l['late']).'</span>':'0'?></tr><?php endforeach ?></tbody></table><?php endif ?></section>
<section class="card cl-card pr-card" aria-labelledby="pr-op"><div class="dp-head"><h2 id="pr-op">Charge par opérateur</h2></div>
<?php if(!$opLoad): ?><div class="cl-empty"><b>Aucune étape ouverte</b></div><?php else: ?><table class="cl-table"><thead><tr><th>Opérateur<th class="num">Étapes ouvertes</tr></thead><tbody><?php foreach($opLoad as $l): ?><tr><td><?=e($l['name'])?><td class="num"><?=e($l['n'])?></tr><?php endforeach ?></tbody></table><?php endif ?></section>
</div>
<?php endif ?>
