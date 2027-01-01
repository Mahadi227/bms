<?php /* Dossier d'une demande : en-tête (statut, client, actions), parcours, repères, fiche du bon de production, devis, historique ; actions sur le côté.
   Les formulaires (assign, study, estimate, cancel, note) et leurs champs sont ceux du module requests : seule la présentation change. */
$open=in_array($x['status'],REQ_OPEN,true); $hid=fn($a)=>field().'<input type="hidden" name="action" value="'.$a.'"><input type="hidden" name="id" value="'.e($x['id']).'">';
$ic=fn($d)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
$dt=function(?string $d,bool $time=false){ if(!$d) return '—'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui'.($time?' '.date('H:i',$t):''):date($time?'d/m/Y H:i':'d/m/Y',$t); };
$kindIc=['visite'=>'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>','appel'=>'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
 'email'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>','whatsapp'=>'<path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.1-5.7A8.4 8.4 0 1 1 21 11.5z"/>',
 'note'=>'<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>','relance'=>'<path d="M3 12a9 9 0 0 1 15.5-6.3L21 8M21 3v5h-5M21 12a9 9 0 0 1-15.5 6.3L3 16M3 21v-5h5"/>'];
$tel=$x['phone']?preg_replace('/[^\d+]/','',$x['phone']):'';
/* WhatsApp : lien wa.me sur le numéro au format international (chiffres seuls), seulement pour un numéro reconnu */
$wa=function_exists('phone_normalize')&&($pn=phone_normalize($x['phone']))?substr($pn,1):'';
$fiche=has_request_fiche() && request_has_fiche($x);
$stCls=in_array($x['status'],['Gagnée'],true)?' ok':(in_array($x['status'],['Perdue','Annulée'],true)?' off':($x['status']==='Nouvelle'?' warn':''));
/* Parcours : Nouvelle → Affectée → En étude → Devis élaboré → Gagnée ; Perdue / Annulée arrêtent le parcours à l'étape atteinte. */
$flow=['Nouvelle','Affectée','En étude','Devis élaboré','Gagnée']; $at=array_search($x['status'],$flow,true);
$stopped=$at===false; if($stopped) $at=$x['status']==='Perdue'||$quotes?3:($x['assigned_to']?1:0);   // « Perdue » : toujours après un devis refusé, même invisible pour ce compte
[$dlTxt,$dlCls]=$fiche&&$open?due_delay($x['due_date']??null):['',''];
$canCancel=$open && (can('requests.assign') || $own || (int)$x['created_by']===uid());
$canStudy=$open && ($own||can('requests.assign')) && in_array($x['status'],['Nouvelle','Affectée'],true);
$canQuote=$open && can('quotes.manage') && ($own||can('requests.view_all')||is_super());
$canEstimate=$open && $amounts && can('crm.manage') && ($own||can('requests.view_all'));   // montant jamais affiché sans le droit de voir les montants
$qLink=module_on('quotes') && (can('quotes.manage')||can('quotes.view_all')||can('tracking.view')||can('payments.view'));
$bpLink=$bp && module_on('production') && (can('production.view')||can('production.manage')||prod_readonly_access()); ?>
<p class="back-link"><a href="?r=requests">← Demandes et opportunités</a></p>

<section class="card wide cf-hero rq-hero" aria-labelledby="rq-title">
 <div class="cf-id"><span class="cf-av rq-av" aria-hidden="true">#<?=e($x['id'])?></span>
  <div class="cf-idt"><h1 id="rq-title">Demande #<?=e($x['id'])?> <span class="badge<?=$stCls?>"><?=e($x['status'])?></span><?php if($fiche): ?> <span class="badge">Bon de production</span><?php endif ?></h1>
   <p class="rq-subject"><?=e($x['subject'])?></p>
   <p class="cf-meta"><span>Canal : <?=e(CHANNELS[$x['channel']]??$x['channel'])?></span><span>Créée par <?=e($x['creator'])?> le <?=e($dt($x['created_at'],true))?></span><?php if($x['activity']): ?><span>Service : <?=e($x['activity'])?></span><?php endif ?></p>
   <p class="cf-contact"><?php if(can('crm.view')): ?><a class="cf-chip" href="?r=customer&amp;id=<?=e($x['customer_id'])?>"><?=$ic('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')?><span><?=e($x['customer'])?></span></a><?php else: ?><span class="cf-chip"><?=$ic('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')?><span><?=e($x['customer'])?></span></span><?php endif ?>
   <?php if($x['phone']): ?><a class="cf-chip" href="tel:<?=e($tel)?>"><?=$ic($kindIc['appel'])?><?=e($x['phone'])?></a><?php if($wa): ?><a class="cf-chip wa" href="https://wa.me/<?=e($wa)?>" target="_blank" rel="noopener noreferrer" title="Écrire sur WhatsApp"><?=$ic($kindIc['whatsapp'])?>WhatsApp</a><?php endif ?><?php else: ?><span class="cf-chip off"><?=$ic($kindIc['appel'])?>Aucun numéro</span><?php endif ?></p></div></div>
 <?php $canEdit=request_can_edit($x); if($canQuote||$canStudy||$bpLink||$canEdit): ?><div class="cf-actions">
  <?php if($canEdit): ?><a class="btn ghost dark" href="?r=request_edit&amp;id=<?=e($x['id'])?>">Modifier</a><?php endif ?>
  <?php if($canStudy): ?><form method="post"><?=$hid('study')?><button class="ghost dark">Démarrer l’étude du besoin</button></form><?php endif ?>
  <?php if($canQuote): ?><a class="btn navy" href="?r=quote_new&amp;request=<?=e($x['id'])?>">Élaborer un devis</a><?php endif ?>
  <?php if($bpLink): ?><a class="btn" href="?r=production&amp;id=<?=e($bp['id'])?><?=prod_readonly_access()?'&amp;format=print':''?>">Voir le bon <?=e($bp['number'])?></a><?php endif ?>
 </div><?php endif ?>
</section>

<ol class="rq-flow" aria-label="Parcours de la demande">
<?php foreach($flow as $i=>$s): $cls=$i<$at||(!$stopped&&$i===$at&&$s==='Gagnée')?'done':($i===$at?($stopped?'stop':'on'):''); ?><li class="<?=$cls?>"<?=$i===$at?' aria-current="step"':''?>><span class="rq-dot" aria-hidden="true"><?=$cls==='done'?'✓':$i+1?></span><span><?=e($i===$at&&$stopped?$x['status']:$s)?></span></li>
<?php endforeach ?></ol>

<div class="cf-kpis">
 <div class="cf-kpi"><span>Affectée à</span><b class="sm"><?=e($x['assignee']??'Personne')?></b></div>
 <div class="cf-kpi"><span>Département</span><b class="sm"><?=e($x['department']??'À définir')?></b></div>
 <?php if($fiche): ?><div class="cf-kpi"><span>Délai de livraison</span><b class="sm"><?=e($x['due_date']?date('d/m/Y',strtotime($x['due_date'])):'—')?><?php if($dlTxt!==''): ?> <span class="pr-delay<?=$dlCls?" $dlCls":''?>"><?=e($dlTxt)?></span><?php endif ?></b></div><?php endif ?>
 <a class="cf-kpi" href="#rq-quotes"><span>Devis liés</span><b><?=e(count($quotes))?></b></a>
 <?php if($amounts && $x['estimate']): ?><div class="cf-kpi"><span>Estimation</span><b class="sm"><?=fcfa($x['estimate'])?></b></div><?php endif ?>
</div>

<div class="cf-layout">
<div class="cf-main">
<?php if($fiche): ?><section class="card cf-sec rq-fiche"><h2>Bon de production <?php if($bp): ?><span class="badge ok"><?=e($bp['number'])?> · <?=e($bp['status'])?></span><?php else: ?><span class="badge">En attente de la commande</span><?php endif ?></h2>
 <p class="cf-note">Fiche saisie à l’accueil le <?=e($dt($x['created_at']))?> · reprise par la production lors de la création du bon.</p>
 <p class="rq-fiche-act"><a class="btn ghost dark" href="?r=request&amp;id=<?=e($x['id'])?>&amp;format=print">Aperçu du bon et impression</a></p>
 <dl class="rq-paper">
  <div><dt><span class="fiche-no">1</span> Client – Numéro</dt><dd><?=e($x['customer'])?><?=$x['phone']?' · '.e($x['phone']):''?></dd></div>
  <div><dt><span class="fiche-no">2</span> Travaux</dt><dd><?php $wt=array_filter(explode(',',(string)$x['work_types'])); foreach($wt as $t): ?><span class="badge"><?=e($t)?></span> <?php endforeach ?><?=$wt?'':'—'?></dd></div>
  <div><dt><span class="fiche-no">3</span> Tâches à exécuter</dt><dd class="pre"><?=e(($x['tasks']??'')!==''?str_replace(' ; ',"\n",$x['tasks']):'—')?></dd></div>
  <?php if($x['details']): ?><div><dt>Informations et détails</dt><dd class="pre"><?=e($x['details'])?></dd></div><?php endif ?>
  <div><dt><span class="fiche-no">4</span> Dimensions / nombre de pièces</dt><dd><?=e(trim(dim_txt($x['width'],$x['width_unit']).' × '.dim_txt($x['height'],$x['height_unit']),' ×')?:'—')?><?=$x['other_dims']?' · '.e($x['other_dims']):''?> · <b><?=e($x['qty_to_produce']??'—')?></b> pièce(s)</dd></div>
  <div><dt>Délai de livraison souhaité</dt><dd><b><?=e($x['due_date']?date('d/m/Y',strtotime($x['due_date'])):'—')?></b><?php if($dlTxt!==''): ?> <span class="pr-delay<?=$dlCls?" $dlCls":''?>"><?=e($dlTxt)?></span><?php endif ?></dd></div>
 </dl></section>
<?php elseif($x['details']): ?><section class="card cf-sec"><h2>Besoin du client</h2><p class="cf-fc"><?=e($x['details'])?></p></section><?php endif ?>

<section class="card cf-sec" id="rq-quotes"><h2>Devis liés <small><?=e(count($quotes))?></small></h2>
 <?php if(!$quotes): ?><p class="cf-none">Aucun devis pour cette demande.<?php if($canQuote): ?> <a href="?r=quote_new&amp;request=<?=e($x['id'])?>">Élaborer un devis</a><?php endif ?></p>
 <?php else: ?><div class="scroll"><table class="cl-table"><thead><tr><th>N°<th>Date<th>Statut<?php if($amounts): ?><th class="num">Montant<?php endif ?></tr></thead><tbody>
 <?php foreach($quotes as $q): ?><tr><td><?php if($qLink): ?><a href="?r=quote&amp;id=<?=e($q['id'])?>"><b><?=e(qnum($q))?></b></a><?php else: ?><b><?=e(qnum($q))?></b><?php endif ?><td class="cl-last"><?=e($dt($q['created_at']))?><td><span class="badge"><?=e($q['status'])?></span><?php if($amounts): ?><td class="num"><?=fcfa($q['total'])?><?php endif ?></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card cf-sec" id="rq-log"><h2>Historique <small><?=e(count($notes))?></small></h2>
 <?php if(!$notes): ?><p class="cf-none">Aucun suivi pour l’instant.</p><?php else: ?><ol class="cf-feed">
 <?php foreach($notes as $i): ?><li><span class="cf-dot k-<?=e($i['kind'])?>"><?=$ic($kindIc[$i['kind']]??$kindIc['note'])?></span><div><p class="cf-fh"><b><?=e(INTERACTION_KINDS[$i['kind']]??$i['kind'])?></b><span><?=e($i['name'])?> · <?=e($dt($i['created_at'],true))?></span></p>
  <p class="cf-fc"><?=e($amounts?$i['content']:preg_replace('/[\d  .]+ FCFA/u','…',$i['content']))?></p></div></li><?php endforeach ?></ol><?php endif ?></section>
</div>

<div class="cf-side">
<section class="card cf-sec"><h2>Ajouter un suivi</h2>
 <form method="post" class="cf-form"><?=$hid('note')?>
  <label>Type<select name="kind"><?php foreach(INTERACTION_KINDS as $k=>$l): ?><option value="<?=e($k)?>"><?=e($l)?></option><?php endforeach ?></select></label>
  <label>Contenu<textarea name="content" required maxlength="1000" rows="3" placeholder="Appel, relance, information donnée au client…"></textarea></label>
  <button class="navy">Ajouter au dossier</button></form></section>

<?php if($open && $agents): ?><section class="card cf-sec"><h2>Affectation</h2>
 <form method="post" class="cf-form"><?=$hid('assign')?>
  <label>Agent<select name="assigned_to"><?php foreach($agents as $id=>$n): ?><option value="<?=e($id)?>"<?=$id==$x['assigned_to']?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
  <label>Département<select name="department_id"><option value="0">Inchangé<?=$x['department']?' ('.e($x['department']).')':''?></option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
  <button class="navy"><?=$x['assigned_to']?'Réaffecter':'Affecter'?></button></form></section><?php endif ?>

<?php if($canEstimate): ?><section class="card cf-sec"><h2>Estimation</h2>
 <form method="post" class="cf-form"><?=$hid('estimate')?><label>Montant estimé (FCFA)<input type="number" name="estimate" min="0" value="<?=e($x['estimate'])?>"></label><button class="ghost dark">Enregistrer l’estimation</button></form></section><?php endif ?>

<?php if($canCancel): ?><details class="card cf-sec rq-cancel"><summary>Annuler la demande</summary>
 <form method="post" class="cf-form"><?=$hid('cancel')?><label>Motif d’annulation<input name="reason" required maxlength="255" placeholder="Ex. : client injoignable, projet abandonné"></label><button class="ghost dark">Confirmer l’annulation</button>
 <p class="cf-note">La demande reste dans l’historique.</p></form></details><?php endif ?>
</div>
</div>
