<?php
/** Explicit LOCAL migration. Default is read-only; never rewrites attempts or their history. */
declare(strict_types=1);
if (PHP_SAPI!=='cli' || count($argv)<3) { exit("php tools/migrate-patadesk-training.php <local-wp-root> <teacher-id> [--apply <private-backup-file> <scenario-ids-comma-separated>]\n"); }
$root=realpath($argv[1]);
if (!$root || basename(dirname($root,2))!=='bsiotest' || !is_file($root.'/wp-load.php')) { throw new RuntimeException('Only the named bsiotest Local site is allowed.'); }
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);
spl_autoload_register(static function($class){$prefix='Ouinpo\\Suite\\Modules\\TicketSimulator\\';if(str_starts_with($class,$prefix)){require_once dirname(__DIR__).'/src/Modules/TicketSimulator/'.substr($class,strlen($prefix)).'.php';}},true,true);
require $root.'/wp-load.php';
if (parse_url(home_url(),PHP_URL_HOST)!=='bsiotest.local') { throw new RuntimeException('Unexpected site URL.'); }
use Ouinpo\Suite\Modules\TicketSimulator\{ScenarioRepository,ScenarioValidator,PermissionService};
wp_set_current_user((int)$argv[2]); PermissionService::require(PermissionService::manage());
$repo=new ScenarioRepository();
foreach ($repo->listing() as $row) { echo $row['id'].' | '.$row['status'].' | '.$row['title']."\n"; }
$definitions=[];
foreach(glob(__DIR__.'/templates/patadesk/SPOPI-*-v4.json') as $file) { $definitions[]=ScenarioValidator::validate(json_decode(file_get_contents($file),true)); }
echo count($definitions)." new scripted scenarios (imported as drafts). Old attempts, copies and events will remain untouched.\n";
if (($argv[3] ?? '')!=='--apply') { exit("READ-ONLY preview. Applying requires a new private backup path and explicit IDs to archive (or none).\n"); }
$backupPath=$argv[4] ?? ''; $idsText=$argv[5] ?? '';
if (!$backupPath || !is_dir(dirname($backupPath)) || file_exists($backupPath) || !preg_match('/^(?:none|[1-9][0-9]*(?:,[1-9][0-9]*)*)$/D',$idsText)) { throw new RuntimeException('New backup path and explicit scenario IDs required.'); }
$backupDir=realpath(dirname($backupPath));
if(str_starts_with(strtolower(str_replace('\\','/',$backupDir)),strtolower(str_replace('\\','/',$root)))) { throw new RuntimeException('Backup must be outside the web root.'); }
$ids=$idsText==='none'?[]:array_map('intval',explode(',',$idsText));
ScenarioRepository::transaction(static function()use($ids,$definitions,$repo,$backupPath,$wpdb){
    $old=[];
    foreach($ids as $id){$s=$repo->get($id,true);PermissionService::require(PermissionService::scenario($s));$old[]=$s;}
    $backup=['created_at'=>gmdate('c'),'site'=>'bsiotest.local','tables'=>[]];
    foreach(['scenarios','assignments','attempts','attempt_tickets','events'] as $suffix){$table=ScenarioRepository::table($suffix);$backup['tables'][$table]=['schema'=>$wpdb->get_row("SHOW CREATE TABLE `$table`",ARRAY_N)[1],'rows'=>$wpdb->get_results("SELECT * FROM `$table` ORDER BY id FOR UPDATE",ARRAY_A)];}
    $stream=fopen($backupPath,'x');if(!$stream){throw new RuntimeException('Backup cannot be created.');}
    $json=wp_json_encode($backup,JSON_PRETTY_PRINT);$written=fwrite($stream,$json);fclose($stream);
    if($written!==strlen($json)||hash_file('sha256',$backupPath)!==hash('sha256',$json)){throw new RuntimeException('Backup verification failed. No migration.');}
    $created=[];
    foreach($definitions as $definition){
        // Exact title/version matching makes repeated runs idempotent.
        $exists=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.ScenarioRepository::table('scenarios').' WHERE title=%s AND owner_id=%d',$definition['title'],get_current_user_id()));
        if(!$exists){$created[]=$repo->save(0,$definition,'draft',0);}
    }
    foreach($old as $s){
        if(($s['definition']['training_version']??0)===4){throw new RuntimeException('Refusing to archive a current v4 scenario.');}
        $repo->save((int)$s['id'],$s['definition'],'archived',(int)$s['revision']);
        ScenarioRepository::check($wpdb->update(ScenarioRepository::table('assignments'),['active'=>0],['scenario_id'=>(int)$s['id']]));
    }
    echo 'Created scenario IDs: '.implode(',',$created)."\nArchived only explicit legacy scenario IDs. Create new assignments with scope-appropriate rubrics.\n";
});
echo "Backup verified; attempts and histories unchanged.\n";
