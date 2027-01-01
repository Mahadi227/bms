<?php /* Catalogue (020) : produits et matières premières, catégorie, type, unité, seuil, stock, coût moyen pondéré et valeur. */ ?>
<h1>Catalogue des articles</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<?php if($canManage): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Nouvel article</b> <small>le stock n’entre que par une réception validée</small></summary>
<form method="post"><?=field()?><input type="hidden" name="action" value="material">
<div class="row"><label>Code<input name="code" required maxlength="20" pattern="[A-Za-z0-9_\-]{2,20}"></label><label class="grow">Désignation<input name="name" required maxlength="120"></label>
<label>Type<select name="kind"><?php foreach(MAT_KINDS as $t): ?><option><?=e($t)?></option><?php endforeach ?></select></label></div>
<div class="row"><label>Catégorie<select name="category_id"><option value="">—</option><?php foreach($cats as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
<label>Unité<select name="unit"><?php foreach($units as $u): ?><option<?=$u==='u'?' selected':''?>><?=e($u)?></option><?php endforeach ?></select></label>
<label>Seuil minimum<input name="min_stock" inputmode="decimal" value="0"></label><label><button class="navy">Créer l’article</button></label></div></form></details><?php endif ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="materials">
<label class="grow">Recherche<input name="q" value="<?=e(get('q'))?>" placeholder="Code ou désignation"></label>
<label>Catégorie<select name="category"><option value="">Toutes</option><?php foreach($cats as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('category')===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
<label>Type<select name="kind"><option value="">Tous</option><?php foreach(MAT_KINDS as $t): ?><option<?=get('kind')===$t?' selected':''?>><?=e($t)?></option><?php endforeach ?></select></label>
<label>État<select name="state"><?php foreach([''=>'Actifs','alerte'=>'En alerte','rupture'=>'En rupture','inactif'=>'Désactivés','tous'=>'Tous'] as $v=>$l): ?><option value="<?=e($v)?>"<?=get('state')===$v?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label>
<label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><h2><?=count($rows)?> article(s) · valeur <?=fcfa((int)round(array_sum(array_map(fn($x)=>(float)$x['value'],$rows))))?></h2>
<div class="scroll"><table><tr><th>Code<th>Désignation<th>Type<th>Catégorie<th class="num">Stock<th class="num">Seuil<th class="num">CMP<th class="num">Valeur<th>État</tr>
<?php foreach($rows as $m): $lvl=$m['active']&&(float)$m['stock']<=0?'out':($m['active']&&(float)$m['min_stock']>0&&(float)$m['stock']<=(float)$m['min_stock']?'low':''); ?>
<tr class="<?=$lvl?>"><td><a href="?r=material&amp;id=<?=e($m['id'])?>"><?=e($m['code'])?></a><td><?=e($m['name'])?><td><?=e($m['kind'])?><td><?=e($m['category']??'—')?><td class="num"><?=e(stock_fmt($m['stock']).' '.$m['unit'])?><td class="num"><?=e(stock_fmt($m['min_stock']))?><td class="num"><?=fcfa((int)round((float)$m['avg_cost']))?><td class="num"><?=fcfa((int)round((float)$m['value']))?>
<td><?=!$m['active']?'<span class="badge off">Désactivé</span>':($lvl==='out'?'<span class="badge off">Rupture</span>':($lvl==='low'?'<span class="badge">Sous le seuil</span>':'<span class="badge ok">Disponible</span>'))?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="9">Aucun article pour ces critères.</tr><?php endif ?></table></div></section>
