<h1>Informations système</h1>
<section class="card wide"><table><?php foreach($info as $l=>$v): ?><tr><th><?=e($l)?><td><?=e($v)?></tr><?php endforeach ?></table></section>
<section class="card wide"><h2>Sauvegardes</h2>
<p>BMS ne contient pas encore de mécanisme de sauvegarde intégré. <?=$dump?'L’outil <code>mysqldump</code> est présent sur ce serveur :':'Aucun <code>mysqldump</code> détecté aux emplacements habituels.'?></p>
<p><small>Commande recommandée, à planifier chaque nuit hors de la racine web : <code>mysqldump --single-transaction --routines bms &gt; bms-AAAAMMJJ.sql</code></small></p></section>
<section class="card wide"><h2>Tables</h2><div class="scroll"><table><tr><th>Table<th>Lignes (estimation)<th>Taille (Ko)</tr>
<?php foreach($tables as $t): ?><tr><td><?=e($t['t'])?><td><?=e($t['n'])?><td><?=e($t['kb'])?></tr><?php endforeach ?></table></div></section>
