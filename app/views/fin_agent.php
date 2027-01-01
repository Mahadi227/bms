<?php /* Espace Agent financier (022) : ses demandes de sortie de caisse et leur suivi, bons et encaissements de l'agence (lecture seule), historique personnel, impression. */
$CL=['Brouillon'=>'Brouillon','Demandée'=>'En attente de validation','Approuvée'=>'Autorisée · à payer','Refusée'=>'Refusée','Décaissée'=>'Payée','Clôturée'=>'Payée · archivée','Expirée'=>'Expirée'];
$cnt=fn(string ...$s)=>array_sum(array_map(fn($x)=>(int)($mine[$x]['n']??0),$s));
$tabs=['demandes'=>'Mes demandes','bons'=>'Bons de sortie de l’agence','encaissements'=>'Encaissements de l’agence','historique'=>'Mon historique financier'];
$badge=fn($s)=>'<span class="badge'.(in_array($s,['Refusée','Expirée'],true)?' off':(in_array($s,['Décaissée','Clôturée'],true)?' ok':'')).'">'.e($CL[$s]??$s).'</span>'; ?>
<h1><?=e($title)?></h1>
<nav class="subnav no-print" aria-label="Espace agent financier"><?php foreach($tabs as $k=>$l): ?><a href="?r=fin_agent&amp;tab=<?=e($k)?>"<?=$tab===$k?' aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?></nav>
<p class="hint">Vous enregistrez les dépenses sous forme de demandes de sortie de caisse, avec leurs justificatifs et les informations de paiement. Un responsable habilité les valide, un caissier les paie en caisse ouverte. Une opération validée ne se modifie pas et rien n’est supprimé ; un justificatif peut toujours être ajouté.</p>
<div class="row"><div class="card kpi<?=$cnt('Brouillon')?' warn':''?>"><span>Brouillons à soumettre</span><b><a href="?r=fin_agent&amp;status=Brouillon"><?=e($cnt('Brouillon'))?></a></b></div>
<div class="card kpi"><span>En attente de validation</span><b><a href="?r=fin_agent&amp;status=Demandée"><?=e($cnt('Demandée'))?></a></b></div>
<div class="card kpi"><span>Autorisées, à payer</span><b><a href="?r=fin_agent&amp;status=Approuvée"><?=e($cnt('Approuvée'))?></a></b></div>
<div class="card kpi<?=$cnt('Refusée')?' warn':''?>"><span>Refusées</span><b><a href="?r=fin_agent&amp;status=Refusée"><?=e($cnt('Refusée'))?></a></b></div>
<div class="card kpi"><span>Payées</span><b><a href="?r=fin_agent&amp;status=Décaissée"><?=e($cnt('Décaissée','Clôturée'))?></a></b></div></div>
<p class="no-print"><?php if($canCreate): ?><a class="btn navy" href="?r=cash_vouchers&amp;new=1#new">Nouvelle dépense (demande de sortie de caisse)</a> <?php endif ?><button class="ghost dark" data-print>Imprimer cette liste</button></p>
<?php if($tab!=='demandes'): ?><form method="get" class="row filters no-print"><input type="hidden" name="r" value="fin_agent"><input type="hidden" name="tab" value="<?=e($tab)?>">
<label>Du<input type="date" name="from" value="<?=e($P['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($P['to'])?>"></label><label><button class="navy">Afficher</button></label></form><?php endif ?>
<section class="card wide"><h2><?=e($tabs[$tab])?><?=$tab!=='demandes'?' du '.e($P['from']).' au '.e($P['to']):($status?' · '.e($CL[$status]??$status):'')?></h2><div class="scroll"><table>
<?php if($tab==='demandes'): ?><tr><th>Demande<th>Date<th>Bénéficiaire<th>Nature<th class="num">Demandé<th class="num">Autorisé<th class="num">Payé<th>Paiement<th>Justif.<th>Statut<th>Bon</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=cash_exit&amp;id=<?=e($x['id'])?>">#<?=e($x['id'])?></a><td><?=e(substr($x['created_at'],0,16))?><td><?=e($x['beneficiary']??'—')?><td><?=e($x['category']??'—')?>
<td class="num"><?=fcfa($x['amount'])?><td class="num"><?=$x['amount_authorized']!==null?fcfa($x['amount_authorized']):'—'?><td class="num"><?=$x['amount_disbursed']!==null?fcfa($x['amount_disbursed']):'—'?>
<td><?=e($x['payment_method']??$x['planned_method']??'—')?><?=$x['payment_reference']?' <small>'.e($x['payment_reference']).'</small>':''?><td class="num"><?=e($x['files'])?><td><?=$badge($x['status'])?><?=$x['status']==='Refusée'&&$x['decision_note']?'<br><small>'.e($x['decision_note']).'</small>':''?>
<td><?=$x['number']?'<a href="?r=cash_voucher&amp;id='.e($x['id']).'">'.e($x['number']).'</a>':'—'?></tr><?php endforeach ?>
<?php elseif($tab==='bons'): ?><tr><th>Bon<th>Payé le<th>Bénéficiaire<th>Nature<th class="num">Montant<th>Paiement<th>Demandeur<th>Payé par<th>Justif.<th>Statut</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=cash_voucher&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a><td><?=e(substr($x['disbursed_at'],0,16))?><td><?=e($x['beneficiary']??'—')?><td><?=e($x['category']??'—')?>
<td class="num"><?=fcfa($x['amount_disbursed']??$x['amount'])?><td><?=e($x['payment_method']??'')?><?=$x['payment_reference']?' <small>'.e($x['payment_reference']).'</small>':''?><td><?=e($x['requester'])?><td><?=e($x['disburser']??'—')?><td class="num"><a href="?r=cash_exit&amp;id=<?=e($x['id'])?>"><?=e($x['files'])?></a><td><?=$badge($x['status'])?></tr><?php endforeach ?>
<tr><th colspan="4">Total<th class="num"><?=fcfa(array_sum(array_map(fn($x)=>(int)($x['amount_disbursed']??$x['amount']),$rows)))?><th colspan="5"></tr>
<?php elseif($tab==='encaissements'): ?><tr><th>Reçu<th>Date<th>Document<th>Mode<th>Référence<th class="num">Montant<th>Caissier<th>Statut</tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=receipt&amp;id=<?=e($x['id'])?>"><?=e($x['receipt_no'])?></a><td><?=e(substr($x['created_at'],0,16))?><td><?=e($x['doc'])?><td><?=e($x['method'])?><td><?=e($x['reference']??'')?>
<td class="num"><?=fcfa($x['amount'])?><td><?=e($x['cashier'])?><td><span class="badge<?=$x['status']==='Validé'?' ok':' off'?>"><?=e($x['status'])?></span></tr><?php endforeach ?>
<tr><th colspan="5">Total validé<th class="num"><?=fcfa(array_sum(array_map(fn($x)=>$x['status']==='Validé'?(int)$x['amount']:0,$rows)))?><th colspan="2"></tr>
<?php else: ?><tr><th>Date<th>Action<th>Détail</tr>
<?php foreach($rows as $x): ?><tr><td><?=e($x['created_at'])?><td><?=e($x['action'])?><td><?=e($x['details'])?></tr><?php endforeach ?><?php endif ?>
<?php if(!$rows): ?><tr><td colspan="11">Aucune opération.</tr><?php endif ?></table></div></section>
<script src="<?=e(asset('print.js'))?>" defer></script>
