<?php /* Aperçu imprimable du bon de production saisi à l'accueil (r=request&format=print) : même modèle papier que production_print.php.
   Avant la création du bon par la production, le document porte le numéro de la demande ; ensuite, le numéro BP. */
$sel=array_filter(explode(',',(string)($x['work_types']??''))); $types=has_prod_fiche()?prod_work_types():[];
foreach($sel as $t) if(!in_array($t,$types,true)) $types[]=$t;   // type retiré du paramétrage mais présent sur la fiche
$dh=['title'=>'BON DE PRODUCTION','no'=>$bp?$bp['number']:'Demande #'.$x['id'],'date'=>date('d/m/Y',strtotime($x['created_at'])),
  'extra'=>$bp?'':'<p><small>N° BP attribué par la production à la validation</small></p>']; ?>
<p class="no-print back-link"><a href="?r=request&amp;id=<?=e($x['id'])?>">← Demande #<?=e($x['id'])?></a></p>
<section class="paper rq-print" data-one-page>
<?php require __DIR__.'/_doc_head.php'; ?>
<div class="paper-grid2">
<div class="paper-box paper-state"><span class="chk on">en cours</span><span class="chk">terminé</span><small>Statut : <b><?=e($bp?$bp['status']:'En attente de la commande')?></b></small></div>
<table class="paper-kv"><tr><th>Machiniste en charge de la production</th><td><?=e($bp?'—':'À affecter (responsable de production)')?></td></tr>
<tr><th>Date de soumission du dossier</th><td><?=e(date('d/m/Y',strtotime($x['created_at'])))?></td></tr>
<tr><th>Délai de livraison</th><td><b><?=e($x['due_date']?date('d/m/Y',strtotime($x['due_date'])):'—')?></b></td></tr></table></div>

<div class="paper-line"><span class="paper-lbl"><b>1</b> Client – Numéro</span><div class="paper-box"><?=e($x['customer'])?><?=$x['phone']?' · '.e($x['phone']):''?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>2</b> Travaux</span><div class="paper-checks"><?php foreach($types as $t): ?><span class="chk<?=in_array($t,$sel,true)?' on':''?>"><?=e($t)?></span><?php endforeach ?><?=$types?'':'—'?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>3</b> Tâches à exécuter</span><div class="paper-box pre"><?=e(($x['tasks']??'')!==''?str_replace(' ; ',"\n",$x['tasks']):'')?></div></div>
<div class="paper-line"><span class="paper-lbl">Informations et détails à respecter</span><div class="paper-box tall pre"><?=e($x['details']??'')?></div></div>
<div class="paper-line"><span class="paper-lbl"><b>4</b> Dimensions / nombre de pièces</span><div class="paper-box">
<div class="paper-dims"><span>Largeur : <b><?=e(dim_txt($x['width']??null,$x['width_unit']??null)?:'……')?></b></span><span>Hauteur : <b><?=e(dim_txt($x['height']??null,$x['height_unit']??null)?:'……')?></b></span></div>
<p>Autres dimensions : <?=e(($x['other_dims']??'')?:'—')?></p><p>Nombre à produire : <b><?=e($x['qty_to_produce']??'—')?></b></p></div></div>
<div class="paper-line"><span class="paper-lbl"><b>5</b> Résultat</span><div class="paper-box"></div></div>

<div class="paper-signs three"><div>Signature service commercial</div><div>Signature assistante de direction</div><div>Signature responsable technique</div></div>
<p class="paper-caption">FICHE DE TRANSMISSION DE TRAVAUX</p>
<?php require __DIR__.'/_doc_foot.php'; ?>
<p class="paper-note">Imprimé le <?=e(date('d/m/Y H:i'))?> – fiche de la demande #<?=e($x['id'])?>, saisie par <?=e($x['creator'])?>.</p>
</section>
<p class="no-print"><button class="navy" data-print>Imprimer</button> <a href="?r=request&amp;id=<?=e($x['id'])?>">Retour à la demande</a></p>
<script src="<?=e(asset('print.js'))?>" defer></script>
