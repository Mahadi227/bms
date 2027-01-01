<?php $sv=fn($d,$c='ic')=>'<svg class="'.$c.'" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
/* Message d'information (session expirée, mot de passe modifié…) affiché dans la carte : retiré de la session pour que le gabarit ne le répète pas. */
$notice=$_SESSION['flash']??''; unset($_SESSION['flash']); $email=$email??''; ?>
<?php require __DIR__.'/_auth_open.php'; ?>
<form method="post" novalidate class="auth-card" data-auth>
 <h1>Connexion</h1><p class="hint">Accédez à votre espace BMS Gestion</p><?=field()?>
 <?php if($error): ?><p class="auth-msg err" role="alert"><?=$sv('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>')?><span><?=e($error)?></span></p>
 <?php elseif($notice!==''): ?><p class="auth-msg<?=str_contains($notice,'modifié')?' ok':''?>" role="status"><?=$sv(str_contains($notice,'modifié')?'<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/>':'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>')?><span><?=e($notice)?></span></p><?php endif ?>
 <div class="field"><label for="email">Adresse e-mail</label><span class="with-ic"><?=$sv('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>')?><input id="email" type="email" name="email" value="<?=e($email)?>" autocomplete="username" placeholder="nom@entreprise.com" required<?=$email===''?' autofocus':''?>></span></div>
 <?php $pf=['id'=>'password','name'=>'password','label'=>'Mot de passe','auto'=>'current-password','icon'=>true,'extra'=>has_pw_reset()?'<a class="field-link" href="?r=forgot">Mot de passe oublié ?</a>':'']; require __DIR__.'/_auth_pw.php'; ?>
 <button class="wide-btn auth-submit" data-busy="Connexion…">Se connecter<?=$sv('<path d="M5 12h14M13 6l6 6-6 6"/>')?></button></form>
<?php require __DIR__.'/_auth_close.php'; ?>
<script src="<?=e(asset('login.js'))?>" defer></script>
