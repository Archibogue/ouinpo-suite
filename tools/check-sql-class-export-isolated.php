<?php
// No network required: real libzip, deterministic read-only repository double.
namespace Ouinpo\Suite\Modules\SqlLab {
 class Lab {
  static $teacher=true; static $rows=[];
  static function teacher(){return self::$teacher;}
  static function error($s,$code=400){return new \WP_Error($s);}
  static function table(){return 'test_sql';}
  static function row($id){return self::$rows[$id]??null;}
  static function payload($p){return is_array($p)&&isset($p['db'],$p['sql'])&&str_starts_with(base64_decode($p['db']),'SQLite format 3')?'ok':false;}
 }
 class Audience { static function catalog(){return ['groups'=>[['id'=>1,'label'=>'Groupe A','students'=>[2]],['id'=>2,'label'=>'Groupe B','students'=>[3]]]];} }
}
namespace {
 define('ABSPATH','E:/nonexistent-web-root/'); define('WP_CONTENT_DIR',ABSPATH.'wp-content'); define('ARRAY_A','ARRAY_A');
 class WP_Error { function __construct(public $message){} }
 function get_userdata($id){return (object)['first_name'=>'Élève','last_name'=>(string)$id,'display_name'=>'Élève','user_login'=>'user'.$id];}
 function is_user_logged_in(){return true;}
 function wp_verify_nonce($nonce,$action){return $nonce==='valid';}
 class Repository {
  public $last_error=''; public $versions=[12];
  function query($sql){if(preg_match('/^(UPDATE|DELETE|INSERT)/',$sql))throw new Exception('Write attempted');return 0;}
  function prepare($sql,$id){return str_replace('%d',(int)$id,$sql);}
  function get_results($sql,$format){return [['id'=>11,'owner'=>2]];}
  function get_col($sql){return $this->versions;}
 }
 $wpdb=new Repository();
 require __DIR__.'/../src/Modules/SqlLab/ClassExport.php';
 use Ouinpo\Suite\Modules\SqlLab\{Lab,ClassExport};
 function ck($ok,$label){if(!$ok)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
 $sqlite="SQLite format 3\0".str_repeat("\0",100);
 $p=json_encode(['db'=>base64_encode($sqlite),'sql'=>'SELECT 1;']);
 Lab::$rows=[10=>['id'=>10,'kind'=>'space','members'=>'[2,3]'],11=>['id'=>11,'owner'=>2,'payload'=>$p,'updated'=>'2026-11-11 12:00:00'],12=>['id'=>12,'payload'=>$p]];
 $before=serialize(Lab::$rows);
 ck(ClassExport::authorize('valid')&&!ClassExport::authorize('invalid'),'CSRF validation');
 Lab::$teacher=false;ck(ClassExport::build(10) instanceof WP_Error,'teacher permission');Lab::$teacher=true;
 ck(ClassExport::build('../foo') instanceof WP_Error,'path traversal rejected');
 ck(ClassExport::build(10,999) instanceof WP_Error,'unknown group rejected');
 foreach([0,1,2] as $group){
  $handle=ClassExport::build(10,$group);ck(is_resource($handle),'ZIP generated group '.$group);
  $path=stream_get_meta_data($handle)['uri'];$z=new ZipArchive();ck($z->open($path)===true,'valid ZIP');
  $csv=$z->getFromName('bilan_classe.csv');
  if($group!==1)ck(str_contains($csv,'sans rendu'),'missing work reported');
  if($group!==2){ck($z->getFromName('eleve-2/base-11/courant.sqlite')===$sqlite,'SQLite bytes intact');ck($z->getFromName('eleve-2/base-11/courant.sql')==='SELECT 1;','SQL bytes intact');ck($z->locateName('eleve-2/base-11/historique/version-12.sql')!==false,'history included');}
  if($group===1)ck(!str_contains($csv,'user3'),'group excludes other student');
  if($group===2)ck($z->locateName('eleve-2/base-11/courant.sql')===false,'group excludes other work');
  $z->close();fclose($handle);ck(!file_exists($path),'temporary ZIP removed');
 }
 ck(serialize(Lab::$rows)===$before,'repository unchanged');
 ck(ClassExport::csvCell("\t=SUM(1)")==="'\t=SUM(1)",'CSV formula neutralized');
 Lab::$rows[11]['payload']='broken';$result=ClassExport::build(10);ck($result instanceof WP_Error&&str_contains($result->message,'invalide'),'corrupt save fails explicitly');
 $large=json_encode(['db'=>base64_encode('SQLite format 3'.str_repeat('x',2097100)),'sql'=>'']);
 Lab::$rows[11]['payload']=$large;$wpdb->versions=range(20,85);
 foreach($wpdb->versions as $id)Lab::$rows[$id]=['id'=>$id,'payload'=>$large];
 $result=ClassExport::build(10);ck($result instanceof WP_Error&&str_contains($result->message,'volumineux'),'size limit fails explicitly');
}
