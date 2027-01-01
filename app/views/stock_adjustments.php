<?php /* Ajustements de stock (020) : proposition avec motif, approbation ou refus motivé par un autre responsable habilité. */ ?>
<h1>Ajustements de stock</h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<p class="hint">Une correction de stock (casse, perte, erreur de saisie…) est proposée avec un motif ; elle ne s’applique qu’après approbation par un autre responsable habilité.</p>
<?php if($canAdj): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Proposer un ajustement</b></summary>
<form method="post" class="row"><?=field()?><input type="hidden" name="action" value="propose">
<label class="grow">Article<select name="material_id" required><option value="">—</option><?php foreach($mats as $m): ?><option value="<?=e($m['id'])?>"><?=e($m['code'].' – '.$m['name'].' ('.stock_fmt($m['stock']).' '.$m['unit'].' enregistrés)')?></option><?php endforeach ?></select></label>
<label>Stock réellement constaté<input name="qty_counted" required inputmode="decimal"></label><label class="grow">Motif<input name="reason" required maxlength="255"></label><label><button class="navy">Proposer</button></label></form></details><?php endif ?>
<form class="row filters" method="get"><input type="hidden" name="r" value="stock_adjustments"><label>Statut<select name="status"><option value="">Tous</option><?php foreach(ADJ_LABELS as $v=>$l): ?><option value="<?=e($v)?>"<?=get('status')===$v?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>N°<th>Date<th>Article<th class="num">Enregistré<th class="num">Constaté<th class="num">Écart<th>Motif<th>Proposé par<th>Décision</tr>
<?php foreach($rows as $j): ?><tr><td><?=e($j['number'])?><td><?=e(substr($j['proposed_at'],0,16))?><td><a href="?r=material&amp;id=<?=e($j['material_id'])?>"><?=e($j['code'])?></a> <?=e($j['mname'])?>
<td class="num"><?=e(stock_fmt($j['qty_system']))?><td class="num"><?=e(stock_fmt($j['qty_counted']))?><td class="num <?=(float)$j['delta']<0?'neg':'pos'?>"><?=e(((float)$j['delta']>0?'+':'').stock_fmt($j['delta']).' '.$j['unit'])?><td><?=e($j['reason'])?><td><?=e($j['proposer'])?>
<td><?php if($j['status']==='Proposé' && $canApp && (int)$j['proposed_by']!==uid()): ?>
<?php if(round((float)$j['cur']-(float)$j['qty_system'],2)!=0.0): ?><p class="hint">Le stock a bougé depuis la proposition (<?=e(stock_fmt($j['cur']))?> aujourd’hui) : l’écart proposé sera appliqué tel quel.</p><?php endif ?>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($j['id'])?>"><input name="note" maxlength="255" placeholder="Observation / motif du refus" aria-label="Observation <?=e($j['number'])?>"><button name="action" value="approve" class="navy">Approuver</button><button name="action" value="refuse" class="danger">Refuser</button></form>
<?php else: ?><span class="badge<?=$j['status']==='Approuvé'?' ok':($j['status']==='Refusé'?' off':'')?>"><?=e(ADJ_LABELS[$j['status']]??$j['status'])?></span><?=$j['decider']?' <small>'.e($j['decider']).($j['decision_note']?' : '.e($j['decision_note']):'').'</small>':''?><?php endif ?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="9">Aucun ajustement.</tr><?php endif ?></table></div></section>
