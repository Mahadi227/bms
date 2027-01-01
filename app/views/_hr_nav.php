<?php /* Sous-navigation de l'espace RH (023) : uniquement les pages autorisées (hr_nav()). */
$cur=$GLOBALS['r']??''; $grp=['employee'=>'employees']; ?>
<nav class="subnav no-print" aria-label="Espace RH"><?php foreach($nav as $rt=>[$l]): ?><a href="?r=<?=e($rt)?>"<?=($grp[$cur]??$cur)===$rt?' aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?></nav>
