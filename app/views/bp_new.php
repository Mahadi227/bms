<?php /* Page dédiée « Nouveau bon de production » (r=bp_new) : demande de travaux saisie avec le client, enregistrée par l'action « create » du module requests.
   $v : saisie conservée une fois après un refus ; $cust : client choisi depuis son dossier. */
$val=fn($k)=>e($v[$k]??'');
/* Durée du délai (24 h, 48 h, puis 3 jours, 4 jours…) pour une date déjà saisie ; recalculée dans le navigateur par bp_due.js. */
/* Délai par défaut : 24 h (demain) tant qu'aucune date n'a été saisie ; une date conservée après un refus est reprise telle quelle. */
$due=($v['due_date']??'')!==''?(string)$v['due_date']:date('Y-m-d',strtotime('+1 day'));
$dueTxt=''; if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$due) && ($dd=(int)round((strtotime($due)-strtotime(date('Y-m-d')))/86400))>=0) $dueTxt=$dd===0?'Le jour même':($dd===1?'24 h':($dd===2?'48 h':"$dd jours")); ?>
<p class="back-link"><a href="?r=requests">← Demandes et opportunités</a></p>
<div class="page-head"><div><h1>Nouveau bon de production</h1></div></div>

<form method="post" action="?r=bp_new" class="card wide paper-form bp-new" id="new" data-wizard<?=array_filter($v)?' data-wz-filled':''?>><?=field()?><input type="hidden" name="action" value="create"><input type="hidden" name="back" value="bp_new"><input type="hidden" name="channel" value="accueil">
<div class="paper-form-head"><div><p class="paper-title">Bon de production</p><small>Demande de travaux saisie avec le client · le numéro BP est attribué par la production à la validation</small></div><span class="badge">Nouvelle demande</span></div>
<?php /* Saisie pas à pas (bp_wizard.js) : 1 Client – Numéro, 2 Travaux, 3 Tâches à exécuter (format ou mesure et nombre de chaque tâche : rubriques 3 et 4 du papier),
   4 Délai de livraison (seul champ : objet repris des tâches, atelier défini par la production).
   Sans JavaScript, ou en aperçu / impression : le bon complet, au format papier. Les étapes suivent la numérotation du papier. */
$wz=[1=>'Client – Numéro',2=>'Travaux',3=>'Tâches à exécuter',4=>'Délai de livraison']; ?>
<nav class="bp-steps" aria-label="Étapes du bon de production" data-wz-nav hidden><ol>
<?php foreach($wz as $n=>$l): ?><li><button type="button" data-goto="<?=$n?>"><span class="bp-step-no" aria-hidden="true"><?=$n?></span><span class="bp-step-txt"><b><?=e($l)?></b><small data-sum="<?=$n?>"></small></span></button></li>
<?php endforeach ?></ol><p class="bp-step-count" data-wz-count aria-live="polite"></p></nav>
<div class="paper-grid2" data-step="4"><div class="paper-box paper-state bp-paper-only"><span class="chk on">en cours</span><span class="chk">terminé</span><small>Suivi tenu par la production</small></div>
<table class="paper-kv"><tr class="bp-paper-only"><th>Machiniste en charge de la production</th><td><small>Affecté par le responsable de production</small></td></tr>
<tr class="bp-paper-only"><th>Date de soumission du dossier</th><td><b><?=e(date('d/m/Y'))?></b></td></tr>
<tr><th><label for="bp-due">Délai de livraison</label> <span class="bp-delay" data-due-out aria-live="polite"<?=$dueTxt===''?' hidden':''?>><?=e($dueTxt)?></span></th><td><input type="date" id="bp-due" name="due_date" min="<?=e(date('Y-m-d'))?>" value="<?=e($due)?>"></td></tr></table></div>
<fieldset class="fiche" data-step="1"><legend><span class="fiche-no">1</span> Client – Numéro</legend>
<?php if($cust): ?><input type="hidden" name="customer_id" value="<?=e($cust['id'])?>"><p class="fiche-static"><b><?=e($cust['name'])?></b><?=$cust['phone']?' · '.e($cust['phone']):''?> · <a href="?r=bp_new">Changer</a></p>
<?php else: $sug=can('crm.view')||can('crm.create');   /* suggestions de clients : mêmes droits que la recherche du tableau de bord (r=customer_suggest) */ ?>
<div class="bp-cl"<?=$sug?' data-cl-suggest':''?>><input type="hidden" name="person_id" value="" data-person-id><input type="hidden" name="customer_id" value="" data-person-customer>
<div data-cl-form><div class="row"><label class="bp-cl-search">Téléphone<input name="phone"<?=has_persons()?' data-phone-lookup="request" data-autofill':''?><?=$sug?' data-cl-input role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="bp-cl-list" aria-describedby="bp-cl-hint" autocomplete="off" spellcheck="false" placeholder="Numéro, nom ou société"':' inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00"'?> value="<?=$val('phone')?>"<?=($v['phone']??'')===''?' autofocus':''?>><?php if($sug): ?><span id="bp-cl-list" class="suggest" role="listbox" aria-label="Clients correspondants" hidden></span><?php endif ?></label><label class="grow">Nom du client<input name="customer" required maxlength="120" data-person-name placeholder="Prénom et nom" value="<?=$val('customer')?>"></label></div>
<p class="bp-hint" id="bp-cl-hint"><small><?=$sug?'Tapez au moins 5 caractères, puis choisissez le client. ↑ ↓ pour parcourir, Entrée pour choisir.':'Client connu : nom repris depuis le numéro'?></small></p></div>
<?php if($sug): ?><p class="fiche-static bp-cl-picked" data-cl-picked hidden><b data-cl-name></b> <span data-cl-meta></span> · <button type="button" class="link" data-cl-change>Changer</button></p><p class="sr-only" role="status" aria-live="polite" data-cl-status></p><?php endif ?></div><?php endif ?></fieldset>
<?php $fv=$v; $infoName='details'; $steps=true; require __DIR__.'/_prod_fiche_form.php'; ?>
<p class="bp-wz-err" data-wz-err role="alert" hidden></p>
<div class="paper-actions"><a class="btn ghost dark" href="?r=requests">Annuler</a><button type="button" class="ghost dark" data-wz-prev hidden>← Précédent</button><button type="button" class="ghost dark" data-wz-edit hidden>← Modifier</button><button type="button" class="ghost dark" data-wz-print hidden>Imprimer</button><button type="button" class="ghost dark" data-wz-preview hidden>Aperçu du bon</button><button type="button" class="navy" data-wz-next hidden>Suivant →</button><button class="navy" data-wz-save>Enregistrer le bon de production</button></div></form>
<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
<?php if(!$cust && (can('crm.view')||can('crm.create'))): ?><script src="<?=e(asset('bp_client.js'))?>" defer></script><?php endif ?>
<script src="<?=e(asset('bp_due.js'))?>" defer></script>
<script src="<?=e(asset('bp_tasks.js'))?>" defer></script>
<script src="<?=e(asset('bp_wizard.js'))?>" defer></script>
