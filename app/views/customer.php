<?php /* Dossier client : identité et actions, indicateurs, activité (demandes, bons, devis, visites, échanges), informations et numéros.
   Les formulaires (update, interaction, phone_add, phone_remove) et leurs champs sont ceux du module crm : seule la présentation change. */
$ic=fn($d)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
$w=preg_split('/\s+/u',trim($c['name']))?:['?']; $ini=mb_strtoupper(mb_substr($w[0],0,1).(count($w)>1?mb_substr(end($w),0,1):''));
$dt=function(?string $d,bool $time=false){ if(!$d) return '—'; $t=strtotime($d); return date('Y-m-d',$t)===date('Y-m-d')?'Aujourd’hui'.($time?' '.date('H:i',$t):''):date($time?'d/m/Y H:i':'d/m/Y',$t); };
/* Listes lues avec une ligne de plus que la limite : « + » seulement s'il en reste vraiment */
$moreVisits=count($visits)>20; $visits=array_slice($visits,0,20); $moreLog=count($interactions)>100; $interactions=array_slice($interactions,0,100);
$on=fn(?string $d)=>$d&&date('Y-m-d',strtotime($d))===date('Y-m-d')?'aujourd’hui':'le '.($d?date('d/m/Y',strtotime($d)):'—');
/* mailto : lien seulement pour une adresse sans caractère de paramètre (?, &, %, =, #), sinon texte simple (pas de Cc/Bcc injecté) */
$mailOk=$c['email'] && preg_match('/^[^?&%=#\s]+@[^?&%=#\s]+$/',$c['email']);
$tel=$c['phone']?preg_replace('/[^\d+]/','',$c['phone']):'';
/* WhatsApp : lien wa.me sur le numéro au format international (chiffres seuls), seulement pour un numéro reconnu */
$wa=function_exists('phone_normalize')&&($pn=phone_normalize($c['phone']))?substr($pn,1):'';
$won=0; foreach($quotes as $x) if(in_array($x['status'],$accepted,true)) $won+=(float)$x['total'];
$lastContact=$interactions[0]['created_at']??null;
$kindIc=['visite'=>'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>','appel'=>'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
 'email'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>','whatsapp'=>'<path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.1-5.7A8.4 8.4 0 1 1 21 11.5z"/>',
 'note'=>'<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>','relance'=>'<path d="M3 12a9 9 0 0 1 15.5-6.3L21 8M21 3v5h-5M21 12a9 9 0 0 1-15.5 6.3L3 16M3 21v-5h5"/>'];
$canReq=can('requests.create'); $canVisit=can('reception.queue'); ?>
<p class="back-link"><a href="?r=customers">← Clients et prospects</a></p>

<section class="card wide cf-hero" aria-labelledby="cf-name">
 <div class="cf-id"><span class="cf-av" aria-hidden="true"><?=e($ini)?></span>
  <div class="cf-idt"><h1 id="cf-name"><?=e($c['name'])?> <span class="badge <?=$c['kind']==='client'?'ok':''?>"><?=e(ucfirst($c['kind']))?></span></h1>
   <p class="cf-meta"><?php if($c['company']): ?><span><?=e($c['company'])?></span><?php endif ?><span>Fiche créée <?=e($on($c['created_at']))?></span><span>Responsable : <?=e($c['owner']??'non attribué')?></span></p>
   <p class="cf-contact"><?php if($c['phone']): ?><a class="cf-chip" href="tel:<?=e($tel)?>"><?=$ic($kindIc['appel'])?><?=e($c['phone'])?></a><?php if($wa): ?><a class="cf-chip wa" href="https://wa.me/<?=e($wa)?>" target="_blank" rel="noopener noreferrer" title="Écrire sur WhatsApp"><?=$ic($kindIc['whatsapp'])?>WhatsApp</a><?php endif ?><?php else: ?><span class="cf-chip off"><?=$ic($kindIc['appel'])?>Aucun numéro</span><?php endif ?>
   <?php if($c['email']): ?><?php if($mailOk): ?><a class="cf-chip" href="mailto:<?=e($c['email'])?>" title="<?=e($c['email'])?>"><?=$ic($kindIc['email'])?><span><?=e($c['email'])?></span></a><?php else: ?><span class="cf-chip"><?=$ic($kindIc['email'])?><span><?=e($c['email'])?></span></span><?php endif ?><?php endif ?></p></div></div>
 <?php if($canVisit||$canReq): ?><div class="cf-actions">
  <?php if($canVisit): ?><a class="btn" href="?r=reception_visit&amp;customer=<?=e($c['id'])?>">Enregistrer une visite</a><?php endif ?>
  <?php if($canReq): ?><a class="btn navy" href="?r=request_new&amp;customer=<?=e($c['id'])?>">Nouvelle demande</a><?php if(has_request_fiche()): ?><a class="btn ghost dark" href="?r=bp_new&amp;customer=<?=e($c['id'])?>">Bon de production</a><?php endif ?><?php endif ?>
 </div><?php endif ?>
