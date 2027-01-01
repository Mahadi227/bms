<?php /* Vue générique de rapport : $title, $sections, $route, $filters (champs GET conservés), $agencies, $canExport, $extraForm (HTML optionnel) */
$qs=fn(array $add)=>'?'.http_build_query(array_merge(['r'=>$route],array_intersect_key($_GET,array_flip(['from','to','day','agency','s'])),$filters,$add)); ?>
<h1><?=e($title)?></h1>
<?php if(isset($navFile)) require __DIR__."/$navFile.php"; ?>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="<?=e($route)?>">
<?php if(isset($filters['day'])): ?><label>Jour<input type="date" name="day" value="<?=e($filters['day'])?>"></label>
<?php else: ?><label>Du<input type="date" name="from" value="<?=e($filters['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($filters['to'])?>"></label><?php endif ?>
<?php if($agencies): ?><label>Agence<select name="agency"><option value="">Toutes</option><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('agency')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
<?=$extraForm??''?><label><button class="navy">Afficher</button></label></form>
<?php if($canExport): ?><p class="no-print"><a class="btn navy" href="<?=e($qs(['format'=>'pdf']))?>">Exporter en PDF</a> <a class="btn navy" href="<?=e($qs(['format'=>'xlsx']))?>">Exporter en Excel</a><?php if(!empty($csv)): ?> <a class="btn navy" href="<?=e($qs(['format'=>'csv']))?>">Exporter en CSV</a><?php endif ?></p><?php endif ?>
<?php foreach($sections as $s): ?><section class="card wide"><h2><?=e($s['title'])?></h2><div class="scroll"><table><tr><?php foreach($s['head'] as $h): ?><th><?=e($h)?><?php endforeach ?></tr>
<?php foreach($s['rows'] as $row): ?><tr><?php foreach(array_values($row) as $i=>$c): ?><td><?=e(cell_text($c,in_array($i,$s['money'],true)))?><?php endforeach ?></tr><?php endforeach ?>
<?php if(!$s['rows']): ?><tr><td colspan="<?=count($s['head'])?>">Aucune donnée.</tr><?php endif ?></table></div></section><?php endforeach ?>
