<?php
need('roles.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $role=q('SELECT * FROM roles WHERE id=?',[(int)post('id')])->fetch();
  if($a==='create'){
    $code=strtolower(post('code'));
    if(!preg_match('/^[a-z][a-z0-9_]{1,29}$/',$code)||!post('name')) flash('Code (lettres minuscules, chiffres, _) et nom obligatoires.');
    else try{ q('INSERT INTO roles(code,name) VALUES(?,?)',[$code,post('name')]); $id=(int)$db->lastInsertId(); audit('role.create',$code); flash('Rôle créé : cochez maintenant ses permissions.'); go("roles&id=$id"); }
    catch(PDOException){ flash('Ce code de rôle existe déjà.'); }
    go('roles');
  }
  if(!$role){ flash('Rôle introuvable.'); go('roles'); }
  if($role['code']==='super_admin'){ audit('access.denied','role.edit super_admin'); flash('Le rôle Super Administrateur est verrouillé : il dispose toujours de toutes les permissions.'); go('roles'); }
  if($a==='rename' && post('name')){ q('UPDATE roles SET name=? WHERE id=?',[post('name'),$role['id']]); audit('role.rename',"{$role['code']} → ".post('name')); flash('Rôle renommé.'); }
  elseif($a==='delete'){
    if(q('SELECT COUNT(*) FROM users WHERE role_id=?',[$role['id']])->fetchColumn() || (has_user_roles() && q('SELECT COUNT(*) FROM user_roles WHERE role_id=?',[$role['id']])->fetchColumn())) flash('Suppression impossible : des utilisateurs ont ce rôle (principal ou additionnel). Réattribuez-les d’abord.');
    else { $db->beginTransaction(); q('DELETE FROM role_permissions WHERE role_id=?',[$role['id']]); q('DELETE FROM roles WHERE id=?',[$role['id']]); $db->commit(); audit('role.delete',$role['code']); flash('Rôle supprimé.'); go('roles'); }
  }
  elseif($a==='perms'){
    $all=q('SELECT id,code FROM permissions')->fetchAll(PDO::FETCH_KEY_PAIR);
    $want=array_values(array_intersect(array_map('intval',(array)($_POST['perm']??[])),array_keys($all)));
    $have=array_map('intval',q('SELECT permission_id FROM role_permissions WHERE role_id=?',[$role['id']])->fetchAll(PDO::FETCH_COLUMN));
    $add=array_diff($want,$have); $del=array_diff($have,$want);
    if(!is_super()){   // moindre privilège : hors super admin, pas de modification d'un rôle que l'on détient, ni d'ajout d'une permission que l'on n'a pas
      $me=user(); $mine=user_role_ids((int)$me['id'],(int)$me['role_id']);
      $myPerms=array_map('intval',q('SELECT DISTINCT permission_id FROM role_permissions WHERE role_id IN('.qmarks($mine).')',$mine)->fetchAll(PDO::FETCH_COLUMN));
      if(in_array((int)$role['id'],$mine,true)){ audit('access.denied',"role.perms {$role['code']} (rôle détenu)"); flash('Vous ne pouvez pas modifier les permissions d’un rôle que vous détenez.'); go("roles&id={$role['id']}"); }
      if($over=array_diff($add,$myPerms)){ audit('access.denied',"role.perms {$role['code']} + ".implode(',',array_map(fn($i)=>$all[$i],$over))); flash('Vous ne pouvez accorder que des permissions que vous détenez vous-même.'); go("roles&id={$role['id']}"); }
    }
    $db->beginTransaction();
    try{
      foreach($add as $p) q('INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)',[$role['id'],$p]);
      foreach($del as $p) q('DELETE FROM role_permissions WHERE role_id=? AND permission_id=?',[$role['id'],$p]);
      $db->commit();
    } catch(PDOException){ $db->rollBack(); flash('Échec, aucune permission modifiée.'); go("roles&id={$role['id']}"); }
    $fmt=fn($ids)=>implode(',',array_map(fn($i)=>$all[$i],$ids));
    if($add) audit('role.grant',"{$role['code']} + ".$fmt($add));
    if($del) audit('role.revoke',"{$role['code']} - ".$fmt($del));
    flash($add||$del?'Permissions enregistrées ('.count($add).' ajoutée(s), '.count($del).' retirée(s)).':'Aucun changement.');
  }
  go("roles&id={$role['id']}");
}
$roles=q('SELECT r.*,(SELECT COUNT(*) FROM users u WHERE u.role_id=r.id'.(has_user_roles()?' OR EXISTS(SELECT 1 FROM user_roles ur WHERE ur.user_id=u.id AND ur.role_id=r.id)':'').') users,(SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id=r.id) perms FROM roles r ORDER BY r.name')->fetchAll();
$role=null; $perms=[]; $granted=[];
if((int)get('id')){
  $role=q('SELECT * FROM roles WHERE id=?',[(int)get('id')])->fetch() ?: null;
  if($role){
    foreach(q('SELECT * FROM permissions ORDER BY module,code')->fetchAll() as $p) $perms[$p['module']][]=$p;
    $granted=array_flip(array_map('intval',q('SELECT permission_id FROM role_permissions WHERE role_id=?',[$role['id']])->fetchAll(PDO::FETCH_COLUMN)));
  }
}
view('roles',['roles'=>$roles,'role'=>$role,'perms'=>$perms,'granted'=>$granted]);
