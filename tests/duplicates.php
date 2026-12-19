<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/scripts/duplicate-schema.php';
use Core\Database as DB;
use Services\Workflow as W;
use Services\Duplicates as D;
use Services\DuplicateRules as R;
$count=0;
function ok(bool $v,string $m):void{global $count;if(!$v)throw new RuntimeException($m);$count++;echo "PASS $m\n";}
function denied(callable $fn,int $code,string $m):void{try{$fn();}catch(Core\HttpError $e){ok($e->getCode()===$code,$m);return;}throw new RuntimeException('Expected rejection: '.$m);}
class FakeEmbeddings extends Services\Embeddings{
    public int $calls=0;public array $map=[];
    public function vectors(array $rows,array $user,?string $draft=null):array{
        $this->calls++;$v=array_fill(0,384,0);$v[0]=1;$out=[];
        foreach($rows as $r)$out[$r['id']]=$this->map[$r['id']]??$v;
        if($draft!==null)$out['draft']=$v;return $out;
    }
}
$name='uit_fixed_test_'.bin2hex(random_bytes(6));
$root=new PDO('mysql:host='.env('DB_HOST').';port='.env('DB_PORT').';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$_ENV['DB_NAME']=$name;$_ENV['DB_USER']=env('DB_SETUP_USER','root');$_ENV['DB_PASSWORD']=env('DB_SETUP_PASSWORD');
try{
 $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");$root->exec("USE `$name`");$root->exec(file_get_contents(ROOT.'/database/schema.sql'));upgradeDuplicates($root);upgradeDuplicates($root);
 ok(true,'additive migration can be run twice');
 $dep=DB::insert('departments',['name'=>'QA']);$cat=DB::insert('categories',['name'=>'Máy chiếu']);$cat2=DB::insert('categories',['name'=>'Mạng']);$building=DB::insert('buildings',['name'=>'QA']);$room=DB::insert('locations',['building_id'=>$building,'name'=>'A205']);$room2=DB::insert('locations',['building_id'=>$building,'name'=>'B205']);
 $users=[];foreach(['STUDENT','STUDENT','ADMIN','TECH_STAFF'] as $i=>$role){$id=DB::insert('users',['email'=>"dup$i@gm.uit.edu.vn",'full_name'=>'Private Author '.$i,'password'=>'hidden','role'=>$role,'department_id'=>$role==='TECH_STAFF'?$dep:null]);$users[]=DB::one('SELECT * FROM users WHERE id=?',[$id]);}
 [$a,$b,$admin,$staff]=$users;
 $payload=['building_id'=>$building,'location_id'=>$room,'category_id'=>$cat,'title'=>'Máy chiếu không lên nguồn','description'=>'Mật khẩu riêng private-secret@example.com không được công khai'];
 $id=W::create($a,$payload);$fake=new FakeEmbeddings();$svc=new D($fake);
 $_ENV['AI_DUPLICATES_ENABLED']='true';
 $found=$svc->check($b,$payload);ok(count($found['candidates'])===1,'student gets same-room/category match');
 $c=$found['candidates'][0];$safe=json_encode($c,JSON_UNESCAPED_UNICODE);
 ok(!str_contains($safe,'Private Author')&&!str_contains($safe,'private-secret')&&!isset($c['title'])&&!isset($c['description'])&&!isset($c['media'])&&!isset($c['rank']),'projection hides author text photos and scores');
 ok($c['can_confirm']&&$c['kind']==='POSSIBLE_DUPLICATE','open pending can be confirmed');
 $bad=[...$payload,'location_id'=>$room2];$n=$fake->calls;ok(!$svc->check($b,$bad)['candidates']&&$fake->calls===$n,'different room excluded before inference');
 $bad=[...$payload,'category_id'=>$cat2];ok(!$svc->check($b,$bad)['candidates']&&$fake->calls===$n,'different category excluded before inference');
 $confirm=[...$payload,'expected_version'=>$c['expected_version']];
 denied(fn()=>$svc->confirm($a,$id,$confirm),422,'author cannot confirm own report');
 denied(fn()=>$svc->confirm($b,$id,[...$confirm,'expected_version'=>'stale']),409,'stale snapshot rejected');
 $res=$svc->confirm($b,$id,$confirm);ok(!$res['already_confirmed'],'first confirmation inserted');
 ok($svc->confirm($b,$id,$confirm)['already_confirmed'],'repeat is idempotent');
 ok((int)DB::one('SELECT COUNT(*) n FROM report_confirmations')['n']===1,'repeat does not increase count');
 ok((int)DB::one('SELECT COUNT(*) n FROM incident_reports')['n']===1,'confirmation does not create report');
 $mine=$svc->mine($b,[]);ok($mine['total']===1&&!str_contains(json_encode($mine),'private-secret'),'own tracking stays private');
 W::review($admin,$id,['action'=>'APPROVE','urgency'=>'HIGH']);
 $iid=(int)DB::one('SELECT id FROM incidents WHERE report_id=?',[$id])['id'];
 W::assign($admin,$iid,['department_id'=>$dep,'assignee_id'=>$staff['id']]);W::staff($staff,$iid,'accept',[]);W::staff($staff,$iid,'resolve',['resolution_note'=>'Đã khắc phục hoàn tất']);
 $repair=date('Y-m-d',strtotime('-3 days')).' 10:30:00';DB::query('UPDATE incident_resolutions SET resolved_at=? WHERE incident_id=?',[$repair,$iid]);
 $before=date('Y-m-d',strtotime('-4 days'));$after=date('Y-m-d',strtotime('-2 days'));$same=substr($repair,0,10);
 ok(R::classify($repair,R::observation(['observed_day'=>$before,'observed_period'=>'PM']),'AFTER')==='PAST_EVENT','earlier half-day overrides explicit AFTER');
 ok(R::classify($repair,R::observation(['observed_day'=>$after,'observed_period'=>'AM']),'BEFORE')==='POSSIBLE_RECURRENCE','later half-day overrides explicit BEFORE');
 ok(R::classify($repair,R::observation(['observed_day'=>$same,'observed_period'=>'AM']))==='NEEDS_TIME','repair inside selected half-day is ambiguous');
 ok(R::classify($repair,null)==='NEEDS_TIME','unknown time requires choice');
 ok(R::classify($repair,null,'BEFORE')==='PAST_EVENT'&&R::classify($repair,null,'AFTER')==='POSSIBLE_RECURRENCE','explicit choices resolve ambiguity');
 $new=[...$payload,'recurrence_of_incident_id'=>$iid,'observed_day'=>$after,'observed_period'=>'PM'];
 $rid=W::create($b,$new);ok((int)DB::one('SELECT recurrence_of_incident_id FROM incident_reports WHERE id=?',[$rid])['recurrence_of_incident_id']===$iid,'recurrence creates linked pending report');
 ok(DB::one('SELECT status FROM incidents WHERE id=?',[$iid])['status']==='RESOLVED','recurrence preserves original resolution');
 denied(fn()=>W::create($b,[...$new,'observed_day'=>$before]),409,'earlier observation cannot create recurrence');
 denied(fn()=>W::create($b,[...$new,'location_id'=>$room2]),422,'recurrence requires same room');
 denied(fn()=>W::create($b,[...$new,'category_id'=>$cat2]),422,'recurrence requires same category');
 denied(fn()=>W::create($b,[...$new,'observed_day'=>'2999-01-01']),422,'future observation rejected');
 $id2=W::create($a,$payload);$fc=$svc->check($b,$payload)['candidates'];$c2=array_values(array_filter($fc,fn($c)=>$c['report_id']===$id2))[0];
 denied(fn()=>$svc->confirm($b,$id2,[...$payload,'expected_version'=>$c2['expected_version'],'location_id'=>$room2]),409,'confirmation requires matching draft room');
 W::cancel($a,$id2,['reason'=>'Không còn cần']);denied(fn()=>$svc->confirm($b,$id2,[...$payload,'expected_version'=>$c2['expected_version']]),409,'cancelled root blocks new confirmation');
 W::create($a,$payload);W::create($b,$payload);
 $svc->groups($admin,[]);$svc->groups($admin,[]);
 ok((int)DB::one("SELECT COUNT(*) n FROM notifications WHERE type='SIMILAR' AND user_id=?",[$admin['id']])['n']===1,'One AI summary per group on repeated scan');
 $groups=$svc->groups($admin,[]);ok($groups['total']===1&&count($groups['items'][0]['reports'])===2,'group by room category and recurrence reference; singles removed before paging');

 $fourth=DB::insert('users',['email'=>'late@gm.uit.edu.vn','full_name'=>'Late student','password'=>'unused','role'=>'STUDENT']);
 $late=DB::one('SELECT * FROM users WHERE id=?',[$fourth]);
 $resolved=$svc->check($late,[...$payload,'observed_day'=>$before,'observed_period'=>'AM'])['candidates'];
 $target=DB::one('SELECT r.*,i.status incident_status,z.resolved_at FROM incident_reports r JOIN incidents i ON i.report_id=r.id JOIN incident_resolutions z ON z.incident_id=i.id WHERE r.id=?',[$id]);
 $resolved=['expected_version'=>D::version($target)];
 $lateConfirm=[...$payload,'expected_version'=>$resolved['expected_version'],'observed_day'=>$before,'observed_period'=>'AM'];
 ok(!$svc->confirm($late,$id,$lateConfirm)['already_confirmed'],'late confirmation before repair allowed');
 $freshRoot=W::create($a,$payload);
 $fresh=$svc->check($late,$payload)['candidates'];$fresh=array_values(array_filter($fresh,fn($c)=>$c['report_id']===$freshRoot))[0];
 $svc->confirm($late,$freshRoot,[...$payload,'expected_version'=>$fresh['expected_version']]);
 W::cancel($a,$freshRoot,['reason'=>'Hủy báo cáo thử']);
 $tracked=$svc->mine($late,[])['items'];
 ok(count(array_filter($tracked,fn($x)=>$x['report']['report_id']===$freshRoot&&$x['report']['report_status']==='CANCELLED'))===1,'cancelled root remains visible to existing follower');
 $angles=[0,30,60];$chain=[];
 foreach($angles as $angle){
  $x=W::create($a,[...$payload,'location_id'=>$room2,'category_id'=>$cat2]);
  $vector=array_fill(0,384,0);$vector[0]=cos(deg2rad($angle));$vector[1]=sin(deg2rad($angle));
  $fake->map[$x]=$vector;$chain[]=$x;
 }
 $g=$svc->groups($admin,[])['items'];$sizes=[];
 foreach($g as $group)if(in_array($group['reports'][0]['id'],$chain))$sizes[]=count($group['reports']);
 ok($sizes===[2],'complete-link prevents transitive three-report chain');
 for($i=0;$i<205;$i++)DB::insert('incident_reports',['student_id'=>$a['id'],'category_id'=>$cat,'building_id'=>$building,'location_id'=>$room,'title'=>'Máy chiếu thử '.$i,'description'=>'Mô tả báo cáo thử nghiệm trùng lặp']);
 $limited=$svc->check($late,$payload);
 ok($limited['availability']==='partial'&&count($limited['candidates'])===3,'student coverage capped at 100 and three suggestions');
 $limitedGroups=$svc->groups($admin,[]);
 ok($limitedGroups['availability']==='partial'&&$limitedGroups['considered_reports']===200,'admin coverage capped at 200');
 $_ENV['AI_DUPLICATES_ENABLED']='false';ok($svc->check($b,$payload)['availability']==='unavailable','disabled AI returns fallback');
 $normal=W::create($b,$payload);ok($normal>0,'ordinary reporting still works with AI disabled');
 ok($svc->groups($admin,[])['availability']==='unavailable','admin gets ordinary-list fallback when disabled');
 echo "Duplicate checks passed: $count\n";
}finally{$root->exec("DROP DATABASE IF EXISTS `$name`");}


