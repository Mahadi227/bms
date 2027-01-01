<?php $canCancel=can('pos.cancel');
/* Raison pour laquelle l'opération ne s'annule pas ici (mêmes règles que payments_cancel) ; null : le formulaire est proposé */
$noCancel=function(array $x,bool $sale): ?string {
  if((int)$x['user_id']===uid() && !is_super()) return 'Votre opération : annulation par une autre personne';
  if($sale?(($x['sstatus']!==null && $x['sstatus']!=='Ouverte') || (int)$x['pclosed']):$x['sstatus']!=='Ouverte') return 'Caisse clôturée : passer par un remboursement';
  if((int)$x['rfe']) return 'Remboursement engagé';
  return null; }; ?>
<h1>Historique des transactions</h1>
<p><small><?=$sup?'Toutes les caisses de votre périmètre.':'Vos opérations uniquement.'?> Les opérations validées ne sont jamais supprimées : une annulation est tracée (motif, auteur, date) et doit être faite par une autre personne que l’auteur, tant que la caisse est ouverte.</small></p>
<p><a href="?r=transactions&amp;tab=payments"<?=$tab==='payments'?' class="badge"':''?>>Encaissements</a> · <a href="?r=transactions&amp;tab=sales"<?=$tab==='sales'?' class="badge"':''?>>Ventes comptoir</a></p>
<form method="get" class="row filters"><input type="hidden" name="r" value="transactions"><input type="hidden" name="tab" value="<?=e($tab)?>"><label>Du<input type="date" name="from" value="<?=e($P['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($P['to'])?>"></label>
<label>Statut<select name="status"><option value="">Tous</option><?php foreach($tab==='sales'?['Validée','Annulée']:['Validé','Annulé'] as $x): ?><option<?=get('status')===$x?' selected':''?>><?=$x?></option><?php endforeach ?></select></label>
<?php if($tab==='payments'): ?><label>Mode<select name="method"><option value="">Tous</option><?php foreach(pay_methods() as $m): ?><option<?=get('method')===$m?' selected':''?>><?=e($m)?></option><?php endforeach ?></select></label><?php endif ?>
<label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><div class="scroll"><table>
<?php if($tab==='payments'): ?><tr><th>Reçu<th>Date<th>Caissier<th>Objet<th>Mode<th>Montant<th>Statut<th></tr>
<?php foreach($rows as $x): ?><tr><td><a href="?r=receipt&amp;id=<?=e($x['id'])?>"><?=e($x['receipt_no'])?></a><td><?=e($x['created_at'])?><td><?=e($x['cashier'])?>
<td><?=$x['quote_id']?'Dossier '.e($x['qnum']):'Vente #'.e($x['sale_id'])?><?=$x['inv']?' · <a href="?r=invoice&amp;id='.e($x['inv']).'">facture</a>':''?><td><?=e($x['method'])?><?=$x['reference']?'<br><small>réf. '.e($x['reference']).'</small>':''?><td><?=fcfa($x['amount'])?>
<td><?=$x['status']==='Validé'?'Validé':'<span class="badge off">Annulé</span><br><small>'.e($x['cancel_reason']).'</small>'?>
<td><?php if($canCancel && $x['status']==='Validé' && $x['quote_id'] && ($nc=$noCancel($x,false))): ?><small class="muted"><?=e($nc)?></small><?php elseif($canCancel && $x['status']==='Validé' && $x['quote_id']): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="type" value="payment"><input type="hidden" name="id" value="<?=e($x['id'])?>"><input name="reason" placeholder="Motif d’annulation" required maxlength="255"><button class="danger">Annuler</button></form><?php endif ?></tr><?php endforeach ?>
<?php else: ?><tr><th>Vente<th>Date<th>Caissier<th>Client<th>Articles<th>Total<th>Payé<th>Statut<th></tr>
<?php foreach($rows as $x): ?><tr><td>#<?=e($x['id'])?><?=$x['inv']?' · <a href="?r=invoice&amp;id='.e($x['inv']).'">facture</a>':''?><td><?=e($x['created_at'])?><td><?=e($x['cashier'])?><td><?=e($x['customer']??'Comptoir')?><td><small><?=e($x['items'])?></small><td><?=fcfa($x['total'])?><td><?=fcfa($x['paid'])?><br><small><?=e(pay_status((int)$x['total'],(int)$x['paid']))?></small>
<td><?=$x['status']==='Validée'?'Validée':'<span class="badge off">Annulée</span><br><small>'.e($x['cancel_reason']).'</small>'?>
<td><?php if($canCancel && $x['status']==='Validée' && ($nc=$noCancel($x,true))): ?><small class="muted"><?=e($nc)?></small><?php elseif($canCancel && $x['status']==='Validée'): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="type" value="sale"><input type="hidden" name="id" value="<?=e($x['id'])?>"><input name="reason" placeholder="Motif d’annulation" required maxlength="255"><button class="danger">Annuler la vente</button></form><?php endif ?>
<?php if(can('invoices.create') && $x['status']==='Validée' && !$x['inv']): ?><form method="post" action="?r=invoice" class="inline"><?=field()?><input type="hidden" name="kind" value="sale"><input type="hidden" name="id" value="<?=e($x['id'])?>"><button class="ghost dark">Facturer</button></form><?php endif ?></tr><?php endforeach ?>
<?php endif ?>
<?php if(!$rows): ?><tr><td colspan="9">Aucune opération sur la période.</tr><?php endif ?></table></div></section>