</section>

<div class="cf-kpis">
 <?php if($seeReq): ?><a class="cf-kpi" href="#cf-req"><span>Demandes</span><b><?=e(count($requests))?></b></a><?php endif ?>
 <?php if($seeQuotes): ?><a class="cf-kpi" href="#cf-quotes"><span>Devis et commandes</span><b><?=e(count($quotes))?></b></a><?php if($amounts): ?><div class="cf-kpi"><span>Affaires gagnées</span><b><?=fcfa($won)?></b></div><?php endif ?><?php endif ?>
 <?php if($seeProds): ?><a class="cf-kpi" href="#cf-prods"><span>Bons de production</span><b><?=e(count($prods))?></b></a><?php endif ?>
 <a class="cf-kpi" href="#cf-visits"><span>Visites</span><b><?=e(count($visits))?><?=$moreVisits?'+':''?></b></a>
 <a class="cf-kpi" href="#cf-log"><span>Dernier contact</span><b class="sm"><?=e($dt($lastContact))?></b></a>
</div>

<div class="cf-layout">
<div class="cf-main">
<?php if($seeReq): ?><section class="card cf-sec" id="cf-req"><h2>Demandes <small><?=e(count($requests))?></small></h2>
 <?php if(!$requests): ?><p class="cf-none">Aucune demande pour ce client.</p><?php else: ?><div class="scroll"><table class="cl-table"><thead><tr><th>N°<th>Date<th>Objet<th>Statut<th>Affectée à</tr></thead><tbody>
 <?php foreach($requests as $x): ?><tr><td><a href="?r=request&amp;id=<?=e($x['id'])?>"><b>#<?=e($x['id'])?></b></a><td class="cl-last"><?=e($dt($x['created_at']))?><td><?=e($x['subject'])?><td><span class="badge"><?=e($x['status'])?></span><td><?=e($x['assignee']??'—')?></tr><?php endforeach ?></tbody></table></div><?php endif ?></section><?php endif ?>

<?php if($prods): $full=can('production.view')||can('production.manage'); ?><section class="card cf-sec" id="cf-prods"><h2>Bons de production <small><?=e(count($prods))?></small></h2><?php if(!$full): ?><p class="cf-note">Consultation seule : les informations techniques sont tenues par la production.</p><?php endif ?>
 <div class="scroll"><table class="cl-table"><thead><tr><th>N°<th>Commande<th>Créé le<th>Délai<th>Statut<th>Contrôle qualité<th><span class="sr-only">Actions</span></tr></thead><tbody>
 <?php foreach($prods as $x): $late=$x['due_date']&&$x['due_date']<date('Y-m-d')&&!in_array($x['status'],PROD_CLOSED,true); ?><tr><td><b><?=e($x['number'])?></b><td><?=e($x['qnum']??'#'.$x['qid'])?><td class="cl-last"><?=e($dt($x['created_at']))?><td class="cl-last"><?=e($x['due_date']?$dt($x['due_date']):'—')?><?=$late?' <span class="badge warn">en retard</span>':''?><td><span class="badge<?=in_array($x['status'],['Terminée','Transmise','Livrée'],true)?' ok':''?>"><?=e($x['status'])?></span><td><?=e($x['qc_status']??'—')?>
 <td class="cf-links"><?php if($full): ?><a href="?r=production&amp;id=<?=e($x['id'])?>">Ouvrir</a><?php endif ?><a href="?r=production&amp;id=<?=e($x['id'])?>&amp;format=print">Imprimer</a></tr><?php endforeach ?></tbody></table></div></section>
