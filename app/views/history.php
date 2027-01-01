<h1>Mon historique</h1>
<p><small>Toutes les opérations enregistrées sous votre compte. Page <?=e($page)?> / <?=e($pages)?>.</small></p>
<section class="card wide"><div class="scroll"><table><tr><th>Date<th>Opération<th>Détail<th>IP</tr>
<?php foreach($rows as $l): ?><tr><td><?=e($l['created_at'])?><td><?=e($l['action'])?><td><?=e(see_amounts()?$l['details']:preg_replace('/[\d  .]+ FCFA/u','…',(string)$l['details']))?><td><?=e($l['ip'])?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="4">Aucune opération.</tr><?php endif ?></table></div></section>
<p class="row"><?php if($page>1): ?><a href="?r=history&amp;page=<?=$page-1?>">← Plus récentes</a><?php endif ?> <?php if($page<$pages): ?><a href="?r=history&amp;page=<?=$page+1?>">Plus anciennes →</a><?php endif ?></p>
