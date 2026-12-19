<?php
namespace Services;
use Core\Database as DB;
class Embeddings {
    public const MODEL='Xenova/paraphrase-multilingual-MiniLM-L12-v2@2c4055b12046f11709e9df2c122e59ffbdc2f900:q8';
    public function vectors(array $reports,array $user,?string $draft=null): array {
        $result=[];$missing=[];$texts=[];
        foreach($reports as $r){
            $text=mb_substr($r['title'].'. '.$r['description'],0,3200);
            $hash=hash('sha256',$text);
            $row=DB::one('SELECT * FROM report_embeddings WHERE report_id=? AND model_version=? AND content_hash=?',[$r['id'],self::MODEL,$hash]);
            $v=$row?json_decode($row['vector_json'],true):null;
            if(self::valid($v))$result[$r['id']]=$v;
            else{$missing[]=['id'=>$r['id'],'hash'=>$hash];$texts[]=$text;}
        }
        if($draft!==null)$texts[]=mb_substr($draft,0,3200);
        if(!$texts)return $result;
        if(env('AI_DUPLICATES_ENABLED','true')==='false'||!env('AI_LOCAL_TOKEN'))throw new \RuntimeException('AI unavailable');
        $port=(int)env('AI_LOCAL_PORT','8091');
        $ch=curl_init('http://127.0.0.1:'.$port.'/embed');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['texts'=>$texts,'kind'=>$user['role']==='ADMIN'?'admin':'student','user_id'=>(int)$user['id']],JSON_UNESCAPED_UNICODE),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.env('AI_LOCAL_TOKEN')],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT_MS=>400,CURLOPT_TIMEOUT_MS=>5000]);
        $raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
        $out=json_decode($raw?:'',true);
        if($code!==200||($out['model']??'')!==self::MODEL||count($out['vectors']??[])!==count($texts))throw new \RuntimeException('AI unavailable');
        foreach($out['vectors'] as $v)if(!self::valid($v))throw new \RuntimeException('Invalid vectors');
        foreach($missing as $i=>$m){
            $v=$out['vectors'][$i];$result[$m['id']]=$v;
            DB::query('INSERT INTO report_embeddings(report_id,model_version,content_hash,vector_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE model_version=VALUES(model_version),content_hash=VALUES(content_hash),vector_json=VALUES(vector_json)',[$m['id'],self::MODEL,$m['hash'],json_encode($v)]);
        }
        if($draft!==null)$result['draft']=$out['vectors'][count($texts)-1];
        return $result;
    }
    private static function valid(mixed $v): bool {
        return is_array($v)&&count($v)===384&&count(array_filter($v,fn($x)=>is_numeric($x)&&is_finite((float)$x)))===384;
    }
}

