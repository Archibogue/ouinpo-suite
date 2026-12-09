<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test')exit('Isolated WordPress only');
require $argv[2];
use Ouinpo\Suite\Modules\SqlLab\{Audience,Lab};
use Ouinpo\Suite\Core\Capabilities;
$n=0;function audienceCheck($ok,$label){global $n;if(!$ok)throw new Exception('FAIL '.$label);$n++;echo "PASS $label\n";}
function audienceRequest($method,$path,$payload=null){$r=new WP_REST_Request($method,'/ouinpo-sql/v1/'.$path);$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));if($payload!==null){$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($payload));}return rest_do_request($r);}
$alice=(int)get_user_by('login','alice')->ID;$bob=(int)get_user_by('login','bob')->ID;
$groups=[];$items=[];$term=0;$meta=[];$gt=$wpdb->prefix.'ouin_exo_groups';$mt=$wpdb->prefix.'ouin_exo_group_members';$originalUser=get_current_user_id();
$fixture=['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 1;'];
try{
 wp_set_current_user(1);delete_transient('osql_rate_1');delete_transient('osql_rate_'.$alice);delete_transient('osql_rate_'.$bob);
 foreach(['QA SQL groupe A','QA SQL groupe B','QA SQL groupe vide'] as $label){$wpdb->insert($gt,['label'=>$label]);if(!$wpdb->insert_id)throw new Exception('Test group creation failed');$groups[]=(int)$wpdb->insert_id;}
 foreach([[$groups[0],$alice],[$groups[0],1],[$groups[1],$bob]] as [$g,$u])$wpdb->insert($mt,['group_id'=>$g,'user_id'=>$u,'role'=>'student']);
 if(!taxonomy_exists('ouinpo_classe'))register_taxonomy('ouinpo_classe','user');
 $created=wp_insert_term('QA SQL classe '.uniqid(),'ouinpo_classe');if(is_wp_error($created))throw new Exception($created->get_error_message());$term=(int)$created['term_id'];
 foreach([$alice,$bob] as $u){$meta[$u]=get_user_meta($u,'ouinpo_user_classes',true);update_user_meta($u,'ouinpo_user_classes',[$term]);}
 $r=audienceRequest('GET','audience');audienceCheck($r->get_status()===200,'teacher can load audience catalog');$catalog=$r->get_data();
 $groupRows=array_column($catalog['groups'],null,'id');$classRows=array_column($catalog['classes'],null,'id');$studentRows=array_column($catalog['students'],null,'id');
 audienceCheck(isset($groupRows[$groups[0]],$groupRows[$groups[1]]),'shared assignment groups available');
 audienceCheck(isset($classRows[$term])&&count($classRows[$term]['students'])===2,'profile class resolves its students');
 audienceCheck(isset($studentRows[$alice])&&str_contains($studentRows[$alice]['label'],'alice'),'student names and login labels');
 audienceCheck(!isset($studentRows[1])&&!in_array(1,$groupRows[$groups[0]]['students'],true),'teachers excluded even if roster row says student');
 foreach([
  [['groups'=>[$groups[0]]],[$alice],'whole group'],
  [['classes'=>[$term]],[$alice,$bob],'whole profile class'],
  [['students'=>[$bob]],[$bob],'individual student'],
  [['groups'=>[$groups[0],$groups[1]],'classes'=>[$term],'students'=>[$alice,$bob]],[$alice,$bob],'union and deduplication']
 ] as [$targets,$expected,$label]){
  $r=audienceRequest('POST','items',['kind'=>'space','title'=>'QA '.$label,'targets'=>$targets,'payload'=>$fixture]);audienceCheck($r->get_status()===200,'create '.$label);$id=$r->get_data()['id'];$items[]=$id;
  $actual=array_map('intval',json_decode(Lab::row($id)['members'],true));sort($actual);sort($expected);audienceCheck($actual===$expected,'exact snapshot '.$label);
 }
 $space=end($items);
 foreach([[],['groups'=>[$groups[2]]],['students'=>[1]],['students'=>[999999999]],['groups'=>[999999999]],['classes'=>[999999999]],['students'=>'2,3'],['students'=>[-2]],['students'=>[$alice],'unknown'=>[]]] as $targets){$r=audienceRequest('POST','items',['kind'=>'space','targets'=>$targets,'payload'=>$fixture]);audienceCheck($r->get_status()===400,'invalid or empty audience rejected');}
 $wpdb->delete($mt,['group_id'=>$groups[1],'user_id'=>$bob]);audienceCheck(in_array($bob,array_map('intval',json_decode(Lab::row($space)['members'],true)),true),'later roster change does not rewrite session recipients');
 wp_set_current_user($alice);audienceCheck(audienceRequest('GET','audience')->get_status()===403,'student cannot enumerate classmates');$r=audienceRequest('POST','items',['clone'=>$space]);$aid=$r->get_data()['id'];$items[]=$aid;
 wp_set_current_user($bob);$r=audienceRequest('POST','items',['clone'=>$space]);$bid=$r->get_data()['id'];$items[]=$bid;audienceCheck($aid>0&&$bid>0&&$aid!==$bid,'distributed session yields independent student copies');audienceCheck(audienceRequest('GET','items/'.$aid)->get_status()===403,'student cannot read another copy');
 wp_set_current_user(1);$r=audienceRequest('POST','items',['kind'=>'space','members'=>"$alice,$bob",'payload'=>$fixture]);audienceCheck($r->get_status()===200,'legacy recipient API remains compatible');$items[]=$r->get_data()['id'];
 echo "$n audience assertions passed\n";
}finally{
 wp_set_current_user(1);foreach($items as $id){$wpdb->query($wpdb->prepare('DELETE FROM '.Lab::table()." WHERE id=%d OR (parent=%d AND kind='version')",$id,$id));}
 foreach($groups as $g){$wpdb->delete($mt,['group_id'=>$g]);$wpdb->delete($gt,['id'=>$g]);}
 foreach($meta as $u=>$value){if($value==='')delete_user_meta($u,'ouinpo_user_classes');else update_user_meta($u,'ouinpo_user_classes',$value);}
 if($term)wp_delete_term($term,'ouinpo_classe');wp_set_current_user($originalUser);
}
