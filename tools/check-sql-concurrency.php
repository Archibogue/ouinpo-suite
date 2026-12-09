<?php
// Only run on the disposable local integration WordPress.
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test'||!str_contains($argv[2]??'','osql-integration'))exit('Dedicated local WordPress test only');
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);require $argv[2];
use Ouinpo\Suite\Modules\SqlLab\Lab;
function req($method,$id,$p){$r=new WP_REST_Request($method,'/ouinpo-sql/v1/items'.($id?'/'.$id:''));$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($p));return rest_do_request($r);}
if(($argv[3]??'')==='worker'){
 $mode=$argv[4];wp_set_current_user($mode==='clone'?2:1);$deadline=microtime(true)+15;
 while(!is_file($argv[6])&&microtime(true)<$deadline)usleep(10000);
 $r=$mode==='clone'?req('POST','',['clone'=>(int)$argv[5]]):req('DELETE',(int)$argv[5],[]);
 echo json_encode(['status'=>$r->get_status(),'data'=>$r->get_data()]);exit;
}
$ids=[];$rounds=6;
try{
 wp_set_current_user(1);foreach([1,2] as $u)delete_transient('osql_rate_'.$u);
 for($i=0;$i<$rounds;$i++){
  $p=['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 1;'];
  $r=req('POST','',['kind'=>'space','title'=>'QA concurrent '.$i,'members'=>[2],'source'=>['kind'=>'file','label'=>'concurrent.sqlite'],'payload'=>$p]);
  if($r->get_status()!==200)throw new Exception('create failed');$id=$r->get_data()['id'];$ids[]=$id;
  $gate=__DIR__.'/../tmp/sql-gate-'.uniqid();$workers=[];
  foreach(['clone','delete'] as $mode){$proc=proc_open([PHP_BINARY,__FILE__,'--sql-lab-test',$argv[2],'worker',$mode,(string)$id,$gate],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($proc))throw new Exception('worker failed');fclose($pipes[0]);$workers[]=[$proc,$pipes];}
  touch($gate);$out=[];
  foreach($workers as [$proc,$pipes]){$json=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);$out[]=json_decode($json,true);if($code||!end($out))throw new Exception('worker error '.$err.' '.$json);}
  unlink($gate);[$clone,$delete]=$out;
  if(!in_array([$clone['status'],$delete['status']],[[200,409],[403,200]],true))throw new Exception('Unsafe outcome '.json_encode($out));
  if($clone['status']===200){$copy=$clone['data']['id'];$ids[]=$copy;if(!Lab::row($id)||!Lab::row($copy))throw new Exception('orphaned copy');req('DELETE',$copy,[]);}
  req('DELETE',$id,[]);echo 'PASS concurrent join/delete round '.($i+1).' '.json_encode([$clone['status'],$delete['status']])."\n";
 }
 echo "$rounds concurrency scenarios passed\n";
}finally{wp_set_current_user(1);foreach(array_reverse($ids) as $id)if(Lab::row($id))req('DELETE',$id,[]);}
