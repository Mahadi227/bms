<?php /* Contrôles de cohérence financière (021) : chaque règle du moteur vérifiée sur les données ; lecture seule. */
$total=array_sum(array_map(fn($x)=>count($x[2]),$checks)); ?>
<h1><?=e($title)?></h1>
<?php require __DIR__.'/_fin_nav.php'; ?>
<p class="hint">Vérifications automatiques des règles financières. Une anomalie se corrige par la procédure prévue (annulation motivée, déclaration d’écart…), jamais par une modification directe.</p>
<?php if($agencies): ?><form method="get" class="row filters no-print"><input type="hidden" name="r" value="finance_controls"><label>Agence<select name="agency"><option value="">Toutes</option><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('agency')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><label><button class="navy">Afficher</button></label></form><?php endif ?>
<section class="card wide"><h2><?=$total?e($total).' anomalie(s)':'Aucune anomalie'?></h2><div class="scroll"><table><tr><th>Contrôle<th>Règle<th class="num">Anomalies<th>Résultat</tr>
<?php foreach($checks as [$l,$why,$rows]): ?><tr class="<?=$rows?'low':''?>"><td><?=e($l)?><td><?=e($why)?><td class="num"><?=e(count($rows))?><td><?=$rows?'<span class="badge off">À examiner</span>':'<span class="badge ok">Conforme</span>'?></tr><?php endforeach ?></table></div></section>
<?php foreach($checks as [$l,,$rows]) if($rows): ?><section class="card wide"><h2><?=e($l)?></h2><div class="scroll"><table><tr><th>Date<th>Pièce<th>Détail</tr>
<?php foreach(array_slice($rows,0,100) as [$d,$ref,$det,$lk]): ?><tr><td><?=e(substr((string)$d,0,16))?><td><?=$lk?'<a href="?r='.e($lk).'">'.e($ref).'</a>':e($ref)?><td><?=e($det)?></tr><?php endforeach ?></table></div></section><?php endif ?>
