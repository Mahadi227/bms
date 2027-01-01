<?php /* Utilisateurs : confirmation de suppression (action « delete » du module users). Seul un compte jamais utilisé peut être supprimé ; sinon on propose la désactivation, qui conserve l'historique. */
$ini=fn($n)=>mb_strtoupper(implode('',array_map(fn($w)=>mb_substr($w,0,1),array_slice(preg_split('/\s+/u',trim($n))?:[],0,2))));
$file='?r=user&amp;id='.e($t['id']); ?>
<p class="back-link"><a href="?r=users">← Utilisateurs</a></p>
<h1>Supprimer un compte</h1>

<section class="card us-del" aria-labelledby="usd-t">
 <div class="us-id"><span class="cl-av us-av" aria-hidden="true"><?=e($ini($t['name']))?></span><div>
  <h2 id="usd-t"><?=e($t['name'])?> <span class="badge <?=$t['active']?'ok':'off'?>"><?=$t['active']?'Actif':'Désactivé'?></span></h2>
  <p class="muted"><?=e($t['email'])?> · <?=e($agency)?></p>
  <p class="us-roles"><span class="badge navy"><?=e($roleNames[(int)$t['role_id']]??'')?></span><?php foreach($extraIds as $rid): ?><span class="badge"><?=e($roleNames[$rid]??'')?></span><?php endforeach ?></p>
 </div></div>

<?php if($self): ?>
 <p class="notice">Vous ne pouvez pas supprimer votre propre compte.</p>
 <div class="visit-actions"><a class="btn ghost dark" href="?r=users">Retour à la liste</a></div>
<?php elseif(!$rights): ?>
 <p class="notice">Suppression non autorisée : ce compte dispose de droits que vous n’avez pas. Seul un administrateur habilité peut le supprimer.</p>
 <div class="visit-actions"><a class="btn ghost dark" href="?r=users">Retour à la liste</a></div>
<?php elseif($history>0): ?>
 <p class="notice">Ce compte ne peut pas être supprimé : il a <?=e($history)?> opération(s) enregistrée(s) (connexions, ventes, paiements…). Pour lui retirer l’accès tout en gardant l’historique, désactivez-le.</p>
 <div class="visit-actions"><a class="btn ghost dark" href="<?=$file?>">Voir la fiche</a>
 <?php if($t['active']): ?><form method="post" action="?r=users"><?=field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="navy">Désactiver le compte</button></form><?php endif ?></div>
<?php else: ?>
 <p class="hint">Ce compte n’a jamais été utilisé : il peut être supprimé définitivement. Cette action est tracée dans le journal et ne peut pas être annulée.</p>
 <form method="post" action="?r=users" class="us-del-form"><?=field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($t['id'])?>"><input type="hidden" name="back" value="user_delete">
  <label class="check"><input type="checkbox" required> Je confirme la suppression définitive du compte de <?=e($t['name'])?></label>
  <div class="visit-actions"><a class="btn ghost dark" href="?r=users">Annuler</a><button>Supprimer définitivement</button></div>
 </form>
<?php endif ?>
</section>
