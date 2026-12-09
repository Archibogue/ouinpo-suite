<?php
namespace Ouinpo\Suite\Modules\Internships;

use DateTimeImmutable;
use WP_Error;

defined('ABSPATH') || exit;

final class Calendar
{
    private const DAYS = [1 => 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
    private const DATES = ['search' => 'Début de la recherche', 'signed' => 'Stage trouvé le', 'start' => 'Premier jour en entreprise', 'end' => 'Dernier jour en entreprise'];

    public static function ensureSearch(int $student): array|WP_Error
    {
        $record = Records::get($student, 'calendar');
        if ($record['data']) {
            return $record;
        }
        global $wpdb;
        $today = current_datetime()->format('Y-m-d');
        $firstReport = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(period_start) FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS WHERE student_id=%d AND kind='search'", $student
        ));
        $start = $firstReport && Reports::period('daily', $firstReport) ? min($today, $firstReport) : $today;
        $period = ['name' => 'Mon stage', 'search' => $start, 'signed' => '', 'start' => '', 'end' => '',
            'days' => [1, 2, 3, 4, 5], 'absences' => []];
        $saved = Records::put($student, 'calendar', $record['revision'], [wp_generate_uuid4() => $period]);
        $current = Records::get($student, 'calendar');
        // A concurrent first visit may have inserted the calendar or already confirmed a placement.
        return $current['data'] ? $current : (is_wp_error($saved) ? $saved : new WP_Error('calendar', 'Le suivi n’a pas pu démarrer. Rechargez la page.'));
    }

    /** A phase lasts for the whole placement, including weekends and declared absences. */
    public static function phase(array $periods, string $date): array
    {
        $candidates = [];
        foreach ($periods as $id => $period) {
            if ($period['end'] && $period['end'] < $date) {
                $state = 'finished';
                $order = $period['end'];
            } elseif ($period['start'] && $period['start'] <= $date) {
                $state = 'daily';
                $order = $period['start'];
            } elseif (($period['signed'] && $period['signed'] <= $date)
                || ($period['start'] && !$period['search'])) {
                $state = 'waiting';
                $order = $period['start'] ?: '9999-12-31';
            } elseif ($period['search'] && $period['search'] <= $date) {
                $state = 'search';
                $order = $period['search'];
            } else {
                $state = 'upcoming';
                $dates = array_filter([$period['search'], $period['signed'], $period['start']]);
                $order = $dates ? min($dates) : '9999-12-31';
            }
            $candidates[$state][] = ['period' => $period, 'period_id' => (string) $id, 'order' => $order];
        }
        // Current placements take precedence over a search for a later placement.
        foreach (['daily', 'search', 'waiting', 'upcoming', 'finished'] as $state) {
            if (empty($candidates[$state])) {
                continue;
            }
            $ascending = in_array($state, ['waiting', 'upcoming'], true);
            usort($candidates[$state], static fn($a, $b) => $ascending
                ? strcmp($a['order'], $b['order']) : strcmp($b['order'], $a['order']));
            return ['state' => $state, 'period' => $candidates[$state][0]['period'],
                'period_id' => $candidates[$state][0]['period_id']];
        }
        return ['state' => 'search', 'period' => [], 'period_id' => ''];
    }

    public static function dates(string $week): array
    {
        $monday = new DateTimeImmutable($week, wp_timezone());
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $monday->modify("+{$i} days")->format('Y-m-d');
        }
        return $dates;
    }

    /** Return the keys of reports due through the chosen day. Expectations from overlapping periods are combined. */
    public static function expected(array $periods, string $week, string $through): array
    {
        $expected = [];
        foreach (self::dates($week) as $offset => $date) {
            if ($date > $through) {
                break;
            }
            foreach ($periods as $period) {
                if (in_array($date, $period['absences'], true)) {
                    continue;
                }
                $stops = array_filter([$period['signed'], $period['start']]);
                $stop = $stops ? min($stops) : '';
                if ($offset < 5 && $period['search'] && $date >= $period['search'] && (!$stop || $date < $stop)) {
                    $expected['search:' . $week] = 'CR de recherche';
                }
                if ($period['start'] && $date >= $period['start'] && $date <= $period['end'] && in_array($offset + 1, $period['days'], true)) {
                    $expected['daily:' . $date] = 'CRA du ' . mysql2date('d/m', $date);
                }
            }
        }
        return $expected;
    }

    public static function confirm(int $student, int $version): bool|WP_Error
    {
        $periods = Records::get($student, 'calendar')['data'];
        $id = Module::param($_POST, 'period_id');
        $date = Module::param($_POST, 'signed');
        if (!isset($periods[$id]) || $periods[$id]['signed'] !== '') {
            return new WP_Error('period', 'Cette période a changé. Rechargez votre suivi.');
        }
        if (!Reports::period('daily', $date) || $date > current_datetime()->format('Y-m-d')
            || ($periods[$id]['start'] && $date > $periods[$id]['start'])) {
            return new WP_Error('signed', 'Indiquez la date à laquelle vous avez trouvé le stage, au plus tard aujourd’hui et avant son début.');
        }
        $periods[$id]['signed'] = $date;
        // A student may first open the module after finding their placement.
        $periods[$id]['search'] = min($periods[$id]['search'] ?: $date, $date);
        return Records::put($student, 'calendar', $version, $periods);
    }

    public static function save(int $student, int $version, bool $placementOnly = false): bool|WP_Error
    {
        $periods = Records::get($student, 'calendar')['data'];
        $id = Module::param($_POST, 'period_id');
        if ($id !== '' && !isset($periods[$id])) {
            return new WP_Error('period', 'Période inconnue.');
        }
        if ($placementOnly && (!isset($periods[$id]) || !$periods[$id]['signed'])) {
            return new WP_Error('period', 'Confirmez d’abord la date à laquelle vous avez trouvé le stage.');
        }
        if (!$placementOnly && isset($_POST['remove_period']) && $id !== '') {
            unset($periods[$id]);
            return Records::put($student, 'calendar', $version, $periods);
        }
        $period = $periods[$id] ?? [];
        foreach (self::DATES as $key => $label) {
            if ($placementOnly && in_array($key, ['search', 'signed'], true)) {
                continue;
            }
            $date = Module::param($_POST, $key);
            if ($date !== '' && !Reports::period('daily', $date)) {
                return new WP_Error('date', 'Date invalide pour « ' . $label . ' ».');
            }
            $period[$key] = $date;
        }
        if ($placementOnly && (!$period['start'] || !$period['end'] || $period['start'] < $period['signed'])) {
            return new WP_Error('dates', 'Indiquez les deux dates du stage, avec un début à partir de la date de confirmation.');
        }
        if ((!$period['start'] && !$period['signed'] && !$period['search'])
            || (bool) $period['start'] !== (bool) $period['end']
            || ($period['start'] && $period['end'] < $period['start'])
            || ($period['signed'] && $period['search'] && $period['signed'] < $period['search'])
            || ($period['start'] && $period['search'] && $period['start'] < $period['search'])) {
            return new WP_Error('dates', 'Vérifiez les dates de recherche et les deux bornes de la période en entreprise.');
        }
        $period['days'] = array_values(array_intersect(array_keys(self::DAYS), array_filter((array) ($_POST['days'] ?? []), 'is_scalar')));
        if ($period['start'] && !$period['days']) {
            return new WP_Error('days', 'Indiquez les jours travaillés en entreprise.');
        }
        if (!$placementOnly) {
            $period['absences'] = preg_split('/[\s,;]+/', trim(Module::param($_POST, 'absences')), -1, PREG_SPLIT_NO_EMPTY);
        }
        foreach ($period['absences'] as $date) {
            if (!Reports::period('daily', $date)) {
                return new WP_Error('absences', 'Indiquez les absences au format AAAA-MM-JJ.');
            }
        }
        $period['name'] = sanitize_text_field(Module::param($_POST, 'period_name')) ?: ($period['name'] ?? 'Mon stage');
        $periods[$id ?: wp_generate_uuid4()] = $period;
        return Records::put($student, 'calendar', $version, $periods);
    }

    public static function progressForm(string $id): void
    {
        $record = Records::get(get_current_user_id(), 'calendar');
        $period = $record['data'][$id] ?? null;
        if (!$period || ($period['signed'] && $period['start'])) {
            return;
        }
        $found = $period['signed'] !== '';
        if (!$found) {
            echo '<details class="stage-card"><summary>J’ai trouvé mon stage</summary>';
        }
        echo '<form method="post" action="' . esc_url(get_permalink()) . '" class="stage-entry">';
        Records::form($found ? 'placement' : 'found', $record['revision']);
        echo '<input type="hidden" name="period_id" value="' . esc_attr($id) . '">';
        if (!$found) {
            $today = current_datetime()->format('Y-m-d');
            echo '<label>Stage trouvé le<input type="date" name="signed" required max="' . esc_attr($today) . '" value="' . esc_attr($today) . '"></label>';
        } else {
            echo '<label>Entreprise (facultatif)<input name="period_name" maxlength="160" value="' . esc_attr($period['name'] === 'Mon stage' ? '' : $period['name']) . '"></label>';
            foreach (['start' => 'Premier jour en entreprise', 'end' => 'Dernier jour en entreprise'] as $key => $label) {
                echo '<label>' . $label . '<input type="date" required name="' . $key . '" min="' . esc_attr($period['signed']) . '"></label>';
            }
            echo '<fieldset><legend>Jours en entreprise</legend>';
            foreach (self::DAYS as $day => $label) {
                echo '<label><input type="checkbox" name="days[]" value="' . $day . '" ' . checked(in_array($day, $period['days'], true), true, false) . '> ' . $label . '</label> ';
            }
            echo '</fieldset>';
        }
        echo '<button type="submit">' . ($found ? 'Enregistrer la période de stage' : 'Confirmer la date') . '</button></form>';
        if (!$found) {
            echo '</details>';
        }
    }

    public static function teacherSummary(array $periods): void
    {
        if (!$periods) {
            return;
        }
        echo '<details class="stage-card"><summary>Calendrier déclaré par l’élève</summary>';
        foreach ($periods as $period) {
            echo '<h3>' . esc_html($period['name']) . '</h3><ul>';
            foreach (self::DATES as $key => $label) {
                if ($period[$key]) {
                    echo '<li>' . esc_html($label . ' · ' . mysql2date('d/m/Y', $period[$key])) . '</li>';
                }
            }
            if ($period['start']) {
                echo '<li>' . esc_html(implode(', ', array_intersect_key(self::DAYS, array_flip($period['days'])))) . '</li>';
            }
            if ($period['absences']) {
                echo '<li>Absences et fermetures · ' . esc_html(implode(', ', array_map(static fn($day) => mysql2date('d/m/Y', $day), $period['absences']))) . '</li>';
            }
            echo '</ul>';
        }
        echo '</details>';
    }

    public static function render(int $student): void
    {
        $record = Records::get($student, 'calendar');
        echo '<h2>Mon calendrier</h2><p>La recherche démarre automatiquement. Vous pouvez ajuster ici les dates de vos périodes et déclarer les absences.</p>';
        foreach ($record['data'] + ['' => []] as $id => $period) {
            echo '<details class="stage-card"' . (!$record['data'] ? ' open' : '') . '><summary>' . esc_html($period['name'] ?? 'Ajouter une période') . '</summary>';
            echo '<form method="post" class="stage-entry">';
            Records::form('calendar', $record['revision']);
            echo '<input type="hidden" name="period_id" value="' . esc_attr($id) . '">';
            echo '<label>Entreprise ou nom de la période<input name="period_name" maxlength="160" value="' . esc_attr($period['name'] ?? '') . '"></label>';
            foreach (self::DATES as $key => $label) {
                echo '<label>' . esc_html($label) . '<input type="date" name="' . $key . '" value="' . esc_attr($period[$key] ?? '') . '"></label>';
            }
            echo '<fieldset><legend>Jours en entreprise</legend>';
            foreach (self::DAYS as $day => $label) {
                echo '<label><input type="checkbox" name="days[]" value="' . $day . '" ' . checked(in_array($day, $period['days'] ?? [1,2,3,4,5], true), true, false) . '> ' . $label . '</label> ';
            }
            echo '</fieldset><label>Absences et jours de fermeture (une date AAAA-MM-JJ par ligne)<textarea name="absences">' . esc_textarea(implode("\n", $period['absences'] ?? [])) . '</textarea></label>';
            echo '<button type="submit">Enregistrer la période</button>';
            if ($id) {
                echo '<button type="submit" name="remove_period" value="1" formnovalidate>Retirer cette période du calendrier</button>';
            }
            echo '</form>';
            if ($id) {
                Checklist::render($student, (string) $id);
            }
            echo '</details>';
        }
    }
}
