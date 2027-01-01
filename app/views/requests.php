<?php /* Demandes : liste de gestion (responsables : filtres, sélection, affectation et annulation groupées, export) ou tableau par statut ; onglet des clôturées.
   La création se fait sur les pages dédiées « Nouvelle demande » (r=request_new) et « Nouveau bon de production » (r=bp_new). Jamais de suppression : annulation tracée. */
$s=trim(get('s')); $mine=get('mine')==='1'; $dep=(int)get('department'); $agF=$seeAll?get('agent'):''; if($agF!=='none') $agF=(int)$agF?(string)(int)$agF:'';
$filtered=$s!==''||$mine||$dep||$agF!==''||$from||$to;
$cur=['s'=>$s,'department'=>$dep?:'','mine'=>$mine?'1':'','agent'=>$agF,'closed'=>$closed?'1':'','view'=>!$closed&&in_array(get('view'),['list','board'],true)?get('view'):'','status'=>$st,'sort'=>$sort==='recent'?'':$sort,'from'=>$from,'to'=>$to,'p'=>''];
/* Période (date de création) : raccourci reconnu d'après Du / Au, sinon « Personnalisée » */
$t0=date('Y-m-d'); $periods=request_periods(); $perK='';
if($from||$to){ $perK='custom'; foreach($periods as $k=>[$a,$b]) if($from===$a && $to===$b){ $perK=$k; break; } }
$qs=fn(array $x)=>'?r=requests'.(($q=http_build_query(array_filter(array_merge($cur,$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):'');
$ini=function(?string $n){ $w=preg_split('/\s+/u',trim((string)$n))?:['?']; return mb_strtoupper(mb_substr($w[0]??'?',0,1).(count($w)>1?mb_substr(end($w),0,1):'')); };
$age=function(string $d){ $days=(int)floor((strtotime(date('Y-m-d'))-strtotime(substr($d,0,10)))/86400); return $days<=0?'aujourd’hui':($days===1?'hier':($days<31?"il y a $days jours":'le '.date('d/m/Y',strtotime($d)))); };
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>';
$tabSts=$closed?array_values(array_diff(REQ_STATUSES,REQ_OPEN)):REQ_OPEN;
$nOpen=array_sum(array_intersect_key($counts,array_flip(REQ_OPEN))); $nTab=array_sum(array_intersect_key($counts,array_flip($tabSts)));
$more=count($rows)>300; $rows=array_slice($rows,0,300);
$fiche=has_request_fiche();
$stCls=['Nouvelle'=>'st-new','Affectée'=>'st-assigned','En étude'=>'st-study','Devis élaboré'=>'st-quote','Gagnée'=>'ok','Perdue'=>'off','Annulée'=>'']; ?>
<div class="page-head cl-head"><div><h1>Demandes et opportunités</h1><p class="cl-sub"><?=$closed?e($nTab).' demande'.($nTab>1?'s':'').' clôturée'.($nTab>1?'s':''):e($nOpen).' demande'.($nOpen>1?'s':'').' en cours'?><?=$from||$to?' · créées '.($from?'du '.e(date('d/m/Y',strtotime($from))).' ':'').($to?'au '.e(date('d/m/Y',strtotime($to))):'jusqu’à aujourd’hui'):''?><?php if($filtered): ?> · <a class="rq-reset" href="<?=$qs(['s'=>'','department'=>'','mine'=>'','agent'=>'','status'=>'','from'=>'','to'=>''])?>">Effacer les filtres</a><?php endif ?></p></div>
<div class="cl-actions"><?php if($seeAll): ?><a class="btn ghost dark" href="<?=$qs(['format'=>'csv'])?>">Exporter (CSV)</a><?php endif ?>
<?php if(can('requests.create') && $fiche): ?><a class="btn ghost dark" href="?r=bp_new">+ Bon de production</a><?php endif ?>
<?php if(can('requests.create')): ?><a class="btn" href="?r=request_new">+ Nouvelle demande</a><?php endif ?></div></div>

<section class="card wide cl-card rq-bar">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="requests"><?php foreach(['closed','view','status','sort'] as $k) if($cur[$k]!==''): ?><input type="hidden" name="<?=$k?>" value="<?=e($cur[$k])?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="s" type="search" value="<?=e($s)?>" placeholder="Objet, client, téléphone"></label>
 <label class="cl-owner"><span class="sr-only">Département</span><select name="department"><option value="">Tous les départements</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"<?=$dep===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
 <?php if($handlers): ?><label class="cl-owner"><span class="sr-only">Agent</span><select name="agent"><option value="">Tous les agents</option><option value="none"<?=$agF==='none'?' selected':''?>>Non affectées</option><?php foreach($handlers as $id=>$n): ?><option value="<?=e($id)?>"<?=$agF===(string)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
 <label class="cl-owner rq-per"><span class="sr-only">Période de création</span><select name="period" data-period><option value="">Toutes les dates</option><?php foreach($periods as $k=>[,,$l]): ?><option value="<?=e($k)?>"<?=$perK===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?><option value="custom"<?=$perK==='custom'?' selected':''?>>Personnalisée…</option></select></label>
 <span class="rq-custom" data-period-dates<?=$perK==='custom'?'':' hidden'?>><label class="rq-date"><span class="sr-only">Du</span><input type="date" name="from" value="<?=e($from)?>"  max="<?=e($t0)?>"></label><span aria-hidden="true">→</span><label class="rq-date"><span class="sr-only">Au</span><input type="date" name="to" value="<?=e($to)?>"></label></span>
 <label class="check rq-mine"><input type="checkbox" name="mine" value="1"<?=$mine?' checked':''?>> Mes dossiers</label>
 <button class="navy">Filtrer</button>
</form>
<div class="rq-nav"><nav class="cl-tabs" aria-label="État des demandes"><a href="<?=$qs(['closed'=>'','status'=>''])?>"<?=!$closed?' class="on" aria-current="true"':''?>>En cours</a><a href="<?=$qs(['closed'=>'1','status'=>'','view'=>''])?>"<?=$closed?' class="on" aria-current="true"':''?>>Clôturées</a></nav>
<?php if(!$closed): ?><div class="rq-views" role="group" aria-label="Affichage"><a href="<?=$qs(['view'=>'list','status'=>''])?>"<?=$view==='list'?' class="on" aria-current="true"':''?>><?=$ic('<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>')?>Liste</a><a href="<?=$qs(['view'=>'board','status'=>'','sort'=>''])?>"<?=$view==='board'?' class="on" aria-current="true"':''?>><?=$ic('<rect x="3" y="4" width="5" height="16" rx="1"/><rect x="10" y="4" width="5" height="11" rx="1"/><rect x="17" y="4" width="4" height="7" rx="1"/>')?>Tableau</a></div><?php endif ?></div>
</section>
<script src="<?=e(asset('period.js'))?>" defer></script><script src="<?=e(asset('requests.js'))?>" defer></script>

<?php if($view==='list'): ?>
<section class="card wide cl-card rq-listcard">
 <div class="rq-listhead"><nav class="rq-chips" aria-label="Filtrer par statut"><a href="<?=$qs(['status'=>''])?>"<?=$st===''?' class="on" aria-current="true"':''?>>Toutes <span><?=e($nTab)?></span></a>
 <?php foreach($tabSts as $t): ?><a class="<?=e($stCls[$t])?><?=$st===$t?' on':''?>" href="<?=$qs(['status'=>$t])?>"<?=$st===$t?' aria-current="true"':''?>><?=e($t)?> <span><?=e($counts[$t]??0)?></span></a><?php endforeach ?></nav>
 <form method="get" class="rq-sort"><input type="hidden" name="r" value="requests"><?php foreach(['s','department','mine','agent','closed','view','status','from','to'] as $k) if($cur[$k]!==''): ?><input type="hidden" name="<?=$k?>" value="<?=e($cur[$k])?>"><?php endif ?>
  <label>Trier par <select name="sort" data-autosubmit><option value="recent">Plus récentes</option><option value="old"<?=$sort==='old'?' selected':''?>>Plus anciennes</option><?php if($fiche): ?><option value="due"<?=$sort==='due'?' selected':''?>>Délai le plus proche</option><?php endif ?></select></label><button class="ghost dark small" data-autosubmit-btn>Trier</button></form></div>

 <?php if($canBulk && $list): ?><form method="post" id="rq-bulk" class="rq-bulk" data-bulk><button type="submit" disabled hidden tabindex="-1" aria-hidden="true"></button><?=field()?><input type="hidden" name="back" value="<?=e(ltrim($backQs(http_build_query(array_filter(array_merge($cur,['p'=>$page>1?(string)$page:'']),fn($v)=>$v!==''))),'&'))?>">
  <p class="rq-bulk-n"><b data-bulk-n>0</b> sélectionnée(s)<span class="sr-only" aria-live="polite" data-bulk-live></span></p>
  <div class="rq-bulk-g"><label><span class="sr-only">Affecter à</span><select name="assigned_to"><option value="0">Affecter à…</option><?php foreach($agents as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
  <label><span class="sr-only">Département</span><select name="department_id"><option value="0">Même département</option><?php foreach($depts as $id=>$n): ?><option value="<?=e($id)?>"><?=e($n)?></option><?php endforeach ?></select></label>
  <button class="navy small" name="action" value="bulk_assign" data-bulk-btn>Affecter</button></div>
  <div class="rq-bulk-g"><label><span class="sr-only">Motif d’annulation</span><input name="reason" maxlength="255" placeholder="Motif d’annulation" data-bulk-reason></label>
  <button class="ghost dark small" name="action" value="bulk_cancel" data-bulk-btn data-bulk-cancel>Annuler la sélection</button></div>
 </form><?php endif ?>

 <?php if(!$list): ?><div class="cl-empty"><b>Aucune demande<?=$closed?' clôturée':''?><?=$filtered||$st?' pour ces filtres':''?></b><span><?=$closed?'Les demandes gagnées, perdues ou annulées apparaissent ici.':'Les nouvelles demandes saisies à l’accueil ou par les commerciaux apparaissent ici.'?></span></div>
 <?php else: ?><div class="scroll"><table class="cl-table rq-list"><thead><tr>
  <?php if($canBulk): ?><th class="rq-ck"><input type="checkbox" data-check-all aria-label="Tout sélectionner sur cette page"><?php endif ?>
  <th>Demande<th>Client<th>Objet<th>Affectation<th>Statut<?php if($fiche): ?><th>Délai<?php endif ?><?php if($amounts): ?><th class="num">Estimation<?php endif ?><th><span class="sr-only">Actions</span></tr></thead><tbody>
 <?php foreach($list as $x): $href='?r=request&amp;id='.e($x['id']); $isBp=$fiche&&request_has_fiche($x); $isOpen=in_array($x['status'],REQ_OPEN,true); [$dl,$dc]=$isBp&&$isOpen?due_delay($x['due_date']??null):['','']; ?><tr>
  <?php if($canBulk): ?><td class="rq-ck"><?php if($isOpen): ?><input type="checkbox" name="ids[]" value="<?=e($x['id'])?>" form="rq-bulk" data-check aria-label="Sélectionner la demande #<?=e($x['id'])?>"><?php endif ?><?php endif ?>
  <td class="rq-no"><a href="<?=$href?>"><b>#<?=e($x['id'])?></b></a><small><?=e(date('d/m/Y',strtotime($x['created_at'])))?></small>
  <td class="rq-cl"><span class="rq-cust"><span class="cl-av" aria-hidden="true"><?=e($ini($x['customer']))?></span><span class="rq-cn"><b><?=e($x['customer'])?></b><?php if($x['phone']): ?><small><?=e($x['phone'])?></small><?php endif ?></span></span>
  <td class="rq-obj"><?=e($x['subject'])?><?php if($x['activity']||$isBp): ?><span class="rq-meta"><?php if($isBp): ?><span class="rq-tag bp">Bon de production</span><?php endif ?><?php if($x['activity']): ?><span class="rq-tag"><?=e($x['activity'])?></span><?php endif ?></span><?php endif ?>
  <td class="rq-aff"><?php if($x['assignee']): ?><?=e($x['assignee'])?><?php else: ?><span class="rq-none">Non affectée</span><?php endif ?><small><?=e($x['dept']??'Sans département')?></small>
  <td class="rq-st"><span class="badge <?=e($stCls[$x['status']]??'')?>"><?=e($x['status'])?></span>
  <?php if($fiche): ?><td class="rq-dl"><?php if($dl): ?><span class="pr-delay <?=e($dc)?>"><?=e($dl)?></span><?php elseif($x['due_date']??null): ?><?=e(date('d/m/Y',strtotime($x['due_date'])))?><?php else: ?><span class="rq-nodl">—</span><?php endif ?><?php endif ?>
  <?php if($amounts): ?><td class="num rq-amt2"><?=$x['estimate']?fcfa($x['estimate']):'—'?><?php endif ?>
  <td class="rq-acts"><?php if(request_can_edit($x)): ?><a href="?r=request_edit&amp;id=<?=e($x['id'])?>" title="Modifier" aria-label="Modifier la demande #<?=e($x['id'])?>"><?=$ic('<path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/>')?></a><?php endif ?><a href="<?=$href?>" title="Ouvrir" aria-label="Ouvrir la demande #<?=e($x['id'])?>"><?=$ic('<path d="m9 6 6 6-6 6"/>')?></a></tr>
 <?php endforeach ?></tbody></table></div>
 <?php if($pages>1): ?><nav class="rq-pager" aria-label="Pages"><?php if($page>1): ?><a class="btn ghost dark small" href="<?=$qs(['p'=>$page-1])?>">← Précédente</a><?php endif ?>
  <span>Page <?=e($page)?> sur <?=e($pages)?> · <?=e($total)?> demande<?=$total>1?'s':''?></span><?php if($page<$pages): ?><a class="btn ghost dark small" href="<?=$qs(['p'=>$page+1])?>">Suivante →</a><?php endif ?></nav>
 <?php else: ?><p class="rq-pager"><span><?=e($total)?> demande<?=$total>1?'s':''?></span></p><?php endif ?>
 <?php endif ?></section>

<?php else: ?><div class="rq-board">
<?php foreach(REQ_OPEN as $col_st): $col=array_filter($rows,fn($x)=>$x['status']===$col_st); ?><?php $hid='rq-h-'.substr(md5($col_st),0,6); $tot=$counts[$col_st]??count($col); ?><section class="rq-col <?=e($stCls[$col_st])?>" aria-labelledby="<?=$hid?>"><h2 id="<?=$hid?>"><?=e($col_st)?> <span class="rq-n"><?=e($tot)?><span class="sr-only"> demande<?=$tot>1?'s':''?></span></span></h2>
 <?php if($tot>count($col)): ?><p class="rq-empty">Seules les <?=e(count($col))?> plus récentes sont affichées : affinez la recherche.</p><?php endif ?>
 <?php if(!$col): ?><p class="rq-empty">Aucune demande</p><?php endif ?>
 <?php foreach($col as $x): ?><a class="rq-card" href="?r=request&amp;id=<?=e($x['id'])?>"><span class="rq-top"><b>#<?=e($x['id'])?></b><span><?=e($age($x['created_at']))?></span></span>
  <span class="rq-subj"><?=e($x['subject'])?></span>
  <span class="rq-cust"><span class="cl-av" aria-hidden="true"><?=e($ini($x['customer']))?></span><span class="rq-cn"><?=e($x['customer'])?></span></span>
  <span class="rq-meta"><?php if($x['dept']): ?><span class="rq-tag"><?=e($x['dept'])?></span><?php endif ?><?php if($x['activity']): ?><span class="rq-tag"><?=e($x['activity'])?></span><?php endif ?>
  <span class="rq-who<?=$x['assignee']||$col_st==='Nouvelle'?'':' none'?>"><?=e($x['assignee']??'Non affectée')?></span><?php if($amounts&&$x['estimate']): ?><span class="rq-amt"><?=fcfa($x['estimate'])?></span><?php endif ?></span></a>
 <?php endforeach ?></section><?php endforeach ?></div>
<?php if($more): ?><p class="cl-more">Affichage limité aux 300 dernières demandes : affinez la recherche.</p><?php endif ?>
<?php endif ?>
