<?php /* Historique des mouvements (020) : grand livre unique, filtres, export PDF. */
$qs=http_build_query(array_filter(['r'=>'stock_moves','material'=>get('material'),'kind'=>get('kind'),'from'=>get('from'),'to'=>get('to'),'user'=>get('user'),'q'=>get('q'),'format'=>'pdf'])); ?>
<h1>Historique des mouvements</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="stock_moves">
<label>Article<select name="material"><option value="">Tous</option><?php foreach($mats as $m): ?><option value="<?=e($m['id'])?>"<?=(int)get('material')===(int)$m['id']?' selected':''?>><?=e($m['code'].' – '.$m['name'])?></option><?php endforeach ?></select></label>
<label>Type<select name="kind"><option value="">Tous</option><?php foreach(MOVE_KINDS as $k=>$l): ?><option value="<?=e($k)?>"<?=get('kind')===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label>
<label>Du<input type="date" name="from" value="<?=e(get('from'))?>"></label><label>Au<input type="date" name="to" value="<?=e(get('to'))?>"></label>
<label>Utilisateur<select name="user"><option value="">Tous</option><?php foreach($users as $u): ?><option value="<?=e($u['id'])?>"<?=(int)get('user')===(int)$u['id']?' selected':''?>><?=e($u['name'])?></option><?php endforeach ?></select></label>
<label class="grow">Motif ou lot<input name="q" value="<?=e(get('q'))?>"></label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><h2><?=count($rows)?> mouvement(s)<?=count($rows)>=1000?' (1 000 plus récents)':''?></h2><p><a class="btn ghost dark" href="?<?=e($qs)?>">Exporter en PDF</a></p>
<div class="scroll"><table><tr><th>Date<th>Article<th>Type<th class="num">Quantité<th class="num">Solde<th class="num">Coût unitaire<th>Lot<th>Motif<th>Par</tr>
<?php foreach($rows as $s): ?><tr><td><?=e(substr($s['created_at'],0,16))?><td><a href="?r=material&amp;id=<?=e($s['material_id'])?>"><?=e($s['code'])?></a> <?=e($s['mname'])?><td><?=e(MOVE_KINDS[$s['kind']]??$s['kind'])?>
<td class="num <?=(float)$s['qty']<0?'neg':'pos'?>"><?=e(((float)$s['qty']>0?'+':'').stock_fmt($s['qty']).' '.$s['unit'])?><td class="num"><?=$s['balance_after']===null?'—':e(stock_fmt($s['balance_after']))?><td class="num"><?=$s['unit_cost']===null?'—':fcfa((int)round((float)$s['unit_cost']))?><td><?=e($s['lot_number']??'')?><td><?=e($s['reason'])?><td><?=e($s['name'])?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="9">Aucun mouvement pour ces critères.</tr><?php endif ?></table></div></section>
