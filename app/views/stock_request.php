<?php /* Demande de sortie (017) : détail, quantités demandées / autorisées / disponibles, actions selon statut et permissions, historique. */
$st=$rq['status']; $id=$rq['id']; $hid=fn($a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">';
$canVal=(can('stock_exit.validate')||dept_supervises((int)$rq['department_id'],(int)$rq['agency_id'])) && $st==='Demandée' && !$mine; $canExec=(can('stock_exit.execute') || ($rq['production_id'] && can('stock.issue'))) && sr_executable($rq); ?>
<h1>Demande de sortie <?=e($rq['number'])?> <span class="badge<?=$st==='Refusée'?' off':''?>"><?=e(sr_label($st))?></span></h1>
<p>Demandée par <b><?=e($rq['requester'])?></b><?=$rq['dept']?' ('.e($rq['dept']).')':''?> le <?=e($rq['created_at'])?> · agence <?=e($rq['agency'])?><?=$rq['pnum']?' · bon de production <a href="?r=production&amp;id='.e($rq['production_id']).'">'.e($rq['pnum']).'</a>':''?></p>
<div class="row top"><section class="card grow"><h2>Bénéficiaire et motif</h2><dl class="fiche-sum">
<dt>Bénéficiaire</dt><dd><?=e($rq['beneficiary']??'—')?><?=$rq['beneficiary_category']?' <span class="badge">'.e($rq['beneficiary_category']).'</span>':''?></dd>
<dt>Motif</dt><dd><?=e($rq['reason'])?></dd><?php if($rq['observations']): ?><dt>Observations</dt><dd><?=e($rq['observations'])?></dd><?php endif ?>
<?php if($rq['validator']): ?><dt>Validée par</dt><dd><?=e($rq['validator'])?> le <?=e($rq['validated_at'])?></dd><?php endif ?>
<?php if($rq['preparer']): ?><dt>Préparée par</dt><dd><?=e($rq['preparer'])?> le <?=e($rq['prepared_at'])?></dd><?php endif ?>
<?php if($st==='Refusée'): ?><dt>Refus</dt><dd><?=e($rq['refusal_reason'])?> <small>(<?=e($rq['decider']??'')?>, <?=e($rq['decided_at'])?>)</small></dd><?php endif ?>
<?php if($exits): ?><dt>Bon de sortie</dt><dd><?php foreach($exits as $x): ?><a href="?r=stock_exit&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a> <small>(<?=e($x['created_at'])?>)</small> <?php endforeach ?></dd><?php endif ?></dl></section></div>

<section class="card wide"><h2>Articles</h2>
<?php if($canVal): ?><form method="post"><?=$hid('validate')?><?php endif ?>
<div class="scroll"><table><tr><th>Article<th class="num">Demandée<th class="num">Autorisée<th class="num">En stock</tr>
<?php foreach($items as $i): $short=(float)$i['stock']<(float)($i['qty_authorized']??$i['qty']); ?><tr><td><?=e($i['code'].' – '.$i['name'])?><td class="num"><?=e($i['qty']+0)?> <?=e($i['unit'])?>
<td class="num"><?php if($canVal): ?><input name="auth[<?=e($i['id'])?>]" inputmode="decimal" size="6" value="<?=e($i['qty']+0)?>" aria-label="Quantité autorisée <?=e($i['code'])?>"><?php else: ?><?=$i['qty_authorized']!==null?e($i['qty_authorized']+0).' '.e($i['unit']):'—'?><?php endif ?>
<td class="num"><?=e($i['stock']+0)?> <?=e($i['unit'])?><?=$short&&!in_array($st,['Servie','Clôturée','Refusée'],true)?' <span class="badge off">Insuffisant</span>':''?></tr><?php endforeach ?></table></div>
<?php if($canVal): ?><div class="row"><label class="grow">Observation de validation <small>(facultative)</small><input name="reason" maxlength="255"></label><label><button class="navy">Valider les quantités autorisées</button></label></div></form>
<form method="post" class="row"><?=$hid('refuse')?><label class="grow">Motif du refus<input name="reason" required maxlength="255"></label><label><button class="danger">Refuser</button></label></form><?php endif ?>
<?php if($st==='Demandée' && $mine && can('stock_exit.validate')): ?><p class="hint">Vous êtes le demandeur : la validation revient à un autre responsable habilité.</p><?php endif ?>
<div class="row">
<?php if($mine && $st==='Brouillon'): ?><form method="post"><?=$hid('submit')?><button class="navy">Soumettre pour validation</button></form><?php endif ?>
<?php if(can('stock_exit.execute') && $st==='Validée'): ?><form method="post"><?=$hid('prepare')?><button class="ghost dark">Mettre en préparation</button></form><?php endif ?>
<?php if($canExec): ?><form method="post"><?=$hid('execute')?><button class="navy">Confirmer la sortie et générer le bon</button></form><?php endif ?>
<?php if((can('stock_exit.validate')||can('stock_exit.execute')) && $st==='Servie'): ?><form method="post"><?=$hid('close')?><button class="ghost dark">Clôturer et archiver</button></form><?php endif ?>
</div></section>

<?php if($materials): ?><details class="card wide paper-form"><summary><b>Modifier le brouillon</b></summary><form method="post"><?=$hid('update')?>
<?php $fv=$rq+['lines'=>array_map(fn($i)=>[$i['material_id'],$i['qty']],$items)]; require __DIR__.'/_stock_request_form.php'; ?>
<div class="paper-actions"><button class="navy">Enregistrer</button></div></form></details><script src="<?=e(asset('stock_form.js'))?>" defer></script><?php endif ?>

<section class="card wide"><h2>Historique</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Action<th>Détail</tr>
<?php foreach($history as $h): ?><tr><td><?=e($h['created_at'])?><td><?=e($h['name']??'')?><td><?=e($h['action'])?><td><?=e($h['details'])?></tr><?php endforeach ?></table></div></section>
<p><a href="?r=stock_exits">Bons de sortie</a></p>
