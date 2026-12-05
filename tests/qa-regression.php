<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Core\Database as DB;
use Models\Report;
use Services\Statistics;
use Services\Administration;
use Services\Workflow as W;
$name='uit_fixed_test_'.bin2hex(random_bytes(6));
$root=new PDO('mysql:host='.env('DB_HOST').';port='.env('DB_PORT').';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$_ENV['DB_NAME']=$name;$_ENV['DB_USER']=env('DB_SETUP_USER','root');$_ENV['DB_PASSWORD']=env('DB_SETUP_PASSWORD');$checks=0;
function qa(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAIL '.$label);$checks++;echo "PASS $label\n";}
function deny(callable $fn,int $code,string $label):void{try{$fn();}catch(Core\HttpError $e){qa($e->getCode()===$code,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
try {
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$root->exec("USE `$name`");$root->exec(file_get_contents(ROOT.'/database/schema.sql'));
    $dep=DB::insert('departments',['name'=>'QA department']);$cat=DB::insert('categories',['name'=>'QA category']);$cat2=DB::insert('categories',['name'=>'Other category']);$building=DB::insert('buildings',['name'=>'QA A']);$building2=DB::insert('buildings',['name'=>'QA B']);$floor=DB::insert('floors',['name'=>'Tầng 1','building_id'=>$building]);$loc=DB::insert('locations',['name'=>'QA 101','building_id'=>$building,'floor_id'=>$floor]);
    $loc2=DB::insert('locations',['name'=>'QA 201','building_id'=>$building2]);
    $people=[];foreach(['STUDENT','ADMIN','TECH_STAFF','TECH_STAFF'] as $i=>$role){$uid=DB::insert('users',['email'=>"qa$i@gm.uit.edu.vn",'full_name'=>"QA $i",'password'=>password_hash('QaTest123!',PASSWORD_BCRYPT),'role'=>$role,'department_id'=>$role==='TECH_STAFF'?$dep:null]);$people[]=DB::one('SELECT * FROM users WHERE id=?',[$uid]);}
    [$student,$admin,$staff,$staff2]=$people;
    $fixtures=[[0,'PENDING'],[0,'APPROVED'],[0,'REJECTED'],[6,'APPROVED'],[7,'PENDING'],[29,'APPROVED'],[30,'PENDING'],[89,'APPROVED'],[90,'APPROVED'],[200,'CANCELLED']];
    $ids=[];foreach($fixtures as $j=>[$age,$status]){
        $ids[]=DB::insert('incident_reports',['student_id'=>$student['id'],'category_id'=>$j%2?$cat2:$cat,'building_id'=>$j%2?$building2:$building,'location_id'=>$j%2?$loc2:$loc,'title'=>"QA report $j",'description'=>'QA regression fixture description','status'=>$status,'urgency'=>$j===1?'CRITICAL':'LOW','created_at'=>date('Y-m-d 12:00:00',strtotime("-$age days"))]);
        if($status==='APPROVED')DB::insert('incidents',['report_id'=>end($ids),'urgency'=>$j===1?'CRITICAL':'LOW']);
    }
    $expected=[7=>['all'=>4,'active'=>3,'approved'=>2],30=>['all'=>6,'active'=>5,'approved'=>3],90=>['all'=>8,'active'=>7,'approved'=>4],0=>['all'=>10,'active'=>8,'approved'=>5]];
    foreach($expected as $days=>$scopes)foreach($scopes as $scope=>$count){
        $s=(new Statistics)->get(['days'=>(string)$days,'scope'=>$scope]);
        qa(array_sum(array_column($s['reports'],'count'))===$count,"$days/$scope summary count = $count");
        qa(array_sum(array_column($s['trend'],'total'))===$count,"$days/$scope trend matches summary");
        foreach(['buildings','categories','urgencies','locations'] as $group)qa(array_sum(array_column($s[$group],'count'))===$count,"$days/$scope $group matches summary");
        qa(Report::listing($admin,['scope'=>$scope,'from'=>$s['filters']['from'],'to'=>$s['filters']['to']])['total']===$count,"$days/$scope drilldown matches chart");
        foreach($s['trend'] as $bucket){$list=Report::listing($admin,['scope'=>$scope,'from'=>$bucket['from'],'to'=>$bucket['to']]);if($list['total']!=(int)$bucket['total'])throw new RuntimeException("Bucket drilldown mismatch $days/$scope/{$bucket['day']}");}
        qa(true,"$days/$scope every bucket drilldown matches");
        if($days===90)qa(count(array_filter($s['trend'],fn($b)=>date('N',strtotime($b['day']))!=1))===0,'Weekly buckets start on Monday');
        if($days===0)qa(count(array_filter($s['trend'],fn($b)=>substr($b['day'],-2)!=='01'))===0,'Monthly buckets start on first day');
    }
    DB::query('UPDATE categories SET is_active=0 WHERE id=?',[$cat]);DB::query('UPDATE buildings SET is_active=0 WHERE id=?',[$building]);
    $s=(new Statistics)->get(['days'=>'0']);qa(array_sum(array_column($s['categories'],'count'))===10,'Historical inactive categories retain counts');qa(array_sum(array_column($s['buildings'],'count'))===10,'Historical inactive buildings retain counts');
    DB::query('UPDATE categories SET is_active=1 WHERE id=?',[$cat]);DB::query('UPDATE buildings SET is_active=1 WHERE id=?',[$building]);
    qa(Report::listing($admin,['view'=>'incidents'])['items'][0]['id']===$ids[1],'Dispatch prioritizes older CRITICAL over newer LOW');
    qa(Report::listing($admin,['status'=>'APPROVED'])['total']===5,'Approved report filter includes reports with incidents');
    qa(Report::listing($admin,['page'=>999])['page']===1,'Clamp out-of-range pagination');
    qa(Report::listing($admin,['building_id'=>$building,'floor_id'=>$floor])['total']===5,'Building and floor filter');
    deny(fn()=>Report::listing($admin,['from'=>'2026-02-31']),422,'Reject impossible filter date');
    DB::query('UPDATE departments SET is_active=0 WHERE id=?',[$dep]);
    $update=['full_name'=>'QA staff edited','email'=>$staff['email'],'department_id'=>$dep,'is_active'=>0];
    (new Administration)->handle('staff',$staff['id'],'POST',$update);qa(DB::one('SELECT is_active FROM users WHERE id=?',[$staff['id']])['is_active']===0,'Can lock staff in unchanged inactive department');
    deny(fn()=>(new Administration)->handle('staff',0,'POST',[...$update,'email'=>'new@gm.uit.edu.vn','password'=>'Test12345']),422,'Cannot create staff in inactive department');
    DB::query('UPDATE departments SET is_active=1 WHERE id=?',[$dep]);DB::query('UPDATE users SET is_active=1 WHERE id=?',[$staff['id']]);
    $payload=['building_id'=>$building,'location_id'=>$loc,'category_id'=>$cat,'title'=>'Full workflow regression','description'=>'Complete report with image ownership cases','urgency'=>'HIGH'];
    $photo=DB::insert('media',['public_id'=>'qa/photo','url'=>'https://res.cloudinary.com/qa/image/upload/photo.png','user_id'=>$student['id']]);
    $wrong=DB::insert('media',['public_id'=>'qa/wrong','url'=>'https://res.cloudinary.com/qa/image/upload/wrong.png','user_id'=>$staff['id']]);
    deny(fn()=>W::create($student,[...$payload,'media_ids'=>[$wrong]]),422,'Reject another user image');
    deny(fn()=>W::create($student,[...$payload,'media_ids'=>[$photo,$photo]]),422,'Reject duplicate image IDs');
    $report=W::create($student,[...$payload,'media_ids'=>[$photo]]);qa(DB::one('SELECT report_id FROM media WHERE id=?',[$photo])['report_id']===$report,'Own image attached to report');
    deny(fn()=>W::create($student,[...$payload,'media_ids'=>[$photo]]),422,'Cannot reuse claimed image');
    W::review($admin,$report,['action'=>'APPROVE']);$incident=DB::one('SELECT id FROM incidents WHERE report_id=?',[$report])['id'];
    W::assign($admin,$incident,['assignee_id'=>$staff['id'],'department_id'=>$dep]);W::staff($staff,$incident,'accept',[]);
    deny(fn()=>W::staff($staff,$incident,'resolve',['resolution_note'=>'Fixed device','media_ids'=>[$photo]]),422,'Wrong resolution image rolls back');
    qa(DB::one('SELECT status FROM incidents WHERE id=?',[$incident])['status']==='IN_PROGRESS','Failed resolve preserves IN_PROGRESS');
    qa(!DB::one('SELECT id FROM incident_resolutions WHERE incident_id=?',[$incident]),'Failed resolve leaves no resolution');
    W::staff($staff,$incident,'resolve',['resolution_note'=>'Fixed device','media_ids'=>[$wrong]]);
    qa(Report::detail($staff,$report)['resolution']['media'][0]['id']===$wrong,'Staff resolution photo available in detail');
    qa(Report::listing($staff,['status'=>'RESOLVED'])['total']===1,'Resolved work remains visible to assignee');
    deny(fn()=>Report::detail($staff2,$report),403,'Other staff cannot read resolved work');
    echo "OK: $checks QA regression checks\n";
}finally{if(preg_match('/^uit_fixed_test_[a-f0-9]{12}$/',$name))$root->exec("DROP DATABASE IF EXISTS `$name`");}
