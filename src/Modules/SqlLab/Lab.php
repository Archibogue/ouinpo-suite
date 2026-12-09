<?php
namespace Ouinpo\Suite\Modules\SqlLab;

use Ouinpo\Suite\Core\Capabilities;
use WP_Error;
use Ouinpo\Suite\Core\Assets;

if (!defined('ABSPATH')) exit;
final class Lab {
 static function boot(){
  if(get_option('ouinpo_suite_sql_lab_schema')!=='2')self::install();
  add_action('rest_api_init',[self::class,'routes']);
  add_shortcode('ouinpo_sql_lab',[self::class,'ui']);
  add_action('admin_menu',[self::class,'menu']);
  add_action('admin_post_ouinpo_sql_class_export',[ClassExport::class,'download']);
  add_filter('rest_post_dispatch',[self::class,'privateResponse'],10,3);
  add_action('template_redirect',[self::class,'noCache']);
 }
 static function routes(){
 register_rest_route('ouinpo-sql/v1','/audience',['methods'=>'GET','callback'=>[self::class,'audience'],'permission_callback'=>[self::class,'permission']]);
 foreach(['/items','/items/(?P<id>\\d+)'] as $route)register_rest_route('ouinpo-sql/v1',$route,['methods'=>'GET,POST,DELETE','callback'=>[self::class,'api'],'permission_callback'=>[self::class,'permission']]);}
 static function audience(){return self::teacher()?Audience::catalog():self::error('Accès enseignant requis',403);}
 static function menu(){add_submenu_page('ouinpo-suite','Ouinpo SQL Lab','SQL Lab',Capabilities::SQL_LAB_TEACH,'ouinpo-suite-sql-lab',[self::class,'dashboard']);}
 static function dashboard(){if(!self::teacher())wp_die('Accès refusé');echo '<div class="wrap"><h1>Ouinpo SQL Lab — enseignant</h1>'.self::ui();ClassExport::form();echo '</div>';}
 static function privateResponse($response,$server,$request){if(strpos($request->get_route(),'/ouinpo-sql/v1/')===0){$response->header('Cache-Control','private, no-store, max-age=0');$response->header('Vary','Cookie');}return $response;}
 static function noCache(){if(is_singular()&&has_shortcode((string)get_post_field('post_content',get_queried_object_id()),'ouinpo_sql_lab')){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}}

