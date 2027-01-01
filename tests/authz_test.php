<?php
/**
 * Tests d'autorisation de l'espace Super Administrateur (requêtes HTTP réelles).
 * Usage : php tests/authz_test.php [--keep]
 * Crée une base jetable <base>_test à partir de config.php, rejoue les migrations (montée, descente, remontée),
 * démarre `php -S` sur un port local et joue les scénarios. La base réelle n'est jamais modifiée.
 */
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__); $cfg=require "$root/config.php";
preg_match('/dbname=([^;]+)/',$cfg['dsn'],$m); $test=$m[1].'_test';
$server=preg_replace('/dbname=[^;]+;?/','',$cfg['dsn']);
$pdo=new PDO($server,$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("DROP DATABASE IF EXISTS `$test`"); $pdo->exec("CREATE DATABASE `$test` CHARACTER SET utf8mb4"); $pdo->exec("USE `$test`");
function run_sql(PDO $pdo,string $file): void { foreach(preg_split('/;\s*\n/',preg_replace('/^--.*$/m','',file_get_contents($file))) as $s) if(trim($s)!=='') $pdo->exec($s); }
$pass=0; $fail=0; $fails=[];
function ok(bool $c,string $label): void { global $pass,$fail,$fails; if($c){ $pass++; echo "  ok   $label\n"; } else { $fail++; $fails[]=$label; echo "  FAIL $label\n"; } }

echo "Migrations\n";
run_sql($pdo,"$root/database/schema.sql"); run_sql($pdo,"$root/database/002_phase2_3.sql");
$before=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); $permsBefore=(int)$pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn();
run_sql($pdo,"$root/database/003_super_admin.sql");
ok(count($pdo->query('SHOW TABLES')->fetchAll())===count($before)+5,'003 crée 5 tables');
run_sql($pdo,"$root/database/003_super_admin_down.sql");
ok($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)===$before,'003_down restaure exactement les tables');
ok((int)$pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn()===$permsBefore,'003_down retire les permissions ajoutées');
ok(!$pdo->query("SHOW COLUMNS FROM users LIKE 'department_id'")->fetch(),'003_down retire users.department_id');
run_sql($pdo,"$root/database/003_super_admin.sql");
ok((bool)$pdo->query("SELECT 1 FROM settings WHERE k='module.pos'")->fetch(),'003 rejouable après annulation');
$snap=fn()=>preg_replace('/ AUTO_INCREMENT=\\d+/','',json_encode(array_map(fn($t)=>$pdo->query("SHOW CREATE TABLE `$t`")->fetchColumn(1),$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN))));
$s3=$snap(); run_sql($pdo,"$root/database/004_direction.sql"); $s4=$snap(); run_sql($pdo,"$root/database/005_front_office.sql");
ok(count($pdo->query('SHOW TABLES')->fetchAll())===count($before)+9,'005 crée 4 tables (demandes, visites, interactions, versions)');
run_sql($pdo,"$root/database/005_front_office_down.sql"); ok($snap()===$s4,'005_down restaure exactement le schéma');
run_sql($pdo,"$root/database/004_direction_down.sql"); ok($snap()===$s3,'004_down restaure exactement le schéma');
run_sql($pdo,"$root/database/004_direction.sql"); run_sql($pdo,"$root/database/005_front_office.sql"); ok(true,'004 et 005 rejouables');
$s5=$snap(); run_sql($pdo,"$root/database/006_agent_commercial.sql"); run_sql($pdo,"$root/database/006_agent_commercial_down.sql"); ok($snap()===$s5,'006_down restaure exactement le schéma'); run_sql($pdo,"$root/database/006_agent_commercial.sql");
$s6=$snap(); run_sql($pdo,"$root/database/007_caisse.sql"); $s7=$snap(); run_sql($pdo,"$root/database/007_caisse_down.sql"); ok($snap()===$s6,'007_down restaure exactement le schéma');
// Reprise des données : une vente comptoir et un paiement de dossier existants
$pdo->exec("INSERT INTO users(agency_id,role_id,name,email,password_hash) SELECT 1,id,'Migr','migr@t.ne','x' FROM roles WHERE code='operateur'"); $mu=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO customers(agency_id,name) VALUES(1,'Client migr')"); $mc=(int)$pdo->lastInsertId(); $pdo->exec("INSERT INTO quotes(agency_id,customer_id,user_id,status,total) VALUES(1,$mc,$mu,'Accepté',5000)"); $mq=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO sales(agency_id,user_id,channel,method,total) VALUES(1,$mu,'pos','Espèces',1200)"); $ms1=(int)$pdo->lastInsertId(); $pdo->exec("INSERT INTO sales(agency_id,user_id,channel,method,total,quote_id) VALUES(1,$mu,'quote','Mobile Money',2000,$mq)"); $ms2=(int)$pdo->lastInsertId();
run_sql($pdo,"$root/database/007_caisse.sql"); ok($snap()===$s7,'007 rejouable après annulation');
$pm=$pdo->query('SELECT receipt_no,sale_id,quote_id,amount FROM payments ORDER BY id')->fetchAll();
ok(count($pm)===2 && $pm[0]['sale_id']==$ms1 && $pm[0]['receipt_no']==='RC-'.str_pad((string)$ms1,6,'0',STR_PAD_LEFT) && $pm[1]['quote_id']==$mq && (int)$pm[1]['amount']===2000 && !$pdo->query("SELECT 1 FROM sales WHERE id=$ms2")->fetch(),'007 : ventes et paiements de dossiers repris en encaissements, numéros de reçu conservés');
run_sql($pdo,"$root/database/007_caisse_down.sql"); ok((int)$pdo->query("SELECT total FROM sales WHERE id=$ms2 AND channel='quote' AND quote_id=$mq")->fetchColumn()===2000,'007_down : paiements de dossiers restaurés avec leur identifiant');
$pdo->exec("DELETE FROM sales WHERE user_id=$mu"); $pdo->exec("DELETE FROM quotes WHERE id=$mq"); $pdo->exec("DELETE FROM customers WHERE id=$mc"); $pdo->exec("DELETE FROM users WHERE id=$mu");
run_sql($pdo,"$root/database/007_caisse.sql");
$s7b=$snap(); run_sql($pdo,"$root/database/008_production.sql"); run_sql($pdo,"$root/database/008_production_down.sql"); ok($snap()===$s7b,'008_down restaure exactement le schéma'); run_sql($pdo,"$root/database/008_production.sql"); ok((bool)$pdo->query("SELECT 1 FROM permissions WHERE code='production.manage'")->fetch(),'008 rejouable');
$s8=$snap(); run_sql($pdo,"$root/database/009_operateur.sql"); run_sql($pdo,"$root/database/009_operateur_down.sql"); ok($snap()===$s8,'009_down restaure exactement le schéma'); run_sql($pdo,"$root/database/009_operateur.sql");
$s9=$snap(); run_sql($pdo,"$root/database/010_sortie_caisse.sql"); run_sql($pdo,"$root/database/010_sortie_caisse_down.sql"); ok($snap()===$s9,'010_down restaure exactement le schéma'); run_sql($pdo,"$root/database/010_sortie_caisse.sql");
ok((bool)$pdo->query("SELECT 1 FROM settings WHERE k='expense.categories'")->fetchColumn(),'010 : catégories de dépenses paramétrées');
$s10=$snap(); run_sql($pdo,"$root/database/011_machines.sql"); run_sql($pdo,"$root/database/011_machines_down.sql"); ok($snap()===$s10,'011_down restaure exactement le schéma'); run_sql($pdo,"$root/database/011_machines.sql");
$s11=$snap(); run_sql($pdo,"$root/database/012_formulaires.sql"); run_sql($pdo,"$root/database/012_formulaires_down.sql"); ok($snap()===$s11,'012_down restaure exactement le schéma'); run_sql($pdo,"$root/database/012_formulaires.sql");
$s12=$snap(); run_sql($pdo,"$root/database/013_mot_de_passe_oublie.sql"); run_sql($pdo,"$root/database/013_mot_de_passe_oublie_down.sql"); ok($snap()===$s12,'013_down restaure exactement le schéma'); run_sql($pdo,"$root/database/013_mot_de_passe_oublie.sql");
$s13=$snap(); run_sql($pdo,"$root/database/014_personnes_telephones.sql"); run_sql($pdo,"$root/database/014_personnes_telephones_down.sql"); ok($snap()===$s13,'014_down restaure exactement le schéma'); run_sql($pdo,"$root/database/014_personnes_telephones.sql");
$s14=$snap(); run_sql($pdo,"$root/database/015_demande_production.sql"); run_sql($pdo,"$root/database/015_demande_production_down.sql"); ok($snap()===$s14,'015_down restaure exactement le schéma'); run_sql($pdo,"$root/database/015_demande_production.sql");
$s15=$snap(); run_sql($pdo,"$root/database/016_bons_production.sql"); run_sql($pdo,"$root/database/016_bons_production_down.sql"); ok($snap()===$s15,'016_down restaure exactement le schéma'); run_sql($pdo,"$root/database/016_bons_production.sql");
$s16=$snap(); run_sql($pdo,"$root/database/017_bons_sortie.sql"); run_sql($pdo,"$root/database/017_bons_sortie_down.sql"); ok($snap()===$s16,'017_down restaure exactement le schéma'); run_sql($pdo,"$root/database/017_bons_sortie.sql");
$s17=$snap(); run_sql($pdo,"$root/database/018_bons_livraison.sql"); run_sql($pdo,"$root/database/018_bons_livraison_down.sql"); ok($snap()===$s17,'018_down restaure exactement le schéma'); run_sql($pdo,"$root/database/018_bons_livraison.sql");
$s18=$snap(); run_sql($pdo,"$root/database/019_bons_sortie_caisse.sql"); run_sql($pdo,"$root/database/019_bons_sortie_caisse_down.sql"); ok($snap()===$s18,'019_down restaure exactement le schéma'); run_sql($pdo,"$root/database/019_bons_sortie_caisse.sql");
$s19=$snap(); run_sql($pdo,"$root/database/020_stock.sql"); run_sql($pdo,"$root/database/020_stock_down.sql"); ok($snap()===$s19,'020_down restaure exactement le schéma'); run_sql($pdo,"$root/database/020_stock.sql");
$s20=$snap(); run_sql($pdo,"$root/database/021_finance.sql"); run_sql($pdo,"$root/database/021_finance_down.sql"); ok($snap()===$s20,'021_down restaure exactement le schéma'); run_sql($pdo,"$root/database/021_finance.sql");
$s21=$snap(); run_sql($pdo,"$root/database/022_fin_agent.sql"); run_sql($pdo,"$root/database/022_fin_agent_down.sql"); ok($snap()===$s21,'022_down restaure exactement le schéma'); run_sql($pdo,"$root/database/022_fin_agent.sql");
$s22=$snap(); run_sql($pdo,"$root/database/023_rh.sql"); run_sql($pdo,"$root/database/023_rh_down.sql"); ok($snap()===$s22,'023_down restaure exactement le schéma'); run_sql($pdo,"$root/database/023_rh.sql");
$s23=$snap(); run_sql($pdo,"$root/database/024_roles_multiples.sql"); run_sql($pdo,"$root/database/024_roles_multiples_down.sql"); ok($snap()===$s23,'024_down restaure exactement le schéma'); run_sql($pdo,"$root/database/024_roles_multiples.sql");
$s24=$snap(); $dsp=fn()=>(int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE code='dept.supervise'")->fetchColumn()+(int)$pdo->query("SELECT COUNT(*) FROM roles WHERE code='resp_departement'")->fetchColumn();
run_sql($pdo,"$root/database/025_departement.sql"); ok($dsp()===2,'025 : permission et rôle créés'); run_sql($pdo,"$root/database/025_departement_down.sql"); ok($snap()===$s24 && $dsp()===0,'025_down retire la permission et le rôle'); run_sql($pdo,"$root/database/025_departement.sql"); run_sql($pdo,"$root/database/025_departement.sql"); ok($dsp()===2,'025 rejouable');
$s25=$snap(); $adp=fn()=>(int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE code='cash_exit.adjust'")->fetchColumn();
run_sql($pdo,"$root/database/026_complement_sortie.sql"); ok($adp()===1 && (int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='cash_exit.adjust'")->fetchColumn()===(int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='cash_exit.validate'")->fetchColumn(),'026 : permission créée, accordée aux rôles qui valident les sorties'); run_sql($pdo,"$root/database/026_complement_sortie_down.sql"); ok($snap()===$s25 && $adp()===0,'026_down restaure exactement le schéma'); run_sql($pdo,"$root/database/026_complement_sortie.sql");
$s26=$snap(); $rcp=fn()=>(int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE code IN('payments.collect_limited','receipts.share')")->fetchColumn();
$held=fn(string $c)=>(int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='$c'")->fetchColumn();
run_sql($pdo,"$root/database/027_recus.sql"); ok($rcp()===2 && (int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE p.code='payments.collect_limited' AND r.code IN('accueil','resp_accueil')")->fetchColumn()===2 && $held('refund.disburse')===$held('cash.session') && $held('receipts.share')>=$held('payments.record'),'027 : reçus, séquences, partages ; Accueil plafonné, versement des remboursements aux tenants de caisse');
$pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='refund.disburse' WHERE r.code='finance'");
run_sql($pdo,"$root/database/027_recus_down.sql"); ok($snap()===$s26 && $rcp()===0 && $held('refund.disburse')===1,'027_down restaure exactement le schéma, retire ses droits et garde une attribution manuelle');
$pdo->exec("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='refund.disburse'"); run_sql($pdo,"$root/database/027_recus.sql");

// Jeu de données : 2 agences, un utilisateur par profil
$pdo->exec("INSERT INTO agencies(company_id,code,name) VALUES(1,'NIA2','Agence 2')");
$role=fn($c)=>(int)$pdo->query("SELECT id FROM roles WHERE code='$c'")->fetchColumn();
$pw='MotDePasse-Test-123'; $h=password_hash($pw,PASSWORD_DEFAULT);
$mk=function(string $email,string $r,int $ag) use($pdo,$role,$h){ $pdo->prepare('INSERT INTO users(agency_id,role_id,name,email,password_hash) VALUES(?,?,?,?,?)')->execute([$ag,$role($r),ucfirst(strtok($email,'@')),$email,$h]); return (int)$pdo->lastInsertId(); };
$U=['super'=>$mk('super@t.ne','super_admin',1),'super2'=>$mk('super2@t.ne','super_admin',1),'dir'=>$mk('dir@t.ne','directeur',1),'caisse'=>$mk('caisse@t.ne','caissier',1),
    'com2'=>$mk('com2@t.ne','commercial',2),'vierge'=>$mk('vierge@t.ne','operateur',1),'lock'=>$mk('lock@t.ne','operateur',1),
    'com'=>$mk('com@t.ne','commercial',1),'agent'=>$mk('agent@t.ne','agent_commercial',1),'agent2'=>$mk('agent2@t.ne','agent_commercial',1),'acc'=>$mk('acc@t.ne','accueil',1),'racc'=>$mk('racc@t.ne','resp_accueil',1)];

// Serveur PHP intégré sur la base de test
$tmp=sys_get_temp_dir().'/bms_test_'.getmypid(); @mkdir($tmp);
file_put_contents("$tmp/config.php",'<?php return '.var_export(['dsn'=>$server.";dbname=$test",'user'=>$cfg['user'],'pass'=>$cfg['pass'],'https'=>false],true).';');
$port=18765; $env=array_merge(getenv(),['BMS_CONFIG'=>"$tmp/config.php"]);
$proc=proc_open([PHP_BINARY,'-d','display_errors=1','-d','error_reporting=-1','-S',"127.0.0.1:$port",'-t',"$root/public"],[0=>['pipe','r'],1=>['file',"$tmp/server.log",'a'],2=>['file',"$tmp/server.log",'a']],$pipes,$root,$env);
for($i=0;$i<50 && !@fsockopen('127.0.0.1',$port);$i++) usleep(100000);
register_shutdown_function(function() use($proc,$pdo,$test,$argv,$tmp){ proc_terminate($proc); array_map("unlink",glob("$tmp/*")); @rmdir($tmp); if(!in_array('--keep',$argv,true)) $pdo->exec("DROP DATABASE IF EXISTS `$test`"); });

final class Client {
  public int $code=0; public string $body=''; public string $loc='';
  private string $jar;
  function __construct(public string $base){ $this->jar=tempnam(sys_get_temp_dir(),'jar'); }
  function req(string $r,?array $post=null,bool $csrf=true): static {
    $c=curl_init($this->base.'/index.php?'.$r);
    if($post!==null){ if($csrf) $post['csrf']=$this->csrf(); curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post)); }
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEJAR=>$this->jar,CURLOPT_COOKIEFILE=>$this->jar]);
    $raw=(string)curl_exec($c); $hs=curl_getinfo($c,CURLINFO_HEADER_SIZE); $this->code=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    $this->body=substr($raw,$hs); $this->loc=preg_match('/^Location: \?r=(\S+)/mi',substr($raw,0,$hs),$m)?$m[1]:''; curl_close($c); return $this;
  }
  function csrf(): string { $b=$this->body; if(!preg_match('/name="csrf" value="(\w+)"/',$b,$m)){ $this->req('r=dashboard&home=1'); if($this->code!==200) $this->req('r=login'); preg_match('/name="csrf" value="(\w+)"/',$this->body,$m); $this->body=$b; } return $m[1]??''; }
  function login(string $email,string $pw): static { $this->req('r=login'); return $this->req('r=login',['email'=>$email,'password'=>$pw]); }
  function page(string $r): string { $this->req($r); return $this->body; }
  function jarFile(): string { return $this->jar; }
  /** POST multipart avec un fichier (contenu fourni, nom imposé). */
  function upload(string $r,array $post,string $name,string $content): static {
    $f=tempnam(sys_get_temp_dir(),'up'); file_put_contents($f,$content); $post['csrf']=$this->csrf(); $post['file']=new CURLFile($f,'application/octet-stream',$name);
    $c=curl_init($this->base.'/index.php?'.$r); curl_setopt_array($c,[CURLOPT_POSTFIELDS=>$post,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEJAR=>$this->jar,CURLOPT_COOKIEFILE=>$this->jar]);
    $raw=(string)curl_exec($c); $hs=curl_getinfo($c,CURLINFO_HEADER_SIZE); $this->code=curl_getinfo($c,CURLINFO_RESPONSE_CODE); $this->body=substr($raw,$hs);
    $this->loc=preg_match('/^Location: \?r=(\S+)/mi',substr($raw,0,$hs),$m)?$m[1]:''; curl_close($c); unlink($f); return $this;
  }
}
$base="http://127.0.0.1:$port"; $as=[];
foreach(['super','dir','caisse','com2'] as $k){ $as[$k]=(new Client($base))->login("$k@t.ne",$pw); ok($as[$k]->loc==='dashboard',"connexion $k"); }
$db=fn(string $sql,array $p=[])=>($s=$pdo->prepare($sql))&&$s->execute($p)?$s:null;
$audited=fn(string $action,string $like='%')=>(bool)$db('SELECT 1 FROM audit_log WHERE action=? AND details LIKE ?',[$action,$like])->fetchColumn();

echo "Protection des routes (GET)\n";
$anon=new Client($base); ok($anon->req('r=admin')->loc==='login','anonyme redirigé vers la connexion');
$matrix=['admin'=>[200,403,403],'roles'=>[200,403,403],'departments'=>[200,403,403],'settings'=>[200,403,403],'sessions'=>[200,403,403],'devices'=>[200,403,403],'system'=>[200,403,403],
         'users'=>[200,200,403],'audit'=>[200,200,403],'agencies'=>[200,403,403],"user&id={$U['caisse']}"=>[200,200,403]];
foreach($matrix as $r=>[$s,$d,$c]){ foreach(['super'=>$s,'dir'=>$d,'caisse'=>$c] as $who=>$want){ $as[$who]->req("r=$r"); ok($as[$who]->code===$want,"GET $r en $who → $want (reçu {$as[$who]->code})"); } }
foreach(array_keys($matrix) as $r){ $b=$as['super']->page("r=$r"); ok(!preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)/',$b),"page $r sans erreur PHP"); }
ok(!str_contains($as['dir']->page('r=dashboard&home=1'),'Administration'),'menu Administration masqué au directeur');
ok(str_contains($as['super']->page('r=dashboard&home=1'),'Rôles et permissions'),'menu Administration visible au super admin');
ok($audited('access.denied','roles%'),'accès refusé journalisé');

echo "Protection des routes (POST, sans passer par le menu)\n";
$n=(int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
$as['dir']->page('r=dashboard'); $as['dir']->req('r=roles',['action'=>'create','code'=>'pirate','name'=>'Pirate']); ok($as['dir']->code===403 && (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn()===$n,'directeur ne peut pas créer de rôle');
$as['dir']->page('r=dashboard'); $as['dir']->req('r=settings',['action'=>'modules']); ok($as['dir']->code===403 && $db("SELECT v FROM settings WHERE k='module.pos'")->fetchColumn()==='1','directeur ne peut pas couper un module');
$as['caisse']->page('r=dashboard'); $as['caisse']->req('r=users',['action'=>'create','phone'=>'+22791000114','name'=>'X','email'=>'x@t.ne','password'=>$pw,'role_id'=>$role('super_admin'),'agency_id'=>1]); ok($as['caisse']->code===403 && !$db("SELECT 1 FROM users WHERE email='x@t.ne'")->fetchColumn(),'caissier ne peut pas créer d’utilisateur');
$as['super']->page('r=dashboard'); $as['super']->req('r=admin',['x'=>1],false); ok($as['super']->code===419,'POST sans jeton CSRF refusé (419)');

echo "Comptes utilisateurs et moindre privilège\n";
$as['dir']->page('r=users');
$as['dir']->req('r=users',['action'=>'create','phone'=>'+22791000119','name'=>'Escalade','email'=>'esc@t.ne','password'=>$pw,'role_id'=>$role('super_admin'),'agency_id'=>1]);
ok(!$db("SELECT 1 FROM users WHERE email='esc@t.ne'")->fetchColumn(),'directeur ne peut pas créer un super admin');
$pdo->exec("INSERT INTO roles(code,name) VALUES('auditeur','Auditeur')"); $pdo->exec("INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='auditeur' AND p.code IN('audit.view','roles.manage')");
$as['dir']->page('r=users'); $as['dir']->req('r=users',['action'=>'create','phone'=>'+22791000122','name'=>'Escalade','email'=>'esc@t.ne','password'=>$pw,'role_id'=>$role('auditeur'),'agency_id'=>1]);
ok(!$db("SELECT 1 FROM users WHERE email='esc@t.ne'")->fetchColumn(),'directeur ne peut pas attribuer un rôle plus puissant que le sien');
$as['dir']->page('r=users'); $as['dir']->req('r=users',['action'=>'update','phone'=>'+22791000124','id'=>$U['caisse'],'name'=>'Caisse','email'=>'caisse@t.ne','role_id'=>$role('auditeur'),'department_id'=>0]);
ok((int)$db('SELECT role_id FROM users WHERE id=?',[$U['caisse']])->fetchColumn()===$role('caissier'),'directeur ne peut pas promouvoir au-delà de ses droits');
$as['dir']->page('r=users'); $as['dir']->req('r=users',['action'=>'create','phone'=>'+22791000126','name'=>'Nouveau','email'=>'nouveau@t.ne','password'=>$pw,'role_id'=>$role('editeur'),'agency_id'=>2]);
ok((int)$db("SELECT agency_id FROM users WHERE email='nouveau@t.ne'")->fetchColumn()===1,'directeur crée un compte sans droits sensibles (éditeur), forcé dans sa propre agence');
$as['dir']->page('r=users'); $as['dir']->req('r=users',['action'=>'create','phone'=>'+22791000128','name'=>'Caissier','email'=>'caissier2@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>1]);
ok(!$db("SELECT 1 FROM users WHERE email='caissier2@t.ne'")->fetchColumn(),'directeur ne peut pas créer un caissier (payments.record hors de ses droits)');
ok($as['dir']->req("r=user&id={$U['com2']}")->code===404,'directeur ne voit pas un utilisateur d’une autre agence');
$as['dir']->page('r=users'); $as['dir']->req('r=users',['action'=>'toggle','id'=>$U['super']]); ok((int)$db('SELECT active FROM users WHERE id=?',[$U['super']])->fetchColumn()===1,'directeur ne peut pas désactiver un super admin');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'toggle','id'=>$U['super']]); ok((int)$db('SELECT active FROM users WHERE id=?',[$U['super']])->fetchColumn()===1,'super admin ne peut pas se désactiver');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'update','phone'=>'+22791000133','id'=>$U['super'],'name'=>'Super','email'=>'super@t.ne','role_id'=>$role('caissier'),'department_id'=>0]);
ok((int)$db('SELECT role_id FROM users WHERE id=?',[$U['super']])->fetchColumn()===$role('super_admin'),'super admin ne peut pas modifier son propre rôle');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'create','phone'=>'+22791000135','name'=>'Créé','email'=>'cree@t.ne','password'=>'court','role_id'=>$role('caissier'),'agency_id'=>2]);
ok(!$db("SELECT 1 FROM users WHERE email='cree@t.ne'")->fetchColumn(),'mot de passe trop court refusé');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'create','phone'=>'+22791000137','name'=>'Créé','email'=>'cree@t.ne','password'=>$pw,'role_id'=>$role('caissier'),'agency_id'=>2]);
ok((int)$db("SELECT agency_id FROM users WHERE email='cree@t.ne'")->fetchColumn()===2 && $audited('user.create','cree@t.ne%'),'super admin crée dans toute agence, action journalisée');

