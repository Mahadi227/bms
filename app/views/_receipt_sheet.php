<?php /* Feuille « Reçu » A4 au format du carnet papier BMS (en-tête de l'agence, n° en rouge, Quantités / Désignations / Prix unitaire / Montant,
   « Arrêté le présent reçu à la somme de… », signature), régénérée à l'identique depuis les données figées du reçu (receipts) et ses lignes.
   Entrées : $R, $rlines, $p, $items, $doc, $phone, $company, $dup, $total, $paidToDate (lignes annulées exclues), $change, $live, $pv (aperçu). Variables préfixées $rs (incluse dans la vue). */
$rsLegal=setting('company.legal_name',''); $rsTag=setting('company.tagline'); $rsPhone=setting('company.phone'); $rsMail=setting('company.email');
$rsAddr=setting('company.address'); $rsRccm=setting('company.rccm'); $rsNif=setting('company.nif');
$rsOff=count(array_filter($rlines,fn($x)=>$x['status']!=='Validé')); $rsMark=$rsOff===count($rlines)?'ANNULÉ':($dup?'DUPLICATA':'');
$rsDate=date('d/m/Y à H:i',strtotime($R['created_at'])); $rsDue=max(0,$total-$paidToDate); $rsRows=max(0,8-count($items)); ?>
<section class="paper rcs<?=$rsMark!==''?' bsc-draft':''?><?=!empty($pv)?' rc-pv':''?>" data-rcs<?=$rsMark!==''?' data-mark="'.e($rsMark).'"':''?>>
<header class="rcs-head">
 <img src="assets/logo.png" alt="" class="rcs-logo">
 <div class="rcs-brand">
  <p class="rcs-name"><?=e($company)?></p><?php if($rsLegal!=='' && mb_strtolower($rsLegal)!==mb_strtolower((string)$company)): ?><p class="rcs-legal"><?=e($rsLegal)?></p><?php endif ?>
  <?php if($rsTag!==''): ?><p class="rcs-tag"><?=e($rsTag)?></p><?php endif ?>
  <p class="rcs-contact"><?=$rsPhone!==''?'Tél. : '.e($rsPhone):''?><?=$rsMail!==''?'<br>E-mail : '.e($rsMail):''?><?=$rsAddr!==''?'<br>Adresse : '.e($rsAddr):''?><?=$rsRccm!==''||$rsNif!==''?'<br>'.($rsRccm!==''?'RCCM : '.e($rsRccm):'').($rsRccm!==''&&$rsNif!==''?' · ':'').($rsNif!==''?'NIF : '.e($rsNif):''):''?></p>
 </div>
 <div class="rcs-side"><p>Date : <b><?=e($rsDate)?></b></p><h1 class="rcs-title">REÇU <span class="rcs-no">N° <?=e($R['number'])?></span></h1><?php if($dup): ?><p class="rcs-stamp">DUPLICATA</p><?php endif ?></div>
</header>
<p class="rcs-client"><span>Client : <b><?=e($p['customer']??'Client comptoir')?></b><?=$phone!==''?' · Tél. '.e($phone):''?></span><span>Référence : <b><?=$p['quote_id']?'Dossier '.e($p['qnum']):'Vente comptoir #'.e($p['sale_id'])?></b></span></p>
<?php if($rsOff): ?><p class="rcs-alert"><?=$rsOff===count($rlines)?'ENCAISSEMENT ANNULÉ – '.e($rlines[0]['cancel_reason']??''):'ENCAISSEMENT PARTIELLEMENT ANNULÉ – montant maintenu : '.fcfa($live)?></p><?php endif ?>
<table class="rcs-table">
 <thead><tr><th class="rcs-q">Quantités</th><th>Désignations</th><th class="rcs-m">Prix unitaire</th><th class="rcs-m">Montant</th></tr></thead>
 <tbody>
 <?php foreach($items as $i): ?><tr><td class="rcs-q"><?=e($i['qty'])?></td><td><?=e($i['label'])?></td><td class="rcs-m"><?=fcfa($i['unit_price'])?></td><td class="rcs-m"><?=fcfa($i['qty']*$i['unit_price'])?></td></tr><?php endforeach ?>
 <?php for($k=0;$k<$rsRows;$k++): ?><tr class="rcs-blank"><td></td><td></td><td></td><td></td></tr><?php endfor ?>
 </tbody>
 <tfoot>
 <?php if((int)($doc['discount']??0)): ?><tr><td class="rcs-void" colspan="2"></td><th>Remise</th><td class="rcs-m">−<?=fcfa($doc['discount'])?></td></tr><?php endif ?>
 <?php if((int)($doc['tax']??0)): ?><tr><td class="rcs-void" colspan="2"></td><th><?=e(tax_label())?> <?=e((float)$doc['tax_rate'])?> %</th><td class="rcs-m"><?=fcfa($doc['tax'])?></td></tr><?php endif ?>
 <tr><td class="rcs-void" colspan="2"></td><th>TOTAL</th><td class="rcs-m rcs-total"><?=fcfa($total)?></td></tr>
 </tfoot>
</table>
<div class="rcs-pay">
 <table class="rcs-sum"><tbody>
  <tr><th>Déjà payé avant ce reçu</th><td><?=fcfa($R['paid_before'])?></td></tr>
  <tr class="rcs-got"><th>Montant encaissé</th><td><?=fcfa($R['amount'])?></td></tr>
<?php if($live<(int)$R['amount']): ?>  <tr><th>Dont annulé</th><td>−<?=fcfa((int)$R['amount']-$live)?></td></tr>
<?php endif ?>  <tr><th>Reste dû</th><td><b><?=fcfa($rsDue)?></b></td></tr>
 </tbody></table>
 <table class="rcs-modes"><thead><tr><th>Mode de paiement</th><th>Référence</th><th>Montant</th></tr></thead><tbody>
 <?php foreach($rlines as $x): ?><tr<?=$x['status']!=='Validé'?' class="rcs-off"':''?>><td><?=e($x['method'])?><?=$x['status']!=='Validé'?' (annulé)':''?></td><td><?=e($x['reference']??'—')?></td><td><?=fcfa($x['amount'])?></td></tr><?php endforeach ?>
 <?php if($R['tendered']!==null && (int)$R['tendered']>(int)array_sum(array_map(fn($x)=>$x['method']===CASH?(int)$x['amount']:0,$rlines))): ?><tr><td colspan="2">Espèces remises par le client</td><td><?=fcfa($R['tendered'])?></td></tr><tr><td colspan="2">Monnaie rendue</td><td><?=fcfa($change)?></td></tr><?php endif ?>
 </tbody></table>
</div>
<p class="rcs-words">Arrêté le présent reçu à la somme de : <b><?=e(ucfirst(amount_words((int)$R['amount'])))?> francs CFA</b> (<?=fcfa($R['amount'])?>).</p>
<?php if($R['note']): ?><p class="rcs-note">Observation : <?=e($R['note'])?></p><?php endif ?>
<div class="rcs-foot"><p>Encaissé par : <b><?=e($p['cashier'])?></b> · <?=e($p['agency'])?><br><small>Document généré par BMS à partir des données enregistrées ; il ne peut pas être modifié.</small></p><p class="rcs-sign">Signature</p></div>
</section>
