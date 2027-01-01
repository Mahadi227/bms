<?php /* Nouvel encaissement (027) en trois temps : identifier le client, choisir le dossier ou la vente à encaisser, saisir les moyens de paiement.
   Les montants affichés sont indicatifs : le serveur recalcule le reste dû sous verrou et refuse tout dépassement (receipt_collect). */
$dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'—';
$ref=fn(array $d)=>$d['kind']==='quote'?($d['number']??'Dossier #'.$d['id']):'Vente comptoir #'.$d['id']; ?>
<div class="page-head cl-head"><div><h1>Nouvel encaissement</h1><p class="cl-sub">Client, dossier à encaisser, puis moyens de paiement : un reçu BMS-REC est émis pour l’opération.</p></div>
<div class="cl-actions"><a class="btn ghost dark" href="?r=receipts">Reçus</a></div></div>
<?php if(!$sess): ?><p class="flash">Votre caisse est fermée : <a href="?r=register">ouvrez votre caisse</a> pour encaisser.</p><?php endif ?>
<?php if(!$full): ?><p class="hint">Encaissement à l’accueil limité à <b><?=fcfa(collect_limit())?></b> par dossier, paiements déjà reçus compris. Au-delà, orientez le client vers la caisse.</p><?php endif ?>

<section class="card wide rc-step" aria-labelledby="rc-s1"><h2 id="rc-s1"><span class="rc-n">1</span> Client</h2>
<form method="get" class="row" role="search"><input type="hidden" name="r" value="receipt_new">
 <label class="grow">Nom, téléphone ou n° de dossier (DV-…)<input name="c" type="search" value="<?=e($s)?>" autocomplete="off" required<?=$cust?'':' autofocus'?>></label><label><button class="navy">Rechercher</button></label></form>
<?php if($s!=='' && !$cust): ?><?php if(!$custs): ?><p class="muted">Aucun client trouvé pour « <?=e($s)?> ».</p>
<?php else: ?><ul class="rc-picks"><?php foreach($custs as $c): ?><li><a href="?r=receipt_new&amp;customer=<?=e($c['id'])?>&amp;c=<?=e(urlencode($s))?>"><b><?=e($c['name'])?></b><small><?=e($c['phone']??'')?></small></a></li><?php endforeach ?></ul><?php endif ?><?php endif ?>
<?php if($cust): ?><p class="rc-who"><b><?=e($cust['name'])?></b><?=$cust['phone']?' · '.e($cust['phone']):''?> <a href="?r=receipt_new">Changer de client</a></p><?php endif ?>
</section>

<?php if($cust): ?>
<section class="card wide rc-step" aria-labelledby="rc-s2"><h2 id="rc-s2"><span class="rc-n">2</span> Dossier ou vente à encaisser</h2>
<?php if(!$docs): ?><p class="muted">Aucun dossier accepté ni vente avec un reste dû pour ce client.<?=$other?' '.e($other).' devis non accepté'.($other>1?'s':'').' : un acompte n’est possible qu’après acceptation du devis.':''?></p>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack rc-docs"><thead><tr><th>Référence<th>Statut<th class="num">Total<th class="num">Déjà payé<th class="num">Reste dû<th><span class="sr-only">Choisir</span></tr></thead><tbody>
<?php foreach($docs as $d): $on=$sel && $sel['kind']===$d['kind'] && $sel['id']===(int)$d['id']; ?><tr<?=$on?' class="rc-on"':''?>><td><b><?=e($ref($d))?></b><small><?=e($dt($d['created_at']))?></small><td><?=e($d['status'])?><td class="num"><?=fcfa($d['total'])?><td class="num"><?=fcfa($d['paid'])?><td class="num"><b><?=fcfa($d['total']-$d['paid'])?></b>
<td class="cl-go"><?php if($on): ?><span class="badge ok">Sélectionné</span><?php else: ?><a class="btn ghost dark" href="?r=receipt_new&amp;doc=<?=e($d['kind'].'-'.$d['id'])?>">Encaisser</a><?php endif ?></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
</section>
<?php endif ?>

