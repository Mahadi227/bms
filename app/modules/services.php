<?php
need('services.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(post('action')==='toggle'){ q('UPDATE services SET active=1-active WHERE id=?',[(int)post('id')]); audit('service.toggle',post('id')); }
  elseif(post('action')==='meta'){ $act=(int)post('activity_id'); if($act && !q('SELECT 1 FROM activities WHERE id=?',[$act])->fetchColumn()) $act=0; q('UPDATE services SET activity_id=?,taxable=? WHERE id=?',[$act?:null,post('taxable')==='1'?1:0,(int)post('id')]); audit('service.meta',post('id').' service '.($act?:'—').', taxable '.(post('taxable')==='1'?'oui':'non')); flash('Prestation enregistrée.'); }
  elseif(post('action')==='price'){ q('UPDATE services SET unit_price=? WHERE id=?',[max(0,(int)post('price')),(int)post('id')]); audit('service.price',post('id').' → '.(int)post('price')); flash('Prix enregistré.'); }
  elseif(post('name')){ q('INSERT INTO services(name,unit_price) VALUES(?,?)',[post('name'),max(0,(int)post('price'))]); audit('service.create',post('name')); flash('Prestation ajoutée.'); }
  go('services');
}
view('services',['services'=>q('SELECT * FROM services ORDER BY name')->fetchAll(),'acts'=>q('SELECT id,name FROM activities ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR)]);
