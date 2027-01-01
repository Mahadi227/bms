<?php /* Champ mot de passe avec bouton Afficher / Masquer et alerte de verrouillage des majuscules.
   $pf = ['id'=>…, 'name'=>…, 'label'=>…, 'auto'=>autocomplete, 'extra'=>html à droite du libellé (facultatif), 'icon'=>true pour le cadenas dans le champ] */
/* Une seule icône : la barre oblique se dessine (afficher) ou s'efface (masquer) ; le masque creuse l'œil sous la barre pour un trait net. */
$mid='pwm-'.e($pf['id']);
$eye='<svg class="ic pw-eye" viewBox="0 0 24 24" aria-hidden="true"><defs><mask id="'.$mid.'"><rect width="24" height="24" fill="#fff" stroke="none"/><path class="pw-cut" d="M4 4l16 16" stroke="#000" stroke-width="5" fill="none"/></mask></defs>'
 .'<g mask="url(#'.$mid.')"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle class="pw-pupil" cx="12" cy="12" r="3"/></g><path class="pw-slash" d="M4 4l16 16"/></svg>'; $off=''; ?>
<div class="field"><div class="field-head"><label for="<?=e($pf['id'])?>"><?=e($pf['label'])?></label><?=$pf['extra']??''?></div>
<span class="pw<?=!empty($pf['icon'])?' with-ic':''?>"><?=!empty($pf['icon'])?'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>':''?><input id="<?=e($pf['id'])?>" type="password" name="<?=e($pf['name'])?>" autocomplete="<?=e($pf['auto'])?>" required data-pw<?=!empty($pf['min'])?' minlength="'.(int)$pf['min'].'"':''?>>
<button type="button" class="pw-toggle" data-pw-toggle="<?=e($pf['id'])?>" aria-controls="<?=e($pf['id'])?>" aria-pressed="false" title="Afficher le mot de passe"><?=$eye?><?=$off?><span class="sr" data-pw-label>Afficher le mot de passe</span></button></span>
<p class="caps" data-caps="<?=e($pf['id'])?>" hidden>Majuscules activées</p></div>
