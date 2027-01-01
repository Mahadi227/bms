<?php // Usage : php bin/create_admin.php "Nom" email@domaine.ne
if(PHP_SAPI!=='cli'||$argc<3) exit("Usage : php bin/create_admin.php \"Nom\" email\n");
require __DIR__.'/../app/bootstrap.php';
echo "Mot de passe (10 caractères min., visible à la saisie) : "; $pw=trim((string)fgets(STDIN));
if(strlen($pw)<10) exit("Trop court.\n");
q("INSERT INTO users(agency_id,role_id,name,email,password_hash) SELECT 1,id,?,?,? FROM roles WHERE code='super_admin'",[$argv[1],mb_strtolower($argv[2]),password_hash($pw,PASSWORD_DEFAULT)]);
echo "Administrateur créé.\n";
