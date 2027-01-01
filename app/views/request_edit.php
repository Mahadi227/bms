<?php /* Modifier une demande ouverte (action « edit » du module requests) : objet, détails, canal, service, délai du bon de production et estimation.
   Le client, l'agent et le département ne se changent pas ici : l'affectation passe par le dossier ou la liste (notifications et historique). */
$sel=fn($a,$b)=>(string)$a===(string)$b?' selected':''; ?>
<p class="back-link"><a href="?r=request&amp;id=<?=e($x['id'])?>">← Demande #<?=e($x['id'])?></a></p>
<h1>Modifier la demande #<?=e($x['id'])?></h1>
<p class="hint">Client : <b><?=e($x['customer'])?></b><?=$x['phone']?' · '.e($x['phone']):''?> · Statut : <?=e($x['status'])?> · Agent : <?=e($x['assignee']??'non affectée')?><?=$x['department']?' · Département : '.e($x['department']):''?></p>

<div class="visit-layout">
<form method="post" action="?r=request_edit&amp;id=<?=e($x['id'])?>" class="card visit-form"><?=field()?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?=e($x['id'])?>">
 <section class="visit-step" aria-labelledby="re1"><h2 id="re1"><span class="visit-n">1</span>Besoin</h2>
  <label>Objet <span class="req" aria-hidden="true">*</span><input name="subject" maxlength="160" required value="<?=e($x['subject'])?>"></label>
  <label>Détails du besoin <small>(facultatif)</small><textarea name="details" maxlength="2000" rows="5"><?=e($x['details'])?></textarea></label>
  <div class="visit-grid"><label>Canal<select name="channel"><?php if(!isset(CHANNELS[$x['channel']])): ?><option value="<?=e($x['channel'])?>" selected><?=e($x['channel'])?> (actuel)</option><?php endif ?><?php foreach(CHANNELS as $k=>$l): ?><option value="<?=e($k)?>"<?=$sel($x['channel'],$k)?>><?=e($l)?></option><?php endforeach ?></select></label>
  <label>Service<select name="activity_id"><option value="0">—</option><?php if($x['activity_id'] && !isset($acts[(int)$x['activity_id']])): ?><option value="<?=e($x['activity_id'])?>" selected><?=e($x['activity']??'Service #'.$x['activity_id'])?> (désactivé)</option><?php endif ?><?php foreach($acts as $id=>$n): ?><option value="<?=e($id)?>"<?=$sel($x['activity_id'],$id)?>><?=e($n)?></option><?php endforeach ?></select></label></div>
 </section>
 <?php if($due||$estimate): ?><section class="visit-step" aria-labelledby="re2"><h2 id="re2"><span class="visit-n">2</span>Suivi</h2>
  <div class="visit-grid"><?php if($due): ?><label>Délai de livraison<input type="date" name="due_date" value="<?=e($x['due_date'])?>"<?=$x['due_date']?' required':''?>></label><?php endif ?>
  <?php if($estimate): ?><label>Montant estimé (FCFA) <small>(facultatif)</small><input type="number" name="estimate" min="0" step="1" value="<?=e($x['estimate'])?>"></label><?php endif ?></div>
 </section><?php endif ?>
 <div class="visit-actions"><a class="btn ghost dark" href="?r=request&amp;id=<?=e($x['id'])?>">Annuler</a><button class="navy">Enregistrer les modifications</button></div>
</form>

<section class="card visit-side" aria-labelledby="re-o"><h2 id="re-o">Autres actions</h2>
 <p class="hint">L’agent et le département se changent depuis le dossier (bloc « Affectation ») ou depuis la liste, par sélection : la personne concernée est prévenue.</p>
 <p class="hint">Une demande n’est jamais supprimée : pour l’arrêter, annulez-la avec un motif depuis le dossier. Elle reste dans l’historique.</p>
 <a class="btn ghost dark wide-btn" href="?r=request&amp;id=<?=e($x['id'])?>">Ouvrir le dossier</a>
 <a class="btn ghost dark wide-btn" href="?r=requests">Liste des demandes</a>
</section>
</div>
