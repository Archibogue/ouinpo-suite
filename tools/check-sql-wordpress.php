<?php
// Run after installing WordPress with teacher=1 and students alice,bob.
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test')exit("Use only an isolated test WordPress: --sql-lab-test <wp-load.php>\n");
require $argv[2];
$n=0;function check($v,$label){global $n;if(!$v)throw new Exception('FAIL '.$label);$n++;echo "PASS $label\n";}
$alice=get_user_by('login','alice')->ID;$bob=get_user_by('login','bob')->ID;
function request($method,$id='',$body=null,$nonce=true){$r=new WP_REST_Request($method,'/ouinpo-sql/v1/items'.($id?'/'.$id:''));if($nonce)$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));if($body!==null){$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($body));}return rest_do_request($r);}
foreach([1,$alice,$bob] as $account)delete_transient('osql_rate_'.$account);
wp_set_current_user($bob);$restricted=new WP_User($bob);$savedRole=$restricted->roles[0];$restricted->set_role('subscriber');wp_set_current_user(0);wp_set_current_user($bob);
check(request('GET')->get_status()===403,'read-only WordPress account without SQL permission denied');$restricted->set_role($savedRole);wp_set_current_user(0);
$fixture=['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT * FROM metier;'];
wp_set_current_user(0);check(request('GET')->get_status()===401,'anonymous denied');
wp_set_current_user($alice);check(request('GET','',null,false)->get_status()===403,'missing nonce denied');
check(request('POST','',['payload'=>['db'=>'broken','sql'=>'']])->get_status()===400,'invalid SQLite rejected');
$r=request('POST','',['title'=>'Alice','payload'=>$fixture]);check($r->get_status()===200,'create database');$id=$r->get_data()['id'];
check(request('GET',$id)->get_data()['payload']===$fixture,'exact payload round trip');
check(request('POST',$id,['rev'=>1,'payload'=>$fixture])->get_data()['rev']===2,'save revision');
check(request('POST',$id,['rev'=>1,'payload'=>$fixture])->get_status()===409,'stale save blocked');
$v=request('GET',$id)->get_data()['versions'][0]['id'];
wp_set_current_user($bob);check(request('GET',$id)->get_status()===403,'other student read denied');
check(request('POST',$id,['rev'=>2,'payload'=>$fixture])->get_status()===403,'other student write denied');
check(request('DELETE',$id,[])->get_status()===403,'other student delete denied');
check(request('GET',$v)->get_status()===403,'other student history denied');
check(request('POST','',['kind'=>'space','payload'=>$fixture])->get_status()===403,'student distribution denied');
wp_set_current_user(1);$r=request('POST','',['kind'=>'space','title'=>'S09 métiers','members'=>"$alice,$bob",'payload'=>$fixture]);check($r->get_status()===200,'teacher distribute');$space=$r->get_data()['id'];
wp_set_current_user($alice);$aid=request('POST','',['clone'=>$space])->get_data()['id'];check($aid>0,'join session');check(request('POST','',['clone'=>$space])->get_data()['id']===$aid,'join idempotent');
wp_set_current_user($bob);$bid=request('POST','',['clone'=>$space])->get_data()['id'];check($bid!==$aid,'individual copies');
wp_set_current_user(1);check(request('GET',$aid)->get_status()===200,'teacher read individual work');check(request('POST',$id,['rev'=>2,'payload'=>request('GET',$v)->get_data()['payload']])->get_data()['rev']===3,'teacher restore individual');
check(request('GET',$bid)->get_data()['rev']==1,'other student unaffected');
wp_set_current_user($alice);for($i=3;$i<26;$i++){$res=request('POST',$id,['rev'=>$i,'payload'=>$fixture]);check($res->get_status()===200,'history write '.$i);}
check(count(request('GET',$id)->get_data()['versions'])===20,'history bounded at 20');
check(request('POST','',['payload'=>['db'=>$fixture['db'],'sql'=>str_repeat('x',100001)]])->get_status()===400,'script quota');
// Cleanup only the records created by this test, preserving unrelated rows.
wp_set_current_user(1);foreach([$id,$aid,$bid,$space] as $item)request('DELETE',$item,[]);
wp_set_current_user($bob);
$quota=[];for($i=0;$i<10;$i++){$r=request('POST','',['title'=>'quota test','payload'=>$fixture]);check($r->get_status()===200,'quota slot '.$i);$quota[]=$r->get_data()['id'];}
check(request('POST','',['payload'=>$fixture])->get_status()===429,'database count quota');
check(request('POST','',['payload'=>['db'=>base64_encode(str_repeat('x',2097153)),'sql'=>'']])->get_status()===400,'database byte quota');
foreach($quota as $item)request('DELETE',$item,[]);
set_transient('osql_rate_'.$bob,['time'=>time(),'n'=>60],60);
check(request('POST','',['payload'=>$fixture])->get_status()===429,'write rate quota');delete_transient('osql_rate_'.$bob);
$r=new WP_REST_Request('GET','/ouinpo-sql/v1/items');$r->set_header('X-WP-Nonce','invalid');check(rest_do_request($r)->get_status()===403,'forged nonce denied');
// A dedicated teacher role has dashboard rights without general administration.
$user=new WP_User($bob);$original=$user->roles;$user->set_role('ouinpo_teacher');wp_set_current_user(0);wp_set_current_user($bob);
check(\Ouinpo\Suite\Modules\SqlLab\Lab::teacher()&&!current_user_can('manage_options'),'dedicated teacher role');
$user->set_role($original[0]);wp_set_current_user(0);
echo "$n WordPress assertions passed\n";


