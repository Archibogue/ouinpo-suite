<?php
namespace Ouinpo\Suite\Modules\Internships;

use WP_Error;

defined('ABSPATH') || exit;

final class Applications
{
    private const STATUS = ['prepared' => 'À contacter', 'sent' => 'Candidature envoyée', 'followup' => 'Relance effectuée', 'interview' => 'Entretien', 'accepted' => 'Stage proposé', 'declined' => 'Refus'];

    public static function save(int $student, int $version): bool|WP_Error
    {
        $apps = Records::get($student, 'applications')['data'];
        $id = Module::param($_POST, 'application_id');
        if ($id !== '' && !isset($apps[$id])) {
            return new WP_Error('application', 'Candidature inconnue.');
        }
        $name = sanitize_text_field(Module::param($_POST, 'company'));
        $date = Module::param($_POST, 'event_date');
        $next = Module::param($_POST, 'next_date');
        $status = Module::param($_POST, 'application_status');
        if (!$name || !isset(self::STATUS[$status]) || !Reports::period('daily', $date)
            || $date > current_datetime()->format('Y-m-d') || ($next && !Reports::period('daily', $next))) {
            return new WP_Error('entry', 'Indiquez l’entreprise, un statut et une date de démarche valide.');
        }
        $id = $id ?: wp_generate_uuid4();
        $apps[$id]['name'] = $name;
        $apps[$id]['events'][] = ['date' => $date, 'status' => $status, 'next' => $next, 'note' => sanitize_textarea_field(Module::param($_POST, 'event_note'))];
        // Equal-date entries remain in submission order.
        usort($apps[$id]['events'], static fn($a, $b) => strcmp($a['date'], $b['date']));
        return Records::put($student, 'applications', $version, $apps);
    }

    public static function summary(int $student, string $week): array
    {
        $lines = [];
        $end = Calendar::dates($week)[6];
        foreach (Records::get($student, 'applications')['data'] as $app) {
            foreach ($app['events'] as $event) {
                if ($event['date'] >= $week && $event['date'] <= $end) {
                    $lines[] = $event['date'] . ' · ' . $app['name'] . ' · ' . self::describe($event);
                }
            }
        }
        sort($lines, SORT_STRING);
        return $lines;
    }

    private static function describe(array $event): string
    {
        return self::STATUS[$event['status']] . ($event['note'] ? ' — ' . $event['note'] : '')
            . ($event['next'] ? ' · Relance prévue le ' . mysql2date('d/m/Y', $event['next']) : '');
    }

    public static function render(int $student): void
    {
        $record = Records::get($student, 'applications');
        echo '<h2>Mes candidatures</h2><p>Les démarches datées de la semaine sont jointes au CR de recherche lors de sa transmission.</p>';
        foreach (['' => []] + $record['data'] as $id => $app) {
            $events = $app['events'] ?? [];
            $last = $events ? end($events) : [];
            $title = $id ? $app['name'] . ' · ' . self::STATUS[$last['status']] : 'Nouvelle candidature';
            echo '<details class="stage-card"' . (!$record['data'] ? ' open' : '') . '><summary>' . esc_html($title) . '</summary>';
            foreach ($events as $event) {
                echo '<p>' . esc_html(mysql2date('d/m/Y', $event['date']) . ' · ' . self::describe($event)) . '</p>';
            }
            echo '<form method="post" class="stage-entry">';
            Records::form('applications', $record['revision']);
            echo '<input type="hidden" name="application_id" value="' . esc_attr($id) . '">';
            echo '<label>Entreprise<input name="company" required maxlength="160" value="' . esc_attr($app['name'] ?? '') . '"></label>';
            echo '<label>Date de la démarche<input type="date" name="event_date" required value="' . esc_attr(current_datetime()->format('Y-m-d')) . '"></label>';
            echo '<label>Statut<select name="application_status">';
            foreach (self::STATUS as $value => $label) {
                echo '<option value="' . $value . '" ' . selected($last['status'] ?? 'sent', $value, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></label><label>Échange ou résultat<textarea name="event_note" maxlength="2000"></textarea></label>';
            echo '<label>Prochaine relance<input type="date" name="next_date"></label><button>Enregistrer la démarche</button></form></details>';
        }
    }
}
