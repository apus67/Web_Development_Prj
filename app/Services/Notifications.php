<?php
namespace Services;
use Core\Database as DB;

final class Notifications {
    private static function code(int $id): string {
        return 'BC'.str_pad($id,4,'0',STR_PAD_LEFT);
    }

    private static function send(int $user,string $key,string $type,string $title,string $message,
        ?int $report,?int $incident,?int $actor,string $priority='NORMAL',string $target='detail'): void {
        DB::query("INSERT INTO notifications
            (user_id,event_key,type,title,message,report_id,incident_id,actor_id,priority,target)
            VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id",
            [$user,$key,$type,$title,$message,$report,$incident,$actor,$priority,$target]);
    }

    private static function admins(string $key,string $type,string $title,string $message,
        ?int $report,?int $incident,?int $actor,string $priority='IMPORTANT',string $target='detail'): void {
        foreach(DB::all("SELECT id FROM users WHERE role='ADMIN' AND is_active=1 ORDER BY id") as $u)
            self::send($u['id'],$key,$type,$title,$message,$report,$incident,$actor,$priority,$target);
    }

    // Called within the transaction that saved the history or progress note.
    public static function event(int $report,?int $actor,string $type,string $key,?string $reason=null): void {
        $r=DB::one("SELECT r.student_id,r.urgency,r.duplicate_of_report_id,l.name room,i.id incident,
                a.assignee_id tech,u.full_name technician
            FROM incident_reports r JOIN locations l ON l.id=r.location_id
            LEFT JOIN incidents i ON i.report_id=COALESCE(r.duplicate_of_report_id,r.id)
            LEFT JOIN incident_assignments a ON a.incident_id=i.id AND a.is_current=1
            LEFT JOIN users u ON u.id=a.assignee_id WHERE r.id=?",[$report]);
        $incident=$r['incident'];
        $ref=self::code($report).' · '.$r['room'];
        if ($type==='CREATED') {
            $urgent=$r['urgency']==='CRITICAL';
            self::admins($key,$type,$urgent?'Báo cáo khẩn cấp':'Báo cáo mới chờ duyệt',$ref,$report,null,$actor,$urgent?'URGENT':'NORMAL');
            return;
        }
        if ($type==='CANCELLED') return;

        $title=match($type) {
            'APPROVED'=>'Báo cáo đã được duyệt',
            'REJECTED'=>'Báo cáo bị từ chối',
            'GROUPED_AS_DUPLICATE'=>'Đã gộp với '.self::code($r['duplicate_of_report_id']),
            'ASSIGNED','REASSIGNED'=>'Đã phân công '.$r['technician'],
            'ACCEPTED'=>'Kỹ thuật viên đã tiếp nhận',
            'PROGRESS'=>'Có cập nhật tiến độ',
            'RESOLVED'=>'Sự cố đã được sửa',
            'REOPENED'=>'Đã yêu cầu sửa lại',
            'REVIEW_REQUIRED'=>'Đang chờ quản trị viên xem xét',
            'REPAIR_CONFIRMED'=>'Sự cố đã được xác nhận hoàn thành',
            'AUTO_CLOSED'=>'Đã tự đóng do hết hạn phản hồi',
            'FORCE_CLOSED'=>'Quản trị viên đã đóng sự cố',
            default=>null
        };
        if (!$title) return;
        $extra=match($type) {
            'REJECTED','FORCE_CLOSED'=>' · '.$reason,
            'RESOLVED'=>' · Vui lòng kiểm tra, xác nhận và đánh giá.',
            default=>''
        };
        if ($r['student_id']!=$actor)
            self::send($r['student_id'],$key,$type,$title,$ref.$extra,$report,$incident,$actor,$type==='RESOLVED'?'IMPORTANT':'NORMAL');

        // Each linked student sees only their own report. A follower gets a safe status message.
        if ($incident && $type!=='GROUPED_AS_DUPLICATE') {
            $seen=[$r['student_id']=>true];
            $children=DB::all("SELECT id,student_id FROM incident_reports WHERE duplicate_of_report_id=? ORDER BY id",[$report]);
            foreach ($children as $child) {
                $uid=$child['student_id'];
                if (isset($seen[$uid])) continue;
                $seen[$uid]=true;
                self::send($uid,$key,$type,$title,self::code($child['id']).' · '.$r['room'],$child['id'],$incident,$actor);
            }
            $followers=DB::all("SELECT DISTINCT f.student_id FROM report_confirmations f JOIN incident_reports x ON x.id=f.report_id
                WHERE x.id=? OR x.duplicate_of_report_id=?",[$report,$report]);
            foreach ($followers as $f) {
                if (isset($seen[$f['student_id']])) continue;
                self::send($f['student_id'],$key,$type,'Sự cố bạn cùng gặp có cập nhật',
                    $r['room'].' · Xem trạng thái mới nhất.',null,null,null,'NORMAL','confirmations');
            }
        }
        $tech=$r['tech'];
        if (in_array($type,['ASSIGNED','REASSIGNED'],true)) {
            self::send($tech,$key,$type,$type==='ASSIGNED'?'Bạn có công việc mới':'Công việc được phân công lại',
                $ref,$report,$incident,$actor,$r['urgency']==='CRITICAL'?'URGENT':'IMPORTANT');
            $old=DB::one('SELECT assignee_id FROM incident_assignments WHERE incident_id=? AND is_current=0 ORDER BY id DESC LIMIT 1',[$incident]);
            if ($old && $old['assignee_id']!=$tech)
                self::send($old['assignee_id'],$key,'TRANSFERRED','Công việc đã chuyển cho người khác',self::code($report),null,null,$actor,'NORMAL','reports');
        }
        if (in_array($type,['REOPENED','REVIEW_REQUIRED'],true)) {
            self::admins($key,$type,$type==='REOPENED'?'Sinh viên yêu cầu sửa lại':'Cần xem xét phản hồi của sinh viên',
                $ref,$report,$incident,$actor,$type==='REVIEW_REQUIRED'?'URGENT':'IMPORTANT');
            if ($type==='REOPENED' && $tech)
                self::send($tech,$key,$type,'Sinh viên yêu cầu sửa lại',$ref.' · Xem lý do và minh chứng trong báo cáo.',$report,$incident,$actor,'IMPORTANT');
        }
        if ($type==='REPAIR_CONFIRMED') {
            $z=DB::one('SELECT rating,resolved_by_id FROM incident_resolutions WHERE incident_id=? ORDER BY id DESC LIMIT 1',[$incident]);
            $score=$z['rating'];
            self::send($z['resolved_by_id'],$key,$type,'Sinh viên xác nhận hoàn thành',
                $ref.($score?" · Đánh giá $score/5 sao":''),$report,$incident,$actor);
            if ($score && $score<=2)
                self::admins($key,'LOW_RATING','Đánh giá thấp cần xem xét',$ref." · $score/5 sao",$report,$incident,$actor);
        }
    }

    public static function groups(array $groups): void {
        foreach ($groups as $group) {
            $ids=array_column($group,'id');
            $key='group:'.min($ids);
            $message=count($ids).' báo cáo tương tự tại '.$group[0]['location_name'].'. Vui lòng đối chiếu.';
            self::admins($key,'SIMILAR','Có thể trùng lặp',$message,null,null,null,'IMPORTANT','groups');
            // As more reports join, update the existing summary without re-alerting.
            DB::query("UPDATE notifications SET message=? WHERE event_key=? AND message<>?",[$message,$key,$message]);
        }
    }

    public static function inbox(array $u,int $page): array {
        $uid=$u['id'];
        $counts=DB::one("SELECT COUNT(*) total,COUNT(IF(read_at IS NULL,1,NULL)) unread,MAX(id) latest
            FROM notifications WHERE user_id=?",[$uid]);
        $pages=max(1,(int)ceil($counts['total']/10));
        $page=max(1,min($pages,$page));
        $offset=($page-1)*10;
        $items=DB::all("SELECT n.id,n.type,n.title,n.message,n.priority,n.created_at,n.read_at,n.report_id,n.target,
            a.assignee_id FROM notifications n LEFT JOIN incident_assignments a ON a.incident_id=n.incident_id AND a.is_current=1
            WHERE n.user_id=? ORDER BY n.id DESC LIMIT 10 OFFSET $offset",[$uid]);
        foreach ($items as &$n) {
            if ($u['role']==='TECH_STAFF' && $n['assignee_id']!=$uid) {
                $n['target']='reports';
                $n['report_id']=null;
            }
            unset($n['assignee_id']);
        }
        return $counts+['items'=>$items,'page'=>$page,'pages'=>$pages];
    }

    public static function read(int $uid,int $id): void {
        if (!DB::one('SELECT id FROM notifications WHERE id=? AND user_id=?',[$id,$uid])) fail('Không tìm thấy thông báo.',404);
        DB::query('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=? AND user_id=?',[$id,$uid]);
    }

    public static function readAll(int $uid,int $through): void {
        DB::query('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND id<=? AND read_at IS NULL',[$uid,$through]);
    }

    public static function reminders(): void {
        RepairReview::expire();
        $sql="SELECT i.id,i.report_id,i.status,i.review_due_at,i.deadline,i.deadline<=NOW() overdue,
            r.student_id,a.id assignment,a.assignee_id FROM incidents i JOIN incident_reports r ON r.id=i.report_id
            JOIN incident_assignments a ON a.incident_id=i.id AND a.is_current=1
            WHERE ((i.status='RESOLVED' AND i.needs_review=0 AND i.review_due_at>NOW() AND i.review_due_at<=NOW()+INTERVAL 1 DAY)
                OR (i.status IN ('ASSIGNED','IN_PROGRESS') AND i.deadline<=NOW()+INTERVAL 1 DAY))";
        foreach(DB::all($sql." AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id=IF(i.status='RESOLVED',r.student_id,a.assignee_id)
            AND n.event_key=CONCAT('due:',a.id,':',IF(i.status='RESOLVED','review',IF(i.deadline<=NOW(),'late','soon'))))") as $candidate) {
            DB::transaction(function() use ($sql,$candidate) {
                $i=DB::one($sql.' AND i.id=? FOR UPDATE',[$candidate['id']]);
                if (!$i) return;
                $rep=$i['report_id'];
                $key='due:'.$i['assignment'].':';
                if ($i['status']==='RESOLVED') {
                    self::send($i['student_id'],$key.'review','REVIEW_DUE','Sắp hết hạn xác nhận',
                        self::code($rep).' · Phản hồi trước '.date('H:i d/m/Y',strtotime($i['review_due_at'])),$rep,$i['id'],null,'IMPORTANT');
                    return;
                }
                $late=$i['overdue'];
                $key.=$late?'late':'soon';
                $msg=self::code($rep).' · Hạn xử lý '.date('H:i d/m/Y',strtotime($i['deadline']));
                self::send($i['assignee_id'],$key,$late?'OVERDUE':'DUE_SOON',$late?'Công việc quá hạn':'Sắp đến hạn xử lý',
                    $msg,$rep,$i['id'],null,$late?'URGENT':'IMPORTANT');
                if ($late) self::admins($key,'OVERDUE','Công việc quá hạn',$msg,$rep,$i['id'],null,'URGENT');
            });
        }
    }
}
