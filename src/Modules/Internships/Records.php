<?php
namespace Ouinpo\Suite\Modules\Internships;

use WP_Error;

defined('ABSPATH') || exit;

/** Per-site, versioned documents. Separate slots let a review and a student's calendar change independently. */
final class Records
{
    public static function install(): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'OUINPO_STAGE_RECORDS';
        $collate = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            student_id bigint unsigned NOT NULL,
            slot varchar(64) NOT NULL,
            revision int unsigned NOT NULL,
            payload longtext NOT NULL,
            PRIMARY KEY  (student_id,slot),
            KEY slot (slot)
        ) ENGINE=InnoDB {$collate};");
        return $wpdb->query("SELECT payload FROM {$table} LIMIT 0") !== false;
    }

    public static function get(int $student, string $slot): array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT payload,revision FROM {$wpdb->prefix}OUINPO_STAGE_RECORDS WHERE student_id=%d AND slot=%s",
            $student, $slot
        ), ARRAY_A);
        return ['data' => $row ? json_decode($row['payload'], true) : [], 'revision' => (int) ($row['revision'] ?? 0)];
    }

    public static function put(int $student, string $slot, int $revision, array $data): bool|WP_Error
    {
        global $wpdb;
        $table = $wpdb->prefix . 'OUINPO_STAGE_RECORDS';
        $key = ['student_id' => $student, 'slot' => $slot];
        $values = ['payload' => wp_json_encode($data, JSON_UNESCAPED_UNICODE), 'revision' => $revision + 1];
        if ($revision === 0) {
            // No overwrite if another form has just created the same slot.
            $result = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$table} (student_id,slot,revision,payload) VALUES (%d,%s,1,%s)",
                $student, $slot, $values['payload']
            ));
        } else {
            $result = $wpdb->update($table, $values, $key + ['revision' => $revision]);
        }
        if ($result === 1) {
            return true;
        }
        return new WP_Error('save', $result === false ? 'Échec de l’enregistrement. Réessayez.'
            : 'Le dossier a changé depuis son ouverture. Rechargez la page avant de réessayer.');
    }

    public static function form(string $action, int $revision, string $scope = ''): void
    {
        wp_nonce_field('ouinpo_stages_' . $action . $scope, 'stage_token', false);
        echo '<input type="hidden" name="stage_action" value="' . esc_attr($action) . '">';
        echo '<input type="hidden" name="stage_version" value="' . $revision . '">';
    }

    public static function version(string $action, string $scope = ''): int
    {
        $version = filter_var(Module::param($_POST, 'stage_version'), FILTER_VALIDATE_INT);
        if ($version === false || $version < 0 || !wp_verify_nonce(Module::param($_POST, 'stage_token'), 'ouinpo_stages_' . $action . $scope)) {
            wp_die('Formulaire invalide ou expiré.', '', ['response' => 403, 'back_link' => true]);
        }
        return $version;
    }
}
