<?php /* Bon de production – fiche de transmission de travaux (reprise du modèle papier BMS). */
$done=in_array($pr['status'],['Terminée','Transmise','Livrée'],true);
$ops=implode(', ',array_unique(array_filter(array_map(fn($s)=>trim(($s['operator']??'').(!empty($s['mcode'])?' ('.$s['mcode'].')':'')),$steps)))) ?: '—';
$sel=array_filter(explode(',',(string)($pr['work_types']??''))); $types=has_prod_fiche()?prod_work_types():[];
foreach($sel as $t) if(!in_array($t,$types,true)) $types[]=$t;   // type retiré du paramétrage mais présent sur le bon
$dh=['title'=>'BON DE PRODUCTION','no'=>$pr['number'],'date'=>substr($pr['created_at'],0,10)]; ?>
<section class="paper" data-one-page>
<?php require __DIR__.'/_doc_head.php'; ?>
<div class="paper-grid2">
<div class="paper-box paper-state"><span class="chk<?=$done?'':' on'?>">en cours</span><span class="chk<?=$done?' on':''?>">terminé</span><small>Statut : <b><?=e(prod_label($pr['status']))?></b></small></div>
<table class="paper-kv"><tr><th>Machiniste en charge de la production</th><td><?=e($ops)?></td></tr>
<tr><th>Date de soumission du dossier</th><td><?=e(substr($pr['validated_at']??$pr['created_at'],0,10))?></td></tr>
<tr><th>Délai de livraison</th><td><b><?=e($pr['due_date']??'—')?></b></td></tr></table></div>

<div class="paper-line"><span class="paper-lbl"><b>1</b> Client – Numéro</span><div class="paper-box"><?=e($pr['customer'])?><?=$pr['phone']?' · '.e($pr['phone']):''?> · commande <?=e($pr['qnum']??'#'.$pr['quote_id'])?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>2</b> Travaux</span><div class="paper-checks"><?php foreach($types as $t): ?><span class="chk<?=in_array($t,$sel,true)?' on':''?>"><?=e($t)?></span><?php endforeach ?><?=$types?'':'—'?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>3</b> Tâches à exécuter</span><div class="paper-box"><?=e(($pr['tasks']??'')?:implode(', ',array_map(fn($i)=>$i['label'].' × '.($i['qty']+0),$items)))?></div></div>
<div class="paper-line"><span class="paper-lbl">Informations et détails à respecter</span><div class="paper-box tall pre"><?=e($pr['instructions']??'')?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>4</b> Dimensions / nombre de pièces</span><div class="paper-box">
<div class="paper-dims"><span>Largeur : <b><?=e(dim_txt($pr['width']??null,$pr['width_unit']??null)?:'……')?></b></span><span>Hauteur : <b><?=e(dim_txt($pr['height']??null,$pr['height_unit']??null)?:'……')?></b></span></div>
<p>Autres dimensions : <?=e(($pr['other_dims']??'')?:'—')?></p><p>Nombre à produire : <b><?=e($pr['qty_to_produce']??array_sum(array_map(fn($i)=>(int)$i['qty'],$items)))?></b></p></div></div>
<div class="paper-line"><span class="paper-lbl"><b>5</b> Résultat</span><div class="paper-box"><?=e($pr['result']??'')?><?=$pr['qc_note']?' Contrôle qualité : '.e(($pr['qc_status']??'').' – '.$pr['qc_note']):''?></div></div>

<table class="paper-table"><tr><th>Étape</th><th>Machiniste</th><th>Machine</th><th>Statut</th><th>Visa</th></tr>
<?php foreach($steps as $s): ?><tr><td><?=e($s['name'])?></td><td><?=e($s['operator']??'—')?></td><td><?=!empty($s['mcode'])?e($s['mcode'].' '.$s['machine']):'—'?></td><td><?=e($s['status'])?></td><td></td></tr><?php endforeach ?></table>
<?php if($exits): ?><p class="paper-note">Sorties de stock : <?php foreach($exits as $x): ?><?=e($x['number'])?> (<?=e($x['items'])?>) <?php endforeach ?></p><?php endif ?>

<div class="paper-signs three"><div>Signature service commercial</div><div>Signature assistante de direction</div><div>Signature responsable technique</div></div>
<p class="paper-caption">FICHE DE TRANSMISSION DE TRAVAUX</p>
<?php require __DIR__.'/_doc_foot.php'; ?>
<p class="paper-note">Imprimé le <?=e(date('Y-m-d H:i'))?> – document archivé dans BMS, toute modification ultérieure est tracée.</p>
</section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=production&amp;id=<?=e($pr['id'])?>">Retour</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
