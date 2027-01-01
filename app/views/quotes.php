<h1>Devis et commandes</h1>
<?php if(can('quotes.manage')): ?><p class="row"><a class="btn" href="?r=quote_new">Nouveau devis</a><?php if(can('quotes.approve')): ?> <a href="?r=quotes&amp;todo=approve">À approuver</a><?php endif ?><?php if($amounts): ?> <a href="?r=quotes&amp;todo=due">Montants dus</a><?php endif ?></p><?php endif ?>
<form method="get" class="row filters"><input type="hidden" name="r" value="quotes"><label class="grow">Recherche<input name="s" value="<?=e(get('s'))?>" placeholder="N°, client ou téléphone"></label>
<label>Statut<select name="status"><option value="">Tous</option><?php foreach([...QUOTE_STATUSES,Q_REFUSED] as $s): ?><option<?=get('status')===$s?' selected':''?>><?=e($s)?></option><?php endforeach ?></select></label>
<?php if($agents): ?><label>Commercial<select name="agent"><option value="">Tous</option><?php foreach($agents as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('agent')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
<label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table><tr><th>N°<th>Date<th>Client<th>Commercial<th>Statut commercial<?php if($amounts): ?><th>Statut financier<th>Montant<th>Reste dû<?php endif ?></tr>
<?php foreach($list as $d): ?><tr><td><a href="?r=quote&amp;id=<?=e($d['id'])?>"><?=e(qnum($d))?></a><td><?=e(substr($d['created_at'],0,10))?><td><?=e($d['customer'])?><td><?=e($d['agent'])?><td><?=e($d['status'])?>
<?php if($amounts): ?><td><?=e(fin_status($d))?><td><?=fcfa($d['total'])?><td><?=in_array($d['status'],q_accepted(),true)?fcfa(max(0,$d['total']-$d['paid'])):'—'?><?php endif ?></tr><?php endforeach ?>
<?php if(!$list): ?><tr><td colspan="8">Aucun devis.</tr><?php endif ?></table></div></section>