<?php elseif($seeProds): ?><section class="card cf-sec" id="cf-prods"><h2>Bons de production <small>0</small></h2><p class="cf-none">Aucun bon de production pour ce client.</p></section><?php endif ?>

<?php if($seeQuotes): ?><section class="card cf-sec" id="cf-quotes"><h2>Devis et commandes <small><?=e(count($quotes))?></small></h2>
 <?php if(!$quotes): ?><p class="cf-none">Aucun devis pour ce client.</p><?php else: ?><div class="scroll"><table class="cl-table"><thead><tr><th>N°<th>Date<th>Statut<?php if($amounts): ?><th class="num">Montant<th>Statut financier<?php endif ?></tr></thead><tbody>
 <?php foreach($quotes as $x): ?><tr><td><a href="?r=quote&amp;id=<?=e($x['id'])?>"><b><?=e(qnum($x))?></b></a><td class="cl-last"><?=e($dt($x['created_at']))?><td><span class="badge<?=in_array($x['status'],$accepted,true)?' ok':''?>"><?=e($x['status'])?></span><?php if($amounts): ?><td class="num"><?=fcfa($x['total'])?><td><?=e(fin_status($x))?><?php endif ?></tr><?php endforeach ?></tbody></table></div><?php endif ?></section><?php endif ?>

<section class="card cf-sec" id="cf-visits"><h2>Visites <small><?=e(count($visits))?><?=$moreVisits?' dernières':''?></small></h2>
 <?php if(!$visits): ?><p class="cf-none">Aucune visite enregistrée.</p><?php else: ?><div class="scroll"><table class="cl-table"><thead><tr><th>Date<th>Ticket<th>Motif<th>Département<th>Statut</tr></thead><tbody>
 <?php foreach($visits as $v): ?><tr><td class="cl-last"><?=e($dt($v['created_at'],true))?><td><b><?=e($v['ticket_no'])?></b><td><?=e($v['purpose'])?><td><?=e($v['dept']??'—')?><td><span class="badge"><?=e($v['status'])?></span></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card cf-sec" id="cf-log"><h2>Historique des interactions <small><?=e(count($interactions))?><?=$moreLog?' dernières':''?></small></h2>
 <?php if(!$interactions): ?><p class="cf-none">Aucune interaction.</p><?php else: ?><ol class="cf-feed">
 <?php foreach($interactions as $i): ?><li><span class="cf-dot k-<?=e($i['kind'])?>"><?=$ic($kindIc[$i['kind']]??$kindIc['note'])?></span><div><p class="cf-fh"><b><?=e(INTERACTION_KINDS[$i['kind']]??$i['kind'])?></b><span><?=e($i['name'])?> · <?=e($dt($i['created_at'],true))?></span></p>
  <p class="cf-fc"><?=e($amounts?$i['content']:preg_replace('/[\d  .]+ FCFA/u','…',$i['content']))?></p></div></li><?php endforeach ?></ol><?php endif ?></section>
</div>

<div class="cf-side">
<section class="card cf-sec"><h2>Ajouter une interaction</h2>
 <form method="post" class="cf-form"><?=field()?><input type="hidden" name="action" value="interaction"><input type="hidden" name="id" value="<?=e($c['id'])?>">
  <label>Type<select name="kind"><?php foreach(INTERACTION_KINDS as $k=>$l): ?><option value="<?=e($k)?>"><?=e($l)?></option><?php endforeach ?></select></label>
  <label>Contenu<textarea name="content" required maxlength="1000" rows="3" placeholder="Ce qui a été dit, demandé ou convenu…"></textarea></label>
  <button class="navy">Ajouter au dossier</button></form></section>

