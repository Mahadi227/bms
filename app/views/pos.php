<?php $qs=$search!==''?'&amp;q='.urlencode($search):''; ?>
<h1>Caisse</h1>
<?php if(!$sess): ?><section class="card warn-box"><h2>Caisse fermée</h2><p>Ouvrez votre caisse (fond de caisse) avant d’enregistrer une vente ou un encaissement.</p>
<?php if(can('cash.session')): ?><form method="post" action="?r=register" class="row"><?=field()?><input type="hidden" name="action" value="open"><label>Fond de caisse (FCFA)<input name="float" inputmode="numeric" required value="0"></label><label><button class="navy">Ouvrir la caisse</button></label></form><?php else: ?><p><small>Vous n’avez pas la permission d’ouvrir une caisse.</small></p><?php endif ?></section>
<?php else: ?><p><small>Caisse #<?=e($sess['id'])?> ouverte depuis <?=e($sess['opened_at'])?> · <a href="?r=register">Journal et clôture</a> · <a href="?r=transactions">Historique</a><?=can('payments.record')?' · <a href="?r=dues">Soldes à encaisser</a>':''?></small></p><?php endif ?>
<div class="row top"><section class="grow">
<form method="get" class="row filters"><input type="hidden" name="r" value="pos"><label class="grow">Rechercher un produit ou service<input name="q" value="<?=e($search)?>" placeholder="Nom ou service"></label><label><button class="navy">Rechercher</button></label></form>
<div class="grid"><?php foreach($list as $s): ?><form method="post" action="?r=pos<?=$qs?>"><?=field()?><input type="hidden" name="action" value="add"><input type="hidden" name="service_id" value="<?=e($s['id'])?>"><button class="tile"><?=e($s['name'])?><br><small><?=e($s['activity']??'')?></small><br><span><?=fcfa($s['unit_price'])?></span></button></form><?php endforeach ?>
<?php if(!$list): ?><p>Aucun produit ou service trouvé.</p><?php endif ?></div></section>
<section class="card"><h2>Ticket</h2>
<p>Client : <?php if($customer): ?><b><?=e($customer['name'])?></b> <small><?=e($customer['phone']??'')?></small>
<form method="post" class="inline"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="0"><button class="ghost dark">Client comptoir</button></form>
<?php else: ?><b>Client comptoir</b><?php endif ?></p>
<?php if(has_persons()): ?><form method="post" class="row phone-pick"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="" data-person-customer data-autosubmit><label class="grow">Client par téléphone<input<?=has_persons()?' data-phone-lookup="pos" inputmode="tel" autocomplete="tel"':''?> placeholder="+227 90 00 00 00" aria-describedby="pos-phone-help"></label></form><p id="pos-phone-help" class="sr">Saisissez le numéro complet : le client est proposé automatiquement.</p><?php endif ?>
<form method="get" class="row"><input type="hidden" name="r" value="pos"><label class="grow">Chercher un client<input name="cq" value="<?=e(get('cq'))?>" placeholder="Nom ou téléphone"></label><label><button class="ghost dark">Chercher</button></label></form>
<?php foreach($custs as $c): ?><form method="post" class="line"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="<?=e($c['id'])?>"><span><?=e($c['name'])?> <small><?=e($c['phone']??'')?></small></span><button class="ghost dark">Choisir</button></form><?php endforeach ?>
<?php if(get('cq')!=='' && !$custs): ?><p><small>Aucun client trouvé<?=can('crm.create')?' – <a href="?r=customer_new&amp;s='.e(rawurlencode(get('cq'))).'">créer la fiche</a>':''?>.</small></p><?php endif ?>
<table><?php foreach($lines as $l): ?><tr><td><?=e($l['label'])?><br><small><?=fcfa($l['unit_price'])?></small>
<td><form method="post" class="inline"><?=field()?><input type="hidden" name="service_id" value="<?=e($l['service_id'])?>"><button name="action" value="dec" class="ghost dark" aria-label="Retirer une unité de <?=e($l['label'])?>">−</button>
<input name="qty" value="<?=e($l['qty'])?>" size="3" inputmode="numeric" aria-label="Quantité"><button name="action" value="set" class="ghost dark">OK</button><button name="action" value="inc" class="ghost dark" aria-label="Ajouter une unité de <?=e($l['label'])?>">+</button></form>
<td><?=fcfa($l['qty']*$l['unit_price'])?></tr><?php endforeach ?></table>
<?php if($lines): ?>
<p>Sous-total : <?=fcfa($T['sub'])?><?php if($T['disc']): ?><br>Remise : −<?=fcfa($T['disc'])?><?php endif ?><?php if($T['tax']): ?><br><?=e(tax_label())?> <?=e((float)$T['rate'])?> % : <?=fcfa($T['tax'])?><?php endif ?></p>
<p class="total"><?=fcfa($T['total'])?></p>
<?php if(can('pos.discount')): ?><form method="post" class="row"><?=field()?><input type="hidden" name="action" value="discount"><label>Remise (FCFA, max <?=e($maxDisc)?> %)<input name="discount" inputmode="numeric" value="<?=e($T['disc'])?>"></label><label><button class="ghost dark">Appliquer</button></label></form><?php endif ?>
<?php if($sess): ?><form method="post" class="stack"><?=field()?><input type="hidden" name="action" value="pay"><input type="hidden" name="token" value="<?=e($token)?>">
<label>Moyen de paiement<select name="method"><?php foreach($methods as $m): ?><option><?=e($m)?></option><?php endforeach ?></select></label>
<label>Montant reçu (FCFA)<input name="tendered" inputmode="numeric" required value="<?=e($T['total'])?>"></label>
<label>Référence de transaction <small>(obligatoire hors espèces)</small><input name="reference" maxlength="60"></label>
<p><small>Espèces : la monnaie à rendre est calculée. Montant inférieur au total = paiement partiel (client identifié obligatoire).</small></p>
<button class="navy">Valider et encaisser</button></form><?php endif ?>
<form method="post"><?=field()?><input type="hidden" name="action" value="clear"><button class="ghost dark">Vider le ticket</button></form>
<?php else: ?><p>Ticket vide.</p><?php endif ?></section></div>

<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
