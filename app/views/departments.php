<?php /* Départements et services : listes responsives (plus de tableaux larges), création dans la colonne latérale (en bas sur mobile). Mêmes actions qu'avant : dept_create, dept_rename, dept_toggle, act_create, act_update, act_toggle. */
$toggle=fn($act,$x,$what)=>'<form method="post" class="dp-toggle">'.field().'<input type="hidden" name="action" value="'.$act.'"><input type="hidden" name="id" value="'.e($x['id']).'"><span class="badge '.($x['active']?'ok':'off').'">'.($x['active']?'Actif':'Inactif').'</span>'
 .'<button class="us-b '.($x['active']?'us-b-warn':'us-b-ok').'" aria-label="'.($x['active']?'Désactiver':'Activer').' '.$what.' '.e($x['name']).'">'.($x['active']?'Désactiver':'Activer').'</button></form>';
$nDept=count($depts); $nAct=count($acts); $onDept=count(array_filter($depts,fn($d)=>$d['active'])); $onAct=count(array_filter($acts,fn($x)=>$x['active']));
$users=array_sum(array_map(fn($d)=>(int)$d['users'],$depts));
$byDept=[]; foreach($acts as $x) $byDept[$x['department_id']][]=$x;
$activeDepts=array_values(array_filter($depts,fn($d)=>$d['active'])); ?>
<div class="page-head cl-head"><div><h1>Départements et services</h1><p class="cl-sub"><?=e($nDept)?> département<?=$nDept>1?'s':''?> · <?=e($nAct)?> service<?=$nAct>1?'s':''?></p></div>
<div class="cl-actions"><a class="btn ghost dark" href="#new-dept">+ Département</a><?php if($activeDepts): ?><a class="btn" href="#new-act">+ Service</a><?php endif ?></div></div>

<div class="row dp-kpis"><div class="card kpi"><span>Départements actifs</span><b><?=e($onDept)?></b><small>sur <?=e($nDept)?></small></div>
<div class="card kpi"><span>Services actifs</span><b><?=e($onAct)?></b><small>sur <?=e($nAct)?></small></div>
<div class="card kpi"><span>Utilisateurs affectés</span><b><?=e($users)?></b><small>à un département</small></div></div>

<div class="dp-layout">
<div class="dp-main">
 <section class="card dp-card" aria-labelledby="dp-t"><div class="dp-head"><h2 id="dp-t">Départements</h2><small class="muted">Renommez directement dans la liste.</small></div>
 <?php if(!$depts): ?><div class="cl-empty"><b>Aucun département</b><span>Créez le premier avec le formulaire « Nouveau département ».</span></div>
 <?php else: ?><ul class="dp-list">
 <?php foreach($depts as $d): ?><li class="dp-item<?=$d['active']?'':' dp-off'?>">
  <span class="dp-code"><?=e($d['code'])?></span>
  <form method="post" class="dp-edit"><?=field()?><input type="hidden" name="action" value="dept_rename"><input type="hidden" name="id" value="<?=e($d['id'])?>">
   <label class="dp-f"><span>Nom</span><input name="name" value="<?=e($d['name'])?>" required maxlength="120" aria-label="Nom du département <?=e($d['code'])?>"></label>
   <button class="us-b us-b-edit">Enregistrer</button></form>
  <span class="dp-stats"><span><b><?=e($d['users'])?></b> utilisateur<?=(int)$d['users']>1?'s':''?></span><span><b><?=e($d['acts'])?></b> service<?=(int)$d['acts']>1?'s':''?></span></span>
  <?=$toggle('dept_toggle',$d,'le département')?>
 </li><?php endforeach ?></ul><?php endif ?>
 </section>

 <section class="card dp-card" aria-labelledby="ds-t"><div class="dp-head"><h2 id="ds-t">Services</h2><small class="muted">Regroupés par département ; changez le nom ou le département puis enregistrez.</small></div>
 <?php if(!$acts): ?><div class="cl-empty"><b>Aucun service</b><span><?=$depts?'Ajoutez un service avec le formulaire « Nouveau service ».':'Créez d’abord un département.'?></span></div>
 <?php else: foreach($depts as $d): if(empty($byDept[$d['id']])) continue; ?>
  <h3 class="dp-group"><?=e($d['name'])?> <small><?=e(count($byDept[$d['id']]))?></small></h3>
  <ul class="dp-list">
  <?php foreach($byDept[$d['id']] as $x): ?><li class="dp-item dp-act<?=$x['active']?'':' dp-off'?>">
   <span class="dp-code"><?=e($x['code'])?></span>
   <form method="post" class="dp-edit"><?=field()?><input type="hidden" name="action" value="act_update"><input type="hidden" name="id" value="<?=e($x['id'])?>">
    <label class="dp-f"><span>Nom</span><input name="name" value="<?=e($x['name'])?>" required maxlength="120" aria-label="Nom du service <?=e($x['code'])?>"></label>
    <label class="dp-f"><span>Département</span><select name="department_id" aria-label="Département du service <?=e($x['code'])?>"><?php foreach($depts as $o): ?><option value="<?=e($o['id'])?>"<?=$o['id']==$x['department_id']?' selected':''?>><?=e($o['name'])?><?=$o['active']?'':' (inactif)'?></option><?php endforeach ?></select></label>
    <button class="us-b us-b-edit">Enregistrer</button></form>
   <?=$toggle('act_toggle',$x,'le service')?>
  </li><?php endforeach ?></ul>
 <?php endforeach; endif ?>
 </section>
</div>

<div class="dp-side" role="complementary" aria-label="Créer">
 <form method="post" class="card dp-new" id="new-dept"><h2>Nouveau département</h2><?=field()?><input type="hidden" name="action" value="dept_create">
  <label>Code <span class="req" aria-hidden="true">*</span> <small>(20 caractères max., en majuscules)</small><input name="code" maxlength="20" required autocapitalize="characters" placeholder="PROD"></label>
  <label>Nom <span class="req" aria-hidden="true">*</span><input name="name" required maxlength="120" placeholder="Production"></label>
  <button class="wide-btn">Créer le département</button></form>
 <?php if($activeDepts): ?><form method="post" class="card dp-new" id="new-act"><h2>Nouveau service</h2><?=field()?><input type="hidden" name="action" value="act_create">
  <label>Code <span class="req" aria-hidden="true">*</span> <small>(20 caractères max.)</small><input name="code" maxlength="20" required autocapitalize="characters" placeholder="CNC"></label>
  <label>Nom <span class="req" aria-hidden="true">*</span><input name="name" required maxlength="120" placeholder="Découpe CNC"></label>
  <label>Département <span class="req" aria-hidden="true">*</span><select name="department_id" required><?php foreach($activeDepts as $d): ?><option value="<?=e($d['id'])?>"><?=e($d['name'])?></option><?php endforeach ?></select></label>
  <button class="wide-btn">Créer le service</button></form>
 <?php elseif($depts): ?><p class="card notice">Activez un département pour pouvoir y créer un service.</p><?php endif ?>
</div>
</div>
