<?php /* Mon profil : identité, droits du rôle, sécurité (mot de passe), sessions ouvertes, connexions récentes. */
$ini=e(mb_strtoupper(implode('',array_map(fn($w)=>mb_substr($w,0,1),array_slice(preg_split('/\s+/',trim($u['name'])),0,2)))));
$MODS=['core'=>'Général','pos'=>'Caisse','quotes'=>'Devis et commandes','services'=>'Services','crm'=>'Clients','reception'=>'Accueil','production'=>'Production','stock'=>'Stock',
 'finance'=>'Finance','hr'=>'Ressources humaines','attendance'=>'Pointage','direction'=>'Direction','admin'=>'Administration','users'=>'Utilisateurs','reports'=>'Rapports','delivery'=>'Livraisons','machines'=>'Machines'];
$browser=function(string $ua): string {
  $b=str_contains($ua,'Edg/')?'Edge':(str_contains($ua,'OPR/')?'Opera':(str_contains($ua,'Firefox/')?'Firefox':(str_contains($ua,'Chrome/')?'Chrome':(str_contains($ua,'Safari/')?'Safari':'Navigateur'))));
  $o=str_contains($ua,'Windows')?'Windows':(str_contains($ua,'Android')?'Android':(preg_match('/iPhone|iPad/',$ua)?'iOS':(str_contains($ua,'Mac OS')?'macOS':(str_contains($ua,'Linux')?'Linux':''))));
  return $b.($o!==''?" · $o":''); };
$LOG=['login.ok'=>'Connexion','user.password_self'=>'Mot de passe modifié','user.password_self_fail'=>'Échec de changement de mot de passe'];
$dt=fn($d)=>date('d/m/Y H:i',strtotime($d)); ?>
<section class="profile-hero" aria-labelledby="pf-name"><span class="profile-avatar" aria-hidden="true"><?=$ini?></span>
<div><p class="home-date">Mon profil</p><h1 id="pf-name"><?=e($u['name'])?></h1>
<p class="home-sub"><span class="hero-chip"><?=e($u['role_name'])?></span><span class="hero-chip"><?=e($u['agency'])?></span><?php if($dept): ?><span class="hero-chip"><?=e($dept)?></span><?php endif ?></p></div></section>

<div class="profile-grid">
<section class="card" aria-labelledby="pf-id"><h2 id="pf-id">Informations du compte</h2>
<dl class="pf-list"><div><dt>Nom complet</dt><dd><?=e($u['name'])?></dd></div><div><dt>Adresse e-mail (identifiant)</dt><dd><?=e($u['email'])?></dd></div>
<div><dt>Téléphone</dt><dd><?=$phone?e($phone):'<span class="muted">Non renseigné</span>'?></dd></div><div><dt><?=count($roleNames)>1?'Rôles':'Rôle'?></dt><dd><?=e(implode(' · ',$roleNames))?></dd></div>
<div><dt>Agence</dt><dd><?=e($u['agency'])?></dd></div><div><dt>Département</dt><dd><?=$dept?e($dept):'<span class="muted">Aucun</span>'?></dd></div></dl>
<p class="pf-note">Ces informations sont gérées par l’administrateur. Pour les corriger, adressez-vous à lui.</p></section>

<section class="card" id="password" aria-labelledby="pf-pw"><h2 id="pf-pw">Changer mon mot de passe</h2>
<form method="post" action="?r=profile" novalidate data-auth data-rules-form data-min="<?=e($min)?>" data-email="<?=e($u['email'])?>"><?=field()?><input type="hidden" name="do" value="password">
<input type="email" value="<?=e($u['email'])?>" autocomplete="username" hidden>
<?php $pf=['id'=>'current','name'=>'current','label'=>'Mot de passe actuel','auto'=>'current-password']; require __DIR__.'/_auth_pw.php'; ?>
<?php $pf=['id'=>'password','name'=>'password','label'=>'Nouveau mot de passe','auto'=>'new-password','min'=>$min]; require __DIR__.'/_auth_pw.php'; ?>
<div class="meter" aria-hidden="true"><span data-meter></span></div><p class="meter-label" data-meter-label aria-live="polite">&nbsp;</p>
<?php $pf=['id'=>'password2','name'=>'password2','label'=>'Confirmer le nouveau mot de passe','auto'=>'new-password','min'=>$min]; require __DIR__.'/_auth_pw.php'; ?>
<ul class="rules" aria-live="polite"><li data-rule="len">Au moins <?=e($min)?> caractères</li><li data-rule="mail">Différent de votre adresse e-mail</li><li data-rule="match">Les deux saisies sont identiques</li></ul>
<button class="navy" data-busy="Enregistrement…">Enregistrer le mot de passe</button>
<p class="pf-note">Vos autres sessions ouvertes seront fermées ; celle-ci reste active.</p></form></section>

<?php if($seeSess): ?><section class="card" id="sessions" aria-labelledby="pf-ss"><h2 id="pf-ss">Sessions ouvertes</h2>
<ul class="pf-sessions"><?php foreach($sessions as $s): $here=hash_equals($sid,$s['sid']); ?>
<li><span class="pf-dev"><b><?=e($browser((string)$s['user_agent']))?></b><small><?=e($s['ip']?:'—')?> · ouverte le <?=e($dt($s['created_at']))?> · active <?=e($dt($s['last_seen_at']))?></small></span><?=$here?'<span class="badge ok">Cette session</span>':''?></li><?php endforeach ?></ul>
<?php if(count($sessions)>1): ?><form method="post" action="?r=profile"><?=field()?><input type="hidden" name="do" value="sessions"><button class="danger">Fermer mes autres sessions</button></form><?php endif ?></section><?php endif ?>

<?php if($seeLog): ?><section class="card" aria-labelledby="pf-log"><h2 id="pf-log">Activité de sécurité récente</h2>
<?php if(!$logins): ?><p class="empty-state">Aucune connexion enregistrée.</p><?php else: ?><ul class="feed"><?php foreach($logins as $l): ?>
<li class="<?=$l['action']==='user.password_self_fail'?'pf-fail':''?>"><span><b><?=e($LOG[$l['action']]??$l['action'])?></b><?=$l['ip']?' · '.e($l['ip']):''?></span><small><?=e($dt($l['created_at']))?></small></li><?php endforeach ?></ul><?php endif ?></section><?php endif ?>

<section class="card pf-wide" aria-labelledby="pf-perm"><h2 id="pf-perm">Mes droits <small><?=e($nPerms)?> autorisation(s) <?=count($roleNames)>1?'de vos '.count($roleNames).' rôles':'du rôle « '.e($u['role_name']).' »'?></small></h2>
<?php if(!$byMod): ?><p class="empty-state">Aucun droit attribué à ce rôle.</p><?php else: ?><div class="pf-perms"><?php foreach($byMod as $m=>$ls): ?>
<div><h3><?=e($MODS[$m]??ucfirst($m))?></h3><ul><?php foreach($ls as $l): ?><li><?=e($l)?></li><?php endforeach ?></ul></div><?php endforeach ?></div><?php endif ?></section>
</div>
<script src="<?=e(asset('login.js'))?>" defer></script>
