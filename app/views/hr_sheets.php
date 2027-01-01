<?php /* Feuilles de présence mensuelles (023) : préparées (agent RH), validées par une autre personne puis figées ; exports. */
$SS=['Préparée'=>'À valider','Validée'=>'Validée','Refusée'=>'Refusée']; ?>
<h1>Feuilles de présence<?=$s?' – '.e($s['month']).' – '.e($s['agency']):''?></h1>
<?php require __DIR__.'/_hr_nav.php'; ?>
<?php if($s): ?>
<p>Statut : <span class="badge<?=$s['status']==='Validée'?' ok':($s['status']==='Refusée'?' off':'')?>"><?=e($SS[$s['status']])?></span> · préparée par <?=e($s['preparer'])?> le <?=e(substr($s['prepared_at'],0,16))?><?=$s['decider']?' · décision : '.e($s['decider']).' le '.e(substr($s['decided_at'],0,16)):''?><?=$s['decision_note']?' – '.e($s['decision_note']):''?></p>
<p class="no-print"><button class="ghost dark" data-print>Imprimer</button><?php if(can('hr.export')): foreach(['pdf'=>'PDF','xlsx'=>'Excel','csv'=>'CSV'] as $fk=>$fl): ?> <a class="btn navy" href="?r=hr_sheets&amp;id=<?=e($s['id'])?>&amp;format=<?=$fk?>">Exporter en <?=$fl?></a><?php endforeach; endif ?></p>
<?php if($s['status']==='Préparée' && $canVal): ?><?php if((int)$s['prepared_by']===uid()): ?><p class="hint">Vous avez préparé cette feuille : elle est validée par une autre personne.</p><?php else: ?>
<section class="card wide no-print"><h2>Décision</h2><form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($s['id'])?>"><input type="hidden" name="action" value="validate"><button class="navy">Valider et figer la feuille</button></form>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($s['id'])?>"><input type="hidden" name="action" value="refuse"><input name="note" required maxlength="255" placeholder="Motif du refus" aria-label="Motif du refus"><button class="danger">Refuser</button></form></section><?php endif ?><?php endif ?>
<section class="card wide"><h2><?=e($sec['title'])?></h2><div class="scroll"><table><tr><?php foreach($sec['head'] as $h): ?><th><?=e($h)?><?php endforeach ?></tr>
<?php foreach($sec['rows'] as $row): ?><tr><?php foreach($row as $c): ?><td><?=e((string)$c)?><?php endforeach ?></tr><?php endforeach ?></table></div></section>
<p class="no-print"><a href="?r=hr_sheets">Toutes les feuilles</a></p><script src="<?=e(asset('print.js'))?>" defer></script>
<?php else: ?>
<?php if($canPrep): ?><section class="card wide"><h2>Préparer la feuille d’un mois terminé</h2><form method="post" class="row"><?=field()?><input type="hidden" name="action" value="prepare">
<label>Mois<input type="month" name="month" value="<?=e(date('Y-m',strtotime('first day of last month')))?>" max="<?=e(date('Y-m',strtotime('first day of last month')))?>" required></label>
<?php if($agencies): ?><label>Agence<select name="agency_id"><?php foreach($agencies as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
<label><button class="navy">Calculer et préparer</button></label></form><p class="hint">La feuille reprend les présences calculées (pointages, corrections validées, congés validés). Une fois validée par le responsable RH, elle est figée : les pointages bruts de ce mois deviennent purgeables après la durée de conservation.</p></section><?php endif ?>
<section class="card wide"><div class="scroll"><table><tr><th>Mois<th>Agence<th class="num">Employés<th>Préparée par<th>Statut<th>Décision</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=hr_sheets&amp;id=<?=e($x['id'])?>"><?=e($x['month'])?></a><td><?=e($x['agency'])?><td class="num"><?=e($x['n'])?><td><?=e($x['preparer'])?><td><span class="badge<?=$x['status']==='Validée'?' ok':($x['status']==='Refusée'?' off':'')?>"><?=e($SS[$x['status']])?></span><td><?=e($x['decider']??'')?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="6">Aucune feuille.</tr><?php endif ?></table></div></section>
<?php endif ?>
