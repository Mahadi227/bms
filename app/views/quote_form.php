<?php /* Création / révision d'un devis : prestations en tableau (prix et montants affichés), récapitulatif sur le côté.
   Les champs postés (service[], qty[], discount, reason, customer_id, phone, customer, person_id, request_id) et le calcul serveur sont inchangés :
   les totaux affichés par quote.js restent indicatifs. Sans JavaScript, les lignes vides fournies suffisent à saisir le devis. */
$rows=$items?:[]; $n=max(5,count($rows)+2); $groups=[]; foreach($svc as $s) $groups[$acts[$s['activity_id']??0]??'Autres prestations'][]=$s; ksort($groups);
$fiche=$req && has_request_fiche() && request_has_fiche($req);
$back=$qt?'?r=quote&amp;id='.e($qt['id']):($req?'?r=request&amp;id='.e($req['id']):'?r=quotes');
$cust=$qt['customer']??($req['customer']??null); $phone=$qt?null:($req['phone']??null);
$canDisc=can('quotes.discount');
$opts=function(?int $sel) use($groups): string { $h='<option value="">— Choisir une prestation —</option>';
  foreach($groups as $g=>$list){ $h.='<optgroup label="'.e($g).'">'; foreach($list as $s) $h.='<option data-price="'.e($s['unit_price']).'" data-taxable="'.e($s['taxable']??1).'" value="'.e($s['id']).'"'.($sel===(int)$s['id']?' selected':'').'>'.e($s['name']).(($s['taxable']??1)?'':' (non taxable)').'</option>'; $h.='</optgroup>'; }
  return $h; }; ?>
<p class="back-link"><a href="<?=$back?>">← <?=$qt?'Devis '.e(qnum($qt)):($req?'Demande #'.e($req['id']):'Devis et commandes')?></a></p>

<section class="card wide cf-hero qf-hero" aria-labelledby="qf-title">
 <div class="cf-id"><span class="cf-av" aria-hidden="true"><svg class="ic" viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg></span>
  <div class="cf-idt"><h1 id="qf-title"><?=$qt?'Réviser le devis '.e(qnum($qt)):'Nouveau devis'?><?php if($qt): ?> <span class="badge">Version <?=e($qt['version']+1)?></span><?php endif ?></h1>
   <?php if($req): ?><p class="rq-subject">Demande #<?=e($req['id'])?> · <?=e($req['subject'])?></p><?php endif ?>
   <p class="cf-meta"><?php if($cust): ?><span>Client : <b><?=e($cust)?></b></span><?php endif ?><?php if($phone): ?><span><?=e($phone)?></span><?php endif ?>
    <?php if($req && $req['assignee']): ?><span>Affectée à <?=e($req['assignee'])?></span><?php endif ?><?php if($req && $req['department']): ?><span>Département : <?=e($req['department'])?></span><?php endif ?>
    <?php if(!$req && !$qt): ?><span>Choisissez le client, ajoutez les prestations : les totaux se calculent au fur et à mesure.</span><?php endif ?></p></div></div>
 <?php if($req && $fiche && ($req['due_date']??null)): [$dlTxt,$dlCls]=due_delay($req['due_date']); ?><div class="qf-due"><span>Délai demandé</span><b><?=e(date('d/m/Y',strtotime($req['due_date'])))?></b><?php if($dlTxt!==''): ?> <span class="pr-delay<?=$dlCls?" $dlCls":''?>"><?=e($dlTxt)?></span><?php endif ?></div><?php endif ?>
</section>

<form method="post" id="quote-form" class="cf-layout qf" data-tax="<?=e($taxRate)?>" data-threshold="<?=e($threshold)?>" data-maxdisc="<?=e($maxDisc)?>"><?=field()?>
<?php if($qt): ?><input type="hidden" name="id" value="<?=e($qt['id'])?>"><?php endif ?><?php if($req): ?><input type="hidden" name="request_id" value="<?=e($req['id'])?>"><?php endif ?>
<div class="cf-main">
<?php if(!$qt && !$req): ?><section class="card cf-sec"><h2>Client</h2>
 <div class="row"><label class="grow">Client existant<select name="customer_id" data-person-customer><option value="0">— Nouveau client —</option><?php foreach($customers as $c): ?><option value="<?=e($c['id'])?>"><?=e($c['name'])?> <?=e($c['phone'])?></option><?php endforeach ?></select></label></div>
 <p class="cf-note qf-or">ou nouveau client</p>
 <input type="hidden" name="person_id" value="" data-person-id><div class="qf-cl"><label>Téléphone<input name="phone"<?=has_persons()?' data-phone-lookup="quote" inputmode="tel" autocomplete="tel"':''?>></label><label class="grow">Nom<input name="customer" data-person-name></label></div>
</section><?php endif ?>

