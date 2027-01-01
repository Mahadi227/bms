<?php /* Espace « Mon département » : bandeau d'indicateurs, onglets (vue d'ensemble, équipe, tâches, incidents, validations, demandes, rapports).
   Les formulaires d'action visent les modules existants (production, demandes de sortie) avec retour ici ; aucun montant affiché. */
$u=fn(array $x)=>'?r=dept&amp;'.e(http_build_query($x));
$dt=fn(?string $d,bool $h=false)=>$d?date($h?'d/m/Y H:i':'d/m/Y',strtotime($d)):'—';
$stCls=['À faire'=>'','Acceptée'=>'st-assigned','En cours'=>'st-study','Terminée'=>'ok'];
$prio=fn(int $p)=>'<span class="badge'.($p>=4?' st-new':($p===3?' warn':'')).'">'.e(PRIORITIES[$p]??$p).'</span>'; ?>
<div class="page-head cl-head"><div><h1>Mon département<?=$dep?' : '.e($dname):''?></h1>
<p class="cl-sub"><?=$dep?'Supervision de l’équipe et des travaux de l’atelier, dans votre agence. Les finances ne sont pas affichées ici.':'Espace du responsable de département'?></p></div></div>

<?php if(!$dep): ?><section class="card wide"><div class="cl-empty"><b>Aucun département rattaché à votre compte</b><span>L’administrateur doit renseigner votre département dans votre fiche utilisateur (Utilisateurs → votre fiche → Département). L’espace affichera alors votre équipe et ses travaux.</span></div></section>
<?php return; endif ?>

<div class="cf-kpis dp-kpis">
 <a class="cf-kpi" href="<?=$u(['tab'=>'equipe'])?>"><span>Membres de l’équipe</span><b><?=e(count($members))?></b></a>
 <a class="cf-kpi" href="<?=$u(['tab'=>'taches'])?>"><span>Bons en cours</span><b><?=e($kpi['prods'])?></b></a>
 <a class="cf-kpi<?=$kpi['late']?' dp-alert':''?>" href="<?=$u(['tab'=>'taches'])?>"><span>Bons en retard</span><b><?=e($kpi['late'])?></b></a>
 <a class="cf-kpi" href="<?=$u(['tab'=>'taches'])?>"><span>Tâches ouvertes</span><b><?=e($kpi['open'])?></b></a>
 <a class="cf-kpi<?=$kpi['free']?' dp-warn':''?>" href="<?=$u(['tab'=>'taches','member'=>'none'])?>"><span>Tâches non affectées</span><b><?=e($kpi['free'])?></b></a>
 <a class="cf-kpi<?=$kpi['incidents']?' dp-alert':''?>" href="<?=$u(['tab'=>'incidents'])?>"><span>Incidents ouverts</span><b><?=e($kpi['incidents'])?></b></a>
 <a class="cf-kpi<?=$kpi['valid']?' dp-warn':''?>" href="<?=$u(['tab'=>'validations'])?>"><span>Validations en attente</span><b><?=e($kpi['valid'])?></b></a>
 <a class="cf-kpi" href="<?=$u(['tab'=>'demandes'])?>"><span>Demandes ouvertes</span><b><?=e($kpi['requests'])?></b></a>
</div>

<section class="card wide cl-card dp-tabs"><nav class="cl-tabs" aria-label="Espace du département"><?php foreach($tabs as $k=>$l): ?><a href="<?=$u(['tab'=>$k])?>"<?=$tab===$k?' class="on" aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?></nav></section>

