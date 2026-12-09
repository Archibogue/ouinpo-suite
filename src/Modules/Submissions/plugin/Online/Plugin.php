<?php
namespace Ouinpo\Online;
defined('ABSPATH') || exit;
require_once __DIR__ . '/Rules.php';
require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/Service.php';

final class Plugin {
    public static function boot(): void {
        add_action('init', [Store::class, 'install']);
        add_action('ouinpo_online_deadline', [Store::class, 'expire']);
        add_filter('cron_schedules', static function ($s) { $s['online_minute'] = ['interval' => 60, 'display' => 'Copies en ligne']; return $s; });
        add_action('init', static function () { if (!wp_next_scheduled('ouinpo_online_sweep')) wp_schedule_event(time() + 60, 'online_minute', 'ouinpo_online_sweep'); });
        add_action('ouinpo_online_sweep', [Store::class, 'sweep']);
        add_action('rest_api_init', [self::class, 'routes']);
        add_filter('rest_post_dispatch', static function ($response, $server, $request) {
            if (str_starts_with($request->get_route(), '/ouinpo-online/')) $response->header('Cache-Control', 'private, no-store, max-age=0');
            return $response;
        }, 10, 3);
        add_action('admin_menu', static function () {
            add_submenu_page(\Ouinpo\Suite\Core\Admin\AdminMenuRegistry::rootSlug(), 'Devoirs en ligne', 'Devoirs en ligne',
                current_user_can('manage_options') ? 'manage_options' : \Ouinpo\Suite\Core\Capabilities::MANAGE_ASSESSMENTS,
                'ouinpo-online', static function () { if (Service::teacher()) echo '<div class="wrap">' . self::mount(true) . '</div>'; });
        });
        add_shortcode('ouinpo_online', static fn() => is_user_logged_in() ? self::mount(false) : '<p>Connectez-vous pour accéder à vos devoirs.</p>');
        add_filter('do_shortcode_tag', static function ($output, $tag) {
            static $shown = false;
            if ($tag === 'ouinpo_online') $shown = true;
            if (!$shown && $tag === 'ouinpo_my_submissions' && is_user_logged_in()) {
                $shown = true; return self::mount(false) . $output;
            }
            return $output;
        }, 10, 2);
        add_action('template_redirect', [self::class, 'page'], 0);
    }
    private static function mount(bool $teacher, int $id = 0, bool $review = false): string {
        wp_enqueue_script('ouinpo-online', OUINPO_SUITE_URL . 'assets/js/front/online-assessments.js', [], '1.0.0', true);
        wp_enqueue_style('ouinpo-online', OUINPO_SUITE_URL . 'assets/css/front/online-assessments.css', [], '1.0.0');
        return '<div class="ouinpo-online" data-online data-review="' . ($review ? '1' : '0') . '" data-teacher="' . ($teacher ? '1' : '0') . '" data-session="' . $id . '" data-root="' . esc_url(rest_url('ouinpo-online/v1/')) . '" data-home="' . esc_url(home_url('/')) . '" data-nonce="' . esc_attr(wp_create_nonce('wp_rest')) . '"><p>Chargement des devoirs…</p></div>';
    }
    public static function page(): void {
        if (!isset($_GET['ouinpo_online_session']) && !isset($_GET['ouinpo_online_file']) && !isset($_GET['ouinpo_online_review'])) return;
        try {
            Rules::check(is_user_logged_in(), 'Connexion requise.', 401);
            $review = isset($_GET['ouinpo_online_review']) && !isset($_GET['ouinpo_online_file']);
            $id = (int) ($review ? $_GET['ouinpo_online_review'] : ($_GET['ouinpo_online_session'] ?? $_GET['session'] ?? 0));
            if ($review) Service::review($id);
            else { $r = Store::get($id, 'session'); Service::guard($id, $r['data'], get_current_user_id()); }
            nocache_headers(); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
            if (isset($_GET['ouinpo_online_file'])) {
                Rules::check(wp_verify_nonce($_GET['_wpnonce'] ?? '', 'online_file_' . $id) !== false, 'Lien expiré.', 403);
                $s = Store::expire($id); $c = $s['copies'][get_current_user_id()] ?? null;
                Rules::check($c && $c['status'] === 'working' && time() >= $s['opens'], 'Ressource indisponible.', 403);
                $file = null;
                foreach ($s['subject']['resources'] as $f) if ($f['id'] === (int) $_GET['ouinpo_online_file']) $file = $f;
                Rules::check($file !== null, 'Ressource non autorisée.', 403);
                $path = get_attached_file($file['id']);
                Rules::check($path && is_file($path) && is_readable($path) && hash_equals($file['sha256'], hash_file('sha256', $path)), 'Ressource modifiée ou manquante. Contactez le professeur.', 409);
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . sanitize_file_name(basename($path)) . '"');
                readfile($path); exit;
            }
            show_admin_bar(false);
            $mount = self::mount(false, $id, $review);
            echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Composition — OuInPo</title>';
            wp_print_styles('ouinpo-online');
            echo '</head><body><main>' . $mount . '</main>';
            wp_print_scripts('ouinpo-online'); echo '</body></html>'; exit;
        } catch (\RuntimeException $e) { wp_die(esc_html($e->getMessage()), 'Devoir en ligne', ['response' => $e->getCode() ?: 400]); }
    }
    public static function routes(): void {
        $permission = static fn() => is_user_logged_in();
        register_rest_route('ouinpo-online/v1', '/(?P<area>catalog|models|sessions)', [
            'methods' => ['GET', 'POST'], 'permission_callback' => $permission, 'callback' => [self::class, 'dispatch']]);
        register_rest_route('ouinpo-online/v1', '/sessions/(?P<id>\d+)', [
            'methods' => ['GET', 'POST'], 'permission_callback' => $permission, 'callback' => [self::class, 'dispatch']]);
    }
    public static function dispatch(\WP_REST_Request $req) {
        try {
            $p = $req->get_json_params() ?: []; $area = $req['area']; $id = (int) $req['id']; $post = $req->get_method() === 'POST';
            Rules::check(is_array($p), 'Corps JSON invalide.');
            Rules::check(strlen($req->get_body()) <= 2000000, 'Requête trop volumineuse.', 413);
            if ($id) {
                if ($req->get_param('teacher') === '1') {
                    $r = Store::get($id, 'session'); Service::own($r);
                    if ($post && ($p['action'] ?? '') === 'sync_bo') Service::syncBO($id, $p);
                    else Service::manage($id, $post ? $p : ['action' => 'read']);
                    $r = Store::get($id, 'session');
                    $data = ['id' => $id, 'revision' => (int) $r['revision'], 'session' => $r['data'], 'students' => []];
                    // Keys are write-only, including for teachers using this endpoint.
                    unset($data['session']['seb_keys']);
                    foreach ($r['data']['recipients'] as $uid) { $u = get_userdata($uid); $data['students'][$uid] = $u ? $u->display_name : 'Élève ' . $uid; }
                } elseif (!$post && $req->get_param('review') === '1') $data = Service::review($id);
                else $data = Service::student($id, $post ? ($p['action'] ?? '') : 'read', $p);
            } elseif ($area === 'catalog') {
                $data = Service::catalog();
            } elseif ($post) {
                Rules::check(Service::teacher(), 'Accès refusé.', 403);
                $data = ['id' => $area === 'models' ? Service::saveModel($p) : Service::assign($p)];
            } else {
                $data = [];
                foreach (Store::listing($area === 'models' ? 'model' : 'session') as $r) {
                    $s = json_decode($r['payload'], true);
                    if ($area === 'models') {
                        if (Service::teacher() && ((int) $r['owner'] === get_current_user_id() || current_user_can('manage_options'))) $data[] = ['id' => (int) $r['id'], 'revision' => (int) $r['revision'], 'subject' => $s];
                    } elseif (Service::teacher() && $req->get_param('teacher') === '1') {
                        if ((int) $r['owner'] === get_current_user_id() || current_user_can('manage_options')) $data[] = ['id' => (int) $r['id'], 'title' => $s['subject']['title'], 'mode' => $s['mode']];
                    } elseif (in_array(get_current_user_id(), $s['recipients'], true)) {
                        // Listing is deliberately limited: no subject/questions, grades or keys.
                        $data[] = ['id' => (int) $r['id'], 'title' => $s['subject']['title'], 'mode' => $s['mode'], 'closes' => $s['closes'], 'published' => isset($s['published'][get_current_user_id()])];
                    }
                }
            }
            $response = new \WP_REST_Response($data);
            $response->header('Cache-Control', 'private, no-store, max-age=0'); return $response;
        } catch (\RuntimeException $e) { return new \WP_Error('online_error', $e->getMessage(), ['status' => $e->getCode() >= 400 && $e->getCode() <= 599 ? $e->getCode() : 400]); }
    }
}
Plugin::boot();
