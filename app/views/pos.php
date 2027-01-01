<?php /* Vente comptoir (POS) : espace de caisse sombre — en-tête (agence, heure, état de la caisse), catalogue (recherche,
   catégories = activités, tuiles) et panier (client, lignes, totaux, remise, encaissement). Les formulaires (add, customer, dec/set/inc,
   discount, pay, clear) et leurs champs sont ceux du module pos : seule la présentation change, le serveur recalcule tout. */
$me=user(); $cq=get('cq');
$url=function(array $p=[]) use($search,$cat){ $p+=['q'=>$search,'cat'=>$cat]; $s='?r=pos'; if($p['q']!=='') $s.='&amp;q='.urlencode($p['q']); if($p['cat']) $s.='&amp;cat='.(int)$p['cat']; return $s; };
$act=$url();   // les formulaires reviennent sur la même recherche et la même catégorie
$ic=fn(string $p)=>'<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>';
$ini=function(string $n){ $w=preg_split('/\s+/u',trim(preg_replace('/[^\p{L}\p{N}\s]/u',' ',$n))); return mb_strtoupper(mb_substr($w[0]??'',0,1).mb_substr($w[1]??'',0,1)); };
$inT=[]; $nArt=0; foreach($lines as $l){ $inT[$l['service_id']]=($inT[$l['service_id']]??0)+$l['qty']; $nArt+=$l['qty']; }
$opened=$sess?(date('Y-m-d',strtotime($sess['opened_at']))===date('Y-m-d')?'ouverte à '.date('H:i',strtotime($sess['opened_at'])):'ouverte le '.date('d/m/Y H:i',strtotime($sess['opened_at']))):'';
$trash=$ic('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>');
$cartIc=$ic('<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.5 12h11L21 7H6"/>');
?>
<div class="pos-app">
<header class="pos-top">
 <div class="pos-brand"><h1>Vente comptoir</h1><p><?=e($me['agency']??'')?><?=$sess?' · Caisse #'.e($sess['id']).' '.e($opened):''?></p></div>
 <time class="pos-clock" data-pos-clock datetime="<?=e(date('c'))?>"><?=e(date('H:i:s'))?></time>
 <div class="pos-tools"><span class="pos-state<?=$sess?' on':''?>"><i aria-hidden="true"></i><?=$sess?'Caisse ouverte':'Caisse fermée'?></span>
  <a class="pos-ibtn" href="?r=register" title="Ma caisse"><?=$ic('<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M16 15h2"/>')?><span>Ma caisse</span></a>
  <a class="pos-ibtn" href="?r=transactions" title="Historique"><?=$ic('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>')?><span>Historique</span></a>
  <?php if(can('payments.record')): ?><a class="pos-ibtn" href="?r=dues" title="Soldes à encaisser"><?=$ic('<path d="M6 3h12M6 21h12M7 3c0 5 10 5 10 9s-10 4-10 9"/>')?><span>Soldes</span></a><?php endif ?></div>
</header>

<?php if(!$sess): ?><section class="pos-closed" aria-labelledby="pos-cl"><div><h2 id="pos-cl">Ouvrez la caisse pour encaisser</h2><p>Saisissez le fond de caisse. Vous pouvez préparer le panier en attendant.</p></div>
 <?php if(can('cash.session')): ?><form method="post" action="?r=register" class="pos-open"><?=field()?><input type="hidden" name="action" value="open"><label>Fond de caisse (FCFA)<input name="float" inputmode="numeric" required value="0"></label><button class="pos-cta">Ouvrir la caisse</button></form>
 <?php else: ?><p class="pos-muted">Vous n’avez pas la permission d’ouvrir une caisse.</p><?php endif ?></section><?php endif ?>