<?php if($sel): $due=(int)$sel['due']; ?>
<section class="card wide rc-step" aria-labelledby="rc-s3"><h2 id="rc-s3"><span class="rc-n">3</span> Encaissement · <?=e($ref($sel))?></h2>
<div class="cf-kpis rc-sum"><div class="cf-kpi"><span>Montant total</span><b class="sm"><?=fcfa($sel['total'])?></b></div><div class="cf-kpi"><span>Déjà payé</span><b class="sm"><?=fcfa($sel['paid'])?></b><small><?=e(count($sel['receipts']))?> reçu<?=count($sel['receipts'])>1?'s':''?></small></div>
<div class="cf-kpi<?=$due?' warn':''?>"><span>Reste dû</span><b class="sm"><?=fcfa($due)?></b></div><div class="cf-kpi"><span>Statut financier</span><b class="sm"><?=e(pay_status((int)$sel['total'],(int)$sel['paid']))?></b></div></div>
<?php if($sel['receipts']): ?><p class="rc-prev">Reçus précédents : <?php $rcOwn=receipt_own_only(); foreach($sel['receipts'] as $i=>$x): ?><?=$i?' · ':''?><?php if(!$rcOwn || (int)$x['user_id']===uid()): ?><a href="?r=receipt&amp;id=<?=e($x['pid'])?>"><?=e($x['number'])?></a><?php else: ?><?=e($x['number'])?><?php endif ?> (<?=fcfa($x['amount'])?>)<?php endforeach ?></p><?php endif ?>
<?php if(!$sel['payable']): ?><p class="flash">Ce document ne peut pas être encaissé (vente annulée ou devis non accepté).</p>
<?php elseif(!$due): ?><p class="flash ok">Ce document est soldé.</p>
<?php elseif(!$sess): ?><p class="flash">Ouvrez votre caisse pour encaisser ce document.</p>
<?php else: ?>
<form method="post" action="?r=receipt_new" class="rc-form" data-rc data-due="<?=e($due)?>" data-cash="<?=e(CASH)?>"><?=field()?>
<input type="hidden" name="kind" value="<?=e($sel['kind'])?>"><input type="hidden" name="id" value="<?=e($sel['id'])?>"><input type="hidden" name="token" value="<?=e($token)?>">
<table class="rc-lines"><thead><tr><th>Moyen de paiement</th><th class="num">Montant (FCFA)</th><th>Référence de transaction</th></tr></thead><tbody>
<?php for($i=0;$i<3;$i++): ?><tr><td><select name="pay_method[]" aria-label="Moyen ligne <?=$i+1?>" data-rc-method><?php foreach($methods as $m): ?><option<?=($i===0&&$m===CASH)||($i>0&&$m===($methods[$i]??''))?' selected':''?>><?=e($m)?></option><?php endforeach ?></select></td>
<td class="num"><input name="pay_amount[]" inputmode="numeric" aria-label="Montant ligne <?=$i+1?>" data-rc-amount<?=$i===0?' value="'.e($due).'"':''?>></td>
<td><input name="pay_ref[]" maxlength="60" aria-label="Référence ligne <?=$i+1?>" placeholder="obligatoire hors espèces"></td></tr><?php endfor ?>
</tbody></table>
<div class="row"><label>Espèces remises par le client <small>(facultatif)</small><input name="tendered" inputmode="numeric" data-rc-tendered></label>
<label class="grow">Observations <small>(facultatif, imprimées sur le reçu)</small><input name="note" maxlength="255"></label></div>
<p class="rc-live" aria-live="polite"><span>Saisi : <b data-rc-total><?=fcfa($due)?></b></span><span>Reste après paiement : <b data-rc-left>0 FCFA</b></span><span>Monnaie à rendre : <b data-rc-change>0 FCFA</b></span></p>
<p class="rc-warn" data-rc-over hidden>Le total saisi dépasse le reste dû : il sera refusé.</p>
<button class="navy" data-rc-submit>Valider l’encaissement</button> <small class="muted">Un seul envoi : le bouton se verrouille, un renvoi du formulaire est refusé.</small>
</form>
<script src="<?=e(asset('receipt_form.js'))?>" defer></script>
<?php endif ?>
</section>
<?php endif ?>
