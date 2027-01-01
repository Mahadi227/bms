<?php /* Page publique d'un reçu partagé (phase G) : document autonome, sans le menu de l'application (layout.php), même feuille A4 que le reçu
   interne (_receipt_sheet.php). $err=[titre, message] : lien refusé. Imprimer ou enregistrer en PDF se fait par le navigateur. */
$rpCancelled=!$err && count(array_filter($rlines,fn($x)=>$x['status']==='Validé'))===0; $rpPart=!$err && !$rpCancelled && $live<(int)$R['amount']; ?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?=$err?e($err[0]):'Reçu '.e($R['number'])?> – <?=e($company)?></title><link rel="stylesheet" href="<?=e(asset('app.css'))?>"></head>
<body class="rp-body"><main class="rp-main">
<header class="rp-bar no-print"><div class="rp-id"><b><?=e($company)?></b><span><?=$err?'Consultation d’un reçu':'Reçu de paiement · consultation seule'?></span></div>
<?php if(!$err): ?><button type="button" class="navy" data-print>Imprimer ou enregistrer en PDF</button><?php endif ?></header>
<?php if($err): ?>
<section class="card rp-err"><h1><?=e($err[0])?></h1><p><?=e($err[1])?></p></section>
<?php else: ?>
<?php if($rpCancelled): ?><p class="rp-flag no-print" role="status"><b>Encaissement annulé.</b> Ce reçu n’a plus de valeur de paiement.</p>
<?php elseif($rpPart): ?><p class="rp-flag no-print" role="status"><b>Encaissement partiellement annulé.</b> Montant maintenu : <?=fcfa($live)?>.</p><?php endif ?>
<?php require __DIR__.'/_receipt_sheet.php'; ?>
<p class="rp-foot no-print">Lien de consultation personnel, valable jusqu’au <?=e(date('d/m/Y à H:i',strtotime($sh['expires_at'])))?>. Pour toute question, contactez <?=e($company)?>.</p>
<script src="<?=e(asset('print.js'))?>" defer></script>
<?php endif ?>
</main></body></html>
