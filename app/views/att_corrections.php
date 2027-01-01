<?php /* Corrections de pointage (023) : préparées (ajout d'un pointage manquant ou neutralisation d'un pointage erroné), validées par une autre personne. */
$CS=['Préparée'=>'À valider','Validée'=>'Validée','Refusée'=>'Refusée','Annulée'=>'Retirée']; ?>
<h1>Corrections de pointage</h1>
<?php require __DIR__.'/_hr_nav.php'; ?>
<?php if($canPrep): ?><details class="card wide paper-form" id="new"<?=$pe?' open':''?>><summary><b>Préparer une correction</b> <small>le pointage d’origine n’est jamais modifié</small></summary>
<form method="get" class="row"><input type="hidden" name="r" value="att_corrections"><label class="grow">Employé<select name="employee" required><option value="">—</option><?php foreach($emps as $x): ?><option value="<?=e($x['id'])?>"<?=$pe===(int)$x['id']?' selected':''?>><?=e($x['name'])?> (<?=e($x['number'])?>)</option><?php endforeach ?></select></label>
<label>Jour<input type="date" name="day" value="<?=e($pday??'')?>" max="<?=e(date('Y-m-d'))?>" required></label><label><button class="ghost dark">Voir les pointages du jour</button></label></form>
<?php if($pe && $pday): ?><p>Pointages du <?=e($pday)?> : <?=$punches?e(implode(' · ',array_map(fn($p)=>substr($p['punched_at'],11,5).' ('.$p['source'].')',$punches))):'aucun'?></p>
<form method="post" enctype="multipart/form-data"><?=field()?><input type="hidden" name="action" value="prepare"><input type="hidden" name="employee_id" value="<?=e($pe)?>"><input type="hidden" name="day" value="<?=e($pday)?>">
<div class="row"><label class="check"><input type="radio" name="kind" value="ajout" checked> Ajouter un pointage oublié à</label><label>Heure<input type="time" name="time"></label></div>
<?php if($punches): ?><div class="row"><label class="check"><input type="radio" name="kind" value="annulation"> Neutraliser le pointage erroné</label><label><select name="punch_id"><?php foreach($punches as $p): ?><option value="<?=e($p['id'])?>"><?=e(substr($p['punched_at'],11,8))?> – <?=e($p['device']??$p['source'])?></option><?php endforeach ?></select></label></div><?php endif ?>
<div class="row"><label class="grow">Motif<input name="reason" required maxlength="255"></label><label class="grow">Justificatif <small>(facultatif)</small><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg"></label></div>
<button class="navy">Préparer la correction</button></form><?php endif ?></details><?php endif ?>
<form method="get" class="row filters"><input type="hidden" name="r" value="att_corrections"><label>Statut<select name="status"><option value="">Tous</option><?php foreach($CS as $k=>$l): ?><option value="<?=e($k)?>"<?=$status===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>#<th>Employé<th>Jour<th>Correction<th>Motif<th>Préparée par<th>Statut<th>Décision</tr>
<?php foreach($rows as $c): $id=$c['id']; ?><tr><td><?=e($id)?><td><?=e($c['name'])?> <small><?=e($c['number'])?></small><td><?=e($c['day'])?>
<td><?=$c['action']==='ajout'?'Ajout à '.e(substr((string)$c['punched_at'],11,5)):'Neutralisation du pointage de '.e(substr((string)$c['orig'],11,8))?><?=$c['file']?' <a href="?r=hr_file&amp;id='.e($c['file']).'">justificatif</a>':''?>
<td><?=e($c['reason'])?><td><?=e($c['preparer'])?><br><small><?=e(substr($c['prepared_at'],0,16))?></small><td><span class="badge<?=$c['status']==='Validée'?' ok':(in_array($c['status'],['Refusée','Annulée'],true)?' off':'')?>"><?=e($CS[$c['status']])?></span>
<td><?php if($c['status']==='Préparée'): ?>
<?php if($canVal && (int)$c['prepared_by']!==uid() && (int)($c['emp_user']??0)!==uid()): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="action" value="validate"><button class="navy">Valider</button></form>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="action" value="refuse"><input name="note" required maxlength="255" placeholder="Motif du refus" aria-label="Motif du refus"><button class="danger">Refuser</button></form>
<?php elseif($canVal): ?><small>Validation par une autre personne.</small><?php endif ?>
<?php if((int)$c['prepared_by']===uid()): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($id)?>"><input type="hidden" name="action" value="cancel"><button class="ghost dark">Retirer</button></form><?php endif ?>
<?php else: ?><?=e($c['decider']??'')?><?=$c['decision_note']?' : '.e($c['decision_note']):''?><?php endif ?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucune correction.</tr><?php endif ?></table></div></section>
