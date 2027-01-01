<?php /* Établir un bon de livraison depuis une commande : quantités prévues dans la limite du reste à livrer. */ ?>
<h1>Nouveau bon de livraison</h1>
<p>Commande <a href="?r=quote&amp;id=<?=e($qt['id'])?>"><b><?=e(qnum($qt))?></b></a> · <?=e($qt['customer'])?> · statut <?=e($qt['status'])?></p>
<?php if(!array_filter($rem,fn($l)=>$l['remaining']>0)): ?><p class="flash">Tout le commandé est déjà prévu ou livré sur d’autres bons.</p><?php else: ?>
<section class="card wide paper-form"><form method="post"><?=field()?><input type="hidden" name="quote_id" value="<?=e($qt['id'])?>">
<?php $fv=[]; require __DIR__.'/_delivery_form.php'; ?>
<div class="paper-actions"><button class="navy">Établir le bon (brouillon)</button></div></form></section><?php endif ?>
<p><a href="?r=delivery_notes">Bons de livraison</a></p>
