<?php /* Inventaire (020) : feuille de comptage, saisie, soumission, validation / refus, écarts valorisés ; version imprimable (comptage à l'aveugle). */
$st=$inv['status']; $done=!$counting; $gapV=0.0; foreach($lines as $l) if($l['qty_counted']!==null) $gapV+=((float)$l['qty_counted']-(float)$l['qty_system'])*(float)$l['avg_cost'];
$dh=['title'=>'INVENTAIRE','no'=>$inv['number'],'date'=>substr($inv['created_at'],0,10),'extra'=>'<p>Statut : <b>'.e(INV_LABELS[$st]??$st).'</b></p><p>Périmètre : <b>'.e($inv['category']??'Tous les articles').'</b></p>']; ?>
<?php if($print): ?><section class="paper"><?php require __DIR__.'/_doc_head.php'; ?>
<table class="paper-table"><tr><th>Code</th><th>Désignation</th><th>Unité</th><th class="num">Quantité comptée</th><th>Observation</th></tr>
<?php foreach($lines as $l): ?><tr><td><?=e($l['code'])?></td><td><?=e($l['name'])?></td><td><?=e($l['unit'])?></td><td class="num"><?=$done&&$l['qty_counted']!==null?e(stock_fmt($l['qty_counted'])):''?></td><td><?=e($l['note']??'')?></td></tr><?php endforeach ?></table>
<p class="paper-note">Ouvert par <?=e($inv['creator'])?><?=$inv['submitter']?' · compté et soumis par '.e($inv['submitter']):''?><?=$inv['decider']?' · décision : '.e($inv['decider']).' le '.e(substr($inv['decided_at'],0,16)):''?></p>
<div class="paper-signs three"><p class="paper-signs-title">SIGNATURES</p><div>Compteur<?=$inv['submitter']?'<br><small>'.e($inv['submitter']).'</small>':''?></div><div>Magasinier</div><div>Responsable – validation<?=$inv['decider']?'<br><small>'.e($inv['decider']).'</small>':''?></div></div>
<?php require __DIR__.'/_doc_foot.php'; ?></section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=inventory&amp;id=<?=e($inv['id'])?>">Retour à l’inventaire</a></p><script src="<?=e(asset('print.js'))?>" defer></script>
<?php return; endif ?>
<h1>Inventaire <?=e($inv['number'])?> <span class="badge<?=$st==='Validé'?' ok':(in_array($st,['Refusé','Annulé'],true)?' off':'')?>"><?=e(INV_LABELS[$st]??$st)?></span></h1>
<?php require __DIR__.'/_stock_nav.php'; ?>
<p>Ouvert par <b><?=e($inv['creator'])?></b> le <?=e(substr($inv['created_at'],0,16))?> · <?=e($inv['category']??'tous les articles actifs')?><?=$inv['submitter']?' · soumis par '.e($inv['submitter']):''?><?=$inv['decider']?' · décision : '.e($inv['decider']).($inv['decision_note']?' – '.e($inv['decision_note']):''):''?></p>
<p><a class="btn ghost dark" href="?r=inventory&amp;id=<?=e($inv['id'])?>&amp;format=print">Feuille de comptage imprimable</a></p>
<?php $edit=$counting&&$canAdj; if($edit): ?><form method="post"><?=field()?><input type="hidden" name="id" value="<?=e($inv['id'])?>"><?php endif ?>
<section class="card wide"><h2><?=count($lines)?> article(s)<?=!$counting?' · écart valorisé '.fcfa((int)round($gapV)):''?></h2><div class="scroll"><table><tr><th>Code<th>Désignation<?php if(!$counting): ?><th class="num">Enregistré<?php endif ?><th class="num">Compté<?php if(!$counting): ?><th class="num">Écart<?php endif ?><th>Observation</tr>
<?php foreach($lines as $l): $d=$l['qty_counted']===null?null:round((float)$l['qty_counted']-(float)$l['qty_system'],2); ?><tr class="<?=!$counting&&$d?'low':''?>"><td><?=e($l['code'])?><td><?=e($l['name'])?> <small><?=e($l['unit'])?></small>
<?php if(!$counting): ?><td class="num"><?=e(stock_fmt($l['qty_system']))?><?php endif ?>
<td class="num"><?php if($edit): ?><input name="counted[<?=e($l['id'])?>]" inputmode="decimal" value="<?=$l['qty_counted']===null?'':e(stock_fmt($l['qty_counted']))?>" aria-label="Quantité comptée <?=e($l['code'])?>"><?php else: ?><?=$l['qty_counted']===null?'—':e(stock_fmt($l['qty_counted']))?><?php endif ?>
<?php if(!$counting): ?><td class="num <?=$d<0?'neg':($d>0?'pos':'')?>"><?=$d===null?'—':e(($d>0?'+':'').stock_fmt($d))?><?php endif ?>
<td><?php if($edit): ?><input name="note[<?=e($l['id'])?>]" maxlength="120" value="<?=e($l['note']??'')?>" aria-label="Observation <?=e($l['code'])?>"><?php else: ?><?=e($l['note']??'')?><?php endif ?></tr><?php endforeach ?></table></div>
<?php if($edit): ?><div class="paper-actions"><button name="action" value="count" class="ghost dark">Enregistrer le comptage</button> <button name="action" value="submit" class="navy">Soumettre pour validation</button></div><?php endif ?></section>
<?php if($edit): ?></form>
<form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($inv['id'])?>"><input type="hidden" name="action" value="cancel"><input name="note" required maxlength="255" placeholder="Motif d’annulation" aria-label="Motif d’annulation"><button class="danger">Annuler l’inventaire</button></form><?php endif ?>
<?php if($st==='Soumis' && $canApp): ?><section class="card wide"><h2>Validation</h2>
<?php if(in_array(uid(),[(int)$inv['created_by'],(int)$inv['submitted_by']],true)): ?><p class="hint">Vous avez ouvert ou compté cet inventaire : sa validation revient à un autre responsable habilité.</p>
<?php else: ?><form method="post" class="inline"><?=field()?><input type="hidden" name="id" value="<?=e($inv['id'])?>"><input name="note" maxlength="255" placeholder="Observation / motif du refus" aria-label="Observation"><button name="action" value="validate" class="navy">Valider et appliquer les écarts</button><button name="action" value="refuse" class="danger">Refuser (recompter)</button></form><?php endif ?></section><?php endif ?>
