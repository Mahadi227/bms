<?php /* Présences (023), lecture seule : journée (tous les employés), feuille individuelle du mois, pointages bruts des terminaux. */
$opt=fn(array $l,$cur=null)=>implode('',array_map(fn($k,$v)=>'<option value="'.e($k).'"'.((string)$cur===(string)$k?' selected':'').'>'.e($v).'</option>',array_keys($l),$l));
$tabs=['jour'=>'Journée','brut'=>'Pointages bruts']; ?>
<h1>Présences<?=$mode==='employe'?' – '.e($e['name']):''?></h1>
<?php require __DIR__.'/_hr_nav.php'; ?>
<nav class="subnav no-print" aria-label="Vue des présences"><?php foreach($tabs as $k=>$l): ?><a href="?r=attendance&amp;mode=<?=e($k)?>"<?=$mode===$k?' aria-current="page"':''?>><?=e($l)?></a><?php endforeach ?><?php if($mode==='employe'): ?><a aria-current="page">Feuille individuelle</a><?php endif ?></nav>
<?php if($mode==='jour'): ?>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="attendance"><label>Jour<input type="date" name="day" value="<?=e($day)?>" max="<?=e(date('Y-m-d'))?>"></label>
<label>Département<select name="dept"><option value="">Tous</option><?=$opt($depts,$dept?:null)?></select></label>
<label>Statut<select name="status"><option value="">Tous</option><?=$opt(['Présent'=>'Présents','Retard'=>'En retard','Absent'=>'Absents','Congé'=>'En congé','anomalie'=>'Anomalies','Repos'=>'Repos'],$status)?></select></label>
<?php if($agencies): ?><label>Agence<select name="agency"><option value="">Toutes</option><?=$opt($agencies,(int)get('agency')?:null)?></select></label><?php endif ?><label><button class="navy">Afficher</button></label></form>
<section class="card wide"><h2><?=e(count($rows))?> employé(s) · <?=e($day)?></h2><div class="scroll"><table><tr><th>Employé<th>Département<th>Horaire<th>Arrivée<th>Départ<th>Travaillé<th>Retard<th>Heures sup<th>Statut<th>Anomalie</tr>
<?php foreach($rows as $x): $d=$x['d']; ?><tr class="<?=$d['status']==='Absent'||$d['anomaly']?'low':''?>"><td><a href="?r=attendance&amp;mode=employe&amp;id=<?=e($x['e']['id'])?>&amp;month=<?=e(substr($day,0,7))?>"><?=e($x['e']['name'])?></a><td><?=e($x['e']['dept']??'—')?><td><?=e($x['e']['shift']??'—')?>
<td><?=e($d['in']??'—')?><td><?=e($d['out']??'—')?><td><?=e(hr_minutes($d['worked']))?><td><?=$d['late']?e($d['late']).' min':'—'?><td><?=e(hr_minutes($d['overtime']))?><td><?=e($d['status'])?>
<td><?=e($d['anomaly']??'')?><?php if(($d['anomaly']||$d['status']==='Absent') && can('attendance.prepare')): ?> <a class="no-print" href="?r=att_corrections&amp;employee=<?=e($x['e']['id'])?>&amp;day=<?=e($day)?>">corriger</a><?php endif ?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="10">Aucun employé.</tr><?php endif ?></table></div></section>
<?php elseif($mode==='employe'): $t=$C['tot']; ?>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="attendance"><input type="hidden" name="mode" value="employe"><input type="hidden" name="id" value="<?=e($e['id'])?>"><label>Mois<input type="month" name="month" value="<?=e($m)?>"></label><label><button class="navy">Afficher</button></label></form>
<p class="no-print"><button class="ghost dark" data-print>Imprimer</button><?php if(can('hr.export')): foreach(['pdf'=>'PDF','xlsx'=>'Excel','csv'=>'CSV'] as $fk=>$fl): ?> <a class="btn navy" href="?r=attendance&amp;mode=employe&amp;id=<?=e($e['id'])?>&amp;month=<?=e($m)?>&amp;format=<?=$fk?>">Exporter en <?=$fl?></a><?php endforeach; endif ?></p>
<section class="card wide"><h2>Feuille de présence <?=e($m)?> · <?=e($e['number'])?> · <?=e($e['dept']??'')?> · horaire <?=e($e['shift']??'aucun')?></h2>
<p>Jours ouvrés <b><?=e($t['workdays'])?></b> · présences <b><?=e($t['present'])?></b> · absences <b><?=e($t['absent'])?></b> · congés <b><?=e($t['leave'])?></b> · retards <b><?=e($t['late_count'])?></b> (<?=e($t['late'])?> min) · travaillé <b><?=e(hr_minutes($t['worked']))?></b> · heures sup <b><?=e(hr_minutes($t['overtime']))?></b></p>
<div class="scroll"><table><tr><th>Jour<th>Statut<th>Pointages<th>Arrivée<th>Départ<th>Pauses<th>Travaillé<th>Retard<th>Départ anticipé<th>Heures sup<th>Anomalie</tr>
<?php foreach($C['days'] as $day=>$d): ?><tr class="<?=$d['status']==='Absent'||$d['anomaly']?'low':''?>"><td><?=e($day)?><td><?=e($d['status'])?><td><?=e(implode(' ',array_map(fn($p)=>date('H:i',$p['ts']).($p['src']==='correction'?'*':''),$d['punches'])))?>
<td><?=e($d['in']??'—')?><td><?=e($d['out']??'—')?><td><?=e(hr_minutes($d['breaks']))?><td><?=e(hr_minutes($d['worked']))?><td><?=$d['late']?e($d['late']).' min':'—'?><td><?=$d['early']?e($d['early']).' min':'—'?><td><?=e(hr_minutes($d['overtime']))?><td><?=e($d['anomaly']??'')?></tr><?php endforeach ?></table></div>
<p class="hint">* pointage ajouté par une correction validée. Les pointages neutralisés par une correction ne sont pas comptés ; les originaux restent consultables dans « Pointages bruts ».</p></section>
<script src="<?=e(asset('print.js'))?>" defer></script>
<?php else: ?>
<form method="get" class="row filters no-print"><input type="hidden" name="r" value="attendance"><input type="hidden" name="mode" value="brut"><label>Du<input type="date" name="from" value="<?=e($P['from'])?>"></label><label>Au<input type="date" name="to" value="<?=e($P['to'])?>"></label>
<label>Département<select name="dept"><option value="">Tous</option><?=$opt($depts,$dept?:null)?></select></label><label class="check"><input type="checkbox" name="unknown" value="1"<?=get('unknown')==='1'?' checked':''?>> Non rattachés seulement</label><label><button class="navy">Afficher</button></label></form>
<section class="card wide"><h2><?=e(count($rows))?> pointage(s) brut(s)</h2><p class="hint">Données des terminaux telles que reçues : elles ne sont jamais modifiées. Une erreur se traite par une correction de pointage validée.</p><div class="scroll"><table><tr><th>Horodatage<th>N° d’enrôlement<th>Employé<th>Type<th>Source<th>Terminal<th>Lot<th>Remarque</tr>
<?php foreach($rows as $x): ?><tr class="<?=$x['employee_id']===null?'low':''?>"><td><?=e($x['punched_at'])?><td><?=e($x['enroll_no'])?><td><?=$x['employee_id']?'<a href="?r=employee&amp;id='.e($x['employee_id']).'">'.e($x['name']).'</a> <small>'.e($x['number']).'</small>':'<i>non rattaché</i>'?>
<td><?=e(PUNCH_KINDS[$x['kind']]??$x['kind'])?><td><?=e($x['source'])?><td><?=e($x['device']??'—')?><td>#<?=e($x['import_id'])?><td><?=$x['cancelled']?'neutralisé (correction #'.e($x['cancelled']).')':''?></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucun pointage.</tr><?php endif ?></table></div></section>
<?php endif ?>
