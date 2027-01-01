<?php $sv=fn($d,$c='ic')=>'<svg class="'.$c.'" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>'; ?>
<?php require __DIR__.'/_auth_open.php'; ?><div class="auth-card">
<?php if(!$link): ?>
 <div class="auth-icon err"><?=$sv('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>')?></div>
 <h1>Lien expiré ou invalide</h1><p class="hint">Ce lien de réinitialisation a déjà été utilisé, a expiré ou n’est pas valide. Faites une nouvelle demande.</p>
 <a class="btn wide-btn auth-submit" href="?r=forgot">Nouvelle demande</a><p class="auth-back"><a href="?r=login">← Retour à la connexion</a></p>
<?php else: ?>
 <h1>Nouveau mot de passe</h1><p class="hint">Compte <b><?=e($link['email'])?></b></p>
 <?php if($error): ?><p class="auth-msg err" role="alert"><?=$sv('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>')?><span><?=e($error)?></span></p><?php endif ?>
 <form method="post" action="?r=reset" novalidate data-auth data-rules-form data-min="<?=e($min)?>" data-email="<?=e($link['email'])?>"><?=field()?><input type="hidden" name="token" value="<?=e($token)?>">
 <input type="email" value="<?=e($link['email'])?>" autocomplete="username" hidden>
 <?php $pf=['id'=>'password','name'=>'password','label'=>'Nouveau mot de passe','auto'=>'new-password','min'=>$min]; require __DIR__.'/_auth_pw.php'; ?>
 <div class="meter" aria-hidden="true"><span data-meter></span></div><p class="meter-label" data-meter-label aria-live="polite">&nbsp;</p>
 <?php $pf=['id'=>'password2','name'=>'password2','label'=>'Confirmer le mot de passe','auto'=>'new-password','min'=>$min]; require __DIR__.'/_auth_pw.php'; ?>
 <ul class="rules" aria-live="polite"><li data-rule="len">Au moins <?=e($min)?> caractères</li><li data-rule="mail">Différent de votre adresse e-mail</li><li data-rule="match">Les deux saisies sont identiques</li></ul>
 <button class="wide-btn auth-submit" data-busy="Enregistrement…">Enregistrer le mot de passe</button></form>
 <p class="auth-back"><a href="?r=login">← Retour à la connexion</a></p>
<?php endif ?>
</div><?php require __DIR__.'/_auth_close.php'; ?>
<script src="<?=e(asset('login.js'))?>" defer></script>
