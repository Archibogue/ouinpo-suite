<?php
namespace Ouinpo\Online;
use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\Privacy\LearningAudiencePolicy;
defined('ABSPATH') || exit;

final class Service {
    public static function teacher(): bool { return current_user_can('manage_options') || current_user_can(Capabilities::MANAGE_ASSESSMENTS); }
    public static function own(array $r): void {
        Rules::check(self::teacher() && ((int) $r['owner'] === get_current_user_id() || current_user_can('manage_options')), 'Accès enseignant refusé.', 403);
    }
    public static function catalog(): array {
        global $wpdb;
        Rules::check(self::teacher(), 'Accès refusé.', 403);
        $p = $wpdb->prefix . 'ouin_exo_';
        Rules::check($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'competencies')) === $p . 'competencies', 'Activez et migrez le module Exercices / suivi BO.');
        $resources = [];
        foreach (get_posts(['post_type' => 'ouinpo_resource', 'post_status' => 'publish', 'posts_per_page' => -1]) as $post) {
            $ids = (array) get_post_meta($post->ID, '_ouinpo_res_attachments_list', true);
            $ids[] = (int) get_post_meta($post->ID, '_ouinpo_res_attachment', true);
            foreach (array_unique(array_map('intval', $ids)) as $id) {
                if ($id && str_contains(wp_normalize_path((string) get_attached_file($id)), '/ouinpo/')) $resources[] = ['id' => $id, 'title' => $post->post_title . ' — ' . get_the_title($id)];
            }
        }
        $members = $wpdb->get_results("SELECT gm.group_id,gm.user_id,u.display_name FROM {$p}group_members gm JOIN {$wpdb->users} u ON u.ID=gm.user_id WHERE gm.role='student' ORDER BY u.display_name", ARRAY_A) ?: [];
        return ['resources' => $resources, 'members' => $members, 'groups' => $wpdb->get_results("SELECT id,label FROM {$p}groups ORDER BY label", ARRAY_A) ?: [],
            'competencies' => $wpdb->get_results("SELECT id,competency,domain FROM {$p}competencies WHERE active=1 ORDER BY id", ARRAY_A) ?: [],
            'exercises' => $wpdb->get_results("SELECT id,title,statement FROM {$p}exercises ORDER BY id DESC LIMIT 1000", ARRAY_A) ?: []];
    }
    private static function text($value): string {
        Rules::check(is_string($value) && strlen($value) <= 100000, 'Texte invalide ou trop long.');
        return str_replace("\0", '', wp_check_invalid_utf8($value));
    }
    public static function subject(array $p): array {
        global $wpdb;
        $title = sanitize_text_field($p['title'] ?? '');
        Rules::check($title !== '', 'Titre obligatoire.');
        $questions = $p['questions'] ?? [];
        Rules::check(is_array($questions) && count($questions) > 0 && count($questions) <= 100, 'Prévoyez entre 1 et 100 questions.');
        $out = []; $ids = [];
        foreach ($questions as $q) {
            $id = (string) ($q['id'] ?? '');
            Rules::check((bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,60}$/D', $id) && !isset($ids[$id]), 'Identifiant de question invalide ou répété.'); $ids[$id] = true;
            Rules::check(in_array($q['type'] ?? '', ['text', 'code'], true), 'Type de réponse invalide.');
            Rules::check(is_numeric($q['points'] ?? null) && is_finite((float) $q['points']) && $q['points'] >= 0 && $q['points'] <= 1000, 'Barème invalide.');
            $criteria = []; $seen = [];
            foreach (($q['criteria'] ?? []) as $criterion) {
                $cid = (int) ($criterion['id'] ?? 0);
                $c = $wpdb->get_row($wpdb->prepare("SELECT id,competency,domain FROM {$wpdb->prefix}ouin_exo_competencies WHERE id=%d AND active=1", $cid), ARRAY_A);
                Rules::check((bool) $c && !isset($seen[$cid]), 'Compétence BO invalide ou répétée.'); $seen[$cid] = true;
                $criteria[] = ['id' => $cid, 'label' => $c['competency'], 'domain' => $c['domain'], 'criterion' => sanitize_textarea_field($criterion['criterion'] ?? '')];
            }
            $prompt = self::text($q['prompt'] ?? '');
            Rules::check(trim($prompt) !== '', 'Énoncé obligatoire.');
            $out[] = ['id' => $id, 'prompt' => $prompt, 'type' => $q['type'], 'points' => (float) $q['points'],
                'expected' => self::text($q['expected'] ?? ''), 'criteria' => $criteria];
        }
        $resources = array_values(array_unique(array_map('intval', (array) ($p['resources'] ?? []))));
        foreach ($resources as $id) {
            $a = get_post($id); $parent = $a ? get_post($a->post_parent) : null;
            Rules::check($a && $a->post_type === 'attachment' && $a->post_status !== 'trash' && $parent && $parent->post_type === 'ouinpo_resource' && $parent->post_status === 'publish', 'Choisissez un fichier des ressources privées.');
            $path = wp_normalize_path((string) get_attached_file($id));
            Rules::check(str_contains($path, '/ouinpo/'), 'Le fichier doit être stocké dans les ressources privées.');
        }
        return ['title' => $title, 'instructions' => sanitize_textarea_field($p['instructions'] ?? ''), 'questions' => $out, 'resources' => $resources];
    }
    public static function saveModel(array $p): int {
        Rules::check(self::teacher(), 'Accès refusé.', 403);
        $data = self::subject($p); $id = (int) ($p['id'] ?? 0);
        if (!$id) return Store::insert('model', $data);
        $r = Store::get($id, 'model'); self::own($r);
        Rules::check(isset($p['revision']) && (int) $p['revision'] === (int) $r['revision'] && Store::cas($r, $data), 'Modèle modifié ailleurs. Rechargez.', 409);
        return $id;
    }
    public static function assign(array $p): int {
        global $wpdb;
        $r = Store::get((int) ($p['model'] ?? 0), 'model'); self::own($r);
        $group = (int) ($p['group'] ?? 0);
        Rules::check((bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ouin_exo_groups WHERE id=%d", $group)), 'Classe invalide.');
        $members = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->prefix}ouin_exo_group_members WHERE group_id=%d AND role='student'", $group)));
        $members = LearningAudiencePolicy::filterClassStudentIds($members, $group);
        if (!empty($p['recipients'])) $members = array_values(array_intersect($members, array_map('intval', $p['recipients'])));
        Rules::check(count($members) > 0, 'Aucun élève destinataire.');
        $mode = $p['mode'] ?? ''; $opens = (int) ($p['opens'] ?? 0); $closes = (int) ($p['closes'] ?? 0); $duration = (int) ($p['duration'] ?? 0);
        Rules::check(in_array($mode, ['home', 'exam'], true) && $opens > 0 && $closes > max($opens, time()) && $duration >= 0 && $duration <= 10080, 'Mode, dates ou durée invalides.');
        $keys = array_values(array_filter(array_map('strtolower', preg_split('/\s+/', trim($p['seb_keys'] ?? '')))));
        foreach ($keys as $key) Rules::check((bool) preg_match('/^[a-f0-9]{64}$/D', $key), 'Browser Exam Key invalide.');
        Rules::check($mode !== 'exam' || ($keys && $duration > 0), 'Examen : durée et Browser Exam Keys obligatoires.');
        $tools = sanitize_textarea_field($p['tools'] ?? ''); Rules::check($tools !== '', 'Précisez les ressources et outils autorisés.');
        $subject = $r['data'];
        // Pin file bytes as well as subject text. A replaced file must not silently change an exam.
        $files = [];
        foreach ($subject['resources'] as $id) {
            $path = get_attached_file($id); Rules::check(is_file($path) && is_readable($path), 'Ressource manquante.');
            $files[] = ['id' => $id, 'name' => get_the_title($id), 'sha256' => hash_file('sha256', $path)];
        }
        $subject['resources'] = $files;
        $id = Store::insert('session', ['model' => (int) $r['id'], 'model_revision' => (int) $r['revision'], 'subject' => $subject,
            'group' => $group, 'recipients' => array_values($members), 'mode' => $mode, 'opens' => $opens, 'closes' => $closes,
            'duration' => $duration, 'tools' => $tools, 'seb_keys' => $keys, 'opened' => $mode === 'home',
            'extra' => [], 'copies' => [], 'grades' => [], 'published' => []]);
        wp_schedule_single_event($closes, 'ouinpo_online_deadline', [$id]);
        return $id;
    }
    public static function requestUrl(): string {
        $base = wp_parse_url(home_url('/'));
        // Never trust Host or forwarded headers for key validation. Preserve raw path/query bytes.
        return $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '') . ($_SERVER['REQUEST_URI'] ?? '/');
    }
    public static function access(array $s, int $user): void {
        Rules::check($user > 0 && in_array($user, $s['recipients'], true), 'Accès refusé.', 403);
        if ($s['mode'] === 'exam') Rules::check(Rules::seb(self::requestUrl(), $_SERVER['HTTP_X_SAFEEXAMBROWSER_REQUESTHASH'] ?? '', $s['seb_keys']), 'Configuration Safe Exam Browser refusée.', 403);
    }
    public static function guard(int $id, array $s, int $user): void {
        try { self::access($s, $user); }
        catch (\RuntimeException $e) {
            if (in_array($user, $s['recipients'], true) && $s['mode'] === 'exam') {
                Store::mutate($id, static function (&$current) use ($user) {
                    if (isset($current['copies'][$user]) && $current['copies'][$user]['status'] === 'working' && !$current['copies'][$user]['resume']) {
                        $current['copies'][$user]['resume'] = true;
                        Rules::event($current['copies'][$user], 'seb_rejected', time());
                    }
                });
            }
            throw $e;
        }
    }
    public static function student(int $id, string $action, array $p): array {
        $user = get_current_user_id(); $r = Store::get($id, 'session'); self::guard($id, $r['data'], $user);
        // Persist expiration independently, even if the requested mutation is subsequently refused.
        Store::expire($id);
        $s = Store::mutate($id, static function (&$s) use ($user, $action, $p) {
            self::access($s, $user);
            if ($action !== 'read') Rules::act($s, $user, $action, $p, time());
        });
        if ($action === 'start' && isset($s['copies'][$user])) wp_schedule_single_event($s['copies'][$user]['deadline'], 'ouinpo_online_deadline', [$id]);
        $v = Rules::view($s, $user, time());
        if (isset($v['resources'])) $v['resources'] = array_map(static fn($f) => ['id' => $f['id'], 'name' => $f['name'], 'url' => add_query_arg(['ouinpo_online_file' => $f['id'], 'session' => $id, '_wpnonce' => wp_create_nonce('online_file_' . $id)], home_url('/'))], $v['resources']);
        return $v;
    }
    public static function review(int $id): array {
        $s = Store::get($id, 'session')['data']; $user = get_current_user_id();
        Rules::check($user > 0 && in_array($user, $s['recipients'], true), 'Accès refusé.', 403);
        Rules::check(isset($s['published'][$user]) && ($s['copies'][$user]['status'] ?? '') === 'submitted', 'Bilan non publié.', 403);
        $v = Rules::view($s, $user, time());
        $v['resources'] = []; // Published read-only copy, not a route into protected exam resources.
        return $v;
    }
    public static function manage(int $id, array $p): array {
        Store::expire($id);
        return Store::mutate($id, static function (&$s, $r) use ($p) {
            self::own($r); $action = $p['action'] ?? 'read'; $user = (int) ($p['user'] ?? 0);
            if ($action === 'read') return;
            Rules::check(isset($p['revision']) && (int) $p['revision'] === (int) $r['revision'], 'Session modifiée. Rechargez avant de poursuivre.', 409);
            if ($action === 'open') { $s['opened'] = true; return; }
            Rules::check(in_array($user, $s['recipients'], true), 'Destinataire invalide.');
            if ($action === 'extra') {
                Rules::check(!isset($s['copies'][$user]), 'Le temps supplémentaire se définit avant le démarrage.');
                $minutes = (int) ($p['minutes'] ?? 0); Rules::check($minutes >= 0 && $minutes <= 1440, 'Temps invalide.'); $s['extra'][$user] = $minutes; return;
            }
            Rules::check(isset($s['copies'][$user]), 'Copie non commencée.');
            $c =& $s['copies'][$user];
            if ($action === 'resume') {
                Rules::check($c['status'] === 'working' && time() < $c['deadline'], 'Copie remise ou échue.');
                Rules::check(strlen($p['lease'] ?? '') >= 16, 'Code de reprise manquant.');
                $c['lease'] = $p['lease']; $c['resume'] = false; $c['last_seen'] = time(); self::resumeEvent($c); return;
            }
            Rules::check($c['status'] === 'submitted', 'Attendez la remise.');
            if ($action === 'grade') { $s['grades'][$user] = Rules::grade($s['subject'], $p['grade'] ?? [], true); return; }
            if ($action === 'publish') {
                Rules::check(!empty($s['grades'][$user]['complete']), 'Correction complète requise.');
                // Publish a separate snapshot: later edits remain private until published again.
                $s['published'][$user] = $s['grades'][$user]; return;
            }
            throw new \RuntimeException('Action inconnue.', 400);
        });
    }
    /** Explicit teacher synthesis, never infer a common level from a question's score. */
    public static function syncBO(int $id, array $p): void {
        global $wpdb;
        Rules::check(class_exists('Ouinpo\\Exercises\\AssessmentsService'), 'Le module Évaluations BO doit être actif.');
        $t = Store::table();
        foreach (['assessments', 'assessment_competencies', 'assessment_results', 'user_competencies', 'competency_teaching'] as $suffix) {
            $table = $wpdb->prefix . 'ouin_exo_' . $suffix;
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s', $table), ARRAY_A);
            Rules::check($status && strtolower($status['Engine']) === 'innodb', 'Le suivi BO nécessite ses tables migrées en InnoDB.');
        }
        $wpdb->query('START TRANSACTION');
        try {
            $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE id=%d FOR UPDATE", $id));
            $r = Store::get($id, 'session'); self::own($r); $s = $r['data'];
            Rules::check((int) ($p['revision'] ?? -1) === (int) $r['revision'], 'Session modifiée. Rechargez.', 409);
            $user = (int) ($p['user'] ?? 0);
            Rules::check(isset($s['published'][$user]), 'Publiez la correction avant son transfert BO.');
            $rows = []; $ids = [];
            foreach ($s['subject']['questions'] as $q) foreach ($q['criteria'] as $c) $ids[] = $c['id'];
            $ids = array_values(array_unique($ids));
            Rules::check(count($ids) > 0, 'Aucune compétence BO.');
            foreach ($ids as $cid) {
                $level = $p['levels'][$cid] ?? '';
                Rules::check(in_array($level, Rules::LEVELS, true), 'Choisissez un niveau de synthèse pour chaque compétence.');
                $rows[] = ['user_id' => $user, 'competency_id' => $cid, 'observed_status' => $level, 'note' => 'Synthèse volontaire du devoir en ligne #' . $id];
            }
            $assessment = (int) ($s['bo_assessment'] ?? 0);
            if (!$assessment) {
                $assessment = \Ouinpo\Exercises\AssessmentsService::save_competency_assessment([
                    'title' => $s['subject']['title'] . ' — session #' . $id, 'group_id' => $s['group'],
                    'due_on' => wp_date('Y-m-d', $s['closes']), 'competency_ids' => $ids, 'notes' => 'Session en ligne #' . $id]);
                Rules::check(!is_wp_error($assessment), 'Création du bilan BO impossible.', 503);
                $s['bo_assessment'] = $assessment;
            }
            $result = \Ouinpo\Exercises\AssessmentsService::save_competency_results($assessment, $rows, true, get_current_user_id());
            Rules::check(!is_wp_error($result) && !$wpdb->last_error, 'Transfert BO impossible.', 503);
            foreach ($rows as $row) {
                $saved = $wpdb->get_var($wpdb->prepare("SELECT observed_status FROM {$wpdb->prefix}ouin_exo_assessment_results WHERE assessment_id=%d AND user_id=%d AND competency_id=%d", $assessment, $user, $row['competency_id']));
                Rules::check($saved === $row['observed_status'], 'Le résultat BO n’a pas été enregistré.', 503);
            }
            $s['bo_synced'][$user] = ['at' => time(), 'levels' => $p['levels']];
            Rules::check(Store::cas($r, $s), 'Session modifiée.', 409);
            Rules::check($wpdb->query('COMMIT') !== false, 'Validation BO impossible.', 503);
        } catch (\Throwable $e) { $wpdb->query('ROLLBACK'); throw $e; }
    }
    private static function resumeEvent(array &$c): void { Rules::event($c, 'teacher_resume', time()); }
}
