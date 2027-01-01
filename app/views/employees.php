<?php /* Personnel (023) : liste filtrée et enregistrement d'un employé (compte BMS facultatif). */
$opt=fn(array $l,$cur=null,bool $kv=true)=>implode('',array_map(fn($k,$v)=>'<option value="'.e($kv?$k:$v).'"'.((string)$cur===(string)($kv?$k:$v)?' selected':'').'>'.e($v).'</option>',array_keys($l),$l)); ?>
<h1>Personnel</h1>
<?php require __DIR__.'/_hr_nav.php'; ?>
<?php if($canCreate): ?><details class="card wide paper-form" id="new"<?=get('new')==='1'?' open':''?>><summary><b>Enregistrer un employé</b> <small>un compte BMS n’est pas nécessaire ; s’il existe, il est rattaché par le numéro de téléphone</small></summary>
<form method="post"><?=field()?><input type="hidden" name="action" value="create">
<div class="row"><label class="grow">Nom complet<input name="name" required maxlength="120"></label><label>Téléphone<input name="phone" maxlength="30" placeholder="+227…"></label><label>E-mail<input type="email" name="email" maxlength="160"></label></div>
<div class="row"><?php if($agencies): ?><label>Agence<select name="agency_id"><?=$opt($agencies)?></select></label><?php endif ?><label>Département<select name="department_id"><option value="">—</option><?=$opt($depts)?></select></label>
<label class="grow">Fonction<input name="job_title" maxlength="120"></label><label>Contrat<select name="contract_type" required><option value="">—</option><?=$opt(CONTRACT_TYPES,null,false)?></select></label></div>
<div class="row"><label>Date d’embauche<input type="date" name="hire_date" required value="<?=e(date('Y-m-d'))?>"></label><label>Fin de contrat<input type="date" name="contract_end"></label>
<label>Horaire<select name="shift_id"><option value="">—</option><?=$opt($shifts)?></select></label><label>N° d’enrôlement terminal<input name="enroll_no" maxlength="20"></label>
<?php if($canSalary): ?><label>Salaire (FCFA)<input name="salary" inputmode="numeric"></label><?php endif ?></div>
<div class="row"><label>Naissance<input type="date" name="birth_date"></label><label>Sexe<select name="gender"><option value="">—</option><option value="F">F</option><option value="M">M</option></select></label>
<label>N° pièce d’identité<input name="national_id" maxlength="40"></label><label>Expire le<input type="date" name="id_expires"></label><label>N° sécurité sociale<input name="social_number" maxlength="40"></label></div>
<div class="row"><label class="grow">Adresse<input name="address" maxlength="255"></label><label class="grow">Contact d’urgence<input name="emergency_contact" maxlength="160"></label></div>
<div class="paper-actions"><button class="navy">Enregistrer</button></div></form></details><?php endif ?>
<form method="get" class="row filters"><input type="hidden" name="r" value="employees"><label class="grow">Recherche<input name="q" value="<?=e($f['q'])?>" placeholder="Nom, matricule, fonction, n° d’enrôlement"></label>
<label>Département<select name="dept"><option value="">Tous</option><?=$opt($depts,$f['dept']?:null)?></select></label>
<label>Statut<select name="status"><option value="">En activité</option><?=$opt(EMP_STATUSES,$f['status'],false)?></select></label>
<?php if($agencies): ?><label>Agence<select name="agency"><option value="">Toutes</option><?=$opt($agencies,(int)get('agency')?:null)?></select></label><?php endif ?><label><button class="navy">Filtrer</button></label></form>
<section class="card wide"><h2><?=e(count($rows))?> employé(s)</h2><div class="scroll"><table><tr><th>Matricule<th>Nom<th>Département<th>Fonction<th>Contrat<th>Horaire<th>Enrôlement<th>Statut</tr>
<?php foreach($rows as $x): ?><tr><td><?=e($x['number'])?><td><a href="?r=employee&amp;id=<?=e($x['id'])?>"><?=e($x['name'])?></a><td><?=e($x['dept']??'—')?><td><?=e($x['job_title']??'—')?><td><?=e($x['contract_type']??'—')?><?=$x['contract_end']?' <small>→ '.e($x['contract_end']).'</small>':''?>
<td><?=e($x['shift']??'—')?><td><?=e($x['enroll_no']??'—')?><td><span class="badge<?=$x['status']==='Actif'?' ok':($x['status']==='Sorti'?' off':'')?>"><?=e($x['status'])?></span></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucun employé.</tr><?php endif ?></table></div></section>
