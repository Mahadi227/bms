<?php /* Demande de sortie de caisse (019) : en-tête (statut, bénéficiaire, bon), circuit Demande → Validation → Décaissement → Clôture,
   montants demandé / autorisé / décaissé, détail des lignes, justificatifs, historique ; l'action attendue à l'étape courante sur le côté.
   Les formulaires (submit, validate, refuse, disburse, attach, close) et leurs champs sont ceux du module pos : seule la présentation change. */
$st=$v['status']; $id=$v['id']; $hid=fn($a)=>field().'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="'.$a.'">';
$CL=['Brouillon'=>'Brouillon','Demandée'=>'En attente de validation','Approuvée'=>'Validé · autorisé au paiement','Refusée'=>'Refusé','Décaissée'=>'Décaissé','Clôturée'=>'Clôturé','Expirée'=>'Expiré'];
$auth=(int)($v['amount_authorized']??$v['amount']); $self=$mine || (int)$v['owner']===uid();
$dt=function(?string $d,bool $time=true){ if(!$d) return '—'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui'.($time?' '.date('H:i',$t):''):date($time?'d/m/Y H:i':'d/m/Y',$t); };
$ic=fn($d)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
$stCls=in_array($st,['Refusée','Expirée'],true)?' off':(in_array($st,['Décaissée','Clôturée'],true)?' ok':($st==='Demandée'?' warn':''));
/* Circuit : un refus arrête à la validation ; une expiration arrête au décaissement (autorisée mais jamais payée) ou à la validation. */
$flow=['Demande','Validation','Décaissement','Clôture'];
$at=['Brouillon'=>0,'Demandée'=>1,'Approuvée'=>2,'Décaissée'=>3,'Clôturée'=>4][$st]??($st==='Expirée'&&$v['amount_authorized']!==null?2:1);
$stopped=in_array($st,['Refusée','Expirée'],true);
/* Historique : libellés lisibles ; le code d'audit reste en info-bulle pour le contrôle. */
$HL=['cash.movement_request'=>['Demande enregistrée',''],'cash.movement_submit'=>['Soumise pour validation',''],'cash.movement_approve'=>['Validée et autorisée au paiement','ok'],
 'cash.movement_reject'=>['Refusée','off'],'cash.movement_refused'=>['Validation bloquée (séparation des tâches)','warn'],'cash.disburse'=>['Décaissement effectué','ok'],
 'cash.voucher_print'=>['Bon imprimé',''],'cash.request_print'=>['Feuille provisoire imprimée',''],'cash.attachment_download'=>['Justificatif téléchargé',''],'cash.movement_close'=>['Clôturée et archivée','ok'],'cash.adjust_request'=>['Complément demandé','warn']];
/* Sous le seuil (Paramètres), le caissier en caisse valide et décaisse lui-même ; à partir du seuil, un responsable habilité autorise. */
$small=$lim && (int)$v['amount']+$famPaid<$lim;
$canDirect=$canPay && $small && ($st==='Demandée' || ($st==='Brouillon' && $mine)) && (!$v['cash_session_id'] || (int)$v['owner']===uid())
  && (!$sess || (int)$v['agency_id']===(int)$sess['agency_id']);
$canValidate=$canVal && $st==='Demandée' && !$self && !($canDirect && $sess); $canDisb=$canPay && $st==='Approuvée' && (!$sess || (int)$v['agency_id']===(int)$sess['agency_id']); $canSubmit=$mine && $st==='Brouillon'; $canClose=$canVal && $st==='Décaissée'; ?>
<p class="back-link"><a href="?r=cash_vouchers">← Bons de sortie de caisse</a></p>

<section class="card wide cf-hero cx-hero" aria-labelledby="cx-title">
 <div class="cf-id"><span class="cf-av" aria-hidden="true">#<?=e($id)?></span>
  <div class="cf-idt"><h1 id="cx-title">Sortie de caisse #<?=e($id)?><?=$v['number']?' – '.e($v['number']):''?> <span class="badge<?=$stCls?>"><?=e($CL[$st]??$st)?></span></h1>
   <p class="cf-meta"><span>Demandée par <b><?=e($v['requester'])?></b><?=$v['dept']?' ('.e($v['dept']).')':''?> le <?=e($dt($v['created_at']))?></span><span>Agence <?=e($v['agency'])?></span><?php if(!empty($v['parent_id'])): $pvis=in_array((int)$v['parent_id'],array_map('intval',array_column($family,'id')),true); ?><span>Complément du bon <?=$pvis?'<a href="?r=cash_exit&amp;id='.e($v['parent_id']).'">'.e($v['pnumber']??'#'.$v['parent_id']).'</a>':e($v['pnumber']??'#'.$v['parent_id'])?></span><?php endif ?><?php if($v['cash_session_id']): ?><span>Caisse n° <?=e($v['cash_session_id'])?></span><?php elseif(!$v['number']): ?><span>Hors caisse jusqu’au décaissement</span><?php endif ?></p>
   <p class="cf-contact"><span class="cf-chip"><?=$ic('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')?><span><?=e($v['beneficiary']??'—')?></span></span>
    <?php if($v['beneficiary_category']): ?><span class="cf-chip off"><?=e($v['beneficiary_category'])?></span><?php endif ?>
    <?php if($v['category']): ?><span class="cf-chip off"><?=e($v['category'])?></span><?php endif ?></p></div></div>
 <?php if($canPrint): ?><div class="cf-actions"><button type="button" class="ghost dark" data-preview="cx-preview" hidden>Aperçu</button><a class="btn navy" href="?r=cash_voucher&amp;id=<?=e($id)?>&amp;print=1"><?=$v['number']?'Imprimer le bon '.e($v['number']):'Imprimer'?></a></div><?php endif ?>
</section>

<ol class="rq-flow cx-flow" aria-label="Circuit de la sortie de caisse">
<?php foreach($flow as $i=>$s): $cls=$i<$at||($i===3&&$at===4)?'done':($i===$at?($stopped?'stop':'on'):''); ?><li class="<?=$cls?>"<?=$i===min($at,3)?' aria-current="step"':''?>><span class="rq-dot" aria-hidden="true"><?=$cls==='done'?'✓':($cls==='stop'?'✕':$i+1)?></span><span><?=e($i===$at&&$stopped?($CL[$st]??$st):$s)?></span></li>
<?php endforeach ?></ol>

<div class="cf-kpis cx-kpis">
 <div class="cf-kpi"><span>Montant demandé</span><b><?=fcfa($v['amount'])?></b></div>
 <div class="cf-kpi"><span>Montant autorisé</span><b class="<?=$v['amount_authorized']===null?'sm cx-none':''?>"><?=$v['amount_authorized']!==null?fcfa($v['amount_authorized']):($st==='Refusée'?'Refusé':($st==='Expirée'?'Non autorisé':'En attente'))?></b><?php if($v['amount_authorized']!==null && (int)$v['amount_authorized']<(int)$v['amount']): ?><small class="cx-cut">réduit de <?=fcfa((int)$v['amount']-(int)$v['amount_authorized'])?></small><?php endif ?></div>
 <div class="cf-kpi"><span>Montant décaissé</span><b class="<?=$v['amount_disbursed']===null?'sm cx-none':''?>"><?=$v['amount_disbursed']!==null?fcfa($v['amount_disbursed']):($stopped?'Aucun paiement':'Pas encore payé')?></b><?php if($v['amount_disbursed']!==null): ?><small><?=e($v['payment_method']??CASH)?><?=!empty($v['payment_reference'])?' · réf. '.e($v['payment_reference']):''?></small><?php endif ?></div>
</div>

<div class="cf-layout cx-layout">
<div class="cf-side">
<?php if($canDirect): ?><section class="card cf-sec cx-act" id="cx-direct"><h2>Valider et décaisser</h2>
 <p class="cf-note">Montant inférieur à <?=fcfa($lim)?> : en tant que caissier, vous validez et payez directement<?=$mine?', même pour votre propre demande':''?>.<?=$famPaid?' Cumul avec le déjà payé sur ce bon : '.fcfa((int)$v['amount']+$famPaid).'.':''?> La validation et le décaissement sont journalisés à votre nom.</p>
 <?php if(!$sess): ?><p class="cf-none">Ouvrez votre caisse pour effectuer ce décaissement.</p><p class="cx-go"><a class="btn ghost dark" href="?r=register">Ouvrir ma caisse</a></p><?php else: ?>
 <form method="post" class="cf-form"><?=$hid('direct')?><label>Montant décaissé (FCFA)<input name="amount_disbursed" inputmode="numeric" value="<?=e($v['amount'])?>" required></label>
  <p class="cf-note cx-hint">Au plus le montant demandé : <?=fcfa($v['amount'])?>.</p>
  <label>Mode de paiement<select name="method" data-cv-method><?php foreach($methods as $m): ?><option<?=$m===($v['planned_method']??null)?' selected':''?><?=$m===CASH?' data-cash':''?>><?=e($m)?></option><?php endforeach ?></select></label>
  <?php if($fa): ?><label data-cv-acct>Référence de transaction <small>(obligatoire hors espèces)</small><input name="reference" maxlength="60"></label><?php endif ?>
  <button class="navy">Valider et décaisser</button></form>
 <?php if($canVal && !$self && $st==='Demandée'): ?><details class="cx-refuse"><summary>Refuser la demande</summary><form method="post" class="cf-form"><?=$hid('refuse')?><label>Motif du refus<input name="reason" required maxlength="255" placeholder="Ex. : pièce manquante, dépense non prévue"></label><button class="danger">Refuser</button></form></details><?php endif ?><?php endif ?>
</section><?php endif ?>

<?php if($canSubmit): ?><section class="card cf-sec cx-act"><h2>Brouillon</h2><p class="cf-note">La demande n’est visible que par vous. <?=$canDirect?'Payez-la directement ci-dessus, ou soumettez-la pour validation.':($small?'Soumettez-la pour qu’un caissier la valide et la paie.':'Soumettez-la pour qu’un responsable habilité la valide.')?></p>
 <form method="post"><?=$hid('submit')?><button class="navy">Soumettre pour validation</button></form></section><?php endif ?>

<?php if($canValidate): ?><section class="card cf-sec cx-act"><h2>Validation</h2>
 <form method="post" class="cf-form"><?=$hid('validate')?><label>Montant autorisé (FCFA)<input name="amount_authorized" inputmode="numeric" value="<?=e($v['amount'])?>" required></label>
  <p class="cf-note cx-hint">Vous pouvez autoriser un montant inférieur à <?=fcfa($v['amount'])?>.</p>
  <label>Observation <small>(facultative)</small><input name="reason" maxlength="255"></label><button class="navy">Valider et autoriser le paiement</button></form>
 <details class="cx-refuse"><summary>Refuser la demande</summary><form method="post" class="cf-form"><?=$hid('refuse')?><label>Motif du refus<input name="reason" required maxlength="255" placeholder="Ex. : pièce manquante, dépense non prévue"></label><button class="danger">Refuser</button></form></details>
</section>
<?php elseif($st==='Demandée' && $canVal && !$canDirect): ?><section class="card cf-sec cx-act"><h2>Validation</h2><p class="cf-none"><?=$mine?'Vous êtes le demandeur':'Vous tenez la caisse rattachée à cette demande'?> : la validation revient à un autre responsable habilité.</p></section>
<?php elseif($st==='Demandée' && !$canDirect): ?><section class="card cf-sec cx-act"><h2>En attente de validation</h2><p class="cf-none"><?=$small?'Montant inférieur à '.fcfa($lim).' : un caissier peut la valider et la payer directement.':($lim?($famPaid?'Cumul de '.fcfa((int)$v['amount']+$famPaid).' avec le déjà payé sur ce bon : un':'Montant de '.fcfa($lim).' ou plus : un'):'Un').' responsable habilité doit autoriser le paiement.'?></p></section><?php endif ?>

<?php if($canDisb): ?><section class="card cf-sec cx-act"><h2>Décaissement</h2>
 <?php if(!$sess): ?><p class="cf-none">Ouvrez votre caisse pour effectuer ce décaissement.</p><p class="cx-go"><a class="btn ghost dark" href="?r=register">Ouvrir ma caisse</a></p><?php else: ?>
 <form method="post" class="cf-form"><?=$hid('disburse')?><label>Montant décaissé (FCFA)<input name="amount_disbursed" inputmode="numeric" value="<?=e($auth)?>" required></label>
  <p class="cf-note cx-hint">Au plus le montant autorisé : <?=fcfa($auth)?>.</p>
  <label>Mode de paiement<select name="method" data-cv-method><?php foreach($methods as $m): ?><option<?=$m===($v['planned_method']??null)?' selected':''?><?=$m===CASH?' data-cash':''?>><?=e($m)?></option><?php endforeach ?></select></label>
  <?php if($fa): ?><label data-cv-acct>Référence de transaction <small>(obligatoire hors espèces)</small><input name="reference" maxlength="60"></label><?php endif ?>
  <button class="navy">Décaisser et générer le bon</button></form><?php endif ?>
</section>
<?php elseif($st==='Approuvée'): ?><section class="card cf-sec cx-act"><h2>Autorisé au paiement</h2><p class="cf-none">Un caissier doit effectuer le décaissement de <?=fcfa($auth)?>.</p></section><?php endif ?>

<?php if($canClose): ?><section class="card cf-sec cx-act"><h2>Clôture</h2><p class="cf-note">Une fois le bon <?=e($v['number'])?> signé et les justificatifs joints, clôturez la sortie : elle est archivée et reste comptée en caisse.</p>
 <form method="post" class="cx-close"><?=$hid('close')?><button class="ghost dark">Clôturer et archiver</button></form></section><?php endif ?>

<?php if($canAdjust): ?><section class="card cf-sec cx-act cx-adjust" id="cx-adjust"><h2>Ajuster le montant</h2>
 <p class="cf-note">Le prix a changé ou une somme doit être ajoutée ? Le bon <?=e(!empty($v['parent_id'])?($v['pnumber']??'#'.$v['parent_id']):$v['number'])?> et ses compléments payés ne sont pas modifiés : un complément est demandé, rattaché à ce bon, et suit le circuit habituel<?=$lim?' (le seuil de '.fcfa($lim).' s’apprécie sur le cumul payé)':''?>.</p>
 <details class="cx-more"><summary>Demander un complément</summary><form method="post" class="cf-form"><?=$hid('supplement')?>
  <label>Nature de l’opération<input name="line_label[]" maxlength="255" required placeholder="Ex. : hausse du prix du carburant"></label>
  <label>Montant à ajouter (FCFA)<input name="line_amount[]" inputmode="numeric" required></label>
  <label>Motif de l’ajustement<input name="reason" maxlength="200" required placeholder="Ex. : prix passé de 650 à 700 F le litre"></label>
  <button class="navy">Demander le complément</button></form></details>
</section><?php endif ?>

<section class="card cf-sec cx-who"><h2>Intervenants</h2><dl class="cf-dl">
 <div><dt>Demandeur</dt><dd><?=e($v['requester'])?><small><?=e($dt($v['created_at']))?></small></dd></div>
 <div><dt>Valideur</dt><dd><?=e($v['approver']??'—')?><?php if($v['decided_at']): ?><small><?=e($dt($v['decided_at']))?></small><?php endif ?></dd></div>
 <div><dt>Caissier</dt><dd><?=e($v['disburser']??'—')?><?php if($v['disbursed_at']): ?><small><?=e($dt($v['disbursed_at']))?></small><?php endif ?></dd></div>
 <?php if($v['closer']): ?><div><dt>Clôture</dt><dd><?=e($v['closer'])?><small><?=e($dt($v['closed_at']))?></small></dd></div><?php endif ?>
</dl></section>
</div>
<div class="cf-main">
<?php if($v['decision_note']): ?><div class="cx-note<?=$st==='Refusée'?' off':''?>" role="note"><b><?=$st==='Refusée'?'Motif du refus':'Observation du valideur'?></b><p><?=e($v['decision_note'])?></p><small><?=e($v['approver']??'')?> · <?=e($dt($v['decided_at']))?></small></div><?php endif ?>
<section class="card cf-sec"><h2>Dépense <small><?=e(count($lines))?> ligne<?=count($lines)>1?'s':''?></small></h2>
 <dl class="cf-dl cx-dl">
  <div><dt>Bénéficiaire</dt><dd><?=e($v['beneficiary']??'—')?><?=$v['beneficiary_category']?' <span class="badge">'.e($v['beneficiary_category']).'</span>':''?></dd></div>
  <div><dt>Nature</dt><dd><?=e($v['category']??'—')?></dd></div>
  <div><dt>Motif</dt><dd><?=e($v['reason'])?></dd></div>
  <?php if($v['proof']): ?><div><dt>Pièce justificative</dt><dd><?=e($v['proof'])?></dd></div><?php endif ?>
  <?php if($fa && ($v['planned_method']||$v['payee_account'])): ?><div><dt>Paiement prévu</dt><dd><?=e($v['planned_method']??'—')?><?=$v['payee_account']?' · '.e($v['payee_account']):''?></dd></div><?php endif ?>
 </dl>
 <div class="scroll"><table class="cx-lines"><thead><tr><th class="num">N°</th><th>Nature de l’opération</th><th class="num">Montant</th></tr></thead>
 <tbody><?php foreach($lines as $l): ?><tr><td class="num"><?=e($l['position'])?></td><td><?=e($l['label'])?></td><td class="num"><?=fcfa($l['amount'])?></td></tr><?php endforeach ?></tbody>
 <tfoot><tr><th></th><th>Total demandé</th><th class="num"><?=fcfa($v['amount'])?></th></tr></tfoot></table></div>
</section>

<?php if(count($family)>1): $famSum=array_sum(array_map(fn($x)=>(int)($x['amount_disbursed']??0),$family)); ?><section class="card cf-sec" id="cx-family"><h2>Bon et compléments <small><?=e(count($family))?></small></h2>
 <div class="scroll"><table class="cx-lines cx-fam"><thead><tr><th>Sortie</th><th>Motif</th><th>Statut</th><th class="num">Demandé</th><th class="num">Décaissé</th></tr></thead><tbody>
 <?php foreach($family as $x): $cur=(int)$x['id']===(int)$id; ?><tr<?=$cur?' class="on" aria-current="page"':''?>><td><?php if($cur): ?><b><?=e($x['number']??'#'.$x['id'])?></b><?php else: ?><a href="?r=cash_exit&amp;id=<?=e($x['id'])?>"><?=e($x['number']??'#'.$x['id'])?></a><?php endif ?><small><?=$x['parent_id']?'Complément':'Bon d’origine'?></small></td>
  <td><?=e($x['reason'])?></td><td><span class="badge"><?=e($CL[$x['status']]??$x['status'])?></span></td><td class="num" data-l="Demandé"><?=fcfa($x['amount'])?></td><td class="num" data-l="Décaissé"><?=$x['amount_disbursed']!==null?fcfa($x['amount_disbursed']):'—'?></td></tr><?php endforeach ?></tbody>
 <tfoot><tr><th class="cx-fam-void"></th><th colspan="3">Total décaissé des sorties ci-dessus</th><th class="num"><?=fcfa($famSum)?></th></tr></tfoot></table></div>
</section><?php endif ?>

<?php if($fa): ?><section class="card cf-sec" id="cx-files"><h2>Justificatifs <small><?=e(count($files))?></small></h2>
 <?php if($files): ?><ul class="cx-files"><?php foreach($files as $fl): ?><li><span class="cx-fic" aria-hidden="true"><?=$ic('<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>')?></span><div><a href="?r=cash_exit_file&amp;id=<?=e($fl['id'])?>"><?=e($fl['name'])?></a><small><?=e(round($fl['size']/1024))?> Ko · <?=e($fl['uploader'])?> · <?=e($dt($fl['created_at']))?></small></div></li><?php endforeach ?></ul>
 <?php else: ?><p class="cf-none">Aucun justificatif joint.</p><?php endif ?>
 <?php if($canAttach): ?><form method="post" enctype="multipart/form-data" class="cx-attach"><?=$hid('attach')?><label>Ajouter un justificatif <small>(PDF ou image, 20 Mo maximum ; un justificatif ajouté ne peut plus être retiré)</small><input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.gif,.tif,.tiff,.zip"></label><button class="ghost dark">Joindre</button></form><?php endif ?>
</section><?php endif ?>

<section class="card cf-sec" id="cx-log"><h2>Historique <small><?=e(count($history))?></small></h2>
 <?php if(!$history): ?><p class="cf-none">Aucun événement enregistré.</p><?php else: ?><ol class="cf-feed">
 <?php foreach($history as $h): [$hl,$hk]=$HL[$h['action']]??[$h['action'],'']; ?><li><span class="cf-dot cx-k<?=$hk!==''?' '.e($hk):''?>"><?=$ic($hk==='ok'?'<path d="M20 6 9 17l-5-5"/>':($hk==='off'?'<path d="M18 6 6 18M6 6l12 12"/>':'<circle cx="12" cy="12" r="3"/>'))?></span><div><p class="cf-fh"><b title="<?=e($h['action'])?>"><?=e($hl)?></b><span><?=e($h['name']??'Système')?> · <?=e($dt($h['created_at']))?></span></p>
  <p class="cf-fc cx-det"><?=e($h['details'])?></p></div></li><?php endforeach ?></ol><?php endif ?>
</section>
</div>

</div>
<?php if($canPrint): ?><dialog class="cx-dialog" id="cx-preview" aria-labelledby="cx-prev-t">
 <div class="cx-dlg-bar"><p id="cx-prev-t"><b>Aperçu avant impression</b><span><?=$v['number']?'Bon '.e($v['number']).' · format du carnet'.($printed?' · la prochaine impression sera le duplicata n° '.e($printed):'').' · seule l’impression est journalisée':'Feuille provisoire · le numéro BSC est attribué au décaissement'?></span></p>
  <div class="cx-dlg-act"><a class="btn navy" href="?r=cash_voucher&amp;id=<?=e($id)?>&amp;print=1">Imprimer</a><button type="button" class="ghost dark" data-dialog-close>Fermer</button></div></div>
 <div class="cx-dlg-body"><?php $bsDup=$printed; $bsInline=true; require __DIR__.'/_bsc_sheet.php'; ?></div>
</dialog><?php endif ?>
<script src="<?=e(asset('cash_form.js'))?>" defer></script>
<script src="<?=e(asset('cx_preview.js'))?>" defer></script>
