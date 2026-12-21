<?php // Ishlab turgan botni tekshiradi: php tests/livecheck.php (bot papkasidan). Faqat o'qiydi, ism va telefonni chiqarmaydi
$c=require 'config.php'; $url=trim(file_get_contents('data/api-url.txt'));
function sign(array $f,string $t):string{ksort($f);$x=implode("\n",array_map(fn($k,$v)=>"$k=$v",array_keys($f),$f));$f['hash']=hash_hmac('sha256',$x,hash_hmac('sha256',$t,'WebAppData',true));return http_build_query($f);}
function ask($url,$init){$h=curl_init($url);curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_POST=>1,CURLOPT_HTTPHEADER=>['Content-Type: text/plain','Origin: https://agulomov-11.github.io'],CURLOPT_HEADER=>1,CURLOPT_TIMEOUT=>15,CURLOPT_DOH_URL=>'https://1.1.1.1/dns-query',CURLOPT_POSTFIELDS=>json_encode(['action'=>'load','initData'=>$init])]);$t=microtime(true);$r=curl_exec($h);[$hd,$b]=explode("\r\n\r\n",$r,2)+['',''];preg_match('/allow-origin: (\S+)/i',$hd,$m);return [curl_getinfo($h,CURLINFO_HTTP_CODE),json_decode($b,true),$m[1]??'-',round(microtime(true)-$t,2)];}
$admin=(int)explode(',',$c['admin_id'])[0];
foreach(['usta'=>$admin,'begona mijoz'=>123] as $n=>$id){[$code,$d,$o,$s]=ask($url,sign(['auth_date'=>time(),'user'=>json_encode(['id'=>$id])],$c['token']));echo "$n: $code, admin=",var_export($d['admin']??null,true),", hamma navbatlar=",isset($d['all'])?count($d['all']):"yo'q",", o'ziniki=",count($d['b']??[]),", CORS $o, $s s\n";}
[$code,$d]=ask($url,sign(['auth_date'=>time(),'user'=>json_encode(['id'=>$admin])],'1:SOXTA'));echo "soxta usta: $code\n";
[$code]=ask($url.'/config.php','');echo "fayl so'rovi: $code\n";
