<?php $sv=fn($d,$c='ic')=>'<svg class="'.$c.'" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>'; $mail=$mail??false; ?>
<?php require __DIR__.'/_auth_open.php'; ?><div class="auth-card">
<?php if($sent): ?>
 <div class="auth-icon ok"><?=$sv('<path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/>')?></div>
 <h1>Demande envoyée</h1>
 <p class="hint">Si un compte actif correspond à <b><?=e($email)?></b>, <?=$mail?'un lien de réinitialisation vient de lui être envoyé par e-mail.':'votre administrateur a été prévenu et vous transmettra un lien de réinitialisation.'?></p>
 <ol class="auth-steps"><?php if($mail): ?><li>Ouvrez l’e-mail reçu (pensez aux indésirables).</li><?php else: ?><li>Votre administrateur génère un lien sécurisé depuis votre fiche utilisateur.</li><?php endif ?>
  <li>Le lien est valable <?=e(reset_minutes())?> minutes et ne sert qu’une fois.</li><li>Choisissez un nouveau mot de passe : vos sessions ouvertes seront fermées.</li></ol>
 <a class="btn wide-btn auth-submit" href="?r=login">Retour à la connexion</a>
<?php else: ?>
 <h1>Mot de passe oublié</h1><p class="hint">Indiquez l’adresse e-mail de votre compte BMS. Nous vous aiderons à choisir un nouveau mot de passe.</p>
 <?php if($error): ?><p class="auth-msg err" role="alert"><?=$sv('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>')?><span><?=e($error)?></span></p><?php endif ?>
 <form method="post" novalidate data-auth><?=field()?>
 <div class="field"><label for="email">Adresse e-mail</label><span class="with-ic"><?=$sv('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>')?><input id="email" type="email" name="email" value="<?=e($email)?>" autocomplete="username" placeholder="nom@entreprise.com" required autofocus></span></div>
 <button class="wide-btn auth-submit" data-busy="Envoi…">Envoyer la demande</button></form>
 <p class="auth-back"><a href="?r=login">← Retour à la connexion</a></p>
<?php endif ?>
</div><?php require __DIR__.'/_auth_close.php'; ?>
<script src="<?=e(asset('login.js'))?>" defer></script>