echo "Suppression et désactivation\n";
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'delete','id'=>$U['caisse']]);
ok((bool)$db('SELECT 1 FROM users WHERE id=?',[$U['caisse']])->fetchColumn() && $audited('user.delete_refused','caisse@t.ne%'),'suppression refusée : utilisateur avec historique');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'delete','id'=>$U['vierge']]);
ok(!$db('SELECT 1 FROM users WHERE id=?',[$U['vierge']])->fetchColumn() && $audited('user.delete','vierge@t.ne'),'suppression autorisée : utilisateur sans aucune opération');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'toggle','id'=>$U['com2']]);
ok($as['com2']->req('r=dashboard')->loc==='login','désactivation : la session ouverte est fermée immédiatement');
ok($as['com2']->login('com2@t.ne',$pw)->loc!=='dashboard','compte désactivé : connexion impossible');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'toggle','id'=>$U['com2']]); ok($as['com2']->login('com2@t.ne',$pw)->loc==='dashboard','compte réactivé : connexion possible');

echo "Rôles et permissions (RBAC)\n";
$perm=fn($c)=>(int)$pdo->query("SELECT id FROM permissions WHERE code='$c'")->fetchColumn();
$cur=array_map('intval',$db('SELECT permission_id FROM role_permissions WHERE role_id=?',[$role('caissier')])->fetchAll(PDO::FETCH_COLUMN));
$as['super']->page("r=roles&id={$role('caissier')}"); $as['super']->req('r=roles',['action'=>'perms','id'=>$role('caissier'),'perm'=>[...$cur,$perm('audit.view'),$perm('quotes.manage')]]);
ok($as['caisse']->req('r=audit')->code===200 && $as['caisse']->req('r=quotes')->code===200,'permissions multiples ajoutées : effet immédiat');
ok($audited('role.grant','caissier + %audit.view%'),'attribution journalisée');
$as['super']->page("r=roles&id={$role('caissier')}"); $as['super']->req('r=roles',['action'=>'perms','id'=>$role('caissier'),'perm'=>$cur]);
ok($as['caisse']->req('r=audit')->code===403,'permission retirée : accès refusé');
$n=(int)$db('SELECT COUNT(*) FROM role_permissions WHERE role_id=?',[$role('super_admin')])->fetchColumn();
$as['super']->page('r=roles'); $as['super']->req('r=roles',['action'=>'perms','id'=>$role('super_admin'),'perm'=>[]]);
ok((int)$db('SELECT COUNT(*) FROM role_permissions WHERE role_id=?',[$role('super_admin')])->fetchColumn()===$n,'rôle super_admin verrouillé');
$as['super']->page('r=roles'); $as['super']->req('r=roles',['action'=>'delete','id'=>$role('caissier')]); ok($role('caissier')>0,'rôle utilisé non supprimable');
$as['super']->page('r=roles'); $as['super']->req('r=roles',['action'=>'create','code'=>'stagiaire','name'=>'Stagiaire']); ok($role('stagiaire')>0 && $as['super']->loc==="roles&id={$role('stagiaire')}",'création de rôle');
$as['super']->page('r=roles'); $as['super']->req('r=roles',['action'=>'delete','id'=>$role('stagiaire')]); ok($role('stagiaire')===0,'rôle inutilisé supprimable');

