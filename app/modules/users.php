<?php
need('users.manage'); $me=user(); $super=is_super(); $pwMin=setting_int('security.pw_min',10,8,64);

function raw_perms(int $roleId): array { static $c=[]; return $c[$roleId]??=q('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?',[$roleId])->fetchAll(PDO::FETCH_COLUMN); }
/** Permissions brutes de l'administrateur connecté : union de tous ses rôles (principal + additionnels). */
function my_raw_perms(array $me): array { static $c=null; if($c===null){ $c=[]; foreach(user_role_ids((int)$me['id'],(int)$me['role_id']) as $rid) $c=array_merge($c,raw_perms($rid)); $c=array_values(array_unique($c)); } return $c; }
/** Moindre privilège : hors super admin, on ne peut attribuer qu'un rôle dont les droits sont inclus dans les siens (tous rôles confondus). */
function role_assignable(?array $role,array $me,bool $super): bool {
  if(!$role) return false; if($super) return true;
  if($role['code']==='super_admin') return false;
  return !array_diff(raw_perms((int)$role['id']),my_raw_perms($me));
}
/** Rôles additionnels demandés : valides, distincts du rôle principal, jamais Super Administrateur. */
function extra_roles_wanted(int $primary): array {
  $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['extra_roles']??[])),fn($i)=>$i>0&&$i!==$primary)));
  return $ids?q('SELECT * FROM roles WHERE id IN('.qmarks($ids).") AND code<>'super_admin'",$ids)->fetchAll():[];
}
/** Moindre privilège sur les comptes : hors super admin, on ne modifie (mot de passe, e-mail, rôles, statut…) qu'un compte dont TOUS les droits sont inclus dans les siens ;
 *  sinon la fiche reste consultable en lecture seule. Empêche de prendre la main sur un compte plus puissant. */
function user_within_rights(array $t,array $me,bool $super): bool {
  if($super) return true;
  $p=[]; foreach(user_role_ids((int)$t['id'],(int)$t['role_id']) as $rid) $p=array_merge($p,raw_perms($rid));
  return !array_diff(array_unique($p),my_raw_perms($me));
}
function extra_role_ids(int $uid): array { return has_user_roles()?array_map('intval',q('SELECT role_id FROM user_roles WHERE user_id=?',[$uid])->fetchAll(PDO::FETCH_COLUMN)):[]; }
function user_manageable(?array $t,array $me,bool $super): bool { return $t && ($super || ($t['agency_id']==$me['agency_id'] && $t['role']!=='super_admin')); }
/** Colonnes qui rattachent des données à un compte : toutes les clés étrangères vers users(id) sans suppression en cascade (lues dans le schéma, donc à jour quelles que soient les migrations appliquées),
 *  plus le journal. Sessions et liens de réinitialisation du compte lui sont propres : supprimés avec lui. */