<?php
/* Ligne d'étape réutilisée (vue d'ensemble et tâches) : affectation à un membre, démarrage / fin, lien vers le bon. */
$stepRow=function(array $s,bool $full=true) use($workers,$stCls,$prio,$dt){
  $open=$s['status']!=='Terminée'; $run=in_array($s['pst'],PROD_RUNNING,true);
  $hid=fn(string $a)=>field().'<input type="hidden" name="action" value="'.$a.'"><input type="hidden" name="id" value="'.e($s['pid']).'"><input type="hidden" name="step_id" value="'.e($s['id']).'"><input type="hidden" name="back" value="dept"><input type="hidden" name="tab" value="taches">';
  [$dl,$dc]=due_delay($s['due_date']); ob_start(); ?>
  <tr<?=$s['late']?' class="dp-late"':''?>><td class="dp-bp"><a href="?r=production&amp;id=<?=e($s['pid'])?>"><b><?=e($s['number'])?></b></a><small><?=e($s['customer'])?></small>
  <td><b><?=e($s['name'])?></b><?php if($full): ?><small class="dp-sub"><?=$prio((int)$s['priority'])?></small><?php endif ?>
  <td><?php if($open && $workers): ?><form method="post" action="?r=production" class="dp-assign"><?=$hid('assign')?><label><span class="sr-only">Membre pour l’étape <?=e($s['name'])?> du bon <?=e($s['number'])?></span><select name="operator_id"><option value="0"><?=$s['operator_id']?'— Retirer —':'Non affectée'?></option><?php foreach($workers as $k=>$n): ?><option value="<?=e($k)?>"<?=(int)$s['operator_id']===(int)$k?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label><button class="ghost dark small">Affecter</button></form>
  <?php else: ?><?=$s['operator']?e($s['operator']):'<span class="rq-none">Non affectée</span>'?><?php endif ?>
  <td><span class="badge <?=e($stCls[$s['status']]??'')?>"><?=e($s['status'])?></span><?php if($s['status']==='En cours' && isset($s['progress'])): ?><small class="dp-sub"><?=e($s['progress'])?> %</small><?php endif ?>
  <td><?php if($dl): ?><span class="pr-delay <?=e($dc)?>"><?=e($dl)?></span><?php else: ?>—<?php endif ?>
  <td class="dp-act"><?php if($open && $run && $s['operator_id']): ?><form method="post" action="?r=production"><?=$hid($s['status']==='En cours'?'step_done':'step_start')?><button class="navy small"><?=$s['status']==='En cours'?'Valider la fin':'Démarrer'?></button></form><?php elseif($open && !$run): ?><small class="dp-sub">Bon <?=e(prod_label($s['pst']))?></small><?php endif ?></tr>
<?php return ob_get_clean(); };
$stepHead='<thead><tr><th>Bon<th>Étape<th>Membre<th>Statut<th>Échéance<th><span class="sr-only">Action</span></tr></thead>';
$reportRow=function(array $t) use($dt){ ob_start(); ?>
  <tr><td><?=e($dt($t['created_at'],true))?><td><a href="?r=production&amp;id=<?=e($t['pid'])?>"><b><?=e($t['number'])?></b></a><small class="dp-sub"><?=e($t['step'])?></small><td><?=e($t['author'])?>
  <td><span class="badge <?=$t['kind']==='matériel'?'st-assigned':'warn'?>"><?=e(ucfirst($t['kind']))?></span><td class="dp-txt"><?=e($t['content'])?><?php if($t['response']): ?><small class="dp-sub">Réponse : <?=e($t['response'])?></small><?php endif ?>
  <td><?php if($t['status']==='Ouvert'): ?><form method="post" action="?r=production" class="dp-assign"><?=field()?><input type="hidden" name="action" value="report_close"><input type="hidden" name="id" value="<?=e($t['pid'])?>"><input type="hidden" name="report_id" value="<?=e($t['id'])?>"><input type="hidden" name="back" value="dept"><input type="hidden" name="tab" value="incidents">
   <label><span class="sr-only">Réponse au signalement</span><input name="response" maxlength="255" placeholder="Réponse (facultatif)"></label><button class="ghost dark small">Traité</button></form>
  <?php else: ?><span class="badge ok">Traité</span><?php if(!empty($t['handler'])): ?><small class="dp-sub"><?=e($t['handler'])?>, <?=e($dt($t['handled_at']))?></small><?php endif ?><?php endif ?></tr>
<?php return ob_get_clean(); };
$repHead='<thead><tr><th>Date<th>Bon / étape<th>Signalé par<th>Type<th>Description<th>Suite</tr></thead>'; ?>

<?php if($tab==='apercu'): ?>
<div class="dp-grid">
<section class="card cl-card dp-c"><h2 class="dp-h">Bons en retard <small><?=e($kpi['late'])?></small></h2>
 <?php if(!$lateProds): ?><p class="cf-none">Aucun bon en retard.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Bon<th>Client<th>Priorité<th>Échéance</tr></thead><tbody>
 <?php foreach($lateProds as $p): [$dl,$dc]=due_delay($p['due_date']); ?><tr><td><a href="?r=production&amp;id=<?=e($p['id'])?>"><b><?=e($p['number'])?></b></a><td><?=e($p['customer'])?><td><?=$prio((int)$p['priority'])?><td><span class="pr-delay <?=e($dc)?>"><?=e($dl)?></span></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<section class="card cl-card dp-c"><h2 class="dp-h">Incidents à traiter <small><?=e($kpi['incidents'])?></small></h2>
 <?php if(!$openReports): ?><p class="cf-none">Aucun incident ouvert.</p><?php else: ?><ul class="dp-list"><?php foreach($openReports as $t): ?><li><a href="<?=$u(['tab'=>'incidents'])?>"><b><?=e($t['number'])?></b> · <?=e($t['step'])?></a><span><?=e($t['author'])?> : <?=e(mb_strimwidth($t['content'],0,90,'…'))?></span></li><?php endforeach ?></ul><?php endif ?></section>
