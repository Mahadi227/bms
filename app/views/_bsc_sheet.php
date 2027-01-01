<?php /* Feuille « Sortie de caisse » au format du carnet papier BMS, partagée par l'impression (cash_voucher) et l'aperçu de la fiche (cash_exit).
   Entrées : $v (sortie de caisse), $lines, $company, $bsDup (n° de duplicata, 0 sinon), $bsInline (aperçu dans la fiche : pas de mesure d'impression, titre h2).
   Sans numéro BSC (pas encore décaissée), la feuille est provisoire : filigrane, numéro laissé en blanc comme sur le carnet, montant autorisé ou demandé.
   Variables préfixées $bs : la feuille est incluse dans la vue et ne doit pas écraser ses variables. */
$bsVoucher=(bool)$v['number']; $bsInline=$bsInline??false; $bsDup=$bsDup??0;
$bsAmt=$bsVoucher?(int)($v['amount_disbursed']??$v['amount']):(int)($v['amount_authorized']??$v['amount']);
$bsCL=['Brouillon'=>'Brouillon','Demandée'=>'En attente de validation','Approuvée'=>'Autorisé au paiement','Refusée'=>'Refusé','Décaissée'=>'Décaissé','Clôturée'=>'Clôturé','Expirée'=>'Expiré'];
$bsMark=$bsVoucher?($bsInline?'APERÇU':''):(in_array($v['status'],['Refusée','Expirée'],true)?mb_strtoupper($bsCL[$v['status']]):'PROVISOIRE');
$bsDay=substr((string)($bsVoucher?$v['disbursed_at']:$v['created_at']),0,10); $bsDate=preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$bsDay,$bsM)?"$bsM[3]/$bsM[2]/$bsM[1]":$bsDay;
$bsLegal=setting('company.legal_name',''); $bsTag=setting('company.tagline'); $bsSlogan=setting('company.slogan'); $bsPhone=setting('company.phone'); $bsAddr=setting('company.address');
$bsH=$bsInline?'h2':'h1'; ?>
<section class="paper bsc<?=$bsMark!==''?' bsc-draft':''?>"<?=$bsInline?'':' data-bsc'?><?=$bsMark!==''?' data-mark="'.e($bsMark).'"':''?>>
<header class="bsc-head">
 <img src="assets/logo.png" alt="" class="bsc-logo">
 <div class="bsc-brand">
  <p class="bsc-name"><?=e($company)?></p>
  <?php if($bsLegal!=='' && mb_strtolower($bsLegal)!==mb_strtolower((string)$company)): ?><p class="bsc-legal"><?=e($bsLegal)?></p><?php endif ?>
  <?php if($bsTag!==''): ?><p class="bsc-tag"><?=e($bsTag)?></p><?php endif ?>
  <?php if($bsSlogan!==''): ?><p class="bsc-slogan"><?=e($bsSlogan)?></p><?php endif ?>
  <?php if($bsPhone!==''||$bsAddr!==''): ?><p class="bsc-contact"><?=$bsPhone!==''?'Cel : '.e($bsPhone):''?><?=$bsPhone!==''&&$bsAddr!==''?' · ':''?><?=e($bsAddr)?></p><?php endif ?>
 </div>
 <div class="bsc-date"><p>Date : <b><?=e($bsDate)?></b></p><?php if($bsDup): ?><p class="bsc-stamp">DUPLICATA n° <?=e($bsDup)?></p><?php elseif(!$bsVoucher): ?><p class="bsc-stamp">Demande #<?=e($v['id'])?></p><?php endif ?></div>