echo "Modules\n";
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'modules','module'=>['quotes','services','crm','reception','production']]);
ok($as['caisse']->req('r=pos')->code===403 && $as['super']->req('r=pos')->code===403,'module POS coupé : refusé à tous côté serveur');
ok(!str_contains($as['caisse']->page('r=dashboard'),'Vente (POS)'),'module coupé : entrée de menu masquée');
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'modules','module'=>['pos','quotes','services','crm','reception','production']]); ok($as['caisse']->req('r=pos')->code===200,'module POS réactivé');

echo "Paramètres et sécurité des sessions\n";
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'security','security_session_idle'=>'1','security_max_fails'=>'5','security_lock_minutes'=>'15','security_pw_min'=>'10']);
ok($db("SELECT v FROM settings WHERE k='security.session_idle'")->fetchColumn()==='30','valeur hors bornes refusée');
$as['super']->page('r=settings'); $as['super']->req('r=settings',['action'=>'general','company'=>'BMS Test','currency'=>'xof','address'=>'Niamey','phone'=>'+227 00']);
ok($db('SELECT name FROM companies WHERE id=1')->fetchColumn()==='BMS Test' && $audited('setting.update','company.address%'),'paramètres généraux enregistrés et journalisés');
$sid=(int)$db('SELECT MAX(id) FROM user_sessions WHERE user_id=? AND ended_at IS NULL',[$U['caisse']])->fetchColumn();
$as['super']->page('r=sessions'); $as['super']->req('r=sessions',['id'=>$sid]);
ok($as['caisse']->req('r=dashboard')->loc==='login' && $audited('session.revoked'),'session révoquée par l’admin : utilisateur déconnecté');
$as['caisse']->login('caisse@t.ne',$pw); $pdo->exec("UPDATE user_sessions SET last_seen_at=NOW()-INTERVAL 2 HOUR WHERE user_id={$U['caisse']} AND ended_at IS NULL");
ok($as['caisse']->req('r=dashboard')->loc==='login' && (bool)$db("SELECT 1 FROM user_sessions WHERE user_id=? AND end_reason='timeout'",[$U['caisse']])->fetchColumn(),'session expirée après inactivité');
$l=new Client($base); for($i=0;$i<5;$i++) $l->login('lock@t.ne','mauvais');
ok($l->login('lock@t.ne',$pw)->loc!=='dashboard' && $audited('login.locked','lock@t.ne'),'blocage après 5 échecs, même avec le bon mot de passe');