</div>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Tâches à affecter <small><?=e($kpi['free'])?></small><?php if($kpi['free']>count($freeSteps)): ?><a class="dp-more" href="<?=$u(['tab'=>'taches','member'=>'none'])?>">Tout voir</a><?php endif ?></h2>
 <?php if(!$freeSteps): ?><p class="cf-none">Toutes les tâches ouvertes ont un membre affecté.</p><?php else: ?><div class="scroll"><table class="cl-table dp-table dp-stack"><?=$stepHead?><tbody><?php foreach($freeSteps as $s) echo $stepRow($s); ?></tbody></table></div><?php endif ?>
 <?php if(!$workers): ?><p class="cf-note">Aucun membre de l’équipe n’a le droit d’exécuter des étapes de production : l’affectation n’est pas possible.</p><?php endif ?></section>

<?php elseif($tab==='equipe'): ?>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Équipe <small><?=e(count($members))?></small></h2>
 <?php if(!$members): ?><p class="cf-none">Aucun membre actif rattaché à ce département dans votre agence.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Membre<th>Rôle<th class="num">À faire<th class="num">En cours<th class="num">Terminées (30 j)<th class="num">Incidents ouverts<th><span class="sr-only">Tâches</span></tr></thead><tbody>
 <?php foreach($members as $id=>$name): $l=$load[$id]??[]; ?><tr><td><b><?=e($name)?></b><?=isset($workers[$id])?'':'<small class="dp-sub">Sans droit d’exécution des étapes</small>'?><td><?=e($roles[$id]??'—')?>
  <td class="num"><?=e((int)($l['todo']??0))?><td class="num"><?=e((int)($l['doing']??0))?><td class="num"><?=e((int)($l['done30']??0))?><td class="num"><?=e((int)($rep[$id]??0))?>
  <td class="cl-go"><a href="<?=$u(['tab'=>'taches','member'=>$id])?>" aria-label="Tâches de <?=e($name)?>"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a></tr><?php endforeach ?></tbody></table></div><?php endif ?>
 <p class="cf-note">Charge comptée sur les bons de votre atelier seulement. La composition de l’équipe (département des comptes) est gérée par l’administrateur.</p></section>

<?php elseif($tab==='taches'): ?>
<section class="card wide cl-card dp-c"><form method="get" class="cl-tools"><input type="hidden" name="r" value="dept"><input type="hidden" name="tab" value="taches">
 <label class="cl-owner"><span class="sr-only">Membre</span><select name="member"><option value="">Tous les membres</option><option value="none"<?=$who==='none'?' selected':''?>>Non affectées</option><?php foreach($members as $id=>$n): ?><option value="<?=e($id)?>"<?=$who===(string)$id?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label>
 <label class="cl-owner"><span class="sr-only">État</span><select name="st"><option value="">Ouvertes</option><option value="done"<?=$st==='done'?' selected':''?>>Terminées</option><option value="all"<?=$st==='all'?' selected':''?>>Toutes</option></select></label>
 <button class="navy">Filtrer</button></form>
 <?php if(!$steps): ?><div class="cl-empty"><b>Aucune tâche</b><span>Les étapes des bons de production de votre atelier apparaissent ici.</span></div>
 <?php else: ?><div class="scroll"><table class="cl-table dp-table dp-stack"><?=$stepHead?><tbody><?php foreach(array_slice($steps,0,300) as $s) echo $stepRow($s); ?></tbody></table></div><?php if(count($steps)>300): ?><p class="cl-more">Affichage limité à 300 tâches : filtrez par membre.</p><?php endif ?><?php endif ?></section>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Priorités des bons en cours <small><?=e(count($prods))?></small></h2>
 <?php if(!$prods): ?><p class="cf-none">Aucun bon en cours dans l’atelier.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Bon<th>Client<th>Statut<th>Échéance<th>Priorité</tr></thead><tbody>
 <?php foreach($prods as $p): [$dl,$dc]=due_delay($p['due_date']); ?><tr<?=$p['late']?' class="dp-late"':''?>><td><a href="?r=production&amp;id=<?=e($p['id'])?>"><b><?=e($p['number'])?></b></a><td><?=e($p['customer'])?><td><?=e(prod_label($p['status']))?><td><?=$dl?'<span class="pr-delay '.e($dc).'">'.e($dl).'</span>':'—'?>
  <td><form method="post" class="dp-assign"><?=field()?><input type="hidden" name="action" value="priority"><input type="hidden" name="id" value="<?=e($p['id'])?>"><label><span class="sr-only">Priorité du bon <?=e($p['number'])?></span><select name="priority"><?php foreach(PRIORITIES as $k=>$l): ?><option value="<?=e($k)?>"<?=(int)$p['priority']===$k?' selected':''?>><?=e($l)?></option><?php endforeach ?></select></label><button class="ghost dark small">Enregistrer</button></form></tr>
 <?php endforeach ?></tbody></table></div><?php endif ?>
 <p class="cf-note">Chaque changement de priorité est inscrit dans l’historique du bon et dans le journal.</p></section>

