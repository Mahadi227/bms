<?php /* Bon de réception BR (020) : actions (validation, annulation motivée) puis document imprimable (logo, n°, date, statut, lots, coûts, signatures). */
$st=$rc['status']; $total=array_sum(array_map(fn($i)=>(float)$i['qty']*(float)$i['unit_cost'],$items));
$dh=['title'=>'BON DE RÉCEPTION','no'=>$rc['number'],'date'=>$rc['received_on'],'extra'=>'<p>Statut : <b>'.e($st).'</b></p>'.($rc['supplier_ref']?'<p>BL fournisseur : <b>'.e($rc['supplier_ref']).'</b></p>':'')]; ?>
<?php if(!$print): ?><h1>Réception <?=e($rc['number'])?> <span class="badge<?=$st==='Validée'?' ok':($st==='Annulée'?' off':'')?>"><?=e($st)?></span></h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<?php if($canRec && $st==='Brouillon'): ?><section class="card wide"><h2>Actions</h2><p class="hint">Vérifiez les quantités et les coûts : la validation fait entrer le stock et recalcule le coût moyen pondéré. Elle est définitive.</p>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($rc['id'])?>"><input type="hidden" name="action" value="validate"><button class="navy">Valider la réception</button></form>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($rc['id'])?>"><input type="hidden" name="action" value="cancel"><input name="reason" required maxlength="255" placeholder="Motif d’annulation" aria-label="Motif d’annulation"><button class="danger">Annuler</button></form></section><?php endif ?><?php endif ?>
<section class="paper">
<?php require __DIR__.'/_doc_head.php'; ?>
<div class="paper-line"><span class="paper-lbl">Origine :</span><div class="paper-box"><b><?=e($rc['supplier']??$rc['source'])?></b><?=$rc['supplier']?' <small>('.e($rc['source']).')</small>':''?><?=$rc['sphone']?' · '.e($rc['sphone']):''?></div></div>
<table class="paper-table"><tr><th>Code</th><th>Désignation</th><th>Lot</th><th>Péremption</th><th class="num">Quantité</th><th class="num">Coût unitaire</th><th class="num">Montant</th></tr>
<?php foreach($items as $i): ?><tr><td><?=e($i['code'])?></td><td><?=e($i['name'])?></td><td><?=e($i['lot_number']??'')?></td><td><?=e($i['expiry_date']??'')?></td><td class="num"><?=e(stock_fmt($i['qty']).' '.$i['unit'])?></td><td class="num"><?=fcfa((int)round((float)$i['unit_cost']))?></td><td class="num"><?=fcfa((int)round((float)$i['qty']*(float)$i['unit_cost']))?></td></tr><?php endforeach ?>
<tr><th colspan="6">TOTAL</th><th class="num total-cell"><?=fcfa((int)round($total))?></th></tr></table>
<?php if($rc['notes']): ?><p class="paper-note">Observations : <?=e($rc['notes'])?></p><?php endif ?>
<p class="paper-note">Saisie par <?=e($rc['creator'])?> le <?=e(substr($rc['created_at'],0,16))?><?=$rc['validator']?' · validée par <b>'.e($rc['validator']).'</b> le '.e(substr($rc['validated_at'],0,16)):''?><?=$rc['canceller']?' · annulée par '.e($rc['canceller']).' : '.e($rc['cancel_reason']):''?></p>
<div class="paper-signs three"><p class="paper-signs-title">SIGNATURES</p><div>Livreur / fournisseur</div><div>Magasinier<?=$rc['validator']?'<br><small>'.e($rc['validator']).'</small>':''?></div><div>Responsable</div></div>
<?php require __DIR__.'/_doc_foot.php'; ?>
</section>
<p class="no-print"><?php if($print): ?><button class="navy" data-print>Imprimer</button> <a href="?r=stock_receipt&amp;id=<?=e($rc['id'])?>">Retour au bon</a><?php else: ?><a class="btn navy" href="?r=stock_receipt&amp;id=<?=e($rc['id'])?>&amp;format=print">Version imprimable</a> <a href="?r=stock_receipts">Réceptions</a><?php endif ?></p>
<?php if($print): ?><script src="<?=e(asset('print.js'))?>" defer></script><?php endif ?>
