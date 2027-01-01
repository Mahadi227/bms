<section class="card wide doc"><div class="row"><div class="grow"><h1><?=e($company)?></h1><p><small><?=e(setting('company.address'))?><br><?=e(setting('company.phone'))?></small></p></div>
<div><h2>DEVIS <?=e(qnum($qt))?></h2><p>Version <?=e($qt['version'])?><br>Date : <?=e(substr($qt['created_at'],0,10))?><br>Valable jusqu’au <?=e($valid)?></p></div></div>
<?php if($draft): ?><p class="flash" role="alert">BROUILLON : document non transmis, sans valeur contractuelle.</p><?php endif ?>
<p>Client : <b><?=e($qt['customer'])?></b> <?=e($qt['phone'])?><br>Votre interlocuteur : <?=e($qt['assignee']??$qt['author'])?></p>
<table><tr><th>Désignation<th>Quantité<th>Prix unitaire HT<th>Total HT</tr><?php foreach($items as $i): ?><tr><td><?=e($i['label'])?><td><?=e($i['qty'])?><td><?=fcfa($i['unit_price'])?><td><?=fcfa($i['qty']*$i['unit_price'])?></tr><?php endforeach ?>
<tr><td colspan="3">Sous-total HT<td><?=fcfa($qt['subtotal'])?></tr><?php if($qt['discount']): ?><tr><td colspan="3">Remise<td>−<?=fcfa($qt['discount'])?></tr><?php endif ?>
<?php if($qt['tax']): ?><tr><td colspan="3"><?=e(tax_label())?> <?=e((float)$qt['tax_rate'])?> %<td><?=fcfa($qt['tax'])?></tr><?php endif ?><tr><th colspan="3">TOTAL<?=$qt['tax']?' TTC':''?><th><?=fcfa($qt['total'])?></tr></table>
<p><small>Bon pour accord (date, signature et cachet du client) :</small></p><p class="sign"></p></section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=quote&amp;id=<?=e($qt['id'])?>">Retour au devis</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
