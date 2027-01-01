<?php /* Rubriques de la fiche de transmission de travaux (création et modification d'un bon, demande saisie à l'accueil) : $fv = valeurs actuelles ;
   $infoName : champ des « informations et détails » (instructions du bon, details de la demande). */
$infoName=$infoName??'instructions'; $infoMax=$infoName==='details'?2000:5000;
$fv=$fv??[]; $sel=array_filter(explode(',',(string)($fv['work_types']??''))); $u=fn($k)=>($fv[$k]??'cm')==='m'?'m':'cm';
/* $steps (page « Nouveau bon de production ») : étape du formulaire pas à pas de chaque rubrique (même numérotation que le papier).
   Les tâches s'y choisissent dans le catalogue des travaux cochés, chacune avec son format ou sa mesure et son nombre ; le total remplit la rubrique 4. */
$stepMode=!empty($steps); $st=fn(int $n)=>$stepMode?' data-step="'.$n.'"':''; ?>
<input type="hidden" name="fiche" value="1"><fieldset class="fiche"<?=$st(2)?>><legend><span class="fiche-no">2</span> Travaux</legend><div class="chips">
<?php foreach(prod_work_types() as $t): ?><label class="chip"><input type="checkbox" name="work_types[]" value="<?=e($t)?>"<?=in_array($t,$sel,true)?' checked':''?>><span><?=e($t)?></span></label><?php endforeach ?></div></fieldset>
<fieldset class="fiche"<?=$st(3)?>><legend><span class="fiche-no">3</span> Tâches à exécuter</legend>
<?php if($stepMode): $tkv=[]; foreach((is_array($fv['tk']??null)?$fv['tk']:[]) as $o) if(is_array($o) && is_string($o['k']??null)) $tkv[$o['k']]=$o; $i=0;   // saisie conservée après un refus, retrouvée par tâche ?><div class="bp-tk-list" data-tk-list>
<p class="bp-tk-empty" data-tk-empty hidden><small>Aucune tâche proposée pour ces travaux : décrivez-les ci-dessous.</small></p>
<?php foreach(prod_task_catalog() as $type=>$tasks): if(!$tasks) continue; ?><div class="bp-tk-group" data-tk-type="<?=e($type)?>"><p class="bp-tk-type"><?=e($type)?></p>
<?php foreach($tasks as $tk): $key=$type.'|'.$tk['label']; $o=$tkv[$key]??[]; $on=$o!==[]; $nm=fn($c)=>'tk['.$i.']['.$c.']'; $fmt=$o['f']??'';
  $wh='<span class="bp-tk-wh" data-tk-wh><span class="bp-tk-cap" aria-hidden="true">L</span><input name="'.$nm('w').'" inputmode="decimal" placeholder="Largeur" aria-label="Largeur – '.e($tk['label']).'" value="'.e($o['w']??'').'"><span class="bp-tk-cap" aria-hidden="true">× H</span><input name="'.$nm('h').'" inputmode="decimal" placeholder="Hauteur" aria-label="Hauteur – '.e($tk['label']).'" value="'.e($o['h']??'').'"><select name="'.$nm('u').'" aria-label="Unité – '.e($tk['label']).'"><option value="cm">cm</option><option value="m"'.(($o['u']??'')==='m'?' selected':'').'>m</option></select></span>'; ?>
<div class="bp-tk<?=$on?' on':''?>" data-tk><label class="bp-tk-pick"><input type="checkbox" name="<?=$nm('k')?>" value="<?=e($key)?>" data-tk-on<?=$on?' checked':''?>> <span><?=e($tk['label'])?></span></label>
<div class="bp-tk-opts" data-tk-opts><?php if($tk['kind']==='format'): ?><select name="<?=$nm('f')?>" data-tk-fmt aria-label="Format – <?=e($tk['label'])?>"><option value="">Format…</option><?php foreach(PROD_FORMATS as $fk=>$fl): ?><option value="<?=e($fk)?>"<?=$fmt===$fk?' selected':''?>><?=e($fk.' · '.$fl)?></option><?php endforeach ?><option value="mesure"<?=$fmt==='mesure'?' selected':''?>>Sur mesure</option></select><?=$wh?>
<?php elseif($tk['kind']==='dim'): ?><?=$wh?><?php endif ?><span class="bp-tk-cap" aria-hidden="true">Nombre</span><input type="number" name="<?=$nm('n')?>" min="1" max="1000000" class="bp-tk-n" data-tk-n placeholder="Nombre" aria-label="Nombre – <?=e($tk['label'])?>" value="<?=e($o['n']??'')?>"></div></div>
<?php $i++; endforeach ?></div>
<?php endforeach ?></div>
<label class="bp-tk-free">Autres tâches / précisions <small>(facultatif)</small><textarea name="tasks" rows="2" maxlength="500" placeholder="Ex. : pose sur site, couleurs, finitions, fichiers fournis"><?=e($fv['tasks']??'')?></textarea></label>
<?php else: ?><textarea name="tasks" rows="2" maxlength="500" placeholder="Ex. : découpe bois contreplaqué, assemblage, pose"><?=e($fv['tasks']??'')?></textarea><?php endif ?></fieldset>
<?php if(!$stepMode): /* Pas à pas : les précisions (couleurs, finitions…) se notent avec les tâches, l'étape 4 ne garde que le délai. */ ?><fieldset class="fiche"><legend>Informations et détails à respecter</legend>
<textarea name="<?=e($infoName)?>" rows="4" maxlength="<?=$infoMax?>" placeholder="Couleurs, matériaux, finitions, fichiers à utiliser…"><?=e($fv['instructions']??'')?></textarea></fieldset><?php endif ?>
<?php if($stepMode): ?><fieldset class="fiche bp-total"<?=$st(3)?>><legend><span class="fiche-no">4</span> Dimensions / nombre de pièces</legend>
<p class="bp-tk-dims" data-tk-dims hidden></p>
<label class="bp-total-n">Nombre à produire <small data-tk-auto hidden>(total des tâches)</small><input type="number" name="qty_to_produce" min="1" max="1000000" data-tk-total value="<?=e($fv['qty_to_produce']??'')?>"></label></fieldset>
<?php else: ?><fieldset class="fiche"><legend><span class="fiche-no">4</span> Dimensions / nombre de pièces</legend><div class="row">
<label>Largeur<span class="unit-input"><input name="width" inputmode="decimal" value="<?=e(isset($fv['width'])?$fv['width']+0:'')?>"><select name="width_unit" aria-label="Unité de largeur"><option value="cm">cm</option><option value="m"<?=$u('width_unit')==='m'?' selected':''?>>m</option></select></span></label>
<label>Hauteur<span class="unit-input"><input name="height" inputmode="decimal" value="<?=e(isset($fv['height'])?$fv['height']+0:'')?>"><select name="height_unit" aria-label="Unité de hauteur"><option value="cm">cm</option><option value="m"<?=$u('height_unit')==='m'?' selected':''?>>m</option></select></span></label>
<label>Nombre à produire<input type="number" name="qty_to_produce" min="1" value="<?=e($fv['qty_to_produce']??'')?>"></label>
<label class="grow">Autres dimensions<input name="other_dims" maxlength="255" value="<?=e($fv['other_dims']??'')?>" placeholder="Épaisseur, diamètre…"></label></div></fieldset><?php endif ?>
<?php if(!empty($fv['_result'])): ?><fieldset class="fiche"><legend><span class="fiche-no">5</span> Résultat</legend><textarea name="result" rows="2" maxlength="500" placeholder="Constat en fin de production"><?=e($fv['result']??'')?></textarea></fieldset><?php endif ?>
