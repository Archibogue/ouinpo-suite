<?php
namespace Ouinpo\Online;

defined('ABSPATH') || exit;

/** Pure state transitions, shared by HTTP requests and the deadline worker. */
final class Rules {
    public const LEVELS = ['not_acquired', 'in_progress', 'consolidating', 'acquired'];

    public static function check(bool $ok, string $message, int $code = 400): void {
        if (!$ok) throw new \RuntimeException($message, $code);
    }

    public static function seb(string $url, string $header, array $keys): bool {
        if (!preg_match('/^[a-f0-9]{64}$/iD', $header)) return false;
        $url = explode('#', $url, 2)[0];
        foreach ($keys as $key) {
            if (preg_match('/^[a-f0-9]{64}$/D', $key) && hash_equals(hash('sha256', $url . $key), strtolower($header))) return true;
        }
        return false;
    }

    public static function expire(array &$s, int $now): bool {
        $changed = false;
        foreach ($s['copies'] as &$c) {
            if ($c['status'] === 'working' && $now >= $c['deadline']) {
                $c['status'] = 'submitted';
                $c['submitted_at'] = $c['deadline'];
                $c['revision']++;
                self::event($c, 'deadline', $now);
                $changed = true;
            }
        }
        return $changed;
    }

    public static function event(array &$c, string $type, int $now): void {
        $c['events'][] = ['type' => $type, 'at' => $now];
        // Bounded pedagogical journal: no IP, UA, key, answer or surveillance payload.
        $c['events'] = array_slice($c['events'], -500);
    }

    public static function act(array &$s, int $user, string $action, array $p, int $now): void {
        self::check(in_array($user, $s['recipients'], true), 'Accès refusé.', 403);
        self::expire($s, $now);
        $c = $s['copies'][$user] ?? null;
        if ($action === 'start' && $c) return;
        // An acknowledged mutation can be retried after submission or expiration.
        if (in_array($action, ['save', 'submit'], true) && $c) {
            $token = (string) ($p['request_id'] ?? '');
            if (isset($c['receipts'][$token])) {
                $digest = hash('sha256', json_encode([$action, $p], JSON_UNESCAPED_UNICODE));
                self::check(hash_equals($c['receipts'][$token], $digest), 'Identifiant déjà utilisé pour une autre requête.', 409);
                return;
            }
        }
        self::check($now >= $s['opens'] && $now < $s['closes'], 'Session hors créneau.', 403);
        self::check($s['mode'] !== 'exam' || $s['opened'], 'Le professeur doit ouvrir la session.', 403);
        if ($action === 'start') {
            $duration = $s['duration'] ? $s['duration'] + ($s['extra'][$user] ?? 0) : 0;
            $s['copies'][$user] = ['status' => 'working', 'started_at' => $now,
                'deadline' => min($s['closes'], $duration ? $now + $duration * 60 : $s['closes']),
                'revision' => 0, 'answers' => [], 'events' => [], 'receipts' => [],
                'lease' => (string) ($p['lease'] ?? ''), 'last_seen' => $now, 'resume' => false];
            self::check(strlen($s['copies'][$user]['lease']) >= 16, 'Identifiant de composition manquant.');
            self::event($s['copies'][$user], 'start', $now);
            return;
        }
        self::check($c !== null, 'Commencez la copie.', 409);
        $c =& $s['copies'][$user];
        if ($action === 'event') {
            self::check($c['status'] === 'working', 'Copie verrouillée.', 409);
            if ($s['mode'] === 'exam' && in_array($p['event'] ?? '', ['visibility', 'offline', 'online'], true)) self::event($c, $p['event'], $now);
            return;
        }
        $token = (string) ($p['request_id'] ?? '');
        self::check((bool) preg_match('/^[a-zA-Z0-9-]{16,80}$/D', $token), 'Identifiant de requête invalide.');
        $digest = hash('sha256', json_encode([$action, $p], JSON_UNESCAPED_UNICODE));
        if (isset($c['receipts'][$token])) {
            self::check(hash_equals($c['receipts'][$token], $digest), 'Identifiant déjà utilisé pour une autre requête.', 409);
            return;
        }
        self::check($c['status'] === 'working', 'Copie verrouillée.', 409);
        if ($s['mode'] === 'exam') {
            self::check(!$c['resume'] && ($c['lease'] === ($p['lease'] ?? '') && $now - $c['last_seen'] <= 120), 'Reprise à autoriser par le professeur.', 423);
        }
        self::check(isset($p['revision']) && (int) $p['revision'] === $c['revision'], 'Une autre sauvegarde a modifié la copie. Rechargez après avoir conservé votre texte.', 409);
        self::check(in_array($action, ['save', 'submit'], true), 'Action inconnue.');
        $answers = $p['answers'] ?? [];
        self::check(is_array($answers), 'Réponses invalides.');
        $allowed = array_column($s['subject']['questions'], 'id');
        foreach ($answers as $id => $answer) {
            self::check(in_array((string) $id, $allowed, true) && is_string($answer) && strlen($answer) <= 100000, 'Réponse invalide ou trop longue.');
        }
        $c['answers'] = $answers;
        $c['last_seen'] = $now;
        $c['revision']++;
        $c['receipts'][$token] = $digest;
        $c['receipts'] = array_slice($c['receipts'], -100, null, true);
        if ($action === 'submit') {
            $c['status'] = 'submitted';
            $c['submitted_at'] = $now;
        }
        self::event($c, $action, $now);
    }