echo "Départements, terminaux, journal\n";
$as['super']->page('r=departments'); $as['super']->req('r=departments',['action'=>'dept_create','code'=>'prod','name'=>'Production']);
$did=(int)$db("SELECT id FROM departments WHERE code='PROD'")->fetchColumn(); ok($did>0,'département créé');
$as['super']->page('r=departments'); $as['super']->req('r=departments',['action'=>'act_create','code'=>'cnc','name'=>'Découpe CNC','department_id'=>$did]); ok((bool)$db("SELECT 1 FROM activities WHERE code='CNC'")->fetchColumn(),'activité créée');
$as['super']->page('r=users'); $as['super']->req('r=users',['action'=>'update','phone'=>'+22791000188','id'=>$U['caisse'],'name'=>'Caisse','email'=>'caisse@t.ne','role_id'=>$role('caissier'),'agency_id'=>1,'department_id'=>$did]);
ok((int)$db('SELECT department_id FROM users WHERE id=?',[$U['caisse']])->fetchColumn()===$did,'utilisateur rattaché au département');
$as['super']->page('r=devices'); $as['super']->req('r=devices',['action'=>'create','name'=>'Pointeuse atelier','serial'=>'zk-001','agency_id'=>1,'location'=>'Atelier','ip'=>'pas-une-ip']); ok(!$db("SELECT 1 FROM attendance_devices")->fetchColumn(),'terminal : IP invalide refusée');
$as['super']->page('r=devices'); $as['super']->req('r=devices',['action'=>'create','name'=>'Pointeuse atelier','serial'=>'zk-001','agency_id'=>1,'location'=>'Atelier','ip'=>'192.168.1.50']);
$dev=(int)$db("SELECT id FROM attendance_devices WHERE serial='ZK-001'")->fetchColumn(); ok($dev>0,'terminal créé');
$as['super']->page("r=devices&id=$dev"); $as['super']->req('r=devices',['action'=>'token','id'=>$dev]); $b=$as['super']->page("r=devices&id=$dev");
ok(preg_match('/class="secret">([0-9a-f]{48})</',$b,$m) && hash('sha256',$m[1])===$db('SELECT token_hash FROM attendance_devices WHERE id=?',[$dev])->fetchColumn(),'jeton affiché une fois, seule l’empreinte est stockée');
ok(!str_contains($as['super']->page("r=devices&id=$dev"),'class="secret"'),'jeton non réaffiché');
ok(str_contains($as['super']->page("r=audit&user={$U['dir']}&action=access."),'access.denied'),'journal filtré par utilisateur et action');
ok(!str_contains($as['dir']->page("r=audit&user={$U['com2']}"),'com2@t.ne'),'directeur : journal limité à son agence');

