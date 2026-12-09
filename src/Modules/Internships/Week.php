<?php
namespace Ouinpo\Suite\Modules\Internships;

use WP_Error;

defined('ABSPATH') || exit;

final class Week
{
    public const STATES = ['read' => 'Lu', 'complete' => 'À compléter'];

    public static function reports(string $week, ?int $student = null): array
    {
        global $wpdb;
        $params = [$week, Calendar::dates($week)[6]];
        $where = '';
        $fields = 'id,student_id,kind,period_start,revision';
        if ($student !== null) {
            $where = ' AND student_id=%d';
            $params[] = $student;
            $fields .= ',details,updated_at';
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT {$fields} FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS WHERE period_start BETWEEN %s AND %s {$where}
             ORDER BY period_start,kind,id", ...$params
        ), ARRAY_A) ?: [];
    }

    public static function stamp(array $rows): int
    {
        // Rows are never deleted and each accepted edit increments the revision.
        return array_sum(array_column($rows, 'revision'));
    }

    public static function missing(array $expected, array $rows): array
    {
        foreach ($rows as $row) {
            unset($expected[$row['kind'] . ':' . $row['period_start']]);
        }
        return $expected;
    }

    public static function status(array $review, array $rows): string
    {
        if (!$review) {
            return $rows ? 'À lire' : '—';
        }
        return self::stamp($rows) !== (int) $review['stamp'] ? 'À relire' : self::STATES[$review['status']];
    }

    public static function save(int $student, string $week, int $version): bool|WP_Error
    {
        $rows = self::reports($week, $student);
        $stamp = self::stamp($rows);
        if (Module::param($_POST, 'report_stamp') !== (string) $stamp) {
            return new WP_Error('changed', 'Un compte rendu a changé. Rechargez la semaine pour le lire.');
        }
        $status = Module::param($_POST, 'review_status');
        $note = sanitize_textarea_field(Module::param($_POST, 'review_note'));
        $posted = $_POST['report_notes'] ?? [];
        $notes = [];
        foreach ($rows as $row) {
            $value = is_array($posted) ? Module::param($posted, $row['id']) : '';
            if (trim($value) !== '') {
                $notes[$row['id']] = sanitize_textarea_field($value);
            }
        }
        if (!isset(self::STATES[$status]) || ($status === 'complete' && !$note && !$notes) || ($status === 'read' && !$rows)) {
            return new WP_Error('review', 'Choisissez un statut et précisez le complément demandé. Un rendu est nécessaire pour marquer la semaine comme lue.');
        }
        $index = array_column($rows, null, 'id');
        $target = $notes ? $index[array_key_first($notes)] : ($rows[0] ?? []);
        return Records::put($student, 'review:' . $week, $version, ['status' => $status, 'note' => $note,
            'target' => ['stage_kind' => $target['kind'] ?? 'search', 'stage_date' => $target['period_start'] ?? $week],
            'notes' => $notes, 'stamp' => $stamp, 'date' => current_time('mysql'), 'teacher' => get_current_user_id()]);
    }

    public static function studentInbox(int $student, string $base): void
    {
        global $wpdb;
        $reviews = $wpdb->get_results($wpdb->prepare("SELECT slot,payload FROM {$wpdb->prefix}OUINPO_STAGE_RECORDS
            WHERE student_id=%d AND slot LIKE %s ORDER BY slot DESC", $student, 'review:%'), ARRAY_A) ?: [];
        if (!$reviews) {
            return;
        }
        $changed = array_column(self::changed([$student]), null, 'slot');
        $pending = 0;
        foreach ($reviews as $row) {
            if (!isset($changed[$row['slot']]) && json_decode($row['payload'], true)['status'] === 'complete') {
                $pending++;
            }
        }
        echo '<details class="stage-card"' . ($pending ? ' open' : '') . '><summary>Mes retours enseignants' . ($pending ? ' · ' . $pending . ' à compléter' : '') . '</summary><ul>';
        foreach ($reviews as $row) {
            $monday = substr($row['slot'], 7);
            $data = json_decode($row['payload'], true);
            $url = add_query_arg($data['target'] ?? ['stage_kind' => 'search', 'stage_date' => $monday], $base);
            $status = isset($changed[$row['slot']]) ? 'Mis à jour depuis le retour' : self::STATES[$data['status']];
            echo '<li><a href="' . esc_url($url) . '">' . esc_html(Reports::label('search', $monday)) . '</a> · ' . esc_html($status) . '</li>';
        }
        echo '</ul></details>';
    }

    public static function studentFeedback(int $student, string $week): void
    {
        $data = Records::get($student, 'review:' . $week)['data'];
        if (!$data) {
            return;
        }
        $rows = self::reports($week, $student);
        $status = self::status($data, $rows);
        echo '<aside class="stage-card"><h3>Retour enseignant · ' . esc_html(Reports::label('search', $week)) . '</h3><strong>'
            . esc_html($status === 'À relire' ? 'Compte rendu mis à jour depuis le retour' : $status) . '</strong>';
        echo '<p class="stage-lines">' . esc_html($data['note']) . '</p>';
        foreach ($rows as $row) {
            if (!empty($data['notes'][$row['id']])) {
                $url = add_query_arg(['stage_kind' => $row['kind'], 'stage_date' => $row['period_start']], get_permalink());
                echo '<p class="stage-lines"><a href="' . esc_url($url) . '">' . esc_html(Reports::label($row['kind'], $row['period_start'])) . '</a><br>' . esc_html($data['notes'][$row['id']]) . '</p>';
            }
        }
        echo '</aside>';
    }

    /** Older weeks with a new submission after a review, including a change made within the same second. */
    public static function changed(array $students): array
    {
        if (!$students) {
            return [];
        }
        global $wpdb;
        $ids = implode(',', array_map('intval', $students));
        $records = $wpdb->prefix . 'OUINPO_STAGE_RECORDS';
        $reports = $wpdb->prefix . 'OUINPO_STAGE_REPORTS';
        $rows = $wpdb->get_results("SELECT s.student_id,s.slot,s.payload,totals.stamp FROM {$records} s
            JOIN (SELECT student_id,DATE_SUB(period_start, INTERVAL WEEKDAY(period_start) DAY) AS monday,SUM(revision) AS stamp
                  FROM {$reports} WHERE student_id IN ({$ids}) GROUP BY student_id,monday) totals
              ON totals.student_id=s.student_id AND s.slot=CONCAT('review:',totals.monday)
            ORDER BY totals.monday DESC", ARRAY_A) ?: [];
        return array_filter($rows, static fn($row) => (int) $row['stamp'] !== (int) json_decode($row['payload'], true)['stamp']);
    }
}
