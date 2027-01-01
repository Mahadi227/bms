<?php /* Bon de sortie – modèle papier BMS : « Doit », désignation / quantités, signatures RP commercial et administratif, assistance de direction, client.
   Sortie sur demande (017) : quantités demandées et sorties, demandeur, service, valideur et statut de la demande. */
$dh=['title'=>'BON DE SORTIE','no'=>$x['number'],'date'=>substr($x['created_at'],0,10),'extra'=>$x['mnum']?'<p>Demande : <b>'.e($x['mnum']).'</b></p><p>Statut : <b>'.e(sr_label($x['mstatus'])).'</b></p>':'<p>Statut : <b>Sortie effectuée</b></p>'];
$doit=($x['beneficiary']??'')?:($x['customer']??'—'); ?>
<section class="paper">
<?php require __DIR__.'/_doc_head.php'; ?>
<div class="paper-line"><span class="paper-lbl">Doit :</span><div class="paper-box"><b><?=e($doit)?></b><?=($x['beneficiary_category']??'')?' <small>('.e($x['beneficiary_category']).')</small>':''?></div></div>
<table class="paper-table"><tr><th>Désignation</th><?php if($asked): ?><th class="num">Demandées</th><?php endif ?><th class="num">Quantités<?=$asked?' sorties':''?></th></tr>
<?php foreach($items as $i): ?><tr><td><?=e($i['name'])?> <small><?=e($i['code'])?></small></td><?php if($asked): ?><td class="num"><?=e(isset($asked[$i['id']])?$asked[$i['id']]+0:'—')?></td><?php endif ?><td class="num"><?=e($i['qty']+0)?> <?=e($i['unit'])?></td></tr><?php endforeach ?>
<?php for($k=count($items);$k<4;$k++): ?><tr class="blank"><td>&nbsp;</td><?=$asked?'<td></td>':''?><td></td></tr><?php endfor ?></table>
<p class="paper-note">Motif : <?=e($x['justification'])?><?php if($x['pnum']): ?> · Bon de production <?=e($x['pnum'])?><?php endif ?><?php if($x['mnum']): ?> · demande <?=e($x['mnum'])?> (<?=e($x['requester'])?><?=$x['dept']?', '.e($x['dept']):''?>)<?php endif ?><?=$x['validator']?' · validée par '.e($x['validator']):''?> · délivré par <?=e($x['issuer'])?> le <?=e($x['created_at'])?></p>
<?php if($x['observations']??''): ?><p class="paper-note">Observations : <?=e($x['observations'])?></p><?php endif ?>
<div class="paper-signs three"><p class="paper-signs-title">SIGNATURES</p><div>RP Commercial et administratif</div><div>Assistance de direction</div><div>Client</div></div>
<?php require __DIR__.'/_doc_foot.php'; ?>
</section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a class="btn navy" href="?r=stock_exit&amp;id=<?=e($x['id'])?>&amp;format=pdf">PDF</a> <?php if($x['mid']): ?><a href="?r=stock_request&amp;id=<?=e($x['mid'])?>">Demande <?=e($x['mnum'])?></a> · <?php endif ?><?php if($x['pid']): ?><a href="?r=production&amp;id=<?=e($x['pid'])?>">Bon de production</a> · <?php endif ?><a href="?r=stock_exits">Bons de sortie</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
