<?php /* Clients : liste filtrable du périmètre. La création se fait sur les pages dédiées « Nouvelle fiche client » (r=customer_new) et « Nouveau bon de production » (r=bp_new). */
$more=count($list)>300; $list=array_slice($list,0,300); /* 301 lignes lues : la 301e indique seulement qu'il y en a d'autres */
$s=trim(get('s')); $kind=get('kind'); $nAll=(int)($stats['n']??0); $nCli=(int)($stats['clients']??0);
$filtered=$s!==''||in_array($kind,['client','prospect'],true)||(int)get('owner');
$ini=function(string $n){ $w=preg_split('/\s+/u',trim($n))?:['?']; return mb_strtoupper(mb_substr($w[0],0,1).(count($w)>1?mb_substr(end($w),0,1):'')); };
$day=function(?string $d){ if(!$d) return '—'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui '.date('H:i',$t):date('d/m/Y',$t); };
$qs=fn(array $x)=>'?r=customers'.(($q=http_build_query(array_filter(array_merge(['s'=>$s,'owner'=>get('owner')],$x),fn($v)=>$v!==''&&$v!==null)))?'&amp;'.e($q):''); ?>
<div class="page-head cl-head"><div><h1>Clients et prospects</h1><p class="cl-sub"><?=e($nAll)?> fiche<?=$nAll>1?'s':''?> · <?=e($nCli)?> client<?=$nCli>1?'s':''?> · <?=e($nAll-$nCli)?> prospect<?=$nAll-$nCli>1?'s':''?></p></div>
<div class="cl-actions"><?php if($bpForm): ?><a class="btn ghost dark" href="?r=bp_new">+ Bon de production</a><?php endif ?><?php if($canNew): ?><a class="btn" href="?r=customer_new">+ Nouvelle fiche client</a><?php endif ?></div></div>
<?php if(has_persons() && $manage && ($nc=(int)q("SELECT COUNT(*) FROM customers c WHERE c.phone IS NOT NULL AND TRIM(c.phone)<>'' AND NOT EXISTS(SELECT 1 FROM person_phones pp WHERE pp.person_id=c.person_id)".in_scope('c.agency_id')[0],in_scope('c.agency_id')[1])->fetchColumn())): ?><p class="notice"><?=e($nc)?> fiche(s) avec un numéro à vérifier (doublon ou format invalide) – <a href="?r=phone_conflicts">résoudre</a></p><?php endif ?>

<section class="card wide cl-card">
<form method="get" class="cl-tools" role="search"><input type="hidden" name="r" value="customers"><?php if($kind!==''): ?><input type="hidden" name="kind" value="<?=e($kind)?>"><?php endif ?>
 <label class="cl-search"><span class="sr-only">Recherche</span><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input name="s" type="search" value="<?=e($s)?>" placeholder="Nom, téléphone, e-mail, société" autofocus></label>
 <?php if($manage): ?><label class="cl-owner"><span class="sr-only">Responsable</span><select name="owner"><option value="">Tous les responsables</option><?php foreach($owners as $id=>$n): ?><option value="<?=e($id)?>"<?=(int)get('owner')===$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><?php endif ?>
 <button class="navy">Rechercher</button>
 <?php if($filtered): ?><a class="cl-reset" href="?r=customers">Effacer les filtres</a><?php endif ?>
</form>
<nav class="cl-tabs" aria-label="Type de fiche"><?php foreach([''=>'Tous','client'=>'Clients','prospect'=>'Prospects'] as $k=>$l): ?><a href="<?=$qs(['kind'=>$k])?>"<?=$kind===$k||($k===''&&!in_array($kind,['client','prospect'],true))?' class="on" aria-current="true"':''?>><?=e($l)?></a><?php endforeach ?>
 <span class="cl-count"><?=e(count($list))?><?=$more?'+':''?> résultat<?=count($list)>1?'s':''?><?=$s!==''?' pour « '.e($s).' »':''?></span></nav>
<?php if(!$list): ?><div class="cl-empty"><b><?=$s!==''?'Aucune fiche pour « '.e($s).' »':($filtered?'Aucune fiche pour ces filtres':'Aucune fiche client pour le moment')?></b>
 <span><?=$s!==''?'Vérifiez l’orthographe ou cherchez par numéro de téléphone.':'Les fiches créées dans votre agence apparaîtront ici.'?></span>
 <?php if($canNew): ?><a class="btn small navy" href="?r=customer_new<?=$s!==''?'&amp;s='.e(rawurlencode($s)):''?>">+ Créer la fiche<?=$s!==''?' « '.e($s).' »':''?></a><?php endif ?></div>
<?php else: ?><div class="scroll"><table class="cl-table cl-list"><thead><tr><th>Client<th>Téléphone<th>Type<th>Responsable<?php if($seeQuotes): ?><th class="num">Devis<?php endif ?><?php if($amounts&&$seeQuotes): ?><th class="num"><abbr title="Affaires gagnées">Gagné</abbr><?php endif ?><th class="cl-h-last">Dernier contact<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
<?php foreach($list as $c): $href='?r=customer&amp;id='.e($c['id']); ?><tr><td><a class="cl-who" href="<?=$href?>"><span class="cl-av" aria-hidden="true"><?=e($ini($c['name']))?></span><span><b><?=e($c['name'])?></b><?=$c['company']?'<small>'.e($c['company']).'</small>':''?></span></a>
<td class="cl-ph"><?=e($c['phone']?:'—')?><td><span class="badge <?=$c['kind']==='client'?'ok':''?>"><?=e(ucfirst($c['kind']))?></span><td><?=e($c['owner']??'—')?><?php if($seeQuotes): ?><td class="num"><?=e($c['nq'])?><?php endif ?><?php if($amounts&&$seeQuotes): ?><td class="num"><?=fcfa($c['won'])?><?php endif ?><td class="cl-last"><?=e($day($c['last']))?><td class="cl-go"><a href="<?=$href?>" aria-label="Ouvrir le dossier de <?=e($c['name'])?>"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a></tr><?php endforeach ?>
</tbody></table></div><?php if($more): ?><p class="cl-more">Affichage limité aux 300 premières fiches : affinez la recherche.</p><?php endif ?><?php endif ?>
</section>
