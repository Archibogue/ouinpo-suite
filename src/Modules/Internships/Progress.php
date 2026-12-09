<?php
namespace Ouinpo\Suite\Modules\Internships;

use DateTimeImmutable;

defined('ABSPATH') || exit;

final class Progress
{
    /** Fetch only the metadata needed by the dashboard, once for the whole class. */
    public static function reports(array $students): array
    {
        if (!$students) {
            return [];
        }
        global $wpdb;
        $ids = implode(',', array_map('intval', $students));
        $rows = $wpdb->get_results("SELECT student_id,kind,period_start FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS
            WHERE student_id IN ({$ids}) ORDER BY period_start", ARRAY_A) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[$row['student_id']][] = $row;
        }
        return $result;
    }

    public static function summary(array $calendar, array $reports, string $today): array
    {
        $weeks = [];
        foreach ($calendar as $period) {
            $stops = array_filter([$period['signed'], $period['start']]);
            $stop = $stops ? min($stops) : '';
            $searchEnd = $stop ? (new DateTimeImmutable($stop, wp_timezone()))->modify('-1 day')->format('Y-m-d') : $today;
            foreach ([[$period['search'], min($searchEnd, $today)], [$period['start'], min($period['end'], $today)]] as [$from, $to]) {
                if (!$from || !$to || $from > $to) {
                    continue;
                }
                $cursor = new DateTimeImmutable(Reports::period('search', $from), wp_timezone());
                while ($cursor->format('Y-m-d') <= $to) {
                    $weeks[$cursor->format('Y-m-d')] = true;
                    $cursor = $cursor->modify('+7 days');
                }
            }
        }
        ksort($weeks);
        $expected = [];
        foreach (array_keys($weeks) as $week) {
            $expected += Calendar::expected($calendar, $week, $today);
        }
        $missing = Week::missing($expected, $reports);
        $current = Reports::period('search', $today);
        $late = array_filter($missing, static fn($key) => Reports::period('search', substr($key, strpos($key, ':') + 1)) < $current, ARRAY_FILTER_USE_KEY);
        $research = static fn($key) => str_starts_with($key, 'search:');
        $total = count(array_filter($expected, $research, ARRAY_FILTER_USE_KEY));
        $unsubmitted = count(array_filter($missing, $research, ARRAY_FILTER_USE_KEY));
        return ['expected' => $expected, 'missing' => $missing, 'late' => $late,
            'total' => $total, 'received' => $total - $unsubmitted, 'unsubmitted' => $unsubmitted,
            'late_research' => count(array_filter($late, $research, ARRAY_FILTER_USE_KEY))];
    }

    public static function ratio(array $summary): string
    {
        return $summary['received'] . ($summary['received'] > 1 ? ' rapports transmis / ' : ' rapport transmis / ')
            . $summary['total'] . ($summary['total'] > 1 ? ' semaines de recherche' : ' semaine de recherche');
    }

    public static function stage(array $calendar, string $today): string
    {
        $phase = Calendar::phase($calendar, $today);
        $label = ['search' => 'En recherche', 'waiting' => 'Stage trouvé', 'daily' => 'En stage',
            'finished' => 'Stage terminé', 'upcoming' => 'Recherche à venir'][$phase['state']];
        if (!$calendar) {
            return $label . ' · première visite à venir';
        }
        if ($phase['state'] === 'waiting' && !$phase['period']['start']) {
            $label .= ' · dates à renseigner';
        }
        return $label;
    }

    public static function student(int $student, array $calendar, string $base): void
    {
        $summary = self::summary($calendar, self::reports([$student])[$student] ?? [], current_datetime()->format('Y-m-d'));
        echo '<section class="stage-card stage-progress" aria-label="Mes rendus attendus"><h2>Mes comptes rendus</h2>';
        echo '<p class="stage-ratio"><strong>' . esc_html(self::ratio($summary)) . '</strong></p>';
        echo '<p>' . $summary['unsubmitted'] . ' semaine(s) sans rapport, dont ' . $summary['late_research'] . ' en retard.</p>';
        echo '<p>La semaine en cours est incluse dès le premier jour de recherche. Le CR est à rendre le vendredi ; les semaines terminées sont signalées en retard dès le lundi.</p>';
        if ($summary['late']) {
            echo '<div class="stage-overdue" role="status"><strong>En retard : ' . count($summary['late']) . ' compte(s) rendu(s) à transmettre</strong>';
            echo '<details><summary>Voir les rapports en retard</summary><ul>';
            foreach ($summary['late'] as $key => $label) {
                [$kind, $date] = explode(':', $key, 2);
                $url = add_query_arg(['stage_kind' => $kind, 'stage_date' => $date], $base);
                echo '<li><a href="' . esc_url($url) . '">' . esc_html(Reports::label($kind, $date)) . '</a></li>';
            }
            echo '</ul></details></div>';
        } else {
            echo '<p class="stage-success">Aucun compte rendu en retard.</p>';
        }
        $pending = array_diff_key($summary['missing'], $summary['late']);
        if ($pending) {
            echo '<p><strong>Cette semaine · ' . count($pending) . ' compte(s) rendu(s) encore à transmettre.</strong></p><ul>';
            foreach ($pending as $key => $label) {
                [$kind, $date] = explode(':', $key, 2);
                echo '<li><a href="' . esc_url(add_query_arg(['stage_kind' => $kind, 'stage_date' => $date], $base)) . '">' . esc_html($label) . '</a></li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
}
