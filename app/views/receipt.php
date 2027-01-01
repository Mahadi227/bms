<?php $due=max(0,$total-$paidToDate); $a4=$a4??false; $pr=$pr??false; $pv=$R && !$pr;   /* $pv : aperçu (non imprimable, l'impression passe par « Imprimer ») */ ?>
<?php if($R): $rcU='?r=receipt&amp;id='.e($p['id']); ?><div class="no-print rc-tools"><nav class="rc-fmt" aria-label="Format d’impression"><a href="<?=$rcU?>"<?=!$a4?' class="on" aria-current="true"':''?>>Ticket 80 mm</a><a href="<?=$rcU?>&amp;format=a4"<?=$a4?' class="on" aria-current="true"':''?>>Feuille A4</a></nav><small class="muted">PDF : « Imprimer », puis « Enregistrer au format PDF ».</small></div><?php endif ?>
<?php if($R && $a4): require __DIR__.'/_receipt_sheet.php'; $valid=count(array_filter($rlines,fn($x)=>$x['status']==='Validé'))>0; else: ?>
<section class="card ticket thermal<?=$pv?' rc-pv':''?>"><h1><?=e($company)?></h1><p><small><?=e(setting('company.address'))?> · <?=e(setting('company.phone'))?></small></p>
<?php if($R): /* ---------- Reçu centralisé (027) : une opération, une ou plusieurs lignes de paiement ---------- */
  $nOff=count(array_filter($rlines,fn($x)=>$x['status']!=='Validé')); $cancelled=$nOff===count($rlines); ?>
