<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$admin=Core\Database::one("SELECT id,role FROM users WHERE role='ADMIN' AND is_active=1 ORDER BY id LIMIT 1");
if(!$admin)throw new RuntimeException('No active admin');
$last=0;$total=0;$embeddings=new Services\Embeddings();
while($rows=Core\Database::all('SELECT id,title,description FROM incident_reports WHERE id>? ORDER BY id LIMIT 10',[$last])){
 $success=false;
 for($attempt=0;$attempt<20;$attempt++){
  try{$embeddings->vectors($rows,$admin);$success=true;break;}catch(Throwable $e){fwrite(STDERR,"AI busy/unavailable; retrying batch.\n");sleep(2);}
 }
 if(!$success)throw new RuntimeException('Cannot index batch. Start/warm up AI service and rerun; existing hashes are reused.');
 $last=(int)$rows[count($rows)-1]['id'];$total+=count($rows);echo "Indexed $total reports; last ID $last\n";
}