</header>
<?php if($bsVoucher): ?><<?=$bsH?> class="bsc-title">SORTIE DE CAISSE N° <b><?=e($v['number'])?></b></<?=$bsH?>>
<?php else: ?><<?=$bsH?> class="bsc-title">SORTIE DE CAISSE N° <span class="bsc-blankno">……………………</span></<?=$bsH?>>
<p class="bsc-dup"><?=match($v['status']){ 'Refusée'=>'Demande refusée – ne vaut pas bon de sortie de caisse ; aucun décaissement ne sera effectué.', 'Expirée'=>'Demande expirée – ne vaut pas bon de sortie de caisse ; aucun décaissement ne sera effectué.', default=>'Document provisoire – ne vaut pas bon de sortie de caisse. Le numéro BSC est attribué au décaissement.' }?></p><?php endif ?>
<?php if($bsDup): ?><p class="bsc-dup">DUPLICATA n° <?=e($bsDup)?> – l’original a déjà été imprimé.</p><?php endif ?>
<table class="bsc-table">
 <thead><tr><th class="bsc-no">N° d’ordre</th><th>Nature de l’opération</th><th class="bsc-amt">Montant</th></tr></thead>
 <tbody>
 <?php foreach($lines as $bsL): ?><tr><td class="bsc-no"><?=e($bsL['position'])?></td><td><?=e($bsL['label'])?></td><td class="bsc-amt"><?=fcfa($bsL['amount'])?></td></tr><?php endforeach ?>
 <?php for($bsK=count($lines);$bsK<3;$bsK++): ?><tr class="bsc-blank"><td class="bsc-no"><?=$bsK+1?></td><td></td><td></td></tr><?php endfor ?>
 </tbody>
 <tfoot><tr><td class="bsc-void"></td><th>TOTAL SORTIE DE CAISSE</th><td class="bsc-amt bsc-total"><?=fcfa($bsAmt)?></td></tr></tfoot>
</table>
<p class="bsc-words">Arrêté la présente <?=$bsVoucher?'sortie de caisse':'demande'?> à la somme de : <b><?=e(ucfirst(amount_words($bsAmt)))?> francs CFA</b>.</p>
<?php if($bsAmt!==(int)$v['amount']): ?><p class="bsc-info">Montant demandé <?=fcfa($v['amount'])?> · autorisé <?=fcfa($v['amount_authorized']??$v['amount'])?><?=$bsVoucher?' · <b>décaissé '.fcfa($bsAmt).'</b>':''?></p><?php endif ?>
<?php if(!empty($v['parent_id'])): ?><p class="bsc-info">Complément du bon N° <b><?=e($v['pnumber']??'#'.$v['parent_id'])?></b></p><?php endif ?>
<p class="bsc-info">Bénéficiaire : <b><?=e($v['beneficiary']??'—')?></b><?=$v['beneficiary_category']?' ('.e($v['beneficiary_category']).')':''?> · Mode de paiement : <b><?=e($bsVoucher?($v['payment_method']??CASH):($v['planned_method']??'à préciser'))?></b><?=!$bsVoucher&&$v['planned_method']?' (prévu)':''?> · Service demandeur : <b><?=e($v['dept']??'—')?></b> · Catégorie : <?=e($v['category']??'—')?><?=$v['proof']?' · Pièce justificative : '.e($v['proof']):''?> · <?=e($v['agency'])?> · Statut : <b><?=e($bsCL[$v['status']]??$v['status'])?></b></p>
<p class="bsc-sign-title">Signature</p>
<table class="bsc-signs">
 <thead><tr><th>Service demandeur</th><th>Directeur général</th><th>Comptable</th><th>Bénéficiaire</th></tr></thead>
 <tbody><tr><td><small><?=e($v['requester'])?></small></td><td></td><td></td><td><small><?=e($v['beneficiary']??'')?></small></td></tr></tbody>
</table>
<p class="bsc-trace">Traçabilité BMS : demandé par <?=e($v['requester'])?> le <?=e($v['created_at'])?> · <?=$v['decided_at']?($v['status']==='Refusée'?'refusé':'approuvé').' par '.e($v['approver']??'—').' le '.e($v['decided_at']):($v['status']==='Brouillon'?'demande non soumise':($v['status']==='Expirée'?'expirée sans validation':'validation en attente'))?><?=$bsVoucher?' · décaissé par '.e($v['disburser']??'—').' le '.e($v['disbursed_at']):''?>.
Validation électronique interne, ne constitue pas une signature électronique qualifiée. <?=$bsVoucher?'Document archivé, toute réimpression est journalisée.':'Toute impression est journalisée.'?></p>
<?php require __DIR__.'/_doc_foot.php'; ?>
</section>
