<?php /* Bons de livraison (018) : registre (puces par statut, filtres recherche / mode / période, export CSV), établissement d'un bon depuis une commande.
   Même présentation que les bons de sortie (classes rq-*, sx-*, period.js, stack.js). Aucune action de workflow ici : elles se font sur le bon (delivery). */
$bCls=['Brouillon'=>'','Validé'=>' st-assigned','En préparation'=>' st-study','En cours'=>' navy','Livré partiellement'=>' warn','Livré'=>' ok','Confirmé'=>' ok','Clôturé'=>' ok','Annulé'=>' off'];
/* lien vers la commande seulement si ?r=quote l’ouvrirait (need + quote_scope) */
$qAll=is_super()||can('quotes.view_all')||can('tracking.view')||can('payments.view'); $qOwn=can('quotes.manage');
$chipCls=['Brouillon'=>'st-new','Validé'=>'st-assigned','En préparation'=>'st-study','En cours'=>'st-quote','Livré partiellement'=>'st-quote','Livré'=>'ok','Confirmé'=>'ok','Clôturé'=>'ok','Annulé'=>'off'];
$badge=fn($s)=>'<span class="badge'.($bCls[$s]??'').'">'.e(dlv_label($s)).'</span>';
$ARCH=['Clôturé','Annulé']; $nAll=array_sum($counts); $nArch=array_sum(array_intersect_key($counts,array_flip($ARCH))); $nOpen=$nAll-$nArch;
$toVal=$counts['Brouillon']??0; $onRoad=($counts['En préparation']??0)+($counts['En cours']??0); $toConf=($counts['Livré']??0)+($counts['Livré partiellement']??0);
$t0=date('Y-m-d'); $periods=request_periods(); $perK='';
if($from||$to){ $perK='custom'; foreach($periods as $k=>[$a,$b]) if($from===$a && $to===$b){ $perK=$k; break; } }
$filtered=$s!==''||$mode!==''||$from||$to; $canCreate=can('delivery.create');
$dlF=['q'=>$s,'mode'=>$mode,'from'=>$from,'to'=>$to,'status'=>$st];
$qs=fn(array $x)=>'?r=delivery_notes'.(($q=http_build_query(array_filter(array_merge($dlF,$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$dt=fn(?string $v)=>$v?date('d/m/Y H:i',strtotime($v)):'—';
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>'; $go=$ic('<path d="m9 6 6 6-6 6"/>');
$more=count($rows)>200; $rows=array_slice($rows,0,200); ?>
<div class="page-head cl-head"><div><h1>Bons de livraison</h1><p class="cl-sub"><?=e($nOpen)?> bon<?=$nOpen>1?'s':''?> en cours<?=$toVal?' · '.e($toVal).' à valider':''?><?=$onRoad?' · '.e($onRoad).' en préparation ou en route':''?><?=$toConf?' · '.e($toConf).' à faire confirmer':''?><?php if($from||$to): ?> · établis <?=$from?'du '.e(date('d/m/Y',strtotime($from))).' ':''?><?=$to?'au '.e(date('d/m/Y',strtotime($to))):'jusqu’à aujourd’hui'?><?php endif ?><?php if($filtered): ?> · <a class="rq-reset" href="<?=$qs(['q'=>'','mode'=>'','from'=>'','to'=>''])?>">Effacer les filtres</a><?php endif ?></p></div>
<div class="cl-actions"><a class="btn ghost dark" href="<?=$qs(['format'=>'csv'])?>">Exporter (CSV)</a><?php if(can('orders.deliver')||can('tracking.view')): ?><a class="btn ghost dark" href="?r=deliveries">Retraits au comptoir</a><?php endif ?>
<?php if($canCreate): ?><a class="btn" href="?r=delivery_notes&amp;new=1#new">+ Nouveau bon de livraison</a><?php endif ?></div></div>

<?php if($canCreate): ?><details class="card wide dl-new" id="new"<?=get('new')==='1'?' open':''?>>
<summary><span class="dl-new-t"><b>Nouveau bon de livraison</b><small>Choisissez la commande à livrer : un bon par remise, livraisons partielles possibles, jamais au-delà du commandé.</small></span></summary>
<?php if(!$orders): ?><p class="cf-none dl-none">Aucune commande prête à livrer : une commande doit être confirmée (ou en production, contrôle, prête) pour recevoir un bon.</p>
<?php else: ?><ul class="dl-orders">
<?php foreach($orders as $o): ?><li<?=$o['status']==='Prête'?' class="ready"':''?>><div><b><?=e(qnum($o))?></b><span><?=e($o['customer'])?></span></div>
 <span class="badge<?=$o['status']==='Prête'?' ok':''?>"><?=e($o['status'])?></span><small><?=(int)$o['nbl']?e($o['nbl']).' bon'.((int)$o['nbl']>1?'s':'').' déjà établi'.((int)$o['nbl']>1?'s':''):'Aucun bon'?></small>
 <a class="btn small<?=$o['status']==='Prête'?'':' ghost dark'?>" href="?r=delivery_new&amp;quote=<?=e($o['id'])?>">Établir le bon</a></li><?php endforeach ?>
</ul><?php endif ?>
<p class="dl-note">Aucune facture ni encaissement n’est créé par un bon de livraison.</p>
</details><?php endif ?>

<section class="card wide cl-card rq-bar dl-bar">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="delivery_notes"><?php if($st!==''): ?><input type="hidden" name="status" value="<?=e($st)?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="q" type="search" value="<?=e($s)?>" placeholder="N° BL, commande, client, réceptionnaire, adresse"></label>
 <label class="cl-owner"><span class="sr-only">Mode</span><select name="mode"><option value="">Livraisons et retraits</option><option value="livraison"<?=$mode==='livraison'?' selected':''?>>Livraison</option><option value="retrait"<?=$mode==='retrait'?' selected':''?>>Retrait</option></select></label>
 <label class="cl-owner rq-per"><span class="sr-only">Période</span><select name="period" data-period><option value="">Toutes les dates</option><?php foreach($periods as $k=>[,,$l]): ?><option value="<?=e($k)?>"<?=$perK===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?><option value="custom"<?=$perK==='custom'?' selected':''?>>Personnalisée…</option></select></label>
 <span class="rq-custom" data-period-dates<?=$perK==='custom'?'':' hidden'?>><label class="rq-date"><span class="sr-only">Du</span><input type="date" name="from" value="<?=e($from)?>" max="<?=e($t0)?>"></label><span aria-hidden="true">→</span><label class="rq-date"><span class="sr-only">Au</span><input type="date" name="to" value="<?=e($to)?>"></label></span>
 <button class="navy">Filtrer</button>
</form>
</section>

<section class="card wide cl-card dp-c sx-card" aria-labelledby="dl-t"><h2 class="sr-only" id="dl-t">Bons de livraison</h2>
<div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer par statut">
 <a href="<?=$qs(['status'=>''])?>"<?=$st===''?' class="on" aria-current="true"':''?>>En cours <span><?=e($nOpen)?></span></a>
 <?php foreach(DLV_LABELS as $k=>$l): if(in_array($k,$ARCH,true) || (!($counts[$k]??0) && $st!==$k)) continue; ?><a class="<?=e($chipCls[$k]??'')?><?=$st===$k?' on':''?>" href="<?=$qs(['status'=>$k])?>"<?=$st===$k?' aria-current="true"':''?>><?=e($l)?> <span><?=e($counts[$k]??0)?></span></a><?php endforeach ?>
 <a class="off<?=$st==='archives'?' on':''?>" href="<?=$qs(['status'=>'archives'])?>"<?=$st==='archives'?' aria-current="true"':''?>>Archivés <span><?=e($nArch)?></span></a>
 <a class="off<?=$st==='all'?' on':''?>" href="<?=$qs(['status'=>'all'])?>"<?=$st==='all'?' aria-current="true"':''?>>Tous <span><?=e($nAll)?></span></a>
</nav></div>
<?php if(!$rows): ?><div class="cl-empty"><b><?=$filtered||$st!==''?'Aucun bon de livraison pour ces filtres':'Aucun bon de livraison en cours'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':($canCreate?'Établissez un bon avec « + Nouveau bon de livraison ».':'Les bons de livraison apparaîtront ici.')?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list dl-list"><thead><tr><th>Bon<th>Client et commande<th>Mode<th>Livré / prévu<th>Réceptionnaire<th>Statut<th><span class="sr-only">Actions</span></tr></thead><tbody>
<?php foreach($rows as $d): $href='?r=delivery&amp;id='.e($d['id']); $pl=(int)$d['planned']; $dv=$d['delivered']!==null?(int)$d['delivered']:null; $pct=$pl>0&&$dv!==null?min(100,(int)round($dv*100/$pl)):0; ?><tr<?=$d['status']==='Brouillon'?' class="sx-wait"':''?>>
<td class="sx-no"><a href="<?=$href?>"><b><?=e($d['number'])?></b></a><small><?=e($dt($d['created_at']))?></small>
<td class="sx-who"><b><?=e($d['customer'])?></b><small><?php if($qAll || ($qOwn && in_array(uid(),[(int)$d['quser'],(int)$d['qassignee']],true))): ?><a href="?r=quote&amp;id=<?=e($d['quote_id'])?>"><?=e($d['qnum']??'#'.$d['quote_id'])?></a><?php else: ?><?=e($d['qnum']??'#'.$d['quote_id'])?><?php endif ?><?=$d['cphone']?' · '.e($d['cphone']):''?></small>
<td class="sx-req"><?=e($d['mode']==='retrait'?'Retrait':'Livraison')?><small><?=$d['planned_date']?'Prévu le '.e(date('d/m/Y',strtotime($d['planned_date']))):'Date à fixer'?><?=$d['mode']!=='retrait'&&$d['address']?' · '.e($d['address']):''?></small>
<td class="dl-prog"><b><?=$dv!==null?e($dv):'0'?> / <?=e($pl)?></b><progress class="dl-bar-p<?=$dv!==null&&$dv>=$pl&&$pl>0?' full':''?>" max="<?=e(max($pl,1))?>" value="<?=e(min($dv??0,max($pl,1)))?>" aria-label="<?=e($pct)?> % livré"></progress><small><?=$dv===null?'Rien encore remis':($dv>=$pl?'Tout livré':'Livraison partielle')?></small>
<td class="sx-req"><?=e($d['receiver']??'—')?><?php if($d['delivered_at']): ?><small>Livré le <?=e($dt($d['delivered_at']))?></small><?php elseif($d['driver']): ?><small>Livreur : <?=e($d['driver'])?></small><?php endif ?>
<td class="sx-st"><?=$badge($d['status'])?>
<td class="dl-act"><a class="dl-print" href="?r=delivery_note&amp;id=<?=e($d['id'])?>" title="Imprimer le bon <?=e($d['number'])?>"><?=$ic('<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/>')?><span>Imprimer</span></a><a class="dl-go" href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir le bon <?=e($d['number'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 200 bons les plus récents : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>
<script src="<?=e(asset('period.js'))?>" defer></script><script src="<?=e(asset('stack.js'))?>" defer></script>
