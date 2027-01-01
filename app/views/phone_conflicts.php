<p><a href="?r=customers">← Clients et prospects</a></p>
<h1>Numéros de téléphone à vérifier</h1>
<p>Fiches dont le numéro n’a pas pu être rattaché à l’identité centrale. Rien n’est fusionné automatiquement : choisissez pour chaque fiche.</p>
<section class="card wide"><div class="scroll"><table><tr><th>Fiche<th>Agence<th>Numéro saisi<th>Diagnostic<th>Résolution</tr>
<?php foreach($list as $c): ?><tr><td><a href="?r=customer&amp;id=<?=e($c['id'])?>"><?=e($c['name'])?></a><td><?=e($c['agency'])?><td><?=e($c['phone'])?><?=$c['normalized']?'<br><small>'.e(phone_display($c['normalized'])).'</small>':''?>
<td><?php if($c['kind']==='invalide'): ?><span class="badge off">Format invalide</span>
<?php elseif($c['kind']==='conflit'): ?><span class="badge warn">Déjà enregistré</span><br><small>pour « <?=e($c['owner']['full_name'])?> »<?=$c['owner_user']?' (compte utilisateur)':''?><?=$c['owner_fiche']?' – fiche existante dans cette agence':''?></small>
<?php else: ?><span class="badge ok">Numéro libre</span><?php endif ?>
<td><?php if($c['kind']==='conflit' && !$c['owner_fiche']): ?><form method="post" class="mini"><?=field()?><input type="hidden" name="action" value="link"><input type="hidden" name="id" value="<?=e($c['id'])?>"><button class="navy">C’est la même personne : rattacher</button></form>
<?php elseif($c['kind']==='libre'): ?><form method="post" class="mini"><?=field()?><input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?=e($c['id'])?>"><button class="navy">Attribuer le numéro</button></form><?php endif ?>
<a href="?r=customer&amp;id=<?=e($c['id'])?>">Corriger le numéro</a><?php if($c['kind']==='conflit' && $c['owner_fiche']): ?> · <a href="?r=customer&amp;id=<?=e($c['owner_fiche'])?>">voir l’autre fiche</a><?php endif ?></tr><?php endforeach ?>
<?php if(!$list): ?><tr><td colspan="5">Aucun numéro à vérifier : tous les téléphones sont rattachés à une personne unique.</tr><?php endif ?></table></div></section>
