<?php
namespace Services;
use Core\Database as DB;
use Models\User;
class Administration {
    public function handle(string $kind,int $id,string $method,array $d): mixed {
        $people=in_array($kind,['students','staff']); $table=$people?'users':$kind; $role=$kind==='students'?'STUDENT':'TECH_STAFF';
        if ($method==='GET') {
            if ($id) {
                $record=DB::one("SELECT * FROM $table WHERE id=?",[$id]);
                if (!$record || ($people && $record['role']!==$role)) fail('Không tìm thấy dữ liệu.',404);
                unset($record['password']);
                if ($kind==='departments') $record['members']=DB::all('SELECT id,full_name,email,is_active FROM users WHERE department_id=? ORDER BY full_name',[$id]);
                return $record;
            }
            if ($people) return DB::all('SELECT u.id,u.email,u.full_name,u.role,u.department_id,u.is_active,u.created_at,d.name department_name FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE u.role=? ORDER BY u.id DESC',[$role]);
            if ($kind==='departments') return DB::all("SELECT d.*,(SELECT COUNT(*) FROM users u WHERE u.department_id=d.id) member_count,(SELECT COUNT(*) FROM users u WHERE u.department_id=d.id AND u.is_active=1) active_staff_count,(SELECT COUNT(*) FROM incident_assignments a WHERE a.department_id=d.id) assignment_count,(SELECT COUNT(*) FROM incident_assignments a JOIN incidents i ON i.id=a.incident_id WHERE a.department_id=d.id AND a.is_current=1 AND i.status IN ('ASSIGNED','IN_PROGRESS')) ongoing_count,(SELECT COUNT(*) FROM buildings b WHERE b.default_department_id=d.id) building_count FROM departments d ORDER BY d.id DESC");
            return DB::all("SELECT * FROM $table ORDER BY id DESC");
        }
        if ($method!=='POST') fail('Phương thức không hỗ trợ.',405);
        return DB::transaction(function()use($kind,$id,$d,$people,$table,$role){
            $old=$id?DB::one("SELECT * FROM $table WHERE id=? FOR UPDATE",[$id]):null;
            if ($id && (!$old || ($people && $old['role']!==$role))) fail('Không tìm thấy dữ liệu.',404);
            if (($d['action']??'')==='delete') {
                if (!$old || $old['is_active']) fail('Chỉ được xóa dữ liệu đã ngừng hoạt động.');
                try { DB::query("DELETE FROM $table WHERE id=?",[$id]); } catch (\PDOException $e) { if ($e->getCode()==='23000') fail('Dữ liệu đã có lịch sử liên quan, chỉ có thể ngừng hoạt động.',409); throw $e; }
                return [];
            }
            $data=['is_active'=>!empty($d['is_active'])?1:0];
            if ($people) {
                $data['full_name']=textInput($d,'full_name',2,100); $data['email']=User::email(textInput($d,'email',3,190));
                $data['role']=$role; $data['department_id']=null;
                if ($kind==='staff') {
                    $department=(int)($d['department_id']??0);
                    $unchanged=$old && (int)$old['department_id']===$department;
                    if (!DB::one('SELECT id FROM departments WHERE id=?'.($unchanged?'':' AND is_active=1'),[$department])) fail('Vui lòng chọn phòng ban đang hoạt động.');
                    if ($old && (int)$old['department_id']!==$department && DB::one("SELECT a.id FROM incident_assignments a JOIN incidents i ON i.id=a.incident_id WHERE a.assignee_id=? AND a.is_current=1 AND i.status IN ('ASSIGNED','IN_PROGRESS') LIMIT 1",[$id])) fail('Không thể đổi phòng ban khi còn công việc đang xử lý.',409);
                    $data['department_id']=$department;
                }
                if (!$old || !empty($d['password'])) { User::password((string)($d['password']??'')); $data['password']=password_hash($d['password'],PASSWORD_BCRYPT,['cost'=>12]); }
            } else { $data['name']=textInput($d,'name',2,160); $data['description']=textInput($d,'description',0,2000); }
            $unique=$people?'email':'name';
            if (DB::one("SELECT id FROM $table WHERE $unique=? AND id<>?",[$data[$unique],$id])) fail('Tên hoặc email đã tồn tại, kể cả mục đã khóa.',409);
            if ($old) {
                DB::query("UPDATE $table SET ".implode(',',array_map(fn($key)=>"`$key`=?",array_keys($data))).' WHERE id=?',[...array_values($data),$id]);
            } else $id=DB::insert($table,$data);
            return ['id'=>$id];
        });
    }
}