<?php elseif($tab==='incidents'): ?>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Incidents signalés par l’équipe <small><?=e(count($reports))?></small></h2>
 <?php if(!$reports): ?><p class="cf-none">Aucun signalement sur les bons de l’atelier.</p><?php else: ?><div class="scroll"><table class="cl-table dp-table dp-stack"><?=$repHead?><tbody><?php foreach($reports as $t) echo $reportRow($t); ?></tbody></table></div><?php endif ?>
 <p class="cf-note">Un besoin de matériel signalé n’est pas une sortie de stock : la demande de sortie reste à faire. Le signalé est prévenu quand l’incident est traité.</p></section>

<?php elseif($tab==='validations'): ?>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Demandes de sortie du département <small><?=e(count($mreqs))?></small></h2>
 <?php if(!$mreqs): ?><p class="cf-none">Aucune demande de sortie de stock pour ce département.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Demande<th>Demandeur<th>Bénéficiaire<th>Articles<th>Motif<th>Statut<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
 <?php foreach($mreqs as $m): $wait=$m['status']==='Demandée'; ?><tr><td><a href="?r=stock_request&amp;id=<?=e($m['id'])?>"><b><?=e($m['number'])?></b></a><small class="dp-sub"><?=e($dt($m['created_at']))?></small><td><?=e($m['requester'])?><td><?=e($m['beneficiary'])?><td class="dp-txt"><?=e($m['items'])?><td class="dp-txt"><?=e($m['reason'])?>
  <td><span class="badge<?=$wait?' warn':''?>"><?=e(sr_label($m['status']))?></span><td class="dp-act"><?php if($wait && (int)$m['user_id']!==uid()): ?><a class="btn navy small" href="?r=stock_request&amp;id=<?=e($m['id'])?>">Valider ou refuser</a><?php elseif($wait): ?><small class="dp-sub">Votre demande : validation par un autre responsable</small><?php endif ?></tr>
 <?php endforeach ?></tbody></table></div><?php endif ?>
 <p class="cf-note">La validation fixe les quantités autorisées ; le magasin prépare et exécute la sortie (stock jamais négatif). Vous ne validez pas vos propres demandes.</p></section>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Mes dernières actions journalisées</h2>
 <?php if(!$history): ?><p class="cf-none">Aucune action enregistrée.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Date<th>Action<th>Détail</tr></thead><tbody>
 <?php $labels=['stock_exit.validate'=>'Demande de sortie validée','stock_exit.refuse'=>'Demande de sortie refusée','production.step'=>'Avancement d’étape','production.report_close'=>'Incident traité','production.assign'=>'Affectation d’étape','dept.priority'=>'Priorité modifiée'];
 foreach($history as $h): ?><tr><td><?=e($dt($h['created_at'],true))?><td><?=e($labels[$h['action']]??$h['action'])?><td><?=e($h['details'])?></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<?php elseif($tab==='demandes'): ?>
