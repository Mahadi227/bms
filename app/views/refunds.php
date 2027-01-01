<?php /* Remboursements (021) : demandes et suivi ; désactivés par défaut. */ ?>
<h1>Remboursements</h1>
<?php if(can('finance.view')) require __DIR__.'/_fin_nav.php'; ?>
<?php if(!$on): ?><p class="flash">Les remboursements sont désactivés (paramètre financier). Les annulations motivées restent la procédure de correction.</p><?php endif ?>
<?php if($on && $canReq): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Demander un remboursement</b> <small>sur un encaissement validé, jamais au-delà du montant encaissé</small></summary>
<form method="post" class="row"><?=field()?><input type="hidden" name="action" value="request"><label>N° de reçu<input name="receipt_no" required maxlength="20" placeholder="RC-AAAA-000000"></label>
<label>Montant (FCFA)<input name="amount" required inputmode="numeric"></label><label class="grow">Motif<input name="reason" required maxlength="255"></label><label><button class="navy">Demander</button></label></form></details><?php endif ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="refunds"><label>Statut<select name="status"><option value="">Tous</option><?php foreach(REFUND_LABELS as $v=>$l): ?><option value="<?=e($v)?>"<?=get('status')===$v?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>Demande<th>N°<th>Date<th>Encaissement<th class="num">Montant<th>Motif<th>Demandeur<th>Statut</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=refund&amp;id=<?=e($x['id'])?>">#<?=e($x['id'])?></a><td><?=e($x['number']??'—')?><td><?=e(substr($x['requested_at'],0,16))?><td><?=e($x['receipt_no'])?> <small><?=e($x['pmethod'])?></small><td class="num"><?=fcfa($x['amount'])?><td><?=e($x['reason'])?><td><?=e($x['requester'])?>
<td><span class="badge<?=$x['status']==='Remboursé'?' ok':(in_array($x['status'],['Refusé','Annulé'],true)?' off':'')?>"><?=e(REFUND_LABELS[$x['status']]??$x['status'])?></span></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucun remboursement.</tr><?php endif ?></table></div></section>
