<?php
// Temporary named QA reports only; keep a manifest so cleanup never touches user reports.
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Core\Database as DB;
use Services\Workflow as W;
$file=ROOT.'/storage/browser-qa.json';
if(($argv[1]??'')==='clean'){
    if(!is_file($file)){echo "No QA fixtures\n";exit;}
    $manifest=json_decode(file_get_contents($file),true);
    DB::transaction(function()use($manifest){foreach($manifest['ids'] as $id){
        $r=DB::one('SELECT * FROM incident_reports WHERE id=? FOR UPDATE',[$id]);
        if(!$r||!str_starts_with($r['title'],$manifest['marker']))throw new RuntimeException('QA marker mismatch; refusing cleanup');
        $i=DB::one('SELECT id FROM incidents WHERE report_id=?',[$id]);
        if($i){DB::query('DELETE FROM incident_progress_notes WHERE incident_id=?',[$i['id']]);DB::query('DELETE FROM incident_assignments WHERE incident_id=?',[$i['id']]);DB::query('DELETE FROM incident_resolutions WHERE incident_id=?',[$i['id']]);DB::query('DELETE FROM incidents WHERE id=?',[$i['id']]);}
        DB::query('DELETE FROM histories WHERE report_id=?',[$id]);DB::query('DELETE FROM incident_reports WHERE id=?',[$id]);
    }});unlink($file);echo "Removed only named QA fixture reports.\n";exit;
}
if(is_file($file))throw new RuntimeException('QA manifest exists; clean before another run');
$marker='[QA-'.bin2hex(random_bytes(4)).']';$ids=[];
$student=DB::one("SELECT * FROM users WHERE email='student@gm.uit.edu.vn'");$admin=DB::one("SELECT * FROM users WHERE email='admin@gm.uit.edu.vn'");
$locations=DB::all('SELECT l.* FROM locations l JOIN buildings b ON b.id=l.building_id WHERE l.is_active=1 AND b.is_active=1 ORDER BY l.building_id,l.id');$category=DB::one('SELECT id FROM categories WHERE is_active=1 ORDER BY id')['id'];
foreach([[0,'PENDING'],[0,'REJECTED'],[15,'APPROVED'],[60,'APPROVED'],[120,'CANCELLED']] as $j=>[$age,$status]){
    $l=$locations[($j*17)%count($locations)];$id=W::create($student,['building_id'=>$l['building_id'],'location_id'=>$l['id'],'category_id'=>$category,'title'=>"$marker Kiểm thử biểu đồ $j",'description'=>'Dữ liệu QA tạm thời, tự dọn sau kiểm thử.','urgency'=>$j%2?'LOW':'HIGH']);$ids[]=$id;
    if(in_array($status,['APPROVED','REJECTED']))W::review($admin,$id,['action'=>$status==='APPROVED'?'APPROVE':'REJECT','reason'=>'QA testing']);
    if($status==='CANCELLED')W::cancel($student,$id,['reason'=>'QA cancellation']);
    DB::query('UPDATE incident_reports SET created_at=? WHERE id=?',[date('Y-m-d 12:00:00',strtotime("-$age days")),$id]);
}
if(!is_dir(dirname($file)))mkdir(dirname($file),0770,true);
file_put_contents($file,json_encode(['marker'=>$marker,'ids'=>$ids]));echo json_encode(['marker'=>$marker,'ids'=>$ids],JSON_PRETTY_PRINT)."\n";
