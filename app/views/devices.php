<h1>Terminaux de pointage (IoT Attendance)</h1>
<?php if($token): ?><p class="flash" role="alert">Jeton du terminal #<?=e($token[0])?> : <code class="secret"><?=e($token[1])?></code><br>Copiez-le maintenant dans le terminal : il ne sera plus jamais affiché (seule son empreinte est conservée).</p><?php endif ?>
<section class="card wide"><div class="scroll"><table><tr><th>Terminal<th>N° de série<th>Agence<th>Emplacement<th>IP<th>Jeton<th>Dernier contact<th>Statut</tr>
<?php foreach($devices as $d): ?><tr><td><a href="?r=devices&amp;id=<?=e($d['id'])?>"><?=e($d['name'])?></a><td><?=e($d['serial'])?><td><?=e($d['agency'])?><td><?=e($d['location'])?><td><?=e($d['ip'])?><td><?=$d['token_hash']?'Configuré':'<span class="badge off">Absent</span>'?><td><?=e($d['last_seen_at']??'Jamais')?>
<td><form method="post"><?=field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=e($d['id'])?>"><span class="badge <?=$d['active']?'ok':'off'?>"><?=$d['active']?'Actif':'Inactif'?></span> <button class="ghost dark small"><?=$d['active']?'Désactiver':'Activer'?></button></form></tr><?php endforeach ?>
<?php if(!$devices): ?><tr><td colspan="8">Aucun terminal enregistré.</tr><?php endif ?></table></div></section>
<div class="row top">
<form method="post" class="card"><h2><?=$edit?'Modifier « '.e($edit['name']).' »':'Nouveau terminal'?></h2><?=field()?><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><?php if($edit): ?><input type="hidden" name="id" value="<?=e($edit['id'])?>"><?php endif ?>
<label>Nom<input name="name" value="<?=e($edit['name']??'')?>" required></label><label>Numéro de série<input name="serial" maxlength="60" value="<?=e($edit['serial']??'')?>" required></label>
<label>Agence<select name="agency_id"><?php foreach($agencies as $a): ?><option value="<?=e($a['id'])?>"<?=($edit['agency_id']??0)==$a['id']?' selected':''?>><?=e($a['name'])?></option><?php endforeach ?></select></label>
<label>Emplacement<input name="location" value="<?=e($edit['location']??'')?>" placeholder="Entrée atelier"></label><label>Adresse IP (facultatif)<input name="ip" value="<?=e($edit['ip']??'')?>"></label>
<button><?=$edit?'Enregistrer':'Ajouter le terminal'?></button><?php if($edit): ?> <a href="?r=devices">Annuler</a><?php endif ?></form>
<?php if($edit): ?><form method="post" class="card"><h2>Jeton d’accès</h2><?=field()?><input type="hidden" name="action" value="token"><input type="hidden" name="id" value="<?=e($edit['id'])?>">
<p><?=$edit['token_hash']?'Un jeton est configuré. En générer un nouveau invalide l’ancien.':'Aucun jeton : le terminal ne peut pas s’authentifier.'?></p><button class="navy"><?=$edit['token_hash']?'Régénérer le jeton':'Générer le jeton'?></button></form><?php endif ?></div>
