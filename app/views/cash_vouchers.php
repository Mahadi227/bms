<?php /* Bons de sortie de caisse (010, 019, 022) : demandes de décaissement (puces par statut) et bons BSC émis (onglet), nouvelle demande en trois étapes.
   Même présentation que les bons de sortie de stock (classes sx-*, period.js, stack.js). Aucune action ici hors création : validation et décaissement se font sur la demande (cash_exit). */
$CL=['Brouillon'=>'Brouillon','Demandée'=>'En attente de validation','Approuvée'=>'Autorisé au paiement','Refusée'=>'Refusé','Décaissée'=>'Décaissé','Clôturée'=>'Clôturé','Expirée'=>'Expiré'];
$bCls=['Refusée'=>' off','Expirée'=>' off','Décaissée'=>' ok','Clôturée'=>' ok'];
$badge=fn($s)=>'<span class="badge'.($bCls[$s]??'').'">'.e($CL[$s]??$s).'</span>';
$chipCls=['Brouillon'=>'off','Demandée'=>'st-new','Approuvée'=>'st-assigned'];
$OPEN=['Brouillon','Demandée','Approuvée']; $DONE=['Décaissée','Clôturée','Refusée','Expirée'];
$nOpen=array_sum(array_intersect_key($counts,array_flip($OPEN))); $nAll=array_sum($counts); $wait=$counts['Demandée']??0; $topay=$counts['Approuvée']??0;
$t0=date('Y-m-d'); $periods=request_periods(); $perK='';
if($from||$to){ $perK='custom'; foreach($periods as $k=>[$a,$b]) if($from===$a && $to===$b){ $perK=$k; break; } }
$filtered=$s!==''||$dep||$cat!==''||$usr||$from||$to;
$cvF=['q'=>$s,'department'=>$dep?:'','category'=>$cat,'user'=>$usr?:'','from'=>$from,'to'=>$to,'tab'=>$tab==='bons'?'bons':'','status'=>$st,'archives'=>$arch?'1':''];
$qs=fn(array $x)=>'?r=cash_vouchers'.(($q=http_build_query(array_filter(array_merge($cvF,$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'—';
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>'; $go=$ic('<path d="m9 6 6 6-6 6"/>');
$list=$tab==='bons'?$rows:$requests; $more=count($list)>200; $list=array_slice($list,0,200);
$catHint=['Agent'=>'Membre du personnel ou service','Particulier'=>'Client ou personne extérieure','Institution'=>'Entreprise, administration, association']; ?>
<div class="page-head cl-head"><div><h1>Bons de sortie de caisse</h1><p class="cl-sub"><?=e($nOpen)?> demande<?=$nOpen>1?'s':''?> en cours<?php if($from||$to): ?> · <?=$tab==='bons'?'décaissés':'créées'?> <?=$from?'du '.e(date('d/m/Y',strtotime($from))).' ':''?><?=$to?'au '.e(date('d/m/Y',strtotime($to))):'jusqu’à aujourd’hui'?><?php endif ?><?php if($filtered): ?> · <a class="rq-reset" href="<?=$qs(['q'=>'','department'=>'','category'=>'','user'=>'','from'=>'','to'=>''])?>">Effacer les filtres</a><?php endif ?></p></div>
<div class="cl-actions"><?php if($wide): ?><a class="btn ghost dark" href="<?=$qs(['format'=>'csv'])?>">Exporter (CSV)</a><?php endif ?>
<?php if($canCreate): ?><a class="btn" href="?r=cash_vouchers&amp;new=1#new">+ Nouvelle demande de décaissement</a><?php endif ?></div></div>
<?php if($nav) require __DIR__.'/_fin_nav.php'; ?>

<div class="cf-kpis cv-kpis" aria-label="Synthèse">
 <a class="cf-kpi cv-k<?=$wait?' warn':''?>" href="<?=$qs(['tab'=>'','status'=>'Demandée','archives'=>''])?>"><span>À valider</span><b><?=e($wait)?></b><small><?=$wait?fcfa($sums['Demandée']??0).' demandés':'Aucune demande en attente'?></small></a>
 <a class="cf-kpi cv-k<?=$topay?' go':''?>" href="<?=$qs(['tab'=>'','status'=>'Approuvée','archives'=>''])?>"><span>À payer</span><b><?=e($topay)?></b><small><?=$topay?fcfa($sums['Approuvée']??0).' autorisés':'Rien à décaisser'?></small></a>
 <a class="cf-kpi cv-k" href="<?=$qs(['tab'=>'bons','status'=>'','archives'=>$arch?'1':''])?>"><span><?=$arch?'Décaissé · bons clôturés':'Décaissé'?><?=$from||$to?' sur la période':''?></span><b class="sm"><?=fcfa($total)?></b><small><?=e($nV)?> bon<?=$nV>1?'s':''?> BSC émis</small></a>
 <div class="cf-kpi cv-k cv-rule"><span>Règle de paiement</span><?php if($lim): ?><p>Moins de <b><?=fcfa($lim)?></b> : le caissier valide et paie.</p><p>Au-delà : un responsable habilité autorise.</p><?php else: ?><p>Toute sortie est autorisée par un responsable habilité avant paiement.</p><?php endif ?></div>
</div>

<?php if($canCreate): ?><details class="card wide paper-form sx-new" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Nouvelle demande de décaissement</b> <small>pour un agent, un particulier ou une institution</small></summary>
<div class="sx-new-body"><form method="post" enctype="multipart/form-data" class="sx-new-form" data-sum><?=field()?><input type="hidden" name="action" value="create">
<section class="visit-step sx-step" aria-labelledby="cvf1"><h2 id="cvf1"><span class="visit-n">1</span>Bénéficiaire</h2>
 <fieldset class="sx-cats"><legend>Catégorie du bénéficiaire <span class="req" aria-hidden="true">*</span></legend>
 <?php foreach(BENEF_CATEGORIES as $cvI=>$cvC): ?><label class="sx-cat"><input type="radio" name="beneficiary_category" value="<?=e($cvC)?>"<?=$cvI===0?' required':''?>><span><b><?=e($cvC)?></b><small><?=e($catHint[$cvC]??'')?></small></span></label><?php endforeach ?></fieldset>
 <div class="visit-grid"><label>Bénéficiaire <span class="req" aria-hidden="true">*</span><input name="beneficiary" required maxlength="120" placeholder="Nom de l’agent, du client ou de l’institution"></label>
 <label>Service demandeur <small>(facultatif)</small><select name="department_id"><option value="">Aucun service</option><?php foreach($depts as $cvD=>$cvN): ?><option value="<?=e($cvD)?>"><?=e($cvN)?></option><?php endforeach ?></select></label></div>
</section>
<section class="visit-step sx-step" aria-labelledby="cvf2"><h2 id="cvf2"><span class="visit-n">2</span>Dépense</h2>
 <label class="cv-cat">Catégorie de la dépense <span class="req" aria-hidden="true">*</span><select name="category" required><option value="">— Choisir —</option><?php foreach($cats as $cvC): ?><option><?=e($cvC)?></option><?php endforeach ?></select></label>
 <div class="scroll"><table class="lines sx-lines cv-lines" data-sx-lines><thead><tr><th class="num">N°</th><th>Nature de l’opération</th><th class="num">Montant (FCFA)</th></tr></thead><tbody>
 <?php for($cvI=0;$cvI<5;$cvI++): ?><tr data-sx-line><td class="num cv-no"><?=$cvI+1?></td><td><input name="line_label[]" maxlength="255" aria-label="Nature ligne <?=$cvI+1?>" placeholder="<?=$cvI===0?'Ex. : carburant livraison, achat fournitures…':''?>"<?=$cvI===0?' required':''?>></td><td class="num"><input name="line_amount[]" inputmode="numeric" data-sum-item aria-label="Montant ligne <?=$cvI+1?>" placeholder="0"<?=$cvI===0?' required':''?>></td></tr><?php endfor ?>
 </tbody><tfoot><tr class="cv-total"><th colspan="2">Total demandé</th><td class="num"><output data-sum-total>0</output> FCFA</td></tr></tfoot></table></div>
 <div class="sx-lines-foot"><button type="button" class="ghost dark small" data-sx-add hidden>+ Ajouter une ligne</button><small class="muted">Le valideur peut autoriser un montant inférieur.</small></div>
</section>
<section class="visit-step sx-step" aria-labelledby="cvf3"><h2 id="cvf3"><span class="visit-n">3</span>Justification<?=$fa?' et paiement':''?></h2>
 <div class="visit-grid"><label>Motif détaillé <small>(facultatif)</small><input name="reason" maxlength="255" placeholder="Repris des lignes si vide"></label>
 <label>Pièce justificative <small>(référence)</small><input name="proof" maxlength="120" placeholder="N° de facture, de devis, de reçu…"></label></div>
 <?php if($fa): ?><div class="visit-grid"><label>Paiement prévu <small>(facultatif)</small><select name="planned_method" data-cv-method><option value="">Non précisé</option><?php foreach($methods as $cvM): ?><option<?=$cvM===CASH?' data-cash':''?>><?=e($cvM)?></option><?php endforeach ?></select></label>
 <label data-cv-acct>Coordonnées de paiement du bénéficiaire <small>(obligatoires hors espèces)</small><input name="payee_account" maxlength="80" placeholder="N° Mobile Money, compte bancaire…"></label></div>
 <?php if($canAttach): ?><label class="cv-file">Justificatif <small>(facture, devis, reçu – PDF ou image)</small><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.gif,.tif,.tiff,.zip"></label><?php endif ?><?php endif ?>
</section>
<div class="visit-actions sx-new-actions"><a class="btn ghost dark" href="?r=cash_vouchers">Annuler</a><button name="submit" value="0" class="ghost dark">Enregistrer le brouillon</button><button name="submit" value="1" class="navy">Soumettre pour validation</button></div></form>
<div class="sx-side" role="note" aria-labelledby="cv-circ"><h3 id="cv-circ">Circuit de la demande</h3>
 <ol class="sx-flow"><li class="on"><b>Demande</b><small>Vous décrivez la dépense ; un brouillon reste modifiable.</small></li>
 <li><b>Validation</b><small><?php $cvl=cash_self_limit(); ?><?=$cvl?'Moins de '.fcfa($cvl).' : le caissier valide et paie directement. À partir de '.fcfa($cvl).' : un':'Un'?> responsable habilité autorise le paiement (montant éventuellement réduit) ou refuse avec un motif.</small></li>
 <li><b>Décaissement</b><small>Un caissier paie, caisse ouverte : bon BSC numéroté.</small></li>
 <li><b>Clôture</b><small>Le dossier est archivé avec ses justificatifs.</small></li></ol>
 <p class="sx-side-note">Une demande n’est pas un décaissement. <?=$cvl?'Au-delà du paiement direct par le caissier, vous':'Vous'?> ne pouvez pas valider votre propre demande.</p></div>
</div></details><?php endif ?>

<section class="card wide cl-card rq-bar cv-bar">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="cash_vouchers"><?php foreach(['tab','status','archives'] as $k) if($cvF[$k]!==''): ?><input type="hidden" name="<?=$k?>" value="<?=e($cvF[$k])?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="q" type="search" value="<?=e($s)?>" placeholder="N° de demande ou BSC, bénéficiaire, motif"></label>
 <label class="cl-owner"><span class="sr-only">Catégorie de dépense</span><select name="category"><option value="">Toutes les catégories</option><?php foreach($cats as $c): ?><option<?=$cat===$c?' selected':''?>><?=e($c)?></option><?php endforeach ?></select></label>
 <label class="cl-owner"><span class="sr-only">Service demandeur</span><select name="department"><option value="">Tous les services</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"<?=$dep===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
 <?php if($users): ?><label class="cl-owner"><span class="sr-only">Utilisateur</span><select name="user"><option value="">Tous les utilisateurs</option><?php foreach($users as $id=>$n): ?><option value="<?=e($id)?>"<?=$usr===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
 <label class="cl-owner rq-per"><span class="sr-only">Période</span><select name="period" data-period><option value="">Toutes les dates</option><?php foreach($periods as $k=>[,,$l]): ?><option value="<?=e($k)?>"<?=$perK===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?><option value="custom"<?=$perK==='custom'?' selected':''?>>Personnalisée…</option></select></label>
 <span class="rq-custom" data-period-dates<?=$perK==='custom'?'':' hidden'?>><label class="rq-date"><span class="sr-only">Du</span><input type="date" name="from" value="<?=e($from)?>" max="<?=e($t0)?>"></label><span aria-hidden="true">→</span><label class="rq-date"><span class="sr-only">Au</span><input type="date" name="to" value="<?=e($to)?>"></label></span>
 <button class="navy">Filtrer</button>
</form>
<nav class="cl-tabs" aria-label="Registre"><a href="<?=$qs(['tab'=>'','status'=>'','archives'=>''])?>"<?=$tab==='demandes'?' class="on" aria-current="true"':''?>>Demandes de décaissement</a><a href="<?=$qs(['tab'=>'bons','status'=>'','archives'=>''])?>"<?=$tab==='bons'?' class="on" aria-current="true"':''?>>Bons BSC émis <span class="sx-n"><?=e($nV)?></span></a></nav>
</section>

<?php if($tab==='demandes'): ?>
<section class="card wide cl-card dp-c sx-card" aria-labelledby="cv-t"><h2 class="sr-only" id="cv-t">Demandes de décaissement</h2>
<div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer par statut">
 <a href="<?=$qs(['status'=>''])?>"<?=$st===''?' class="on" aria-current="true"':''?>>En cours <span><?=e($nOpen)?></span></a>
 <?php foreach([...$OPEN,...$DONE] as $k): if(!($counts[$k]??0) && $st!==$k) continue; $cc=$chipCls[$k]??(in_array($k,['Décaissée','Clôturée'],true)?'ok':'off'); ?><a class="<?=e($cc)?><?=$st===$k?' on':''?>" href="<?=$qs(['status'=>$k])?>"<?=$st===$k?' aria-current="true"':''?>><?=e($CL[$k])?> <span><?=e($counts[$k]??0)?></span></a><?php endforeach ?>
 <a class="off<?=$st==='all'?' on':''?>" href="<?=$qs(['status'=>'all'])?>"<?=$st==='all'?' aria-current="true"':''?>>Toutes <span><?=e($nAll)?></span></a>
</nav><?php if(!$wide): ?><small class="muted">Vos demandes et celles de votre caisse</small><?php endif ?></div>
<?php if(!$list): ?><div class="cl-empty"><b><?=$filtered||$st!==''?'Aucune demande pour ces filtres':'Aucune demande de décaissement en cours'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':($canCreate?'Créez une demande avec « + Nouvelle demande de décaissement ».':'Les demandes de décaissement apparaîtront ici.')?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list cv-list"><thead><tr><th>Demande<th>Bénéficiaire<th>Demandeur<th>Nature<th class="num">Montant<th>Statut<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($list as $x): $href='?r=cash_exit&amp;id='.e($x['id']); $red=$x['amount_authorized']!==null && (int)$x['amount_authorized']!==(int)$x['amount']; ?><tr<?=$x['status']==='Demandée'?' class="sx-wait"':''?>>
<td class="sx-no"><a href="<?=$href?>"><b>#<?=e($x['id'])?></b></a><small><?=e($dt($x['created_at']))?></small>
<td class="sx-who"><b><?=e($x['beneficiary']??'—')?></b><?=$x['beneficiary_category']?'<small>'.e($x['beneficiary_category']).'</small>':''?>
<td class="sx-req"><?=e($x['requester'])?><small><?=e($x['dept']??'Sans service')?></small>
<td class="sx-items"><?=e($x['category']??'—')?><small class="sx-why"><?=e($x['reason'])?></small>
<td class="num cv-amt"><b><?=fcfa($red?$x['amount_authorized']:$x['amount'])?></b><?=$red?'<small>demandé '.fcfa($x['amount']).'</small>':''?>
<td class="sx-st"><?=$badge($x['status'])?><?php if($x['number']): ?><a class="cv-bsc" href="?r=cash_voucher&amp;id=<?=e($x['id'])?>">Bon <?=e($x['number'])?></a><?php elseif(!$x['cash_session_id']&&in_array($x['status'],$OPEN,true)): ?><small class="cv-out">Pas encore en caisse</small><?php endif ?>
<td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la demande #<?=e($x['id'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 200 demandes les plus récentes : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>

<?php else: ?>
<section class="card wide cl-card dp-c sx-card" aria-labelledby="cv-b"><div class="dp-head"><h2 id="cv-b">Bons BSC émis</h2><small class="muted"><?=e($nV)?> bon<?=$nV>1?'s':''?> · total décaissé <b><?=fcfa($total)?></b></small></div>
<div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer les bons"><a href="<?=$qs(['archives'=>''])?>"<?=!$arch?' class="on" aria-current="true"':''?>>Tous les bons</a><a class="ok<?=$arch?' on':''?>" href="<?=$qs(['archives'=>'1'])?>"<?=$arch?' aria-current="true"':''?>>Clôturés seulement</a></nav></div>
<?php if(!$list): ?><div class="cl-empty"><b>Aucun bon de sortie de caisse pour ces critères</b><span><?=$filtered||$arch?'Modifiez ou effacez les filtres.':'Un bon BSC est émis à chaque décaissement par un caissier.'?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list cv-list"><thead><tr><th>Bon<th>Bénéficiaire<th>Nature<th class="num">Décaissé<th>Mode<th>Décaissé par<th>Statut<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($list as $x): $href='?r=cash_voucher&amp;id='.e($x['id']); ?><tr>
<td class="sx-no"><a href="<?=$href?>"><b><?=e($x['number'])?></b></a><small><?=e($dt($x['disbursed_at']))?></small>
<td class="sx-who"><b><?=e($x['beneficiary']??'—')?></b><small><?=e($x['dept']??'Sans service')?></small>
<td class="sx-items"><?=e($x['category']??'—')?><small class="sx-why"><?=e($x['reason'])?></small>
<td class="num cv-amt"><b><?=fcfa($x['amount_disbursed']??$x['amount'])?></b>
<td class="sx-by"><?=e($x['payment_method']??CASH)?><td class="sx-by"><?=e($x['disburser']??'—')?>
<td class="sx-st"><a class="cv-stl" href="?r=cash_exit&amp;id=<?=e($x['id'])?>"><?=$badge($x['status'])?></a>
<td class="cl-go"><a href="<?=$href?>" title="Voir le bon" aria-label="Voir le bon <?=e($x['number'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 200 bons les plus récents : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>
<?php endif ?>
<script src="<?=e(asset('period.js'))?>" defer></script><script src="<?=e(asset('stack.js'))?>" defer></script><script src="<?=e(asset('forms.js'))?>" defer></script><script src="<?=e(asset('stock_form.js'))?>" defer></script><script src="<?=e(asset('cash_form.js'))?>" defer></script>
