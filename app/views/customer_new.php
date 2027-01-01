<?php /* Clients : page dédiée « Nouvelle fiche client » (action « create » du module crm). Le numéro passe en premier : une fiche existante est signalée avant tout doublon. */
$val=fn($k)=>e($v[$k]??''); $af=fn($k)=>$focus===$k?' autofocus':''; ?>
<p class="back-link"><a href="?r=customers">← Clients et prospects</a></p>
<h1>Nouvelle fiche client</h1>
<p class="hint">Saisissez d’abord le numéro de téléphone : s’il est déjà enregistré, la fiche existante vous est proposée au lieu d’un doublon.</p>

<div class="visit-layout">
<form method="post" action="?r=customer_new" class="card visit-form" id="fiche"><?=field()?><input type="hidden" name="action" value="create"><input type="hidden" name="person_id" value="" data-person-id>
 <section class="visit-step" aria-labelledby="cs1"><h2 id="cs1"><span class="visit-n">1</span>Identité</h2>
  <div class="visit-grid"><label>Téléphone<input name="phone" data-phone-lookup="crm" data-new-customer inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00" value="<?=$val('phone')?>"<?=$af('phone')?>></label>
  <label>Nom complet <span class="req" aria-hidden="true">*</span><input name="name" required maxlength="120" data-person-name placeholder="Prénom et nom" value="<?=$val('name')?>"<?=$af('name')?>></label></div>
  <label>E-mail <small>(facultatif)</small><input type="email" name="email" maxlength="160" data-person-email placeholder="nom@exemple.com" value="<?=$val('email')?>"></label>
 </section>

 <?php if($manage): ?><section class="visit-step" aria-labelledby="cs2"><h2 id="cs2"><span class="visit-n">2</span>Informations commerciales</h2>
  <div class="visit-grid"><label>Société <small>(facultatif)</small><input name="company" maxlength="120" value="<?=$val('company')?>"></label>
  <label>Adresse <small>(facultatif)</small><input name="address" maxlength="255" value="<?=$val('address')?>"></label>
  <label>Type<select name="kind"><option value="prospect">Prospect</option><option value="client"<?=($v['kind']??'')==='client'?' selected':''?>>Client</option></select></label>
  <label>Responsable commercial<select name="owner_id"><option value="0">—</option><?php foreach($owners as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)($v['owner_id']??0)===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label></div>
  <label>Notes <small>(facultatif)</small><textarea name="notes" maxlength="1000" rows="3" placeholder="Besoin exprimé, préférences, contexte…"><?=$val('notes')?></textarea></label>
 </section><?php endif ?>

 <div class="visit-actions"><a class="btn ghost dark" href="?r=customers">Annuler</a><button class="navy">Créer la fiche</button></div>
</form>

<section class="card visit-side" aria-labelledby="cq"><h2 id="cq">Fichier clients de l’agence</h2>
 <dl class="visit-stats"><div><dt>Fiches</dt><dd><?=e((int)($stats['n']??0))?></dd></div><div><dt>Clients</dt><dd><?=e((int)($stats['clients']??0))?></dd></div><div><dt>Prospects</dt><dd><?=e((int)($stats['n']??0)-(int)($stats['clients']??0))?></dd></div><div><dt>Créées aujourd’hui</dt><dd><?=e((int)($stats['today']??0))?></dd></div></dl>
 <?php if(!$manage): ?><p class="hint">La fiche est créée comme prospect. Société, adresse et responsable sont complétés par la gestion commerciale.</p><?php endif ?>
 <a class="btn ghost dark wide-btn" href="?r=customers">Voir tous les clients</a>
</section>
</div>
<script src="<?=e(asset('phone.js'))?>" defer></script>