function user_ref_cols(): array {
  static $c=null; if($c!==null) return $c;
  $c=q("SELECT k.TABLE_NAME t,k.COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME
        WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME='users' AND k.REFERENCED_COLUMN_NAME='id' AND r.DELETE_RULE NOT IN('CASCADE','SET NULL')")->fetchAll();
  $c=array_values(array_filter($c,fn($x)=>!in_array($x['t'].'.'.$x['c'],['user_sessions.user_id','password_resets.user_id'],true)));
  foreach([['audit_log','user_id'],['sales','user_id'],['payments','user_id'],['payments','cancelled_by'],['cash_sessions','user_id'],['production_events','user_id'],['stock_movements','user_id'],['quotes','user_id']] as [$t,$col])
    if(!in_array(['t'=>$t,'c'=>$col],$c) && has_col($t,$col)) $c[]=['t'=>$t,'c'=>$col];   // historique même sans clé étrangère
  return $c;
}
/** Nombre d'enregistrements rattachés au compte (opérations, fiches, demandes, journal…). Au-delà de 0, la suppression est interdite : on désactive. */
function user_history(int $id): int {
  $cols=user_ref_cols(); if(!$cols) return 0;
  $id_=fn($s)=>'`'.str_replace('`','',$s).'`';
  return (int)q('SELECT '.implode('+',array_map(fn($x)=>'(SELECT COUNT(*) FROM '.$id_($x['t']).' WHERE '.$id_($x['c']).'=?)',$cols)),array_fill(0,count($cols),$id))->fetchColumn();
}
function other_active_supers(int $exceptId): int { return (int)q("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='super_admin' AND u.active=1 AND u.id<>?",[$exceptId])->fetchColumn(); }
function load_user(int $id): ?array { return q('SELECT u.*,r.code role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',[$id])->fetch() ?: null; }
function dept_ok(int $id): bool { return $id===0 || (bool)q('SELECT 1 FROM departments WHERE id=? AND active=1',[$id])->fetchColumn(); }

if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $id=(int)post('id');
  if($a==='create'){
    $email=mb_strtolower(post('email')); $pw=(string)($_POST['password']??'');
    $role=q('SELECT * FROM roles WHERE id=?',[(int)post('role_id')])->fetch() ?: null;
    $agency=$super?(int)post('agency_id'):(int)$me['agency_id']; $dept=(int)post('department_id');
    $tel=has_persons()?phone_normalize(post('phone')):null;
    $extras=$role&&has_user_roles()?extra_roles_wanted((int)$role['id']):[]; $badExtra=array_filter($extras,fn($x)=>!role_assignable($x,$me,$super));
    $back=post('back')==='user_new'?'user_new':'users'; $newId=0;
    if(!post('name')||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pw)<$pwMin) flash("Saisissez un nom, un e-mail valide et un mot de passe de $pwMin caractères minimum.");
    elseif(!person_name_ok(post('name'))) flash(PERSON_NAME_MSG);
    elseif(has_persons() && !$tel) flash('Le téléphone est obligatoire : 8 chiffres (Niger) ou +indicatif.');
    elseif(!role_assignable($role,$me,$super)){ audit('access.denied','user.create role '.($role['code']??'?')); flash('Rôle non autorisé.'); }
    elseif($badExtra){ audit('access.denied','user.create roles '.implode(',',array_column($badExtra,'code'))); flash('Rôle additionnel non autorisé : '.implode(', ',array_column($badExtra,'name')).'.'); }
    elseif(!dept_ok($dept)) flash('Département invalide.');
    else try{
      in_tx(function() use($agency,$role,$dept,$email,$pw,$tel,$extras,&$newId){
        global $db;
        q('INSERT INTO users(agency_id,role_id,department_id,name,email,password_hash) VALUES(?,?,?,?,?,?)',[$agency,$role['id'],$dept?:null,post('name'),$email,password_hash($pw,PASSWORD_DEFAULT)]);
        $newId=(int)$db->lastInsertId();
        foreach($extras as $x) q('INSERT INTO user_roles(user_id,role_id,granted_by) VALUES(?,?,?)',[$newId,$x['id'],uid()]);
        if($tel) user_phone_apply(load_user($newId),$tel,(int)post('person_id'));
      });
      audit('user.create',"$email ({$role['code']}".($extras?' + '.implode(',',array_column($extras,'code')):'').')'.($tel?" $tel":'')); flash('Utilisateur créé.');
      go("user&id=$newId");
    } catch(DomainException $x){ flash($x->getMessage().' Le compte n’a pas été créé.'); }
    catch(PDOException){ flash('Création impossible : cet e-mail existe peut-être déjà.'); }
    go($back);
  }
  $t=load_user($id);
  if(!user_manageable($t,$me,$super)){ audit('access.denied',"user.$a #$id"); flash('Modification non autorisée.'); go('users'); }
  $self=$t['id']==$me['id'];
  if(!$self && !user_within_rights($t,$me,$super)){ audit('access.denied',"user.$a {$t['email']} (droits supérieurs)"); flash('Modification non autorisée : ce compte dispose de droits que vous n’avez pas. Seul un administrateur habilité peut le modifier.'); go("user&id={$t['id']}"); }
  if($a==='reset_link' && has_pw_reset()){   // lien à usage unique, montré une seule fois à l'administrateur (et envoyé par e-mail si activé)
    if($self) flash('Changez votre propre mot de passe dans le formulaire « Profil et droits ».');
    elseif(!$t['active']) flash('Compte désactivé : réactivez-le avant de réinitialiser son mot de passe.');
    else {
      $url=reset_create_link((int)$t['id'],uid());
      $mailed=send_mail($t['email'],'BMS Gestion – réinitialisation du mot de passe',"Bonjour {$t['name']},\n\nVotre administrateur a demandé la réinitialisation de votre mot de passe. Ouvrez ce lien (valable ".reset_minutes()." minutes, utilisable une seule fois) :\n$url\n\nBMS Gestion");
      $_SESSION['reset_link']=['id'=>(int)$t['id'],'url'=>$url,'mailed'=>$mailed,'until'=>(string)q("SELECT DATE_FORMAT(MAX(expires_at),'%d/%m à %H:%i') FROM password_resets WHERE user_id=? AND token_hash IS NOT NULL",[$t['id']])->fetchColumn()];
      audit('password.reset_link',$t['email'].($mailed?' (envoyé par e-mail)':' (remis par l’administrateur)'));
      flash($mailed?'Lien de réinitialisation envoyé par e-mail.':'Lien de réinitialisation généré : transmettez-le à l’utilisateur.');
    }
    go("user&id={$t['id']}");
  }
  if($a==='reset_dismiss' && has_pw_reset()){
    $n=q('UPDATE password_resets SET handled_at=NOW() WHERE user_id=? AND token_hash IS NULL AND handled_at IS NULL',[$t['id']])->rowCount();
    if($n) audit('password.reset_dismiss',$t['email']); flash('Demande de réinitialisation classée sans suite.'); go("user&id={$t['id']}");
  }
  if($a==='toggle'){
    if($self) flash('Vous ne pouvez pas désactiver votre propre compte.');
    elseif($t['active'] && $t['role']==='super_admin' && !other_active_supers((int)$t['id'])) flash('Impossible : c’est le dernier super administrateur actif.');
    else {
      q('UPDATE users SET active=1-active WHERE id=?',[$t['id']]);
      if($t['active']) end_user_sessions((int)$t['id'],'disabled');
      audit($t['active']?'user.disable':'user.enable',$t['email']); flash($t['active']?'Compte désactivé, ses sessions sont fermées.':'Compte réactivé.');
    }
    go(post('back')==='user'?"user&id={$t['id']}":'users');
  }
  if($a==='update'){
    $email=mb_strtolower(post('email')); $pw=(string)($_POST['password']??''); $dept=(int)post('department_id');
    $roleId=$self?(int)$t['role_id']:(int)post('role_id');
    $agency=($self||!$super)?(int)$t['agency_id']:(int)post('agency_id');
    $role=q('SELECT * FROM roles WHERE id=?',[$roleId])->fetch() ?: null;
    $tel=has_persons()?phone_normalize(post('phone')):null; $curTel=has_persons()&&$t['person_id']?person_primary_phone((int)$t['person_id']):null;
    if(!post('name')||!filter_var($email,FILTER_VALIDATE_EMAIL)) flash('Saisissez un nom et un e-mail valide.');
    elseif(!person_name_ok(post('name'))) flash(PERSON_NAME_MSG);
    elseif(has_persons() && !$tel) flash('Le téléphone est obligatoire : 8 chiffres (Niger) ou +indicatif.');
    elseif($curTel && $tel!==$curTel && post('phone_reason')==='') flash('Indiquez le motif du changement de numéro (l’ancien numéro est conservé dans l’historique).');
    elseif($pw!=='' && strlen($pw)<$pwMin) flash("Le mot de passe doit contenir $pwMin caractères minimum.");
    elseif($roleId!=$t['role_id'] && !role_assignable($role,$me,$super)){ audit('access.denied','user.update role '.($role['code']??'?')); flash('Rôle non autorisé.'); }
    elseif($t['role']==='super_admin' && ($role['code']??'')!=='super_admin' && !other_active_supers((int)$t['id'])) flash('Impossible : c’est le dernier super administrateur actif.');
    elseif(!dept_ok($dept) && $dept!=(int)$t['department_id']) flash('Département invalide.');
    else try{
      $db->beginTransaction();   // numéro, profil et mot de passe : tout ou rien
      if($tel && $tel!==$curTel){ user_phone_apply($t,$tel,(int)post('person_id'),post('phone_reason')); audit('person.phone',"compte {$t['email']} : ".($curTel??'∅')." → $tel".(post('phone_reason')!==''?' ('.post('phone_reason').')':'')); }
      q('UPDATE users SET name=?,email=?,role_id=?,agency_id=?,department_id=? WHERE id=?',[post('name'),$email,$roleId,$agency,$dept?:null,$t['id']]);
      $chg=[]; foreach(['name'=>post('name'),'email'=>$email,'role_id'=>$roleId,'agency_id'=>$agency,'department_id'=>$dept?:null] as $k=>$v) if((string)$t[$k]!==(string)$v) $chg[]=$k;
      if($chg) audit('user.update',"{$t['email']} : ".implode(',',$chg));
      if($roleId!=$t['role_id']){
        if(has_user_roles()) q('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$t['id'],$roleId]);   // devenu principal : plus besoin en additionnel
        audit('user.role',"{$t['email']} : {$t['role']} → {$role['code']}");
      }
      if($pw!==''){
        q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$t['id']]);
        if(!$self) end_user_sessions((int)$t['id'],'password');
        audit('user.password',$t['email']);
      }
      $db->commit();
      /* L'intéressé est prévenu des changements faits par un administrateur (notify() ignore les modifications de son propre compte). */
      $acc=[];
      if($roleId!=$t['role_id']) $acc[]='rôle '.($role['name']??$role['code']);
      if($agency!=$t['agency_id']) $acc[]='agence '.q('SELECT name FROM agencies WHERE id=?',[$agency])->fetchColumn();
      if((int)$dept!==(int)$t['department_id']) $acc[]='département '.($dept?q('SELECT name FROM departments WHERE id=?',[$dept])->fetchColumn():'aucun');
      if($acc) notify([(int)$t['id']],'Votre compte a été modifié : '.implode(', ',$acc),'profile');
      if($pw!=='') notify([(int)$t['id']],'Votre mot de passe a été modifié par un administrateur','profile');
      flash('Modifications enregistrées.');
    } catch(DomainException $x){ if($db->inTransaction()) $db->rollBack(); flash($x->getMessage().' Aucune modification enregistrée.'); }
    catch(PDOException){ if($db->inTransaction()) $db->rollBack(); flash('Enregistrement impossible : cet e-mail est peut-être déjà utilisé.'); }
    go("user&id={$t['id']}");
  }
  if($a==='roles'){   // rôles additionnels (migration 024) : seuls les rôles que l'administrateur peut attribuer sont ajoutés ou retirés
    if(!has_user_roles()) flash('Les rôles multiples nécessitent la mise à jour de la base de données (migration 024).');
    elseif($self) flash('Vous ne pouvez pas modifier vos propres rôles.');
    else {
      $want=extra_roles_wanted((int)$t['role_id']); $bad=array_filter($want,fn($x)=>!role_assignable($x,$me,$super));
      if($bad){ audit('access.denied','user.roles '.implode(',',array_column($bad,'code'))); flash('Rôle non autorisé : '.implode(', ',array_column($bad,'name')).'.'); go("user&id={$t['id']}"); }
      $have=extra_role_ids((int)$t['id']); $wantIds=array_map('intval',array_column($want,'id'));
      $names=q('SELECT id,code FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
      $add=array_diff($wantIds,$have);
      $del=array_values(array_filter(array_diff($have,$wantIds),fn($rid)=>role_assignable(['id'=>$rid,'code'=>$names[$rid]??''],$me,$super)));   // un rôle hors de vos droits n'est jamais retiré
      if(!$add && !$del) flash('Aucun changement.');
      else {
        try{ in_tx(function() use($t,$add,$del){
          foreach($add as $rid) q('INSERT IGNORE INTO user_roles(user_id,role_id,granted_by) VALUES(?,?,?)',[$t['id'],$rid,uid()]);   // IGNORE : double envoi sans erreur
          foreach($del as $rid) q('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$t['id'],$rid]);
        }); } catch(PDOException){ flash('Enregistrement impossible : un rôle a peut-être été supprimé entre-temps. Aucune modification enregistrée.'); go("user&id={$t['id']}"); }
        $fmt=fn($ids)=>implode(',',array_map(fn($i)=>$names[$i]??"#$i",$ids));
        if($add) audit('user.role_add',"{$t['email']} + ".$fmt($add));
        if($del) audit('user.role_remove',"{$t['email']} - ".$fmt($del));
        $rn=q('SELECT id,name FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR); $lbl=fn($ids)=>implode(', ',array_map(fn($i)=>$rn[$i]??"#$i",$ids));
        notify([(int)$t['id']],'Vos rôles ont été mis à jour'.($add?' : ajouté(s) '.$lbl($add):'').($del?($add?' ;':' :').' retiré(s) '.$lbl($del):''),'profile');
        flash('Rôles enregistrés ('.count($add).' ajouté(s), '.count($del).' retiré(s)).');
      }
    }
    go("user&id={$t['id']}");
  }
  if($a==='logout_all'){
    if($self) flash('Utilisez « Se déconnecter » pour votre propre session.');
    else { $n=end_user_sessions((int)$t['id'],'revoked'); audit('session.revoke_user',"{$t['email']} ($n)"); if($n) notify([(int)$t['id']],'Vos sessions ont été fermées par un administrateur','profile'); flash("$n session(s) fermée(s)."); }
    go("user&id={$t['id']}");
  }
  if($a==='delete'){
    $h=user_history((int)$t['id']); $refused=post('back')==='user_delete'?"user_delete&id={$t['id']}":"user&id={$t['id']}";
    if($self) flash('Vous ne pouvez pas supprimer votre propre compte.');
    elseif($h>0){ audit('user.delete_refused',"{$t['email']} ($h opérations)"); flash("Suppression refusée : ce compte a $h opération(s) historique(s). Désactivez-le à la place."); go($refused); }
    else {
      try{ in_tx(function() use($t){   // le compte et ce qui n'appartient qu'à lui (sessions, liens de réinitialisation) : tout ou rien
        if(has_pw_reset()) q('DELETE FROM password_resets WHERE user_id=?',[$t['id']]);
        q('DELETE FROM user_sessions WHERE user_id=?',[$t['id']]); q('DELETE FROM users WHERE id=?',[$t['id']]);
      }); } catch(PDOException){   // donnée liée apparue entre-temps ou non répertoriée : refus propre, rien n'est supprimé
        audit('user.delete_refused',"{$t['email']} (données liées)"); flash('Suppression refusée : ce compte est lié à d’autres données. Désactivez-le à la place.'); go($refused);
      }
      audit('user.delete',$t['email']); flash('Compte supprimé (aucune opération historique).');
    }
    go('users');
  }
  go('users');
}

$roles=q('SELECT * FROM roles'.($super?'':" WHERE code<>'super_admin'").' ORDER BY name')->fetchAll();
if(!$super) $roles=array_values(array_filter($roles,fn($x)=>role_assignable($x,$me,false)));
$agencies=q('SELECT * FROM agencies'.($super?'':' WHERE id='.(int)$me['agency_id']).' ORDER BY name')->fetchAll();
$depts=q('SELECT * FROM departments WHERE active=1 ORDER BY name')->fetchAll();

$multi=has_user_roles(); $roleNames=q('SELECT id,name FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
$extraPool=array_values(array_filter($roles,fn($x)=>$x['code']!=='super_admin'));   // rôles que cet administrateur peut ajouter en additionnel

if($r==='user_new'){
  view('user_new',['roles'=>$roles,'extraPool'=>$extraPool,'multi'=>$multi,'agencies'=>$agencies,'depts'=>$depts,'pwMin'=>$pwMin,'super'=>$super]);
  return;
}
if($r==='user_delete'){   // confirmation de suppression : seuls les comptes jamais utilisés peuvent être supprimés (sinon désactivation)
  $t=load_user((int)get('id'));
  if(!user_manageable($t,$me,$super)){ audit('access.denied','user.delete_view #'.(int)get('id')); http_response_code(404); exit('Utilisateur introuvable'); }
  $self=$t['id']==$me['id'];
  view('user_delete',['t'=>$t,'self'=>$self,'rights'=>$self||user_within_rights($t,$me,$super),'history'=>user_history((int)$t['id']),'roleNames'=>$roleNames,
   'extraIds'=>extra_role_ids((int)$t['id']),'agency'=>(string)q('SELECT name FROM agencies WHERE id=?',[$t['agency_id']])->fetchColumn()]);
  return;
}
if($r==='user'){
  $t=load_user((int)get('id'));
  if(!user_manageable($t,$me,$super)){ audit('access.denied','user.view #'.(int)get('id')); http_response_code(404); exit('Utilisateur introuvable'); }
  $rids=user_role_ids((int)$t['id'],(int)$t['role_id']);
  $eff=array_values(array_filter(q('SELECT p.module,COALESCE(p.label,p.code) label,GROUP_CONCAT(DISTINCT rp.role_id ORDER BY rp.role_id) src FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id IN('.qmarks($rids).') GROUP BY p.id,p.module,label ORDER BY p.module,label',$rids)->fetchAll(),fn($x)=>module_on($x['module'])));   // comme can() : module désactivé = droit inactif
  view('user',['t'=>$t,'self'=>$t['id']==$me['id'],'super'=>$super,'roles'=>$roles,'agencies'=>$agencies,'depts'=>$depts,'pwMin'=>$pwMin,
   'ro'=>$t['id']!=$me['id'] && !user_within_rights($t,$me,$super),'multi'=>$multi,'extraIds'=>extra_role_ids((int)$t['id']),'extraPool'=>$extraPool,'roleNames'=>$roleNames,'eff'=>$eff,'canRoles'=>can('roles.manage'),
   'history'=>user_history((int)$t['id']),'phone'=>has_persons()&&$t['person_id']?phone_display(person_primary_phone((int)$t['person_id'])):'','pending'=>reset_pending((int)$t['id']),
   'resetLink'=>(function() use($t){ $l=$_SESSION['reset_link']??null; unset($_SESSION['reset_link']); return $l&&$l['id']===(int)$t['id']?$l:null; })(),
   'sessions'=>q('SELECT * FROM user_sessions WHERE user_id=? AND ended_at IS NULL AND last_seen_at>NOW()-INTERVAL ? MINUTE ORDER BY last_seen_at DESC',[$t['id'],setting_int('security.session_idle',30,5,720)])->fetchAll(),
   'activity'=>q('SELECT * FROM audit_log WHERE user_id=? ORDER BY id DESC LIMIT 15',[$t['id']])->fetchAll()]);
} else {
  $w=[]; $p=[];
  if(!$super){ $w[]='u.agency_id=?'; $p[]=$me['agency_id']; }
  $tel=has_persons();   // téléphone principal du compte (migration 014)
  if(($s=get('q'))!==''){
    $dg=preg_replace('/\D/','',$s); $byTel=$tel&&strlen($dg)>=4;   // recherche aussi par numéro, quel que soit le format saisi
    $w[]='(u.name LIKE ? OR u.email LIKE ?'.($byTel?' OR EXISTS(SELECT 1 FROM person_phones pp WHERE pp.person_id=u.person_id AND pp.normalized LIKE ?)':'').')'; $p[]="%$s%"; $p[]="%$s%"; if($byTel) $p[]='%'.$dg.'%';
  }
  if(in_array(get('status'),['0','1'],true)){ $w[]='u.active=?'; $p[]=(int)get('status'); }
  if((int)get('role')){ $w[]=$multi?'(u.role_id=? OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=?))':'u.role_id=?'; $p[]=(int)get('role'); if($multi) $p[]=(int)get('role'); }
  $scope=$super?'':' WHERE agency_id='.(int)$me['agency_id'];
  $stats=q("SELECT COUNT(*) total,COALESCE(SUM(active=1),0) actifs,COALESCE(SUM(active=0),0) inactifs,COALESCE(SUM(NOT EXISTS(SELECT 1 FROM audit_log l WHERE l.user_id=users.id AND l.action='login.ok')),0) jamais FROM users$scope")->fetch();
  $users=q('SELECT u.*,r.name role_name,r.code role_code,a.name agency,d.name dept,(SELECT MAX(l.created_at) FROM audit_log l WHERE l.user_id=u.id AND l.action=\'login.ok\') last_login'.($multi?',(SELECT GROUP_CONCAT(ur.role_id ORDER BY ur.role_id) FROM user_roles ur WHERE ur.user_id=u.id) extra':',NULL extra')
     .($tel?',(SELECT pp.normalized FROM person_phones pp WHERE pp.person_id=u.person_id AND pp.is_primary=1 LIMIT 1) phone':',NULL phone').'
     FROM users u JOIN roles r ON r.id=u.role_id JOIN agencies a ON a.id=u.agency_id LEFT JOIN departments d ON d.id=u.department_id'.($w?' WHERE '.implode(' AND ',$w):'').' ORDER BY u.active DESC,u.name',$p)->fetchAll();
  foreach($users as &$u){   // actions proposées seulement si elles seront acceptées (pas de faux boutons)
    $u['view']=user_manageable(['agency_id'=>$u['agency_id'],'role'=>$u['role_code']]+$u,$me,$super);
    $u['edit']=$u['view'] && ($u['id']==$me['id'] || user_within_rights($u,$me,$super));
    $u['del']=$u['edit'] && $u['id']!=$me['id'] && !$u['last_login'] && user_history((int)$u['id'])===0;   // déjà connecté = historique (journal) : inutile de compter   // « Supprimer » proposé seulement si la suppression sera acceptée
  } unset($u);
  view('users',['roles'=>$roles,'allRoles'=>q('SELECT * FROM roles ORDER BY name')->fetchAll(),'roleNames'=>$roleNames,'stats'=>$stats,'multi'=>$multi,'users'=>$users,
   'tel'=>$tel,'filtered'=>get('q')!==''||get('status')!==''||(int)get('role')>0]);
}
