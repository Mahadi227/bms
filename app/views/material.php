<?php /* Fiche article (020) : caractéristiques, stock et valorisation, lots reçus, historique complet des mouvements avec solde. */
$lvl=(float)$m['stock']<=0?'Rupture':((float)$m['min_stock']>0&&(float)$m['stock']<=(float)$m['min_stock']?'Sous le seuil':''); ?>
<h1><?=e($m['code'].' – '.$m['name'])?> <?=!$m['active']?'<span class="badge off">Désactivé</span>':($lvl?'<span class="badge'.($lvl==='Rupture'?' off':'').'">'.e($lvl).'</span>':'')?></h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<div class="row"><div class="card kpi<?=$lvl?' warn':''?>"><span>En stock</span><b><?=e(stock_fmt($m['stock']).' '.$m['unit'])?></b><small>seuil <?=e(stock_fmt($m['min_stock']))?></small></div>
<div class="card kpi"><span>Coût moyen pondéré</span><b><?=fcfa((int)round((float)$m['avg_cost']))?></b><small>par <?=e($m['unit'])?></small></div>
<div class="card kpi"><span>Valeur</span><b><?=fcfa((int)round((float)$m['stock']*(float)$m['avg_cost']))?></b></div></div>
<?php if($canManage): ?><details class="card wide paper-form"><summary><b>Modifier l’article</b> <small><?=e($m['kind'])?> · <?=e($m['category']??'sans catégorie')?></small></summary>
<form method="post"><?=field()?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=e($m['id'])?>">
<div class="row"><label class="grow">Désignation<input name="name" required maxlength="120" value="<?=e($m['name'])?>"></label>
<label>Type<select name="kind"><?php foreach(MAT_KINDS as $t): ?><option<?=$m['kind']===$t?' selected':''?>><?=e($t)?></option><?php endforeach ?></select></label>
<label>Catégorie<select name="category_id"><option value="">—</option><?php foreach($cats as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)$m['category_id']===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
<label>Unité<select name="unit"><?php foreach(array_unique([...$units,$m['unit']]) as $u): ?><option<?=$m['unit']===$u?' selected':''?>><?=e($u)?></option><?php endforeach ?></select></label>
<label>Seuil minimum<input name="min_stock" inputmode="decimal" value="<?=e(stock_fmt($m['min_stock']))?>"></label><label><button class="navy">Enregistrer</button></label></div></form>
<form method="post"><?=field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=e($m['id'])?>"><button class="ghost dark"><?=$m['active']?'Désactiver l’article':'Réactiver l’article'?></button></form></details><?php endif ?>
<?php if($lots): ?><section class="card wide"><h2>Lots reçus</h2><div class="scroll"><table><tr><th>Réception<th>Date<th>Fournisseur<th>Lot<th>Péremption<th class="num">Quantité<th class="num">Coût unitaire</tr>
<?php foreach($lots as $l): ?><tr><td><?=e($l['number'])?><td><?=e($l['received_on'])?><td><?=e($l['supplier']??'—')?><td><?=e($l['lot_number']??'—')?><td><?=e($l['expiry_date']??'—')?><td class="num"><?=e(stock_fmt($l['qty']))?><td class="num"><?=fcfa((int)round((float)$l['unit_cost']))?></tr><?php endforeach ?></table></div></section><?php endif ?>
<section class="card wide"><h2>Historique des mouvements</h2><div class="scroll"><table><tr><th>Date<th>Type<th>Pièce<th class="num">Quantité<th class="num">Solde<th class="num">Coût unitaire<th>Lot<th>Motif<th>Par</tr>
<?php foreach($moves as $s): $doc=$s['rnum']?['stock_receipt',$s['receipt_id'],$s['rnum']]:($s['xnum']?['stock_exit',$s['exit_id'],$s['xnum']]:($s['inum']?['inventory',$s['inventory_id'],$s['inum']]:null)); ?>
<tr><td><?=e(substr($s['created_at'],0,16))?><td><?=e(MOVE_KINDS[$s['kind']]??$s['kind'])?><td><?=$doc?'<a href="?r='.$doc[0].'&amp;id='.e($doc[1]).'">'.e($doc[2]).'</a>':e($s['jnum']??'—')?>
<td class="num <?=(float)$s['qty']<0?'neg':'pos'?>"><?=e(((float)$s['qty']>0?'+':'').stock_fmt($s['qty']))?><td class="num"><?=$s['balance_after']===null?'—':e(stock_fmt($s['balance_after']))?><td class="num"><?=$s['unit_cost']===null?'—':fcfa((int)round((float)$s['unit_cost']))?>
<td><?=e($s['lot_number']??'')?><td><?=e($s['reason'])?><td><?=e($s['name'])?></tr><?php endforeach ?>
<?php if(!$moves): ?><tr><td colspan="9">Aucun mouvement : l’article entrera en stock par une réception.</tr><?php endif ?></table></div>
<p><a href="?r=stock_moves&amp;material=<?=e($m['id'])?>">Filtrer et exporter ces mouvements</a></p></section>
