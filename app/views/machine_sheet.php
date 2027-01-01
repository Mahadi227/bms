<section class="card wide doc voucher">
<div class="voucher-head"><img src="assets/logo.png" alt="" class="voucher-logo"><div class="grow"><h1><?=e($company)?></h1><p><small><?=e(setting('company.address'))?><br><?=e(setting('company.phone'))?></small></p></div>
<div class="voucher-ref"><h2>FICHE DE <?=$ev['kind']==='panne'?'PANNE':'MAINTENANCE'?></h2><p>N° <b><?=e($ev['number'])?></b><br>Date : <?=e(substr($ev['created_at'],0,10))?><br><small><?=e($m['agency'])?></small></p></div></div>
<table class="voucher-table"><tr><th>Machine<th>Catégorie<th>Marque / modèle<th>N° de série<th>Compteur</tr>
<tr><td><b><?=e($m['code'])?></b> – <?=e($m['name'])?><td><?=e($m['category']??'—')?><td><?=e(trim(($m['brand']??'').' '.($m['model']??''))?:'—')?><td><?=e($m['serial_no']??'—')?><td><?=e($m['counter'])?> <?=e($m['counter_unit']??'')?></tr></table>
<p>Type : <b><?=e(MEVENT_KINDS[$ev['kind']]??$ev['kind'])?></b> · Intervenant : <b><?=e($ev['provider']??'—')?></b> · Statut : <b><?=e($ev['status'])?></b> · Coût : <b><?=fcfa($ev['cost'])?></b></p>
<h2>Description et compte rendu</h2><p class="pre"><?=e($ev['description'])?></p>
<div class="voucher-signs">
<div><b>Déclarant</b><small><?=e($ev['author'])?></small><p class="sign"></p></div>
<div><b>Intervenant</b><small><?=e($ev['provider']??'')?>&nbsp;</small><p class="sign"></p></div>
<div><b>Responsable de production</b><small><?=e($ev['closer']??'')?>&nbsp;</small><p class="sign"></p></div>
<div><b>Remise en service</b><small><?=e($ev['closed_at']??'—')?></small><p class="sign"></p></div></div>
<p><small>Traçabilité BMS : ouverte par <?=e($ev['author'])?> le <?=e($ev['created_at'])?><?=$ev['closed_at']?' · clôturée par '.e($ev['closer']).' le '.e($ev['closed_at']):' · intervention en cours'?>. Validation électronique interne, ne constitue pas une signature électronique qualifiée.</small></p></section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=machine&amp;id=<?=e($m['id'])?>">Retour à la machine</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
