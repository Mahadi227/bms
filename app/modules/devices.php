<?php
need('devices.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
  $a=post('action'); $id=(int)post('id'); $serial=mb_strtoupper(post('serial')); $ip=post('ip');
  $valid=fn()=>post('name') && $serial && ($ip==='' || filter_var($ip,FILTER_VALIDATE_IP)) && q('SELECT 1 FROM agencies WHERE id=?',[(int)post('agency_id')])->fetchColumn();
  try{
    if($a==='create'){
      if(!$valid()) flash('Nom, numéro de série et agence obligatoires ; adresse IP valide ou vide.');
      else { q('INSERT INTO attendance_devices(agency_id,name,serial,location,ip) VALUES(?,?,?,?,?)',[(int)post('agency_id'),post('name'),$serial,post('location'),$ip?:null]); $id=(int)$db->lastInsertId(); audit('device.create',$serial); flash('Terminal enregistré. Générez son jeton d’accès.'); go("devices&id=$id"); }
    } elseif($a==='update'){
      if(!$valid()) flash('Nom, numéro de série et agence obligatoires ; adresse IP valide ou vide.');
      else { q('UPDATE attendance_devices SET agency_id=?,name=?,serial=?,location=?,ip=? WHERE id=?',[(int)post('agency_id'),post('name'),$serial,post('location'),$ip?:null,$id]); audit('device.update',$serial); flash('Terminal enregistré.'); }
    } elseif($a==='toggle'){
      q('UPDATE attendance_devices SET active=1-active WHERE id=?',[$id]); audit('device.toggle',"#$id"); flash('Statut modifié.');
    } elseif($a==='token'){
      $tok=bin2hex(random_bytes(24));
      if(q('UPDATE attendance_devices SET token_hash=? WHERE id=?',[hash('sha256',$tok),$id])->rowCount()){ audit('device.token',"#$id"); $_SESSION['device_token']=[$id,$tok]; }
    }
  } catch(PDOException){ flash('Enregistrement impossible : ce numéro de série existe peut-être déjà.'); }
  go('devices'.($id?"&id=$id":''));
}
$token=null; if(isset($_SESSION['device_token'])){ $token=$_SESSION['device_token']; unset($_SESSION['device_token']); }
view('devices',['token'=>$token,'edit'=>(int)get('id')?q('SELECT * FROM attendance_devices WHERE id=?',[(int)get('id')])->fetch():null,
 'agencies'=>q('SELECT * FROM agencies ORDER BY name')->fetchAll(),
 'devices'=>q('SELECT d.*,a.name agency FROM attendance_devices d JOIN agencies a ON a.id=d.agency_id ORDER BY a.name,d.name')->fetchAll()]);
