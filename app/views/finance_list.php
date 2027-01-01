<?php /* Liste financière générique (021) : filtres de période, comparaison, agence, filtre propre à la page, sections, liens vers les pièces, exports PDF / Excel. */
$linkCol=['finance_revenue'=>2,'finance_flows'=>2,'finance_receivables'=>0][$route]??null;
$qs=fn(array $add)=>'?'.http_build_query(array_merge(array_intersect_key($_GET,array_flip(['r','from','to','agency','compare','type','state'])),['r'=>$route],$add)); ?>
<h1><?=e($title)?></h1>
<?php require __DIR__.'/_fin_nav.php'; ?>
<p class="hint"><?=e($hint)?></p>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="<?=e($route)?>">
<?php if($P): ?><label>Du<input type="date" name="from" value="<?=e($P['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($P['to'])?>"></label><?php endif ?>
<?php if($agencies): ?><label>Agence<select name="agency"><option value="">Toutes</option><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('agency')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
<?=$filters?><label><button class="navy">Afficher</button></label></form>
<p class="no-print"><?php if(can('finance.export')): ?><a class="btn navy" href="<?=e($qs(['format'=>'pdf']))?>">Exporter en PDF</a> <a class="btn navy" href="<?=e($qs(['format'=>'xlsx']))?>">Exporter en Excel</a> <?php endif ?>
<?php if(!empty($extraLink)): ?><a class="btn ghost dark" href="?r=<?=e($extraLink[0])?>"><?=e($extraLink[1])?></a><?php endif ?></p>
<?php $first=true; foreach($sections as $s): ?><section class="card wide"><h2><?=e($s['title'])?></h2><div class="scroll"><table><tr><?php foreach($s['head'] as $i=>$h): ?><th<?=in_array($i,$s['money'],true)?' class="num"':''?>><?=e($h)?><?php endforeach ?></tr>
<?php foreach($s['rows'] as $n=>$row): ?><tr><?php foreach(array_values($row) as $i=>$c): $txt=e(cell_text($c,in_array($i,$s['money'],true))); ?><td<?=in_array($i,$s['money'],true)?' class="num"':''?>><?=$first&&$i===$linkCol&&!empty($links[$n])?'<a href="?r='.e($links[$n]).'">'.$txt.'</a>':$txt?><?php endforeach ?></tr><?php endforeach ?>
<?php if(!$s['rows']): ?><tr><td colspan="<?=count($s['head'])?>">Aucune donnée.</tr><?php endif ?></table></div></section><?php $first=false; endforeach ?>
