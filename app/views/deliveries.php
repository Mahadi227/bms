<h1>Retraits et livraisons</h1>
<section class="card wide"><h2>Commandes prêtes</h2><div class="scroll"><table><tr><th>N°<th>Client<th>Téléphone<?php if($amounts): ?><th>Reste dû<?php endif ?><th></tr>
<?php foreach($ready as $q): ?><tr><td><?=e(qnum($q))?><td><?=e($q['customer'])?><td><?=e($q['phone'])?><?php if($amounts): ?><td><?=fcfa(max(0,$q['total']-$q['paid']))?><?php endif ?><td><a href="?r=quote&amp;id=<?=e($q['id'])?>"><?=can('orders.deliver')?'Enregistrer la remise':'Voir'?></a></tr><?php endforeach ?>
<?php if(!$ready): ?><tr><td colspan="5">Aucune commande prête.</tr><?php endif ?></table></div></section>
<section class="card wide"><h2>Remises des 7 derniers jours <small><a href="?r=delivery_notes">tous les bons de livraison</a></small></h2><div class="scroll"><table><tr><th>N°<th>Client<th>Remis à<th>Date<th></tr>
<?php foreach($done as $q): ?><tr><td><a href="?r=quote&amp;id=<?=e($q['id'])?>"><?=e(qnum($q))?></a><td><?=e($q['customer'])?><td><?=e($q['delivered_to'])?><td><?=e($q['delivered_at'])?><td><?php if(!empty($q['did'])): ?><a href="?r=delivery_note&amp;id=<?=e($q['did'])?>">Bon de livraison</a><?php endif ?></tr><?php endforeach ?></table></div></section>