<h2>Reçu <?=e($R['number'])?><?=$dup?' <small>(DUPLICATA)</small>':''?></h2>
<?php if($cancelled): ?><p class="badge off">ENCAISSEMENT ANNULÉ – <?=e($rlines[0]['cancel_reason']??'')?></p>
<?php elseif($nOff): ?><p class="badge off">ENCAISSEMENT PARTIELLEMENT ANNULÉ – montant maintenu : <?=fcfa($live)?></p><?php endif ?>
<p><?=e($R['created_at'])?> · <?=e($p['agency'])?><br>Caissier : <?=e($p['cashier'])?><br>Client : <?=e($p['customer']??'Client comptoir')?></p>
<?php if($p['quote_id']): ?><p>Dossier <?=e($p['qnum'])?> (total <?=fcfa($total)?>)</p>
<?php else: ?><table><?php foreach($items as $i): ?><tr><td><?=e($i['label'])?> × <?=e($i['qty'])?><td><?=fcfa($i['qty']*$i['unit_price'])?></tr><?php endforeach ?>
<?php if($p['discount']): ?><tr><td>Remise<td>−<?=fcfa($p['discount'])?></tr><?php endif ?><?php if($p['tax']): ?><tr><td><?=e(tax_label())?> <?=e((float)$p['tax_rate'])?> %<td><?=fcfa($p['tax'])?></tr><?php endif ?>
<tr><td><b>Total</b><td><b><?=fcfa($total)?></b></tr></table><?php endif ?>
<?php if((int)$R['paid_before']>0): ?><p>Déjà payé avant ce reçu : <?=fcfa($R['paid_before'])?></p><?php endif ?>
<p class="total">Payé : <?=fcfa($R['amount'])?></p>
<table><?php foreach($rlines as $x): ?><tr><td><?=e($x['method'])?><?=$x['reference']?' · réf. '.e($x['reference']):''?><?=$x['status']!=='Validé'?' <small>(annulé)</small>':''?><td><?=fcfa($x['amount'])?></tr><?php endforeach ?></table>
<p>Mode : <?=e(implode(' + ',array_column($rlines,'method')))?><?php if($R['tendered']!==null && (int)$R['tendered']>0): ?><br>Espèces remises : <?=fcfa($R['tendered'])?><?php endif ?><?php if($change): ?><br>Monnaie rendue : <b><?=fcfa($change)?></b><?php endif ?></p>
<p>Total payé, ce reçu inclus<?=$live<(int)$R['amount']?' (hors lignes annulées)':''?> : <?=fcfa($paidToDate)?><br>Reste dû : <b><?=fcfa($due)?></b></p>
<p><small>Arrêté le présent reçu à la somme de <?=e(amount_words((int)$R['amount']))?> francs CFA.</small></p>
<?php if($R['note']): ?><p><small>Observation : <?=e($R['note'])?></small></p><?php endif ?>
<p><small>Document généré par BMS à partir des données enregistrées. Ce reçu ne peut pas être modifié.</small></p></section>
<?php $valid=!$cancelled; else: /* ---------- Reçu RC d'avant la migration 027 (une ligne de paiement) ---------- */ $valid=$p['status']==='Validé'; ?>
<h2>Reçu <?=e($p['receipt_no'])?><?=$dup?' <small>(DUPLICATA)</small>':''?></h2>
<?php if($p['status']!=='Validé'): ?><p class="badge off">ENCAISSEMENT ANNULÉ – <?=e($p['cancel_reason'])?></p><?php endif ?>
<p><?=e($p['created_at'])?> · <?=e($p['agency'])?><br>Caissier : <?=e($p['cashier'])?><br>Client : <?=e($p['customer']??'Client comptoir')?></p>
<?php if($p['quote_id']): ?><p>Dossier <?=e($p['qnum'])?> (total <?=fcfa($total)?>)</p>
<?php else: ?><table><?php foreach($items as $i): ?><tr><td><?=e($i['label'])?> × <?=e($i['qty'])?><td><?=fcfa($i['qty']*$i['unit_price'])?></tr><?php endforeach ?>
<?php if($p['discount']): ?><tr><td>Remise<td>−<?=fcfa($p['discount'])?></tr><?php endif ?><?php if($p['tax']): ?><tr><td><?=e(tax_label())?> <?=e((float)$p['tax_rate'])?> %<td><?=fcfa($p['tax'])?></tr><?php endif ?>
<tr><td><b>Total</b><td><b><?=fcfa($total)?></b></tr></table><?php endif ?>
<p class="total">Payé : <?=fcfa($p['amount'])?></p>
<p>Mode : <?=e($p['method'])?><?=$p['reference']?' · réf. '.e($p['reference']):''?><?php if($change): ?><br>Monnaie rendue : <b><?=fcfa($change)?></b><?php endif ?></p>
<p>Total payé à ce jour : <?=fcfa($paidToDate)?><br>Reste dû : <b><?=fcfa($due)?></b></p>
<p><small>Document généré par BMS. Ce reçu ne peut pas être modifié.</small></p></section>
<?php endif ?>
<?php endif /* ticket */ ?>
<?php if($pv): ?><p class="rc-pv-note">Aperçu du reçu <?=e($R['number'])?> : utilisez le bouton « Imprimer » de la page du reçu pour imprimer ou enregistrer en PDF.</p><?php endif ?>
<p class="no-print rc-actions"><?php if($pv): ?><a class="btn navy" href="?r=receipt&amp;id=<?=e($p['id'])?><?=$a4?'&amp;format=a4':''?>&amp;print=1">Imprimer</a><?php else: ?><button class="navy" data-print<?=$pr?' data-autoprint':''?>>Imprimer</button><?php endif ?><?php if($R && ($openDue??0)>0 && can_collect()): ?> <a class="btn ghost dark" href="?r=receipt_new&amp;doc=<?=$p['sale_id']?'sale-'.e($p['sale_id']):'quote-'.e($p['quote_id'])?>">Encaisser le solde</a><?php endif ?><?php if($R && (can('payments.view')||can('payments.record')||can('payments.collect_limited')||can('cash.supervise')||can('finance.view'))): ?> <a href="?r=receipts">Tous les reçus</a><?php endif ?>
<?php if($p['quote_id']): ?> <a href="?r=quote&amp;id=<?=e($p['quote_id'])?>">Retour au dossier</a><?php elseif(can('pos.use')): ?> <a href="?r=pos">Nouvelle vente</a><?php elseif(can_collect()): ?> <a href="?r=dues">Soldes à encaisser</a><?php endif ?>
<?php if(can('invoices.create') && $valid): ?><form method="post" action="?r=invoice" class="inline"><?=field()?><input type="hidden" name="kind" value="<?=$p['sale_id']?'sale':'quote'?>"><input type="hidden" name="id" value="<?=e($p['sale_id']?:$p['quote_id'])?>"><button class="ghost dark">Facture</button></form><?php endif ?></p>
<?php if($R && !$pr && can('receipts.share')): /* ---------- Partage (phase G) : lien de consultation + WhatsApp prérempli, sans envoi automatique ---------- */
 $rsTok=null; foreach($shares as $x) if(!$x['revoked_at'] && $x['alive'] && isset($shareTok[(int)$x['id']])){ $rsTok=[$x,$shareTok[(int)$x['id']]]; break; } ?>
