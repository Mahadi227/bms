<h1>Sessions et connexions</h1>
<section class="card wide"><h2>Sessions actives <small>(inactivité max. <?=e($idle)?> min, <a href="?r=settings">modifier</a>)</small></h2><div class="scroll"><table><tr><th>Utilisateur<th>IP<th>Navigateur<th>Ouverte le<th>Dernière activité<th></tr>
<?php foreach($active as $s): ?><tr><td><?=e($s['name'])?><br><small><?=e($s['email'])?></small><td><?=e($s['ip'])?><td><small><?=e(mb_substr((string)$s['user_agent'],0,70))?></small><td><?=e($s['created_at'])?><td><?=e($s['last_seen_at'])?>
<td><?php if($s['mine']): ?><span class="badge ok">Vous</span><?php else: ?><form method="post"><?=field()?><input type="hidden" name="id" value="<?=e($s['id'])?>"><button class="ghost dark small">Fermer</button></form><?php endif ?></tr><?php endforeach ?>
<?php if(!$active): ?><tr><td colspan="6">Aucune session active.</tr><?php endif ?></table></div></section>
<div class="row top">
<section class="card grow"><h2>Échecs de connexion (24 h)</h2><div class="scroll"><table><tr><th>E-mail saisi<th>IP<th>Échecs<th>Dernier</tr>
<?php foreach($fails as $f): ?><tr><td><?=e($f['email'])?><td><?=e($f['ip'])?><td><?=e($f['n'])?><td><?=e($f['last'])?></tr><?php endforeach ?>
<?php if(!$fails): ?><tr><td colspan="4">Aucun échec.</tr><?php endif ?></table></div></section>
<section class="card grow"><h2>Accès refusés récents</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Tentative</tr>
<?php foreach($denied as $l): ?><tr><td><?=e($l['created_at'])?><td><?=e($l['name']??'—')?><td><?=e($l['details'])?></tr><?php endforeach ?>
<?php if(!$denied): ?><tr><td colspan="3">Aucun.</tr><?php endif ?></table></div></section></div>
<section class="card wide"><h2>Historique des connexions</h2><div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Événement<th>Détail<th>IP</tr>
<?php $labels=['login.ok'=>'Connexion','login.failed'=>'Échec de connexion','login.locked'=>'Connexion bloquée','logout'=>'Déconnexion','session.timeout'=>'Expiration (inactivité)','session.revoked'=>'Session révoquée','session.unknown'=>'Session inconnue fermée','session.revoke'=>'Révocation par un admin','session.revoke_user'=>'Révocation de toutes les sessions'];
foreach($logins as $l): ?><tr><td><?=e($l['created_at'])?><td><?=e($l['name']??'—')?><td><?=e($labels[$l['action']]??$l['action'])?><td><?=e($l['details'])?><td><?=e($l['ip'])?></tr><?php endforeach ?></table></div></section>
