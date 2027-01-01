<?php
/* Bon de sortie (017) : demande hors production, validation hiérarchique, quantités autorisées, exécution unique, clôture. Inclus par tests/authz_test.php. */
echo "Bon de sortie : demande, validation, sortie\n";
$db("INSERT INTO materials(code,name,unit,stock,min_stock) VALUES('RAME','Rame papier A4','u',10,0),('ENCRE','Cartouche encre','u',2,0)");
$rame=(int)$db("SELECT id FROM materials WHERE code='RAME'")->fetchColumn(); $encre=(int)$db("SELECT id FROM materials WHERE code='ENCRE'")->fetchColumn();
$stk=fn(int $m)=>(float)$db('SELECT stock FROM materials WHERE id=?',[$m])->fetchColumn();
$mr=fn()=>$db('SELECT * FROM material_requests ORDER BY id DESC LIMIT 1')->fetch();
$new=fn(array $x)=>$x+['action'=>'create','beneficiary_category'=>'Agent','beneficiary'=>'Awa Moussa','department_id'=>'','reason'=>'Fournitures du service','observations'=>'','material_id'=>[$rame,$encre],'qty'=>['4','1'],'submit'=>'1'];

ok($as['acc']->req('r=stock_exits')->code===200 && str_contains($as['acc']->body,'Nouvelle demande de sortie'),'accueil : peut initier une demande de sortie');
ok($as['caisse']->req('r=stock_exits')->code===403,'caissier : bons de sortie refusés');
$n0=(int)$db('SELECT COUNT(*) FROM material_requests')->fetchColumn();
$P('acc','r=stock_exits',$new(['beneficiary_category'=>'']));
$P('acc','r=stock_exits',$new(['material_id'=>[''],'qty'=>['']]));
ok((int)$db('SELECT COUNT(*) FROM material_requests')->fetchColumn()===$n0,'demande refusée sans catégorie ou sans ligne');

$P('acc','r=stock_exits',$new(['submit'=>'0'])); $d=$mr();
ok($d['status']==='Brouillon' && $d['production_id']===null && (int)$d['agency_id']===1 && $d['beneficiary_category']==='Agent' && preg_match('/^DM-\d{4}-\d{6}$/',$d['number']) && $audited('stock_exit.create',$d['number'].'%[brouillon]'),'brouillon numéroté, hors production, catégorie et agence');
$P('acc',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'update']+$new(['qty'=>['5','1']]));
ok((float)$db('SELECT qty FROM material_request_items WHERE request_id=? AND material_id=?',[$d['id'],$rame])->fetchColumn()===5.0,'brouillon modifiable par son auteur');
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'validate']); ok($mr()['status']==='Brouillon','brouillon non validable');
$P('acc',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'submit']);
ok($mr()['status']==='Demandée' && (bool)$db('SELECT 1 FROM notifications WHERE user_id=? AND link=?',[$U['mag'],"stock_request&id={$d['id']}"])->fetchColumn(),'soumission : en attente de validation, valideurs notifiés');
$P('acc',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'update']+$new([])); ok($as['acc']->code===302 && (float)$db('SELECT qty FROM material_request_items WHERE request_id=? AND material_id=?',[$d['id'],$rame])->fetchColumn()===5.0,'demande soumise : plus modifiable');
$P('acc',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'validate']); ok($as['acc']->code===403 && $mr()['status']==='Demandée','accueil : validation refusée (permission)');
ok($as['op1']->req("r=stock_request&id={$d['id']}")->code===403,'opérateur : demande de sortie inaccessible');

