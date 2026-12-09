<?php
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--sql-lab-test')exit('Isolated WordPress only');
require $argv[2];
use Ouinpo\Suite\Core\{Bootstrap,ModuleSettings,Capabilities};
$mode=$argv[3]??'';
$marker=__DIR__.'/../tmp/sql-module-marker';
if($mode==='seed'){
 $id=\Ouinpo\Suite\Modules\SqlLab\Lab::insert(['owner'=>1,'title'=>'Module persistence test','payload'=>wp_json_encode(['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 123;'])]);
 file_put_contents($marker,(string)$id);exit;
}
function preserved(){global $marker;if(!is_file($marker))return;
 $row=\Ouinpo\Suite\Modules\SqlLab\Lab::row((int)file_get_contents($marker));if(!$row||json_decode($row['payload'],true)['sql']!=='SELECT 123;')throw new Exception('Student work lost during module toggle');
 echo "PASS saved work preserved across module toggle\n";
}
if($mode==='disable'){ModuleSettings::saveEnabledModules(array_values(array_diff(ModuleSettings::getEnabledModules(),['sql_lab'])));exit;}
if($mode==='enable'){ModuleSettings::saveEnabledModules(array_merge(ModuleSettings::getEnabledModules(),['sql_lab']));exit;}
if($mode==='disabled'){preserved();
 if(shortcode_exists('ouinpo_sql_lab'))throw new Exception('Disabled shortcode still registered');
 if(rest_do_request(new WP_REST_Request('GET','/ouinpo-sql/v1/items'))->get_status()!==404)throw new Exception('Disabled REST still registered');
 echo "PASS module disabled: no shortcode or API\n";exit;
}
if($mode==='enabled'){preserved();
 if(!shortcode_exists('ouinpo_sql_lab'))throw new Exception('Missing shortcode');
 $ids=array_map(fn($m)=>$m->id(),Bootstrap::makePlugin()->modules());if(count(array_keys($ids,'sql_lab',true))!==1)throw new Exception('Module registry');
 if(get_option('ouinpo_suite_sql_lab_schema')!=='2')throw new Exception('Automatic SQL schema install');
 if(!get_role('ouinpo_teacher')->has_cap(Capabilities::SQL_LAB_TEACH)||!get_role('ouinpo_student')->has_cap(Capabilities::SQL_LAB_USE))throw new Exception('Suite capabilities');
 if(is_file($marker)){global $wpdb;$wpdb->delete(\Ouinpo\Suite\Modules\SqlLab\Lab::table(),['id'=>(int)file_get_contents($marker)]);unlink($marker);}
 echo "PASS enabled: registry, shortcode, automatic schema, suite roles\n";
}
