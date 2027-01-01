<?php /* Sous-navigation de l'espace financier (021) : uniquement les pages autorisées (fin_nav()). */
$cur=$GLOBALS['r']??''; $grp=['refund'=>'refunds','cash_exit'=>'cash_vouchers']; ?>
<nav class="subnav no-print" aria-label="Espace financier"><?php foreach($nav as $rt=>[$l]): ?><a href="?r=<?=e($rt)?>"<?=($grp[$cur]??$cur)===$rt?' aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?></nav>
