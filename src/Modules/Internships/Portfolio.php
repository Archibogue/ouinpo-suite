<?php
namespace Ouinpo\Suite\Modules\Internships;

use Ouinpo\Suite\Core\StudentName;
use WP_Error;

defined('ABSPATH') || exit;

final class Portfolio
{
    public static function save(int $student, int $version): bool|WP_Error
    {
        $date = Module::param($_POST, 'portfolio_day');
        $report = Reports::period('daily', $date) ? Reports::find($student, 'daily', $date) : null;
        if (!$report) {
            return new WP_Error('report', 'CRA introuvable.');
        }
        $items = Records::get($student, 'portfolio')['data'];
        if (isset($_POST['remove_item'])) {
            unset($items[$date]);
        } else {
            $skills = sanitize_textarea_field(Module::param($_POST, 'skills'));
            $images = $_POST['selected_images'] ?? [];
            $allowed = array_column(Reports::images((int) $report['id']), 'id');
            if (!$skills || !is_array($images) || array_filter($images, static fn($id) => !is_string($id) || !ctype_digit($id)) || array_diff($images, $allowed)) {
                return new WP_Error('selection', 'Décrivez les compétences mobilisées et choisissez des captures de ce CRA.');
            }
            $items[$date] = ['skills' => $skills, 'images' => array_unique(array_map('intval', $images))];
            ksort($items);
        }
        return Records::put($student, 'portfolio', $version, $items);
    }

    public static function editor(int $student, array $report): void
    {
        $record = Records::get($student, 'portfolio');
        $date = $report['period_start'];
        $item = $record['data'][$date] ?? [];
        echo '<details class="stage-card"><summary>' . ($item ? 'Modifier la sélection pour mon bilan' : 'Ajouter cette activité à mon bilan') . '</summary><form method="post" class="stage-entry">';
        Records::form('portfolio', $record['revision']);
        echo '<input type="hidden" name="portfolio_day" value="' . esc_attr($date) . '"><label>Quelles compétences avez-vous mobilisées et comment ?<textarea required name="skills" maxlength="4000">' . esc_textarea($item['skills'] ?? '') . '</textarea></label>';
        foreach (Reports::images((int) $report['id']) as $image) {
            echo '<label><input type="checkbox" name="selected_images[]" value="' . (int) $image['id'] . '" ' .
                checked(in_array((int) $image['id'], $item['images'] ?? [], true), true, false) . '> Inclure ' . esc_html($image['filename']) . '</label>';
        }
        echo '<button>Enregistrer dans le bilan</button>';
        if ($item) {
            echo '<button name="remove_item" value="1" formnovalidate>Retirer du bilan</button>';
        }
        echo '</form></details>';
    }

    public static function render(int $student, string $base): void
    {
        $items = Records::get($student, 'portfolio')['data'];
        echo '<h2>Mon bilan de stage</h2><p>Ouvrez un CRA transmis pour sélectionner une activité, expliquer les compétences mobilisées et choisir les captures à inclure.</p>';
        if ($items) {
            echo '<ul>';
            foreach ($items as $date => $item) {
                $url = add_query_arg(['stage_kind' => 'daily', 'stage_date' => $date], $base);
                echo '<li><a href="' . esc_url($url) . '">' . esc_html(Reports::label('daily', $date)) . '</a> · ' . esc_html($item['skills']) . '</li>';
            }
            $url = wp_nonce_url(admin_url('admin-post.php?action=ouinpo_stage_portfolio'), 'ouinpo_stage_portfolio');
            echo '</ul><a class="button" href="' . esc_url($url) . '">Télécharger le bilan imprimable (HTML)</a>';
        }
        Views::history($base, $student, 'daily', current_datetime()->format('Y-m-d'));
    }

    public static function download(): void
    {
        $student = get_current_user_id();
        if (!Module::isStudent($student)) {
            wp_die('Accès refusé.', '', ['response' => 403]);
        }
        check_admin_referer('ouinpo_stage_portfolio');
        $items = Records::get($student, 'portfolio')['data'];
        if (!$items) {
            wp_die('Sélectionnez une activité dans un CRA.', '', ['back_link' => true]);
        }
        global $wpdb;
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        header('Content-Disposition: attachment; filename="bilan-stage.html"');
        header('X-Content-Type-Options: nosniff');
        echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Bilan de stage</title>';
        echo '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:52rem;margin:2rem auto;padding:0 1rem;color:#18232c}p{white-space:pre-wrap}img{max-width:100%;max-height:34rem}figure{break-inside:avoid;margin:1rem 0}h2,h3{break-after:avoid}</style>';
        echo '<h1>Bilan de stage</h1><p>' . esc_html(StudentName::format(wp_get_current_user())) . '</p>';
        foreach ($items as $date => $item) {
            $report = Reports::find($student, 'daily', $date);
            if (!$report) {
                continue;
            }
            echo '<section><h2>' . esc_html(Reports::label('daily', $date)) . '</h2>';
            $details = json_decode($report['details'], true);
            foreach (['activities', 'technologies', 'observations'] as $key) {
                if (!empty($details[$key])) {
                    echo '<h3>' . esc_html(Reports::FIELDS['daily'][$key]) . '</h3><p>' . esc_html($details[$key]) . '</p>';
                }
            }
            echo '<h3>Compétences mobilisées</h3><p>' . esc_html($item['skills']) . '</p>';
            foreach ($item['images'] as $id) {
                $image = $wpdb->get_row($wpdb->prepare("SELECT filename,mime,content FROM {$wpdb->prefix}OUINPO_STAGE_IMAGES WHERE id=%d AND report_id=%d", $id, $report['id']), ARRAY_A);
                if ($image && in_array($image['mime'], ['image/jpeg','image/png','image/webp'], true)) {
                    echo '<figure><img alt="' . esc_attr($image['filename']) . '" src="data:' . esc_attr($image['mime']) . ';base64,' . base64_encode($image['content']) . '"><figcaption>' . esc_html($image['filename']) . '</figcaption></figure>';
                }
            }
            echo '</section>';
        }
        echo '</html>';
        exit;
    }
}