<div class="pos-body">
<section class="pos-shop" aria-labelledby="pos-c"><h2 id="pos-c" class="sr">Produits et services</h2>
 <form method="get" class="pos-search" role="search"><input type="hidden" name="r" value="pos"><?php if($cat): ?><input type="hidden" name="cat" value="<?=e($cat)?>"><?php endif ?>
  <label class="pos-sfield"><span class="sr">Rechercher un produit ou service</span><?=$ic('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')?><input name="q" value="<?=e($search)?>" placeholder="Chercher un produit ou un service" autocomplete="off"></label>
  <?php if($search!==''): ?><a class="pos-ibtn" href="<?=$url(['q'=>''])?>" title="Effacer la recherche"><?=$ic('<path d="M6 6l12 12M18 6 6 18"/>')?><span class="sr">Effacer la recherche</span></a><?php endif ?>
  <button class="pos-cta">Rechercher</button></form>
 <?php if($cats): ?><nav class="pos-cats" aria-label="Catégories"><small>Catégories</small><div>
  <a href="<?=$url(['cat'=>0])?>"<?=!$cat?' class="on" aria-current="true"':''?>>Tout <b><?=e($nAll)?></b></a>
  <?php foreach($cats as $k=>$c): ?><a href="<?=$url(['cat'=>$k])?>"<?=$cat===$k?' class="on" aria-current="true"':''?>><?=e($c['name'])?> <b><?=e($c['n'])?></b></a><?php endforeach ?></div></nav><?php endif ?>
 <?php if($list): ?><div class="pos-grid"><?php foreach($list as $s): $n=$inT[$s['id']]??0; ?><form method="post" action="<?=$act?>"><?=field()?><input type="hidden" name="action" value="add"><input type="hidden" name="service_id" value="<?=e($s['id'])?>"><button class="pos-tile<?=$n?' on':''?>"><span class="pos-thumb h<?=e((int)$s['activity_id']%6)?>" aria-hidden="true"><?=e($ini($s['name']))?></span><span class="sr">Ajouter au ticket : </span><strong><?=e($s['name'])?></strong><b><?=fcfa($s['unit_price'])?></b><?php if($s['activity']): ?><small><?=e($s['activity'])?></small><?php endif ?><?php if($n): ?><em><span aria-hidden="true">× <?=e($n)?></span><span class="sr">, déjà <?=e($n)?> au ticket</span></em><?php endif ?></button></form><?php endforeach ?></div>
 <?php else: ?><p class="pos-none">Aucun produit ou service trouvé<?=$search!==''?' pour « '.e($search).' »':''?>.</p><?php endif ?>
 <?php if($lines): ?><a class="pos-bar" href="#pos-t"><span>Voir le panier · <?=e($nArt)?> article<?=$nArt>1?'s':''?></span><b><?=fcfa($T['total'])?></b></a><?php endif ?>
</section>

