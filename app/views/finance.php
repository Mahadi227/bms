<?php /* Tableau de bord financier (021) : recettes, encaissements, dépenses et soldes séparés, comparaison de périodes, créances, caisses, tâches en attente. */
$cmp=function(string $i) use($k,$c): string { $d=$k[$i]-$c[$i]; return '<small>'.e($c[$i]||$k[$i]?pct($k[$i],$c[$i]):'—').' vs '.e(fcfa($c[$i])).'</small>'; }; ?>
<h1><?=e($title)?></h1>
<?php require __DIR__.'/_fin_nav.php'; ?>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="finance">
<label>Du<input type="date" name="from" value="<?=e($P['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($P['to'])?>"></label>
<label>Comparer à<select name="compare"><option value="prev">Période précédente</option><option value="n1"<?=$P['cmp']==='n1'?' selected':''?>>Même période N-1</option></select></label>
<?php if($agencies): ?><label>Agence<select name="agency"><option value="">Toutes</option><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('agency')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
<label><button class="navy">Afficher</button></label></form>
<p class="hint"><?=e($P['label'])?> : du <?=e($P['pfrom'])?> au <?=e($P['pto'])?>. Recettes, encaissements, dépenses et soldes sont calculés séparément à partir des opérations d’origine.</p>
<div class="row"><div class="card kpi"><span>Recettes</span><b><a href="?r=finance_revenue&amp;from=<?=e($P['from'])?>&amp;to=<?=e($P['to'])?>"><?=fcfa($k['recettes'])?></a></b><?=$cmp('recettes')?></div>
<div class="card kpi"><span>Encaissements nets</span><b><a href="?r=finance_flows&amp;type=encaissement&amp;from=<?=e($P['from'])?>&amp;to=<?=e($P['to'])?>"><?=fcfa($k['enc_nets'])?></a></b><?=$cmp('enc_nets')?></div>
<div class="card kpi"><span>Dépenses décaissées</span><b><a href="?r=finance_expenses&amp;from=<?=e($P['from'])?>&amp;to=<?=e($P['to'])?>"><?=fcfa($k['depenses'])?></a></b><?=$cmp('depenses')?></div>
<div class="card kpi<?=$k['solde']<0?' warn':''?>"><span>Solde de trésorerie</span><b><?=fcfa($k['solde'])?></b><?=$cmp('solde')?></div></div>
<div class="row"><div class="card kpi<?=$rec['due']?' warn':''?>"><span>Créances clients (à date)</span><b><a href="?r=finance_receivables"><?=fcfa($rec['due'])?></a></b><small><?=e($rec['n'])?> document(s), dont <?=e($rec['old'])?> de plus de 60 jours</small></div>
<div class="card kpi"><span>Paiements partiels</span><b><a href="?r=finance_receivables&amp;state=partial"><?=e($rec['partial'])?></a></b><small>documents partiellement payés</small></div>
<div class="card kpi<?=$pend['req']?' warn':''?>"><span>Sorties de caisse en attente</span><b><a href="?r=finance_expenses"><?=e((int)$pend['req'])?></a></b><small><?=e((int)$pend['appr'])?> autorisée(s) à décaisser · <?=fcfa($pend['appr_t'])?></small></div>
<div class="card kpi<?=$anomalies?' warn':''?>"><span>Anomalies détectées</span><b><a href="?r=finance_controls"><?=e($anomalies)?></a></b><small>contrôles de cohérence</small></div></div>
<div class="row top"><section class="card grow"><h2>Détail de la période</h2><table><tr><th>Indicateur<th class="num">Période<th class="num"><?=e($P['label'])?></tr>
<?php foreach(FIN_KPI_LABELS as $i=>$l): ?><tr><td><?=e($l)?><td class="num"><?=$i==='annulations'?e($k[$i]):fcfa($k[$i])?><td class="num"><?=$i==='annulations'?e($c[$i]):fcfa($c[$i])?></tr><?php endforeach ?></table></section>
<section class="card grow"><h2>Situation des caisses ouvertes</h2><?php if(!$open): ?><p>Aucune caisse ouverte.</p><?php else: ?><div class="scroll"><table><tr><th>Caisse<th>Caissier<th>Agence<th>Ouverte le<th class="num">Encaissé<th class="num">Espèces attendues</tr>
<?php foreach($open as $s): ?><tr><td>#<?=e($s['id'])?><td><?=e($s['cashier'])?><td><?=e($s['agency'])?><td><?=e(substr($s['opened_at'],0,16))?><td class="num"><?=fcfa($s['t']['total'])?><td class="num"><?=fcfa($s['t']['expected'])?></tr><?php endforeach ?>
<tr><th colspan="4">Total<th class="num"><?=fcfa(array_sum(array_map(fn($s)=>$s['t']['total'],$open)))?><th class="num"><?=fcfa(array_sum(array_map(fn($s)=>$s['t']['expected'],$open)))?></tr></table></div><?php endif ?>
<p><?php if(can('cash.supervise')): ?><a href="?r=cash">Supervision détaillée des caisses</a> · <?php endif ?>Remboursements : <b><?=$refundsOn?'activés':'désactivés'?></b><?=$refundsPending?' · <a href="?r=refunds">'.e($refundsPending).' en cours</a>':''?></p></section></div>
