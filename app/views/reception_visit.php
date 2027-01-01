<?php /* Accueil : page dédiée à l'enregistrement d'un visiteur (action « visit » du module reception), avec les repères de la file du jour. */
$ic=fn($d)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>'; ?>
<p class="back-link"><a href="?r=reception">← Retour à l’accueil</a></p>
<h1>Enregistrer un visiteur</h1>
<p class="hint">Commencez par le numéro de téléphone : une fiche existante est retrouvée automatiquement.</p>

<div class="visit-layout">
<form method="post" action="?r=reception_visit" class="card visit-form" id="visit"><?=field()?><input type="hidden" name="action" value="visit">
 <section class="visit-step" aria-labelledby="vs1"><h2 id="vs1"><span class="visit-n">1</span>Visiteur</h2>
 <?php if($cust): ?><input type="hidden" name="customer_id" value="<?=e($cust['id'])?>">
  <div class="visit-client"><span class="visit-avatar" aria-hidden="true"><?=$ic('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')?></span><span><b><?=e($cust['name'])?></b><small><?=e($cust['phone']?:'Sans téléphone')?></small></span><a class="btn ghost dark small" href="?r=reception_visit">Changer</a></div>
 <?php else: ?><input type="hidden" name="person_id" value="" data-person-id><input type="hidden" name="customer_id" value="" data-person-customer>
  <div class="visit-grid"><label>Téléphone<input name="phone" data-phone-lookup="reception" data-autofill inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00" autofocus></label>
  <label>Nom du visiteur<input name="visitor_name" required data-person-name placeholder="Prénom et nom"></label></div>
  <?php if(can('crm.create')): ?><label class="check"><input type="checkbox" name="save_customer" value="1" checked> Créer la fiche client</label><?php endif ?>
  <?php if(can('crm.view')): ?><p class="visit-alt"><a href="?r=customers">Rechercher un client existant</a></p><?php endif ?>
 <?php endif ?></section>

 <section class="visit-step" aria-labelledby="vs2"><h2 id="vs2"><span class="visit-n">2</span>Visite</h2>
  <label>Motif de la visite<input name="purpose" maxlength="160" required placeholder="Ex. : devis enseigne, retrait de commande…"></label>
  <div class="visit-grid"><label>Service concerné<select name="activity_id"><option value="0">—</option><?php foreach($acts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
  <label>Département<select name="department_id"><option value="0">—</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label></div>
  <?php if(can('requests.create')): ?><label class="check"><input type="checkbox" name="make_request" value="1"> Créer aussi une demande de service</label><?php endif ?>
 </section>

 <div class="visit-actions"><a class="btn ghost dark" href="?r=reception">Annuler</a><button class="navy">Attribuer un numéro de passage</button></div>
</form>

<section class="card visit-side" aria-labelledby="vq"><h2 id="vq">File du jour</h2>
 <div class="visit-next"><small>Prochain numéro (indicatif)</small><b><?=e($next)?></b></div>
 <dl class="visit-stats"><div><dt>En attente</dt><dd><?=e($stats['waiting']??0)?></dd></div><div><dt>Appelés</dt><dd><?=e($stats['called']??0)?></dd></div><div><dt>Attente moyenne</dt><dd><?=e($stats['wait']??0)?> min</dd></div></dl>
 <a class="btn ghost dark wide-btn" href="?r=reception">Voir la file d’attente</a>
</section>
</div>
<script src="<?=e(asset('phone.js'))?>" defer></script>
