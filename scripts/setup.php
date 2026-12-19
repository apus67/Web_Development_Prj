<?php
// CLI only: creates a dedicated application database, never replaces an existing database.
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Core\Database as DB;
$dbName=env('DB_NAME','uit_fixed_php');
if (!preg_match('/^[a-zA-Z0-9_]+$/',$dbName)) throw new RuntimeException('Invalid database name');
$admin=new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4',env('DB_SETUP_USER','root'),env('DB_SETUP_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$admin->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("USE `$dbName`");
$admin->exec(file_get_contents(ROOT.'/database/schema.sql'));
require __DIR__.'/duplicate-schema.php';
upgradeDuplicates($admin);
require __DIR__.'/group-approval-schema.php';
upgradeGroupApproval($admin);
require __DIR__.'/repair-review-schema.php';
upgradeRepairReview($admin);
$dbUser=env('DB_USER');$dbPassword=env('DB_PASSWORD');
if ($dbUser!=='root') {
    $account=$admin->quote($dbUser)."@'127.0.0.1'";
    $admin->exec('CREATE USER IF NOT EXISTS '.$account.' IDENTIFIED BY '.$admin->quote($dbPassword));
    $admin->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON `$dbName`.* TO ".$account);
}
DB::transaction(function(){
    foreach(['Kỹ thuật cơ sở vật chất','Công nghệ thông tin'] as $name) DB::query('INSERT IGNORE INTO departments(name) VALUES(?)',[$name]);
    foreach(['Điện / Ổ cắm','Máy chiếu','Máy lạnh / Quạt','Mạng / Wifi','Bàn ghế / Cửa'] as $name) DB::query('INSERT IGNORE INTO categories(name) VALUES(?)',[$name]);
    $catalog=json_decode(file_get_contents(ROOT.'/database/uit-rooms.json'),true);
    foreach($catalog['rooms'] as $room) {
        if (!in_array($room['place_name'],['Nhà A','Nhà B','Nhà C','Nhà E']) || !in_array($room['room_type_code'],['LT','TH'])) continue;
        $building=str_replace('Nhà ','Tòa ',$room['place_name']); DB::query('INSERT IGNORE INTO buildings(name) VALUES(?)',[$building]);
        $bid=DB::one('SELECT id FROM buildings WHERE name=?',[$building])['id']; $fid=null;
        if ($room['floor']!==null && trim($room['floor'])!=='') {
            $floor='Tầng '.trim($room['floor']); DB::query('INSERT IGNORE INTO floors(building_id,name) VALUES(?,?)',[$bid,$floor]);$fid=DB::one('SELECT id FROM floors WHERE building_id=? AND name=?',[$bid,$floor])['id'];
        }
        DB::query('INSERT IGNORE INTO locations(building_id,floor_id,name,location_type) VALUES(?,?,?,?)',[$bid,$fid,$room['name'],$room['room_type_code']]);
    }
    $dept=DB::one('SELECT id FROM departments ORDER BY id LIMIT 1')['id'];
    $password=env('DEMO_PASSWORD');if (!$password) throw new RuntimeException('Set DEMO_PASSWORD for initial local accounts');
    foreach([['admin@gm.uit.edu.vn','Quản trị viên UIT','ADMIN',null],['student@gm.uit.edu.vn','Sinh viên trải nghiệm','STUDENT',null],['staff@gm.uit.edu.vn','Kỹ thuật viên UIT','TECH_STAFF',$dept]] as [$email,$name,$role,$department]) {
        if (!DB::one('SELECT id FROM users WHERE email=?',[$email])) DB::insert('users',['email'=>$email,'full_name'=>$name,'role'=>$role,'department_id'=>$department,'password'=>password_hash($password,PASSWORD_BCRYPT,['cost'=>12])]);
    }
});
echo "Setup OK: ".DB::one('SELECT COUNT(*) n FROM locations')['n']." locations; no existing reports overwritten.\n";
