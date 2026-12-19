<?php
namespace Services;
use Core\Database as DB;
class Workflow {
    public const URGENCIES=['CRITICAL','HIGH','MEDIUM','LOW'];
    public static function history(int $report, ?int $actor, string $action, ?string $from, string $to, ?string $reason=null): void {
        $history=DB::insert('histories',['report_id'=>$report,'actor_id'=>$actor,'action'=>$action,'from_status'=>$from,'to_status'=>$to,'reason'=>$reason]);
        if ($to!=='PENDING_ASSIGNMENT') Notifications::event($report,$actor,$action,'history:'.$history,$reason);
    }
    public static function media(array $ids,int $user,int $limit,string $field,int $target): void {
        if (count($ids)>$limit || count(array_unique($ids))!==count($ids)) fail("Tối đa {$limit} ảnh, không trùng nhau.");
        foreach ($ids as $id) {
            $m=DB::one('SELECT * FROM media WHERE id=? FOR UPDATE',[(int)$id]);
            if (!$m || (int)$m['user_id']!==$user || $m['report_id'] || $m['resolution_id'] || $m['feedback_resolution_id']) fail('Ảnh không hợp lệ hoặc đã được sử dụng.');
            DB::query("UPDATE media SET {$field}=? WHERE id=?",[$target,(int)$id]);
        }
    }
    public static function create(array $u,array $d): int {
        return DB::transaction(function()use($u,$d){
            $loc=DB::one('SELECT l.*,b.is_active building_active,f.is_active floor_active FROM locations l JOIN buildings b ON b.id=l.building_id LEFT JOIN floors f ON f.id=l.floor_id WHERE l.id=?',[(int)($d['location_id']??0)]);
            if (!$loc || !$loc['is_active'] || !$loc['building_active'] || ($loc['floor_id'] && !$loc['floor_active']) || (int)$loc['building_id']!==(int)($d['building_id']??0)) fail('Vị trí không hợp lệ.');
            $category=(int)($d['category_id']??0);
            if (!DB::one('SELECT id FROM categories WHERE id=? AND is_active=1',[$category])) fail('Danh mục không hợp lệ.');
            $urgency=$d['urgency']??null; if ($urgency && !in_array($urgency,self::URGENCIES,true)) fail('Mức độ không hợp lệ.');
            $observed=DuplicateRules::observation($d);
            $recurrence=(new Duplicates())->recurrence($d,$observed);
            $id=DB::insert('incident_reports',['student_id'=>$u['id'],'category_id'=>$category,'building_id'=>$loc['building_id'],'location_id'=>$loc['id'],'title'=>textInput($d,'title',5,160),'description'=>textInput($d,'description',10,3000),'urgency'=>$urgency?:null,'observed_at'=>$observed,'recurrence_of_incident_id'=>$recurrence]);
            self::media($d['media_ids']??[],(int)$u['id'],3,'report_id',$id);
            self::history($id,(int)$u['id'],'CREATED',null,'PENDING',$recurrence?'Tái phát từ sự cố #'.$recurrence.(($d['relative_to_repair']??'')==='AFTER'?' – Người gửi xác nhận gặp sau sửa chữa.':''):null); return $id;
        });
    }
    public static function cancel(array $u,int $id,array $d): void {
        DB::transaction(function()use($u,$id,$d){
            $r=DB::one('SELECT * FROM incident_reports WHERE id=? FOR UPDATE',[$id]);
            if (!$r || (int)$r['student_id']!==(int)$u['id']) fail('Không tìm thấy báo cáo.',404);
            if ($r['status']!=='PENDING') fail('Chỉ được hủy báo cáo đang chờ duyệt.',409);
            $reason=textInput($d,'reason',3,1000);
            DB::query("UPDATE incident_reports SET status='CANCELLED' WHERE id=?",[$id]);
            self::history($id,(int)$u['id'],'CANCELLED','PENDING','CANCELLED',$reason);
        });
    }
    public static function review(array $u,int $id,array $d): void {
        DB::transaction(function()use($u,$id,$d){
            $r=DB::one('SELECT * FROM incident_reports WHERE id=? FOR UPDATE',[$id]);
            if (!$r) fail('Không tìm thấy báo cáo.',404);
            if ($r['status']!=='PENDING') fail('Báo cáo đã được xử lý. Vui lòng tải lại.',409);
            $action=$d['action']??''; if (!in_array($action,['APPROVE','REJECT'])) fail('Thao tác không hợp lệ.');
            $status=$action==='APPROVE'?'APPROVED':'REJECTED';
            $reason=trim($d['reason']??'');
            if ($status==='APPROVED') {
                $urgency=$d['urgency']??$r['urgency']; $category=(int)($d['category_id']??$r['category_id']);
                if (!in_array($urgency,self::URGENCIES,true)) fail('Vui lòng xác nhận mức độ khẩn cấp.');
                if (!DB::one('SELECT id FROM categories WHERE id=? AND is_active=1',[$category])) fail('Danh mục không hoạt động.');
                DB::query('UPDATE incident_reports SET status=?,urgency=?,category_id=? WHERE id=?',[$status,$urgency,$category,$id]);
                DB::insert('incidents',['report_id'=>$id,'urgency'=>$urgency]);
                self::history($id,(int)$u['id'],'CREATED',null,'PENDING_ASSIGNMENT');
            } else {
                $reason=textInput($d,'reason',1,1000); DB::query('UPDATE incident_reports SET status=? WHERE id=?',[$status,$id]);
            }
            self::history($id,(int)$u['id'],$status,'PENDING',$status,$reason);
        });
    }
    public static function assign(array $u,int $id,array $d): void {
        DB::transaction(function()use($u,$id,$d){
            $i=DB::one('SELECT * FROM incidents WHERE id=? FOR UPDATE',[$id]);
            if (!$i) fail('Không tìm thấy sự cố.',404);
            if ($i['status']==='CLOSED' || ($i['status']==='RESOLVED' && !$i['needs_review']))
                fail('Không thể phân công khi đã đóng hoặc đang chờ xác nhận.',409);
            if ($i['needs_review'] || $i['reopen_count'] || isset($d['expected_status'])) {
                $last=DB::one('SELECT MAX(id) rid FROM incident_resolutions WHERE incident_id=?',[$id]);
                if (($d['expected_status']??'')!==$i['status'] || (int)($d['resolution_id']??0)!==(int)$last['rid'])
                    fail('Sự cố đã thay đổi. Hãy tải lại trang.',409);
            }
            $staff=DB::one("SELECT u.* FROM users u JOIN departments d ON d.id=u.department_id WHERE u.id=? AND u.role='TECH_STAFF' AND u.is_active=1 AND d.is_active=1 FOR UPDATE",[(int)($d['assignee_id']??0)]);
            if (!$staff || (int)$staff['department_id']!==(int)($d['department_id']??0)) fail('Kỹ thuật viên không thuộc phòng ban đang hoạt động.');
            $note=textInput($d,'reason',0,500); $deadline=$d['deadline']??$i['deadline'];
            if ($deadline && !strtotime($deadline)) fail('Hạn xử lý không hợp lệ.');
            DB::query('UPDATE incident_assignments SET is_current=0,is_active=0,ended_at=COALESCE(ended_at,NOW()) WHERE incident_id=? AND is_current=1',[$id]);
            DB::insert('incident_assignments',['incident_id'=>$id,'department_id'=>$staff['department_id'],'assigned_by_id'=>$u['id'],'assignee_id'=>$staff['id']]);
            DB::query("UPDATE incidents SET status='ASSIGNED',needs_review=0,deadline=? WHERE id=?",[$deadline?date('Y-m-d H:i:s',strtotime($deadline)):null,$id]);
            self::history((int)$i['report_id'],(int)$u['id'],$i['status']==='PENDING_ASSIGNMENT'?'ASSIGNED':'REASSIGNED',$i['status'],'ASSIGNED',$staff['full_name'].($note?' — '.$note:''));
        });
    }
    public static function staff(array $u,int $id,string $action,array $d): void {
        DB::transaction(function()use($u,$id,$action,$d){
            $i=DB::one('SELECT * FROM incidents WHERE id=? FOR UPDATE',[$id]);
            if (!$i) fail('Không tìm thấy sự cố.',404);
            if (!DB::one('SELECT id FROM incident_assignments WHERE incident_id=? AND assignee_id=? AND is_current=1',[$id,$u['id']])) fail('Bạn không phụ trách sự cố này.',403);
            $required=$action==='accept'?'ASSIGNED':'IN_PROGRESS';
            if ($i['status']!==$required) fail('Trạng thái đã thay đổi hoặc không phù hợp.',409);
            if ($action==='progress') {
                $note=DB::insert('incident_progress_notes',['incident_id'=>$id,'author_id'=>$u['id'],'content'=>textInput($d,'content',2,1000)]);
                Notifications::event($i['report_id'],$u['id'],'PROGRESS','progress:'.$note);
                return;
            }
            $next=$action==='accept'?'IN_PROGRESS':'RESOLVED'; $reason='Kỹ thuật viên đã tiếp nhận công việc.';
            if ($action==='resolve') {
                $reason=textInput($d,'resolution_note',5,2000);
                $resolution=DB::insert('incident_resolutions',['incident_id'=>$id,'resolved_by_id'=>$u['id'],'resolution_note'=>$reason]);
                self::media($d['media_ids']??[],(int)$u['id'],5,'resolution_id',$resolution);
                DB::query('UPDATE incident_assignments SET is_active=0,ended_at=NOW() WHERE incident_id=? AND is_current=1',[$id]);
            }
            if ($next==='RESOLVED') {
                DB::query("UPDATE incidents SET status='RESOLVED',review_due_at=DATE_ADD(NOW(),INTERVAL ".RepairReview::DAYS." DAY) WHERE id=?",[$id]);
            } else {
                DB::query('UPDATE incidents SET status=? WHERE id=?',[$next,$id]);
            }
            self::history((int)$i['report_id'],(int)$u['id'],$action==='accept'?'ACCEPTED':'RESOLVED',$i['status'],$next,$reason);
        });
    }
}
