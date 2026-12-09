<?php
namespace Ouinpo\Suite\Modules\Internships;

use WP_Error;

defined('ABSPATH') || exit;

final class Checklist
{
    public const STEPS = ['gestage' => 'Intranet GeStage complété avec assurance',
        'downloaded' => 'Convention téléchargée', 'teacher' => 'Convention signée par le professeur',
        'company' => 'Convention signée par l’entreprise', 'student' => 'Convention signée par l’élève'];

    public static function available(array $period): bool
    {
        return !empty($period['signed']) || !empty($period['start']);
    }

    public static function remaining(array $period): array
    {
        return array_filter(self::STEPS, static fn($key) => empty($period['checklist'][$key]), ARRAY_FILTER_USE_KEY);
    }

    public static function save(int $student, int $version): bool|WP_Error
    {
        $periods = Records::get($student, 'calendar')['data'];
        $id = Module::param($_POST, 'period_id');
        if (!isset($periods[$id]) || !self::available($periods[$id])) {
            return new WP_Error('period', 'Confirmez d’abord que le stage a été trouvé.');
        }
        $posted = $_POST['checklist'] ?? [];
        if (!is_array($posted)) {
            return new WP_Error('checklist', 'Étapes invalides. Rechargez le formulaire.');
        }
        foreach (self::STEPS as $key => $label) {
            $periods[$id]['checklist'][$key] = Module::param($posted, $key) === '1';
        }
        return Records::put($student, 'calendar', $version, $periods);
    }

    public static function summary(array $period): string
    {
        if (!self::available($period)) {
            return 'Démarches après avoir trouvé le stage';
        }
        $remaining = self::remaining($period);
        if (!$remaining) {
            return 'Dossier complet · 3 signatures obtenues';
        }
        $signatures = 3 - count(array_intersect_key($remaining, array_flip(['teacher', 'company', 'student'])));
        return 'À faire : ' . reset($remaining) . ' · ' . $signatures . '/3 signatures';
    }

    public static function render(int $student, string $id, bool $editable = true): void
    {
        $record = Records::get($student, 'calendar');
        $period = $record['data'][$id] ?? [];
        if (!self::available($period)) {
            return;
        }
        $remaining = self::remaining($period);
        $started = !empty($period['start']) && $period['start'] <= current_datetime()->format('Y-m-d');
        echo '<section class="stage-card"><h3>Dossier de stage · ' . esc_html($period['name']) . '</h3>';
        if ($remaining && $started) {
            echo '<p class="stage-overdue"><strong>Dossier incomplet · le stage a commencé.</strong></p>';
        }
        echo '<p><strong>' . esc_html(self::summary($period)) . '</strong></p>';
        if ($editable) {
            echo '<form method="post" action="' . esc_url(get_permalink()) . '" class="stage-entry stage-checklist"><p>Cochez chaque étape effectuée.</p>';
            Records::form('checklist', $record['revision']);
            echo '<input type="hidden" name="period_id" value="' . esc_attr($id) . '">';
            foreach (self::STEPS as $key => $label) {
                echo '<label><input type="checkbox" name="checklist[' . $key . ']" value="1" ' . checked(!empty($period['checklist'][$key]), true, false) . '> ' . esc_html($label) . '</label>';
            }
            echo '<button type="submit">Enregistrer les étapes</button></form>';
        } else {
            echo '<p>Avancement déclaré par l’élève</p><ul>';
            foreach (self::STEPS as $key => $label) {
                echo '<li>' . esc_html((isset($remaining[$key]) ? 'À faire · ' : 'Fait · ') . $label) . '</li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
}
