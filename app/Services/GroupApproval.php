<?php
namespace Services;
use Core\Database as DB;

/** Approval is an explicit admin decision over a signed, time-limited AI snapshot. */
class GroupApproval {
    public static function fingerprint(array $r):string {
        return hash('sha256',json_encode([
            (int)$r['id'],$r['status'],$r['updated_at'],$r['title'],$r['description'],
            (int)$r['building_id'],(int)$r['location_id'],(int)$r['category_id'],
            $r['urgency'],$r['observed_at'],$r['recurrence_of_incident_id']??null,
            $r['duplicate_of_report_id']??null
        ],JSON_UNESCAPED_UNICODE));
    }
    private static function key():string {
        $key=env('AI_LOCAL_TOKEN');
        if(strlen($key)<32)throw new \RuntimeException('Local AI signing key not configured');
        return $key;
    }
    public static function token(array $reports,array $admin):string {
        $rows=[];
        foreach($reports as $r)$rows[(int)$r['id']]=self::fingerprint($r);
        ksort($rows,SORT_NUMERIC);
        $json=json_encode(['admin_id'=>(int)$admin['id'],'expires'=>time()+900,'rows'=>$rows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $body=rtrim(strtr(base64_encode($json),'+/','-_'),'=');
        return $body.'.'.hash_hmac('sha256',$body,self::key());
    }
    private static function read(string $token,array $admin):array {
        if(strlen($token)>40000||substr_count($token,'.')!==1)fail('Thông tin nhóm không hợp lệ.',422);
        [$body,$signature]=explode('.',$token,2);
        if(!hash_equals(hash_hmac('sha256',$body,self::key()),$signature))fail('Thông tin nhóm không hợp lệ. Hãy làm mới danh sách.',403);
        $snapshot=json_decode(base64_decode(strtr($body,'-_','+/'),true)?:'',true);
        if(!is_array($snapshot)||!is_array($snapshot['rows']??null)||count($snapshot['rows'])<2||count($snapshot['rows'])>200)fail('Thông tin nhóm không hợp lệ.');
        if(($snapshot['admin_id']??null)!==(int)$admin['id'])fail('Nhóm không thuộc phiên quản trị hiện tại.',403);
        if(($snapshot['expires']??0)<time())fail('Danh sách nhóm đã hết hạn. Hãy làm mới và đối chiếu lại.',409);
        foreach($snapshot['rows'] as $id=>$hash)if(!ctype_digit((string)$id)||(int)$id<1||!is_string($hash))fail('Thông tin nhóm không hợp lệ.');
        return $snapshot;
    }
    public function approve(array $admin,array $d):array {
        if(($admin['role']??'')!=='ADMIN')fail('Bạn không có quyền duyệt nhóm.',403);
        $snapshot=self::read((string)($d['group_token']??''),$admin);
        $representative=(int)($d['representative_id']??0);
        if(!array_key_exists($representative,$snapshot['rows']))fail('Báo cáo đại diện phải nằm trong nhóm.');
        $urgency=$d['urgency']??'';
        if(!in_array($urgency,Workflow::URGENCIES,true))fail('Vui lòng xác nhận mức độ khẩn cấp.');
        $reason=textInput($d,'reason',0,1000);
        $ids=array_map('intval',array_keys($snapshot['rows']));sort($ids,SORT_NUMERIC);
        $marks=implode(',',array_fill(0,count($ids),'?'));
        return DB::transaction(function()use($admin,$snapshot,$representative,$urgency,$reason,$ids,$marks){
            // Consistent lock order serializes overlapping group approvals.
            $reports=DB::all("SELECT * FROM incident_reports WHERE id IN ($marks) ORDER BY id FOR UPDATE",$ids);
            if(count($reports)!==count($ids))fail('Một báo cáo trong nhóm không còn tồn tại. Hãy làm mới.',409);
            $first=$reports[0];
            foreach($reports as $r){
                if($r['status']!=='PENDING'||$r['duplicate_of_report_id']!==null||
                    !hash_equals($snapshot['rows'][$r['id']],self::fingerprint($r)))fail('Nhóm đã thay đổi hoặc có báo cáo đã xử lý. Hãy làm mới và đối chiếu lại.',409);
                if($r['location_id']!==$first['location_id']||$r['category_id']!==$first['category_id']||$r['recurrence_of_incident_id']!==$first['recurrence_of_incident_id'])fail('Nhóm không cùng vị trí, danh mục hoặc lần tái phát.',409);
            }
            if(DB::one("SELECT id FROM incidents WHERE report_id IN ($marks) LIMIT 1",$ids))fail('Nhóm đã có sự cố xử lý. Hãy làm mới.',409);
            if(!DB::one('SELECT id FROM categories WHERE id=? AND is_active=1',[$first['category_id']]))fail('Danh mục của nhóm không hoạt động.');
            DB::query("UPDATE incident_reports SET status='APPROVED',urgency=? WHERE id=?",[$urgency,$representative]);
            $incident=DB::insert('incidents',['report_id'=>$representative,'urgency'=>$urgency]);
            $reference='BC'.str_pad($representative,4,'0',STR_PAD_LEFT);
            Workflow::history($representative,(int)$admin['id'],'CREATED',null,'PENDING_ASSIGNMENT');
            Workflow::history($representative,(int)$admin['id'],'APPROVED','PENDING','APPROVED','Duyệt đại diện cho nhóm '.count($ids).' báo cáo.'.($reason?' '.$reason:''));
            foreach($ids as $id)if($id!==$representative){
                DB::query("UPDATE incident_reports SET status='DUPLICATE',duplicate_of_report_id=? WHERE id=?",[$representative,$id]);
                Workflow::history($id,(int)$admin['id'],'GROUPED_AS_DUPLICATE','PENDING','DUPLICATE','Cùng sự cố với '.$reference.'. Theo dõi tiến độ qua báo cáo của bạn.'.($reason?' '.$reason:''));
            }
            return ['representative_id'=>$representative,'incident_id'=>$incident,'grouped_report_ids'=>array_values(array_diff($ids,[$representative])),'total_reports'=>count($ids)];
        });
    }
}

