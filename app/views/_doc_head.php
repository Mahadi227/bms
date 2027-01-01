<?php /* En-tête commun des documents officiels BMS (modèles papier) : $dh = ['title'=>…, 'no'=>…, 'date'=>…, 'extra'=>html facultatif]. */
$legal=setting('company.legal_name','')?:(q('SELECT name FROM companies WHERE id=1')->fetchColumn()?:'Busy Multi Services'); ?>
<header class="paper-head"><div class="paper-brand"><img src="assets/logo.png" alt="" class="paper-logo"><div><p class="paper-name"><?=e($legal)?></p>
<?php if(setting('company.tagline')!==''): ?><p class="paper-tag"><?=e(setting('company.tagline'))?></p><?php endif ?>
<?php if(setting('company.slogan')!==''): ?><p class="paper-slogan"><?=e(setting('company.slogan'))?></p><?php endif ?>
<p class="paper-contact"><?=setting('company.phone')!==''?'Tél : '.e(setting('company.phone')):''?><?=setting('company.address')!==''?' · '.e(setting('company.address')):''?></p></div></div>
<div class="paper-ref"><p class="paper-title"><?=e($dh['title'])?></p><p class="paper-no">N° <b><?=e($dh['no'])?></b></p><p>Date : <b><?=e($dh['date'])?></b></p><?=$dh['extra']??''?></div></header>
