<?php /* Gestion de caisse : « Ma caisse » (ouverture, suivi, demandes de sortie / apport, clôture, approbations, sessions) et fiche d'une session
   (journal et rapport de clôture). Même présentation que les autres écrans de la caisse (cl-head, cf-kpis, cf-layout, cf-sec, cl-card). Remboursements à verser,
   annulations et remboursements de la caisse (phase F), supervision (caisses ouvertes en direct, clôtures du jour).
   Les formulaires (open, close, movement, decide, disburse) et leurs champs sont ceux du module pos : seule la présentation change. */
$mlab=['depense'=>'Sortie (dépense)','apport'=>'Apport'];
$MB=['Demandée'=>' warn','Approuvée'=>' ok','Refusée'=>' off','Expirée'=>' off','Décaissée'=>' ok','Clôturée'=>' ok'];
$mBadge=fn(string $st)=>'<span class="badge'.($MB[$st]??'').'">'.e($st).'</span>';
$dt=function(?string $d,bool $time=true){ if(!$d) return '—'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui'.($time?' '.date('H:i',$t):''):date($time?'d/m/Y H:i':'d/m/Y',$t); };
$when=fn(?string $d)=>str_starts_with($dt($d),'Aujourd')?'aujourd’hui à '.date('H:i',strtotime($d)):'le '.$dt($d);   // « ouverte aujourd'hui à 08:12 » / « le 30/12/2026 08:12 »
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>'; $go=$ic('<path d="m9 6 6 6-6 6"/>');
$diffB=fn(array $x)=>$x['closed_at']===null?'—':((int)$x['difference']!==0?'<span class="badge off">'.fcfa($x['difference']).'</span>':'<span class="badge ok">0 FCFA</span>');
if($s): /* ---------- Fiche d'une session : journal et rapport de clôture ---------- */
 $open=!$s['closed_at']; $exp=(int)($s['expected_cash']??$T['expected']); ?>
<p class="back-link no-print"><a href="?r=register">← Gestion de caisse</a></p>

<section class="card wide cf-hero" aria-labelledby="rg-title">
 <div class="cf-id"><span class="cf-av" aria-hidden="true">#<?=e($s['id'])?></span>
  <div class="cf-idt"><h1 id="rg-title">Caisse #<?=e($s['id'])?> – <?=e($s['cashier'])?> <span class="badge<?=$open?' warn':' ok'?>"><?=$open?'Ouverte':'Clôturée'?></span></h1>
   <p class="cf-meta"><span>Agence <?=e($s['agency'])?></span><span>Ouverte <?=e($when($s['opened_at']))?></span><?php if(!$open): ?><span>Clôturée <?=e($when($s['closed_at']))?></span><?php endif ?></p></div></div>
 <div class="cf-actions no-print"><a class="btn navy" href="?r=register&amp;id=<?=e($s['id'])?>&amp;format=pdf">Rapport de clôture (PDF)</a><button type="button" class="ghost dark" data-print>Imprimer</button></div>
</section>

<div class="cf-kpis">
 <div class="cf-kpi"><span>Fond de caisse</span><b class="sm"><?=fcfa($s['opening_float'])?></b></div>
 <div class="cf-kpi"><span>Total encaissé</span><b class="sm"><?=fcfa($T['total'])?></b><small><?=e($T['sales'])?> vente<?=$T['sales']>1?'s':''?> · <?=e($T['cancelled'])?> annulation<?=$T['cancelled']>1?'s':''?></small></div>
 <div class="cf-kpi"><span>Espèces attendues</span><b class="sm"><?=fcfa($exp)?></b><small>Apports <?=fcfa($T['apports'])?> · sorties <?=fcfa($T['depenses'])?><?=$T['refunds']?' · remboursements '.fcfa($T['refunds']):''?></small></div>
 <?php if(!$open): ?><div class="cf-kpi<?=$s['difference']?' warn':''?>"><span>Compté / écart</span><b class="sm"><?=fcfa($s['counted_cash'])?></b><small>Écart : <?=fcfa($s['difference'])?><?=$s['difference_note']?' – '.e($s['difference_note']):''?></small></div>
 <?php else: ?><div class="cf-kpi"><span>Compté / écart</span><b class="sm cx-none">À la clôture</b></div><?php endif ?>
</div>

<div class="rg-two">
<section class="card cf-sec" aria-labelledby="rg-m"><h2 id="rg-m">Par moyen de paiement</h2>
 <?php if(!$T['methods']): ?><p class="cf-none">Aucun encaissement sur cette caisse.</p><?php else: ?><dl class="cf-dl">
 <?php foreach($T['methods'] as $m=>$x): ?><div><dt><?=e($m)?> <small>(<?=e($x['n'])?>)</small></dt><dd><?=fcfa($x['t'])?></dd></div><?php endforeach ?></dl><?php endif ?>
</section>
<section class="card cf-sec" aria-labelledby="rg-c"><h2 id="rg-c">Résumé de clôture</h2><dl class="cf-dl">
 <div><dt>Fond de caisse</dt><dd><?=fcfa($s['opening_float'])?></dd></div>
 <div><dt>Espèces encaissées</dt><dd><?=fcfa($T['cash_in'])?></dd></div>
 <div><dt>Apports approuvés</dt><dd><?=fcfa($T['apports'])?></dd></div>
 <div><dt>Sorties décaissées</dt><dd><?=$T['depenses']?'−':''?><?=fcfa($T['depenses'])?></dd></div>
 <?php if($T['refunds']): ?><div><dt>Remboursements en espèces</dt><dd>−<?=fcfa($T['refunds'])?></dd></div><?php endif ?>
 <div><dt>Espèces attendues</dt><dd><?=fcfa($exp)?></dd></div>
 <div><dt>Espèces comptées</dt><dd><?=$open?'—':fcfa($s['counted_cash'])?></dd></div>
 <div><dt>Écart</dt><dd><?=$open?'—':fcfa($s['difference'])?></dd></div>
</dl></section>
</div>

<section class="card wide cl-card dp-c" aria-labelledby="rg-j"><div class="rg-cardhead"><h2 id="rg-j">Journal de caisse</h2><span class="badge"><?=e(count($journal))?></span></div>
 <div class="scroll"><table class="cl-table dp-stack rg-t rg-journal"><thead><tr><th>Heure</th><th>Type</th><th>Détail</th><th class="num">Montant</th><th>Statut</th></tr></thead><tbody>
 <?php foreach($journal as [$at,$type,$detail,$amt,$st]): ?><tr><td class="rg-at"><?=e($dt($at))?></td><td><b><?=e($type)?></b></td><td class="rg-det"><?=e($detail)?></td><td class="num<?=$amt<0?' rg-neg':''?>"><?=fcfa($amt)?></td>
  <td><?=$st!==''?'<span class="badge'.(in_array($st,['Annulé','Annulée','Refusée','Expirée'],true)?' off':(in_array($st,['Validé','Validée','Décaissée','Clôturée','Approuvée','Remboursé'],true)?' ok':'')).'">'.e($st).'</span>':''?></td></tr><?php endforeach ?>
 </tbody></table></div>
</section>
<script src="<?=e(asset('print.js'))?>" defer></script><script src="<?=e(asset('stack.js'))?>" defer></script>
<?php else: /* ---------- Ma caisse, puis supervision des caisses ---------- */
 $till=can('cash.session')||can('payments.collect_limited');
 $rcOk=can('pos.use')||can('payments.view')||can('payments.record')||can('payments.collect_limited')||can('cash.supervise')||can('finance.view');   // droits de la route receipt (et du registre, sans pos.use)
 $rfSee=can('refund.approve')||can('refund.disburse')||can('finance.view');   // droits de la fiche refund (sinon : ses propres demandes)
 $nOps=$T?array_sum(array_map(fn($x)=>(int)$x['n'],$T['methods'])):0; $nOpen=$superv?count($superv['open']):count(array_filter($all,fn($x)=>$x['closed_at']===null));
 $rfPaid=$sessOps?array_sum(array_map(fn($x)=>(int)$x['amount'],$sessOps['refunds'])):0;
 $ops=[]; if($sessOps){ foreach($sessOps['cancelled'] as $x) $ops[]=[$x['cancelled_at'],'c',$x]; foreach($sessOps['refunds'] as $x) $ops[]=[$x['disbursed_at'],'r',$x]; usort($ops,fn($a,$b)=>strcmp((string)$b[0],(string)$a[0])); } ?>
<div class="page-head cl-head"><div><h1>Gestion de caisse</h1>
 <p class="cl-sub"><?php if($sess): ?>Caisse #<?=e($sess['id'])?> ouverte <?=e($when($sess['opened_at']))?> · fond de caisse <?=fcfa($sess['opening_float'])?><?php elseif($till): ?>Aucune caisse ouverte<?php else: ?>Supervision des caisses<?php endif ?></p></div>
 <?php if($sess): ?><div class="cl-actions"><a class="btn ghost dark" href="?r=register&amp;id=<?=e($sess['id'])?>">Journal de caisse</a>
  <?php if(can('pos.use')): ?><a class="btn ghost dark" href="?r=pos">Vente comptoir</a><?php endif ?>
  <?php if(has_receipts() && can_collect()): ?><a class="btn" href="?r=receipt_new">+ Nouvel encaissement</a><?php elseif(can_collect()): ?><a class="btn" href="?r=dues">Soldes à encaisser</a><?php endif ?></div><?php endif ?>
</div>

<?php if($till && !$sess): ?>
<section class="card cf-sec rg-open" aria-labelledby="rg-o"><h2 id="rg-o">Ouvrir ma caisse</h2>
 <p class="cf-note">Comptez les espèces présentes dans le tiroir et saisissez-les comme fond de caisse : elles servent de base aux espèces attendues à la clôture.</p>
 <form method="post" class="cf-form"><?=field()?><input type="hidden" name="action" value="open"><label>Fond de caisse (FCFA)<input name="float" inputmode="numeric" required value="0"></label><button class="navy">Ouvrir ma caisse</button></form>
</section>
<?php elseif($till): ?>
<div class="cf-kpis">
 <a class="cf-kpi" href="?r=register&amp;id=<?=e($sess['id'])?>"><span>Encaissé</span><b class="sm"><?=fcfa($T['total'])?></b><small><?=e($nOps)?> encaissement<?=$nOps>1?'s':''?><?=$T['cancelled']?' · '.e($T['cancelled']).' annulé'.($T['cancelled']>1?'s':''):''?></small></a>
 <div class="cf-kpi"><span>Espèces attendues</span><b class="sm"><?=fcfa($T['expected'])?></b><small><?=e(implode(' ',array_filter(['Fond '.fcfa($sess['opening_float']),$T['cash_in']?'+ espèces '.fcfa($T['cash_in']):'',$T['apports']?'+ apports '.fcfa($T['apports']):'',$T['depenses']?'− sorties '.fcfa($T['depenses']):'',$T['refunds']?'− remboursements '.fcfa($T['refunds']):''])))?></small></div>
 <div class="cf-kpi"><span>Sorties décaissées</span><b class="sm"><?=fcfa($T['depenses'])?></b><small>Apports approuvés : <?=fcfa($T['apports'])?></small></div>
 <?php if(has_refunds() && ($rfOn || $sessOps['refunds'] || $toPay)): ?><div class="cf-kpi<?=$toPay?' warn':''?>"><span>Remboursements</span><b class="sm"><?=fcfa($rfPaid)?></b><small><?=e(count($sessOps['refunds']))?> versé<?=count($sessOps['refunds'])>1?'s':''?><?=$T['refunds']?', dont '.fcfa($T['refunds']).' en espèces':''?><?=$toPay?' · '.e(count($toPay)).' à verser':''?></small></div><?php endif ?>
</div>

<?php if($toPay): ?><section class="card wide cl-card dp-c" aria-labelledby="rg-tp"><div class="rg-cardhead"><h2 id="rg-tp">Remboursements à verser</h2><span class="badge warn"><?=e(count($toPay))?></span></div>
 <p class="cf-note rg-pad">Demandes validées par un responsable, à verser au client depuis votre caisse. En espèces, le versement diminue les espèces attendues ; les autres moyens demandent la référence de la transaction. La pièce de remboursement (RB) s’imprime ensuite depuis sa fiche.</p>
 <div class="scroll"><table class="cl-table dp-stack rg-t rg-topay"><thead><tr><th>Demande</th><th>Encaissement</th><th>Motif</th><th class="num">Montant</th><th><span class="sr-only">Versement</span></th></tr></thead><tbody>
 <?php foreach($toPay as $x): $own=(int)$x['requested_by']===uid()||(int)$x['decided_by']===uid(); ?><tr><td class="rg-nw"><a href="?r=refund&amp;id=<?=e($x['id'])?>"><b>Demande #<?=e($x['id'])?></b></a><small>validée <?=e($dt($x['decided_at']))?></small></td>
  <td><?php if($x['rid'] && $rcOk && (!receipt_own_only() || (int)$x['puid']===uid())): ?><a href="?r=receipt&amp;rid=<?=e($x['rid'])?>"><?=e($x['rnum'])?></a><?php else: ?><?=e($x['rnum']??$x['receipt_no'])?><?php endif ?><small><?=e($x['receipt_no'])?> · <?=e($x['customer']??'Client comptoir')?></small></td>
  <td class="rg-det"><?=e($x['reason'])?><small><?=e($x['requester'])?> → validée par <?=e($x['decider']??'—')?></small></td><td class="num"><b><?=fcfa($x['amount'])?></b></td>
  <td class="rg-act"><?php if($own): ?><small class="muted">Demandée ou validée par vous : un autre caissier la verse</small><?php else: ?><form method="post" action="?r=refund" class="rg-pay"><?=field()?><input type="hidden" name="action" value="disburse"><input type="hidden" name="id" value="<?=e($x['id'])?>">
   <select name="method" aria-label="Moyen de remboursement de la demande #<?=e($x['id'])?>"><?php foreach($methods as $m): ?><option><?=e($m)?></option><?php endforeach ?></select>
   <input name="reference" maxlength="60" placeholder="Réf. (hors espèces)" aria-label="Référence de la transaction, demande #<?=e($x['id'])?>"><button class="navy">Verser</button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>

<div class="cf-layout">
<div class="cf-main">
<section class="card cf-sec" aria-labelledby="rg-pm"><h2 id="rg-pm">Encaissements par moyen</h2>
 <?php if(!$T['methods']): ?><p class="cf-none">Aucun encaissement pour l’instant.</p><?php else: ?>
 <div class="scroll"><table class="cl-table rg-t"><thead><tr><th>Moyen</th><th class="num">Opérations</th><th class="num">Montant</th></tr></thead><tbody>
 <?php foreach($T['methods'] as $m=>$x): ?><tr><td><b><?=e($m)?></b></td><td class="num"><?=e($x['n'])?></td><td class="num"><?=fcfa($x['t'])?></td></tr><?php endforeach ?></tbody>
 <tfoot><tr><th>Total</th><th class="num"><?=e($nOps)?></th><th class="num"><?=fcfa($T['total'])?></th></tr></tfoot></table></div><?php endif ?>
</section>

<?php if(can('cash.expense_request')): ?><section class="card cf-sec" aria-labelledby="rg-mv"><h2 id="rg-mv">Sorties et apports</h2>
 <p class="cf-note">Le mouvement n’est pris en compte qu’après approbation par une personne habilitée (jamais par vous-même)<?=cash_self_limit()&&has_cash_exit()?', sauf une sortie de moins de '.fcfa(cash_self_limit()).', que vous validez et décaissez vous-même depuis sa fiche':''?>. Une sortie approuvée est ensuite décaissée par vous : le bon de sortie de caisse (BSC) est alors numéroté et imprimable.</p>
 <?php if($movements): ?><p class="rg-more"><a href="#rg-mvl"><?=e(count($movements))?> mouvement<?=count($movements)>1?'s':''?> sur cette caisse ↓</a></p><?php endif ?>
 <details class="cf-edit rg-req"<?=$movements?'':' open'?>><summary>Demander une sortie ou un apport</summary>
 <form method="post" class="paper-form-inline" data-sum><?=field()?><input type="hidden" name="action" value="movement">
 <?php if(has_cash_lines()): ?><div class="scroll"><table class="lines"><tr><th class="num">N° d’ordre</th><th>Nature de l’opération</th><th class="num">Montant (FCFA)</th></tr>
 <?php for($i=1;$i<=3;$i++): ?><tr><td class="num"><?=$i?></td><td><input name="line_label[]" maxlength="255"<?=$i===1?' required':''?> aria-label="Nature de l’opération ligne <?=$i?>"></td><td class="num"><input name="line_amount[]" inputmode="numeric" data-sum-item<?=$i===1?' required':''?> aria-label="Montant ligne <?=$i?>"></td></tr><?php endfor ?>
 <tr class="total"><th></th><th>TOTAL SORTIE DE CAISSE</th><th class="num"><output data-sum-total>0</output> FCFA</th></tr></table></div>
 <?php else: ?><div class="cf-two"><label>Montant<input name="amount" inputmode="numeric" required></label><label>Nature de l’opération (motif)<input name="reason" required maxlength="255"></label></div><?php endif ?>
 <div class="rg-grid"><label>Type<select name="kind"><option value="depense">Sortie (dépense)</option><option value="apport">Apport</option></select></label>
 <label>Catégorie <small>(sortie)</small><select name="category"><?php foreach($cats as $c): ?><option><?=e($c)?></option><?php endforeach ?></select></label>
 <label>Bénéficiaire <small>(sortie)</small><input name="beneficiary" maxlength="120"></label>
 <label>Service demandeur<select name="department_id"><option value="">—</option><?php foreach($depts as $d): ?><option value="<?=e($d['id'])?>"><?=e($d['name'])?></option><?php endforeach ?></select></label>
 <label>Pièce justificative <small>(n° facture, reçu…)</small><input name="proof" maxlength="120"></label></div>
 <button class="navy">Envoyer la demande</button></form></details>
 <script src="<?=e(asset('forms.js'))?>" defer></script>
</section><?php endif ?>
<section class="card cf-sec" aria-labelledby="rg-sc"><h2 id="rg-sc">Raccourcis</h2><ul class="rg-links">
 <li><a href="?r=register&amp;id=<?=e($sess['id'])?>">Journal de cette caisse</a></li>
 <?php if(can_collect()): ?><li><a href="?r=dues">Soldes à encaisser</a></li><?php endif ?>
 <?php if(has_receipts() && (can('payments.view')||can('payments.record')||can('payments.collect_limited')||can('cash.supervise')||can('finance.view'))): ?><li><a href="?r=receipts">Reçus et encaissements</a></li><?php endif ?>
 <?php if(has_refunds() && (can('refund.request')||$rfSee)): ?><li><a href="?r=refunds">Remboursements</a></li><?php endif ?>
 <?php if(can('cash.expense_request')||can('cash.expense_approve')): ?><li><a href="?r=cash_vouchers">Bons de sortie de caisse</a></li><?php endif ?>
</ul></section>
</div>

<div class="cf-side">
<section class="card cf-sec" aria-labelledby="rg-cl"><h2 id="rg-cl">Clôturer ma caisse</h2>
 <p class="cf-note">Comptez les espèces du tiroir. Attendu : <b><?=fcfa($T['expected'])?></b>.</p>
 <form method="post" class="cf-form"><?=field()?><input type="hidden" name="action" value="close">
 <label>Espèces comptées (FCFA)<input name="counted" inputmode="numeric" required></label>
 <label>Déclaration d’écart <small>(obligatoire si le compté diffère de l’attendu)</small><textarea name="note" maxlength="255" rows="3"></textarea></label>
 <p class="cf-note rg-warn">Les demandes de sortie non traitées expirent à la clôture. Après clôture, aucune annulation n’est possible sur cette caisse : un remboursement reste possible.<?=$toPay?' '.count($toPay).' remboursement'.(count($toPay)>1?'s':'').' validé'.(count($toPay)>1?'s':'').' attend'.(count($toPay)>1?'ent':'').' un versement.':''?></p>
 <button class="navy">Clôturer</button></form>
</section>
</div>
</div>

<?php if(has_receipts() && $rcOk): ?><section class="card wide cl-card dp-c" aria-labelledby="rg-rc"><div class="rg-cardhead"><h2 id="rg-rc">Reçus de cette caisse</h2><span class="badge"><?=e($nRc)?></span></div>
 <?php if(!$rcpts): ?><p class="cf-none rg-pad">Aucun reçu émis depuis l’ouverture.</p><?php else: ?>
 <div class="scroll rg-mid"><table class="cl-table dp-stack rg-t"><thead><tr><th>Reçu</th><th>Client</th><th>Moyen</th><th class="num">Montant</th><th><span class="sr-only">Ouvrir</span></th></tr></thead><tbody>
 <?php foreach($rcpts as $x): $href='?r=receipt&amp;rid='.e($x['id']); ?><tr><td class="sx-no"><a href="<?=$href?>"><b><?=e($x['number'])?></b></a><small><?=e($dt($x['created_at']))?></small></td>
  <td><?=e($x['customer']??'Client comptoir')?><small><?=$x['quote_id']?e($x['qnum']??'Dossier #'.$x['quote_id']):'Vente #'.e($x['sale_id'])?></small></td><td><?=e($x['methods'])?></td>
  <td class="num"><b><?=fcfa($x['kept'])?></b><?=(int)$x['kept']!==(int)$x['amount']?'<small>sur '.fcfa($x['amount']).'</small>':''?></td>
  <td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir le reçu <?=e($x['number'])?>"><?=$go?></a></td></tr><?php endforeach ?></tbody></table></div>
 <?php if(can('payments.view')||can('payments.record')||can('payments.collect_limited')||can('cash.supervise')||can('finance.view')): ?><p class="rg-more rg-pad"><a href="?r=receipts">Tous les reçus →</a></p><?php endif ?><?php endif ?>
</section><?php endif ?>

<?php if(can('cash.expense_request') && $movements): ?><section class="card wide cl-card dp-c" id="rg-mvl" aria-labelledby="rg-mvh"><div class="rg-cardhead"><h2 id="rg-mvh">Sorties et apports de cette caisse</h2><span class="badge"><?=e(count($movements))?></span></div>
 <div class="scroll"><table class="cl-table dp-stack rg-t"><thead><tr><th>Mouvement</th><th>Motif</th><th class="num">Montant</th><th>Statut</th><th><span class="sr-only">Action</span></th></tr></thead><tbody>
 <?php foreach($movements as $m): ?><tr><td class="rg-nw"><b><?=e($mlab[$m['kind']])?></b><small><?=e($dt($m['created_at']))?></small></td><td class="rg-det"><?=e($m['reason'])?><?=$m['beneficiary']?'<small>→ '.e($m['beneficiary']).'</small>':''?></td><td class="num"><?=fcfa($m['amount'])?></td><td><?=$mBadge($m['status'])?></td><td class="rg-act">
 <?php if($m['kind']==='depense' && $m['status']==='Approuvée'): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="action" value="disburse"><input type="hidden" name="id" value="<?=e($m['id'])?>"><button class="navy">Décaisser</button></form>
 <?php elseif($m['number']): ?><a href="?r=cash_voucher&amp;id=<?=e($m['id'])?>"><?=e($m['number'])?></a><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>

<?php if($ops): ?><section class="card wide cl-card dp-c" aria-labelledby="rg-ca"><div class="rg-cardhead"><h2 id="rg-ca">Annulations et remboursements</h2><span class="badge"><?=e(count($ops))?></span></div>
 <p class="cf-note rg-pad">Opérations qui réduisent l’encaissé de cette caisse. Une annulation retire l’encaissement ; un remboursement versé en espèces sort du tiroir.</p>
 <div class="scroll rg-mid"><table class="cl-table dp-stack rg-t"><thead><tr><th>Opération</th><th>Pièce</th><th>Détail</th><th class="num">Montant</th></tr></thead><tbody>
 <?php foreach($ops as [$at,$k,$x]): ?><tr><td class="rg-nw"><b><?=$k==='c'?'Annulation':'Remboursement'?></b><small><?=e($dt($at))?></small></td>
  <?php if($k==='c'): ?><td><?php if($x['receipt_id'] && $rcOk): ?><a href="?r=receipt&amp;rid=<?=e($x['receipt_id'])?>"><?=e($x['receipt_no'])?></a><?php else: ?><?=e($x['receipt_no'])?><?php endif ?><small><?=e($x['method'])?></small></td><td class="rg-det"><?=e($x['cancel_reason'])?><small>par <?=e($x['canceller']??'—')?></small></td>
  <?php else: ?><td><?php if($rfSee): ?><a href="?r=refund&amp;id=<?=e($x['id'])?>"><?=e($x['number'])?></a><?php else: ?><?=e($x['number'])?><?php endif ?><small><?=e($x['method'])?><?=$x['reference']?' · réf. '.e($x['reference']):''?></small></td><td class="rg-det"><?=e($x['reason'])?><small>sur <?=e($x['receipt_no'])?><?=$x['customer']?' · '.e($x['customer']):''?></small></td><?php endif ?>
  <td class="num rg-neg">−<?=fcfa($x['amount'])?></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>

<?php endif ?>

<?php if($superv): $sT=$superv['today']; $expOpen=array_sum(array_map(fn($o)=>(int)$o['T']['expected'],$superv['open'])); /* ---------- Supervision ---------- */ ?>
<?php if($till): ?><h2 class="rg-suph">Supervision des caisses</h2><?php endif ?>
<div class="cf-kpis rg-supk">
 <a class="cf-kpi" href="#rg-os"><span>Caisses ouvertes</span><b class="sm"><?=e($nOpen)?></b><small><?=$nOpen?'Espèces attendues : '.fcfa($expOpen):'Aucune en ce moment'?></small></a>
 <?php if(can('cash.expense_approve')): $tg=$pending?'a':'div'; ?><<?=$tg?> class="cf-kpi<?=$pending?' warn':''?>"<?=$pending?' href="#rg-p"':''?>><span>Sorties à approuver</span><b class="sm"><?=e(count($pending))?></b><small><?=$pending?fcfa(array_sum(array_map(fn($m)=>(int)$m['amount'],$pending))).' au total':'Aucune demande en attente'?></small></<?=$tg?>><?php endif ?>
 <?php if($superv['toPay']!==null): ?><a class="cf-kpi<?=$superv['toPay']?' warn':''?>" href="?r=refunds&amp;status=Approuv%C3%A9"><span>Remboursements à verser</span><b class="sm"><?=e($superv['toPay'])?></b><small><?=$rfOn?'validés, en attente d’un caissier':'remboursements désactivés'?></small></a><?php endif ?>
 <div class="cf-kpi<?=(int)$sT['nd']?' warn':''?>"><span>Clôtures du jour</span><b class="sm"><?=e($sT['n'])?></b><small><?=(int)$sT['nd']?e($sT['nd']).' avec écart · '.fcfa($sT['ad']).' en valeur absolue':'Aucun écart'?></small></div>
</div>

<section class="card wide cl-card dp-c" id="rg-os" aria-labelledby="rg-osh"><div class="rg-cardhead"><h2 id="rg-osh">Caisses ouvertes</h2><span class="badge<?=$nOpen?' warn':''?>"><?=e($nOpen)?></span></div>
 <?php if(!$superv['open']): ?><p class="cf-none rg-pad">Aucune caisse ouverte en ce moment.</p><?php else: ?>
 <div class="scroll"><table class="cl-table dp-stack rg-t"><thead><tr><th>Caisse</th><th>Caissier</th><th>Ouverte</th><th class="num">Encaissé</th><th class="num">Espèces attendues</th><th class="num">Annulations</th><th class="num">Sorties en attente</th><th><span class="sr-only">Ouvrir</span></th></tr></thead><tbody>
 <?php foreach($superv['open'] as $o): $href='?r=register&amp;id='.e($o['id']); ?><tr><td class="sx-no"><a href="<?=$href?>"><b>#<?=e($o['id'])?></b></a></td><td><b><?=e($o['cashier'])?></b><?=(int)$o['user_id']===uid()?'<small>Votre caisse</small>':''?></td><td><?=e($dt($o['opened_at']))?></td>
  <td class="num"><?=fcfa($o['T']['total'])?></td><td class="num"><b><?=fcfa($o['T']['expected'])?></b></td><td class="num"><?=(int)$o['T']['cancelled']?'<span class="badge warn">'.e($o['T']['cancelled']).'</span>':'0'?></td><td class="num"><?=$o['npend']?'<span class="badge warn">'.e($o['npend']).'</span>':'0'?></td>
  <td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la caisse #<?=e($o['id'])?>"><?=$go?></a></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
</section>
<?php endif ?>

<?php if($pending): ?><section class="card wide cl-card dp-c" id="rg-p" aria-labelledby="rg-ph"><div class="rg-cardhead"><h2 id="rg-ph">Demandes à approuver</h2><span class="badge warn"><?=e(count($pending))?></span></div>
 <div class="scroll"><table class="cl-table dp-stack rg-t"><thead><tr><th>Date</th><th>Demandeur</th><th>Type</th><th>Motif</th><th>Bénéficiaire</th><th class="num">Montant</th><th><span class="sr-only">Décision</span></th></tr></thead><tbody>
 <?php foreach($pending as $m): ?><tr><td><?=e($dt($m['created_at']))?></td><td><b><?=e($m['requester'])?></b></td><td><?=e($mlab[$m['kind']])?></td><td class="rg-det"><?=e($m['reason'])?><?=$m['category']?'<small>'.e($m['category']).'</small>':''?></td><td><?=e($m['beneficiary']??'—')?></td><td class="num"><b><?=fcfa($m['amount'])?></b></td><td class="rg-act">
 <?php if($m['user_id']!=uid() && $m['owner']!=uid()): ?><form method="post" class="inline"><?=field()?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?=e($m['id'])?>"><button name="decision" value="approve" class="navy">Approuver</button> <button name="decision" value="reject" class="danger">Refuser</button></form><?php else: ?><small class="muted">Votre caisse</small><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>

<?php if($all): ?><section class="card wide cl-card dp-c" aria-labelledby="rg-a"><div class="rg-cardhead"><h2 id="rg-a">Historique des sessions</h2><span class="badge"><?=e(count($all))?> dernières</span></div>
 <div class="scroll"><table class="cl-table dp-stack rg-t"><thead><tr><th>Session</th><th>Caissier</th><th>Ouverture</th><th>Statut</th><th class="num">Attendu</th><th class="num">Compté</th><th class="num">Écart</th><th><span class="sr-only">Ouvrir</span></th></tr></thead><tbody>
 <?php foreach($all as $x): $href='?r=register&amp;id='.e($x['id']); ?><tr><td class="sx-no"><a href="<?=$href?>"><b>#<?=e($x['id'])?></b></a></td><td><?=e($x['cashier'])?></td><td><?=e($dt($x['opened_at']))?></td><td><span class="badge<?=$x['closed_at']?' ok':' warn'?>"><?=e($x['status'])?></span></td>
  <td class="num"><?=$x['closed_at']?fcfa($x['expected_cash']):'—'?></td><td class="num"><?=$x['closed_at']?fcfa($x['counted_cash']):'—'?></td><td class="num"><?=$diffB($x)?></td><td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la caisse #<?=e($x['id'])?>"><?=$go?></a></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>

<?php if($till && $mine): ?><section class="card wide cl-card dp-c" aria-labelledby="rg-me"><div class="rg-cardhead"><h2 id="rg-me">Mes sessions</h2><span class="badge"><?=e(count($mine))?></span></div>
 <div class="scroll"><table class="cl-table dp-stack rg-t"><thead><tr><th>Session</th><th>Ouverture</th><th>Clôture</th><th class="num">Attendu</th><th class="num">Compté</th><th class="num">Écart</th><th><span class="sr-only">Ouvrir</span></th></tr></thead><tbody>
 <?php foreach($mine as $x): $href='?r=register&amp;id='.e($x['id']); ?><tr><td class="sx-no"><a href="<?=$href?>"><b>#<?=e($x['id'])?></b></a></td><td><?=e($dt($x['opened_at']))?></td><td><?=$x['closed_at']?e($dt($x['closed_at'])):'<span class="badge warn">Ouverte</span>'?></td>
  <td class="num"><?=$x['closed_at']?fcfa($x['expected_cash']):'—'?></td><td class="num"><?=$x['closed_at']?fcfa($x['counted_cash']):'—'?></td><td class="num"><?=$diffB($x)?></td><td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la caisse #<?=e($x['id'])?>"><?=$go?></a></td></tr><?php endforeach ?></tbody></table></div>
</section><?php endif ?>
<?php if(!$till && !$pending && !$all && !$superv): ?><div class="cl-empty"><b>Aucune caisse à afficher</b><span>Les sessions des caissiers apparaîtront ici.</span></div><?php endif ?>
<script src="<?=e(asset('stack.js'))?>" defer></script>
<?php endif ?>
