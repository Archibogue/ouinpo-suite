<?php
namespace Ouinpo\Suite\Modules\Internships;

use DateTimeImmutable;
use WP_Error;

defined('ABSPATH') || exit;

final class Reports
{
    public const KINDS = ['search' => 'Recherche de stage', 'daily' => 'En stage'];
    public const PAGE_SIZE = 10;
    public const FIELDS = [
        'search' => [
            'actions' => 'Entreprises contactées et démarches effectuées',
            'responses' => 'Réponses reçues et difficultés rencontrées',
            'next_steps' => 'Relances et prochaines démarches',
        ],
        'daily' => [
            'activities' => 'Activités réalisées et résultats obtenus',
            'technologies' => 'Technologies, outils et méthodes utilisés',
            'observations' => 'Difficultés, solutions et acquis de la journée',
        ],
    ];

    public static function install(): void
    {
        global $wpdb;
        if (get_option('ouinpo_stages_schema') === '2') {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $collate = $wpdb->get_charset_collate();
        $reports = $wpdb->prefix . 'OUINPO_STAGE_REPORTS';
        $images = $wpdb->prefix . 'OUINPO_STAGE_IMAGES';
        dbDelta("CREATE TABLE {$reports} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            student_id bigint unsigned NOT NULL,
            kind varchar(12) NOT NULL,
            period_start date NOT NULL,
            details mediumtext NOT NULL,
            revision int unsigned NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY student_period (student_id,kind,period_start),
            KEY period (kind,period_start)
        ) ENGINE=InnoDB {$collate};");
        dbDelta("CREATE TABLE {$images} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            report_id bigint unsigned NOT NULL,
            filename varchar(255) NOT NULL,
            mime varchar(32) NOT NULL,
            content mediumblob NOT NULL,
            PRIMARY KEY  (id),
            KEY report_id (report_id)
        ) ENGINE=InnoDB {$collate};");
        if ($wpdb->query("SELECT id FROM {$reports} LIMIT 0") !== false
            && $wpdb->query("SELECT id FROM {$images} LIMIT 0") !== false && Records::install()) {
            update_option('ouinpo_stages_schema', '2', false);
        }
    }

    public static function period(string $kind, string $date): ?string
    {
        if (!isset(self::KINDS[$kind]) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $date)) {
            return null;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
        if (!$day || $day->format('Y-m-d') !== $date) {
            return null;
        }
        return $kind === 'search' ? $day->modify('monday this week')->format('Y-m-d') : $date;
    }

    public static function label(string $kind, string $period): string
    {
        $day = new DateTimeImmutable($period, wp_timezone());
        if ($kind === 'search') {
            return 'Semaine du ' . $day->format('d/m/Y') . ' au ' . $day->modify('+6 days')->format('d/m/Y');
        }
        return 'Journée du ' . $day->format('d/m/Y');
    }

    public static function find(int $student, string $kind, string $period): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS WHERE student_id = %d AND kind = %s AND period_start = %s",
            $student, $kind, $period
        ), ARRAY_A);
    }

    public static function history(int $student, string $kind, int $page): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT period_start FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS WHERE student_id = %d AND kind = %s
             ORDER BY period_start DESC LIMIT %d OFFSET %d",
            $student, $kind, self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE
        ), ARRAY_A) ?: [];
    }

    public static function images(int $report): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT id, filename FROM {$wpdb->prefix}OUINPO_STAGE_IMAGES WHERE report_id = %d ORDER BY id", $report
        ), ARRAY_A) ?: [];
    }

    public static function save(int $student, string $kind, string $date, int $revision, array $input, array $uploads, array $remove): bool|WP_Error
    {
        global $wpdb;
        $period = self::period($kind, $date);
        if (!$period || $date > current_datetime()->format('Y-m-d') || $revision < 0) {
            return new WP_Error('period', 'Choisissez une période valide, au plus tard aujourd’hui.');
        }
        $details = [];
        foreach (self::FIELDS[$kind] as $key => $label) {
            $details[$key] = isset($input[$key]) && is_string($input[$key]) ? sanitize_textarea_field($input[$key]) : '';
            if (preg_match('/^.{0,4000}$/usD', $details[$key]) !== 1) {
                return new WP_Error('length', 'Limitez chaque rubrique à 4 000 caractères.');
            }
        }
        if ($kind === 'search') {
            $details['applications'] = Applications::summary($student, $period);
        }
        foreach ($kind === 'daily' ? ['activities', 'technologies'] : (empty($details['applications']) ? ['actions'] : []) as $required) {
            if ($details[$required] === '') {
                return new WP_Error('required', 'Renseignez la rubrique « ' . self::FIELDS[$kind][$required] . ' ».');
            }
        }
        $files = Screenshots::validate($uploads);
        if (is_wp_error($files)) {
            return $files;
        }
        if ($kind !== 'daily' && ($files || $remove)) {
            return new WP_Error('kind', 'Les captures sont réservées aux comptes rendus en entreprise.');
        }

        $reports = $wpdb->prefix . 'OUINPO_STAGE_REPORTS';
        $images = $wpdb->prefix . 'OUINPO_STAGE_IMAGES';
        $storageError = new WP_Error('storage', 'L’enregistrement a échoué. Réessayez avec le formulaire ci-dessous.');
        $conflict = new WP_Error('conflict', 'Une version plus récente est déjà enregistrée. Rechargez la période pour la consulter.');
        if ($wpdb->query('START TRANSACTION') === false) {
            return $storageError;
        }
        $committed = false;
        try {
            $data = [
                'details' => wp_json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => current_time('mysql'), 'revision' => $revision + 1,
            ];
            $key = ['student_id' => $student, 'kind' => $kind, 'period_start' => $period];
            if ($revision === 0) {
                if ($wpdb->insert($reports, $key + $data) === false) {
                    return self::find($student, $kind, $period) ? $conflict : $storageError;
                }
                $id = (int) $wpdb->insert_id;
            } else {
                // Updating the expected revision also locks this report until its images are saved.
                $changed = $wpdb->update($reports, $data, $key + ['revision' => $revision]);
                if ($changed !== 1) {
                    return $changed === false ? $storageError : $conflict;
                }
                $id = (int) (self::find($student, $kind, $period)['id'] ?? 0);
            }
            $existing = self::images($id);
            if (!$id || $wpdb->last_error !== '') {
                return $storageError;
            }
            $remove = array_unique($remove);
            if (array_diff($remove, array_column($existing, 'id'))) {
                return new WP_Error('image', 'Cette capture ne figure pas dans ce compte rendu.');
            }
            if (count($existing) - count($remove) + count($files) > Screenshots::MAX_COUNT) {
                return new WP_Error('count', 'Un compte rendu peut contenir quatre captures au maximum.');
            }
            foreach ($remove as $image) {
                if ($wpdb->delete($images, ['id' => $image, 'report_id' => $id]) !== 1) {
                    return $storageError;
                }
            }
            foreach ($files as $file) {
                // Send ASCII through wpdb's charset checks, store the original bytes privately.
                $bytes = file_get_contents($file['tmp_name']);
                if ($bytes === false || $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$images} (report_id,filename,mime,content) VALUES (%d,%s,%s,FROM_BASE64(%s))",
                    $id, $file['filename'], $file['mime'], base64_encode($bytes)
                )) !== 1) {
                    return $storageError;
                }
            }
            if ($wpdb->query('COMMIT') === false) {
                return $storageError;
            }
            $committed = true;
            return true;
        } finally {
            if (!$committed) {
                $wpdb->query('ROLLBACK');
            }
        }
    }
}
