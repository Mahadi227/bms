<?php /* Utilisateurs : page dédiée « Nouvel utilisateur » (action « create » du module users). Rôle principal obligatoire, rôles additionnels facultatifs (migration 024). */ ?>
<p class="back-link"><a href="?r=users">← Utilisateurs</a></p>
<h1>Nouvel utilisateur</h1>
<p class="hint">Les droits de l’utilisateur sont ceux de ses rôles : son rôle principal et, si besoin, des rôles additionnels. Vous ne pouvez attribuer que des rôles inclus dans vos propres droits.</p>

<div class="visit-layout">
<form method="post" action="?r=users" class="card visit-form"><?=field()?><input type="hidden" name="action" value="create"><input type="hidden" name="back" value="user_new"><input type="hidden" name="person_id" value="" data-person-id>
 <section class="visit-step" aria-labelledby="us1"><h2 id="us1"><span class="visit-n">1</span>Identité</h2>
  <div class="visit-grid"><?php if(has_persons()): ?><label>Téléphone <span class="req" aria-hidden="true">*</span> <small>(8 chiffres au Niger, ou +indicatif)</small><input type="tel" name="phone" required maxlength="30" data-phone-lookup="user" inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00" autofocus></label>
  <?php else: ?><label>Téléphone <small>(indisponible)</small><input type="tel" disabled placeholder="+227 90 00 00 00" aria-describedby="us-tel-off"></label><?php endif ?>
  <label>Nom complet <span class="req" aria-hidden="true">*</span><input name="name" required maxlength="120" data-person-name placeholder="Prénom et nom"<?=has_persons()?'':' autofocus'?>></label></div>
  <?php if(!has_persons()): ?><p class="notice" id="us-tel-off">Le numéro de téléphone ne peut pas encore être enregistré : la base de données doit d’abord être mise à jour (migration 014 « personnes et téléphones »). Une fois la mise à jour faite, ce champ devient obligatoire.</p><?php endif ?>
  <label>E-mail de connexion <span class="req" aria-hidden="true">*</span><input type="email" name="email" required maxlength="160" autocomplete="off" placeholder="nom@bms.ne"></label>
 </section>

 <section class="visit-step" aria-labelledby="us2"><h2 id="us2"><span class="visit-n">2</span>Accès</h2>
  <label>Mot de passe initial <span class="req" aria-hidden="true">*</span> <small>(<?=e($pwMin)?> caractères minimum)</small><input type="password" name="password" minlength="<?=e($pwMin)?>" required autocomplete="new-password"></label>
  <div class="visit-grid"><label>Agence<select name="agency_id"><?php foreach($agencies as $x): ?><option value="<?=e($x['id'])?>"><?=e($x['name'])?></option><?php endforeach ?></select></label>
  <label>Département <small>(facultatif)</small><select name="department_id"><option value="0">Aucun</option><?php foreach($depts as $x): ?><option value="<?=e($x['id'])?>"><?=e($x['name'])?></option><?php endforeach ?></select></label></div>
 </section>

 <section class="visit-step" aria-labelledby="us3"><h2 id="us3"><span class="visit-n">3</span>Rôles</h2>
  <label>Rôle principal <span class="req" aria-hidden="true">*</span> <small>(détermine l’espace d’accueil)</small><select name="role_id" required><?php foreach($roles as $x): ?><option value="<?=e($x['id'])?>"><?=e($x['name'])?></option><?php endforeach ?></select></label>
  <?php if($multi && $extraPool): ?><fieldset class="us-extra"><legend>Rôles additionnels <small>(facultatif : leurs droits s’ajoutent à ceux du rôle principal)</small></legend>
  <div class="us-checks"><?php foreach($extraPool as $x): ?><label class="check"><input type="checkbox" name="extra_roles[]" value="<?=e($x['id'])?>"> <?=e($x['name'])?></label><?php endforeach ?></div></fieldset>
  <?php elseif(!$multi): ?><p class="notice">Rôles additionnels indisponibles : la base de données doit d’abord être mise à jour (migration 024).</p><?php endif ?>
 </section>

 <div class="visit-actions"><a class="btn ghost dark" href="?r=users">Annuler</a><button class="navy">Créer l’utilisateur</button></div>
</form>

<section class="card visit-side" aria-labelledby="usq"><h2 id="usq">Bon à savoir</h2>
 <ul class="us-tips"><li>Le compte peut se connecter immédiatement avec l’e-mail et le mot de passe initial.</li>
 <li>Un rôle coché à la fois comme principal et additionnel n’est compté qu’une fois.</li>
 <li>Le rôle Super Administrateur ne peut être que principal.</li>
 <li>Chaque création et chaque rôle attribué sont tracés dans le journal.</li></ul>
 <?php if(can('roles.manage')): ?><a class="btn ghost dark wide-btn" href="?r=roles">Voir les rôles et leurs permissions</a><?php endif ?>
</section>
</div>
<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
