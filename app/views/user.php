<?php $MODS=['core'=>'Général','pos'=>'Caisse','quotes'=>'Devis et commandes','services'=>'Services','crm'=>'Clients','reception'=>'Accueil','production'=>'Production','stock'=>'Stock',
 'finance'=>'Finance','hr'=>'Ressources humaines','attendance'=>'Pointage','direction'=>'Direction','admin'=>'Administration','users'=>'Utilisateurs','reports'=>'Rapports','delivery'=>'Livraisons','machines'=>'Machines'];
$byMod=[]; foreach($eff as $p) $byMod[$p['module']][]=$p;
$poolIds=array_map('intval',array_column($extraPool,'id')); $locked=array_values(array_diff($extraIds,$poolIds));   // rôles additionnels hors de vos droits : affichés, jamais retirés
$ini=e(mb_strtoupper(implode('',array_map(fn($w)=>mb_substr($w,0,1),array_slice(preg_split('/\s+/',trim($t['name'])),0,2))))); ?>
<p class="back-link"><a href="?r=users">← Utilisateurs</a></p>
<div class="page-head us-head"><div class="us-id"><span class="cl-av us-av" aria-hidden="true"><?=$ini?></span><div><h1><?=e($t['name'])?> <span class="badge <?=$t['active']?'ok':'off'?>"><?=$t['active']?'Actif':'Inactif'?></span></h1>
<p class="cl-sub"><?=e($t['email'])?><?php if(has_persons()): ?> · <?=$phone!==''?'<a href="tel:'.e(str_replace(' ','',$phone)).'">'.e($phone).'</a>':'<span class="muted">téléphone à renseigner</span>'?><?php endif ?> ·<span class="badge navy"><?=e($roleNames[$t['role_id']]??'')?></span><?php foreach($extraIds as $rid): ?> <span class="badge"><?=e($roleNames[$rid]??'')?></span><?php endforeach ?></p></div></div>
<div class="cl-actions"><a class="btn ghost dark" href="#roles">Rôles et droits</a></div></div>
<?php if($ro): ?><p class="notice">Lecture seule : ce compte dispose de droits que vous n’avez pas. Seul un administrateur qui détient au moins ces droits peut le modifier, changer son mot de passe ou le désactiver.</p><?php endif ?>
<div class="row top">
<form method="post" class="card grow" id="profil"><h2>Profil et droits</h2><?=field()?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=e($t['id'])?>"><fieldset class="us-ro"<?=$ro?' disabled':''?>>
<label>Nom<input name="name" value="<?=e($t['name'])?>" required></label>
<?php if(has_persons()): ?><input type="hidden" name="person_id" value="" data-person-id><label>Téléphone <small>(obligatoire)</small><input name="phone" value="<?=e($phone)?>" required data-phone-lookup="user" data-self-person="<?=e((int)$t['person_id'])?>" inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00"></label>
<?php if($phone==='' && !$ro): ?><p class="notice">Ce compte n’a pas encore de téléphone : il est exigé à la prochaine modification.</p><?php endif ?>
<?php if(!$ro): ?><label>Motif du changement de numéro <small>(si vous remplacez le numéro)</small><input name="phone_reason" maxlength="255"></label><?php endif; else: ?><label>Téléphone <small>(indisponible : base de données à mettre à jour, migration 014)</small><input type="tel" disabled placeholder="+227 90 00 00 00"></label><?php endif ?><label>E-mail<input type="email" name="email" value="<?=e($t['email'])?>" required></label>
<label>Rôle<?php if($ro): ?><input value="<?=e($roleNames[(int)$t['role_id']]??'')?>" disabled><?php elseif($self): ?><input value="<?=e($me['role_name'])?>" disabled><small>Vous ne pouvez pas modifier votre propre rôle.</small><?php else: ?><select name="role_id">
<?php $inList=false; foreach($roles as $x): $inList=$inList||$x['id']==$t['role_id']; ?><option value="<?=e($x['id'])?>"<?=$x['id']==$t['role_id']?' selected':''?>><?=e($x['name'])?></option><?php endforeach ?>
<?php if(!$inList): ?><option value="<?=e($t['role_id'])?>" selected>(rôle actuel, hors de vos droits)</option><?php endif ?></select><?php endif ?></label>
<label>Agence<?php if($self||!$super): ?><input value="<?=e(array_column($agencies,'name','id')[$t['agency_id']]??$me['agency'])?>" disabled><?php else: ?><select name="agency_id"><?php foreach($agencies as $x): ?><option value="<?=e($x['id'])?>"<?=$x['id']==$t['agency_id']?' selected':''?>><?=e($x['name'])?></option><?php endforeach ?></select><?php endif ?></label>
<label>Département<select name="department_id"><option value="0">Aucun</option><?php foreach($depts as $x): ?><option value="<?=e($x['id'])?>"<?=$x['id']==$t['department_id']?' selected':''?>><?=e($x['name'])?></option><?php endforeach ?></select></label>
<?php if(!$ro): ?><label>Nouveau mot de passe <small>(laisser vide pour ne pas changer, <?=e($pwMin)?> caractères min.)</small><input type="password" name="password" autocomplete="new-password"></label><?php endif ?>
</fieldset><?php if(!$ro): ?><button>Enregistrer</button><?php endif ?></form>
<section class="card"><h2>Sécurité</h2>
<p><?=count($sessions)?> session(s) active(s). <?=e($history)?> opération(s) historique(s).</p>
<?php if(!$self && !$ro && has_pw_reset()): ?>
<?php if($pending): ?><p class="notice">Mot de passe oublié : demande reçue le <?=e($pending['created_at'])?><?=$pending['requested_ip']?' depuis '.e($pending['requested_ip']):''?>.</p><?php endif ?>
<?php if($resetLink): ?><div class="reset-box"><p><b><?=$resetLink['mailed']?'Lien envoyé à '.e($t['email']):'Lien à transmettre à l’utilisateur'?></b><br><small>Valable jusqu’à <?=e($resetLink['until'])?>, utilisable une seule fois. Il ne sera plus affiché après cette page.</small></p>
<div class="copy-row"><input id="reset-url" value="<?=e($resetLink['url'])?>" readonly aria-label="Lien de réinitialisation"><button type="button" class="navy" data-copy="reset-url" data-done="Copié ✓">Copier</button></div></div><?php endif ?>
<form method="post" class="mb"><?=field()?><input type="hidden" name="action" value="reset_link"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="<?=$pending?'':'ghost dark'?>"><?=$pending?'Générer le lien demandé':'Générer un lien de réinitialisation'?></button></form>
<?php if($pending): ?><form method="post" class="mb"><?=field()?><input type="hidden" name="action" value="reset_dismiss"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="ghost dark">Classer la demande sans suite</button></form><?php endif ?>
<?php endif ?>
<?php if(!$self && !$ro): ?>
<form method="post"><?=field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="back" value="user"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="navy"><?=$t['active']?'Désactiver le compte':'Réactiver le compte'?></button></form>
<?php if($sessions): ?><form method="post" class="mt"><?=field()?><input type="hidden" name="action" value="logout_all"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="ghost dark">Fermer ses sessions</button></form><?php endif ?>
<?php if($history===0): ?><form method="post" class="mt"><?=field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($t['id'])?>"><label class="check"><input type="checkbox" required> Confirmer la suppression définitive</label><button>Supprimer</button></form>
<?php else: ?><p><small>Suppression impossible : le compte a un historique. La désactivation conserve les données.</small></p><?php endif ?>
<?php endif ?>
<?php if(can('audit.view')): ?><p><a href="?r=audit&amp;user=<?=e($t['id'])?>">Voir toute son activité</a></p><?php endif ?></section></div><script src="<?=e(asset('forms.js'))?>" defer></script>
<section class="card wide" id="roles" aria-labelledby="us-roles-t"><h2 id="us-roles-t">Rôles et droits <small><?=e(count($eff))?> permission(s) au total</small></h2>
<div class="us-roles-grid"><div>
<h3 class="us-h3">Rôle principal</h3><p><span class="badge navy"><?=e($roleNames[$t['role_id']]??'')?></span><?php if(!$ro && !$self): ?> <small class="muted">modifiable dans « Profil et droits » ci-dessus</small><?php endif ?></p>
<h3 class="us-h3">Rôles additionnels</h3>
<?php if(!$multi): ?><p class="notice">Rôles multiples indisponibles : la base de données doit d’abord être mise à jour (migration 024).</p>
<?php elseif($self||$ro): ?><p><?=$extraIds?implode(' ',array_map(fn($rid)=>'<span class="badge">'.e($roleNames[$rid]??'').'</span>',$extraIds)):'<small class="muted">Aucun.</small>'?></p><p><small class="muted"><?=$self?'Vous ne pouvez pas modifier vos propres rôles.':'Lecture seule : rôles gérés par un administrateur habilité.'?></small></p>
<?php else: ?><form method="post" class="us-extra-form"><?=field()?><input type="hidden" name="action" value="roles"><input type="hidden" name="id" value="<?=e($t['id'])?>">
<div class="us-checks"><?php foreach($extraPool as $x): if((int)$x['id']===(int)$t['role_id']) continue; ?><label class="check"><input type="checkbox" name="extra_roles[]" value="<?=e($x['id'])?>"<?=in_array((int)$x['id'],$extraIds,true)?' checked':''?>> <?=e($x['name'])?></label><?php endforeach ?>
<?php foreach($locked as $rid): ?><label class="check us-locked" title="Hors de vos droits : seul un administrateur habilité peut le retirer"><input type="checkbox" checked disabled> <?=e($roleNames[$rid]??'')?></label><?php endforeach ?></div>
<button class="navy">Enregistrer les rôles</button></form><?php endif ?>
<?php if($canRoles): ?><p><a href="?r=roles&amp;id=<?=e($t['role_id'])?>">Modifier les permissions du rôle principal</a></p><?php endif ?></div>
<div><h3 class="us-h3">Permissions obtenues</h3>
<?php if(!$byMod): ?><p class="empty-state">Aucune permission : ce compte ne voit que le tableau de bord.</p><?php else: ?><div class="pf-perms"><?php foreach($byMod as $m=>$ps): ?>
<div><h3><?=e($MODS[$m]??ucfirst($m))?></h3><ul><?php foreach($ps as $p): $src=array_map('intval',explode(',',$p['src'])); ?><li><?=e($p['label'])?><?php if(count($extraIds)): ?> <small class="muted">· <?=e(implode(', ',array_map(fn($i)=>$roleNames[$i]??'',$src)))?></small><?php endif ?></li><?php endforeach ?></ul></div><?php endforeach ?></div><?php endif ?></div></div></section>

<section class="card wide"><h2>Activité récente</h2><div class="scroll"><table><tr><th>Date<th>Action<th>Détail<th>IP</tr>
<?php foreach($activity as $l): ?><tr><td><?=e($l['created_at'])?><td><?=e($l['action'])?><td><?=e($l['details'])?><td><?=e($l['ip'])?></tr><?php endforeach ?>
<?php if(!$activity): ?><tr><td colspan="4">Aucune activité.</tr><?php endif ?></table></div></section>

<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
