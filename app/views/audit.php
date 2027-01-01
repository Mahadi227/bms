<h1>Journal d’audit</h1>
<form method="get" class="row filters"><input type="hidden" name="r" value="audit">
<label>Utilisateur<select name="user"><option value="">Tous</option><?php foreach($users as $u): ?><option value="<?=e($u['id'])?>"<?=(int)get('user')===(int)$u['id']?' selected':''?>><?=e($u['name'])?></option><?php endforeach ?></select></label>
<label>Action<select name="action"><option value="">Toutes</option><?php $prefixes=array_unique(array_map(fn($a)=>explode('.',$a)[0].'.',array_filter($actions,fn($a)=>str_contains($a,'.')))); foreach($prefixes as $a): ?><option value="<?=e($a)?>"<?=get('action')===$a?' selected':''?>><?=e($a)?>*</option><?php endforeach ?><?php foreach($actions as $a): ?><option value="<?=e($a)?>"<?=get('action')===$a?' selected':''?>><?=e($a)?></option><?php endforeach ?></select></label>
<label>Du<input type="date" name="from" value="<?=e(get('from'))?>"></label><label>Au<input type="date" name="to" value="<?=e(get('to'))?>"></label>
<label class="grow">Détail ou IP<input name="q" value="<?=e(get('q'))?>"></label><label><button class="navy">Filtrer</button></label></form>
<p><small><?=e($total)?> entrée(s), page <?=e($page)?> / <?=e($pages)?></small></p>
<div class="scroll"><table><tr><th>Date<th>Utilisateur<th>Action<th>Détail<th>IP</tr><?php foreach($rows as $l): ?><tr><td><?=e($l['created_at'])?><td><?=e($l['name'])?><td><?=e($l['action'])?><td><?=e($l['details'])?><td><?=e($l['ip'])?></tr><?php endforeach ?></table></div>
<?php $qs=fn($pg)=>'?'.http_build_query(array_merge(array_intersect_key($_GET,array_flip(['r','user','action','from','to','q'])),['page'=>$pg])); ?>
<p class="row"><?php if($page>1): ?><a href="<?=e($qs($page-1))?>">← Plus récentes</a><?php endif ?> <?php if($page<$pages): ?><a href="<?=e($qs($page+1))?>">Plus anciennes →</a><?php endif ?></p>
