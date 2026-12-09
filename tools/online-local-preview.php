<?php
/** Synthetic localhost-only UI harness using real WordPress + repository code. */
declare(strict_types=1);
$cli = PHP_SAPI === 'cli';
if (!$cli && (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))) { http_response_code(404); exit; }
if ($cli && ($argv[1] ?? '') !== '--bsiotest-local') exit("Usage: php -d mysqli.default_port=10009 tools/online-local-preview.php --bsiotest-local <wp-root>\n");
$fixturePath = dirname(__DIR__) . '/tmp/online-local-fixture.json';
$fixture = is_file($fixturePath) ? json_decode(file_get_contents($fixturePath), true) : [];
$wpRoot = realpath($cli ? ($argv[2] ?? '') : ($fixture['wp_root'] ?? ''));
if (!$wpRoot || basename(dirname($wpRoot, 2)) !== 'bsiotest') throw new RuntimeException('Local test only');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!$cli && in_array($path, ['/assets/js/front/online-assessments.js', '/assets/css/front/online-assessments.css'], true)) {
    header('Content-Type: ' . (str_ends_with($path, '.js') ? 'application/javascript' : 'text/css')); readfile(dirname(__DIR__) . $path); exit;
}
define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);
require $wpRoot . '/wp-load.php';
if (parse_url(home_url(), PHP_URL_HOST) !== 'bsiotest.local') throw new RuntimeException('Wrong site');
require_once dirname(__DIR__) . '/src/Modules/Submissions/plugin/Online/Plugin.php';
use Ouinpo\Online\{Store, Plugin};
add_filter('pre_wp_mail', static fn() => true);
wp_set_current_user(1);
if ($cli) {
    Store::install();
    $subject = ['title' => '[RECETTE LOCALE] Programmation', 'instructions' => 'Répondre aux deux questions.', 'resources' => [], 'questions' => [
        ['id' => 'q1', 'prompt' => 'Écrire une fonction somme(a, b).', 'type' => 'code', 'points' => 3, 'expected' => 'return a + b', 'criteria' => []],
        ['id' => 'q2', 'prompt' => 'Expliquer votre choix.', 'type' => 'text', 'points' => 2, 'expected' => 'Addition de deux nombres.', 'criteria' => []]]];
    $model = Store::insert('model', $subject);
    $session = Store::insert('session', ['model' => $model, 'subject' => $subject, 'model_revision' => 0, 'group' => 0, 'mode' => 'home', 'opens' => time()-60,
        'closes' => time()+7200, 'duration' => 60, 'tools' => 'Éditeur intégré, aucune exécution de code.', 'seb_keys' => [], 'opened' => true, 'recipients' => [1], 'extra' => [], 'copies' => [], 'grades' => [], 'published' => []]);
    file_put_contents($fixturePath, wp_json_encode(['wp_root' => $wpRoot, 'model' => $model, 'session' => $session]));
    echo "Synthetic local fixture ready.\n"; exit;
}
if (str_starts_with($path, '/api/')) {
    $route = substr($path, 5);
    if (!in_array($route, ['models', 'sessions', 'catalog', 'sessions/' . $fixture['session']], true)) { http_response_code(404); exit; }
    $request = new WP_REST_Request($_SERVER['REQUEST_METHOD'], '/ouinpo-online/v1/' . $route);
    $request->set_header('Content-Type', 'application/json'); $request->set_body(file_get_contents('php://input'));
    $request->set_param('teacher', $_GET['teacher'] ?? '');
    if (str_starts_with($route, 'sessions/')) $request->set_param('id', $fixture['session']); else $request->set_param('area', $route);
    // Preview is restricted to synthetic fixture records. Real site records are never listed.
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $route === 'models') {
        $r = Store::get($fixture['model'], 'model'); $response = new WP_REST_Response([['id' => $fixture['model'], 'revision' => (int)$r['revision'], 'subject' => $r['data']]]);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && $route === 'sessions') {
        $r = Store::get($fixture['session'], 'session'); $response = new WP_REST_Response([['id' => $fixture['session'], 'title' => $r['data']['subject']['title'], 'mode' => 'home', 'closes' => $r['data']['closes']]]);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !str_starts_with($route, 'sessions/')) {
        $response = new WP_Error('preview', 'La recette UI ne crée pas de données hors fixture.', ['status' => 403]);
    } else $response = Plugin::dispatch($request);
    if (is_wp_error($response)) $response = rest_convert_error_to_response($response);
    http_response_code($response->get_status()); header('Content-Type: application/json; charset=utf-8'); echo wp_json_encode($response->get_data()); exit;
}
if ($path !== '/') { http_response_code(404); exit; }
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Recette locale devoirs</title><link rel="stylesheet" href="/assets/css/front/online-assessments.css"></head><body><p>RECETTE SYNTHÉTIQUE LOCALE — <a href="/?teacher=1">Enseignant</a> · <a href="/">Élève</a></p><div class="ouinpo-online" data-online data-teacher="<?= isset($_GET['teacher']) ? '1' : '0' ?>" data-session="<?= $fixture['session'] ?>" data-root="/api/" data-home="/" data-nonce="local"></div><script src="/assets/js/front/online-assessments.js"></script></body></html>
