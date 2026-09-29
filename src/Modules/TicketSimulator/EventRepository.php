<?php
namespace Ouinpo\Suite\Modules\TicketSimulator;
defined('ABSPATH') || exit;

final class EventRepository
{
    public function add(array $attempt, string $ticket, array $event): void
    {
        global $wpdb;
        ScenarioRepository::check($wpdb->insert(ScenarioRepository::table('events'), [
            'attempt_id' => $attempt['id'], 'ticket_key' => $ticket, 'student_id' => $attempt['student_id'],
            'event_type' => $event['type'], 'payload' => wp_json_encode($event), 'created_at' => current_time('mysql', true),
        ]));
    }
    public function listing(int $attemptId, int $after = 0): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . ScenarioRepository::table('events') . ' WHERE attempt_id=%d AND id>%d ORDER BY id ASC LIMIT 500', $attemptId, $after), ARRAY_A) ?: [];
        foreach ($rows as &$row) { $row['payload'] = json_decode($row['payload'], true); }
        return $rows;
    }
    /** Reset boundaries must be known even when the journal is only partially loaded. */
    public function resetBoundaries(int $attemptId): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT ticket_key, MAX(id) AS reset_id FROM ' . ScenarioRepository::table('events') . " WHERE attempt_id=%d AND event_type='ticket_reset' GROUP BY ticket_key", $attemptId), ARRAY_A) ?: [];
        return array_map('intval', array_column($rows, 'reset_id', 'ticket_key'));
    }
}
