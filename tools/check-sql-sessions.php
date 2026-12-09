<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test'||!str_contains($argv[2]??'','osql-integration'))exit('Dedicated local WordPress test only');
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);
$fixture=['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 1;'];
// Seed an old-format model and copy before WordPress performs the additive migration.
$raw=new mysqli('127.0.0.1','root','','osql_test',3397);$migration=[];
if(!$raw->query("SHOW COLUMNS FROM wp_ouinpo_sql LIKE 'settings'")->num_rows){
 $stmt=$raw->prepare("INSERT INTO wp_ouinpo_sql(owner,parent,kind,title,rev,payload,members,updated) VALUES(?,?,?,?,1,?,?,UTC_TIMESTAMP())");
 foreach([[1,0,'space','QA migration séance','[2]'],[2,0,'work','QA migration copie','[]']] as $i=>[$owner,$parent,$kind,$title,$members]){if($i)$parent=$migration[0];$payload=json_encode($fixture);$stmt->bind_param('iissss',$owner,$parent,$kind,$title,$payload,$members);$stmt->execute();$migration[]=$raw->insert_id;}
 $stmt->close();
}$raw->close();
require $argv[2];
use Ouinpo\Suite\Modules\SqlLab\{Lab,Sessions};
$n=0;function sc($ok,$label){global $n;if(!$ok)throw new Exception('FAIL '.$label);$n++;echo "PASS $label\n";}
function rq($method,$id='',$p=null){$r=new WP_REST_Request($method,'/ouinpo-sql/v1/items'.($id?'/'.$id:''));$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));if($p!==null){$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($p));}return rest_do_request($r);}
$ids=$migration;$original=get_current_user_id();
try{
 foreach([1,2,3] as $uid)delete_transient('osql_rate_'.$uid);wp_set_current_user(1);
 sc(get_option('ouinpo_suite_sql_lab_schema')==='2','additive settings schema installed automatically');
 if($migration){sc(Lab::row($migration[1])['payload']===wp_json_encode($fixture),'pre-upgrade individual data retained');sc(rq('DELETE',$migration[0],[])->get_status()===409,'pre-upgrade session protected');rq('DELETE',$migration[1],[]);sc(rq('DELETE',$migration[0],[])->get_status()===200,'legacy works deletable then legacy session deletable');}
 $create=function($p)use(&$ids){$r=rq('POST','',$p);sc($r->get_status()===200,'create '.($p['title']??'record'));$id=(int)$r->get_data()['id'];$ids[]=$id;return $id;};
 $a=$create(['title'=>'QA source A','payload'=>$fixture]);$second=$fixture;$second['sql']='SELECT 2;';$b=$create(['title'=>'QA source B','payload'=>$second]);
 $session=$create(['kind'=>'space','title'=>'QA séance','targets'=>['students'=>[2,3]],'source'=>['kind'=>'work','id'=>$a,'rev'=>1]]);
 sc(Lab::row($session)['payload']===Lab::row($a)['payload'],'saved base attached as exact snapshot');sc(Sessions::settings(Lab::row($session))['source']['id']===$a,'source association stored');
 $list=rq('GET')->get_data();$listed=array_values(array_filter($list,fn($r)=>(int)$r['id']===$session))[0];sc((int)$listed['copies']===0&&isset($listed['settings']),'teacher session list includes source and work counts');
 wp_set_current_user(2);$r=rq('POST','',['clone'=>$session]);$alice=(int)$r->get_data()['id'];$ids[]=$alice;sc($alice>0,'first student receives personal copy');$before=Lab::row($alice)['payload'];
 sc(rq('DELETE',$session,[])->get_status()===403,'student cannot delete session');sc(rq('POST',$session,['rev'=>1,'title'=>'forbidden'])->get_status()===403,'student cannot edit session');
 wp_set_current_user(1);sc(rq('DELETE',$session,[])->get_status()===409,'session deletion blocked while copy exists');sc(rq('DELETE',$a,[])->get_status()===409,'attached base deletion blocked while copy exists');
 $r=rq('POST',$session,['rev'=>1,'title'=>'QA renommée','source'=>['kind'=>'keep']]);sc($r->get_status()===200&&$r->get_data()['rev']===2,'edit title without resending database');sc(Lab::row($alice)['payload']===$before&&Sessions::copies($session)===1,'title edit leaves individual copy unchanged');sc(json_decode(Lab::row($session)['members'],true)===[2,3],'title edit preserves recipient snapshot');
 sc(rq('POST',$session,['rev'=>1,'title'=>'stale','source'=>['kind'=>'keep']])->get_status()===409,'stale session edit rejected');sc(Lab::row($session)['title']==='QA renommée','stale edit leaves latest title intact');
 $r=rq('POST',$session,['rev'=>2,'source'=>['kind'=>'work','id'=>$b,'rev'=>1]]);sc($r->get_status()===200&&$r->get_data()['rev']===3,'replace initial base explicitly');sc(Lab::row($alice)['payload']===$before,'replacement never overwrites started copy');sc(rq('DELETE',$a,[])->get_status()===409,'original source stays protected after replacement');sc(rq('DELETE',$b,[])->get_status()===409,'current attached source also protected');
 wp_set_current_user(3);$r=rq('POST','',['clone'=>$session]);$bob=(int)$r->get_data()['id'];$ids[]=$bob;sc(Lab::row($bob)['payload']===Lab::row($b)['payload'],'future student receives replaced initial base');
 wp_set_current_user(1);$r=rq('POST',$session,['rev'=>3,'targets'=>['students'=>[2]],'source'=>['kind'=>'keep']]);sc($r->get_status()===200,'edit recipients independently');sc(Lab::row($bob)['payload']===Lab::row($b)['payload'],'removed recipient work retained');
 wp_set_current_user(3);sc(rq('GET',$bob)->get_status()===200,'removed recipient can still read own work');sc(rq('GET',$session)->get_status()===403,'removed recipient cannot join session again');
 wp_set_current_user(1);$rev=(int)Lab::row($session)['rev'];sc(rq('DELETE',$session,['rev'=>$rev-1])->get_status()===409,'stale deletion rejected');
 sc(rq('DELETE',$alice,[])->get_status()===200,'teacher deletes one individual work');sc((bool)Lab::row($bob),'other individual work retained');sc(rq('DELETE',$session,[])->get_status()===409,'remaining work still protects session');
 sc(rq('DELETE',$a,[])->get_status()===200,'old source unlocked after its own works removed');sc(rq('DELETE',$b,[])->get_status()===409,'current source remains protected by remaining work');
 sc(rq('DELETE',$bob,[])->get_status()===200,'last individual work deletable');sc(Sessions::copies($session)===0,'work count updates');sc(rq('DELETE',$b,[])->get_status()===200,'source deletion allowed after all works removed');sc(Lab::row($session)['payload']===wp_json_encode($second),'session snapshot survives deletion of empty source');sc(rq('DELETE',$session,[])->get_status()===200,'session deletion allowed after all works removed');
 $file=$create(['kind'=>'space','title'=>'QA fichier','targets'=>['students'=>[2]],'source'=>['kind'=>'file','label'=>'demarrage.sqlite'],'payload'=>$fixture]);sc(Sessions::settings(Lab::row($file))['source']['label']==='demarrage.sqlite','file attachment label retained');
 sc(rq('POST','',['kind'=>'space','title'=>'QA missing','targets'=>['students'=>[2]],'source'=>['kind'=>'work','id'=>999999]])->get_status()===403,'missing source rejected');sc(rq('POST','',['kind'=>'space','title'=>'QA stale source','targets'=>['students'=>[2]],'source'=>['kind'=>'work','id'=>$file,'rev'=>0]])->get_status()===403,'session cannot masquerade as personal source');
 echo "$n session management assertions passed\n";
}finally{
 wp_set_current_user(1);global $wpdb;
 // Dedicated test records only, works first to respect the real deletion policy.
 foreach(array_reverse($ids) as $id){$row=Lab::row($id);if($row&&$row['kind']==='work')rq('DELETE',$id,[]);}
 foreach(array_reverse($ids) as $id)if(Lab::row($id))rq('DELETE',$id,[]);
 wp_set_current_user($original);
}
