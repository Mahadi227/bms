<?php /* Bon de livraison (018) : détail, quantités prévues / livrées, actions selon statut et permissions, historique. */
$st=$d['status']; $id=$d['id']; $hid=fn($a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">';
$canRemit=can('delivery.create') && in_array($st,['Validé','En préparation','En cours'],true); ?>
<h1>Bon de livraison <?=e($d['number'])?> <span class="badge<?=$st==='Annulé'?' off':''?>"><?=e(dlv_label($st))?></span></h1>
<p>Commande <a href="?r=quote&amp;id=<?=e($d['qid'])?>"><b><?=e($d['qnum']??'#'.$d['qid'])?></b></a> (<?=e($d['qstatus'])?>) · <?=e($d['customer'])?><?=$d['beneficiary_category']?' <span class="badge">'.e($d['beneficiary_category']).'</span>':''?>
<?=$d['pnum']?' · bon de production <a href="?r=production&amp;id='.e($d['production_id']).'">'.e($d['pnum']).'</a>':''?><?=$d['xnum']?' · bon de sortie <a href="?r=stock_exit&amp;id='.e($d['stock_exit_id']).'">'.e($d['xnum']).'</a>':''?> · établi par <?=e($d['author'])?> le <?=e($d['created_at'])?></p>
<p class="no-print"><a class="btn navy" href="?r=delivery_note&amp;id=<?=e($id)?>">Imprimer le bon</a> <a href="?r=delivery_notes">Bons de livraison</a></p>
<div class="row top"><section class="card grow"><h2>Livraison</h2><dl class="fiche-sum">
<dt>Mode</dt><dd><?=e($d['mode']==='retrait'?'Retrait sur place':'Livraison')?></dd><dt>Date prévue</dt><dd><?=e($d['planned_date']??'—')?></dd>
<dt>Adresse</dt><dd><?=e($d['address']??'—')?></dd><dt>Livreur</dt><dd><?=e($d['driver']??'—')?></dd>
<?php if($d['receiver']): ?><dt>Réceptionnaire</dt><dd><?=e($d['receiver'])?> <small>(remis le <?=e($d['delivered_at'])?><?=$d['deliverer']?' par '.e($d['deliverer']):''?>)</small></dd><?php endif ?>
<?php if($d['reserves']): ?><dt>Réserves</dt><dd><b><?=e($d['reserves'])?></b></dd><?php endif ?>
<?php if($d['observations']): ?><dt>Observations</dt><dd><?=e($d['observations'])?></dd><?php endif ?>
<?php if($d['validator']): ?><dt>Validé par</dt><dd><?=e($d['validator'])?> le <?=e($d['validated_at'])?></dd><?php endif ?>
<?php if($d['confirmer']): ?><dt>Réception confirmée</dt><dd><?=e($d['confirmer'])?> le <?=e($d['confirmed_at'])?></dd><?php endif ?>
<?php if($st==='Annulé'): ?><dt>Annulation</dt><dd><?=e($d['cancel_reason'])?></dd><?php endif ?></dl></section></div>

<section class="card wide"><h2>Articles et prestations</h2>
<?php if($canRemit): ?><form method="post"><?=$hid('deliver')?><?php endif ?>
<div class="scroll"><table><tr><th>Désignation<th class="num">Commandé<th class="num">Prévu<th class="num">Livré</tr>
<?php foreach($items as $i): ?><tr><td><?=e($i['label'])?><td class="num"><?=e($i['ordered'])?><td class="num"><?=e($i['qty_planned'])?>
<td class="num"><?php if($canRemit): ?><input name="delivered[<?=e($i['id'])?>]" inputmode="numeric" size="5" value="<?=e($i['qty_planned'])?>" aria-label="Quantité livrée <?=e($i['label'])?>"><?php else: ?><?=e($i['qty_delivered']??'—')?><?php endif ?></tr><?php endforeach ?></table></div>
<?php if($canRemit): ?><div class="row"><label class="grow">Nom du réceptionnaire<input name="receiver" required maxlength="120"></label><label class="grow">Réserves éventuelles<input name="reserves" maxlength="500" placeholder="Colis abîmé, manquant…"></label><label><button class="navy">Enregistrer la remise</button></label></div></form><?php endif ?>
<div class="row">
<?php if(can('delivery.validate') && $st==='Brouillon'): ?><form method="post"><?=$hid('validate')?><button class="navy">Valider le bon</button></form><?php endif ?>
<?php if(can('delivery.create') && $st==='Validé'): ?><form method="post"><?=$hid('prepare')?><button class="ghost dark">Mettre en préparation</button></form><?php endif ?>
<?php if(can('delivery.create') && in_array($st,['Validé','En préparation'],true) && $d['mode']==='livraison'): ?><form method="post" class="row"><?=$hid('ship')?><?php if(!$d['driver']): ?><input name="driver" maxlength="120" placeholder="Livreur" aria-label="Livreur" required><?php endif ?><button class="ghost dark">Départ en livraison</button></form><?php endif ?>
<?php if(can('delivery.confirm') && in_array($st,['Livré','Livré partiellement'],true)): ?><form method="post"><?=$hid('confirm')?><button class="navy">Confirmer la réception (bon signé)</button></form><?php endif ?>
<?php if(can('delivery.validate') && $st==='Confirmé'): ?><form method="post"><?=$hid('close')?><button class="ghost dark">Clôturer et archiver</button></form><?php endif ?>
</div>
<?php if(can('delivery.validate') && in_array($st,DLV_OPEN,true)): ?><form method="post" class="row"><?=$hid('cancel')?><label class="grow">Motif d’annulation<input name="reason" required maxlength="255"></label><label><button class="danger">Annuler le bon</button></label></form><?php endif ?>
</section>

<?php if($st==='Brouillon' && can('delivery.create')): ?><details class="card wide paper-form"><summary><b>Modifier le brouillon</b></summary><form method="post"><?=$hid('update')?>
<?php $fv=$d; $planned=array_column($items,'qty_planned','quote_item_id'); require __DIR__.'/_delivery_form.php'; ?>
<div class="paper-actions"><button class="navy">Enregistrer</button></div></form></details><?php endif ?>

<section class="card wide"><h2>Historique</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Action<th>Détail</tr>
<?php foreach($history as $h): ?><tr><td><?=e($h['created_at'])?><td><?=e($h['name']??'')?><td><?=e($h['action'])?><td><?=e($h['details'])?></tr><?php endforeach ?></table></div></section>