$it=$db('SELECT material_id,id FROM material_request_items WHERE request_id=?',[$d['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'validate','auth'=>[$it[$rame]=>'9',$it[$encre]=>'1']]);
ok($mr()['status']==='Demandée','quantité autorisée supérieure à la demande refusée');
$s0=$stk($rame);
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'validate','auth'=>[$it[$rame]=>'3',$it[$encre]=>'1']]); $d=$mr();
ok($d['status']==='Validée' && (int)$d['validated_by']===$U['mag'] && (float)$db('SELECT qty_authorized FROM material_request_items WHERE id=?',[$it[$rame]])->fetchColumn()===3.0 && $stk($rame)===$s0 && $audited('stock_exit.validate',$d['number'].'%réduite%'),'validation : quantités autorisées, stock inchangé, journal');
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'prepare']); ok($mr()['status']==='En préparation' && (int)$mr()['prepared_by']===$U['mag'],'mise en préparation par le magasin');
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'execute']);
$X=$db('SELECT * FROM stock_exits WHERE request_id=?',[$d['id']])->fetchAll();
ok(count($X)===1 && $mr()['status']==='Servie' && $stk($rame)===$s0-3 && $X[0]['beneficiary']==='Awa Moussa' && $X[0]['beneficiary_category']==='Agent'
  && (float)$db('SELECT SUM(qty) FROM stock_movements WHERE exit_id=? AND material_id=?',[$X[0]['id'],$rame])->fetchColumn()===-3.0 && $as['mag']->loc==="stock_exit&id={$X[0]['id']}",'sortie effectuée : un bon BS, quantités autorisées sorties, mouvements tracés');
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'execute']); $P('mag','r=stock',['action'=>'issue','id'=>$d['id']]);
ok((int)$db('SELECT COUNT(*) FROM stock_exits WHERE request_id=?',[$d['id']])->fetchColumn()===1 && $stk($rame)===$s0-3,'double confirmation : aucune seconde sortie');
$bs=$as['acc']->page("r=stock_exit&id={$X[0]['id']}");
ok($as['acc']->code===200 && str_contains($bs,'BON DE SORTIE') && str_contains($bs,'Demandées') && str_contains($bs,'(Agent)') && str_contains($bs,'validée par') && $audited('stock_exit.print',$X[0]['number']),'demandeur : bon imprimable (demandé / sorti, catégorie, valideur), impression tracée');
ok($as['caisse']->req("r=stock_exit&id={$X[0]['id']}")->code===403,'bon de sortie : refusé hors habilitation');
$P('acc',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'close']); ok($as['acc']->code===403,'accueil : clôture refusée');
$P('mag',"r=stock_request&id={$d['id']}",['id'=>$d['id'],'action'=>'close']); ok($mr()['status']==='Clôturée' && (int)$mr()['closed_by']===$U['mag'],'clôture et archivage');
ok(!str_contains($as['mag']->page('r=stock_exits'),"stock_request&amp;id={$d['id']}\"") && str_contains($as['mag']->page('r=stock_exits&status=archives'),"stock_request&amp;id={$d['id']}\""),'demande clôturée : dans les archives');
$h=$as['acc']->page("r=stock_request&id={$d['id']}"); ok(str_contains($h,'stock_exit.validate') && str_contains($h,'Demandée → Validée') && str_contains($h,'Servie → Clôturée'),'historique des validations sur la demande');

/* Stock insuffisant, refus, séparation des tâches */
$P('acc','r=stock_exits',$new(['beneficiary_category'=>'Institution','beneficiary'=>'Mairie','material_id'=>[$encre],'qty'=>['5']])); $e=$mr(); $ie=(int)$db('SELECT id FROM material_request_items WHERE request_id=?',[$e['id']])->fetchColumn();
$P('mag',"r=stock_request&id={$e['id']}",['id'=>$e['id'],'action'=>'validate','auth'=>[$ie=>'5']]); $s1=$stk($encre);
$P('mag',"r=stock_request&id={$e['id']}",['id'=>$e['id'],'action'=>'execute']);
ok($mr()['status']==='Validée' && $stk($encre)===$s1 && !$db('SELECT 1 FROM stock_exits WHERE request_id=?',[$e['id']])->fetchColumn(),'stock insuffisant : aucune sortie, demande toujours validée');
$P('acc','r=stock_exits',$new(['beneficiary_category'=>'Particulier','beneficiary'=>'M. Issa'])); $f=$mr();
$P('mag',"r=stock_request&id={$f['id']}",['id'=>$f['id'],'action'=>'refuse','reason'=>'']); ok($mr()['status']==='Demandée','refus sans motif impossible');
$P('mag',"r=stock_request&id={$f['id']}",['id'=>$f['id'],'action'=>'refuse','reason'=>'Hors dotation']);
ok($mr()['status']==='Refusée' && $mr()['refusal_reason']==='Hors dotation' && (bool)$db('SELECT 1 FROM notifications WHERE user_id=? AND message LIKE ?',[$U['acc'],'%refusée : Hors dotation%'])->fetchColumn(),'refus motivé, demandeur notifié');
$P('mag','r=stock_exits',$new([])); $g=$mr();
$P('mag',"r=stock_request&id={$g['id']}",['id'=>$g['id'],'action'=>'validate']); ok($mr()['status']==='Demandée' && $audited('stock_exit.validate_refused',$g['number'].'%'),'séparation des tâches : pas de validation de sa propre demande');
ok(str_contains($as['mag']->page('r=dashboard&home=1'),'à valider'),'tableau de bord : demandes à valider signalées');
