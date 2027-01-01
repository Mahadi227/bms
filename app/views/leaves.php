<?php /* Congés et absences justifiées (023) : demandes reçues par l'agent RH, validées par une autre personne, justificatifs. */
$LS=['Demandée'=>'À valider','Validée'=>'Validé','Refusée'=>'Refusé','Annulée'=>'Annulé'];
$hid=fn($id,$a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">'; ?>
<h1>Congés et absences</h1>
<?php require __DIR__.'/_hr_nav.php'; ?>
<?php if($canRec): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Enregistrer une demande de congé ou une absence justifiée</b></summary>
<form method="post" enctype="multipart/form-data"><?=field()?><input type="hidden" name="action" value="record">
<div class="row"><label class="grow">Employé<select name="employee_id" required><option value="">—</option><?php foreach($emps as $x): ?><option value="<?=e($x['id'])?>"><?=e($x['name'])?> (<?=e($x['number'])?>)</option><?php endforeach ?></select></label>
<label>Type<select name="type" required><?php foreach(LEAVE_TYPES as $t): ?><option><?=e($t)?></option><?php endforeach ?></select></label><label>Du<input type="date" name="start_date" required></label><label>Au<input type="date" name="end_date" required></label></div>
<div class="row"><label class="grow">Motif<input name="reason" maxlength="255"></label><label class="grow">Justificatif <small>(certificat, convocation…)</small><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg"></label></div>
<button class="navy">Enregistrer la demande</button></form></details><?php endif ?>
<form method="get" class="row filters"><input type="hidden" name="r" value="leaves"><label>Statut<select name="status"><option value="">Tous</option><?php foreach($LS as $k=>$l): ?><option value="<?=e($k)?>"<?=$status===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>#<th>Employé<th>Type<th>Période<th class="num">Jours<th>Motif<th>Justif.<th>Reçue par<th>Statut<th>Décision</tr>
<?php foreach($rows as $l): $id=$l['id']; ?><tr><td><?=e($id)?><td><?=e($l['name'])?> <small><?=e($l['number'])?></small><td><?=e($l['type'])?><td><?=e($l['start_date'])?> → <?=e($l['end_date'])?><td class="num"><?=e($l['days'])?><td><?=e($l['reason']??'')?>
<td><?=$l['file']?'<a href="?r=hr_file&amp;id='.e($l['file']).'">'.e($l['files']).'</a>':'—'?><?php if($canDoc && in_array($l['status'],['Demandée','Validée'],true)): ?><form method="post" enctype="multipart/form-data" class="inline"><?=$hid($id,'doc')?><input type="file" name="file" required aria-label="Justificatif" accept=".pdf,.png,.jpg,.jpeg"><button class="ghost dark">Joindre</button></form><?php endif ?>
<td><?=e($l['recorder'])?><td><span class="badge<?=$l['status']==='Validée'?' ok':(in_array($l['status'],['Refusée','Annulée'],true)?' off':'')?>"><?=e($LS[$l['status']])?></span>
<td><?php if($l['status']==='Demandée' && $canVal && (int)$l['recorded_by']!==uid() && (int)($l['emp_user']??0)!==uid()): ?>
<form method="post" class="inline"><?=$hid($id,'validate')?><button class="navy">Valider</button></form><form method="post" class="inline"><?=$hid($id,'refuse')?><input name="note" required maxlength="255" placeholder="Motif du refus" aria-label="Motif du refus"><button class="danger">Refuser</button></form>
<?php elseif($l['status']==='Demandée' && $canVal): ?><small>Validation par une autre personne.</small><?php else: ?><?=e($l['decider']??'')?><?=$l['decision_note']?' : '.e($l['decision_note']):''?><?php endif ?>
<?php if(($l['status']==='Demandée' && ((int)$l['recorded_by']===uid()||$canVal)) || ($l['status']==='Validée' && $canVal)): ?><form method="post" class="inline"><?=$hid($id,'cancel')?><input name="note" required maxlength="255" placeholder="Motif d’annulation" aria-label="Motif d’annulation"><button class="ghost dark">Annuler</button></form><?php endif ?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="10">Aucune demande.</tr><?php endif ?></table></div></section>