<section class="card wide cl-card dp-c"><h2 class="dp-h">Demandes clients du département <small><?=e(count($reqs))?></small></h2>
 <?php if(!$reqs): ?><p class="cf-none">Aucune demande orientée vers ce département.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Demande<th>Client<th>Objet<th>Agent<th>Statut<th>Délai<th><span class="sr-only">Ouvrir</span></tr></thead><tbody>
 <?php foreach($reqs as $x): $open=in_array($x['status'],REQ_OPEN,true); [$dl,$dc]=$open?due_delay($x['due']):['','']; ?><tr><td><a href="?r=request&amp;id=<?=e($x['id'])?>"><b>#<?=e($x['id'])?></b></a><small class="dp-sub"><?=e($dt($x['created_at']))?></small><td><?=e($x['customer'])?><td class="dp-txt"><?=e($x['subject'])?><td><?=$x['assignee']?e($x['assignee']):'<span class="rq-none">Non affectée</span>'?>
  <td><span class="badge<?=$open?'':' off'?>"><?=e($x['status'])?></span><td><?=$dl?'<span class="pr-delay '.e($dc).'">'.e($dl).'</span>':'—'?><td class="cl-go"><a href="?r=request&amp;id=<?=e($x['id'])?>" aria-label="Ouvrir la demande #<?=e($x['id'])?>"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a></tr>
 <?php endforeach ?></tbody></table></div><?php endif ?>
 <p class="cf-note">Consultation : l’affectation et le suivi commercial restent aux responsables des demandes.</p></section>

<?php elseif($tab==='rapports'): ?>
<section class="card wide cl-card dp-c"><form method="get" class="cl-tools"><input type="hidden" name="r" value="dept"><input type="hidden" name="tab" value="rapports">
 <label class="dp-date">Du <input type="date" name="from" value="<?=e($from)?>"></label><label class="dp-date">au <input type="date" name="to" value="<?=e($to)?>"></label>
 <button class="navy">Afficher</button><a class="btn ghost dark" href="<?=$u(['tab'=>'rapports','from'=>$from,'to'=>$to,'format'=>'csv'])?>">Exporter (CSV)</a></form>
 <?php $t0=date('Y-m-d'); $per=['7 derniers jours'=>[date('Y-m-d',strtotime('-6 days')),$t0],'30 derniers jours'=>[date('Y-m-d',strtotime('-29 days')),$t0],'Ce mois-ci'=>[date('Y-m-01'),$t0],
  'Mois dernier'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('last day of last month'))],'Cette année'=>[date('Y-01-01'),$t0]]; ?>
 <nav class="rq-periods" aria-label="Période du rapport"><span>Période :</span><?php foreach($per as $l=>[$a,$b]): ?><a href="<?=$u(['tab'=>'rapports','from'=>$a,'to'=>$b])?>"<?=$from===$a&&$to===$b?' class="on" aria-current="true"':''?>><?=e($l)?></a><?php endforeach ?></nav>
 <div class="cf-kpis dp-kpis dp-in"><div class="cf-kpi"><span>Étapes terminées</span><b><?=e($tot['done'])?></b></div><div class="cf-kpi"><span>Terminées après l’échéance</span><b><?=e($tot['late'])?></b></div>
  <div class="cf-kpi"><span>Respect des échéances</span><b><?=$tot['done']?e(round(100*($tot['done']-$tot['late'])/$tot['done'])).' %':'—'?></b></div><div class="cf-kpi"><span>Signalements</span><b><?=e($tot['inc'])?></b></div></div>
 <?php if(!$rows): ?><p class="cf-none">Aucun membre ni activité sur la période.</p><?php else: ?><div class="scroll"><table class="cl-table dp-stack"><thead><tr><th>Membre<th class="num">Étapes terminées<th class="num">Durée moyenne<th class="num">Après l’échéance<th class="num">Signalements</tr></thead><tbody>
 <?php foreach($rows as $x): ?><tr><td><b><?=e($x['name'])?></b><?=$x['member']?'':'<small class="dp-sub">Hors équipe actuelle</small>'?><td class="num"><?=e($x['done'])?><td class="num"><?=$x['avg']!==null?e(str_replace('.',',',(string)$x['avg'])).' h':'—'?><td class="num"><?=e($x['late'])?><td class="num"><?=e($x['inc'])?></tr><?php endforeach ?></tbody></table></div><?php endif ?>
 <p class="cf-note">Activité des bons de votre atelier sur la période (étapes terminées entre ces dates). Aucun montant n’est calculé ici.</p></section>
<?php endif ?>
<script src="<?=e(asset('stack.js'))?>" defer></script>
