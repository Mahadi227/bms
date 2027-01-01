<?php $due=max(0,$inv['total']-$paid); ?>
<section class="card wide doc"><h1><?=e($company)?></h1><p><small><?=e(setting('company.address'))?> · <?=e(setting('company.phone'))?></small></p>
<h2>Facture <?=e($inv['number'])?></h2>
<?php if($cancelled): ?><p class="badge off">VENTE ANNULÉE – facture sans effet</p><?php endif ?>
<p>Date : <?=e(substr($inv['created_at'],0,10))?> · <?=e($inv['agency'])?> · établie par <?=e($inv['author'])?><?=$inv['qnum']?'<br>Commande '.e($inv['qnum']):''?></p>
<p>Client : <b><?=e($inv['customer']??'Client comptoir')?></b><?=$inv['phone']?' · '.e($inv['phone']):''?><?=$inv['address']?'<br>'.e($inv['address']):''?></p>
<table><tr><th>Désignation<th>Qté<th>PU HT<th>Total HT</tr><?php foreach($items as $i): ?><tr><td><?=e($i['label'])?><td><?=e($i['qty'])?><td><?=fcfa($i['unit_price'])?><td><?=fcfa($i['qty']*$i['unit_price'])?></tr><?php endforeach ?>
<tr><td colspan="3">Sous-total HT<td><?=fcfa($inv['subtotal'])?></tr><?php if($inv['discount']): ?><tr><td colspan="3">Remise<td>−<?=fcfa($inv['discount'])?></tr><?php endif ?>
<?php if($inv['tax']): ?><tr><td colspan="3"><?=e(tax_label())?> <?=e((float)$inv['tax_rate'])?> %<td><?=fcfa($inv['tax'])?></tr><?php endif ?>
<tr><td colspan="3"><b>Total TTC</b><td><b><?=fcfa($inv['total'])?></b></tr></table>
<h3>Règlements</h3><table><tr><th>Reçu<th>Date<th>Mode<th>Montant</tr><?php foreach($pays as $x): ?><tr><td><?=e($x['receipt_no'])?><td><?=e($x['created_at'])?><td><?=e($x['method'])?><td><?=fcfa($x['amount'])?></tr><?php endforeach ?></table>
<p class="total">Statut : <?=e(pay_status((int)$inv['total'],$paid))?> · Reste dû : <?=fcfa($due)?></p>
<p><small>Le statut de paiement est calculé à partir des encaissements enregistrés ; il ne peut pas être saisi manuellement.</small></p></section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a class="btn navy" href="?r=invoice&amp;id=<?=e($inv['id'])?>&amp;format=pdf">PDF</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
