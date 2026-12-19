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
use Services\Notifications as N;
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
    $root->exec(file_get_contents(ROOT.'/database/notifications.sql'));
    $alerts=fn($u,$type)=>DB::all('SELECT * FROM notifications WHERE user_id=? AND type=? ORDER BY id DESC',[$u['id'],$type]);
    $root->exec("CREATE TRIGGER fail_alert BEFORE INSERT ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    try { W::create($student,$payload); throw new RuntimeException('Expected notification failure'); }
    catch(PDOException $e){check(!DB::one('SELECT id FROM incident_reports'),'Alert failure rolls back workflow');}
    $root->exec('DROP TRIGGER fail_alert');
    $id=W::create($student,[...$payload,'urgency'=>'CRITICAL']);
    $notice=N::inbox($admin,1);
    check($notice['unread']===1 && $notice['items'][0]['priority']==='URGENT','One critical alert for admin');
    rejects(fn()=>N::read($student['id'],$notice['latest']),404,'Cannot read another inbox');
    N::read($admin['id'],$notice['latest']);
    check(N::inbox($admin,1)['unread']===0 && Report::detail($admin,$id)['status']==='PENDING','Read never changes report');
    W::review($admin,$id,['action'=>'REJECT','reason'=>'Invalid room']);
    check(str_contains($alerts($student,'REJECTED')[0]['message'],'Invalid room'),'Rejection reason');
    $id=W::create($student,$payload);
    N::readAll($admin['id'],$notice['latest']);
    check(N::inbox($admin,1)['unread']===1,'Mark-all does not swallow newer messages');
    W::review($admin,$id,['action'=>'APPROVE']);
    $iid=Report::detail($admin,$id)['incident_id'];
    $params=['department_id'=>$dep,'deadline'=>date('Y-m-d H:i:s',time()+7200)];
    W::assign($admin,$iid,$params+['assignee_id'=>$staff['id']]);
    N::reminders();N::reminders();
    check(count($alerts($staff,'DUE_SOON'))===1,'Soon reminder once');
    W::assign($admin,$iid,$params+['assignee_id'=>$staff2['id']]);
    check(count($alerts($staff,'TRANSFERRED'))===1 && count($alerts($staff2,'REASSIGNED'))===1,'Transfer notifies both staff');
    check(array_unique(array_column(N::inbox($staff,1)['items'],'target'))===['reports'],'Old assignee links do not grant access');
    DB::query('UPDATE incidents SET deadline=NOW() WHERE id=?',[$iid]);
    N::reminders();N::reminders();
    check(count($alerts($staff2,'OVERDUE'))===1 && count($alerts($admin,'OVERDUE'))===1,'Overdue notice once each');
    $snap=$repair($iid,$staff2);
    DB::query('UPDATE incidents SET review_due_at=NOW()+INTERVAL 1 HOUR WHERE id=?',[$iid]);
    N::reminders();N::reminders();
    check(count($alerts($student,'REVIEW_DUE'))===1,'Review reminder once');
    R::decide($student,$iid,'reopen',$snap+['reason'=>'Still not working']);
    check(count($alerts($admin,'REOPENED'))===1 && count($alerts($staff2,'REOPENED'))===1,'Reopen to staff and admin');
    $snap=$repair($iid,$staff2);
    R::decide($student,$iid,'confirm-repair',$snap+['rating'=>2]);
    check(count($alerts($admin,'LOW_RATING'))===1 && str_contains($alerts($staff2,'REPAIR_CONFIRMED')[0]['message'],'2/5'),'Low score and staff notice');
    [$id,$iid,$snap]=$make();
    R::decide($admin,$iid,'force-close',$snap+['reason'=>'Verified manually']);
    check(str_contains($alerts($student,'FORCE_CLOSED')[0]['message'],'Verified manually'),'Reason included');
    [$id,$iid,$snap]=$make();
    DB::query('UPDATE incidents SET review_due_at=NOW() WHERE id=?',[$iid]);
    N::reminders();N::reminders();
    check(count($alerts($student,'AUTO_CLOSED'))===1 && count($alerts($student,'REVIEW_DUE'))===1,'No reminder after closure');
    $box=N::inbox($student,1);
    check($box['pages']>1 && count($box['items'])===10 && N::inbox($student,2)['items'][0]['id']<$box['items'][9]['id'],'Inbox pagination');
    N::readAll($student['id'],$box['latest']);
    check(!N::inbox($student,1)['unread'] && N::inbox($admin,1)['unread']>0,'Mark-all scoped to user');
    echo "OK: $count notification checks\n";
} finally {
    if(preg_match('/^uit_fixed_test_[a-f0-9]{12}$/',$name))$root->exec("DROP DATABASE IF EXISTS `$name`");
}

