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
$count=0;
function check(bool $test,string $message):void{global $count;if(!$test)throw new RuntimeException($message);$count++;echo "PASS $message\n";}
function rejects(callable $fn,int $code,string $message):void{try{$fn();}catch(Core\HttpError $e){check($e->getCode()===$code,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
try {
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$root->exec("USE `$name`");$root->exec(file_get_contents(ROOT.'/database/schema.sql'));
    $dep=DB::insert('departments',['name'=>'Test department']);$dep2=DB::insert('departments',['name'=>'Other department']);
    $users=[];foreach(['STUDENT','ADMIN','TECH_STAFF','STUDENT','TECH_STAFF'] as $index=>$role){$id=DB::insert('users',['email'=>"test$index@gm.uit.edu.vn",'full_name'=>"Test $index",'password'=>password_hash('TestPass123',PASSWORD_BCRYPT),'role'=>$role,'department_id'=>$role==='TECH_STAFF'?$dep:null]);$users[]=DB::one('SELECT * FROM users WHERE id=?',[$id]);}
    [$student,$admin,$staff,$other,$staff2]=$users;$bid=DB::insert('buildings',['name'=>'Test building']);$loc=DB::insert('locations',['name'=>'A101','building_id'=>$bid]);$cat=DB::insert('categories',['name'=>'Projector']);
    $payload=['building_id'=>$bid,'location_id'=>$loc,'category_id'=>$cat,'title'=>'Projector unavailable','description'=>'The projector does not turn on','urgency'=>'HIGH'];
    User::password('Đồán12345');check(User::email(' TEST@GM.UIT.EDU.VN ')==='test@gm.uit.edu.vn','UIT email normalization');
    rejects(fn()=>User::email('x@example.com'),422,'Reject non-UIT email');rejects(fn()=>User::password('abc'),422,'Reject weak password');
    $id=W::create($student,$payload);check(DB::one('SELECT status FROM incident_reports WHERE id=?',[$id])['status']==='PENDING','Create pending report');
    check(count(Report::listing($other,[])['items'])===0,'Student isolation in list');rejects(fn()=>Report::detail($other,$id),403,'Student cannot read another report');
    rejects(fn()=>W::create($student,[...$payload,'building_id'=>999]),422,'Reject mismatched building');
    rejects(fn()=>W::create($student,[...$payload,'observed_at'=>'2099-01-01']),422,'Reject future observation');
    $before=DB::one('SELECT COUNT(*) n FROM incident_reports')['n'];rejects(fn()=>W::create($student,[...$payload,'media_ids'=>[999]]),422,'Reject invalid media');check(DB::one('SELECT COUNT(*) n FROM incident_reports')['n']===$before,'Failed media attachment rolls back report');
    rejects(fn()=>W::review($admin,$id,['action'=>'REJECT']),422,'Reject requires reason');
    W::review($admin,$id,['action'=>'APPROVE']);$incident=DB::one('SELECT * FROM incidents WHERE report_id=?',[$id]);check($incident['status']==='PENDING_ASSIGNMENT','Approval creates incident');
    rejects(fn()=>W::review($admin,$id,['action'=>'APPROVE']),409,'Duplicate approval prevented');
    rejects(fn()=>W::cancel($student,$id,['reason'=>'Cancel test']),409,'Cannot cancel approved report');
    rejects(fn()=>W::assign($admin,$incident['id'],['assignee_id'=>$staff['id'],'department_id'=>$dep2]),422,'Assignee department validated');
    W::assign($admin,$incident['id'],['assignee_id'=>$staff['id'],'department_id'=>$dep]);
    check(DB::one('SELECT status FROM incidents WHERE id=?',[$incident['id']])['status']==='ASSIGNED','Assignment changes state');
    rejects(fn()=>W::staff($staff2,$incident['id'],'accept',[]),403,'Unassigned technician cannot act');
    rejects(fn()=>W::staff($staff,$incident['id'],'resolve',['resolution_note'=>'Fixed projector']),409,'Cannot resolve before accepting');
    W::staff($staff,$incident['id'],'accept',[]);W::staff($staff,$incident['id'],'progress',['content'=>'Inspecting cables']);
    check(count(DB::all('SELECT * FROM incident_progress_notes'))===1,'Progress recorded');
    rejects(fn()=>(new Administration)->handle('staff',$staff['id'],'POST',['full_name'=>'Test Staff','email'=>$staff['email'],'department_id'=>$dep2,'is_active'=>1]),409,'Cannot move busy technician department');
    W::assign($admin,$incident['id'],['assignee_id'=>$staff2['id'],'department_id'=>$dep]);
    rejects(fn()=>W::staff($staff,$incident['id'],'accept',[]),403,'Previous assignee loses access after reassignment');
    check(DB::one('SELECT COUNT(*) n FROM incident_assignments WHERE is_current=1')['n']===1,'Exactly one current assignment');
    W::staff($staff2,$incident['id'],'accept',[]);W::staff($staff2,$incident['id'],'resolve',['resolution_note'=>'Replaced HDMI cable']);
    check(DB::one('SELECT status FROM incidents WHERE id=?',[$incident['id']])['status']==='RESOLVED','Resolution completed');
    rejects(fn()=>W::staff($staff2,$incident['id'],'resolve',['resolution_note'=>'Duplicate attempt']),409,'Duplicate resolution prevented');
    rejects(fn()=>W::assign($admin,$incident['id'],['assignee_id'=>$staff['id'],'department_id'=>$dep]),409,'Resolved incident cannot be reassigned');
    $cancel=W::create($student,$payload);W::cancel($student,$cancel,['reason'=>'Reported by mistake']);check(DB::one('SELECT status FROM incident_reports WHERE id=?',[$cancel])['status']==='CANCELLED','Pending cancellation');
    $reject=W::create($student,$payload);W::review($admin,$reject,['action'=>'REJECT','reason'=>'Insufficient information']);check(!DB::one('SELECT id FROM incidents WHERE report_id=?',[$reject]),'Rejected report creates no incident');
    $stats=(new Services\Statistics)->get(['days'=>'7']);check(count($stats['trend'])===7,'Statistics fills zero daily buckets');check(array_sum(array_column($stats['reports'],'count'))===3,'Statistics totals');
    rejects(fn()=>(new Administration)->handle('categories',$cat,'POST',['action'=>'delete']),422,'Active category cannot be deleted');
    (new Administration)->handle('categories',$cat,'POST',['name'=>'Projector','description'=>'','is_active'=>0]);rejects(fn()=>(new Administration)->handle('categories',$cat,'POST',['action'=>'delete']),409,'Referenced category cannot be deleted');
    echo "OK: $count checks\n";
} finally {
    if(preg_match('/^uit_fixed_test_[a-f0-9]{12}$/',$name))$root->exec("DROP DATABASE IF EXISTS `$name`");
}
