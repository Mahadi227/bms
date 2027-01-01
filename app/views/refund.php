<?php /* Remboursement (021) : détail, validation (jamais par le demandeur), versement (permission spécifique, caisse ouverte), annulation motivée, pièce RB imprimable, historique. */
$st=$x['status']; $id=$x['id']; $hid=fn($a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">';
$dh=['title'=>'PIÈCE DE REMBOURSEMENT','no'=>$x['number']??'—','date'=>substr((string)($x['disbursed_at']??$x['requested_at']),0,10),'extra'=>'<p>Statut : <b>'.e(REFUND_LABELS[$st]??$st).'</b></p><p>Reçu d’origine : <b>'.e($x['receipt_no']).'</b></p>'];
if($print): ?><section class="paper"><?php require __DIR__.'/_doc_head.php'; ?>
<table class="paper-table"><tr><th>Encaissement d’origine</th><th>Date</th><th>Mode</th><th class="num">Montant remboursé</th></tr>
<tr><td><?=e($x['receipt_no'])?> (<?=fcfa($x['pamount'])?>)</td><td><?=e(substr($x['pdate'],0,10))?></td><td><?=e($x['method'])?><?=$x['reference']?' – '.e($x['reference']):''?></td><td class="num total-cell"><?=fcfa($x['amount'])?></td></tr></table>
<p class="paper-note">Arrêté à la somme de <b><?=e(ucfirst(amount_words((int)$x['amount'])))?> francs CFA</b>. Motif : <?=e($x['reason'])?></p>
<p class="paper-note">Demandé par <?=e($x['requester'])?> · validé par <?=e($x['decider']??'—')?> · versé par <?=e($x['disburser']??'—')?> le <?=e(substr((string)$x['disbursed_at'],0,16))?> · agence <?=e($x['agency'])?></p>
<div class="paper-signs three"><p class="paper-signs-title">SIGNATURES</p><div>Caissier<?=$x['disburser']?'<br><small>'.e($x['disburser']).'</small>':''?></div><div>Responsable financier<?=$x['decider']?'<br><small>'.e($x['decider']).'</small>':''?></div><div>Bénéficiaire – reçu</div></div>
<?php require __DIR__.'/_doc_foot.php'; ?></section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=refund&amp;id=<?=e($id)?>">Retour</a></p><script src="<?=e(asset('print.js'))?>" defer></script>
<?php return; endif ?>
<h1>Remboursement #<?=e($id)?><?=$x['number']?' – '.e($x['number']):''?> <span class="badge<?=$st==='Remboursé'?' ok':(in_array($st,['Refusé','Annulé'],true)?' off':'')?>"><?=e(REFUND_LABELS[$st]??$st)?></span></h1>
<?php if(can('finance.view')) require __DIR__.'/_fin_nav.php'; ?>
<?php if(!$on): ?><p class="flash">Les remboursements sont désactivés : aucune action n’est possible hormis l’annulation.</p><?php endif ?>
<section class="card wide"><dl class="fiche-sum"><dt>Encaissement d’origine</dt><dd><a href="?r=receipt&amp;id=<?=e($x['payment_id'])?>"><?=e($x['receipt_no'])?></a> · <?=fcfa($x['pamount'])?> <?=e($x['pmethod'])?> le <?=e(substr($x['pdate'],0,16))?></dd>
<dt>Montant demandé</dt><dd><b><?=fcfa($x['amount'])?></b> <small>(encore remboursable sur ce reçu : <?=fcfa($avail)?>)</small></dd><dt>Motif</dt><dd><?=e($x['reason'])?></dd>
<dt>Demandé par</dt><dd><?=e($x['requester'])?> le <?=e(substr($x['requested_at'],0,16))?></dd>
<?php if($x['decider']): ?><dt>Décision</dt><dd><?=e($x['decider'])?> le <?=e(substr((string)$x['decided_at'],0,16))?><?=$x['decision_note']?' : '.e($x['decision_note']):''?></dd><?php endif ?>
<?php if($x['disburser']): ?><dt>Versé</dt><dd><?=e($x['disburser'])?> le <?=e(substr($x['disbursed_at'],0,16))?> · <?=e($x['method'])?><?=$x['reference']?' ('.e($x['reference']).')':''?></dd><?php endif ?></dl></section>
<section class="card wide"><h2>Actions</h2>
<?php if($on && $st==='Demandé' && can('refund.approve')): ?><?php if($mine): ?><p class="hint">Vous êtes le demandeur : la validation revient à un autre responsable habilité.</p><?php else: ?>
<form method="post" class="inline"><?=$hid('approve')?><input name="note" maxlength="255" placeholder="Observation" aria-label="Observation"><button class="navy">Valider</button></form>
<form method="post" class="inline"><?=$hid('refuse')?><input name="note" required maxlength="255" placeholder="Motif du refus" aria-label="Motif du refus"><button class="danger">Refuser</button></form><?php endif ?><?php endif ?>
<?php if($on && $st==='Approuvé' && can('refund.disburse')): ?><?php if(!$sess): ?><p class="hint">Ouvrez votre caisse pour verser ce remboursement.</p><?php else: ?>
<form method="post" class="inline"><?=$hid('disburse')?><select name="method" aria-label="Moyen de remboursement"><?php foreach($methods as $m): ?><option<?=$m===$x['pmethod']?' selected':''?>><?=e($m)?></option><?php endforeach ?></select><input name="reference" maxlength="60" placeholder="Référence (hors espèces)" aria-label="Référence"><button class="navy">Verser le remboursement</button></form><?php endif ?><?php endif ?>
<?php if(in_array($st,['Demandé','Approuvé'],true) && ($mine || can('refund.approve'))): ?><form method="post" class="inline"><?=$hid('cancel')?><input name="note" required maxlength="255" placeholder="Motif d’annulation" aria-label="Motif d’annulation"><button class="ghost dark">Annuler la demande</button></form><?php endif ?>
<?php if($st==='Remboursé'): ?><p><a class="btn navy" href="?r=refund&amp;id=<?=e($id)?>&amp;format=print">Pièce de remboursement <?=e($x['number'])?></a></p><?php endif ?></section>
<section class="card wide"><h2>Historique</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Action<th>Détail</tr>
<?php foreach($history as $h): ?><tr><td><?=e($h['created_at'])?><td><?=e($h['name']??'')?><td><?=e($h['action'])?><td><?=e($h['details'])?></tr><?php endforeach ?></table></div></section>
<p><a href="?r=refunds">Tous les remboursements</a></p>
