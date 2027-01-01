<?php /* Bons de sortie (017) : demandes de sortie (workflow, puces par statut) et registre des bons émis (onglet du magasin) ; chaque bon ouvre sa version imprimable / PDF.
   Filtres communs : recherche, service demandeur, période de création (raccourcis ou dates). Aucune action ici hors création : validation, préparation et sortie se font sur la demande. */
$bCls=['Refusée'=>' off','Servie'=>' ok','Clôturée'=>' ok'];
$badge=fn($s)=>'<span class="badge'.($bCls[$s]??'').'">'.e(sr_label($s)).'</span>';
$chipCls=['Brouillon'=>'off','Demandée'=>'st-new','Validée'=>'st-assigned','En préparation'=>'st-study','Servie'=>'ok'];
$OPEN=['Brouillon','Demandée','Validée','En préparation','Servie'];
$nOpen=array_sum(array_intersect_key($counts,array_flip($OPEN))); $nArch=($counts['Clôturée']??0)+($counts['Refusée']??0); $nAll=array_sum($counts);
$wait=$counts['Demandée']??0; $todo=($counts['Validée']??0)+($counts['En préparation']??0);
$t0=date('Y-m-d'); $periods=request_periods(); $perK='';
if($from||$to){ $perK='custom'; foreach($periods as $k=>[$a,$b]) if($from===$a && $to===$b){ $perK=$k; break; } }
$filtered=$s!==''||$dep||$from||$to;
$curF=['q'=>$s,'department'=>$dep?:'','from'=>$from,'to'=>$to,'tab'=>$tab==='bons'?'bons':'','status'=>$st];
$qs=fn(array $x)=>'?r=stock_exits'.(($q=http_build_query(array_filter(array_merge($curF,$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$dt=fn(string $v)=>date('d/m/Y H:i',strtotime($v));
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>';
$go=$ic('<path d="m9 6 6 6-6 6"/>');
$list=$tab==='bons'?$rows:$requests; $more=count($list)>200; $list=array_slice($list,0,200); ?>
<div class="page-head cl-head"><div><h1>Bons de sortie</h1><p class="cl-sub"><?=e($nOpen)?> demande<?=$nOpen>1?'s':''?> en cours<?=$wait?' · '.e($wait).' en attente de validation':''?><?=$todo?' · '.e($todo).' à servir par le magasin':''?><?php if($from||$to): ?> · créées <?=$from?'du '.e(date('d/m/Y',strtotime($from))).' ':''?><?=$to?'au '.e(date('d/m/Y',strtotime($to))):'jusqu’à aujourd’hui'?><?php endif ?><?php if($filtered): ?> · <a class="rq-reset" href="<?=$qs(['q'=>'','department'=>'','from'=>'','to'=>''])?>">Effacer les filtres</a><?php endif ?></p></div>
<div class="cl-actions"><?php if($full): ?><a class="btn ghost dark" href="<?=$qs(['format'=>'csv'])?>">Exporter (CSV)</a><?php endif ?>
<?php if($canCreate): ?><a class="btn" href="?r=stock_exits&amp;new=1#new">+ Nouvelle demande de sortie</a><?php endif ?></div></div>
<?php if($nav) require __DIR__.'/_stock_nav.php'; ?>

<?php if($canCreate): ?><details class="card wide paper-form sx-new" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Nouvelle demande de sortie</b> <small>articles ou matériel du magasin, pour un agent, un particulier ou une institution</small></summary>
<div class="sx-new-body"><form method="post" class="sx-new-form"><?=field()?><input type="hidden" name="action" value="create">
<?php $fv=[]; require __DIR__.'/_stock_request_form.php'; ?>
<div class="visit-actions sx-new-actions"><a class="btn ghost dark" href="?r=stock_exits">Annuler</a><button name="submit" value="0" class="ghost dark">Enregistrer le brouillon</button><button name="submit" value="1" class="navy">Soumettre pour validation</button></div></form>
<div class="sx-side" role="note" aria-labelledby="sx-circ"><h3 id="sx-circ">Circuit de la demande</h3>
 <ol class="sx-flow"><li class="on"><b>Demande</b><small>Vous décrivez le besoin ; un brouillon reste modifiable.</small></li>
 <li><b>Validation</b><small>Un responsable fixe les quantités autorisées ou refuse avec un motif.</small></li>
 <li><b>Préparation</b><small>Le magasin prépare les articles.</small></li>
 <li><b>Sortie</b><small>Bon de sortie BS émis : le stock est déduit à ce moment-là seulement.</small></li></ol>
 <p class="sx-side-note">Vous ne pouvez pas valider votre propre demande.</p></div>
</div></details><?php endif ?>

<section class="card wide cl-card rq-bar">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="stock_exits"><?php foreach(['tab','status'] as $k) if($curF[$k]!==''): ?><input type="hidden" name="<?=$k?>" value="<?=e($curF[$k])?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="q" type="search" value="<?=e($s)?>" placeholder="N° DM ou BS, bénéficiaire, bon de production, motif"></label>
 <label class="cl-owner"><span class="sr-only">Service demandeur</span><select name="department"><option value="">Tous les services</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"<?=$dep===(int)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
 <label class="cl-owner rq-per"><span class="sr-only">Période de création</span><select name="period" data-period><option value="">Toutes les dates</option><?php foreach($periods as $k=>[,,$l]): ?><option value="<?=e($k)?>"<?=$perK===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?><option value="custom"<?=$perK==='custom'?' selected':''?>>Personnalisée…</option></select></label>
 <span class="rq-custom" data-period-dates<?=$perK==='custom'?'':' hidden'?>><label class="rq-date"><span class="sr-only">Du</span><input type="date" name="from" value="<?=e($from)?>" max="<?=e($t0)?>"></label><span aria-hidden="true">→</span><label class="rq-date"><span class="sr-only">Au</span><input type="date" name="to" value="<?=e($to)?>"></label></span>
 <button class="navy">Filtrer</button>
</form>
<?php if($full): ?><nav class="cl-tabs" aria-label="Registre"><a href="<?=$qs(['tab'=>'','status'=>''])?>"<?=$tab==='demandes'?' class="on" aria-current="true"':''?>>Demandes de sortie</a><a href="<?=$qs(['tab'=>'bons','status'=>''])?>"<?=$tab==='bons'?' class="on" aria-current="true"':''?>>Bons émis <span class="sx-n"><?=e($nExits)?></span></a></nav><?php endif ?>
</section>

<?php if($tab==='demandes'): ?>
<section class="card wide cl-card dp-c sx-card" aria-labelledby="sx-t"><h2 class="sr-only" id="sx-t">Demandes de sortie<?=$full?'':' (mes demandes)'?></h2>
<div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer par statut">
 <a href="<?=$qs(['status'=>''])?>"<?=$st===''?' class="on" aria-current="true"':''?>>En cours <span><?=e($nOpen)?></span></a>
 <?php foreach($OPEN as $k): if(!($counts[$k]??0) && $st!==$k) continue; ?><a class="<?=e($chipCls[$k])?><?=$st===$k?' on':''?>" href="<?=$qs(['status'=>$k])?>"<?=$st===$k?' aria-current="true"':''?>><?=e(sr_label($k))?> <span><?=e($counts[$k]??0)?></span></a><?php endforeach ?>
 <a class="off<?=$st==='archives'?' on':''?>" href="<?=$qs(['status'=>'archives'])?>"<?=$st==='archives'?' aria-current="true"':''?>>Archivées <span><?=e($nArch)?></span></a>
 <?php foreach(['Refusée','Clôturée'] as $k): if(!($counts[$k]??0) && $st!==$k) continue; ?><a class="off<?=$st===$k?' on':''?>" href="<?=$qs(['status'=>$k])?>"<?=$st===$k?' aria-current="true"':''?>><?=e(sr_label($k))?> <span><?=e($counts[$k]??0)?></span></a><?php endforeach ?>
 <a class="off<?=$st==='all'?' on':''?>" href="<?=$qs(['status'=>'all'])?>"<?=$st==='all'?' aria-current="true"':''?>>Toutes <span><?=e($nAll)?></span></a>
</nav><?php if(!$full): ?><small class="muted">Vos demandes<?=dept_mine()?' et celles de votre département':''?></small><?php endif ?></div>
<?php if(!$list): ?><div class="cl-empty"><b><?=$filtered||$st!==''?'Aucune demande pour ces filtres':'Aucune demande de sortie en cours'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':($canCreate?'Créez une demande avec « + Nouvelle demande de sortie ».':'Les demandes de sortie apparaîtront ici.')?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list"><thead><tr><th>Demande<th>Bénéficiaire<th>Demandeur<th>Articles et motif<th>Statut<th>Bon<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($list as $m): $href='?r=stock_request&amp;id='.e($m['id']); ?><tr<?=$m['status']==='Demandée'?' class="sx-wait"':''?>>
<td class="sx-no"><a href="<?=$href?>"><b><?=e($m['number'])?></b></a><small><?=e($dt($m['created_at']))?></small>
<td class="sx-who"><b><?=e($m['beneficiary']??($m['pnum']?'Production '.$m['pnum']:'—'))?></b><?=$m['beneficiary_category']?'<small>'.e($m['beneficiary_category']).'</small>':''?>
<td class="sx-req"><?=e($m['requester'])?><small><?=e($m['dept']??'Sans service')?><?=$m['pnum']?' · '.e($m['pnum']):''?></small>
<td class="sx-items"><?=e($m['items']??'')?><small class="sx-why"><?=e($m['reason'])?></small><td class="sx-st"><?=$badge($m['status'])?>
<td class="sx-bon"><?php if($m['xid']): ?><a href="?r=stock_exit&amp;id=<?=e($m['xid'])?>"><?=e($m['xnum']??'Voir le bon')?></a><?php else: ?><span class="muted">—</span><?php endif ?>
<td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la demande <?=e($m['number'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 200 demandes les plus récentes : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>

<?php else: ?>
<section class="card wide cl-card dp-c sx-card" aria-labelledby="sx-b"><div class="dp-head"><h2 id="sx-b">Bons de sortie émis</h2><small class="muted"><?=e($nExits)?> bon<?=$nExits>1?'s':''?><?=$filtered?' pour ces filtres':''?> · le plus récent en premier</small></div>
<?php if(!$list): ?><div class="cl-empty"><b><?=$filtered?'Aucun bon pour ces filtres':'Aucun bon de sortie émis'?></b><span><?=$filtered?'Modifiez ou effacez les filtres.':'Un bon BS est émis à chaque sortie effective du magasin.'?></span></div>
<?php else: ?><div class="scroll"><table class="cl-table dp-stack sx-list"><thead><tr><th>Bon<th>Doit<th>Demande<th>Articles<th>Motif<th>Délivré par<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($list as $x): $href='?r=stock_exit&amp;id='.e($x['id']); ?><tr>
<td class="sx-no"><a href="<?=$href?>"><b><?=e($x['number'])?></b></a><small><?=e($dt($x['created_at']))?></small>
<td class="sx-who"><b><?=e(($x['beneficiary']??'')?:'—')?></b><?=($x['beneficiary_category']??'')?'<small>'.e($x['beneficiary_category']).'</small>':''?>
<td class="sx-req"><?php if($x['request_id']): ?><a href="?r=stock_request&amp;id=<?=e($x['request_id'])?>"><?=e($x['rnum']??'Demande')?></a><?php else: ?>—<?php endif ?><small><?=e($x['dept']??'Sans service')?><?=$x['pnum']?' · '.e($x['pnum']):''?></small>
<td class="sx-items"><?=e($x['items']??'')?><td class="sx-why"><?=e($x['justification'])?><td class="sx-by"><?=e($x['issuer'])?>
<td class="cl-go"><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir le bon <?=e($x['number'])?>"><?=$go?></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 200 bons les plus récents : affinez les filtres.</p><?php endif ?><?php endif ?>
</section>
<?php endif ?>
<script src="<?=e(asset('period.js'))?>" defer></script><script src="<?=e(asset('stack.js'))?>" defer></script><script src="<?=e(asset('forms.js'))?>" defer></script><script src="<?=e(asset('stock_form.js'))?>" defer></script>
