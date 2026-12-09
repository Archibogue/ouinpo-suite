<?php
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--sql-lab-test' || !str_contains($argv[2] ?? '', 'osql-integration')) exit('Isolated WordPress only');
define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);
require $argv[2];
use Ouinpo\Suite\Modules\SqlLab\{Lab,ClassExport};
function verify($ok,$label) { if (!$ok) throw new Exception($label); echo "PASS $label\n"; }
global $wpdb; $ids=[]; $file=null;
try {
 wp_set_current_user(1);
 $payload=wp_json_encode(['db'=>base64_encode(file_get_contents(__DIR__.'/../tmp/sql-lab-fixture')),'sql'=>'SELECT 1;']);
 $session=Lab::insert(['kind'=>'space','title'=>'S09 – Répertoire des métiers','members'=>'[2,3]','payload'=>$payload]); $ids[]=$session;
 $work=Lab::insert(['owner'=>2,'parent'=>$session,'payload'=>$payload,'title'=>'../../unsafe']); $ids[]=$work;
 $ids[]=Lab::insert(['owner'=>2,'parent'=>$work,'kind'=>'version','payload'=>$payload]);
 $before=$wpdb->get_results('SELECT * FROM '.Lab::table().' ORDER BY id',ARRAY_A);
 verify(ClassExport::authorize(wp_create_nonce('ouinpo_sql_class_export')),'teacher and valid CSRF token');
 verify(!ClassExport::authorize('bad'),'forged CSRF token rejected');
 wp_set_current_user(2);
 verify(!ClassExport::authorize(wp_create_nonce('ouinpo_sql_class_export')),'student denied even with valid token');
 verify(is_wp_error(ClassExport::build($session)),'student export denied server side');
 wp_set_current_user(0); verify(!ClassExport::authorize(''),'anonymous denied'); wp_set_current_user(1);
 verify(is_wp_error(ClassExport::build('../secret')),'traversal rejected');
 verify(is_wp_error(ClassExport::build($session,99999999)),'unknown group rejected');
 $file=ClassExport::build($session); verify(is_resource($file),'complete ZIP generated');
 $path=stream_get_meta_data($file)['uri']; $zip=new ZipArchive(); verify($zip->open($path)===true,'ZIP readable');
 verify($zip->getFromName('eleve-2/base-'.$work.'/courant.sql')==='SELECT 1;','SQL exact bytes');
 verify($zip->getFromName('eleve-2/base-'.$work.'/courant.sqlite')===base64_decode(json_decode($payload,true)['db']),'SQLite exact bytes');
 verify($zip->locateName('eleve-2/base-'.$work.'/historique/version-'.$ids[2].'.sqlite')!==false,'retained history included');
 $csv=$zip->getFromName('bilan_classe.csv'); verify(str_contains($csv,'sans rendu')&&str_contains($csv,'3;'),'non-submitters in CSV');
 for($i=0;$i<$zip->numFiles;$i++)verify(!str_contains($zip->getNameIndex($i),'..'),'safe archive path');
 $zip->close(); fclose($file); $file=null; verify(!file_exists($path),'temporary archive deleted');
 verify(ClassExport::csvCell(' =1+1')==="' =1+1",'spreadsheet formula escaped');
 verify($before===$wpdb->get_results('SELECT * FROM '.Lab::table().' ORDER BY id',ARRAY_A),'all saved records byte-for-byte unchanged');
 wp_set_current_user(3); verify(!Lab::visible(Lab::row($work)),'other students cannot read saved work');
} finally {
 if(is_resource($file))fclose($file);
 foreach($ids as $id)$wpdb->delete(Lab::table(),['id'=>$id]);
}
