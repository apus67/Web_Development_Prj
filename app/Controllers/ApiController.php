<?php
namespace Controllers;
use Core\Database as DB;
use Models\User;
use Models\Report;
use Services\Workflow;
use Services\Notifications;
class ApiController {
    public function run(string $route): mixed {
        $method=$_SERVER['REQUEST_METHOD'];
        $d=str_contains($_SERVER['CONTENT_TYPE']??'','application/json') ? (json_decode(file_get_contents('php://input'),true)??[]) : $_POST;
        if ($method!=='GET' && !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??$d['_csrf']??'')) fail('Phiên làm việc hết hạn. Hãy tải lại trang.',403);
        if (in_array($route,['login','register','logout'],true)) {
            if ($method!=='POST') fail('Phương thức không hỗ trợ.',405);
            if ($route==='logout') { $_SESSION=[]; session_regenerate_id(true); return ['redirect'=>url('login')]; }
            if ($route==='register') {
                // Lấy thông tin đăng ký

                $email = User::email(
                    textInput($d, 'email', 3, 190)
                );

                $name = textInput(
                    $d,
                    'full_name',
                    2,
                    100
                );

                // Kiểm tra dữ liệu mật khẩu

                if (
                    !is_string($d['password'] ?? null) ||
                    !is_string($d['confirm_password'] ?? null)
                ) {
                fail(
                    'Vui lòng nhập đầy đủ mật khẩu và xác nhận mật khẩu.',
                    422
                );
                }

                $password = $d['password'];

                $confirmPassword = $d['confirm_password'];

                // Kiểm tra mật khẩu rỗng

                if ($password === '' || $confirmPassword === '') {

                    fail(
                        'Vui lòng nhập đầy đủ mật khẩu.',
                        422
                    );
                }

                // Không chấp nhận ký tự null

                if (str_contains($password, "\0")) {

                    fail(
                        'Mật khẩu chứa ký tự không hợp lệ.',
                        422
                    );
                }

                // Kiểm tra điều kiện mật khẩu hiện có

                User::password($password);

                // Kiểm tra xác nhận mật khẩu

                if ($password !== $confirmPassword) {

                    fail(
                        'Mật khẩu xác nhận không khớp.',
                        422
                    );
                }
                if (DB::one('SELECT id FROM users WHERE email=?',[$email])) fail('Email đã được đăng ký.',409);
                DB::insert('users',['email'=>$email,'password'=>password_hash($password,PASSWORD_BCRYPT,['cost'=>12]),'full_name'=>$name,'role'=>'STUDENT']);
                return ['redirect'=>url('login',['registered'=>1])];
            }
            $email=strtolower(trim($d['email']??''));
            $identity=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$email);
            $attempts=DB::one('SELECT COUNT(*) n FROM login_attempts WHERE identity_hash=? AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)',[$identity]);
            if ($attempts['n']>=10) fail('Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút.',429);
            $u=DB::one('SELECT * FROM users WHERE email=?',[$email]);
            if (!$u || !password_verify((string)($d['password']??''),$u['password']) || !$u['is_active']) { DB::insert('login_attempts',['identity_hash'=>$identity]); fail('Email hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.',401); }
            DB::query('DELETE FROM login_attempts WHERE identity_hash=?',[$identity]);
            // Tạo phiên đăng nhập mới

            session_regenerate_id(true);

            $_SESSION['user_id'] = $u['id'];

            $_SESSION['csrf'] = bin2hex(
                random_bytes(32)
            );

            // Dùng để vô hiệu hóa phiên cũ
            // sau khi mật khẩu thay đổi

