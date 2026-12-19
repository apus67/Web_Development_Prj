<?php
namespace Services;
use Core\Database as DB;
class Cloudinary {
    private function request(string $operation,array $params): array {
        $cloud=env('CLOUDINARY_CLOUD_NAME'); $secret=env('CLOUDINARY_API_SECRET'); $key=env('CLOUDINARY_API_KEY');
        if (!$cloud || !$secret || !$key || str_contains($cloud,'your_')) fail('Chưa cấu hình Cloudinary. Vui lòng bổ sung khóa trong .env.php-local.',503);
        $params['timestamp']=time(); $signed=$params; unset($signed['file']); ksort($signed);
        $parts=[]; foreach($signed as $k=>$v) $parts[]="$k=$v";
        $params['signature']=sha1(implode('&',$parts).$secret); $params['api_key']=$key;
        $ch=curl_init('https://api.cloudinary.com/v1_1/'.rawurlencode($cloud).'/image/'.$operation);
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$params,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>45,CURLOPT_CONNECTTIMEOUT=>10]);
        $raw=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $error=curl_error($ch); curl_close($ch);
        $out=json_decode($raw?:'',true);
        if ($code!==200 || !$out) { error_log('Cloudinary: '.($error?:($out['error']['message']??"HTTP $code"))); fail('Không kết nối được Cloudinary. Vui lòng thử lại hoặc kiểm tra cấu hình.',502); }
        return $out;
    }
    public function upload(array $u): array {
        $f=$_FILES['image']??null;
        if (!$f || $f['error']!==UPLOAD_ERR_OK) fail('Không nhận được ảnh tải lên.');
        if ($f['size']>5*1024*1024) fail('Ảnh không được quá 5 MB.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime,['image/jpeg','image/png','image/webp'],true) || !getimagesize($f['tmp_name'])) fail('Chỉ hỗ trợ ảnh JPG, PNG, WebP hợp lệ.');
        $r=$this->request('upload',['folder'=>'scrum_media','file'=>new \CURLFile($f['tmp_name'],$mime,'upload')]);
        $id=DB::insert('media',['public_id'=>$r['public_id'],'url'=>$r['secure_url'],'user_id'=>$u['id']]);
        return ['id'=>$id,'url'=>$r['secure_url']];
    }
    public function delete(array $u,int $id): void {
        DB::transaction(function()use($u,$id){
            $m=DB::one('SELECT * FROM media WHERE id=? FOR UPDATE',[$id]);
            if (!$m || (int)$m['user_id']!==(int)$u['id'] || $m['report_id'] || $m['resolution_id'] || $m['feedback_resolution_id']) fail('Chỉ được xóa ảnh tạm của bạn.',403);
            $this->request('destroy',['public_id'=>$m['public_id']]); DB::query('DELETE FROM media WHERE id=?',[$id]);
        });
    }
}
