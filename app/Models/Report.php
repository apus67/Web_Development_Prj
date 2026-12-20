<?php
namespace Models;
use Core\Database as DB;
class Report {
    public const SELECT="SELECT r.*,u.full_name student_name,u.email student_email,b.name building_name,l.name location_name,l.floor_id,f.name floor_name,c.name category_name,i.id incident_id,i.status incident_status,CASE WHEN i.status='CLOSED' AND r.duplicate_of_report_id IS NULL THEN (SELECT z.rating FROM incident_resolutions z WHERE z.incident_id=i.id ORDER BY z.id DESC LIMIT 1) END repair_rating,i.needs_review,i.review_due_at,i.reopen_count,i.deadline,i.urgency incident_urgency,a.assignee_id,a.department_id,s.full_name assignee_name,d.name department_name FROM incident_reports r JOIN users u ON u.id=r.student_id JOIN buildings b ON b.id=r.building_id JOIN locations l ON l.id=r.location_id LEFT JOIN floors f ON f.id=l.floor_id JOIN categories c ON c.id=r.category_id LEFT JOIN incidents i ON i.report_id=COALESCE(r.duplicate_of_report_id,r.id) LEFT JOIN incident_assignments a ON a.incident_id=i.id AND a.is_current=1 LEFT JOIN users s ON s.id=a.assignee_id LEFT JOIN departments d ON d.id=a.department_id";
    public static function listing(array $u,array $q): array {
        $where=['1=1']; $args=[];
        if ($u['role']==='STUDENT') { $where[]='r.student_id=?'; $args[]=$u['id']; }
        if ($u['role']==='TECH_STAFF') { if (!$u['department_id']) fail('Chưa được gán phòng ban.',403); $where[]='a.assignee_id=?'; $where[]='r.duplicate_of_report_id IS NULL'; $args[]=$u['id']; }
        if (($q['view']??'')==='pending') $where[]="r.status='PENDING'";
        if (($q['view']??'')==='incidents') { $where[]='i.id IS NOT NULL'; $where[]='r.duplicate_of_report_id IS NULL'; }
        foreach (['building_id'=>'r.building_id','floor_id'=>'l.floor_id','category_id'=>'r.category_id','location_id'=>'r.location_id'] as $key=>$col) if (!empty($q[$key])) { $where[]="$col=?"; $args[]=(int)$q[$key]; }
        if (($q['scope']??'')==='approved') $where[]="r.status='APPROVED'";
        if (($q['scope']??'')==='active') $where[]="r.status IN ('PENDING','APPROVED')";
        foreach (['from'=>'>=','to'=>'<'] as $key=>$operator) if (!empty($q[$key])) {
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$q[$key]);
            if (!$parsed || $parsed->format('Y-m-d')!==$q[$key]) fail('Khoảng ngày không hợp lệ.');
            $where[]="r.created_at $operator ?";$args[]=$q[$key];
        }
        if (!empty($q['urgency'])) { if ($q['urgency']==='UNSET') $where[]='r.urgency IS NULL'; else { $where[]='r.urgency=?';$args[]=$q['urgency']; } }
        if (!empty($q['search'])) { $where[]='(r.title LIKE ? OR l.name LIKE ?)'; $args[]='%'.$q['search'].'%'; $args[]='%'.$q['search'].'%'; }
        // ==========================================
        // THỐNG KÊ CÁ NHÂN SINH VIÊN VÀ KỸ THUẬT VIÊN
        // ==========================================

        $personalStats = null;