    public static function grade(array $subject, array $input, bool $partial = false): array {
        $out = []; $total = 0; $max = 0; $summary = []; $labels = [];
        foreach ($subject['questions'] as $q) {
            if ($partial && !isset($input[$q['id']])) continue;
            $r = $input[$q['id']] ?? [];
            self::check(isset($r['points']) && is_numeric($r['points']) && is_finite((float) $r['points']) && $r['points'] >= 0 && $r['points'] <= $q['points'], 'Points hors barème.');
            $levels = [];
            foreach ($q['criteria'] as $criterion) {
                $id = $criterion['id']; $level = $r['levels'][$id] ?? '';
                self::check(in_array($level, self::LEVELS, true), 'Évaluez séparément chaque compétence.');
                $levels[$id] = $level;
                $summary[$id][] = $level;
                $labels[$id] = $criterion['label'] ?? ('BO ' . $id);
            }
            $out[$q['id']] = ['points' => (float) $r['points'], 'comment' => sanitize_textarea_field($r['comment'] ?? ''), 'levels' => $levels];
            $total += (float) $r['points']; $max += $q['points'];
        }
        return ['questions' => $out, 'total' => $total, 'max' => $max, 'competencies' => $summary, 'labels' => $labels,
            'complete' => count($out) === count($subject['questions'])];
    }

    /** Explicit student DTO: never serialize a session or a teacher subject directly. */
    public static function view(array $s, int $user, int $now): array {
        self::check(in_array($user, $s['recipients'], true), 'Accès refusé.', 403);
        $c = $s['copies'][$user] ?? null;
        $out = ['title' => $s['subject']['title'], 'instructions' => $s['subject']['instructions'],
            'tools' => $s['tools'], 'mode' => $s['mode'], 'opens' => $s['opens'], 'closes' => $s['closes'],
            'duration' => $s['duration'], 'extra' => $s['extra'][$user] ?? 0, 'opened' => $s['opened'], 'now' => $now];
        if (!$c) return $out;
        $out['copy'] = array_intersect_key($c, array_flip(['status', 'deadline', 'revision', 'answers', 'submitted_at']));
        $out['questions'] = array_map(static fn($q) => array_intersect_key($q, array_flip(['id', 'prompt', 'type', 'points'])), $s['subject']['questions']);
        $out['resources'] = $s['subject']['resources'];
        if (isset($s['published'][$user])) $out['correction'] = $s['published'][$user];
        return $out;
    }
}
