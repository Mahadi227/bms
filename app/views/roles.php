<?php $modNames=['core'=>'Administration et socle']+TOGGLE_MODULES; ?>
<h1>Rôles et permissions</h1>
<div class="row top"><section class="card grow"><div class="scroll"><table><tr><th>Rôle<th>Code<th>Utilisateurs<th>Permissions</tr>
<?php foreach($roles as $x): ?><tr><td><a href="?r=roles&amp;id=<?=e($x['id'])?>"><?=e($x['name'])?></a><td><code><?=e($x['code'])?></code><td><?=e($x['users'])?><td><?=e($x['perms'])?></tr><?php endforeach ?></table></div></section>
<form method="post" class="card"><h2>Nouveau rôle</h2><?=field()?><input type="hidden" name="action" value="create"><label>Code<input name="code" pattern="[a-z][a-z0-9_]{1,29}" maxlength="30" required></label><label>Nom<input name="name" required></label><button>Créer le rôle</button></form></div>
<?php if($role): $locked=$role['code']==='super_admin'; ?>
<section class="card wide" id="matrix"><h2>Permissions du rôle « <?=e($role['name'])?> »</h2>
<?php if($locked): ?><p class="flash">Rôle verrouillé : le super administrateur dispose de toutes les permissions et ne peut pas être modifié, pour éviter de perdre l’accès à l’administration.</p><?php endif ?>
<form method="post"><?=field()?><input type="hidden" name="action" value="perms"><input type="hidden" name="id" value="<?=e($role['id'])?>">
<?php foreach($perms as $mod=>$list): ?><fieldset class="perm-group"><legend><?=e($modNames[$mod]??$mod)?><?=module_on($mod)?'':' (module désactivé)'?></legend>
<?php foreach($list as $p): ?><label class="check"><input type="checkbox" name="perm[]" value="<?=e($p['id'])?>"<?=isset($granted[(int)$p['id']])?' checked':''?><?=$locked?' disabled':''?>> <?=e($p['label']?:$p['code'])?> <small><?=e($p['code'])?></small></label><?php endforeach ?></fieldset><?php endforeach ?>
<?php if(!$locked): ?><button>Enregistrer les permissions</button><?php endif ?></form>
<?php if(!$locked): ?><div class="row mt"><form method="post" class="row"><?=field()?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?=e($role['id'])?>"><label>Renommer<input name="name" value="<?=e($role['name'])?>" required></label><label><button class="navy">Renommer</button></label></form>
<form method="post"><?=field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($role['id'])?>"><label><button class="ghost dark">Supprimer le rôle</button></label></form></div><?php endif ?></section>
<?php endif ?>
