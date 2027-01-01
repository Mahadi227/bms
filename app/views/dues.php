<?php $form=function(string $kind,array $x,string $tok){ $due=$x['total']-$x['paid']; ?>
<form method="post" class="inline"><?=field()?><input type="hidden" name="kind" value="<?=$kind?>"><input type="hidden" name="id" value="<?=e($x['id'])?>"><input type="hidden" name="token" value="<?=e($tok)?>">
<input name="amount" inputmode="numeric" value="<?=e($due)?>" size="8" aria-label="Montant"><select name="method" aria-label="Moyen"><?php foreach(pay_methods() as $m): ?><option><?=e($m)?></option><?php endforeach ?></select>
<input name="reference" placeholder="Référence" size="10" maxlength="60" aria-label="Référence"><button class="navy">Encaisser</button></form><?php }; ?>
<h1>Soldes à encaisser</h1>
<?php if(!can('payments.record') && can_collect()): ?><p class="hint">Encaissement à l’accueil limité à <b><?=fcfa(collect_limit())?></b> par dossier, paiements déjà reçus compris. Au-delà, orientez le client vers la caisse.</p><?php endif ?>
<?php if(!$sess): ?><p class="flash">Ouvrez votre caisse (<a href="?r=register">Gestion de caisse</a>) pour encaisser.</p><?php endif ?>
<form method="get" class="row filters"><input type="hidden" name="r" value="dues"><label class="grow">Client, téléphone ou n° de devis<input name="s" value="<?=e(get('s'))?>"></label><label><button class="navy">Rechercher</button></label></form>
<section class="card wide"><h2>Commandes (devis acceptés) non soldées</h2><div class="scroll"><table><tr><th>Dossier<th>Client<th>Statut<th>Total<th>Payé<th>Reste<th></tr>
<?php foreach($quotes as $x): ?><tr><td><a href="?r=quote&amp;id=<?=e($x['id'])?>"><?=e($x['number']??('#'.$x['id']))?></a><td><?=e($x['customer'])?> <small><?=e($x['phone']??'')?></small><td><?=e($x['status'])?><td><?=fcfa($x['total'])?><td><?=fcfa($x['paid'])?><td><b><?=fcfa($x['total']-$x['paid'])?></b><td><?php if($sess) $form('quote',$x,$tokens["quote-{$x['id']}"]); ?></tr><?php endforeach ?>
<?php if(!$quotes): ?><tr><td colspan="7">Aucun dossier à encaisser.</tr><?php endif ?></table></div></section>
<section class="card wide"><h2>Ventes comptoir partiellement payées</h2><div class="scroll"><table><tr><th>Vente<th>Client<th>Date<th>Total<th>Payé<th>Reste<th></tr>
<?php foreach($sales as $x): ?><tr><td>#<?=e($x['id'])?><td><?=e($x['customer'])?> <small><?=e($x['phone']??'')?></small><td><?=e($x['created_at'])?><td><?=fcfa($x['total'])?><td><?=fcfa($x['paid'])?><td><b><?=fcfa($x['total']-$x['paid'])?></b><td><?php if($sess) $form('sale',$x,$tokens["sale-{$x['id']}"]); ?></tr><?php endforeach ?>
<?php if(!$sales): ?><tr><td colspan="7">Aucune vente en attente de solde.</tr><?php endif ?></table></div></section>
