<?php
namespace Services;
use Core\Database as DB;

final class RepairReview {
    public const DAYS = 7;
    public const MAX_REOPENS = 2;

    // Run on reads and before decisions. Recheck the deadline under the incident lock.
    public static function expire(): void {
        $due = "status='RESOLVED' AND needs_review=0 AND review_due_at<=NOW()";
        foreach (DB::all("SELECT id FROM incidents WHERE $due ORDER BY id") as $row) {
            DB::transaction(function() use ($row,$due) {
                $i=DB::one("SELECT * FROM incidents WHERE id=? AND $due FOR UPDATE",[$row['id']]);
                if (!$i) return;
                if (DB::query("UPDATE incidents SET status='CLOSED',review_due_at=NULL WHERE id=? AND $due",[$i['id']])->rowCount()===1) {
                    Workflow::history($i['report_id'],null,'AUTO_CLOSED','RESOLVED','CLOSED','Hết thời hạn phản hồi của sinh viên.');
                }
            });
        }
    }

    public static function decide(array $u,int $id,string $action,array $d): void {
        $admin=$action==='force-close';
        if (!in_array($action,['confirm-repair','reopen','force-close'],true) ||
            $u['role']!==($admin?'ADMIN':'STUDENT')) fail('Không có quyền thực hiện.',403);

        self::expire();
        DB::transaction(function() use ($u,$id,$action,$d,$admin) {
            $i=DB::one('SELECT * FROM incidents WHERE id=? FOR UPDATE',[$id]);
            if (!$i) fail('Không tìm thấy sự cố.',404);
            $report=$i['report_id'];
            if (!$admin && !DB::one('SELECT id FROM incident_reports WHERE id=? AND student_id=?',[$report,$u['id']]))
                fail('Chỉ người gửi báo cáo đại diện được phản hồi.',403);
            $last=DB::one('SELECT id FROM incident_resolutions WHERE incident_id=? ORDER BY id DESC LIMIT 1',[$id]);
            if ($i['status']!=='RESOLVED' || !$last || (string)$last['id']!==(string)($d['resolution_id']??'') ||
                (int)$i['needs_review']!==($admin?(int)($d['needs_review']??0):0))
                fail('Kết quả đã thay đổi. Hãy tải lại trang.',409);

            $rating=$d['rating']??null;
            if ($rating==='') $rating=null;
            if ($rating!==null && ($action!=='confirm-repair' || !in_array($rating,[1,2,3,4,5,'1','2','3','4','5'],true)))
                fail('Chỉ được đánh giá từ 1 đến 5 sao khi xác nhận.');
            if ($action!=='reopen' && !empty($d['media_ids'])) fail('Chỉ đính kèm ảnh khi báo chưa xong.');

            $next='CLOSED';
            $event=$admin?'FORCE_CLOSED':'REPAIR_CONFIRMED';
            $reason=$admin?self::reason($d):($rating?"Đánh giá $rating/5 sao":null);
            if ($action==='reopen') {
                $reason=self::reason($d);
                $assignment=DB::one("SELECT a.*,u.is_active staff_active,u.department_id staff_department,d.is_active dept_active
                    FROM incident_assignments a JOIN users u ON u.id=a.assignee_id JOIN departments d ON d.id=a.department_id
                    WHERE a.incident_id=? AND a.is_current=1 FOR UPDATE",[$id]);
                $escalate=$i['reopen_count']>=self::MAX_REOPENS || !$assignment ||
                    !$assignment['staff_active'] || !$assignment['dept_active'] || $assignment['staff_department']!=$assignment['department_id'];
                $next=$escalate?'RESOLVED':'ASSIGNED';
                $event=$escalate?'REVIEW_REQUIRED':'REOPENED';
                DB::query('UPDATE incident_resolutions SET reopen_reason=? WHERE id=?',[$reason,$last['id']]);
                $ids=$d['media_ids']??[];
                if (!is_array($ids)) fail('Danh sách ảnh không hợp lệ.');
                Workflow::media($ids,$u['id'],3,'feedback_resolution_id',$last['id']);
                if (!$escalate) {
                    DB::query('UPDATE incident_assignments SET is_current=0 WHERE id=?',[$assignment['id']]);
                    DB::insert('incident_assignments',array_intersect_key($assignment,array_flip(['incident_id','assigned_by_id','assignee_id','department_id'])));
                }
            } elseif ($rating!==null) {
                DB::query('UPDATE incident_resolutions SET rating=? WHERE id=?',[$rating,$last['id']]);
            }
            $changed=DB::query("UPDATE incidents SET status=?,needs_review=?,review_due_at=NULL,reopen_count=reopen_count+?
                WHERE id=? AND status='RESOLVED' AND (needs_review=1 OR review_due_at>NOW())",
                [$next,(int)($event==='REVIEW_REQUIRED'),(int)($next==='ASSIGNED'),$id]);
            if ($changed->rowCount()!==1) fail('Đã hết hạn hoặc sự cố đã thay đổi.',409);
            Workflow::history($report,$u['id'],$event,'RESOLVED',$next,$reason);
        });
    }

    private static function reason(array $d): string {
        if (!is_string($d['reason']??null)) fail('Vui lòng nhập lý do.');
        return textInput($d,'reason',10,1000);
    }
}
