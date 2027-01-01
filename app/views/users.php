<?php /* Utilisateurs : liste filtrable du périmètre (lecture), activation rapide. CRUD : créer (r=user_new), voir et modifier (r=user), activer/désactiver, supprimer avec confirmation (r=user_delete) ; chaque bouton n’apparaît que si l’action sera acceptée. */
$s=trim(get('q')); $st=get('status'); $rf=(int)get('role');
$ini=function(string $n){ $w=preg_split('/\s+/u',trim($n))?:['?']; return mb_strtoupper(mb_substr($w[0],0,1).(count($w)>1?mb_substr(end($w),0,1):'')); };
$day=function(?string $d){ if(!$d) return 'Jamais'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui '.date('H:i',$t):date('d/m/Y H:i',$t); };
$qs=fn(array $x)=>'?r=users'.(($q=http_build_query(array_filter(array_merge(['q'=>$s,'role'=>$rf?:''],$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$n=(int)$stats['total']; ?>
<div class="page-head cl-head"><div><h1>Utilisateurs</h1><p class="cl-sub"><?=e($n)?> compte<?=$n>1?'s':''?> · <?=e((int)$stats['actifs'])?> actif<?=(int)$stats['actifs']>1?'s':''?> · <?=e((int)$stats['inactifs'])?> désactivé<?=(int)$stats['inactifs']>1?'s':''?></p></div>
<div class="cl-actions"><?php if(can('roles.manage')): ?><a class="btn ghost dark" href="?r=roles">Rôles et permissions</a><?php endif ?><a class="btn" href="?r=user_new">+ Nouvel utilisateur</a></div></div>

<div class="row"><div class="card kpi"><span>Comptes</span><b><?=e($n)?></b><small>Dans votre périmètre</small></div><div class="card kpi"><span>Actifs</span><b><?=e((int)$stats['actifs'])?></b><small>Peuvent se connecter</small></div>
<div class="card kpi"><span>Désactivés</span><b><?=e((int)$stats['inactifs'])?></b><small>Historique conservé</small></div><div class="card kpi<?=(int)$stats['jamais']?' warn':''?>"><span>Jamais connectés</span><b><?=e((int)$stats['jamais'])?></b><small>Aucune connexion enregistrée</small></div></div>

<section class="card wide cl-card">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="users"><?php if($st!==''): ?><input type="hidden" name="status" value="<?=e($st)?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input name="q" type="search" value="<?=e($s)?>" placeholder="<?=$tel?'Nom, e-mail ou téléphone':'Nom ou e-mail'?>"></label>
 <label class="cl-owner"><span class="sr-only">Rôle</span><select name="role"><option value="">Tous les rôles</option><?php foreach($allRoles as $x): ?><option value="<?=e($x['id'])?>"<?=$rf===(int)$x['id']?' selected':''?>><?=e($x['name'])?></option><?php endforeach ?></select></label>
 <button class="navy">Rechercher</button>
 <?php if($filtered): ?><a class="cl-reset" href="?r=users">Effacer les filtres</a><?php endif ?>
</form>
<nav class="cl-tabs" aria-label="Statut du compte"><?php foreach([''=>'Tous','1'=>'Actifs','0'=>'Désactivés'] as $k=>$l): ?><a href="<?=$qs(['status'=>$k])?>"<?=$st===(string)$k?' class="on" aria-current="true"':''?>><?=e($l)?></a><?php endforeach ?>
 <span class="cl-count"><?=e(count($users))?> résultat<?=count($users)>1?'s':''?><?=$s!==''?' pour « '.e($s).' »':''?></span></nav>
<?php if(!$users): ?><div class="cl-empty"><b><?=$filtered?'Aucun utilisateur pour ces filtres':'Aucun utilisateur pour le moment'?></b><span><?=$filtered?'Modifiez la recherche ou effacez les filtres.':'Créez le premier compte de votre agence.'?></span><a class="btn small navy" href="?r=user_new">+ Nouvel utilisateur</a></div>
<?php else:
$ic=['view'=>'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>','edit'=>'<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
 'power'=>'<path d="M12 2v10M18.4 6.6a9 9 0 1 1-12.8 0"/>','del'=>'<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/>','tel'=>'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>'];
$svg=fn($k)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$ic[$k].'</svg>'; ?>
<div class="scroll"><table class="cl-table cl-list us-list"><thead><tr><th>Utilisateur<th>Rôles<th>Affectation<th>Statut<th class="us-act-h">Actions</tr></thead><tbody>
<?php foreach($users as $u): $href='?r=user&amp;id='.e($u['id']); $nm=e($u['name']); $extra=$u['extra']?array_map('intval',explode(',',$u['extra'])):[]; ?>
<tr<?=$u['active']?'':' class="us-off"'?>><td><div class="cl-who us-who"><span class="cl-av" aria-hidden="true"><?=e($ini($u['name']))?></span><span>
 <?=$u['view']?'<a class="us-name" href="'.$href.'"><b>'.$nm.'</b></a>':'<b>'.$nm.'</b>'?><small><?=e($u['email'])?></small>
 <?php if($tel): ?><small class="us-tel"><?=$svg('tel')?><?=$u['phone']?'<a href="tel:'.e($u['phone']).'">'.e(phone_display($u['phone'])).'</a>':'<span title="Exigé à la prochaine modification du compte">Téléphone à renseigner</span>'?></small><?php endif ?>
</span></div>
<td class="us-roles"><span class="badge navy" title="Rôle principal"><?=e($u['role_name'])?></span><?php foreach($extra as $rid): ?><span class="badge" title="Rôle additionnel"><?=e($roleNames[$rid]??'')?></span><?php endforeach ?>
<td class="us-two"><b><?=e($u['agency'])?></b><small><?=e($u['dept']??'Sans département')?></small>
<td class="us-two"><span class="badge <?=$u['active']?'ok':'off'?>"><?=$u['active']?'Actif':'Désactivé'?></span><small title="Dernière connexion"><?=$u['last_login']?'Vu '.e(mb_strtolower(mb_substr($day($u['last_login']),0,1)).mb_substr($day($u['last_login']),1)):'Jamais connecté'?></small>
<td class="us-act"><?php if($u['view']): ?><div class="us-btns">
 <a class="us-b" href="<?=$href?>" aria-label="Voir la fiche de <?=$nm?>"><?=$svg('view')?>Voir</a>
 <?php if($u['edit']): ?><a class="us-b us-b-edit" href="<?=$href?>#profil" aria-label="Modifier <?=$nm?>"><?=$svg('edit')?>Modifier</a><?php endif ?>
 <?php if($u['id']!=$me['id'] && $u['edit']): ?><form method="post"><?=field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=e($u['id'])?>"><button class="us-b <?=$u['active']?'us-b-warn':'us-b-ok'?>" aria-label="<?=$u['active']?'Désactiver':'Activer'?> le compte de <?=$nm?>"><?=$svg('power')?><?=$u['active']?'Désactiver':'Activer'?></button></form><?php endif ?>
 <?php if($u['del']): ?><a class="us-b us-b-del" href="?r=user_delete&amp;id=<?=e($u['id'])?>" aria-label="Supprimer le compte de <?=$nm?>" title="Compte jamais utilisé : suppression possible"><?=$svg('del')?>Supprimer</a><?php endif ?>
</div><?php else: ?><small class="muted" title="Compte géré par un administrateur habilité">Non modifiable</small><?php endif ?></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
</section>