<section class="card cf-sec qf-lines"><h2>Prestations <small data-count><?=e(count($rows))?></small></h2>
 <p class="cf-note">Prix unitaires HT aux tarifs en vigueur. Une ligne sans prestation ou à 0 est ignorée.</p>
 <div class="scroll"><table class="cl-table qf-table"><thead><tr><th>Prestation<th class="qf-q">Qté<th class="num">Montant HT<th><span class="sr-only">Retirer</span></tr></thead>
 <tbody data-lines>
 <?php for($i=0;$i<$n;$i++): $l=$rows[$i]??null; $gone=$l && !isset($svc[(int)$l['service_id']]); ?><tr data-line><td><select name="service[]" aria-label="Prestation <?=$i+1?>"><?=$opts($l?(int)$l['service_id']:null)?></select><?php if($gone): ?><small class="qf-gone">« <?=e($l['label'])?> » n’est plus au catalogue : choisissez une prestation, sinon la ligne ne sera pas reprise.</small><?php endif ?>
  <td class="qf-q"><input type="number" name="qty[]" min="0" step="1" inputmode="numeric" value="<?=e($l['qty']??0)?>" aria-label="Quantité <?=$i+1?>">
  <td class="num qf-amt"><b data-amt>—</b><small data-pu></small><td class="qf-rm"><button type="button" class="link" data-rm hidden aria-label="Retirer la ligne <?=$i+1?>">✕</button></tr>
 <?php endfor ?></tbody></table></div>
 <p class="qf-add"><button type="button" class="btn ghost dark" data-add hidden>+ Ajouter une ligne</button></p>
</section>

<?php if($qt): ?><section class="card cf-sec"><h2>Motif de la révision</h2>
 <label class="qf-reason">Motif (obligatoire, conservé dans l’historique)<input name="reason" required maxlength="255" placeholder="Ex. : le client réduit la quantité"></label>
 <p class="cf-note qf-after">La version actuelle reste consultable. Le devis repasse en brouillon et toute approbation précédente est annulée. Les prix appliqués sont les tarifs actifs.</p>
</section><?php endif ?>
</div>

<div class="cf-side">
<section class="card cf-sec qf-sum" aria-labelledby="qf-sum-t"><h2 id="qf-sum-t">Récapitulatif</h2>
 <?php if($canDisc): ?><label class="qf-disc">Remise (FCFA)<input type="number" name="discount" min="0" step="1" inputmode="numeric" value="<?=e($qt['discount']??0)?>"></label><?php endif ?>
 <dl class="cf-dl qf-tot" id="quote-preview">
  <div><dt>Sous-total HT</dt><dd data-sub>—</dd></div>
  <?php if($canDisc): ?><div><dt>Remise</dt><dd data-disc>—</dd></div><?php endif ?>
  <div><dt><?=e(tax_label())?> (<?=e($taxRate)?> %)</dt><dd data-tax>—</dd></div>
  <div class="qf-total"><dt>Total TTC</dt><dd data-total>—</dd></div>
 </dl>
 <p class="sr-only" data-live aria-live="polite"></p>
 <p class="qf-approval" data-approval hidden><span class="badge warn">Approbation requise</span> un responsable doit approuver ce devis avant son envoi au client.</p>
 <p class="cf-note qf-rule">Approbation au-delà de <?=e($maxDisc)?> % de remise ou d’un total de <?=fcfa($threshold)?>. Montants recalculés à l’enregistrement.</p>
 <button class="qf-submit"><?=$qt?'Enregistrer la nouvelle version':'Créer le devis'?></button>
 <a class="qf-cancel" href="<?=$back?>">Annuler</a>
</section>

<?php if($fiche): ?><section class="card cf-sec qf-ref"><h2>Bon de production</h2>
 <p class="cf-note">Fiche saisie à l’accueil : base du chiffrage.</p>
 <dl class="cf-dl qf-ref-dl">
  <?php $wt=array_filter(explode(',',(string)($req['work_types']??''))); if($wt): ?><div><dt>Travaux</dt><dd><?php foreach($wt as $t): ?><span class="badge"><?=e($t)?></span> <?php endforeach ?></dd></div><?php endif ?>
  <div><dt>Tâches à exécuter</dt><dd><?=e(($req['tasks']??'')!==''?str_replace(' ; ',"\n",$req['tasks']):'—')?></dd></div>
  <div><dt>Dimensions / pièces</dt><dd><?=e(trim(dim_txt($req['width']??null,$req['width_unit']??null).' × '.dim_txt($req['height']??null,$req['height_unit']??null),' ×')?:'—')?><?=($req['other_dims']??'')?' · '.e($req['other_dims']):''?> · <b><?=e($req['qty_to_produce']??'—')?></b> pièce(s)</dd></div>
  <?php if($req['details']): ?><div><dt>Détails</dt><dd><?=e($req['details'])?></dd></div><?php endif ?>
 </dl>
 <p class="qf-ref-act"><a href="?r=request&amp;id=<?=e($req['id'])?>&amp;format=print">Aperçu du bon</a></p>
</section>
<?php elseif($req && $req['details']): ?><section class="card cf-sec qf-ref"><h2>Besoin du client</h2><p class="cf-fc"><?=e($req['details'])?></p></section><?php endif ?>
</div>
</form>
<script src="<?=e(asset('quote.js'))?>" defer></script>
<?php if(has_persons() && !$qt && !$req): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