<section class="pos-cart" aria-labelledby="pos-t">
 <div class="pos-chead"><h2 id="pos-t"><?=$cartIc?>Panier <span class="pos-count"><?=e(count($lines))?></span></h2>
  <?php if($lines): ?><form method="post" action="<?=$act?>"><?=field()?><input type="hidden" name="action" value="clear"><button class="pos-ibtn" title="Vider le ticket"><?=$trash?><span class="sr">Vider le ticket</span></button></form><?php endif ?></div>
 <p class="pos-csub"><?=e(count($lines))?> produit<?=count($lines)>1?'s':''?> · <?=e($nArt)?> unité<?=$nArt>1?'s':''?></p>

 <div class="pos-client"><span class="pos-av" aria-hidden="true"><?=$ic('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')?></span><div><small>Client</small><?php if($customer): ?><b><?=e($customer['name'])?></b><?php if($customer['phone']): ?><span><?=e($customer['phone'])?></span><?php endif ?><?php else: ?><b>Client comptoir</b><span>non identifié</span><?php endif ?></div>
  <?php if($customer): ?><form method="post" action="<?=$act?>"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="0"><button class="pos-ghost">Client comptoir</button></form><?php endif ?></div>
 <details class="pos-pick"<?=(!$customer && !$lines) || $cq!==''?' open':''?>><summary><?=$customer?'Changer de client':'Identifier le client'?></summary>
  <?php if(has_persons()): ?><form method="post" action="<?=$act?>" class="phone-pick"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="" data-person-customer data-autosubmit><label>Client par téléphone<input data-phone-lookup="pos" inputmode="tel" autocomplete="tel" placeholder="+227 90 00 00 00" aria-describedby="pos-phone-help"></label></form><p id="pos-phone-help" class="sr">Saisissez le numéro complet : le client est proposé automatiquement.</p><?php endif ?>
  <form method="get" class="pos-inline"><input type="hidden" name="r" value="pos"><?php if($search!==''): ?><input type="hidden" name="q" value="<?=e($search)?>"><?php endif ?><?php if($cat): ?><input type="hidden" name="cat" value="<?=e($cat)?>"><?php endif ?><label>Chercher un client<input name="cq" value="<?=e($cq)?>" placeholder="Nom ou téléphone"></label><button class="pos-ghost">Chercher</button></form>
  <?php if($custs): ?><ul class="pos-custs"><?php foreach($custs as $c): ?><li><form method="post" action="<?=$act?>"><?=field()?><input type="hidden" name="action" value="customer"><input type="hidden" name="customer_id" value="<?=e($c['id'])?>"><span><?=e($c['name'])?> <small><?=e($c['phone']??'')?></small></span><button class="pos-ghost">Choisir</button></form></li><?php endforeach ?></ul><?php endif ?>
  <?php if($cq!=='' && !$custs): ?><p class="pos-none">Aucun client trouvé<?=can('crm.create')?' – <a href="?r=customer_new&amp;s='.e(rawurlencode($cq)).'">créer la fiche</a>':''?>.</p><?php endif ?>
 </details>

 <?php if($lines): ?><ul class="pos-lines"><?php foreach($lines as $l): ?><li><span class="pos-thumb sm h<?=e((int)($svcAct[$l['service_id']]??0)%6)?>" aria-hidden="true"><?=e($ini($l['label']))?></span>
  <div class="pos-lmain"><div class="pos-lhead"><b><?=e($l['label'])?></b><b class="pos-lsum"><?=fcfa($l['qty']*$l['unit_price'])?></b></div><small><?=fcfa($l['unit_price'])?> l’unité</small>
  <div class="pos-lrow"><form method="post" action="<?=$act?>" class="pos-qty"><?=field()?><input type="hidden" name="service_id" value="<?=e($l['service_id'])?>"><button name="action" value="dec" aria-label="Retirer une unité de <?=e($l['label'])?>">−</button><input name="qty" value="<?=e($l['qty'])?>" size="3" inputmode="numeric" aria-label="Quantité de <?=e($l['label'])?>"><button name="action" value="inc" aria-label="Ajouter une unité de <?=e($l['label'])?>">+</button><button name="action" value="set" class="pos-ok" aria-label="Appliquer la quantité de <?=e($l['label'])?>">OK</button></form>
  <form method="post" action="<?=$act?>"><?=field()?><input type="hidden" name="service_id" value="<?=e($l['service_id'])?>"><input type="hidden" name="action" value="set"><input type="hidden" name="qty" value="0"><button class="pos-ibtn sm" title="Retirer <?=e($l['label'])?> du ticket"><?=$trash?><span class="sr">Retirer <?=e($l['label'])?> du ticket</span></button></form></div></div></li><?php endforeach ?></ul>
 <?php else: ?><div class="pos-empty"><?=$cartIc?><p>Panier vide</p><small>Touchez un produit ou un service pour l’ajouter.</small></div><?php endif ?>

 <?php if($lines): ?><div class="pos-foot">
  <dl class="pos-sums"><div><dt>Sous-total</dt><dd><?=fcfa($T['sub'])?></dd></div><?php if($T['disc']): ?><div><dt>Remise :</dt><dd>−<?=fcfa($T['disc'])?></dd></div><?php endif ?><?php if($T['tax']): ?><div><dt><?=e(tax_label())?> (<?=e((float)$T['rate'])?> %)</dt><dd><?=fcfa($T['tax'])?></dd></div><?php endif ?>
  <div class="pos-total"><dt>Total</dt><dd class="total"><?=fcfa($T['total'])?></dd></div></dl>
  <?php if(can('pos.discount')): ?><details class="pos-pick"<?=$T['disc']?' open':''?>><summary>Remise<?=$T['disc']?' appliquée':''?></summary><form method="post" action="<?=$act?>" class="pos-inline"><?=field()?><input type="hidden" name="action" value="discount"><label>Remise (FCFA, max <?=e($maxDisc)?> %)<input name="discount" inputmode="numeric" value="<?=e($T['disc'])?>"></label><button class="pos-ghost">Appliquer</button></form></details><?php endif ?>
  <?php if($sess): ?><form method="post" action="<?=$act?>" class="pos-pay"><?=field()?><input type="hidden" name="action" value="pay"><input type="hidden" name="token" value="<?=e($token)?>">
   <div class="pos-two"><label>Moyen de paiement<select name="method"><?php foreach($methods as $m): ?><option><?=e($m)?></option><?php endforeach ?></select></label>
   <label>Montant reçu (FCFA)<input name="tendered" inputmode="numeric" required value="<?=e($T['total'])?>"></label></div>
   <label>Référence <small>(obligatoire hors espèces)</small><input name="reference" maxlength="60"></label>
   <p class="pos-muted">Espèces : la monnaie à rendre est calculée. Montant inférieur au total = paiement partiel (client identifié obligatoire).</p>
   <button class="pos-go"><?=$ic('<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/>')?>Encaisser · <?=fcfa($T['total'])?></button></form>
  <?php else: ?><p class="pos-none">Ouvrez la caisse pour encaisser ce panier.</p><?php endif ?>
 </div><?php endif ?>
</section></div></div>

<script src="<?=e(asset('pos.js'))?>" defer></script>
<?php if(has_persons()): ?><script src="<?=e(asset('phone.js'))?>" defer></script><?php endif ?>