<section class="card cf-sec rc-share dp-c no-print" id="rc-share" aria-labelledby="rc-sh"><h2 id="rc-sh">Partager avec le client <small>WhatsApp</small></h2>
 <p class="cf-note">Un lien de consultation sécurisé, valable <?=e(share_hours())?> h, permet au client de voir ce reçu et de l’enregistrer en PDF. WhatsApp s’ouvre avec un message prérempli : c’est vous qui l’envoyez. BMS ne sait pas si le message est parti ni s’il a été lu.</p>
 <?php if(!$valid): ?><p class="cf-none">Encaissement annulé : ce reçu ne peut pas être partagé.<?=$rsTok?' Un lien est encore actif : révoquez-le ci-dessous.':''?></p>
 <?php elseif($rsTok): [$rsX,$rsT]=$rsTok; $rsUrl=app_url('r=receipt_public&t='.$rsT); $rsExp=date('d/m/Y à H:i',strtotime($rsX['expires_at']));
  $rsMsg='Bonjour'.($p['customer']?' '.$p['customer']:'').', voici votre reçu '.$R['number'].' de '.$company.' pour un paiement de '.fcfa($live).' : '.$rsUrl.' (lien valable jusqu’au '.$rsExp.').'; $rsPh=phone_normalize($phone); ?>
 <div class="rc-link"><label>Lien du reçu<input readonly value="<?=e($rsUrl)?>" data-copy-src></label><button type="button" class="ghost dark" data-copy hidden>Copier le lien</button></div>
 <p class="rc-share-act"><a class="btn navy" href="<?=e(wa_link($phone,$rsMsg))?>" target="_blank" rel="noopener noreferrer">Ouvrir WhatsApp</a>
  <small><?=$rsPh?'Destinataire : '.e($rsPh):'Aucun numéro valide sur la fiche client : choisissez le destinataire dans WhatsApp.'?> · lien valable jusqu’au <?=e($rsExp)?></small></p>
 <?php else: ?><form method="post" action="?r=receipt_share" class="rc-share-act"><?=field()?><input type="hidden" name="rid" value="<?=e($R['id'])?>"><button class="navy">Créer un lien de partage</button></form><?php endif ?>
 <?php if($shares): ?><p class="cf-note">Une ouverture du lien ne prouve pas que le client a lu le message : elle indique seulement que la page a été affichée (aperçus automatiques exclus autant que possible).</p><div class="scroll"><table class="cl-table dp-stack rc-shares"><thead><tr><th>Lien</th><th>Créé par</th><th>Expire</th><th class="num">Ouvertures du lien</th><th>État</th><th><span class="sr-only">Action</span></th></tr></thead><tbody>
 <?php foreach($shares as $x): $st=$x['revoked_at']?['Révoqué','off']:(!$x['alive']?['Expiré','off']:['Actif','ok']); ?><tr><td>#<?=e($x['id'])?><small><?=e(date('d/m/Y H:i',strtotime($x['created_at'])))?></small></td><td><?=e($x['creator'])?></td><td><?=e(date('d/m/Y H:i',strtotime($x['expires_at'])))?></td>
  <td class="num"><?=e($x['views'])?><?=$x['last_view_at']?'<small>dernière : '.e(date('d/m/Y H:i',strtotime($x['last_view_at']))).'</small>':''?></td><td><span class="badge <?=$st[1]?>"><?=$st[0]?></span></td>
  <td class="rc-act"><?php if($st[0]==='Actif'): ?><form method="post" action="?r=receipt_share" class="inline"><?=field()?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?=e($x['id'])?>"><button class="ghost dark">Révoquer</button></form><?php endif ?></td></tr><?php endforeach ?>
 </tbody></table></div><?php endif ?>
