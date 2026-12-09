<?php
/** Local DB integration. Creates identified QA data only after a verified private backup. */
declare(strict_types=1);
namespace OuInPo\SegFault {
    final class OpenAI {
        public static string $answer='{"reply":"Fournisseur doublé : pouvez-vous préciser le besoin ?","action_id":""}';
        public static function respond(array $messages,array $options): string { return self::$answer; }
    }
}
namespace {
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--bsiotest-local'){exit("php -d mysqli.default_port=10009 tools/check-patadesk-ai-wordpress.php --bsiotest-local <wp-root>\n");}
$wpRoot=realpath($argv[2]??'');
if(!$wpRoot||basename(dirname($wpRoot,2))!=='bsiotest'){throw new RuntimeException('Local bsiotest only.');}
// Exercise repository code without deploying or replacing the installed plugin.
spl_autoload_register(static function($class){$prefix='Ouinpo\\Suite\\Modules\\TicketSimulator\\';if(str_starts_with($class,$prefix)){require_once dirname(__DIR__).'/src/Modules/TicketSimulator/'.substr($class,strlen($prefix)).'.php';}},true,true);
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);
$_SERVER['HTTP_HOST']='bsiotest.local';$_SERVER['REQUEST_METHOD']='GET';
require $wpRoot.'/wp-load.php';
if(parse_url(home_url(),PHP_URL_HOST)!=='bsiotest.local'){throw new RuntimeException('Wrong site.');}
add_filter('pre_wp_mail',static fn()=>true);
// Test-only options; no real AI configuration is saved.
foreach(['ouinpo_ai_enabled'=>1,'ouinpo_ai_student_per_minute'=>1000,'ouinpo_ai_student_per_day'=>1000] as $key=>$value){add_filter('pre_option_'.$key,static fn()=>$value);}
use Ouinpo\Suite\Modules\TicketSimulator\{ScenarioRepository,AssignmentService,AttemptRepository,TicketDialogue,AttemptDrafts,StudentView,AttemptCorrection};
use Ouinpo\Suite\Core\Capabilities as Caps;
use OuInPo\SegFault\OpenAI;
function verify($ok,$message){if(!$ok){throw new RuntimeException('FAIL: '.$message);}echo 'OK: '.$message."\n";}
$dir=dirname(__DIR__).'/tmp';if(!is_dir($dir)){mkdir($dir,0700,true);}
$stamp=gmdate('Ymd_His');$backup=[];
foreach(['scenarios','assignments','attempts','attempt_tickets','events'] as $suffix){$table=ScenarioRepository::table($suffix);$backup[$table]=['schema'=>$wpdb->get_row("SHOW CREATE TABLE `$table`",ARRAY_N)[1],'rows'=>$wpdb->get_results("SELECT * FROM `$table` ORDER BY id",ARRAY_A)];}
$oldHashes=[];foreach(['attempts','attempt_tickets','events'] as $suffix){$oldHashes[$suffix]=$backup[ScenarioRepository::table($suffix)]['rows'];}
$file=$dir.'/patadesk-ai-before-'.$stamp.'.backup';$json=wp_json_encode($backup);$stream=fopen($file,'x');if(!$stream||fwrite($stream,$json)!==strlen($json)){throw new RuntimeException('Backup failed.');}fclose($stream);verify(hash_file('sha256',$file)===hash('sha256',$json),'Backup verified before creating fixtures');
$accounts=[];
foreach(['teacher','student'] as $role){$id=wp_insert_user(['user_login'=>'pdai_'.$stamp.'_'.$role,'user_pass'=>wp_generate_password(32,true,true),'display_name'=>'[RECETTE IA '.$stamp.'] '.$role,'role'=>'subscriber']);if(is_wp_error($id)){throw new RuntimeException($id->get_error_message());}$u=new \WP_User($id);foreach($role==='teacher'?[Caps::TICKET_MANAGE,Caps::TICKET_OBSERVE,Caps::MANAGE_CLASSES]:[Caps::TICKET_PRACTICE,Caps::TRACK_LEARNING_DATA] as $cap){$u->add_cap($cap);}$accounts[$role]=(int)$id;}
wp_set_current_user($accounts['teacher']);
$s=json_decode(file_get_contents(__DIR__.'/templates/patadesk/SPOPI-transmission-v3.json'),true);$s['title']='[RECETTE IA '.$stamp.'] Transmission';
$scenarioId=(new ScenarioRepository())->save(0,$s,'published',0);
(new AssignmentService())->save($scenarioId,'user',(string)$accounts['student'],true,['mode'=>'practice','attempts'=>3,'ai_dialogue'=>false,'ai_advice'=>true]);
$assignment=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.ScenarioRepository::table('assignments').' WHERE scenario_id=%d',$scenarioId));
wp_set_current_user($accounts['student']);$repo=new AttemptRepository();$id=$repo->start($assignment);$snapshot=$repo->get($id)['snapshot'];
$repo->mutate($id,'S01',0,'action',['action_id'=>'take']);
AttemptDrafts::save($id,['revision'=>0,'values'=>['S01:dialogue:message'=>'Message à conserver en cas de panne']]);
$before=$repo->states($id);OpenAI::$answer='not json';try{TicketDialogue::send($id,'S01',1,'specialist:support','Message à conserver en cas de panne');throw new RuntimeException('Expected failure');}catch(\DomainException $e){}
verify($repo->states($id)===$before&&(int)$repo->get($id)['revision']===1,'Malformed provider response leaves MariaDB state unchanged');
verify(AttemptDrafts::data($repo->get($id))['values']['S01:dialogue:message']==='Message à conserver en cas de panne','Server draft survives provider failure');
OpenAI::$answer='{"reply":"Je prends connaissance de la transmission. Vous conservez le suivi.","action_id":"transmit"}';
TicketDialogue::send($id,'S01',1,'specialist:support','Erreur 503 pour quatre personnes, extraction utilisable jusque demain midi ; merci d’examiner le dossier, je garde le suivi.');
verify($repo->states($id)['S01']['status']==='diagnosing'&&in_array('transmit',$repo->states($id)['S01']['done'],true),'Free AI exchange advances actual persisted workflow');
verify($repo->get($id)['snapshot']===$snapshot,'Immutable scenario snapshot preserved');
wp_set_current_user($accounts['teacher']);try{TicketDialogue::send($id,'S01',2,'requester','Intrusion');throw new RuntimeException('Expected permission denial');}catch(\RuntimeException $e){verify($e->getCode()===403,'Observing teacher cannot act as student');}
wp_set_current_user($accounts['student']);$report=AttemptCorrection::download($id);verify(str_contains($report['markdown'],'Correction non disponible'),'Malformed correction gives no false judgment and still exports report');
$journalBefore=(new \Ouinpo\Suite\Modules\TicketSimulator\EventRepository())->listing($id);
$repo->mutate($id,'S01',2,'reset_ticket',['confirm_reset'=>true]);
$resetBoundary=(new \Ouinpo\Suite\Modules\TicketSimulator\EventRepository())->resetBoundaries($id)['S01'] ?? 0;
verify($resetBoundary>(int)end($journalBefore)['id'],'Reset boundary covers previous conversation independently of pagination');
verify(empty($repo->states($id)['S01']['dialogue_history']),'Reset clears character memory');
$journalAfter=(new \Ouinpo\Suite\Modules\TicketSimulator\EventRepository())->listing($id);
verify(array_slice($journalAfter,0,count($journalBefore))===$journalBefore,'Reset preserves previous conversation in audit history');
foreach($oldHashes as $suffix=>$rows){$table=ScenarioRepository::table($suffix);foreach($rows as $row){$actual=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE id=%d",$row['id']),ARRAY_A);verify($actual===$row,'Historical '.$suffix.' #'.$row['id'].' unchanged');}}
$fixture=['wp_root'=>$wpRoot,'student'=>$accounts['student'],'teacher'=>$accounts['teacher'],'attempt'=>$id,'assignment'=>$assignment,'scenario'=>$scenarioId,'backup'=>$file];
file_put_contents($dir.'/patadesk-ai-fixture.json',wp_json_encode($fixture));
echo "Local integration passed. Fixture metadata: tmp/patadesk-ai-fixture.json. No production or installed plugin changed.\n";
}
