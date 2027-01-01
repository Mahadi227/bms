<?php $st=$pr['status']; $id=$pr['id']; $hid=fn($a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">';
$late=$pr['due_date'] && $pr['due_date']<date('Y-m-d') && in_array($st,PROD_ACTIVE,true); $locked=$st!=='Brouillon'; ?>
<h1>Bon de production <?=e($pr['number'])?> <span class="badge<?=in_array($st,['Reprise','Annulée'],true)?' off':''?>"><?=e(prod_label($st))?></span><?=$late?' <span class="badge off">En retard</span>':''?></h1>
<p>Commande <b><?=e($pr['qnum']??'#'.$pr['quote_id'])?></b> (<?=e($pr['qstatus'])?>) · Client <?=e($pr['customer'])?> · créé par <?=e($pr['author'])?> le <?=e($pr['created_at'])?><?=$pr['validator']?' · validé par '.e($pr['validator']).' le '.e($pr['validated_at']):''?><?=$pr['rework_count']?' · '.e($pr['rework_count']).' reprise(s)':''?></p>
<p class="no-print"><a class="btn navy" href="?r=production&amp;id=<?=e($id)?>&amp;format=pdf">Bon PDF</a> <a href="?r=production&amp;id=<?=e($id)?>&amp;format=print">Version imprimable</a> · <a href="?r=productions">Retour</a></p>
<div class="row top">
<section class="card grow"><h2>Dossier technique</h2><table><tr><th>Désignation<th>Quantité</tr><?php foreach($items as $i): ?><tr><td><?=e($i['label'])?><td><?=e($i['qty'])?></tr><?php endforeach ?></table>
<p>Atelier : <b><?=e($pr['dept']??'à définir')?></b> · Priorité : <b><?=e(PRIORITIES[$pr['priority']]??'')?></b> · Échéance : <b><?=e($pr['due_date']??'à définir')?></b></p>
<?php if(has_prod_fiche()): $dims=trim(dim_txt($pr['width'],$pr['width_unit']).' × '.dim_txt($pr['height'],$pr['height_unit']),' ×'); ?>
<dl class="fiche-sum"><dt>Travaux</dt><dd><?php foreach(array_filter(explode(',',(string)$pr['work_types'])) as $t): ?><span class="badge"><?=e($t)?></span> <?php endforeach ?><?=$pr['work_types']?'':'—'?></dd>
<dt>Tâches à exécuter</dt><dd><?=e($pr['tasks']??'—')?></dd>
<dt>Dimensions</dt><dd><?=e($dims?:'—')?><?=$pr['other_dims']?' · '.e($pr['other_dims']):''?></dd><dt>Nombre à produire</dt><dd><?=e($pr['qty_to_produce']??'—')?></dd>
<?php if($pr['result']||$pr['qc_note']): ?><dt>Résultat</dt><dd><?=e($pr['result']??'')?><?=$pr['qc_note']?' <small>(contrôle : '.e($pr['qc_status']??'').' – '.e($pr['qc_note']).')</small>':''?></dd><?php endif ?></dl><?php endif ?>
<h3>Informations et détails à respecter</h3><p class="pre"><?=nl2br(e($pr['instructions']??'—'))?></p>
<h3>Fichiers du client et techniques</h3><ul><?php foreach($files as $f): ?><li><a href="?r=attachment&amp;id=<?=e($f['id'])?>"><?=e($f['name'])?></a> <small>(<?=e($f['kind'])?>, <?=e(round($f['size']/1024))?> Ko, <?=e($f['created_at'])?>)</small></li><?php endforeach ?><?=$files?'':'<li>Aucun fichier.</li>'?></ul>
<?php if($mgr && in_array($st,PROD_ACTIVE,true)): ?><form method="post" action="?r=attachment" enctype="multipart/form-data" class="row"><?=field()?><input type="hidden" name="quote_id" value="<?=e($pr['quote_id'])?>"><input type="hidden" name="production_id" value="<?=e($id)?>"><label class="grow">Ajouter un fichier technique<input type="file" name="file" required></label><label><button class="ghost dark">Envoyer</button></label></form><?php endif ?>
</section>

</div>
<?php if($canEdit && in_array($st,PROD_ACTIVE,true)): ?><details class="card wide paper-form"<?=$st==='Brouillon'?' open':''?>><summary><b>Modifier la fiche de transmission de travaux</b> <small>atelier, délai, tâches, travaux, dimensions, résultat</small></summary>
<form method="post"><?=$hid('edit')?>
<fieldset class="fiche"><legend>Planification</legend><div class="row">
<label>Atelier<select name="department_id"><option value="">À définir</option><?php foreach($depts as $k=>$n): ?><option value="<?=e($k)?>"<?=$pr['department_id']==$k?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
<label>Priorité<select name="priority"><?php foreach(PRIORITIES as $k=>$l): ?><option value="<?=$k?>"<?=(int)$pr['priority']===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label>
<label>Délai de livraison<input type="date" name="due_date" value="<?=e($pr['due_date']??'')?>"></label></div></fieldset>
<?php if(has_prod_fiche()){ $fv=$pr+['_result'=>1]; require __DIR__.'/_prod_fiche_form.php'; } else { ?><label>Instructions techniques<textarea name="instructions" rows="5" maxlength="5000"><?=e($pr['instructions']??'')?></textarea></label><?php } ?>
<?php if($locked): ?><label>Motif de la modification <small>(obligatoire : bon validé)</small><input name="reason" required maxlength="255"></label><?php endif ?>
<div class="paper-actions"><button class="navy">Enregistrer la fiche</button></div></form></details><?php endif ?>

<section class="card wide"><h2>Étapes, opérateurs et machines</h2><div class="scroll"><table><tr><th>#<th>Étape<th>Opérateur<th>Machine<th>Statut<th>Progression<th>Début<th>Fin<th>Dernière mise à jour<th></tr>
<?php foreach($steps as $s): $mineStep=(int)$s['operator_id']===uid(); ?><tr><td><?=e($s['position'])?><td><?=e($s['name'])?>
<td><?php if($canAssign && $s['status']!=='Terminée' && in_array($st,PROD_ACTIVE,true)): ?><form method="post" class="mini"><?=$hid('assign')?><input type="hidden" name="step_id" value="<?=e($s['id'])?>"><select name="operator_id" aria-label="Opérateur"><option value="0">—</option><?php foreach($ops as $k=>$n): ?><option value="<?=e($k)?>"<?=$s['operator_id']==$k?' selected':''?>><?=e($n)?></option><?php endforeach ?></select><button class="ghost dark">Affecter</button></form><?php else: ?><?=e($s['operator']??'—')?><?php endif ?>
<td><?php if($canAssign && $machines!==[] && $s['status']!=='Terminée' && in_array($st,PROD_ACTIVE,true)): ?><form method="post" class="mini"><?=$hid('assign_machine')?><input type="hidden" name="step_id" value="<?=e($s['id'])?>"><select name="machine_id" aria-label="Machine"><option value="0">—</option><?php foreach($machines as $k=>$mc): ?><option value="<?=e($k)?>"<?=$s['machine_id']==$k?' selected':''?>><?=e($mc['code'].' '.$mc['name'].(in_array($mc['status'],MACHINE_USABLE,true)?'':' – '.$mc['status']))?></option><?php endforeach ?></select><input name="reason" maxlength="255" placeholder="Motif si dérogation" class="motif" aria-label="Motif de dérogation"><button class="ghost dark">Affecter</button></form>
<?php else: ?><?=isset($s['mcode'])?e($s['mcode'].' '.$s['machine']):'—'?><?php endif ?><?=isset($s['mstatus'])&&!in_array($s['mstatus'],MACHINE_USABLE,true)?' <span class="badge off">'.e($s['mstatus']).'</span>':''?>
<td><?=e($s['status'])?><td><?=e($s['progress'])?> %<?=$s['note']?'<br><small>'.e($s['note']).'</small>':''?><td><?=e($s['started_at']??'')?><td><?=e($s['finished_at']??'')?><td><small><?=e($s['updater']??'')?> <?=e($s['updated_at']??'')?></small>
<td><?php if(in_array($st,PROD_RUNNING,true) && ($mgr||$dmgr||$mineStep) && $s['status']!=='Terminée'): ?><form method="post" class="inline"><?=$hid($s['status']==='En cours'?'step_done':'step_start')?><input type="hidden" name="step_id" value="<?=e($s['id'])?>"><button class="navy"><?=$s['status']==='En cours'?'Terminer':'Commencer'?></button></form><?php endif ?></tr><?php endforeach ?></table></div>
<?php if($canEdit && in_array($st,['Brouillon','Planifiée','En cours','Reprise'],true)): ?><form method="post" class="row"><?=$hid('add_step')?><label>Nouvelle étape<input name="name" maxlength="80" required></label><?php if($locked): ?><label>Motif<input name="reason" required maxlength="255"></label><?php endif ?><label><button class="ghost dark">Ajouter</button></label></form><?php endif ?></section>

<div class="row top">
<section class="card grow"><h2>Avancement</h2>
<?php if($pr['qc_status']): ?><p>Contrôle qualité : <b><?=e($pr['qc_status'])?></b> <?=$pr['qc_note']?'– '.e($pr['qc_note']):''?> (<?=e($pr['qc_at'])?>)</p><?php endif ?>
<?php if($mgr && $st==='Brouillon'): ?><form method="post"><?=$hid('validate')?><button class="navy">Valider et planifier</button></form><?php endif ?>
<?php if($mgr && in_array($st,['En cours','Reprise'],true)): ?><form method="post"><?=$hid('to_qc')?><button class="navy">Transmettre au contrôle qualité</button></form><?php endif ?>
<?php if(can('production.quality') && $st==='Contrôle qualité' && $pr['qc_status']!=='Conforme'): ?><form method="post" class="stack"><?=$hid('qc')?><label>Observation / motif de reprise<input name="reason" maxlength="255"></label><div class="row"><button name="result" value="conforme" class="navy">Conforme</button> <button name="result" value="non_conforme" class="danger">Non conforme (reprise)</button></div></form><?php endif ?>
<?php if(can('production.validate') && $st==='Contrôle qualité' && $pr['qc_status']==='Conforme'): ?><form method="post"><?=$hid('finish')?><button class="navy">Valider la fin de production</button></form><?php endif ?>
<?php if(can('production.validate') && $st==='Terminée'): ?><form method="post"><?=$hid('transmit')?><button class="navy">Transmettre à l’accueil pour livraison</button></form><?php endif ?>
<?php if($st==='Transmise'): ?><p>Transmis à l’accueil le <?=e($pr['transmitted_at'])?> : en attente de la confirmation de retrait ou de livraison.</p><?php endif ?>
<?php if($st==='Livrée'): ?><p>Livraison confirmée le <?=e($pr['delivered_at'])?>.</p><?php if(can('production.close') && has_prod_close()): ?><form method="post" class="row"><?=$hid('close')?><label class="grow">Observation de clôture <small>(facultative)</small><input name="reason" maxlength="255"></label><label><button class="navy">Clôturer et archiver</button></label></form><?php endif ?><?php endif ?>
<?php if($st==='Clôturée'): ?><p>Livré le <?=e($pr['delivered_at'])?>, clôturé et archivé le <?=e($pr['closed_at'])?>.</p><?php endif ?>
<?php if($st==='Annulée'): ?><p>Annulé : <?=e($pr['cancel_reason'])?></p><?php endif ?>
<?php if($mgr && in_array($st,['Contrôle qualité','Terminée','Transmise'],true)): ?><form method="post" class="row"><?=$hid('rework')?><label class="grow">Motif de reprise<input name="reason" required maxlength="255"></label><label><button class="danger">Reprise de production</button></label></form><?php endif ?>
<?php if($mgr && in_array($st,['Brouillon','Planifiée'],true)): ?><form method="post" class="row"><?=$hid('cancel')?><label class="grow">Motif d’annulation<input name="reason" required maxlength="255"></label><label><button class="danger">Annuler le bon</button></label></form><?php endif ?>
</section>
<section class="card grow"><h2>Matières premières</h2>
<?php if($requests): ?><table><tr><th>Demande<th>Articles<th>Motif<th>Statut</tr><?php foreach($requests as $m): ?><tr><td><?=e($m['number'])?><td><?=e($m['items'])?><td><?=e($m['reason'])?><td><?=e($m['status'])?><?=$m['refusal_reason']?'<br><small>'.e($m['refusal_reason']).'</small>':''?></tr><?php endforeach ?></table><?php endif ?>
<?php if($exits): ?><h3>Bons de sortie</h3><ul><?php foreach($exits as $x): ?><li><a href="?r=stock_exit&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a> – <?=e($x['items'])?></li><?php endforeach ?></ul><?php endif ?>
<?php if($materials && !in_array($st,[...PROD_CLOSED,'Transmise'],true)): ?><form method="post" class="stack"><?=$hid('material')?>
<?php for($i=0;$i<3;$i++): ?><div class="row"><select name="material[]" aria-label="Article"><option value="0">— article —</option><?php foreach($materials as $m): ?><option value="<?=e($m['id'])?>"><?=e($m['code'].' '.$m['name'])?> (<?=e($m['stock']+0)?> <?=e($m['unit'])?>)</option><?php endforeach ?></select><input name="qty[]" inputmode="decimal" size="6" aria-label="Quantité" placeholder="Qté"></div><?php endfor ?>
<label>Justification<input name="reason" required maxlength="255"></label><button class="navy">Demander au magasin</button></form><?php endif ?>
</section></div>

<?php if($reports): ?><section class="card wide"><h2>Signalements des opérateurs</h2><table><tr><th>Date<th>Opérateur<th>Étape<th>Type<th>Description<th>Statut<th></tr>
<?php foreach($reports as $t): ?><tr><td><?=e($t['created_at'])?><td><?=e($t['author'])?><td><?=e($t['step'])?><td><?=e($t['kind'])?><td><?=e($t['content'])?><td><?=e($t['status'])?><?=$t['response']?'<br><small>'.e($t['response']).'</small>':''?>
<td><?php if(($mgr||$dmgr) && $t['status']==='Ouvert'): ?><form method="post" class="inline"><?=$hid('report_close')?><input type="hidden" name="report_id" value="<?=e($t['id'])?>"><input name="response" placeholder="Réponse" maxlength="255"><button class="ghost dark">Traité</button></form><?php endif ?></tr><?php endforeach ?></table></section><?php endif ?>
<section class="card wide"><h2>Historique du bon</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Type<th>Détail<th>Motif</tr>
<?php foreach($events as $ev): ?><tr><td><?=e($ev['created_at'])?><td><?=e($ev['name'])?><td><?=e($ev['kind'])?><td><?=e($ev['details'])?><td><?=e($ev['reason']??'')?></tr><?php endforeach ?></table></div></section>
