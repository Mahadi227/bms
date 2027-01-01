<?php
need('agencies.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
  $code=mb_strtoupper(post('code'));
  if(!$code||!post('name')) flash('Le code et le nom sont obligatoires.');
  else try{ q('INSERT INTO agencies(company_id,code,name,city) VALUES(1,?,?,?)',[$code,post('name'),post('city')]); audit('agency.create',$code); flash('Agence créée.'); }
  catch(PDOException $x){ flash('Création impossible : vérifiez que le code est unique (10 caractères maximum).'); }
  go('agencies');
}
view('agencies',['agencies'=>q('SELECT * FROM agencies ORDER BY name')->fetchAll()]);
