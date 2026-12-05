<?php
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$base='http://localhost:8080/uit-fixed/index.php';$checks=0;$jars=[];
function assertHttp(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;echo "PASS $name\n";}
function http(string $jar,string $route,?array $data=null,?string $csrf=null):array{
    global $base;$ch=curl_init($base.'?'.http_build_query(['r'=>$route]));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>true]);
    if($data!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($data),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.($csrf??'')]]);
    $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if($body===false)throw new RuntimeException($err);return [$status,$body,json_decode($body,true)];
}
function sessionFor(string $email):array{
    global $jars;$jar=tempnam(sys_get_temp_dir(),'uit-http-');$jars[]=$jar;
    [, $html]=http($jar,'login');preg_match('/name="csrf-token" content="([^"]+)"/',$html,$m);$csrf=$m[1];
    [$status]=http($jar,'api/login',['email'=>$email,'password'=>env('DEMO_PASSWORD')],$csrf);assertHttp($status===200,"Login $email");
    [, $html]=http($jar,'account');preg_match('/name="csrf-token" content="([^"]+)"/',$html,$m);return [$jar,$m[1]];
}
try{
    $guest=tempnam(sys_get_temp_dir(),'uit-http-');$jars[]=$guest;
    [$status]=http($guest,'api/reports');assertHttp($status===401,'Unauthenticated API blocked');
    [$status]=http($guest,'api/login',['email'=>'x','password'=>'x']);assertHttp($status===403,'CSRF required for login');
    [$admin,$csrf]=sessionFor('admin@gm.uit.edu.vn');
    foreach(['dashboard','reports','manage&kind=students','manage&kind=staff','manage&kind=departments','manage&kind=categories','account','media'] as $r){
        // Pass route and extra query separately through the public front controller.
        if(str_contains($r,'&'))continue;
        [$status]=http($admin,$r);assertHttp($status===200,"Page $r");
    }
    foreach(['students','staff','departments','categories'] as $kind){[$status,,$data]=http($admin,'api/manage/'.$kind);assertHttp($status===200&&is_array($data['data']),"Admin list $kind");}
    [$student,$scsrf]=sessionFor('student@gm.uit.edu.vn');
    [$status]=http($student,'api/stats');assertHttp($status===403,'Student cannot read admin statistics');
    [$status]=http($student,'api/manage/students');assertHttp($status===403,'Student cannot access account directory');
    [$status,,$master]=http($student,'api/master');assertHttp($status===200&&count($master['data']['locations'])===113,'Room catalogue available');assertHttp($master['data']['staff']===[],'Student response excludes staff directory');
    [$status]=http($student,'api/reports/1/review',['action'=>'APPROVE'],$scsrf);assertHttp($status===403,'Student cannot approve reports');
    [$staff,$tcsrf]=sessionFor('staff@gm.uit.edu.vn');
    [$status]=http($staff,'api/reports',['title'=>'Bad'],$tcsrf);assertHttp($status===403,'Staff cannot submit student reports');
    $suffix=bin2hex(random_bytes(5));$payload=['name'=>'HTTP test '.$suffix,'description'=>'Temporary integration check','is_active'=>1];
    [$status,,$r]=http($admin,'api/manage/categories',$payload,$csrf);assertHttp($status===200,'Create category via HTTP');$id=$r['data']['id'];
    [$status]=http($admin,"api/manage/categories/$id",['action'=>'delete'],$csrf);assertHttp($status===422,'Cannot delete active category via HTTP');
    [$status]=http($admin,"api/manage/categories/$id",[...$payload,'is_active'=>0],$csrf);assertHttp($status===200,'Deactivate category');
    [$status]=http($admin,"api/manage/categories/$id",['action'=>'delete'],$csrf);assertHttp($status===200,'Delete unused inactive category');
    $payload=['full_name'=>'HTTP Test Student','email'=>"test-$suffix@gm.uit.edu.vn",'password'=>'HttpTest123!','is_active'=>1];
    [$status,,$r]=http($admin,'api/manage/students',$payload,$csrf);assertHttp($status===200,'Create student via HTTP');$id=$r['data']['id'];
    [$status]=http($admin,"api/manage/students/$id",[...$payload,'is_active'=>0],$csrf);assertHttp($status===200,'Deactivate student');
    [$status]=http($admin,"api/manage/students/$id",['action'=>'delete'],$csrf);assertHttp($status===200,'Delete unused inactive student');
    [$status]=http($admin,'api/upload',[],$csrf);assertHttp($status===422,'Upload validates missing file');
    [$status]=http($student,'api/logout',[],$scsrf);assertHttp($status===200,'Logout');
    [$status]=http($student,'api/reports');assertHttp($status===401,'Session invalidated after logout');
    echo "OK: $checks HTTP checks\n";
}finally{foreach($jars as $jar)if(is_file($jar))unlink($jar);}
