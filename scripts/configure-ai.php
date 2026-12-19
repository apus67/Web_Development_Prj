<?php
if(PHP_SAPI!=='cli')exit(1);
$path=dirname(__DIR__).'/.env.php-local';
if(!is_file($path))throw new RuntimeException('Create .env.php-local first');
$text=file_get_contents($path);$values=[];
foreach(explode("\n",$text) as $line){if(str_contains($line,'=')){[$k,$v]=explode('=',$line,2);$values[trim($k)]=trim($v);}}
$defaults=['AI_DUPLICATES_ENABLED'=>'true','AI_DUPLICATE_THRESHOLD'=>'0.80','AI_MODEL_OFFLINE'=>'false','AI_LOCAL_PORT'=>'8091'];
foreach($defaults as $k=>$v)if(!array_key_exists($k,$values))$text.="\n$k=$v";
if(empty($values['AI_LOCAL_TOKEN'])||str_contains($values['AI_LOCAL_TOKEN'],'replace_')){
 $text=preg_replace('/^AI_LOCAL_TOKEN=.*$/m','',$text);
 $text.="\nAI_LOCAL_TOKEN=".bin2hex(random_bytes(32));
}
if(file_put_contents($path,rtrim($text)."\n",LOCK_EX)===false)throw new RuntimeException('Cannot write configuration');
echo "AI configuration ready. Local token kept private. Restart Node after changing settings.\n";

