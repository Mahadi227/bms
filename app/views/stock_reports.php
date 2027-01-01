<?php /* Rapports de stock (020) : valorisation CMP par catégorie, consommations, réceptions par fournisseur, écarts, alertes, articles dormants ; export PDF. */
$money=fn($v)=>fcfa((int)round((float)$v)); ?>
<h1>Rapports de stock</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="stock_reports">
<label>Du<input type="date" name="from" value="<?=e($from)?>"></label><label>Au<input type="date" name="to" value="<?=e($to)?>"></label><label><button class="navy">Afficher</button></label>
<label><a class="btn ghost dark" href="?r=stock_reports&amp;from=<?=e($from)?>&amp;to=<?=e($to)?>&amp;format=pdf">Exporter en PDF</a></label></form>
<section class="card wide"><h2>Valorisation au coût moyen pondéré (aujourd’hui)</h2><div class="scroll"><table><tr><th>Catégorie<th class="num">Articles<th class="num">Ruptures<th class="num">Sous le seuil<th class="num">Valeur</tr>
<?php foreach($val as $x): ?><tr><td><?=e($x['category'])?><td class="num"><?=e($x['n'])?><td class="num"><?=e((int)$x['out_'])?><td class="num"><?=e((int)$x['low'])?><td class="num"><?=$money($x['value'])?></tr><?php endforeach ?>
<tr><th>Total<th class="num"><?=e(array_sum(array_column($val,'n')))?><th class="num"><?=e(array_sum(array_column($val,'out_')))?><th class="num"><?=e(array_sum(array_column($val,'low')))?><th class="num"><?=$money(array_sum(array_column($val,'value')))?></tr></table></div></section>
<div class="row top"><section class="card grow"><h2>Consommations de la période</h2><div class="scroll"><table><tr><th>Article<th class="num">Quantité sortie<th class="num">Bons<th class="num">Valeur</tr>
<?php foreach($use as $x): ?><tr><td><?=e($x['code'].' – '.$x['name'])?><td class="num"><?=e(stock_fmt($x['qty']).' '.$x['unit'])?><td class="num"><?=e($x['exits'])?><td class="num"><?=$money($x['value'])?></tr><?php endforeach ?>
<?php if(!$use): ?><tr><td colspan="4">Aucune sortie sur la période.</tr><?php endif ?></table></div></section>
<section class="card grow"><h2>Réceptions validées</h2><div class="scroll"><table><tr><th>Fournisseur / origine<th class="num">Réceptions<th class="num">Valeur</tr>
<?php foreach($rec as $x): ?><tr><td><?=e($x['supplier'])?><td class="num"><?=e($x['n'])?><td class="num"><?=$money($x['value'])?></tr><?php endforeach ?>
<?php if(!$rec): ?><tr><td colspan="3">Aucune réception validée sur la période.</tr><?php endif ?></table></div>
<h2>Écarts appliqués</h2><table><tr><th>Type<th class="num">Mouvements<th class="num">Valeur</tr><?php foreach($gaps as $x): ?><tr><td><?=e(MOVE_KINDS[$x['kind']]??$x['kind'])?><td class="num"><?=e($x['n'])?><td class="num"><?=$money($x['value'])?></tr><?php endforeach ?>
<?php if(!$gaps): ?><tr><td colspan="3">Aucun ajustement ni écart d’inventaire.</tr><?php endif ?></table></section></div>
<div class="row top"><section class="card grow"><h2>Alertes</h2><div class="scroll"><table><tr><th>Article<th class="num">Stock<th class="num">Seuil<th>Niveau</tr>
<?php foreach($alerts as $x): ?><tr class="<?=$x['level']==='Rupture'?'out':'low'?>"><td><a href="?r=material&amp;id=<?=e($x['id'])?>"><?=e($x['code'])?></a> <?=e($x['name'])?><td class="num"><?=e(stock_fmt($x['stock']).' '.$x['unit'])?><td class="num"><?=e(stock_fmt($x['min_stock']))?><td><?=e($x['level'])?></tr><?php endforeach ?>
<?php if(!$alerts): ?><tr><td colspan="4">Aucune alerte.</tr><?php endif ?></table></div></section>
<section class="card grow"><h2>Sans sortie depuis 90 jours</h2><div class="scroll"><table><tr><th>Article<th class="num">Stock<th class="num">Valeur<th>Dernière sortie</tr>
<?php foreach($dormant as $x): ?><tr><td><?=e($x['code'].' – '.$x['name'])?><td class="num"><?=e(stock_fmt($x['stock']).' '.$x['unit'])?><td class="num"><?=$money($x['value'])?><td><?=e($x['last_out']?substr($x['last_out'],0,10):'jamais')?></tr><?php endforeach ?>
<?php if(!$dormant): ?><tr><td colspan="4">Aucun article dormant.</tr><?php endif ?></table></div></section></div>
