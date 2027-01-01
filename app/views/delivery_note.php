<?php /* Bon de livraison – modèle papier BMS : client, références (commande, BP, BS), désignations, quantités prévues / livrées (sans prix), livreur, réceptionnaire, réserves, signatures. */
$dh=['title'=>'BON DE LIVRAISON','no'=>$d['number'],'date'=>substr($d['delivered_at']??($d['planned_date']??$d['created_at']),0,10),
  'extra'=>'<p>Commande : <b>'.e($d['qnum']??'#'.$d['qid']).'</b></p><p>Statut : <b>'.e(dlv_label($d['status'])).'</b></p>']; ?>
<section class="paper">
<?php require __DIR__.'/_doc_head.php'; ?>
<div class="paper-line"><span class="paper-lbl">Client :</span><div class="paper-box"><b><?=e($d['customer'])?></b><?=$d['beneficiary_category']?' <small>('.e($d['beneficiary_category']).')</small>':''?><?=$d['phone']?' · '.e($d['phone']):''?></div></div>
<?php if($d['address']): ?><div class="paper-line"><span class="paper-lbl">Lieu :</span><div class="paper-box"><?=e($d['address'])?></div></div><?php endif ?>
<table class="paper-table"><tr><th>Désignation</th><th class="num">Prévu</th><th class="num">Livré</th></tr>
<?php foreach($items as $i): ?><tr><td><?=e($i['label'])?></td><td class="num"><?=e($i['qty_planned'])?></td><td class="num"><?=e($i['qty_delivered']??'')?></td></tr><?php endforeach ?>
<?php for($k=count($items);$k<4;$k++): ?><tr class="blank"><td>&nbsp;</td><td></td><td></td></tr><?php endfor ?></table>
<p class="paper-note"><?=e($d['mode']==='retrait'?'Retrait sur place':'Livraison')?><?=$d['pnum']?' · bon de production '.e($d['pnum']):''?><?=$d['xnum']?' · bon de sortie '.e($d['xnum']):''?><?=$d['driver']?' · livreur '.e($d['driver']):''?>
<?=$d['receiver']?' · remis à <b>'.e($d['receiver']).'</b> le '.e(substr($d['delivered_at'],0,16)):''?> · agence <?=e($d['agency'])?></p>
<?php if($d['reserves']): ?><p class="paper-note">Réserves du réceptionnaire : <b><?=e($d['reserves'])?></b></p><?php endif ?>
<?php if($d['observations']): ?><p class="paper-note">Observations : <?=e($d['observations'])?></p><?php endif ?>
<div class="paper-signs three"><p class="paper-signs-title">SIGNATURES</p><div>Livreur<?=$d['driver']?'<br><small>'.e($d['driver']).'</small>':''?></div><div>Assistance de direction</div><div>Réceptionnaire – reçu en bon état<?=$d['receiver']?'<br><small>'.e($d['receiver']).'</small>':''?></div></div>
<?php require __DIR__.'/_doc_foot.php'; ?>
</section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=delivery&amp;id=<?=e($d['id'])?>">Bon <?=e($d['number'])?></a> · <a href="?r=delivery_notes">Bons de livraison</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
