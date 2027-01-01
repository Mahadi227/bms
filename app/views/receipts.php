<?php /* Reçus et encaissements (027) : synthèse du périmètre, registre filtrable et paginé (serveur), export CSV.
   Même présentation que les bons de sortie de caisse (cl-*, cf-kpis, period.js, stack.js). Lecture seule : l'encaissement se fait dans receipt_new. */
$t0=date('Y-m-d'); $periods=request_periods(); $perK='';
if($from||$to){ $perK='custom'; foreach($periods as $pk=>[$a,$b]) if($from===$a && $to===$b){ $perK=$pk; break; } }
$filtered=$s!==''||$usr||$meth!==''||$from||$to;
$rcF=['q'=>$s,'user'=>$usr?:'','method'=>$meth,'status'=>$st,'from'=>$from,'to'=>$to];
$qs=fn(array $x)=>'?r=receipts'.(($q=http_build_query(array_filter(array_merge($rcF,$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'—';
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>'; $go=$ic('<path d="m9 6 6 6-6 6"/>');
$badge=fn(array $x)=>(int)$x['n_off']===0?'<span class="badge ok">Validé</span>':((int)$x['n_off']===(int)$x['n_lines']?'<span class="badge off">Annulé</span>':'<span class="badge off">Partiellement annulé</span>'); ?>
<div class="page-head cl-head"><div><h1>Reçus et encaissements</h1><p class="cl-sub"><?=e($n)?> reçu<?=$n>1?'s':''?><?=$filtered||$st!==''?' pour ces filtres':''?><?=$wide?'':' · vos encaissements'?><?php if($from||$to): ?> · <?=$from?'du '.e(date('d/m/Y',strtotime($from))).' ':''?><?=$to?'au '.e(date('d/m/Y',strtotime($to))):'jusqu’à aujourd’hui'?><?php endif ?><?php if($filtered): ?> · <a class="rq-reset" href="<?=$qs(['q'=>'','user'=>'','method'=>'','from'=>'','to'=>''])?>">Effacer les filtres</a><?php endif ?></p></div>
<div class="cl-actions"><?php if($wide): ?><a class="btn ghost dark" href="<?=$qs(['format'=>'csv'])?>">Exporter (CSV)</a><?php endif ?>
<?php if(can_collect()): ?><a class="btn" href="?r=receipt_new">+ Nouvel encaissement</a><?php endif ?></div></div>
<?php if($nav) require __DIR__.'/_fin_nav.php'; ?>

<div class="cf-kpis rc-kpis" aria-label="Synthèse">
 <a class="cf-kpi cv-k" href="<?=$qs(['period'=>'today','from'=>$t0,'to'=>$t0,'status'=>''])?>"><span>Encaissé aujourd’hui</span><b class="sm"><?=fcfa($kD['t'])?></b><small><?=e($kD['n'])?> reçu<?=$kD['n']>1?'s':''?> émis</small></a>
 <a class="cf-kpi cv-k" href="<?=$qs(['period'=>'month','from'=>date('Y-m-01'),'to'=>$t0,'status'=>''])?>"><span>Encaissé ce mois</span><b class="sm"><?=fcfa($kM['t'])?></b><small><?=e($kM['n'])?> reçu<?=$kM['n']>1?'s':''?> émis</small></a>
 <a class="cf-kpi cv-k<?=$kM['part']?' warn':''?>" href="<?=$qs(['status'=>'partial','period'=>'month','from'=>date('Y-m-01'),'to'=>$t0])?>"><span>Dossiers non soldés (mois)</span><b><?=e($kM['part'])?></b><small><?=$kM['part']?'encaissés ce mois, solde restant dû':'Aucun solde restant'?></small></a>
 <div class="cf-kpi cv-k"><span>Remboursements (mois)</span><b class="sm"><?=fcfa($rfM['t'])?></b><small><?=e($rfM['n'])?> versé<?=$rfM['n']>1?'s':''?> sur ces reçus</small></div>
</div>

<section class="card wide cl-card rq-bar cv-bar">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="receipts"><?php if($st!==''): ?><input type="hidden" name="status" value="<?=e($st)?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="q" type="search" value="<?=e($s)?>" placeholder="N° de reçu, client, téléphone, dossier, référence"></label>
 <label class="cl-owner"><span class="sr-only">Moyen de paiement</span><select name="method"><option value="">Tous les moyens</option><?php foreach(pay_methods() as $m): ?><option<?=$meth===$m?' selected':''?>><?=e($m)?></option><?php endforeach ?></select></label>
 <?php if($users): ?><label class="cl-owner"><span class="sr-only">Caissier</span><select name="user"><option value="">Tous les caissiers</option><?php foreach($users as $id=>$nm): ?><option value="<?=e($id)?>"<?=$usr===(int)$id?' selected':''?>><?=e($nm)?></option><?php endforeach ?></select></label><?php endif ?>
 <label class="cl-owner rq-per"><span class="sr-only">Période</span><select name="period" data-period><option value="">Toutes les dates</option><?php foreach($periods as $pk=>[,,$l]): ?><option value="<?=e($pk)?>"<?=$perK===$pk?' selected':''?>><?=e($l)?></option><?php endforeach ?><option value="custom"<?=$perK==='custom'?' selected':''?>>Personnalisée…</option></select></label>
 <span class="rq-custom" data-period-dates<?=$perK==='custom'?'':' hidden'?>><label class="rq-date"><span class="sr-only">Du</span><input type="date" name="from" value="<?=e($from)?>" max="<?=e($t0)?>"></label><span aria-hidden="true">→</span><label class="rq-date"><span class="sr-only">Au</span><input type="date" name="to" value="<?=e($to)?>"></label></span>
 <button class="navy">Filtrer</button>
</form>
</section>

<section class="card wide cl-card dp-c sx-card" aria-labelledby="rc-t"><h2 class="sr-only" id="rc-t">Reçus</h2>
<div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer par statut">
 <a href="<?=$qs(['status'=>''])?>"<?=$st===''?' class="on" aria-current="true"':''?>>Tous</a>
 <?php foreach($ST as $sk=>$sl): ?><a class="<?=$sk==='valid'?'ok':($sk==='partial'?'st-new':'off')?><?=$st===$sk?' on':''?>" href="<?=$qs(['status'=>$sk])?>"<?=$st===$sk?' aria-current="true"':''?>><?=e($sl)?></a><?php endforeach ?>
</nav></div>
<?php if(!$rows): ?><div class="cl-empty"><b><?=$filtered||$st!==''?'Aucun reçu pour ces filtres':'Aucun reçu émis'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':(can_collect()?'Enregistrez un paiement avec « + Nouvel encaissement ».':'Les reçus apparaîtront ici à chaque encaissement.')?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list rc-list"><thead><tr><th>Reçu<th>Client<th>Référence<th class="num">Encaissé<th>Moyen<th>Caissier<th>Statut<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($rows as $x): $href='?r=receipt&amp;id='.e($x['pid']); ?><tr>
<td class="sx-no"><a href="<?=$href?>"><b><?=e($x['number'])?></b></a><small><?=e($dt($x['created_at']))?></small>
<td class="sx-who"><b><?=e($x['customer']??'Client comptoir')?></b><?=$x['phone']?'<small>'.e($x['phone']).'</small>':''?>
<td class="sx-items"><?php if($x['quote_id']): ?><a href="?r=quote&amp;id=<?=e($x['quote_id'])?>"><?=e($x['qnum']??'Dossier #'.$x['quote_id'])?></a><?php else: ?>Vente #<?=e($x['sale_id'])?><?php endif ?><small><?=(int)$x['open']>0?'reste dû : '.fcfa($x['open']):'soldé'?></small>
<td class="num cv-amt"><b><?=fcfa($x['amount'])?></b><?=(int)$x['kept']!==(int)$x['amount']?'<small>maintenu '.fcfa($x['kept']).'</small>':''?>
<td class="sx-by"><?=e($x['methods'])?><td class="sx-by"><?=e($x['cashier'])?>
<td class="sx-st"><?=$badge($x)?>
<td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir le reçu <?=e($x['number'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div>
<?php if($pages>1): ?><nav class="rc-pages" aria-label="Pages"><?php if($page>1): ?><a href="<?=$qs(['page'=>$page-1])?>">‹ Précédent</a><?php endif ?><span>Page <?=e($page)?> / <?=e($pages)?></span><?php if($page<$pages): ?><a href="<?=$qs(['page'=>$page+1])?>">Suivant ›</a><?php endif ?></nav><?php endif ?>
<?php endif ?>
</section>
<script src="<?=e(asset('period.js'))?>" defer></script><script src="<?=e(asset('stack.js'))?>" defer></script>
