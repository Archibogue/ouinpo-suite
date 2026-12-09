<?php
/** TEST ONLY loopback UI against the identified Local QA attempt. Never install in WordPress. */
declare(strict_types=1);
namespace OuInPo\SegFault {
    final class OpenAI {
        public static function respond(array $messages,array $options): string { return 'simulated provider outage'; }
    }
}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(in_array($path,['/assets/js/front/ticket-simulator.js','/assets/css/front/ticket-simulator.css'],true)){
    header('Content-Type: '.(str_ends_with($path,'.js')?'application/javascript':'text/css'));readfile(dirname(__DIR__).$path);exit;
}
$fixture=json_decode(file_get_contents(dirname(__DIR__).'/tmp/patadesk-ai-fixture.json'),true);
if(!$fixture||basename(dirname($fixture['wp_root'],2))!=='bsiotest'){http_response_code(404);exit;}
spl_autoload_register(static function($class){$prefix='Ouinpo\\Suite\\Modules\\TicketSimulator\\';if(str_starts_with($class,$prefix)){require_once dirname(__DIR__).'/src/Modules/TicketSimulator/'.substr($class,strlen($prefix)).'.php';}},true,true);
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);
require $fixture['wp_root'].'/wp-load.php';
if(parse_url(home_url(),PHP_URL_HOST)!=='bsiotest.local'){http_response_code(403);exit;}
wp_set_current_user($fixture['student']);
add_filter('pre_option_ouinpo_ai_enabled',static fn()=>1);
add_filter('pre_option_ouinpo_ai_student_per_minute',static fn()=>1000);
add_filter('pre_wp_mail',static fn()=>true);
if(str_starts_with($path,'/api/')){
    $p=substr($path,4);$method=$_SERVER['REQUEST_METHOD'];
    header('Content-Type: application/json; charset=utf-8');
    // No arbitrary user/attempt endpoints exposed even on loopback.
    if($p==='/assignments'){echo '[]';exit;}
    if($p==='/attempts'){$rows=(new \Ouinpo\Suite\Modules\TicketSimulator\AttemptRepository())->listing();echo wp_json_encode(array_values(array_filter($rows,fn($a)=>(int)$a['id']===$fixture['attempt'])));exit;}
    if(!str_starts_with($p,'/attempts/'.$fixture['attempt'].'/')&&$p!=='/attempts/'.$fixture['attempt']){http_response_code(404);echo '{}';exit;}
    $r=new \WP_REST_Request($method,'/ouinpo-ticket-simulator/v1'.$p);$r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));$r->set_header('Content-Type','application/json');$r->set_body(file_get_contents('php://input'));
    $response=rest_do_request($r);http_response_code($response->get_status());echo wp_json_encode($response->get_data());exit;
}
if($path!=='/'){http_response_code(404);exit;}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>PataDesk — recette IA locale</title><link rel="stylesheet" href="/assets/css/front/ticket-simulator.css"></head><body>
<p>RECETTE LOCALE — données identifiées dans bsiotest. Fournisseur doublé volontairement indisponible. Aucun appel IA externe.</p>
<div class="ouinpo-ticketing" data-ticket-student><p>Chargement…</p></div>
<script>window.OuinpoTicketing={root:'/api',nonce:'local-fixture',name:'PataDesk'};</script><script src="/assets/js/front/ticket-simulator.js"></script>
</body></html><?php
}
