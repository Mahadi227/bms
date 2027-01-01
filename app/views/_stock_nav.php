<?php /* Sous-navigation de l'espace stock (020) : uniquement les pages autorisées (stock_nav()). */
$cur=$GLOBALS['r']??''; $grp=['material'=>'materials','stock_receipt'=>'stock_receipts','inventory'=>'inventories']; ?>
<nav class="subnav no-print" aria-label="Espace stock"><?php foreach($nav as $rt=>[$l]): ?><a href="?r=<?=e($rt)?>"<?=($grp[$cur]??$cur)===$rt?' aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?></nav>
