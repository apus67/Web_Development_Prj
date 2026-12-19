<?php
namespace Services;
use Core\Database as DB;
class Duplicates {
    public function __construct(private ?Embeddings $embeddings=null) { $this->embeddings??=new Embeddings(); }
    private const BASE="SELECT r.*,l.name location_name,c.name category_name,i.id incident_id,i.status incident_status,(SELECT MAX(z.resolved_at) FROM incident_resolutions z WHERE z.incident_id=i.id) resolved_at,(SELECT COUNT(*) FROM report_confirmations f WHERE f.report_id=r.id) confirmation_count FROM incident_reports r JOIN locations l ON l.id=r.location_id JOIN categories c ON c.id=r.category_id LEFT JOIN incidents i ON i.report_id=COALESCE(r.duplicate_of_report_id,r.id)";
    private function target(int $id,bool $lock=false): array {
        if($lock){
            DB::one('SELECT id FROM incident_reports WHERE id=? FOR UPDATE',[$id]);
            DB::one('SELECT id FROM incidents WHERE report_id=? FOR UPDATE',[$id]);
        }
        $r=DB::one(self::BASE.' WHERE r.id=?',[$id]);
        if(!$r)fail('Không tìm thấy báo cáo.',404);
        return $r;
    }
    public static function version(array $r): string {
        return hash('sha256',json_encode([$r['id'],$r['status'],$r['updated_at'],$r['location_id'],$r['category_id'],$r['incident_status'],$r['resolved_at']]));
    }
    public static function summary(array $r): array {
        return ['report_id'=>(int)$r['id'],'reference'=>'BC'.str_pad($r['id'],4,'0',STR_PAD_LEFT),'summary'=>$r['category_name'].' tại '.$r['location_name'],'symptom'=>DuplicateRules::symptom($r['title'].' '.$r['description']),'incident_id'=>$r['incident_id']?(int)$r['incident_id']:null,'status'=>$r['incident_status']??$r['status'],'report_status'=>$r['status'],'expected_version'=>self::version($r),'reported_at'=>$r['created_at'],'resolved_at'=>in_array($r['incident_status'],['RESOLVED','CLOSED'],true)?$r['resolved_at']:null,'confirmation_count'=>(int)$r['confirmation_count']];
    }
    private function location(array $d):void{
        $id=(int)($d['location_id']??0);$category=(int)($d['category_id']??0);
        if(!DB::one('SELECT l.id FROM locations l JOIN buildings b ON b.id=l.building_id LEFT JOIN floors f ON f.id=l.floor_id WHERE l.id=? AND l.is_active=1 AND b.is_active=1 AND (l.floor_id IS NULL OR f.is_active=1)',[$id])||!DB::one('SELECT id FROM categories WHERE id=? AND is_active=1',[$category]))fail('Phòng hoặc danh mục không hợp lệ.');
    }
    private function threshold():float {
        $v=filter_var(env('AI_DUPLICATE_THRESHOLD','0.80'),FILTER_VALIDATE_FLOAT);
        return $v!==false&&$v>=0&&$v<=1?$v:0.80;
    }
    public function check(array $user,array $d):array {
        $observed=DuplicateRules::observation($d);
        textInput($d,'title',5,160);textInput($d,'description',10,3000);
        $this->location($d);
        if(env('AI_DUPLICATES_ENABLED','true')==='false')return ['availability'=>'unavailable','candidates'=>[]];
        try{
            $rows=DB::all(self::BASE." WHERE r.location_id=? AND r.category_id=? AND r.status IN ('PENDING','APPROVED') AND (r.status='PENDING' OR i.status NOT IN ('RESOLVED','CLOSED') OR (i.status IN ('RESOLVED','CLOSED') AND EXISTS(SELECT 1 FROM incident_resolutions z WHERE z.incident_id=i.id AND z.resolved_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)))) ORDER BY r.updated_at DESC,r.id DESC LIMIT 101",[(int)$d['location_id'],(int)$d['category_id']]);
            if(!$rows)return ['availability'=>'ready','candidates'=>[]];
            $partial=count($rows)>100;$rows=array_slice($rows,0,100);
            $vectors=$this->embeddings->vectors($rows,$user,$d['title'].'. '.$d['description']);
            $matches=[];
            foreach($rows as $r){
                $score=DuplicateRules::cosine($vectors['draft'],$vectors[$r['id']]);
                if($score<$this->threshold())continue;
                $kind=DuplicateRules::classify(in_array($r['incident_status'],['RESOLVED','CLOSED'],true)?$r['resolved_at']:null,$observed);
                $own=(int)$r['student_id']===(int)$user['id'];
                $matches[]=self::summary($r)+['kind'=>$kind,'is_own_report'=>$own,'can_confirm'=>!$own&&in_array($kind,['POSSIBLE_DUPLICATE','PAST_EVENT'],true),'rank'=>$score];
            }
            usort($matches,fn($a,$b)=>$b['rank']<=>$a['rank']);
            $matches=array_map(function($m){unset($m['rank']);return $m;},array_slice($matches,0,3));
            return ['availability'=>$partial?'partial':'ready','candidates'=>$matches];
        }catch(\Throwable $e){error_log('Duplicate check unavailable: '.get_class($e));return ['availability'=>'unavailable','candidates'=>[]];}
    }
    public function confirm(array $user,int $id,array $d):array {
        $observed=DuplicateRules::observation($d);$relative=DuplicateRules::relative($d);
        return DB::transaction(function()use($user,$id,$d,$observed,$relative){
            $r=$this->target($id,true);
            $old=DB::one('SELECT id FROM report_confirmations WHERE report_id=? AND student_id=?',[$id,$user['id']]);
            if($old)return ['id'=>(int)$old['id'],'already_confirmed'=>true];
            if(!in_array($r['status'],['PENDING','APPROVED'],true))fail('Báo cáo không còn nhận xác nhận. Bạn có thể gửi báo cáo riêng.',409);
            if((int)$r['student_id']===(int)$user['id'])fail('Bạn đã là người gửi báo cáo này.');
            if((int)($d['location_id']??0)!==(int)$r['location_id']||(int)($d['category_id']??0)!==(int)$r['category_id'])fail('Phòng hoặc danh mục đã thay đổi. Vui lòng kiểm tra lại.',409);
            if(!hash_equals(self::version($r),(string)($d['expected_version']??'')))fail('Báo cáo đã thay đổi. Vui lòng kiểm tra lại.',409);
            $kind=DuplicateRules::classify(in_array($r['incident_status'],['RESOLVED','CLOSED'],true)?$r['resolved_at']:null,$observed,$relative);
            if(!in_array($kind,['POSSIBLE_DUPLICATE','PAST_EVENT'],true))fail('Cần xác định thời điểm trước sửa chữa hoặc gửi báo cáo tái phát.',409);
            $id=DB::insert('report_confirmations',['report_id'=>$id,'student_id'=>$user['id'],'observed_at'=>$observed,'relative_to_repair'=>$relative]);
            return ['id'=>$id,'already_confirmed'=>false];
        });
    }
    public function recurrence(array $d,?string $observed):?int{
        $id=(int)($d['recurrence_of_incident_id']??0);
        if(!$id)return null;
        $i=DB::one('SELECT report_id FROM incidents WHERE id=?',[$id]);
        if(!$i)fail('Không tìm thấy sự cố tham chiếu.');
        $r=$this->target((int)$i['report_id'],true);
        if(!in_array($r['incident_status'],['RESOLVED','CLOSED'],true)||!$r['resolved_at']||$r['status']!=='APPROVED')fail('Sự cố tham chiếu chưa hoàn tất.',409);
        if((int)$r['location_id']!==(int)($d['location_id']??0)||(int)$r['category_id']!==(int)($d['category_id']??0))fail('Báo cáo tái phát phải cùng phòng và danh mục.');
        if(strtotime($r['resolved_at'])<time()-30*86400)fail('Sự cố tham chiếu đã ngoài khoảng 30 ngày.');
        if(DuplicateRules::classify($r['resolved_at'],$observed,DuplicateRules::relative($d))!=='POSSIBLE_RECURRENCE')fail('Thời điểm không thể hiện tái phát sau sửa chữa.',409);
        return $id;
    }
    public function mine(array $user,array $q):array{
        $count=(int)DB::one('SELECT COUNT(*) n FROM report_confirmations WHERE student_id=?',[$user['id']])['n'];
        $page=min(max(1,(int)($q['page']??1)),max(1,(int)ceil($count/10)));$offset=($page-1)*10;
        $rows=DB::all('SELECT * FROM report_confirmations WHERE student_id=? ORDER BY id DESC LIMIT 10 OFFSET '.$offset,[$user['id']]);
        return ['items'=>array_map(fn($f)=>['id'=>(int)$f['id'],'observed_at'=>$f['observed_at'],'confirmed_at'=>$f['created_at'],'report'=>self::summary($this->target((int)$f['report_id']))],$rows),'total'=>$count,'page'=>$page,'totalPages'=>(int)ceil($count/10)];
    }
    public function groups(array $user,array $q,bool $notifyOnly=false):array{
        $where=["r.status='PENDING'"];$args=[];
        foreach(['building_id'=>'r.building_id','floor_id'=>'l.floor_id'] as $key=>$col)if(!empty($q[$key])){$where[]=$col.'=?';$args[]=(int)$q[$key];}
        $where=implode(' AND ',$where);
        $total=(int)DB::one('SELECT COUNT(*) n FROM incident_reports r JOIN locations l ON l.id=r.location_id WHERE '.$where,$args)['n'];
        $rows=DB::all(self::BASE.' WHERE '.$where.' ORDER BY r.urgency IS NULL,r.urgency ASC,r.created_at ASC,r.id ASC LIMIT 200',$args);
        $buckets=[];
        foreach($rows as $r)$buckets[$r['location_id'].':'.$r['category_id'].':'.($r['recurrence_of_incident_id']??'root')][]=$r;
        $candidates=array_merge([], ...array_values(array_filter($buckets,fn($b)=>count($b)>1)));
        $out=['availability'=>$total>count($rows)?'partial':'ready','total_reports'=>$total,'considered_reports'=>count($rows),'items'=>[],'total'=>0,'page'=>1,'totalPages'=>0];
        if(env('AI_DUPLICATES_ENABLED','true')==='false'){$out['availability']='unavailable';return $out;}
        try{$vectors=$candidates?$this->embeddings->vectors($candidates,$user):[];}catch(\Throwable $e){$out['availability']='unavailable';return $out;}
        $fresh=DB::all(self::BASE.' WHERE '.$where.' ORDER BY r.urgency IS NULL,r.urgency ASC,r.created_at ASC,r.id ASC LIMIT 200',$args);
        $fingerprint=fn($items)=>hash('sha256',json_encode(array_map(fn($r)=>[$r['id'],$r['updated_at'],$r['title'],$r['description'],$r['category_id'],$r['recurrence_of_incident_id']],$items)));
        if($fingerprint($rows)!==$fingerprint($fresh)){$out['availability']='unavailable';return $out;}
        $groups=[];
        foreach($buckets as $bucket){
            $local=[];
            foreach($bucket as $r){
                $inserted=false;
                foreach($local as &$group){
                    $all=true;foreach($group as $peer)if(DuplicateRules::cosine($vectors[$r['id']]??[],$vectors[$peer['id']]??[])<$this->threshold()){$all=false;break;}
                    if($all){$group[]=$r;$inserted=true;break;}
                }unset($group);
                if(!$inserted)$local[]=[$r];
            }
            foreach($local as $g)if(count($g)>1)$groups[]=$g;
        }
        usort($groups,function($a,$b){
            $priority=['CRITICAL'=>0,'HIGH'=>1,'MEDIUM'=>2,'LOW'=>3,''=>4];
            return [$priority[$a[0]['urgency']??''],$a[0]['created_at'],$a[0]['id']]<=>[$priority[$b[0]['urgency']??''],$b[0]['created_at'],$b[0]['id']];
        });
        Notifications::groups($groups);
        if ($notifyOnly) return $out;
        $count=count($groups);$page=min(max(1,(int)($q['page']??1)),max(1,(int)ceil($count/10)));
        $out['total']=$count;$out['page']=$page;$out['totalPages']=(int)ceil($count/10);
        $out['items']=array_map(fn($g)=>['group_token'=>GroupApproval::token($g,$user),'reports'=>array_map(fn($r)=>\Models\Report::detail($user,(int)$r['id']),$g)],array_slice($groups,($page-1)*10,10));
        return $out;
    }
}

