<section class="card ticket"><h1><?=e($company)?></h1><p><small><?=e($v['agency'])?> · <?=e($v['created_at'])?></small></p>
<p>Votre numéro de passage</p><p class="num"><?=e($v['ticket_no'])?></p>
<p><b><?=e($v['visitor_name'])?></b><br>Motif : <?=e($v['purpose'])?><?php if($v['activity']): ?><br>Service : <?=e($v['activity'])?><?php endif ?><br>Département : <b><?=e($v['dept']??'Accueil')?></b></p>
<p><?=$v['status']==='En attente'?e($ahead).' personne(s) avant vous.':'Statut : '.e($v['status'])?></p>
<?php if($v['request_id']): ?><p><small>Demande n° <?=e($v['request_id'])?> : conservez ce ticket pour le suivi.</small></p><?php endif ?></section>
<p class="no-print"><button class="navy" data-print>Imprimer le ticket</button> <a href="?r=reception">Retour à l’accueil</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
