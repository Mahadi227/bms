<?php /* Étape 5 – Bons depuis l'accueil : liens « Initier » / « Suivre » selon les permissions, et chaque lien mène à une page accessible (pas de faux lien). */
$b=$as['acc']->page('r=reception');
ok(str_contains($b,'Gestion des bons') && str_contains($b,'href="?r=stock_exits&amp;new=1#new"') && str_contains($b,'href="?r=cash_vouchers&amp;new=1#new"') && str_contains($b,'href="?r=bp_new"'),'accueil : initier bon de production, de sortie et de sortie de caisse');
ok(str_contains($b,'href="?r=delivery_notes"'),'accueil : suivre les bons de livraison');
ok(!str_contains($b,'href="?r=productions"'),'accueil : pas de suivi complet de la production');
preg_match_all('/href="\?r=([a-z_]+)[^"]*"/',strstr(substr($b,strpos($b,'Gestion des bons')),'</section>',true),$mm);
$bad=[]; foreach(array_unique($mm[1]) as $rt) if($as['acc']->req("r=$rt")->code!==200) $bad[]=$rt;
ok(!$bad && count(array_unique($mm[1]))>=4,'accueil : chaque lien de bon ouvre une page autorisée'.($bad?' ('.implode(',',$bad).')':''));
ok(str_contains($as['acc']->page('r=stock_exits&new=1'),'<details class="card wide paper-form sx-new" id="new" open') && str_contains($as['acc']->page('r=cash_vouchers&new=1'),'id="new" open'),'accueil : formulaires de demande ouverts directement');
$r=$as['racc']->page('r=reception');
ok(str_contains($r,'Gestion des bons') && str_contains($r,'href="?r=cash_vouchers&amp;new=1#new"'),'responsable accueil : bons proposés');
ok(!str_contains($as['op1']->req('r=reception')->body,'Gestion des bons'),'opérateur : pas de panneau bons sur l\'accueil');
// Étape 6 – impression : statut aligné sur le bon de production, impression journalisée
$bpid=(int)$db('SELECT MIN(id) FROM productions')->fetchColumn(); $bpst=$db('SELECT status FROM productions WHERE id=?',[$bpid])->fetchColumn();
$labels=['Planifiée'=>'Validé · affecté','Reprise'=>'À corriger','Terminée'=>'Qualité validée','Transmise'=>'Prêt à livrer','Livrée'=>'Livré','Clôturée'=>'Clôturé','Annulée'=>'Annulé'];
$pp=$as['prod']->page("r=production&id=$bpid&format=print");
ok(str_contains($pp,'Statut : <b>'.htmlspecialchars($labels[$bpst]??$bpst,ENT_QUOTES).'</b>') && $audited('production.print','%print'),'bon de production imprimé : libellé de statut aligné, impression journalisée');
