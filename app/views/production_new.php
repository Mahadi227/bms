<h1>Nouveau bon de production</h1>
<?php if(!$qt): ?><section class="card wide"><h2>Choisir une commande autorisée</h2><p><small>Seules les commandes confirmées (devis accepté puis converti) sans bon actif peuvent être planifiées.</small></p>
<table><tr><th>Commande<th>Client<th>Statut<th></tr><?php foreach($orders as $q): ?><tr><td><?=e($q['number']??'#'.$q['id'])?><td><?=e($q['customer'])?><td><?=e($q['status'])?><td><a class="btn navy" href="?r=production_new&amp;quote=<?=e($q['id'])?>">Préparer la fiche</a></tr><?php endforeach ?>
<?php if(!$orders): ?><tr><td colspan="4">Aucune commande à planifier.</tr><?php endif ?></table></section>
<?php else: ?><form method="post" class="card wide paper-form"><?=field()?><input type="hidden" name="quote_id" value="<?=e($qt['id'])?>">
<div class="paper-form-head"><div><p class="paper-title">Bon de production</p><small>Fiche de transmission de travaux · le numéro BP est attribué à l’enregistrement</small></div><span class="badge">Brouillon</span></div>
<?php if(!in_array($qt['status'],ORDER_PLANNABLE,true)): ?><p class="flash">Cette commande (<?=e($qt['status'])?>) n’est pas autorisée pour la production.</p><?php endif ?>
<fieldset class="fiche"><legend><span class="fiche-no">1</span> Client – Numéro</legend><p class="fiche-static"><b><?=e($qt['customer'])?></b><?=$qt['phone']?' · '.e($qt['phone']):''?> · commande <b><?=e($qt['number']??'#'.$qt['id'])?></b></p>
<?php if($items): ?><ul class="fiche-items"><?php foreach($items as $i): ?><li><?=e($i['label'])?> <small>× <?=e($i['qty']+0)?></small></li><?php endforeach ?></ul><?php endif ?></fieldset>
<?php $fv=['tasks'=>implode(', ',array_map(fn($i)=>$i['label'],$items)),'qty_to_produce'=>array_sum(array_map(fn($i)=>(int)$i['qty'],$items))?:''];
/* Fiche saisie à l'accueil avec le client : reprise telle quelle, le responsable de production la complète ou la corrige avant d'enregistrer. */
if($rq){ foreach(['tasks','work_types','width','width_unit','height','height_unit','other_dims','qty_to_produce'] as $k) if($rq[$k]!==null && $rq[$k]!=='') $fv[$k]=$rq[$k]; if($rq['details']) $fv['instructions']=$rq['details']; } ?>
<?php if($rq): ?><p class="notice">Fiche reprise de la demande <a href="?r=request&amp;id=<?=e($rq['id'])?>">#<?=e($rq['id'])?></a> saisie à l’accueil le <?=e(substr($rq['created_at'],0,10))?> : vérifiez-la avant d’enregistrer.</p><?php endif ?>
<?php require __DIR__.'/_prod_fiche_form.php'; ?>
<fieldset class="fiche"><legend>Planification</legend><div class="row">
<label>Atelier<select name="department_id"><option value="">À définir</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
<label>Priorité<select name="priority"><?php foreach(PRIORITIES as $k=>$l): ?><option value="<?=$k?>"<?=$k===2?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label>
<label>Délai de livraison<input type="date" name="due_date" value="<?=e($rq['due_date']??'')?>"></label></div>
<p><small>Les étapes par défaut (<?=e(implode(', ',prod_steps_default()))?>) sont créées automatiquement ; vous affecterez ensuite le machiniste et la machine de chaque étape.</small></p></fieldset>
<div class="paper-actions"><button class="navy">Enregistrer le bon (brouillon)</button> <a href="?r=production_new">Changer de commande</a></div></form><?php endif ?>
