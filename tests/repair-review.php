<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Core\Database as DB;
use Models\User;
use Models\Report;
use Services\Workflow as W;
use Services\Administration;
$name='uit_fixed_test_'.bin2hex(random_bytes(6));
$root=new PDO('mysql:host='.env('DB_HOST').';port='.env('DB_PORT').';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$_ENV['DB_NAME']=$name;$_ENV['DB_USER']=env('DB_SETUP_USER','root');$_ENV['DB_PASSWORD']=env('DB_SETUP_PASSWORD');
use Services\RepairReview as R;
require ROOT.'/scripts/repair-review-schema.php';
if(($argv[1]??'')==='--group-worker'){
    $config=json_decode(stream_get_contents(STDIN),true);
    foreach($config['env'] as $key=>$value)$_ENV[$key]=$value;
    $start=microtime(true);
    while(!is_file($config['barrier'])){if(microtime(true)-$start>8)throw new RuntimeException('Worker barrier timed out');usleep(5000);}
    try{R::decide($config['actor'],$config['iid'],$config['action'],$config['request']);echo json_encode(['status'=>200]);}
    catch(Core\HttpError $e){echo json_encode(['status'=>$e->getCode()]);}
    exit;
}
$count=0;
function check(bool $test,string $message):void{global $count;if(!$test)throw new RuntimeException($message);$count++;echo "PASS $message\n";}
function rejects(callable $fn,int $code,string $message):void{try{$fn();}catch(Core\HttpError $e){check($e->getCode()===$code,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
try {
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$root->exec("USE `$name`");$root->exec(file_get_contents(ROOT.'/database/schema.sql'));
    $dep=DB::insert('departments',['name'=>'Test department']);$dep2=DB::insert('departments',['name'=>'Other department']);
    $users=[];foreach(['STUDENT','ADMIN','TECH_STAFF','STUDENT','TECH_STAFF'] as $index=>$role){$id=DB::insert('users',['email'=>"test$index@gm.uit.edu.vn",'full_name'=>"Test $index",'password'=>password_hash('TestPass123',PASSWORD_BCRYPT),'role'=>$role,'department_id'=>$role==='TECH_STAFF'?$dep:null]);$users[]=DB::one('SELECT * FROM users WHERE id=?',[$id]);}
    [$student,$admin,$staff,$other,$staff2]=$users;$bid=DB::insert('buildings',['name'=>'Test building']);$loc=DB::insert('locations',['name'=>'A101','building_id'=>$bid]);$cat=DB::insert('categories',['name'=>'Projector']);
    $payload=['building_id'=>$bid,'location_id'=>$loc,'category_id'=>$cat,'title'=>'Projector unavailable','description'=>'The projector does not turn on','urgency'=>'HIGH'];
    upgradeRepairReview($root);
    upgradeRepairReview($root);
    $repair=function($iid,$tech) {
        W::staff($tech,$iid,'accept',[]);
        W::staff($tech,$iid,'resolve',['resolution_note'=>'Test repair completed']);
        return ['resolution_id'=>DB::one('SELECT MAX(id) rid FROM incident_resolutions WHERE incident_id=?',[$iid])['rid']];
    };
    $make=function() use ($student,$payload,$admin,$staff,$dep,$repair) {
        $id=W::create($student,$payload);
        W::review($admin,$id,['action'=>'APPROVE']);
        $iid=DB::one('SELECT id FROM incidents WHERE report_id=?',[$id])['id'];
        W::assign($admin,$iid,['assignee_id'=>$staff['id'],'department_id'=>$dep]);
        return [$id,$iid,$repair($iid,$staff)];
    };
    [$id,$iid,$snapshot]=$make();
    $reason=['reason'=>'Vẫn chưa hoạt động'];
    $detail=fn()=>Report::detail($student,$id);
    check($detail()['review_due_at'] && $detail()['incident_status']==='RESOLVED','Review deadline set');
    rejects(fn()=>R::decide($other,$iid,'confirm-repair',$snapshot),403,'Other student cannot confirm');
    rejects(fn()=>R::decide($admin,$iid,'confirm-repair',$snapshot),403,'Admin cannot impersonate reporter');
    rejects(fn()=>R::decide($student,$iid,'force-close',$snapshot+$reason),403,'No student override');
    rejects(fn()=>R::decide($admin,$iid,'force-close',$snapshot),422,'Force close requires reason');
    rejects(fn()=>R::decide($student,$iid,'reopen',$snapshot+['reason'=>'Chưa']),422,'Short reason');
    foreach([0,6,2.5,true,'05'] as $rating)
        rejects(fn()=>R::decide($student,$iid,'confirm-repair',$snapshot+['rating'=>$rating]),422,'Invalid stars');
    rejects(fn()=>R::decide($student,$iid,'reopen',$snapshot+$reason+['rating'=>2]),422,'No rating on objection');
    $photo=DB::insert('media',['public_id'=>'repair-photo','url'=>'https://example.test/image','user_id'=>$student['id']]);
    rejects(fn()=>R::decide($student,$iid,'reopen',$snapshot+$reason+['media_ids'=>[$photo,999]]),422,'Invalid media rollback');
    check(!$detail()['resolution']['reopen_reason'],'No partial feedback');
    R::decide($student,$iid,'reopen',$snapshot+$reason+['media_ids'=>[$photo]]);
    check($detail()['incident_status']==='ASSIGNED' && $detail()['assignee_id']===$staff['id'],'Same technician assigned again');
    check(count($detail()['resolution']['feedback_media'])===1,'Feedback photo linked');
    rejects(fn()=>W::create($student,$payload+['media_ids'=>[$photo]]),422,'Cannot reuse evidence');
    $child=W::create($other,$payload);
    DB::query("UPDATE incident_reports SET status='DUPLICATE',duplicate_of_report_id=? WHERE id=?",[$id,$child]);
    $shared=Report::detail($other,$child);
    check(!isset($shared['resolution']['reopen_reason']) && !isset($shared['resolution']['feedback_media']),'Child cannot see private feedback');
    $next=$repair($iid,$staff);
    rejects(fn()=>R::decide($other,$iid,'reopen',$next+$reason),403,'Child cannot reopen');
    rejects(fn()=>R::decide($student,$iid,'confirm-repair',$snapshot),409,'Stale repair version');
    R::decide($student,$iid,'reopen',$next+$reason);
    $third=$repair($iid,$staff);
    R::decide($student,$iid,'reopen',$third+$reason);
    check((int)DB::one("SELECT COUNT(*) n FROM notifications WHERE type='REVIEW_REQUIRED' AND user_id=?",[$admin['id']])['n']===1,'Admin notified when reopen limit exceeded');
    check($detail()['needs_review'] && !$detail()['review_due_at'] && count($detail()['resolutions'])===3,'Third objection escalated with all repairs retained');
    rejects(fn()=>R::decide($student,$iid,'confirm-repair',$third),409,'Escalated review frozen');
    rejects(fn()=>R::decide($admin,$iid,'force-close',$third+$reason),409,'Stale admin decision blocked');
    check(Report::listing($admin,['status'=>'REVIEW_REQUIRED'])['total']===1,'Admin review filter');
    W::assign($admin,$iid,$third+['assignee_id'=>$staff2['id'],'department_id'=>$dep,'expected_status'=>'RESOLVED']);
    check(!$detail()['needs_review'] && $detail()['assignee_id']===$staff2['id'],'Admin reassigns escalated job');
    $last=$repair($iid,$staff2);
    R::decide($student,$iid,'confirm-repair',$last+['rating'=>'5']);
    check($detail()['resolution']['rating']===5 && $detail()['incident_status']==='CLOSED' && $detail()['status']==='APPROVED','Rated and closed, report approved');
    foreach ([$admin,$staff2] as $viewer) {
        check(Report::detail($viewer,$id)['resolution']['rating']===5,'Reviewer score visible on detail');
        check(Report::listing($viewer,['status'=>'CLOSED'])['items'][0]['repair_rating']===5,'Reviewer score visible in list');
    }
    check(Report::detail($other,$child)['repair_rating']===null,'No rating exposed to duplicate reporter');
    check(Report::detail($other,$child)['incident_status']==='CLOSED','Shared status updated');
    rejects(fn()=>R::decide($student,$iid,'reopen',$last+$reason),409,'Closed cannot reopen');
    [$id,$iid,$snapshot]=$make();
    R::decide($admin,$iid,'force-close',$snapshot+$reason);
    check(Report::detail($student,$id)['histories'][0]['action']==='FORCE_CLOSED','Admin closure logged');
    [$id,$iid,$snapshot]=$make();
    R::decide($student,$iid,'confirm-repair',$snapshot);
    check(Report::detail($student,$id)['resolution']['rating']===null,'Stars optional');
    $scores=fn()=>array_column((new Services\Statistics)->get(['days'=>7])['technician_ratings'],null,'id');
    check($scores()[$staff['id']]['average_rating']===null,'Unrated and reopened repairs do not lower the score');
    check($scores()[$staff2['id']]['rating_count']===1,'Only the final technician gets credit once');
    foreach ([3,4] as $stars) {
        [$id,$iid,$snapshot]=$make();
        R::decide($student,$iid,'confirm-repair',$snapshot+['rating'=>$stars]);
    }
    $score=$scores()[$staff['id']];
    check((float)$score['average_rating']===3.5 && $score['rating_count']===2,'Mean excludes unrated reports');
    DB::query('UPDATE incident_reports SET created_at=DATE_SUB(NOW(),INTERVAL 10 DAY) WHERE id=?',[$id]);
    check((float)$scores()[$staff['id']]['average_rating']===3.0,'Dashboard date filter applies to ratings');
    [$id,$iid,$snapshot]=$make();
    DB::query('UPDATE incidents SET review_due_at=NOW() WHERE id=?',[$iid]);
    rejects(fn()=>R::decide($student,$iid,'reopen',$snapshot+$reason),409,'Expired response rejected');
    R::expire();
    $events=array_values(array_filter(Report::detail($student,$id)['histories'],fn($h)=>$h['action']==='AUTO_CLOSED'));
    check(count($events)===1 && $events[0]['actor_name']==='Hệ thống','Exactly one system auto-close');
    [$id,$iid,$snapshot]=$make();

 $barrier=tempnam(sys_get_temp_dir(),'uit-group-race-');unlink($barrier);
 $config=['env'=>['DB_NAME'=>$name,'DB_USER'=>env('DB_USER'),'DB_PASSWORD'=>env('DB_PASSWORD'),'AI_LOCAL_TOKEN'=>env('AI_LOCAL_TOKEN')],'iid'=>$iid,'request'=>$snapshot+$reason,'barrier'=>$barrier];
 $workers=[];
 try{
  for($i=0;$i<2;$i++){
   $process=proc_open([PHP_BINARY,__FILE__,'--group-worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,ROOT);
   if(!is_resource($process))throw new RuntimeException('Cannot start concurrency worker');
   $config["actor"]=$i?$admin:$student;
   $config["action"]=$i?"force-close":"reopen";
   fwrite($pipes[0],json_encode($config));fclose($pipes[0]);$workers[]=[$process,$pipes];
  }
  touch($barrier);$statuses=[];
  foreach($workers as [$process,$pipes]){
   $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
   if($code!==0)throw new RuntimeException('Concurrency worker failed: '.$error);
   $statuses[]=json_decode($output,true)['status'];
  }
  sort($statuses);check($statuses===[200,409],'Concurrent objection and force close produce one success and one state conflict');
 } finally { if(is_file($barrier))unlink($barrier); }
    echo "OK: $count checks\n";
} finally {
    if(preg_match('/^uit_fixed_test_[a-f0-9]{12}$/',$name))$root->exec("DROP DATABASE IF EXISTS `$name`");
}
