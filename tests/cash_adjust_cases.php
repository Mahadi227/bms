<?php /* Complément de sortie de caisse (026) : après décaissement, un prix modifié ou une somme à ajouter donne un complément rattaché au bon payé,
   demandé par un titulaire de cash_exit.adjust ; il suit le circuit normal, le seuil caissier portant sur le cumul payé ; le bon d'origine n'est pas modifié.
   Inclus par tests/authz_test.php après cash_self_limit_cases.php (réutilise $s1 payé 19 999 et $s2 payé 1 500 par le caissier). */
echo "Complément de sortie de caisse\n";
$S1=$st($s1); $n1=$S1['number']; $kids=fn(int $p)=>$db('SELECT * FROM cash_movements WHERE parent_id=? ORDER BY id',[$p])->fetchAll();
$sup=fn(string $who,int $id,array $x=[])=>$P($who,"r=cash_exit&id=$id",$x+['action'=>'supplement','id'=>$id,'line_label'=>['Hausse du carburant'],'line_amount'=>['500'],'reason'=>'Prix passé de 650 à 700 F le litre']);

// Droit dédié : le caissier n'ajuste pas, le responsable habilité oui
ok(!str_contains($as['caisse']->page("r=cash_exit&id=$s1"),'id="cx-adjust"'),'sans cash_exit.adjust : pas d’ajustement proposé');
$sup('caisse',$s1); ok(!$kids($s1),'sans cash_exit.adjust : complément refusé');
ok(str_contains($as['fin']->page("r=cash_exit&id=$s1"),'id="cx-adjust"') && str_contains($as['fin']->body,'Demander un complément'),'bon payé : ajustement proposé au responsable habilité');
$sup('fin',$s1,['reason'=>'']); ok(!$kids($s1),'motif de l’ajustement obligatoire');
$sup('fin',$s3c); ok(!$kids($s3c),'pas de complément sur une demande non payée');

// Complément au-delà du seuil en cumul : 19 999 + 500 → responsable habilité
$sup('fin',$s1); $K=$kids($s1)[0]??null; $k1=(int)($K['id']??0);
ok($K && $K['status']==='Demandée' && (int)$K['amount']===500 && (int)$K['user_id']===$U['fin'] && $K['cash_session_id']===null && str_starts_with($K['reason'],"Complément du bon $n1 : Prix passé") && $K['beneficiary']===$S1['beneficiary'],'complément créé, rattaché au bon payé, bénéficiaire repris');
ok($st($s1)==$S1,'le bon d’origine n’est pas modifié');
ok($audited('cash.adjust_request',"#$k1 complément de #$s1 $n1 %") && $as['fin']->loc==="cash_exit&id=$k1",'demande de complément journalisée, redirection vers le complément');
ok($as['caisse']->req("r=cash_exit&id=$k1")->code===404,'cumul 20 499 : le caissier ne voit pas le complément avant autorisation');
$P('caisse',"r=cash_exit&id=$k1",['action'=>'direct','id'=>$k1,'method'=>'Espèces']); ok($st($k1)['status']==='Demandée','cumul au-delà du seuil : pas de paiement direct');
$P('fin',"r=cash_exit&id=$k1",['action'=>'validate','id'=>$k1,'amount_authorized'=>'500']); ok($st($k1)['status']==='Demandée','l’auteur du complément ne le valide pas');
$P('super',"r=cash_exit&id=$k1",['action'=>'validate','id'=>$k1,'amount_authorized'=>'500']); ok($st($k1)['status']==='Approuvée','complément autorisé par un autre responsable habilité');
$P('caisse',"r=cash_exit&id=$k1",['action'=>'disburse','id'=>$k1,'amount_disbursed'=>'500','method'=>'Espèces']); $K=$st($k1);
ok($K['status']==='Décaissée' && preg_match('/^BSC-\d{4}-\d{6}$/',(string)$K['number']) && $K['number']!==$n1,'complément décaissé : nouveau bon BSC numéroté');
$b=$as['fin']->page("r=cash_exit&id=$s1"); ok(str_contains($b,'id="cx-family"') && str_contains($b,$K['number']) && str_contains($b,'20 499') && str_contains($b,'Complément demandé'),'bon d’origine : compléments, total décaissé du dossier, historique');
ok(str_contains($as['caisse']->page("r=cash_voucher&id=$k1"),"Complément du bon N° <b>$n1</b>"),'bon imprimé du complément : référence au bon d’origine');

// Complément sous le seuil en cumul : 1 500 + 300 → le caissier valide et paie
$sup('fin',$s2,['line_amount'=>['300']]); $k2=(int)($kids($s2)[0]['id']??0);
ok($k2 && str_contains($as['caisse']->page("r=cash_exit&id=$k2"),'id="cx-direct"') && str_contains($as['caisse']->body,'1 800'),'cumul 1 800 : paiement direct proposé au caissier, cumul affiché');
$P('caisse',"r=cash_exit&id=$k2",['action'=>'direct','id'=>$k2,'method'=>'Espèces']); ok($st($k2)['status']==='Décaissée','cumul sous le seuil : complément validé et payé par le caissier');
// Un complément d'un complément est rattaché au bon d'origine
$sup('fin',$k2,['line_amount'=>['100']]); ok(count($kids($s2))===2 && !$kids($k2),'complément demandé depuis un complément : rattaché au bon d’origine');

// Avant la migration 026 (état de la base réelle) : les pages de sortie de caisse fonctionnent sans la colonne parent_id
run_sql($pdo,"$root/database/026_complement_sortie_down.sql");
$err=fn(string $b)=>(bool)preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b);
$pages=[["r=cash_exit&id=$s1",'fin'],["r=cash_exit&id=$s3c",'fin'],["r=cash_exit&id=$k1",'fin'],['r=cash_vouchers','fin'],['r=cash_vouchers&status=all','caisse'],["r=cash_voucher&id=$s1",'fin'],['r=dashboard','caisse']];
$okp=true; foreach($pages as [$r,$who]){ $b=$as[$who]->page($r); if($as[$who]->code!==200 || $err($b) || str_contains($b,'id="cx-adjust"') || str_contains($b,'id="cx-family"')){ $okp=false; echo "    $r ($who) : {$as[$who]->code}\n"; } }
ok($okp,'sans 026 : fiches, registre, bon imprimé et tableau de bord sans erreur, sans ajustement');
$as['fin']->req('r=cash_vouchers&status=all&format=csv'); ok($as['fin']->code===200 && !$err($as['fin']->body),'sans 026 : export CSV des sorties de caisse');
$nb=(int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn(); $sup('fin',$s1); ok((int)$db("SELECT COUNT(*) FROM cash_movements")->fetchColumn()===$nb,'sans 026 : aucun complément créé');
run_sql($pdo,"$root/database/026_complement_sortie.sql");
