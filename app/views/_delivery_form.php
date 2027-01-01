<?php /* Champs d'un bon de livraison : $fv (valeurs), $rem (reste à livrer par ligne de commande), $planned (quantités déjà prévues sur ce bon), $exits (bons de sortie rattachables). */
$planned=$planned??[]; ?>
<div class="row"><label>Mode<select name="mode"><option value="livraison">Livraison</option><option value="retrait"<?=($fv['mode']??'')==='retrait'?' selected':''?>>Retrait sur place</option></select></label>
<label>Catégorie du bénéficiaire<select name="beneficiary_category"><option value="">—</option><?php foreach(BENEF_CATEGORIES as $c): ?><option<?=($fv['beneficiary_category']??'')===$c?' selected':''?>><?=e($c)?></option><?php endforeach ?></select></label>
<label>Date prévue<input type="date" name="planned_date" value="<?=e($fv['planned_date']??'')?>"></label><label class="grow">Livreur<input name="driver" maxlength="120" value="<?=e($fv['driver']??'')?>"></label></div>
<div class="row"><label class="grow">Adresse ou lieu de livraison<input name="address" maxlength="255" value="<?=e($fv['address']??'')?>"></label>
<?php if($exits): ?><label>Bon de sortie<select name="stock_exit_id"><option value="">—</option><?php foreach($exits as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)($fv['stock_exit_id']??0)===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?></div>
<table class="lines"><tr><th>Article ou prestation</th><th class="num">Commandé</th><th class="num">Reste à livrer</th><th class="num">Quantité prévue</th></tr>
<?php foreach($rem as $iid=>$l): $max=$l['remaining']; ?><tr><td><?=e($l['label'])?></td><td class="num"><?=e($l['ordered'])?></td><td class="num"><?=e($max)?></td><td class="num"><input name="qty[<?=e($iid)?>]" inputmode="numeric" size="5" value="<?=e($planned[$iid]??$max)?>" aria-label="Quantité prévue <?=e($l['label'])?>"></td></tr><?php endforeach ?></table>
<label>Observations<input name="observations" maxlength="255" value="<?=e($fv['observations']??'')?>"></label>