require __DIR__.'/frontoffice_cases.php';
require __DIR__.'/agent_cases.php';
require __DIR__.'/cash_cases.php';
require __DIR__.'/production_cases.php';
require __DIR__.'/operator_cases.php';
require __DIR__.'/machines_cases.php';
require __DIR__.'/forms_cases.php';
require __DIR__.'/dashboard_cases.php';
require __DIR__.'/pwreset_cases.php';
require __DIR__.'/phones_cases.php';
require __DIR__.'/prodreq_cases.php';
require __DIR__.'/stock_exit_cases.php';
require __DIR__.'/stock_exits_list_cases.php';
require __DIR__.'/delivery_cases.php';
require __DIR__.'/delivery_notes_list_cases.php';
require __DIR__.'/cash_exit_cases.php';
require __DIR__.'/cash_vouchers_list_cases.php';
require __DIR__.'/cash_self_limit_cases.php';
require __DIR__.'/cash_adjust_cases.php';
require __DIR__.'/accueil_bons_cases.php';
require __DIR__.'/stock_cases.php';
require __DIR__.'/finance_cases.php';
require __DIR__.'/fin_agent_cases.php';
require __DIR__.'/hr_cases.php';
require __DIR__.'/profile_cases.php';
require __DIR__.'/reception_visit_cases.php';
require __DIR__.'/home_search_cases.php';
require __DIR__.'/customers_page_cases.php';
require __DIR__.'/customer_file_cases.php';
require __DIR__.'/requests_page_cases.php';
require __DIR__.'/requests_admin_cases.php';
require __DIR__.'/dept_cases.php';
require __DIR__.'/users_roles_cases.php';
require __DIR__.'/notifications_cases.php';
require __DIR__.'/receipts_cases.php';

$log=preg_replace('/^.*Module "openssl" is already loaded.*$/m','',@file_get_contents("$tmp/server.log")?:''); /* avertissement du php.ini XAMPP, hors application */ ok(!preg_match('/(PHP (Warning|Notice|Deprecated|Fatal))/',$log),'aucune erreur PHP dans le journal du serveur');
echo "\n$pass réussi(s), $fail échec(s)\n"; if($fails) echo ' - '.implode("\n - ",$fails)."\n";
exit($fail?1:0);
