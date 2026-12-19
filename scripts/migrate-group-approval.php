<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/group-approval-schema.php';
$name=env('DB_NAME');
if(!preg_match('/^[a-zA-Z0-9_]+$/',$name))throw new RuntimeException('Invalid database name');
$db=new PDO('mysql:host='.env('DB_HOST').';port='.env('DB_PORT').';dbname='.$name.';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
upgradeGroupApproval($db);
echo "Group approval schema ready. Existing reports preserved.\n";

