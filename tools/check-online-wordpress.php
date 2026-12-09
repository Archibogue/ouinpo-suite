<?php
/** Local-only integration against repository files; never deploys a plugin. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--bsiotest-local') exit("Usage: php -d mysqli.default_port=10009 tools/check-online-wordpress.php --bsiotest-local <wp-root>\n");
$wpRoot = realpath($argv[2] ?? '');
if (!$wpRoot || basename(dirname($wpRoot, 2)) !== 'bsiotest') throw new RuntimeException('bsiotest local only');
define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'bsiotest.local'; $_SERVER['REQUEST_METHOD'] = 'GET';
require $wpRoot . '/wp-load.php';
if (parse_url(home_url(), PHP_URL_HOST) !== 'bsiotest.local') throw new RuntimeException('Wrong site');
add_filter('pre_wp_mail', static fn() => true);
require_once dirname(__DIR__) . '/src/Modules/Submissions/plugin/Online/Plugin.php';
use Ouinpo\Online\{Store, Service, Rules, Plugin};
function verify($ok, $message) { if (!$ok) throw new RuntimeException('FAIL ' . $message); echo "OK $message\n"; }
// Isolate every test in a dedicated table. The plugin's normal tables are untouched.
$oldSchema = get_option('ouinpo_online_schema', false);
$originalPrefix = $wpdb->prefix; $wpdb->prefix = $originalPrefix . 'qa_online_' . bin2hex(random_bytes(4)) . '_';
delete_option('ouinpo_online_schema'); Store::install();
$testTable = Store::table();
$cloned = [];
try {
    wp_set_current_user(1);
    $subject = ['title' => 'QA local', 'instructions' => 'Consignes', 'resources' => [], 'questions' => [['id' => 'q1', 'prompt' => 'Réponse', 'type' => 'code', 'points' => 2, 'expected' => 'SECRET', 'criteria' => []]]];
    $s = ['model' => 1, 'subject' => $subject, 'group' => 0, 'mode' => 'home', 'opens' => time()-10, 'closes' => time()+3600, 'duration' => 10, 'tools' => 'Éditeur', 'seb_keys' => [], 'opened' => true, 'recipients' => [1], 'extra' => [], 'copies' => [], 'grades' => [], 'published' => []];
    $id = Store::insert('session', $s); $a = Store::get($id, 'session'); $b = $a;
    $changed = $s; $changed['tools'] = 'Test CAS'; verify(Store::cas($a, $changed), 'MariaDB CAS accepts current revision');
    verify(!Store::cas($b, $s), 'MariaDB CAS refuses stale concurrent revision');
    Service::student($id, 'start', ['lease' => 'local-test-lease-1234']);
    $p = ['action' => 'save', 'lease' => 'local-test-lease-1234', 'request_id' => 'local-request-00001', 'revision' => 0, 'answers' => ['q1' => '<script>test</script>']];
    $v = Service::student($id, 'save', $p); verify($v['copy']['revision'] === 1, 'Server-confirmed save');
    verify(Service::student($id, 'save', $p)['copy']['revision'] === 1, 'HTTP-loss replay does not duplicate save');
    verify(!str_contains(wp_json_encode($v), 'SECRET'), 'Teacher answer absent from student response');
    wp_set_current_user(0);
    try { Service::student($id, 'read', []); throw new RuntimeException('Expected denial'); } catch (RuntimeException $e) { verify($e->getCode() === 403, 'Unauthenticated access refused'); }
    wp_set_current_user(1);
    $p['revision'] = 1; $p['request_id'] = 'local-request-00002'; Service::student($id, 'submit', $p);
    $r = Store::get($id, 'session');
    Service::manage($id, ['action' => 'grade', 'revision' => $r['revision'], 'user' => 1, 'grade' => ['q1' => ['points' => 1, 'comment' => 'PRIVATE_COMMENT', 'levels' => []]]]);
    verify(!str_contains(wp_json_encode(Service::student($id, 'read', [])), 'PRIVATE_COMMENT'), 'Unpublished correction private');
    try { Service::review($id); throw new RuntimeException('Expected refusal'); } catch (RuntimeException $e) { verify($e->getCode() === 403, 'Read-only review refuses unpublished copy'); }
    $r = Store::get($id, 'session'); Service::manage($id, ['action' => 'publish', 'revision' => $r['revision'], 'user' => 1]);
    verify(Service::student($id, 'read', [])['correction']['total'] == 1, 'Voluntary publication visible');
    $r = Store::get($id, 'session'); Service::manage($id, ['action' => 'grade', 'revision' => $r['revision'], 'user' => 1, 'grade' => ['q1' => ['points' => 2, 'comment' => 'NEW_PRIVATE_COMMENT', 'levels' => []]]]);
    verify(Service::student($id, 'read', [])['correction']['total'] == 1, 'Later draft correction does not leak through publication');
    $r = Store::get($id, 'session');
    $exam = $s; $exam['mode'] = 'exam'; $exam['opened'] = false; $exam['seb_keys'] = [str_repeat('a', 64)];
    $eid = Store::insert('session', $exam);
    $_SERVER['REQUEST_URI'] = '/wp-json/ouinpo-online/v1/sessions/' . $eid;
    $_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH'] = hash('sha256', Service::requestUrl() . str_repeat('a',64));
    try { Service::student($eid, 'start', ['lease' => 'exam-lease-00000001']); throw new RuntimeException('Expected refusal'); } catch (RuntimeException $e) { verify($e->getCode() === 403, 'Exam requires teacher opening'); }
    $r = Store::get($eid, 'session'); Service::manage($eid, ['action' => 'open', 'revision' => $r['revision']]);
    Service::student($eid, 'start', ['lease' => 'exam-lease-00000001']);
    $_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH'] = str_repeat('b',64);
    try { Service::student($eid, 'read', []); throw new RuntimeException('Expected refusal'); } catch (RuntimeException $e) { verify($e->getCode() === 403, 'Protected read validates SEB server-side'); }
    verify(Store::get($eid, 'session')['data']['copies'][1]['resume'] === true, 'Rejected SEB locks continuation until teacher authorization');
    $_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH'] = hash('sha256', Service::requestUrl() . str_repeat('a',64));
    $ep = ['lease' => 'exam-lease-00000001', 'revision' => 0, 'request_id' => 'exam-request-000001', 'answers' => ['q1' => 'answer']];
    try { Service::student($eid, 'save', $ep); throw new RuntimeException('Expected refusal'); } catch (RuntimeException $e) { verify($e->getCode() === 423, 'Valid client alone cannot bypass incident recovery'); }
    $r = Store::get($eid, 'session'); Service::manage($eid, ['action' => 'resume', 'revision' => $r['revision'], 'user' => 1, 'lease' => 'exam-lease-00000001']);
    verify(Service::student($eid, 'save', $ep)['copy']['revision'] === 1, 'Teacher-authorized resumption succeeds');
    Store::mutate($eid, static function (&$data) { $data['copies'][1]['deadline'] = time()-1; });
    $ep['revision'] = 1; $ep['request_id'] = 'exam-request-000002'; $ep['answers']['q1'] = 'too late';
    try { Service::student($eid, 'save', $ep); throw new RuntimeException('Expected refusal'); } catch (RuntimeException $e) { verify($e->getCode() === 409, 'Late save refused'); }
    $expired = Store::get($eid, 'session')['data']['copies'][1];
    verify($expired['status'] === 'submitted' && $expired['answers']['q1'] === 'answer', 'Expiration committed even when late mutation is rejected');
    $r = Store::get($eid, 'session'); Service::manage($eid, ['action'=>'grade','revision'=>$r['revision'],'user'=>1,'grade'=>['q1'=>['points'=>1,'levels'=>[]]]]);
    $r = Store::get($eid, 'session'); Service::manage($eid, ['action'=>'publish','revision'=>$r['revision'],'user'=>1]);
    unset($_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH']);
    verify(Service::review($eid)['correction']['total'] == 1 && Service::review($eid)['resources'] === [], 'Published exam review works without SEB but exposes no protected resources');
    $request = new WP_REST_Request('GET', '/ouinpo-online/v1/sessions'); $request->set_param('area', 'sessions');
    wp_set_current_user(0); verify(Plugin::dispatch($request)->get_data() === [], 'Listing omits unauthorized sessions');
    wp_clear_scheduled_hook('ouinpo_online_deadline', [$eid]);
    wp_set_current_user(1);
    foreach (['groups','group_members','school_levels','academic_years','competencies','competency_teaching','assessments','assessment_competencies','assessment_results','assessment_attendance','user_competencies'] as $suffix) {
        $target = $wpdb->prefix . 'ouin_exo_' . $suffix; $source = $originalPrefix . 'ouin_exo_' . $suffix;
        verify($wpdb->query("CREATE TABLE `$target` LIKE `$source`") !== false, 'Isolated schema ' . $suffix); $cloned[] = $target;
    }
    $wpdb->insert($wpdb->prefix.'ouin_exo_academic_years', ['id'=>1,'slug'=>'qa-local','starts_on'=>'2026-09-01','ends_on'=>'2027-08-31','is_active'=>1]);
    $wpdb->insert($wpdb->prefix.'ouin_exo_groups', ['id'=>1,'label'=>'Synthetic QA class','year_id'=>1]);
    $wpdb->insert($wpdb->prefix.'ouin_exo_group_members', ['group_id'=>1,'user_id'=>1,'role'=>'student']);
    $wpdb->insert($wpdb->prefix.'ouin_exo_competencies', ['id'=>1,'domain'=>'QA','competency'=>'Synthetic competence','label'=>'QA','track'=>'QA','level'=>'QA','active'=>1]);
    $subject['questions'][0]['criteria'] = [['id'=>1,'criterion'=>'Justification']];
    $mid = Service::saveModel($subject);
    $sid = Service::assign(['model'=>$mid,'group'=>1,'mode'=>'home','opens'=>time()-30,'closes'=>time()+3600,'duration'=>0,'tools'=>'Éditeur']);
    $model = Store::get($mid,'model'); $subject['title'] = 'Changed later'; $subject['questions'][0]['points'] = 20;
    Service::saveModel($subject + ['id'=>$mid,'revision'=>$model['revision']]);
    $snapshot = Store::get($sid,'session')['data']['subject'];
    verify($snapshot['title'] === 'QA local' && $snapshot['questions'][0]['points'] == 2 && $snapshot['questions'][0]['criteria'][0]['label'] === 'Synthetic competence', 'Assignment freezes model, scale and BO labels');
    Service::student($sid,'start',['lease'=>'bo-local-test-0001']);
    Service::student($sid,'submit',['revision'=>0,'lease'=>'bo-local-test-0001','request_id'=>'bo-request-0000001','answers'=>['q1'=>'Answer']]);
    $r = Store::get($sid,'session'); Service::manage($sid,['action'=>'grade','revision'=>$r['revision'],'user'=>1,'grade'=>['q1'=>['points'=>1,'levels'=>[1=>'acquired']]]]);
    $r = Store::get($sid,'session'); Service::manage($sid,['action'=>'publish','revision'=>$r['revision'],'user'=>1]);
    $r = Store::get($sid,'session'); Service::syncBO($sid,['revision'=>$r['revision'],'user'=>1,'levels'=>[1=>'consolidating']]);
    verify($wpdb->get_var("SELECT status FROM {$wpdb->prefix}ouin_exo_user_competencies WHERE user_id=1 AND competency_id=1") === 'consolidating', 'Teacher synthesis reaches existing BO progression service');
    $r = Store::get($sid,'session'); Service::syncBO($sid,['revision'=>$r['revision'],'user'=>1,'levels'=>[1=>'acquired']]);
    verify((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ouin_exo_assessments") === 1, 'Repeated BO transfer reuses its assessment');
    wp_clear_scheduled_hook('ouinpo_online_deadline', [$sid]);
    echo "Local database integration passed.\n";
} finally {
    foreach (array_unique(array_filter([$id ?? 0, $eid ?? 0, $sid ?? 0])) as $scheduledId) wp_clear_scheduled_hook('ouinpo_online_deadline', [$scheduledId]);
    // Exact table created above, not any pre-existing application table.
    $wpdb->query("DROP TABLE IF EXISTS `$testTable`");
    foreach ($cloned as $table) $wpdb->query("DROP TABLE IF EXISTS `$table`");
    $wpdb->prefix = $originalPrefix;
    if ($oldSchema === false) delete_option('ouinpo_online_schema'); else update_option('ouinpo_online_schema', $oldSchema, false);
}
