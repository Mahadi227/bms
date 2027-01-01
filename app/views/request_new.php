<?php /* Demandes : page dédiée « Nouvelle demande » (action « create » du module requests). Le numéro passe en premier : un client connu est repris sans doublon. */
$val=fn($k)=>e($v[$k]??''); $sel=fn($k,$id)=>(string)($v[$k]??'')===(string)$id?' selected':'';
$ic='<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>'; $nOpen=array_sum($open); ?>
<p class="back-link"><a href="?r=requests">← Demandes et opportunités</a></p>
<h1>Nouvelle demande</h1>
<p class="hint">Saisissez d’abord le numéro du client : s’il est déjà enregistré, sa fiche est reprise automatiquement, sans doublon.</p>

<div class="visit-layout">
<form method="post" action="?r=request_new" class="card visit-form" id="new"><?=field()?><input type="hidden" name="action" value="create">
 <section class="visit-step" aria-labelledby="rs1"><h2 id="rs1"><span class="visit-n">1</span>Client</h2>
 <?php if($cust): ?><input type="hidden" name="customer_id" value="<?=e($cust['id'])?>">
  <div class="visit-client"><span class="visit-avatar" aria-hidden="true"><?=$ic?></span><span><b><?=e($cust['name'])?></b><small><?=e($cust['phone']?:'Sans téléphone')?><?=$cust['company']?' · '.e($cust['company']):''?></small></span><a class="btn ghost dark small" href="?r=request_new">Changer</a></div>
 <?php else: ?><input type="hidden" name="person_id" value="" data-person-id><input type="hidden" name="customer_id" value="" data-person-customer>
  <div class="visit-grid"><label>Téléphone<input name="phone" data-phone-lookup="request" data-autofill inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00" value="<?=$val('phone')?>"<?=($v['phone']??'')===''?' autofocus':''?>></label>
  <label>Nom du client <span class="req" aria-hidden="true">*</span><input name="customer" required maxlength="120" data-person-name placeholder="Prénom et nom" value="<?=$val('customer')?>"></label></div>
  <?php if(!can('crm.create') && !can('crm.manage')): ?><p class="visit-alt">Si le client n’est pas encore enregistré, sa fiche doit d’abord être créée par l’accueil ou un commercial.</p><?php endif ?>
  <?php if(can('crm.view')): ?><p class="visit-alt"><a href="?r=customers">Rechercher un client existant</a></p><?php endif ?>
 <?php endif ?></section>

 <section class="visit-step" aria-labelledby="rs2"><h2 id="rs2"><span class="visit-n">2</span>Besoin</h2>
  <label>Objet <span class="req" aria-hidden="true">*</span><input name="subject" maxlength="160" required placeholder="Ex. : enseigne lumineuse, 500 cartes de visite…" value="<?=$val('subject')?>"<?=$cust&&($v['subject']??'')===''?' autofocus':''?>></label>
  <label>Détails du besoin <small>(facultatif)</small><textarea name="details" maxlength="2000" rows="4" placeholder="Quantités, dimensions, délais, budget évoqué…"><?=$val('details')?></textarea></label>
  <div class="visit-grid g3"><label>Canal<select name="channel"><?php foreach(CHANNELS as $k=>$l): ?><option value="<?=e($k)?>"<?=$sel('channel',$k)?>><?=e($l)?></option><?php endforeach ?></select></label>
  <label>Service<select name="activity_id"><option value="0">—</option><?php foreach($acts as $id=>$n): ?><option value="<?=e($id)?>"<?=$sel('activity_id',$id)?>><?=e($n)?></option><?php endforeach ?></select></label>
  <label>Département<select name="department_id"><option value="0">—</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"<?=$sel('department_id',$id)?>><?=e($n)?></option><?php endforeach ?></select></label></div>
 </section>

 <?php if(can('crm.manage') || $agents): ?><section class="visit-step" aria-labelledby="rs3"><h2 id="rs3"><span class="visit-n">3</span>Suivi</h2>
  <div class="visit-grid"><?php if(can('crm.manage')): ?><label>Montant estimé (FCFA) <small>(facultatif)</small><input type="number" name="estimate" min="0" step="1" value="<?=$val('estimate')?>"></label><?php endif ?>
  <?php if($agents): ?><label>Affecter à<select name="assigned_to"><option value="0">Plus tard</option><?php foreach($agents as $id=>$n): ?><option value="<?=e($id)?>"<?=$sel('assigned_to',$id)?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?></div>
 </section><?php endif ?>

 <div class="visit-actions"><a class="btn ghost dark" href="?r=requests">Annuler</a><button class="navy">Enregistrer la demande</button></div>
</form>

<section class="card visit-side" aria-labelledby="rq"><h2 id="rq">Demandes en cours</h2>
 <div class="visit-next"><small>Ouvertes dans votre périmètre</small><b><?=e($nOpen)?></b></div>
 <dl class="visit-stats"><?php foreach(REQ_OPEN as $st): ?><div><dt><?=e($st)?></dt><dd><?=e($open[$st]??0)?></dd></div><?php endforeach ?></dl>
 <a class="btn ghost dark wide-btn" href="?r=requests">Voir le tableau des demandes</a>
</section>
</div>
<script src="<?=e(asset('phone.js'))?>" defer></script>
