<?php
/* Rapport des numéros de téléphone (avant et après la migration 014) : formats invalides, doublons après normalisation,
   personnes à plusieurs profils. Lecture seule. Usage : php tools/phone_report.php [fichier.md]  (BMS_CONFIG pour une autre base) */
$cfg=require (getenv('BMS_CONFIG') ?: __DIR__.'/../config.php');
$pdo=new PDO($cfg['dsn'],$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require __DIR__.'/../app/phones.php';   // phone_normalize() : la même règle que l'application
$has=(bool)$pdo->query("SHOW TABLES LIKE 'person_phones'")->fetch();
$rows=[]; foreach($pdo->query("SELECT 'client' src,c.id,c.name,c.phone,a.name agency FROM customers c JOIN agencies a ON a.id=c.agency_id WHERE c.phone IS NOT NULL AND TRIM(c.phone)<>'' ORDER BY c.id") as $r) $rows[]=$r;
$visits=$pdo->query("SELECT COUNT(*) n,SUM(customer_id IS NULL) free FROM visits WHERE phone IS NOT NULL AND TRIM(phone)<>''")->fetch();
$invalid=[]; $by=[];
foreach($rows as $r){ $n=phone_normalize($r['phone']); if(!$n) $invalid[]=$r; else $by[$n][]=$r; }
$dups=array_filter($by,fn($g)=>count($g)>1);
$md="# Rapport des numéros de téléphone – ".date('d/m/Y H:i')."\n\nBase : `".preg_replace('/.*dbname=([^;]+).*/','$1',$cfg['dsn'])."` · migration 014 ".($has?'appliquée':'non appliquée')."\n\n";
$md.="| Indicateur | Valeur |\n|---|---|\n| Fiches clients avec téléphone | ".count($rows)." |\n| Numéros distincts après normalisation | ".count($by)." |\n| Formats invalides | ".count($invalid)." |\n| Numéros en doublon | ".count($dups)." (".array_sum(array_map('count',$dups))." fiches) |\n| Visites avec téléphone (dont sans fiche) | ".(int)$visits['n'].' ('.(int)$visits['free'].") |\n";
if($has){ $multi=$pdo->query("SELECT p.id,p.full_name,(SELECT COUNT(*) FROM customers c WHERE c.person_id=p.id) nc,(SELECT COUNT(*) FROM users u WHERE u.person_id=p.id) nu FROM persons p HAVING nc+nu>1")->fetchAll();
  $md.="| Personnes à plusieurs profils | ".count($multi)." |\n| Numéros centraux (principaux + secondaires) | ".$pdo->query('SELECT COUNT(*) FROM person_phones')->fetchColumn()." |\n"; }
$md.="\n## Doublons (même numéro normalisé)\n\n".($dups?'':"Aucun.\n");
foreach($dups as $n=>$g){ $md.="- **".phone_display($n)."** : ".implode(' ; ',array_map(fn($r)=>"fiche #{$r['id']} « {$r['name']} » ({$r['agency']}, saisi « {$r['phone']} »)",$g))."\n"; }
$md.="\n## Formats invalides\n\n".($invalid?'':"Aucun.\n");
foreach($invalid as $r) $md.="- fiche #{$r['id']} « {$r['name']} » ({$r['agency']}) : « {$r['phone']} »\n";
$md.="\n## Procédure de résolution\n\nAucune fiche n'est supprimée ni fusionnée automatiquement. Après la migration 014, ouvrez **Clients › Numéros à vérifier** (`?r=phone_conflicts`) :\n\n- même personne → « rattacher » (la fiche devient un profil de la personne qui porte le numéro) ;\n- personnes différentes → corriger le numéro de la fiche erronée ;\n- format invalide → corriger le numéro depuis la fiche.\n";
if(isset($argv[1])){ file_put_contents($argv[1],$md); echo "Rapport écrit : {$argv[1]}\n"; } else echo $md;
