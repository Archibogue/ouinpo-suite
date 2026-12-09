<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test'||!str_contains($argv[2]??'','osql-integration'))exit('Isolated WordPress only');
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);require $argv[2];
use Ouinpo\Suite\Modules\SqlLab\{Audience,Lab,ClassExport};
use Ouinpo\Suite\Core\ClassSubgroups;
function ck($ok,$label){if(!$ok)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
global $wpdb;$gt=$wpdb->prefix.'ouin_exo_groups';$mt=$wpdb->prefix.'ouin_exo_group_members';$items=[];$group=0;$file=null;
try{
 wp_set_current_user(1);$wpdb->insert($gt,['label'=>'QA sous-groupes SQL']);$group=(int)$wpdb->insert_id;ck($group>0,'parent class created');
 foreach([2,3] as $id)$wpdb->insert($mt,['group_id'=>$group,'user_id'=>$id,'role'=>'student']);
 ClassSubgroups::save($group,['a'=>['label'=>'G1','members'=>[2,999999]],'b'=>['label'=>'G2','members'=>[3]]]);
 $key='subgroup:'.$group.':a';$catalog=array_column(Audience::catalog()['groups'],null,'id');
 ck($catalog[$key]['students']===[2],'subgroup visible with stale non-class members excluded');
 ck(str_contains($catalog[$key]['label'],'G1'),'subgroup label retained');
 ck(Audience::resolve(['targets'=>['groups'=>[$key]]])===[2],'subgroup recipients resolved');
 ck(Audience::resolve(['targets'=>['groups'=>[$key,$group]]])===[2,3],'parent and subgroup deduplicate');
 ck(is_wp_error(Audience::resolve(['targets'=>['groups'=>['subgroup:'.$group.':missing']]])),'unknown subgroup rejected');
 $payload=wp_json_encode(['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 1;']);
 $session=Lab::insert(['kind'=>'space','title'=>'QA subgroup export','members'=>'[2,3]','payload'=>$payload]);$items[]=$session;
 $file=ClassExport::build($session,$key);ck(is_resource($file),'subgroup ZIP generated');
 $zip=new ZipArchive();$zip->open(stream_get_meta_data($file)['uri']);$csv=$zip->getFromName('bilan_classe.csv');
 ck(str_contains($csv,'G1'),'subgroup in CSV');ck($zip->locateName('eleve-2/')!==false&&$zip->locateName('eleve-3/')===false,'export includes only selected subgroup');$zip->close();fclose($file);$file=null;
 ClassSubgroups::save($group,[]);ck(is_wp_error(ClassExport::build($session,$key)),'deleted subgroup cannot broaden export');
}finally{
 if(is_resource($file))fclose($file);foreach($items as $id)$wpdb->delete(Lab::table(),['id'=>$id]);
 if($group){delete_option('ouinpo_class_subgroups_'.$group);$wpdb->delete($mt,['group_id'=>$group]);$wpdb->delete($gt,['id'=>$group]);}
}
