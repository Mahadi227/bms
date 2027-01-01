<?php /* Réceptions et entrées de stock (020) : bon de réception BR en brouillon, puis validation (stock + CMP). Lot et péremption facultatifs. */
$RL=['Brouillon'=>'Brouillon','Validée'=>'Validée','Annulée'=>'Annulée']; ?>
<h1>Réceptions et entrées de stock</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<p class="hint">Réception fournisseur (coût d’acquisition obligatoire) ou autre entrée motivée (retour, production, autre). Le stock et le coût moyen pondéré ne changent qu’à la validation du bon.</p>
<?php if($canRec): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Nouvelle réception</b> <small>bon de réception BR</small></summary>
<form method="post"><?=field()?><input type="hidden" name="action" value="create">
<div class="row"><label>Origine<select name="source"><?php foreach(RCPT_SOURCES as $s): ?><option><?=e($s)?></option><?php endforeach ?></select></label>
<label class="grow">Fournisseur<select name="supplier_id"><option value="">—</option><?php foreach($sups as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
<label>Réf. bon de livraison fournisseur<input name="supplier_ref" maxlength="60"></label><label>Date de réception<input type="date" name="received_on" value="<?=e(date('Y-m-d'))?>" max="<?=e(date('Y-m-d'))?>"></label></div>
<table class="lines"><tr><th>Article</th><th class="num">Quantité</th><th class="num">Coût unitaire (FCFA)</th><th>N° de lot</th><th>Péremption</th></tr>
<?php for($i=0;$i<5;$i++): ?><tr><td><select name="material_id[]" aria-label="Article ligne <?=$i+1?>"><option value="">—</option><?php foreach($mats as $m): ?><option value="<?=e($m['id'])?>"><?=e($m['code'].' – '.$m['name'].' ('.$m['unit'].', CMP '.fcfa((int)round((float)$m['avg_cost'])).')')?></option><?php endforeach ?></select></td>
<td class="num"><input name="qty[]" inputmode="decimal" aria-label="Quantité ligne <?=$i+1?>"></td><td class="num"><input name="unit_cost[]" inputmode="decimal" aria-label="Coût unitaire ligne <?=$i+1?>"></td>
<td><input name="lot[]" maxlength="40" aria-label="Lot ligne <?=$i+1?>"></td><td><input type="date" name="expiry[]" aria-label="Péremption ligne <?=$i+1?>"></td></tr><?php endfor ?></table>
<div class="row"><label class="grow">Motif / observations <small>(obligatoire hors fournisseur)</small><input name="notes" maxlength="255"></label></div>
<div class="paper-actions"><button class="navy">Enregistrer la réception</button></div></form></details><?php endif ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="stock_receipts">
<label class="grow">Recherche<input name="q" value="<?=e(get('q'))?>" placeholder="N° BR ou réf. fournisseur"></label>
<label>Statut<select name="status"><option value="">Tous</option><?php foreach($RL as $v=>$l): ?><option value="<?=e($v)?>"<?=get('status')===$v?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label>
<label>Fournisseur<select name="supplier"><option value="">Tous</option><?php foreach($sups as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('supplier')===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
<label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>N°<th>Date<th>Origine<th>Fournisseur<th>Réf.<th class="num">Lignes<th class="num">Valeur<th>Saisie par<th>Statut</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=stock_receipt&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a><td><?=e($x['received_on'])?><td><?=e($x['source'])?><td><?=e($x['supplier']??'—')?><td><?=e($x['supplier_ref']??'')?><td class="num"><?=e($x['n'])?><td class="num"><?=fcfa((int)round((float)$x['value']))?><td><?=e($x['creator'])?><td><span class="badge<?=$x['status']==='Validée'?' ok':($x['status']==='Annulée'?' off':'')?>"><?=e($RL[$x['status']]??$x['status'])?></span></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="9">Aucune réception.</tr><?php endif ?></table></div></section>
