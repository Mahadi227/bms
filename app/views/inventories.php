<?php /* Inventaires (020) : ouverture (photo du stock enregistré), comptage, soumission, validation par un autre responsable. */ ?>
<h1>Inventaires</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<p class="hint">L’ouverture fige le stock enregistré de chaque article ; les écarts entre compté et enregistré ne sont appliqués qu’à la validation, par une autre personne que celle qui a compté.</p>
<?php if($canAdj): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Ouvrir un inventaire</b></summary>
<form method="post" class="row"><?=field()?><input type="hidden" name="action" value="open">
<label>Périmètre<select name="category_id"><option value="">Tous les articles actifs</option><?php foreach($cats as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
<label class="grow">Observations<input name="notes" maxlength="255"></label><label><button class="navy">Ouvrir l’inventaire</button></label></form></details><?php endif ?>
<section class="card wide"><div class="scroll"><table><tr><th>N°<th>Ouvert le<th>Périmètre<th class="num">Articles<th class="num">Écarts<th>Ouvert par<th>Décision<th>Statut</tr>
<?php foreach($rows as $i): ?><tr><td><a href="?r=inventory&amp;id=<?=e($i['id'])?>"><?=e($i['number'])?></a><td><?=e(substr($i['created_at'],0,16))?><td><?=e($i['category']??'Tous les articles')?><td class="num"><?=e($i['n'])?><td class="num"><?=e($i['gaps'])?><td><?=e($i['creator'])?><td><?=e($i['decider']??'')?>
<td><span class="badge<?=$i['status']==='Validé'?' ok':(in_array($i['status'],['Refusé','Annulé'],true)?' off':'')?>"><?=e(INV_LABELS[$i['status']]??$i['status'])?></span></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucun inventaire.</tr><?php endif ?></table></div></section>