</section>
<?php endif ?>
<?php if($R && !$pr && !empty($ops)): /* ---------- Annulation et remboursement (phase F) : mêmes règles que l'historique et les remboursements ---------- */
 $canC=can('pos.cancel'); $canF=can('refund.request');
 $opC=array_filter($ops['lines'],fn($x)=>$x['status']==='Validé' && $x['sstatus']==='Ouverte' && !(int)$x['engaged']);
 $opF=array_filter($ops['lines'],fn($x)=>$x['status']==='Validé' && (int)$x['amount']-(int)$x['engaged']>0);
 ?>
<section class="card cf-sec rc-ops dp-c no-print" id="rc-ops" aria-labelledby="rc-op"><h2 id="rc-op">Annulation et remboursement</h2>
 <p class="cf-note">Annuler retire un encaissement de la caisse tant que sa session est ouverte (erreur de saisie, double encaissement). Après la clôture, ou pour rendre de l’argent au client, on passe par un remboursement : demandé, validé par une autre personne, puis versé par un caissier depuis une caisse ouverte. Rien n’est supprimé : le reçu reste consultable.</p>
 <div class="scroll"><table class="cl-table dp-stack rc-lines"><thead><tr><th>Ligne de paiement</th><th class="num">Montant</th><th class="num">Remboursement engagé</th><th>Caisse</th><th>État</th></tr></thead><tbody>
 <?php foreach($ops['lines'] as $x): ?><tr><td><b><?=e($x['receipt_no'])?></b><small><?=e($x['method'])?><?=$x['reference']?' · réf. '.e($x['reference']):''?></small></td><td class="num"><?=fcfa($x['amount'])?></td><td class="num"><?=(int)$x['engaged']?fcfa($x['engaged']):'—'?></td>
  <td><?=$x['sstatus']==='Ouverte'?'Session ouverte':($x['sstatus']?'Session clôturée':'—')?></td>
  <td><?php if($x['status']==='Validé'): ?><span class="badge ok">Validé</span><?php else: ?><span class="badge off">Annulé</span><small><?=e($x['cancel_reason'])?><?=$x['canceller']?' · '.e($x['canceller']):''?><?=$x['cancelled_at']?' · '.e(date('d/m/Y H:i',strtotime($x['cancelled_at']))):''?></small><?php endif ?></td></tr><?php endforeach ?>
 </tbody></table></div>
 <?php if($canC): ?>
 <?php if($p['sale_id']): ?><p class="cf-none">Encaissement d’une vente comptoir : l’annulation se fait sur la vente, qui annule aussi ses encaissements. <a href="?r=transactions&amp;tab=sales">Historique des ventes</a></p>
 <?php elseif($ops['author']): ?><p class="cf-none">Vous avez émis ce reçu : son annulation doit être faite par une autre personne habilitée (séparation des tâches).</p>
 <?php elseif(!$opC): ?><p class="cf-none">Aucune ligne annulable : elle est déjà annulée, sa session de caisse est clôturée ou un remboursement y est engagé.<?=$opF&&$canF&&$ops['on']?' Utilisez le remboursement.':''?></p>
 <?php else: ?><details class="cf-edit rc-cancel"><summary>Annuler des lignes de paiement</summary>
 <form method="post" action="?r=receipt_cancel" class="cf-form"><?=field()?><input type="hidden" name="rid" value="<?=e($R['id'])?>">
  <fieldset class="rc-pick"><legend>Lignes à annuler</legend><?php foreach($opC as $x): ?><label class="rc-chk"><input type="checkbox" name="lines[]" value="<?=e($x['id'])?>" checked> <?=e($x['receipt_no'])?> · <?=e($x['method'])?> · <?=fcfa($x['amount'])?></label><?php endforeach ?></fieldset>
  <label>Motif de l’annulation<textarea name="reason" rows="2" maxlength="255" required></textarea></label>
  <button class="danger">Confirmer l’annulation</button></form></details><?php endif ?>
 <?php endif ?>
 <?php if($canF): ?>
 <?php if(!$ops['on']): ?><p class="cf-none">Les remboursements sont désactivés : ils s’activent dans les paramètres financiers.</p>
 <?php elseif(!$opF): ?><p class="cf-none">Rien à rembourser : les lignes sont annulées ou déjà engagées en remboursement pour leur montant total.</p>
 <?php else: ?><details class="cf-edit rc-refund"><summary>Demander un remboursement</summary>
 <form method="post" action="?r=receipt_refund" class="cf-form"><?=field()?><input type="hidden" name="rid" value="<?=e($R['id'])?>">
  <div class="cf-two"><label>Ligne de paiement<select name="line" data-max-for="rc-rf-amt"><?php foreach($opF as $x): ?><option value="<?=e($x['id'])?>" data-max="<?=e((int)$x['amount']-(int)$x['engaged'])?>"><?=e($x['receipt_no'])?> · <?=e($x['method'])?> · remboursable <?=fcfa((int)$x['amount']-(int)$x['engaged'])?></option><?php endforeach ?></select></label>
  <label>Montant (FCFA)<input type="number" name="amount" id="rc-rf-amt" min="1" max="<?=e((int)reset($opF)['amount']-(int)reset($opF)['engaged'])?>" step="1" required></label></div>
  <label>Motif du remboursement<textarea name="reason" rows="2" maxlength="255" required></textarea></label>
  <button class="navy">Envoyer la demande</button></form></details><?php endif ?>
 <?php endif ?>
 <?php if($ops['refunds']): $rfSee=can('finance.view')||can('refund.approve')||can('refund.disburse'); /* sinon : seulement ses propres demandes (route refund) */ ?><h3 class="rc-sub">Remboursements liés à ce reçu</h3><div class="scroll"><table class="cl-table dp-stack rc-refunds"><thead><tr><th>Remboursement</th><th>Ligne</th><th class="num">Montant</th><th>Demandé par</th><th>État</th></tr></thead><tbody>
 <?php foreach($ops['refunds'] as $f): $fb=['Remboursé'=>'ok','Approuvé'=>'warn','Demandé'=>'warn'][$f['status']]??'off'; ?><tr><td><?php if($rfSee || (int)$f['requested_by']===uid()): ?><a href="?r=refund&amp;id=<?=e($f['id'])?>"><?=e($f['number']?:'Demande #'.$f['id'])?></a><?php else: ?><b><?=e($f['number']?:'Demande #'.$f['id'])?></b><?php endif ?><small><?=e(date('d/m/Y H:i',strtotime($f['requested_at'])))?></small></td><td><?=e($f['receipt_no'])?></td><td class="num"><?=fcfa($f['amount'])?></td><td><?=e($f['requester'])?></td><td><span class="badge <?=$fb?>"><?=e(REFUND_LABELS[$f['status']]??$f['status'])?></span></td></tr><?php endforeach ?>
 </tbody></table></div><?php endif ?>
</section>
<?php endif ?>
<?php if($R && !$pr): ?><script src="<?=e(asset('stack.js'))?>" defer></script><script src="<?=e(asset('share.js'))?>" defer></script><?php endif ?>
<script src="<?=e(asset('print.js'))?>" defer></script>