        if (in_array($u['role'], ['STUDENT', 'TECH_STAFF'], true)) {

            // Dùng lại truy vấn đã được phân quyền
            $statsBase = self::SELECT
        .       ' WHERE '
        .       implode(' AND ', $where);

            // Thống kê toàn bộ dữ liệu trước khi phân trang
            $statsSql = "
                SELECT

                    COUNT(*) AS total,

                    COUNT(
                        CASE
                            WHEN x.status = 'PENDING'
                            THEN 1
                        END
                    ) AS pending,

                    COUNT(
                        CASE
                            WHEN x.incident_status = 'ASSIGNED'
                            THEN 1
                        END
                    ) AS assigned,

                    COUNT(
                        CASE
                            WHEN x.incident_status = 'IN_PROGRESS'
                            THEN 1
                        END
                    ) AS in_progress,

                    COUNT(
                        CASE
                            WHEN x.incident_status IN (
                                'ASSIGNED',
                                'IN_PROGRESS'
                            )
                            THEN 1
                        END
                    ) AS open_work,

                    COUNT(
                        CASE
                            WHEN x.incident_status = 'RESOLVED'
                            THEN 1
                        END
                    ) AS resolved,

                    COUNT(
                        CASE
                            WHEN x.incident_status = 'CLOSED'
                            THEN 1
                        END
                    ) AS closed

                FROM (
                    $statsBase
                ) AS x
            ";

            $statsResult = DB::one($statsSql, $args);

            $personalStats = [

                'total' => (int) $statsResult['total'],

                'pending' => (int) $statsResult['pending'],

                'assigned' => (int) $statsResult['assigned'],

                'in_progress' => (int) $statsResult['in_progress'],

                'open_work' => (int) $statsResult['open_work'],

                'resolved' => (int) $statsResult['resolved'],

                'closed' => (int) $statsResult['closed']
            ];
        }
        if (!empty($q['status'])) {
            if ($q['status']==='REVIEW_REQUIRED') $where[]='i.needs_review=1 AND r.duplicate_of_report_id IS NULL';
            elseif ($q['status']==='OPEN_WORK') { $where[]="i.status IN ('ASSIGNED','IN_PROGRESS')"; if($u['role']==='ADMIN')$where[]='r.duplicate_of_report_id IS NULL'; }
            else {
                $reportStatus=in_array($q['status'],['PENDING','APPROVED','REJECTED','CANCELLED','DUPLICATE'],true);
                $where[]=$reportStatus?'r.status=?':'i.status=?'; $args[]=$q['status'];
                if(!$reportStatus && $u['role']==='ADMIN')$where[]='r.duplicate_of_report_id IS NULL';
            }
        }
        
        $base=self::SELECT.' WHERE '.implode(' AND ',$where);
        $total=(int)DB::one('SELECT COUNT(*) total FROM ('.$base.') x',$args)['total'];
        $page=min(max(1,(int)($q['page']??1)),max(1,(int)ceil($total/10))); $offset=($page-1)*10;
        $order=($q['view']??'')==='pending'?'r.urgency IS NULL,r.urgency ASC,r.created_at ASC,r.id ASC':($u['role']==='TECH_STAFF'?'i.urgency ASC,i.deadline IS NULL,i.deadline ASC,r.id DESC':(($q['view']??'')==='incidents'?'i.urgency ASC,i.created_at DESC,i.id DESC':'r.id DESC'));
        return [

            'items' => DB::all(
                $base . " ORDER BY $order LIMIT 10 OFFSET $offset",
                $args
            ),

            'total' => $total,

            'page' => $page,

            'totalPages' => (int) ceil($total / 10),

            'personalStats' => $personalStats
        ];
    }
    public static function detail(array $u,int $id): array {
        $r=DB::one(self::SELECT.' WHERE r.id=?',[$id]);
        if (!$r) fail('Không tìm thấy báo cáo.',404);
        if (($u['role']==='STUDENT' && (int)$r['student_id']!==(int)$u['id']) || ($u['role']==='TECH_STAFF' && (int)$r['assignee_id']!==(int)$u['id'])) fail('Không có quyền xem báo cáo.',403);
        $r['grouped_report_count']=(int)DB::one('SELECT COUNT(*) n FROM incident_reports WHERE duplicate_of_report_id=?',[$r['duplicate_of_report_id']??$r['id']])['n'];
        $r['confirmation_count']=(int)DB::one('SELECT COUNT(*) n FROM report_confirmations WHERE report_id=?',[$id])['n'];
        $r['media']=DB::all('SELECT id,url FROM media WHERE report_id=?',[$id]);
        $r['histories']=DB::all("SELECT h.*,COALESCE(u.full_name,'Hệ thống') actor_name FROM histories h LEFT JOIN users u ON u.id=h.actor_id WHERE report_id=? ORDER BY h.id DESC",[$id]);
        $r['notes']=DB::all('SELECT n.*,u.full_name author_name FROM incident_progress_notes n JOIN users u ON u.id=n.author_id WHERE incident_id=? ORDER BY n.id DESC',[$r['incident_id']??0]);
        $r['resolutions']=DB::all('SELECT z.*,u.full_name technician FROM incident_resolutions z JOIN users u ON u.id=z.resolved_by_id WHERE z.incident_id=? ORDER BY z.id DESC',[$r['incident_id']??0]);
        foreach ($r['resolutions'] as &$repair) {
            $repair['media']=DB::all('SELECT id,url FROM media WHERE resolution_id=?',[$repair['id']]);
            if ($r['duplicate_of_report_id']) {
                unset($repair['reopen_reason'],$repair['rating']);
            } else {
                $repair['feedback_media']=DB::all('SELECT id,url FROM media WHERE feedback_resolution_id=?',[$repair['id']]);
            }
        }
        unset($repair);
        $r['resolution']=$r['resolutions'][0]??null;
        $r['reopen_limit']=\Services\RepairReview::MAX_REOPENS;
        return $r;
    }
}
