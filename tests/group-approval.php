<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/scripts/duplicate-schema.php';
require ROOT.'/scripts/group-approval-schema.php';
use Core\Database as DB;use Services\Workflow as W;use Services\GroupApproval as G;use Models\Report;use Services\Duplicates;

if(($argv[1]??'')==='--group-worker'){
    $config=json_decode(stream_get_contents(STDIN),true);
    foreach($config['env'] as $key=>$value)$_ENV[$key]=$value;
    $start=microtime(true);
    while(!is_file($config['barrier'])){if(microtime(true)-$start>8)throw new RuntimeException('Worker barrier timed out');usleep(5000);}
    try{(new G())->approve($config['admin'],$config['request']);echo json_encode(['status'=>200]);}
    catch(Core\HttpError $e){echo json_encode(['status'=>$e->getCode()]);}
    exit;
}
$count=0;
function checkGroup(bool $ok,string $message):void{global $count;if(!$ok)throw new RuntimeException($message);$count++;echo "PASS $message\n";}
function rejectsGroup(callable $fn,int $status,string $message):void{try{$fn();}catch(Core\HttpError $e){checkGroup($e->getCode()===$status,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
$name='uit_fixed_test_'.bin2hex(random_bytes(6));
$root=new PDO('mysql:host='.env('DB_HOST').';port='.env('DB_PORT').';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$_ENV['DB_NAME']=$name;$_ENV['DB_USER']=env('DB_SETUP_USER','root');$_ENV['DB_PASSWORD']=env('DB_SETUP_PASSWORD');$_ENV['AI_LOCAL_TOKEN']=bin2hex(random_bytes(32));
try{
 $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");$root->exec("USE `$name`");$root->exec(file_get_contents(ROOT.'/database/schema.sql'));upgradeDuplicates($root);upgradeGroupApproval($root);upgradeGroupApproval($root);
 checkGroup(true,'group migration is repeatable');
 $dep=DB::insert('departments',['name'=>'QA']);$cat=DB::insert('categories',['name'=>'Máy lạnh']);$cat2=DB::insert('categories',['name'=>'Mạng']);$building=DB::insert('buildings',['name'=>'Tòa thử']);$room=DB::insert('locations',['name'=>'B1.10','building_id'=>$building]);$room2=DB::insert('locations',['name'=>'B1.11','building_id'=>$building]);
 $users=[];foreach(['ADMIN','ADMIN','STUDENT','STUDENT','STUDENT','TECH_STAFF'] as $i=>$role){$id=DB::insert('users',['email'=>"group$i@gm.uit.edu.vn",'full_name'=>'User '.$i,'password'=>'unused','role'=>$role,'department_id'=>$role==='TECH_STAFF'?$dep:null]);$users[]=DB::one('SELECT * FROM users WHERE id=?',[$id]);}
 [$admin,$otherAdmin,$a,$b,$follower,$staff]=$users;$service=new G();
 $payload=['building_id'=>$building,'location_id'=>$room,'category_id'=>$cat,'title'=>'Máy lạnh hư','description'=>'Máy lạnh bật nguồn nhưng không làm mát.'];
 $make=function(int $n=5)use($a,$b,$payload){$ids=[];for($i=0;$i<$n;$i++)$ids[]=W::create($i===2?$a:$b,$i===2?[...$payload,'title'=>'PRIVATE ROOT TITLE','description'=>'PRIVATE ROOT DESCRIPTION']:$payload);return $ids;};
 $rows=fn($ids)=>DB::all('SELECT * FROM incident_reports WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id',$ids);
 $pending=fn($ids)=>count(array_filter($rows($ids),fn($r)=>$r['status']==='PENDING'&&$r['duplicate_of_report_id']===null))===count($ids);
 $ids=$make();$rep=$ids[2];$token=G::token($rows($ids),$admin);
 $request=['group_token'=>$token,'representative_id'=>$rep,'urgency'=>'HIGH','reason'=>'Cùng sự cố thực tế'];
 rejectsGroup(fn()=>$service->approve($b,$request),403,'student cannot approve group');
 rejectsGroup(fn()=>$service->approve($otherAdmin,$request),403,'snapshot is bound to admin');
 rejectsGroup(fn()=>$service->approve($admin,[...$request,'urgency'=>'']),422,'urgency required');
 rejectsGroup(fn()=>$service->approve($admin,[...$request,'representative_id'=>999999]),422,'representative must be signed member');
 rejectsGroup(fn()=>$service->approve($admin,[...$request,'group_token'=>$token.'bad']),403,'tampered snapshot rejected');
 [$body,$sig]=explode('.',$token);$decoded=json_decode(base64_decode(strtr($body,'-_','+/')),true);$decoded['expires']=time()-1;$body=rtrim(strtr(base64_encode(json_encode($decoded)),'+/','-_'),'=');
 $expired=$body.'.'.hash_hmac('sha256',$body,env('AI_LOCAL_TOKEN'));
 rejectsGroup(fn()=>$service->approve($admin,[...$request,'group_token'=>$expired]),409,'expired snapshot rejected');
 checkGroup($pending($ids),'failed validation leaves all members pending');
 DB::query('UPDATE incident_reports SET title=? WHERE id=?',['Changed title',$ids[0]]);
 rejectsGroup(fn()=>$service->approve($admin,$request),409,'content change invalidates snapshot even within same second');
 $request['group_token']=G::token($rows($ids),$admin);
 // Force a failure late in the transaction to prove all-or-nothing behavior.
 $last=$ids[4];$root->exec("CREATE TRIGGER fail_group_history BEFORE INSERT ON histories FOR EACH ROW BEGIN IF NEW.report_id=$last AND NEW.action='GROUPED_AS_DUPLICATE' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='QA rollback'; END IF; END");
 try{$service->approve($admin,$request);throw new RuntimeException('Expected transaction failure');}catch(PDOException $e){checkGroup(true,'late database error propagated');}
 checkGroup($pending($ids),'late failure rolls back all statuses and links');
 checkGroup((int)DB::one('SELECT COUNT(*) n FROM incidents')['n']===0,'late failure rolls back representative incident');
 checkGroup((int)DB::one("SELECT COUNT(*) n FROM histories WHERE action='GROUPED_AS_DUPLICATE'")['n']===0,'late failure rolls back histories');
 checkGroup(!DB::one("SELECT id FROM notifications WHERE type='APPROVED'"),'Failed approval also rolls back notices');
 $root->exec('DROP TRIGGER fail_group_history');
 $otherRoom=W::create($b,[...$payload,'location_id'=>$room2]);
 $badIds=[$ids[0],$otherRoom];
 rejectsGroup(fn()=>$service->approve($admin,['group_token'=>G::token($rows($badIds),$admin),'representative_id'=>$ids[0],'urgency'=>'HIGH']),409,'different room cannot be grouped');
 $otherCat=W::create($b,[...$payload,'category_id'=>$cat2]);$badIds=[$ids[0],$otherCat];
 rejectsGroup(fn()=>$service->approve($admin,['group_token'=>G::token($rows($badIds),$admin),'representative_id'=>$ids[0],'urgency'=>'HIGH']),409,'different category cannot be grouped');
 // A follower of a child keeps safe tracking after grouping.
 $child=$ids[1];$raw=DB::one('SELECT * FROM incident_reports WHERE id=?',[$child]);$raw['incident_status']=null;$raw['resolved_at']=null;
 (new Duplicates())->confirm($follower,$child,[...$payload,'expected_version'=>Duplicates::version($raw)]);
 DB::insert('media',['public_id'=>'private-root','url'=>'https://example.test/root-private.jpg','user_id'=>$a['id'],'report_id'=>$rep]);
 DB::insert('media',['public_id'=>'child-photo','url'=>'https://example.test/child.jpg','user_id'=>$b['id'],'report_id'=>$child]);
 $result=$service->approve($admin,$request);
 checkGroup($result['representative_id']===$rep&&count($result['grouped_report_ids'])===4,'approve returns one representative and four linked reports');
 checkGroup((int)DB::one('SELECT COUNT(*) n FROM incidents')['n']===1,'exactly one incident created');
 foreach($rows($ids) as $r)checkGroup($r['id']===$rep?$r['status']==='APPROVED'&&$r['duplicate_of_report_id']===null:$r['status']==='DUPLICATE'&&(int)$r['duplicate_of_report_id']===$rep,'correct lifecycle for member '.$r['id']);
 checkGroup((int)DB::one("SELECT COUNT(*) n FROM histories WHERE action='GROUPED_AS_DUPLICATE'")['n']===4,'all children keep grouping audit history');
 rejectsGroup(fn()=>$service->approve($admin,$request),409,'replay cannot create second incident');
 $childData=Report::detail($b,$child);
 checkGroup((int)$childData['incident_id']===$result['incident_id'],'child follows representative incident');
 checkGroup(!str_contains(json_encode($childData),'PRIVATE ROOT')&&!str_contains(json_encode($childData),'root-private.jpg'),'child does not expose representative raw report or original photos');
 checkGroup($childData['media'][0]['url']==='https://example.test/child.jpg','child retains own photo');
 rejectsGroup(fn()=>Report::detail($b,$rep),403,'link does not grant access to representative report');
 $mine=(new Duplicates())->mine($follower,[]);
 checkGroup($mine['items'][0]['report']['report_status']==='DUPLICATE'&&$mine['items'][0]['report']['status']==='PENDING_ASSIGNMENT','existing follower tracks shared incident safely');
 W::assign($admin,$result['incident_id'],['department_id'=>$dep,'assignee_id'=>$staff['id']]);W::staff($staff,$result['incident_id'],'accept',[]);
 W::staff($staff,$result['incident_id'],'progress',['content'=>'Đang kiểm tra máy lạnh.']);
 $childData=Report::detail($b,$child);
 checkGroup($childData['incident_status']==='IN_PROGRESS'&&count($childData['notes'])===1,'child sees common progress notes');
 checkGroup(Report::listing($staff,[])['total']===1,'technician receives only one work item');
 checkGroup(Report::listing($admin,['view'=>'incidents'])['total']===1,'dispatch queue does not duplicate shared incident');
 checkGroup(Report::listing($admin,['status'=>'OPEN_WORK'])['total']===1,'admin work drilldown counts only representative');
 checkGroup(Report::listing($b,['status'=>'OPEN_WORK'])['total']===4,'student work filter includes own linked reports');
 checkGroup(Report::listing($admin,['status'=>'DUPLICATE'])['total']===4,'linked reports remain searchable by duplicate status');
 W::staff($staff,$result['incident_id'],'resolve',['resolution_note'=>'Máy lạnh đã hoạt động trở lại.']);
 $childData=Report::detail($b,$child);
 checkGroup($childData['status']==='DUPLICATE'&&$childData['incident_status']==='RESOLVED'&&$childData['resolution']!==null,'child follows completed result while keeping duplicate lifecycle');
 checkGroup((new Duplicates())->mine($follower,[])['items'][0]['report']['status']==='RESOLVED','confirmation follower sees common resolution status');
 $linked=DB::all("SELECT * FROM notifications WHERE type='RESOLVED' AND user_id=?",[$b['id']]);
 checkGroup(count($linked)===1 && in_array($linked[0]['report_id'],$ids) && $linked[0]['report_id']!==$rep && !str_contains($linked[0]['message'],'xác nhận'),'One linked notice with own link and no review prompt');
 checkGroup(DB::one("SELECT target FROM notifications WHERE type='RESOLVED' AND user_id=?",[$follower['id']])['target']==='confirmations','Follower receives safe tracking link');
 DB::query('UPDATE incidents SET review_due_at=NOW()+INTERVAL 1 HOUR WHERE id=?',[$result['incident_id']]);
 Services\Notifications::reminders();
 checkGroup(array_column(DB::all("SELECT user_id FROM notifications WHERE type='REVIEW_DUE'"),'user_id')===[$a['id']],'Only representative receives review reminder');
 $stats=(new Services\Statistics())->get(['days'=>'0']);
 checkGroup(array_sum(array_column($stats['incidents'],'count'))===1,'statistics count one incident for group');
 checkGroup(array_sum(array_column($stats['reports'],'count'))===7,'statistics preserve total original reports');
 checkGroup(array_sum(array_column($stats['trend'],'duplicate'))===4,'trend records duplicate lifecycle explicitly');
 $staleIds=$make(2);$stale=['group_token'=>G::token($rows($staleIds),$admin),'representative_id'=>$staleIds[0],'urgency'=>'MEDIUM'];
 W::cancel($b,$staleIds[1],['reason'=>'Không còn cần']);
 rejectsGroup(fn()=>$service->approve($admin,$stale),409,'cancelled group member invalidates approval');
 checkGroup(DB::one('SELECT status FROM incident_reports WHERE id=?',[$staleIds[0]])['status']==='PENDING','stale group leaves other report untouched');

 $raceIds=$make(2);
 $raceRequest=['group_token'=>G::token($rows($raceIds),$admin),'representative_id'=>$raceIds[0],'urgency'=>'HIGH'];
 $barrier=tempnam(sys_get_temp_dir(),'uit-group-race-');unlink($barrier);
 $config=['env'=>['DB_NAME'=>$name,'DB_USER'=>env('DB_USER'),'DB_PASSWORD'=>env('DB_PASSWORD'),'AI_LOCAL_TOKEN'=>env('AI_LOCAL_TOKEN')],'admin'=>$admin,'request'=>$raceRequest,'barrier'=>$barrier];
 $workers=[];
 try{
  for($i=0;$i<2;$i++){
   $process=proc_open([PHP_BINARY,__FILE__,'--group-worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,ROOT);
   if(!is_resource($process))throw new RuntimeException('Cannot start concurrency worker');
   fwrite($pipes[0],json_encode($config));fclose($pipes[0]);$workers[]=[$process,$pipes];
  }
  touch($barrier);$statuses=[];
  foreach($workers as [$process,$pipes]){
   $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
   if($code!==0)throw new RuntimeException('Concurrency worker failed: '.$error);
   $statuses[]=json_decode($output,true)['status'];
  }
  sort($statuses);checkGroup($statuses===[200,409],'parallel approvals produce one success and one state conflict');
  $raceMarks=implode(',',array_fill(0,count($raceIds),'?'));
  checkGroup((int)DB::one("SELECT COUNT(*) n FROM incidents WHERE report_id IN ($raceMarks)",$raceIds)['n']===1,'parallel approvals create exactly one shared incident');
 }finally{if(is_file($barrier))unlink($barrier);}
 echo "Group approval checks passed: $count\n";
}finally{$root->exec("DROP DATABASE IF EXISTS `$name`");}