            $_SESSION['auth_marker'] = hash(
                'sha256',
                $u['password']
            );
            return ['redirect'=>url($u['role']==='ADMIN'?'dashboard':'reports')];
        }
        $u=User::requireRole();
        // ==========================================
        // API ĐỔI MẬT KHẨU CÁ NHÂN
        // ==========================================

        if ($route === 'account/password') {

            // Chỉ chấp nhận POST

            if ($method !== 'POST') {

                fail(
                    'Phương thức không được hỗ trợ.',
                    405
                );
            }

            if (!is_array($d)) {

                fail(
                    'Dữ liệu gửi lên không hợp lệ.',
                    422
                );
            }

            // Đổi mật khẩu của chính tài khoản
            // đang đăng nhập

            User::changePassword(
                (int) $u['id'],
                $d
            );

            // Xóa phiên đăng nhập hiện tại

            $_SESSION = [];

            session_regenerate_id(true);

            $_SESSION['csrf'] = bin2hex(
                random_bytes(32)
            );

            // Trả kết quả về frontend

            return [

                'message' =>
                    'Đổi mật khẩu thành công.',

                'redirect' => url(
                    'login',
                    ['password_changed' => 1]
                )
            ];
        }
        if ($method==='GET' && $route==='notifications') {
            session_write_close();
            Notifications::reminders();
            $data=Notifications::inbox($u,(int)($_GET['page']??1));
            if ($u['role']==='ADMIN' && env('AI_DUPLICATES_ENABLED','true')!=='false') {
                $pending=DB::one("SELECT MAX(id) latest,COUNT(*) total FROM incident_reports WHERE status='PENDING'");
                if ($pending['total']>1) $data['pending_version']=$pending['latest'].'-'.$pending['total'];
            }
            return $data;
        }
        if ($method==='POST' && $route==='notifications/scan') {
            User::requireRole(['ADMIN']);
            session_write_close();
            $result=(new \Services\Duplicates())->groups($u,[],true);
            return ['availability'=>$result['availability']];
        }
        if ($method==='POST' && $route==='notifications/read-all') {
            Notifications::readAll($u['id'],(int)($d['through']??0));
            return [];
        }
        if ($method==='POST' && preg_match('~^notifications/([0-9]+)/read$~',$route,$m)) {
            Notifications::read($u['id'],(int)$m[1]);
            return [];
        }
        if ($method==='GET' && preg_match('~^(reports(/[0-9]+)?|stats|confirmations)$~',$route)) \Services\RepairReview::expire();
        if ($method==='POST' && preg_match('~^incidents/(\d+)/(confirm-repair|reopen|force-close)$~',$route,$m)) {
            User::requireRole([$m[2]==='force-close'?'ADMIN':'STUDENT']);
            \Services\RepairReview::decide($u,(int)$m[1],$m[2],$d);
            return [];
        }
        if ($route==='master' && $method==='GET') return [
            'buildings'=>DB::all('SELECT * FROM buildings WHERE is_active=1 ORDER BY name'),
            'floors'=>DB::all('SELECT * FROM floors WHERE is_active=1 ORDER BY id'),
            'locations'=>DB::all('SELECT * FROM locations WHERE is_active=1 ORDER BY name'),
            'categories'=>DB::all('SELECT * FROM categories WHERE is_active=1 ORDER BY name'),
            'departments'=>DB::all('SELECT * FROM departments WHERE is_active=1 ORDER BY name'),
            'staff'=>$u['role']==='ADMIN'?DB::all("SELECT u.id,u.full_name,u.department_id,COUNT(i.id) workload FROM users u LEFT JOIN incident_assignments a ON a.assignee_id=u.id AND a.is_current=1 LEFT JOIN incidents i ON i.id=a.incident_id AND i.status IN ('ASSIGNED','IN_PROGRESS') WHERE u.role='TECH_STAFF' AND u.is_active=1 GROUP BY u.id,u.full_name,u.department_id ORDER BY workload,u.full_name"):[],
        ];
        if ($route==='duplicates/approve-group' && $method==='POST') { User::requireRole(['ADMIN']); return (new \Services\GroupApproval())->approve($u,$d); }
        if ($route==='duplicates/check' && $method==='POST') { User::requireRole(['STUDENT']); session_write_close(); return (new \Services\Duplicates())->check($u,$d); }
        if ($route==='duplicates/groups' && $method==='GET') { User::requireRole(['ADMIN']); session_write_close(); return (new \Services\Duplicates())->groups($u,$_GET); }
        if ($route==='confirmations' && $method==='GET') { User::requireRole(['STUDENT']); return (new \Services\Duplicates())->mine($u,$_GET); }
        if (preg_match('~^reports/(\d+)/confirm$~',$route,$m) && $method==='POST') { User::requireRole(['STUDENT']); return (new \Services\Duplicates())->confirm($u,(int)$m[1],$d); }
        if ($route==='reports' && $method==='GET') return Report::listing($u,$_GET);
        if ($route==='reports' && $method==='POST') { User::requireRole(['STUDENT']); return ['id'=>Workflow::create($u,$d)]; }
        if (preg_match('~^reports/(\d+)(?:/(cancel|review))?$~',$route,$m)) {
            if ($method==='GET' && empty($m[2])) return Report::detail($u,(int)$m[1]);
            if ($method!=='POST') fail('Phương thức không hỗ trợ.',405);
            if (($m[2]??'')==='cancel') { User::requireRole(['STUDENT']); Workflow::cancel($u,(int)$m[1],$d); return []; }
            if (($m[2]??'')==='review') { User::requireRole(['ADMIN']); Workflow::review($u,(int)$m[1],$d); return []; }
        }
        if (preg_match('~^incidents/(\d+)/(assign|accept|progress|resolve)$~',$route,$m) && $method==='POST') {
            if ($m[2]==='assign') { User::requireRole(['ADMIN']); Workflow::assign($u,(int)$m[1],$d); }
            else { User::requireRole(['TECH_STAFF']); Workflow::staff($u,(int)$m[1],$m[2],$d); }
            return [];
        }
        if ($route==='stats' && $method==='GET') { User::requireRole(['ADMIN']); return (new \Services\Statistics())->get($_GET); }
        if ($route==='upload' && $method==='POST') return (new \Services\Cloudinary())->upload($u);
        if ($route==='media' && $method==='GET') return DB::all('SELECT id,url,created_at FROM media WHERE user_id=? AND report_id IS NULL AND resolution_id IS NULL AND feedback_resolution_id IS NULL ORDER BY id DESC',[$u['id']]);
        if (preg_match('~^media/(\d+)/delete$~',$route,$m) && $method==='POST') { (new \Services\Cloudinary())->delete($u,(int)$m[1]); return []; }
        if (preg_match('~^manage/(students|staff|categories|departments)(?:/(\d+))?$~',$route,$m)) { User::requireRole(['ADMIN']); return (new \Services\Administration())->handle($m[1],(int)($m[2]??0),$method,$d); }
        fail('Không tìm thấy API.',404);
    }
}
