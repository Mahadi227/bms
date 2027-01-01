<?php /* Impression d'une sortie de caisse au format du carnet papier BMS (feuille partagée _bsc_sheet.php) : bon BSC numéroté après décaissement,
   ou feuille provisoire (filigrane, sans numéro) avant, pour signature. Format A5 paysage (feuille du carnet) ou A4, au choix ; à signer à la main.
   Chaque affichage de cette page est journalisé par le module (cash.voucher_print / cash.request_print). */
$bsDup=$dup; $bsInline=false; require __DIR__.'/_bsc_sheet.php'; ?>
<div class="no-print bsc-tools">
 <span class="bsc-fmt" role="radiogroup" aria-label="Format d’impression">Format :
  <label class="chip"><input type="radio" name="bsc_format" value="a5" checked data-bsc-format> A5 paysage (carnet)</label>
  <label class="chip"><input type="radio" name="bsc_format" value="a4" data-bsc-format> A4</label>
 </span>
 <button class="navy" data-print<?=get('print')==='1'?' data-autoprint':''?>>Imprimer</button> <a href="?r=cash_exit&amp;id=<?=e($v['id'])?>">Retour à la fiche</a> · <a href="?r=cash_vouchers&amp;tab=bons">Archives des bons</a>
</div>
<script src="<?=e(asset('print.js'))?>" defer></script>
<script src="<?=e(asset('bsc_print.js'))?>" defer></script>
