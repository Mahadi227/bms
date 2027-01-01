<?php
need('settings.manage','modules.manage','security.manage');
function save_setting(string $k,string $v): bool {
  $old=setting($k,"\0");
  if($old===$v) return false;
  q('INSERT INTO settings(k,v,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v),updated_by=VALUES(updated_by)',[$k,$v,$_SESSION['uid']]);
  audit('setting.update',"$k : ".($old==="\0"?'∅':$old)." → $v"); return true;
}
const SECURITY_FIELDS=['security.session_idle'=>['Déconnexion après inactivité (minutes)',30,5,720],'security.max_fails'=>['Échecs de connexion avant blocage',5,3,20],
 'security.lock_minutes'=>['Durée du blocage (minutes)',15,1,1440],'security.pw_min'=>['Longueur minimale des mots de passe',10,8,64]];
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action');
  if($a==='general'){
    need('settings.manage');
    $cur=mb_strtoupper(post('currency'));
    if(!post('company')||!preg_match('/^[A-Z]{3}$/',$cur)) flash('Nom de l’entreprise et devise (3 lettres, ex. XOF) obligatoires.');
    else {
      $c=q('SELECT * FROM companies WHERE id=1')->fetch();
      if($c && ($c['name']!==post('company')||$c['currency']!==$cur)){ q('UPDATE companies SET name=?,currency=? WHERE id=1',[post('company'),$cur]); audit('setting.update',"company : {$c['name']} {$c['currency']} → ".post('company')." $cur"); }
      $rate=post('tax_rate')===''?(string)tax_rate():str_replace(',','.',post('tax_rate')); $days=filter_var(post('validity')===''?setting('quotes.validity_days','30'):post('validity'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
      if(!is_numeric($rate)||$rate<0||$rate>100||$days===false){ flash('Taux de taxe (0 à 100) et validité des devis (1 à 365 jours) invalides.'); go('settings'); }
      save_setting('company.address',mb_substr(post('address'),0,255)); save_setting('company.phone',mb_substr(post('phone'),0,255));
      $methods=array_values(array_unique(array_filter(array_map(fn($x)=>mb_substr(trim($x),0,30),explode(',',post('pay_methods')?:setting('payment.methods','Espèces,Mobile Money,Virement'))))));
      if(!in_array('Espèces',$methods,true)) array_unshift($methods,'Espèces');
      $pd=post('pos_discount')===''?setting_int('pos.max_discount',10,0,100):max(0,min(100,(int)post('pos_discount')));
      $cats=array_values(array_unique(array_filter(array_map(fn($x)=>mb_substr(trim($x),0,60),explode(',',post('expense_cats')?:setting('expense.categories','Divers'))))));
      foreach(['payment.methods'=>implode(',',$methods),'pos.max_discount'=>(string)$pd,'expense.categories'=>mb_substr(implode(',',$cats?:['Divers']),0,255),
        'machines.categories'=>mb_substr(implode(',',array_values(array_unique(array_filter(array_map(fn($x)=>mb_substr(trim($x),0,60),explode(',',post('machine_cats')?:setting('machines.categories','Autre'))))))?:['Autre']),0,255)] as $k=>$v) save_setting($k,$v);
      /* En-tête et pied des documents officiels (modèles papier) : seulement les champs envoyés, toute modification est tracée. */
      $doc=['legal_name'=>120,'tagline'=>160,'slogan'=>120,'email'=>120,'rccm'=>60,'nif'=>60];
      foreach($doc as $k=>$max) if(isset($_POST[$k])&&is_string($_POST[$k])){ $nv=mb_substr(trim($_POST[$k]),0,$max); $old=setting("company.$k");
        if($nv!==$old){ save_setting("company.$k",$nv); audit('setting.update',"company.$k : $old → $nv"); } }
      if(has_prod_fiche() && isset($_POST['work_types']) && is_string($_POST['work_types'])){ $wt=array_values(array_unique(array_filter(array_map(fn($x)=>mb_substr(trim($x),0,40),explode(',',$_POST['work_types'])))));
        if($wt) save_setting('production.work_types',mb_substr(implode(',',$wt),0,255)); }
      /* Tâches proposées par type de travaux (étape 3 du bon de production) : normalisées, enregistrées seulement si elles changent. */
      if(has_prod_fiche() && is_array($_POST['task_list']??null)) foreach(prod_work_types() as $t){
        $raw=$_POST['task_list'][substr(prod_task_key($t),17)]??null; if(!is_string($raw)) continue;
        $nv=prod_task_unparse(prod_task_parse($raw)); while(mb_strlen($nv)>255) $nv=prod_task_unparse(array_slice(prod_task_parse($nv),0,-1));
        if($nv!==prod_task_unparse(prod_task_catalog()[$t]??[])) save_setting(prod_task_key($t),$nv); }
      if(isset($_POST['cash_self_limit']) && is_string($_POST['cash_self_limit']) && $_POST['cash_self_limit']!==''){ $nl=max(0,min(100000000,(int)$_POST['cash_self_limit'])); $ol=cash_self_limit();
        if($nl!==$ol){ save_setting('cash_exit.self_limit',(string)$nl); audit('setting.update',"cash_exit.self_limit : $ol → $nl"); } }
      if(has_receipts() && isset($_POST['collect_limit']) && is_string($_POST['collect_limit']) && $_POST['collect_limit']!==''){ $nl=max(0,min(100000000,(int)$_POST['collect_limit'])); $ol=collect_limit();
        if($nl!==$ol){ save_setting('payments.collect_limit',(string)$nl); audit('setting.update',"payments.collect_limit : $ol → $nl"); } }
      if(has_receipts() && isset($_POST['share_hours']) && is_string($_POST['share_hours']) && $_POST['share_hours']!==''){ $nh=max(1,min(720,(int)$_POST['share_hours'])); $oh=share_hours();
        if($nh!==$oh){ save_setting('receipts.share_hours',(string)$nh); audit('setting.update',"receipts.share_hours : $oh → $nh"); } }
      save_setting('tax.rate',(string)(float)$rate); save_setting('tax.label',mb_substr(post('tax_label')?:'TVA',0,20)); save_setting('quotes.validity_days',(string)$days);
      flash('Paramètres généraux enregistrés. Le taux de taxe s’applique aux nouveaux devis et aux nouvelles versions.');
    }
  } elseif($a==='modules'){
    need('modules.manage');
    $on=(array)($_POST['module']??[]);
    foreach(TOGGLE_MODULES as $m=>$l) save_setting("module.$m",in_array($m,$on,true)?'1':'0');
    flash('Modules enregistrés. Un module désactivé est refusé côté serveur pour tous les rôles.');
  } elseif($a==='security'){
    need('security.manage');
    $bad=[];
    foreach(SECURITY_FIELDS as $k=>[$l,$d,$min,$max]){ $v=filter_var(post(str_replace('.','_',$k)),FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]); if($v===false) $bad[]="$l ($min à $max)"; else save_setting($k,(string)$v); }
    if(has_pw_reset() && post('reset_form')==='1'){   // mot de passe oublié : validité du lien et envoi par e-mail
      $rm=filter_var(post('reset_minutes'),FILTER_VALIDATE_INT,['options'=>['min_range'=>10,'max_range'=>1440]]); if($rm===false) $bad[]='Validité du lien (10 à 1440)'; else save_setting('security.reset_minutes',(string)$rm);
      $from=post('mail_from'); if($from!=='' && !filter_var($from,FILTER_VALIDATE_EMAIL)) $bad[]='Adresse d’expédition';
      else { $on=isset($_POST['mail_enabled'])?'1':'0'; if($on!==setting('mail.enabled')) audit('setting.update',"mail.enabled : ".setting('mail.enabled')." → $on"); save_setting('mail.enabled',$on); save_setting('mail.from',$from); }
    }
    flash($bad?'Valeurs refusées : '.implode(', ',$bad).'.':'Paramètres de sécurité enregistrés.');
  }
  go('settings');
}
view('settings',['company'=>q('SELECT * FROM companies WHERE id=1')->fetch()]);
