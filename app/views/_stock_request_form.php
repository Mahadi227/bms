<?php /* Champs d'une demande de sortie (création et brouillon), en trois étapes : bénéficiaire, articles, motif.
   $fv = valeurs actuelles, $fv['lines'] = [[material_id, qty], …], $materials, $depts. Noms de champs inchangés (le serveur revalide tout).
   stock_form.js : lignes supplémentaires affichées à la demande, stock disponible et alerte de dépassement (indicatif : la validation fixe les quantités). */
$sfL=array_values($fv['lines']??[]); $sfCat=$fv['beneficiary_category']??''; $sfN=max(5,count($sfL)+1);
$sfBy=[]; foreach($materials as $sfO) $sfBy[(int)$sfO['id']]=$sfO;
$sfHint=['Agent'=>'Membre du personnel ou service','Particulier'=>'Client ou personne extérieure','Institution'=>'Entreprise, administration, association']; ?>
<section class="visit-step sx-step" aria-labelledby="sxf1"><h2 id="sxf1"><span class="visit-n">1</span>Bénéficiaire</h2>
 <fieldset class="sx-cats"><legend>Catégorie du bénéficiaire <span class="req" aria-hidden="true">*</span></legend>
 <?php foreach(BENEF_CATEGORIES as $sfI=>$sfC): ?><label class="sx-cat"><input type="radio" name="beneficiary_category" value="<?=e($sfC)?>"<?=$sfCat===$sfC?' checked':''?><?=$sfI===0?' required':''?>><span><b><?=e($sfC)?></b><small><?=e($sfHint[$sfC]??'')?></small></span></label><?php endforeach ?></fieldset>
 <div class="visit-grid"><label>Bénéficiaire <small>(« Doit »)</small> <span class="req" aria-hidden="true">*</span><input name="beneficiary" required maxlength="120" value="<?=e($fv['beneficiary']??'')?>" placeholder="Nom de l’agent, du client ou de l’institution"></label>
 <label>Service demandeur <small>(facultatif)</small><select name="department_id"><option value="">Aucun service</option><?php foreach($depts as $sfD=>$sfDn): ?><option value="<?=e($sfD)?>"<?=(int)($fv['department_id']??0)===(int)$sfD?' selected':''?>><?=e($sfDn)?></option><?php endforeach ?></select></label></div>
</section>
<section class="visit-step sx-step" aria-labelledby="sxf2"><h2 id="sxf2"><span class="visit-n">2</span>Articles demandés</h2>
 <div class="scroll"><table class="lines sx-lines" data-sx-lines><thead><tr><th>Article ou matériel</th><th class="num">Quantité</th><th class="num sx-avail-h">En stock</th></tr></thead><tbody>
 <?php for($sfI=0;$sfI<$sfN;$sfI++): $sfSel=(int)($sfL[$sfI][0]??0); $sfM=$sfBy[$sfSel]??null; ?><tr data-sx-line>
  <td><select name="material_id[]" aria-label="Article ligne <?=$sfI+1?>"><option value="">— Choisir un article —</option><?php foreach($materials as $sfO): $sfSt=$sfO['stock']+0; ?><option value="<?=e($sfO['id'])?>" data-stock="<?=e($sfSt)?>" data-unit="<?=e($sfO['unit'])?>"<?=$sfSel===(int)$sfO['id']?' selected':''?>><?=e($sfO['code'].' – '.$sfO['name'].($sfSt<=0?' (rupture)':''))?></option><?php endforeach ?></select></td>
  <td class="num"><span class="sx-qty"><input name="qty[]" inputmode="decimal" value="<?=e(isset($sfL[$sfI][1])?$sfL[$sfI][1]+0:'')?>" aria-label="Quantité ligne <?=$sfI+1?>" aria-describedby="sxa<?=$sfI?>" placeholder="0"><span class="sx-unit" data-sx-unit><?=$sfM?e($sfM['unit']):''?></span></span></td>
  <td class="num sx-avail" id="sxa<?=$sfI?>" data-sx-avail><?=$sfM?e(($sfM['stock']+0).' '.$sfM['unit']):'—'?></td></tr><?php endfor ?>
 </tbody></table></div>
 <div class="sx-lines-foot"><button type="button" class="ghost dark small" data-sx-add hidden>+ Ajouter un article</button><small class="muted">Quantités indicatives : le responsable fixe les quantités autorisées à la validation.</small></div>
</section>
<section class="visit-step sx-step" aria-labelledby="sxf3"><h2 id="sxf3"><span class="visit-n">3</span>Motif</h2>
 <label>Motif de sortie <span class="req" aria-hidden="true">*</span><input name="reason" required maxlength="255" value="<?=e($fv['reason']??'')?>" placeholder="Ex. : fournitures du service, échantillons, chantier client…"></label>
 <label>Observations <small>(facultatif)</small><textarea name="observations" maxlength="255" rows="2" placeholder="Précisions utiles au magasin"><?=e($fv['observations']??'')?></textarea></label>
</section>