<section class="card cf-sec"><h2>Informations</h2>
 <dl class="cf-dl"><div><dt>Téléphone</dt><dd><?=e($c['phone']?:'—')?></dd></div><div><dt>E-mail</dt><dd><?=e($c['email']?:'—')?></dd></div>
 <?php if($manage): ?><div><dt>Société</dt><dd><?=e($c['company']?:'—')?></dd></div><div><dt>Adresse</dt><dd><?=e($c['address']?:'—')?></dd></div><?php endif ?>
 <div><dt>Responsable</dt><dd><?=e($c['owner']??'—')?></dd></div><?php if($manage && $c['notes']): ?><div class="cf-dl-notes"><dt>Notes</dt><dd><?=e($c['notes'])?></dd></div><?php endif ?></dl>
 <?php if($manage): ?><details class="cf-edit"><summary>Modifier la fiche</summary>
 <form method="post" class="cf-form"><?=field()?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=e($c['id'])?>">
  <label>Nom<input name="name" value="<?=e($c['name'])?>" required maxlength="120"></label><label>Société<input name="company" value="<?=e($c['company'])?>" maxlength="120"></label>
  <label>Téléphone principal<input name="phone" value="<?=e($c['phone'])?>"<?=has_persons()?' data-phone-lookup="crm" data-self-person="'.(int)$c['person_id'].'" inputmode="tel" autocomplete="tel"':''?>></label>
  <?php if(has_persons()): ?><label>Motif du changement de numéro <small>(obligatoire si vous remplacez le numéro principal)</small><input name="phone_reason" maxlength="255"></label><?php endif ?>
  <label>E-mail<input type="email" name="email" value="<?=e($c['email'])?>" maxlength="160"></label><label>Adresse<input name="address" value="<?=e($c['address'])?>" maxlength="255"></label>
  <label>Notes<textarea name="notes" maxlength="1000" rows="3"><?=e($c['notes'])?></textarea></label>
  <div class="cf-two"><label>Type<select name="kind"><option value="prospect">Prospect</option><option value="client"<?=$c['kind']==='client'?' selected':''?>>Client</option></select></label>
  <label>Responsable commercial<select name="owner_id"><option value="0">—</option><?php foreach($owners as $id=>$n): ?><option value="<?=e($id)?>"<?=$id==$c['owner_id']?' selected':''?>><?=e($n)?></option><?php endforeach ?></select></label></div>
  <button>Enregistrer</button></form></details><?php endif ?></section>

<?php if(has_persons() && ($phones || $manage)): ?><section class="card cf-sec"><h2>Numéros de téléphone <?php if($profiles>1): ?><span class="badge">Même personne : <?=e($profiles)?> profils</span><?php endif ?></h2>
 <?php if(!$phones): ?><p class="cf-none"><?=$c['phone']?'Numéro « '.e($c['phone']).' » non vérifié (doublon ou format invalide) : <a href="?r=phone_conflicts">résoudre</a>.':'Aucun numéro.'?></p><?php else: ?><ul class="cf-phones">
 <?php foreach($phones as $x): ?><li><div><b><?=e(phone_display($x['normalized']))?></b> <?=$x['is_primary']?'<span class="badge ok">Principal</span>':''?><small><?=e(PHONE_LABELS[$x['label']]??$x['label'])?> · ajouté <?=e($on($x['created_at']))?></small></div>
  <?php if($manage && !$x['is_primary']): ?><form method="post" class="mini"><?=field()?><input type="hidden" name="action" value="phone_remove"><input type="hidden" name="id" value="<?=e($c['id'])?>"><input type="hidden" name="phone_id" value="<?=e($x['id'])?>"><input name="reason" placeholder="Motif" class="motif" required><button class="ghost dark small">Retirer</button></form><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
 <?php if($manage): ?><form method="post" class="cf-form mt"><?=field()?><input type="hidden" name="action" value="phone_add"><input type="hidden" name="id" value="<?=e($c['id'])?>"><label>Ajouter un numéro secondaire<input name="phone" required inputmode="tel" data-phone-lookup="crm" data-self-person="<?=e((int)$c['person_id'])?>" placeholder="+227 …"></label>
  <div class="cf-two"><label>Type<select name="label"><?php foreach(PHONE_LABELS as $k=>$l): ?><option value="<?=e($k)?>"><?=e($l)?></option><?php endforeach ?></select></label><label><span class="sr-only">Valider</span><button class="navy">Ajouter</button></label></div></form><?php endif ?>
 <?php if($phist): ?><details class="mt"><summary>Historique des numéros</summary><ul class="cf-hist"><?php foreach($phist as $h): ?><li><b><?=e($h['action'])?></b> <?=e(phone_display($h['old_normalized'])?:'—')?> → <?=e(phone_display($h['new_normalized'])?:'—')?><small><?=e($h['author']??'Système')?> · <?=e($dt($h['created_at'],true))?><?=$h['reason']?' · '.e($h['reason']):''?></small></li><?php endforeach ?></ul></details><?php endif ?>
</section><?php endif ?>
</div>
</div>
<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
