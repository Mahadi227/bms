<?php /* Tableau de bord du stock (020) : chiffres clés, tâches selon permissions, alertes, demandes de matières de la production, derniers mouvements. */ ?>
<h1>Stocks et magasin</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<div class="row"><div class="card kpi"><span>Articles actifs</span><b><a href="?r=materials"><?=e($k['n'])?></a></b></div>
<div class="card kpi"><span>Valeur du stock (CMP)</span><b><?=fcfa((int)round((float)$k['value']))?></b></div>
<div class="card kpi<?=$k['out_']?' warn':''?>"><span>Ruptures</span><b><a href="?r=materials&amp;state=rupture"><?=e((int)$k['out_'])?></a></b></div>
<div class="card kpi<?=$k['low']?' warn':''?>"><span>Sous le seuil</span><b><a href="?r=materials&amp;state=alerte"><?=e((int)$k['low'])?></a></b></div></div>
<?php if($todo): ?><section class="card wide"><h2>À traiter</h2><div class="row"><?php foreach($todo as [$l,$n,$rt]): ?><div class="card kpi<?=$n?' warn':''?>"><span><?=e($l)?></span><b><a href="?r=<?=e($rt)?>"><?=e($n)?></a></b></div><?php endforeach ?></div></section><?php endif ?>
<section class="card wide"><h2>Alertes de stock</h2><?php if(!$alerts): ?><p>Aucun article en rupture ni sous son seuil minimum.</p><?php else: ?>
<div class="scroll"><table><tr><th>Article<th>Catégorie<th class="num">Stock<th class="num">Seuil<th>Niveau</tr>
<?php foreach($alerts as $x): ?><tr class="<?=$x['level']==='Rupture'?'out':'low'?>"><td><a href="?r=material&amp;id=<?=e($x['id'])?>"><?=e($x['code'].' – '.$x['name'])?></a><td><?=e($x['category']??'—')?><td class="num"><?=e(stock_fmt($x['stock']).' '.$x['unit'])?><td class="num"><?=e(stock_fmt($x['min_stock']))?><td><span class="badge<?=$x['level']==='Rupture'?' off':''?>"><?=e($x['level'])?></span></tr><?php endforeach ?></table></div><?php endif ?></section>
<?php if($requests): ?><section class="card wide"><h2>Demandes de matières de la production</h2><p class="hint">Validées par la hiérarchie de production à leur création : le magasin les sert ou les refuse avec un motif.</p>
<div class="scroll"><table><tr><th>Demande<th>Bon de production<th>Demandeur<th>Articles<th>Justification<th></tr>
<?php foreach($requests as $m): ?><tr><td><?=e($m['number'])?><td><a href="?r=production&amp;id=<?=e($m['pid'])?>"><?=e($m['pnum'])?></a><td><?=e($m['requester'])?><td><?=e($m['items'])?><td><?=e($m['reason'])?>
<td><?php if($issue): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($m['id'])?>"><button name="action" value="issue" class="navy">Servir (bon de sortie)</button></form>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($m['id'])?>"><input name="reason" placeholder="Motif du refus" required maxlength="255" aria-label="Motif du refus <?=e($m['number'])?>"><button name="action" value="refuse" class="danger">Refuser</button></form><?php endif ?></tr><?php endforeach ?></table></div></section><?php endif ?>
<div class="row top"><section class="card grow"><h2>Derniers mouvements</h2><div class="scroll"><table><tr><th>Date<th>Article<th>Type<th class="num">Quantité<th class="num">Solde</tr>
<?php foreach($moves as $s): ?><tr><td><?=e(substr($s['created_at'],0,16))?><td><a href="?r=material&amp;id=<?=e($s['material_id'])?>"><?=e($s['code'])?></a><td><?=e(MOVE_KINDS[$s['kind']]??$s['kind'])?><td class="num <?=(float)$s['qty']<0?'neg':'pos'?>"><?=e(((float)$s['qty']>0?'+':'').stock_fmt($s['qty']).' '.$s['unit'])?><td class="num"><?=$s['balance_after']===null?'—':e(stock_fmt($s['balance_after']))?></tr><?php endforeach ?>
<?php if(!$moves): ?><tr><td colspan="5">Aucun mouvement.</tr><?php endif ?></table></div><p><a href="?r=stock_moves">Tout l’historique</a></p></section>
<section class="card grow"><h2>Derniers bons de sortie</h2><div class="scroll"><table><tr><th>Bon<th>Date<th>Doit<th>Production</tr>
<?php foreach($exits as $x): ?><tr><td><a href="?r=stock_exit&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a><td><?=e(substr($x['created_at'],0,10))?><td><?=e($x['beneficiary']??'—')?><td><?=e($x['pnum']??'—')?></tr><?php endforeach ?>
<?php if(!$exits): ?><tr><td colspan="4">Aucun bon de sortie.</tr><?php endif ?></table></div><p><a href="?r=stock_exits">Demandes et bons de sortie</a></p></section></div>