 const MAX=2097152;
 static function table(){ global $wpdb; return $wpdb->prefix.'ouinpo_sql'; }
 static function install(){ global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $t=self::table(); $c=$wpdb->get_charset_collate(); dbDelta("CREATE TABLE $t (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 owner bigint unsigned NOT NULL,
 parent bigint unsigned NOT NULL DEFAULT 0,
 kind varchar(12) NOT NULL,
 title varchar(100) NOT NULL,
 rev bigint unsigned NOT NULL DEFAULT 1,
 payload longtext NOT NULL,
 settings longtext NULL,
 members text NOT NULL,
 updated datetime NOT NULL,
 PRIMARY KEY  (id),
 KEY owner_kind (owner,kind),
 KEY parent_kind (parent,kind)
  ) ENGINE=InnoDB $c;");
 if($wpdb->get_var("SHOW COLUMNS FROM $t LIKE 'settings'"))update_option('ouinpo_suite_sql_lab_schema','2',false);
 }
 static function teacher(){return Capabilities::can(Capabilities::SQL_LAB_TEACH);}
 static function permission($r){ return is_user_logged_in() && current_user_can('read') && Capabilities::can(Capabilities::SQL_LAB_USE) && wp_verify_nonce($r->get_header('X-WP-Nonce'),'wp_rest'); }
 static function error($s,$code=400){return new WP_Error('osql',$s,['status'=>$code]);}
 static function payload($p){
 if (!is_array($p)||!isset($p['db'],$p['sql'])||!is_string($p['db'])||!is_string($p['sql'])||strlen($p['db'])>ceil(self::MAX/3)*4||strlen($p['sql'])>100000) return false;
 $b=base64_decode($p['db'],true);
 if ($b===false||strlen($b)>self::MAX||strlen($b)<100||substr($b,0,16)!=="SQLite format 3\0") return false;
 return wp_json_encode(['db'=>$p['db'],'sql'=>$p['sql']],JSON_INVALID_UTF8_SUBSTITUTE);
 }
 static function row($id){global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d',$id),ARRAY_A);}
 static function ownerLabel($id){
 $user=get_userdata((int)$id);if(!$user)return 'Utilisateur supprimé';
 $first=trim(sanitize_text_field((string)$user->first_name));$last=trim(sanitize_text_field((string)$user->last_name));
 if($first===''&&$last===''){
  $display=trim(sanitize_text_field((string)$user->display_name));
  if($display===''||str_contains($display,'@'))return 'Utilisateur';
  $parts=preg_split('/\s+/u',$display);$first=array_shift($parts);$last=$parts?end($parts):'';
 }
 $initial='';if($last!==''&&preg_match('/^\X/u',$last,$match))$initial=(function_exists('mb_strtoupper')?mb_strtoupper($match[0],'UTF-8'):strtoupper($match[0])).'.';
 return trim($first.($initial!==''?' '.$initial:''));
 }
 static function withOwnerLabel($row){$row['owner_label']=self::ownerLabel($row['owner']);return $row;}
 static function allowed($row){return $row && ((int)$row['owner']===get_current_user_id()||self::teacher());}
 static function visible($row){return self::allowed($row)||($row['kind']==='space' && in_array(get_current_user_id(),array_map('intval',json_decode($row['members'],true)?:[]),true));}
 static function insert($data){global $wpdb; $ok=$wpdb->insert(self::table(),array_merge(['owner'=>get_current_user_id(),'parent'=>0,'kind'=>'work','title'=>'Base','rev'=>1,'payload'=>'','members'=>'[]','updated'=>current_time('mysql',true)],$data)); return $ok ? (int)$wpdb->insert_id : 0;}
 static function api($r){
 global $wpdb; $t=self::table(); $uid=get_current_user_id(); $method=$r->get_method(); $id=(int)$r['id'];
 if ($method==='GET') {
 if (!$id){$rows=self::teacher()?$wpdb->get_results("SELECT id,owner,parent,kind,title,rev,updated,members,settings,(SELECT COUNT(*) FROM $t w WHERE w.parent=$t.id AND w.kind='work') AS copies FROM $t WHERE kind IN ('work','space') ORDER BY id DESC LIMIT 1000",ARRAY_A):$wpdb->get_results($wpdb->prepare("SELECT id,owner,parent,kind,title,rev,updated,members FROM $t WHERE (owner=%d AND kind='work') OR kind='space' ORDER BY id DESC LIMIT 1000",$uid),ARRAY_A);return array_map([__CLASS__,'withOwnerLabel'],array_values(array_filter($rows,[__CLASS__,'visible'])));}
 $row=self::row($id); if (!$row||!self::visible($row))return self::error('Accès refusé',403);
 if ($row['kind']==='version' && !self::allowed(self::row($row['parent'])))return self::error('Accès refusé',403);
 if(self::teacher()&&$row['kind']==='space')$row['copies']=Sessions::copies($id);
 if(!self::teacher())unset($row['settings']);
 $row=self::withOwnerLabel($row);
 $row['payload']=json_decode($row['payload'],true);
 $row['versions']=$wpdb->get_results($wpdb->prepare("SELECT id,rev,updated FROM $t WHERE parent=%d AND kind='version' ORDER BY id DESC LIMIT 20",$id),ARRAY_A);return $row;
 }
 // A per-account lock serializes quota checks and writes. Row locks serialize teachers/students.
 $lock='osql_'.md5($t.'_'.$uid);
 if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!==1)return self::error('Réessayez dans un instant',429);
 $treeLock=null;
 try {
 $input=$r->get_json_params();$existing=$id?self::row($id):null;
 if($method==='DELETE'||isset($input['clone'])||($input['kind']??'')==='space'||($existing['kind']??'')==='space'){
  $treeLock='osql_tree_'.md5($t);
  if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$treeLock))!==1){$treeLock=null;return self::error('Une affectation est en cours. Réessayez dans un instant.',429);}
  if((int)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$lock))!==(int)$wpdb->get_var('SELECT CONNECTION_ID()'))return self::error('Le serveur doit prendre en charge plusieurs verrous nommés simultanés.',500);
 }
 $rate=get_transient('osql_rate_'.$uid)?:['time'=>time(),'n'=>0];
 if(time()-$rate['time']>=60)$rate=['time'=>time(),'n'=>0];
 if($rate['n']>=60)return self::error('60 écritures par minute maximum',429);
 $rate['n']++;set_transient('osql_rate_'.$uid,$rate,60);
 $wpdb->query('START TRANSACTION');
 $result=self::write($r,$id);
 if(!is_wp_error($result)){
 $owner=$id?(int)(self::row($id)['owner']??$uid):$uid;
 $size=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(OCTET_LENGTH(payload)),0) FROM $t WHERE owner=%d",$owner));
 while($size>67108864){
 $old=$wpdb->get_row($wpdb->prepare("SELECT id,OCTET_LENGTH(payload) AS bytes FROM $t WHERE owner=%d AND kind='version' ORDER BY id LIMIT 1",$owner),ARRAY_A);
 if(!$old){$result=self::error('Quota global de 64 Mio atteint',429);break;}
 $wpdb->delete($t,['id'=>$old['id']]);$size-=(int)$old['bytes'];
 }
 } if(is_wp_error($result))$wpdb->query('ROLLBACK');else $wpdb->query('COMMIT'); return $result;
 } finally {if($treeLock)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$treeLock));$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
 }
 static function write($r,$id){
 global $wpdb; $t=self::table(); $uid=get_current_user_id(); $p=$r->get_json_params();
 if(!is_array($p))return self::error('JSON attendu');
 $row=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d FOR UPDATE",$id),ARRAY_A):null;
 if($id && (!self::allowed($row)||$row['kind']==='version'))return self::error('Accès refusé',403);
 if($row&&$row['kind']==='space'&&!self::teacher())return self::error('Accès enseignant requis',403);
 if($r->get_method()==='DELETE'){
 if(!$row)return self::error('Introuvable',404);
 if($row['kind']==='space')return Sessions::delete($row,$p);
 if(Sessions::dependentCopies($id)>0)return self::error('Suppression interdite : cette base initiale est liée à une séance contenant des travaux individuels. Supprimez d’abord les travaux concernés.',409);
 if($wpdb->query($wpdb->prepare("DELETE FROM $t WHERE id=%d OR (parent=%d AND kind='version')",$id,$id))===false)return self::error('Suppression impossible',500);return ['deleted'=>true];
 }
 if($row&&$row['kind']==='space')return Sessions::update($row,$p);
 if(!$id&&($p['kind']??'')==='space')return Sessions::create($p);
 if(isset($p['clone'])){
 $src=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d FOR UPDATE",(int)$p['clone']),ARRAY_A);if(!$src||$src['kind']!=='space'||!self::visible($src))return self::error('Séance inaccessible',403);
 $existing=$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE owner=%d AND parent=%d AND kind='work'",$uid,$src['id']));if($existing)return ['id'=>(int)$existing];
 $cloneSettings=wp_json_encode(['origin'=>['session'=>(int)$src['id'],'session_rev'=>(int)$src['rev'],'source_id'=>(int)(Sessions::settings($src)['source']['id']??0)]]);
 $p['payload']=json_decode($src['payload'],true);$p['title']=$src['title'];$p['parent']=$src['id'];
 }
 $payload=self::payload($p['payload']??null);if($payload===false)return self::error('Base SQLite invalide (2 Mio maximum) ou script trop long (100 Ko).');
 if($id){
 if((int)($p['rev']??0)!==(int)$row['rev'])return self::error('Conflit : une version plus récente existe. Exportez votre travail puis rechargez la base.',409);
 if(!self::insert(['owner'=>$row['owner'],'parent'=>$id,'kind'=>'version','title'=>$row['title'],'rev'=>$row['rev'],'payload'=>$row['payload']]))return self::error('Sauvegarde impossible',500);
 $ok=$wpdb->update($t,['payload'=>$payload,'rev'=>(int)$row['rev']+1,'updated'=>current_time('mysql',true)],['id'=>$id]);
 if($ok===false)return self::error('Sauvegarde impossible',500);
 $old=$wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE parent=%d AND kind='version' ORDER BY id DESC LIMIT 100 OFFSET 20",$id));foreach($old as $v)$wpdb->delete($t,['id'=>$v]);
 return ['id'=>$id,'rev'=>(int)$row['rev']+1];
 }
 $kind=($p['kind']??'work')==='space'?'space':'work';if($kind==='space'&&!self::teacher())return self::error('Enseignant requis',403);
 $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE owner=%d AND kind IN ('work','space')",$uid));if($count>=10)return self::error('Quota : 10 bases ou séances par compte',429);
 $members=[];
 if($kind==='space'){$members=Audience::resolve($p);if(is_wp_error($members))return $members;}
 $new=self::insert(['kind'=>$kind,'title'=>wp_html_excerpt(sanitize_text_field($p['title']??'Base'),100,''),'payload'=>$payload,'parent'=>isset($src)?(int)$src['id']:0,'settings'=>isset($src)?$cloneSettings:null,'members'=>wp_json_encode($members)]);
 return $new?['id'=>$new,'rev'=>1,'recipients'=>count($members)]:self::error('Création impossible',500);
 }
 static function ui(){
 if(!is_user_logged_in()||!Capabilities::can(Capabilities::SQL_LAB_USE))return '<p>Connectez-vous à votre compte WordPress pour ouvrir le laboratoire.</p>';
 Assets::enqueueStyle('osql','src/Modules/SqlLab/assets/lab.css');
 if(get_option('ouinpo_suite_style_mode','neutral')==='bsio')Assets::enqueueStyle('ouinpo-theme-sql-lab-css','assets/css/themes/bsio/modules/sql-lab.css',['osql']);
 Assets::enqueueScript('ouinpo-sql-assist','src/Modules/SqlLab/assets/sql-assist.js');
 Assets::enqueueScript('osql','src/Modules/SqlLab/assets/lab.js',['ouinpo-sql-assist']);
 wp_localize_script('osql','OSQL',['api'=>rest_url('ouinpo-sql/v1/items'),'audience'=>rest_url('ouinpo-sql/v1/audience'),'nonce'=>wp_create_nonce('wp_rest'),'worker'=>add_query_arg('ver',max((int)Assets::version('src/Modules/SqlLab/assets/worker.js'),(int)Assets::version('src/Modules/SqlLab/assets/sql-assist.js'),(int)Assets::version('src/Modules/SqlLab/assets/mysql-export.js')),plugins_url('assets/worker.js',__FILE__)),'teacher'=>self::teacher(),'admin'=>is_admin(),'uid'=>get_current_user_id()]);
 return '<div id="osql"><p>Chargement du laboratoire…</p></div>';
 }
}



