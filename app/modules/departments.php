<?php
need('departments.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $id=(int)post('id'); $code=mb_strtoupper(post('code'));
  try{
    switch($a){
      case 'dept_create':
        if(!$code||!post('name')) { flash('Code et nom obligatoires.'); break; }
        q('INSERT INTO departments(code,name) VALUES(?,?)',[$code,post('name')]); audit('department.create',$code); flash('Département créé.'); break;
      case 'dept_rename':
        if(post('name')&&q('UPDATE departments SET name=? WHERE id=?',[post('name'),$id])->rowCount()){ audit('department.rename',"#$id → ".post('name')); flash('Département renommé.'); } break;
      case 'dept_toggle':
        q('UPDATE departments SET active=1-active WHERE id=?',[$id]); audit('department.toggle',"#$id"); flash('Statut modifié.'); break;
      case 'act_create':
        if(!$code||!post('name')||!q('SELECT 1 FROM departments WHERE id=?',[(int)post('department_id')])->fetchColumn()){ flash('Code, nom et département obligatoires.'); break; }
        q('INSERT INTO activities(department_id,code,name) VALUES(?,?,?)',[(int)post('department_id'),$code,post('name')]); audit('activity.create',$code); flash('Service créé.'); break;
      case 'act_update':
        if(post('name')&&q('SELECT 1 FROM departments WHERE id=?',[(int)post('department_id')])->fetchColumn()){ q('UPDATE activities SET name=?,department_id=? WHERE id=?',[post('name'),(int)post('department_id'),$id]); audit('activity.update',"#$id"); flash('Service enregistré.'); } break;
      case 'act_toggle':
        q('UPDATE activities SET active=1-active WHERE id=?',[$id]); audit('activity.toggle',"#$id"); flash('Statut modifié.'); break;
    }
  } catch(PDOException){ flash('Enregistrement impossible : le code existe peut-être déjà (20 caractères maximum).'); }
  go('departments');
}
view('departments',[
 'depts'=>q('SELECT d.*,(SELECT COUNT(*) FROM users u WHERE u.department_id=d.id) users,(SELECT COUNT(*) FROM activities a WHERE a.department_id=d.id) acts FROM departments d ORDER BY d.name')->fetchAll(),
 'acts'=>q('SELECT a.*,d.name dept FROM activities a JOIN departments d ON d.id=a.department_id ORDER BY d.name,a.name')->fetchAll()]);
