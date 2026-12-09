<?php
namespace Ouinpo\Suite\Modules\Internships;

use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\StudentName;

defined('ABSPATH') || exit;

final class Teacher
{
    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => Module::MENU] + $args + [
            'stage_status' => Module::param($_GET, 'stage_status'),
            'stage_phase' => Module::param($_GET, 'stage_phase')], admin_url('admin.php'));
    }

    private static function week(): ?string
    {
        $default = current_datetime()->modify('monday this week')->modify('-7 days')->format('Y-m-d');
        $week = Reports::period('search', Module::param($_GET, 'stage_date', $default));
        return $week && $week <= current_datetime()->format('Y-m-d') ? $week : null;
    }

    public static function handlePost(): void
    {
        if (Module::param($_GET, 'page') !== Module::MENU || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['stage_action'])) {
            return;
        }
        $week = self::week();
        $student = absint(Module::param($_GET, 'stage_student'));
        if (!$week || !Capabilities::can(Capabilities::VIEW_STUDENT_DATA)) {
            wp_die('Accès refusé.', '', ['response' => 403]);
        }
        $action = Module::param($_POST, 'stage_action');
        if ($action === 'reminders') {
            Reminders::configure();
        } else {
            if (!$student || !Module::canView($student) || !Capabilities::can(Capabilities::MANAGE_SUBMISSIONS)) {
                wp_die('Accès refusé.', '', ['response' => 403]);
            }
            $result = match ($action) {
                'review' => Week::save($student, $week, Records::version('review', $student . '_' . $week)),
                'close_contact' => Contact::close($student, Records::version('close_contact', (string) $student)),
                default => new \WP_Error('action', 'Action inconnue.'),
            };
            if (is_wp_error($result)) {
                wp_die(esc_html($result->get_error_message()), '', ['back_link' => true, 'response' => 409]);
            }
        }
        wp_safe_redirect(self::url(['stage_date' => $week, 'stage_student' => $student,
            'stage_group' => absint(Module::param($_GET, 'stage_group')), 'stage_saved' => 1]), 303);
        exit;
    }

    public static function render(): void
    {
        if (!Capabilities::can(Capabilities::VIEW_STUDENT_DATA)) {
            wp_die('Accès refusé.', '', ['response' => 403]);
        }
        $week = self::week();
        $group = absint(Module::param($_GET, 'stage_group'));
        $student = absint(Module::param($_GET, 'stage_student'));
        echo '<div class="wrap ouinpo-stages"><h1>Suivi hebdomadaire des stages</h1>';
        if (!$week) {
            echo '<p>Semaine invalide. <a href="' . esc_url(self::url()) . '">Revenir au suivi</a></p></div>';
            return;
        }
        if (Module::param($_GET, 'stage_saved') === '1') {
            echo '<p role="status" class="notice notice-success">Modification enregistrée.</p>';
        }
        if ($student) {
            if (!Module::canView($student)) {
                wp_die('Dossier inaccessible.', '', ['response' => 403]);
            }
            echo '<p><a href="' . esc_url(self::url(['stage_date' => $week, 'stage_group' => $group])) . '">← Retour à la classe</a></p>';
            echo '<h2>' . esc_html(StudentName::format(get_userdata($student))) . '</h2>';
            self::filters($week, $group, [], $student);
            self::detail($student, $week);
            self::history($student, $group);
        } else {
            self::roster($week, $group);
            Reminders::settings();
        }
        echo '</div>';
    }

    private static function filters(string $week, int $group, array $groups, int $student = 0): void
    {
        ?>
        <form class="stage-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(Module::MENU); ?>">
            <?php if ($student): ?>
                <input type="hidden" name="stage_student" value="<?php echo $student; ?>">
                <input type="hidden" name="stage_group" value="<?php echo $group; ?>">
            <?php elseif ($groups): ?>
                <label>Classe<select name="stage_group"><option value="0">Toutes les classes</option>
                    <?php foreach ($groups as $row): ?>
                        <option value="<?php echo (int) $row['id']; ?>" <?php selected($group, $row['id']); ?>><?php echo esc_html($row['label']); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endif; ?>
            <label>Semaine contenant le<input type="date" name="stage_date" required value="<?php echo esc_attr($week); ?>" max="<?php echo esc_attr(current_datetime()->format('Y-m-d')); ?>"></label>
            <?php if (!$student): ?>
                <label>Rendus<select name="stage_status">
                    <?php foreach (['' => 'Tous les élèves', 'missing' => 'CR manquant · semaine affichée', 'search_missing' => 'CR de recherche manquant · semaine affichée', 'late' => 'En retard · toutes les semaines'] as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected(Module::param($_GET, 'stage_status'), $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Étape actuelle<select name="stage_phase">
                    <?php foreach (['' => 'Toutes les étapes', 'search' => 'En recherche', 'waiting' => 'Stage trouvé', 'daily' => 'En stage', 'finished' => 'Stage terminé', 'upcoming' => 'Recherche à venir'] as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected(Module::param($_GET, 'stage_phase'), $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php else: ?>
                <input type="hidden" name="stage_status" value="<?php echo esc_attr(Module::param($_GET, 'stage_status')); ?>">
                <input type="hidden" name="stage_phase" value="<?php echo esc_attr(Module::param($_GET, 'stage_phase')); ?>">
            <?php endif; ?>
            <button class="button">Afficher</button>
            <a href="<?php echo esc_url(self::url(['stage_group' => $group, 'stage_student' => $student, 'stage_date' => current_datetime()->format('Y-m-d')])); ?>">Cette semaine</a>
        </form>
        <h2><?php echo esc_html(Reports::label('search', $week)); ?></h2>
        <?php
    }

    private static function roster(string $week, int $group): void
    {
        global $wpdb;
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ouin_exo_groups ORDER BY label", ARRAY_A) ?: [];
        $groups = array_filter($groups, static fn($row) => ($row['status'] ?? '') !== 'archived');
        self::filters($week, $group, $groups);
        $userArgs = ['capability' => Capabilities::SUBMIT_WORK];
        if ($group) {
            $known = in_array($group, array_map('intval', array_column($groups, 'id')), true);
            $members = $known ? $wpdb->get_col($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->prefix}ouin_exo_group_members WHERE group_id=%d AND role='student'", $group
            )) : [];
            $userArgs['include'] = $members ?: [0];
        }
        $students = array_filter(StudentName::getUsers($userArgs), static fn($user) => Module::isStudent((int) $user->ID));
        if (!$students) {
            echo '<p>Aucun élève pour cette sélection.</p>';
            return;
        }
        $byStudent = [];
        foreach (Week::reports($week) as $row) {
            $byStudent[$row['student_id']][] = $row;
        }
        $ids = array_map('intval', array_column($students, 'ID'));
        $slots = $wpdb->get_results($wpdb->prepare("SELECT student_id,slot,payload FROM {$wpdb->prefix}OUINPO_STAGE_RECORDS
            WHERE student_id IN (" . implode(',', $ids) . ") AND slot IN ('calendar','contact',%s)", 'review:' . $week), ARRAY_A) ?: [];
        $records = [];
        foreach ($slots as $slot) {
            $records[$slot['student_id']][$slot['slot']] = json_decode($slot['payload'], true);
        }
        $allReports = Progress::reports($ids);
        $today = current_datetime()->format('Y-m-d');
        $statusFilter = Module::param($_GET, 'stage_status');
        $phaseFilter = Module::param($_GET, 'stage_phase');
        echo '<p>L’étape et le bilan de recherche sont à jour aujourd’hui. Les rendus de la semaine correspondent à la période sélectionnée. Le filtre « En retard » inclut toutes les semaines terminées.</p>';
        echo '<div class="stage-table"><table class="widefat striped"><thead><tr><th>Élève</th><th>Étape actuelle et dossier</th><th>Bilan de recherche</th><th>Rendus de la semaine</th><th>Relecture</th><th>Contact</th></tr></thead><tbody>';
        $names = [];
        $shown = 0;
        foreach ($students as $user) {
            $id = (int) $user->ID;
            $names[$id] = StudentName::format($user);
            $rows = $byStudent[$id] ?? [];
            $calendar = $records[$id]['calendar'] ?? [];
            $phase = Calendar::phase($calendar, $today);
            $summary = Progress::summary($calendar, $allReports[$id] ?? [], $today);
            $missing = Week::missing(Calendar::expected($calendar, $week, $today), $rows);
            if (($phaseFilter && $phaseFilter !== $phase['state'])
                || ($statusFilter === 'missing' && !$missing)
                || ($statusFilter === 'search_missing' && !isset($missing['search:' . $week]))
                || ($statusFilter === 'late' && !$summary['late'])) {
                continue;
            }
            $shown++;
            $url = self::url(['stage_student' => $id, 'stage_date' => $week, 'stage_group' => $group]);
            echo '<tr><th scope="row"><a href="' . esc_url($url) . '">' . esc_html($names[$id]) . '</a></th><td><strong>' . esc_html(Progress::stage($calendar, $today)) . '</strong>';
            if (Checklist::available($phase['period'])) {
                echo '<p>' . esc_html(Checklist::summary($phase['period'])) . '</p>';
            }
            echo '</td><td><strong>' . esc_html(Progress::ratio($summary)) . '</strong><p>' . $summary['unsubmitted'] . ' semaine(s) sans rapport</p>';
            echo '<p class="' . ($summary['late_research'] ? 'stage-overdue' : '') . '">' . $summary['late_research'] . ' semaine(s) de recherche en retard</p></td><td>' . count($rows) . ' reçu(s) · ';
            echo esc_html(self::expectation($calendar, $week, $rows));
            if ($summary['late']) {
                echo '<p class="stage-overdue">' . count($summary['late']) . ' CR en retard au total</p>';
            }
            echo '</td><td>' . esc_html(Week::status($records[$id]['review:' . $week] ?? [], $rows)) . '</td>';
            $open = ($records[$id]['contact']['status'] ?? '') === 'open';
            echo '<td>' . ($open ? '<a href="' . esc_url($url . '#stage-contact') . '">Contact demandé</a>' : '—') . '</td></tr>';
        }
        if (!$shown) {
            echo '<tr><td colspan="6">Aucun élève ne correspond aux filtres.</td></tr>';
        }
        echo '</tbody></table></div><p>' . $shown . ' élève(s) affiché(s) sur ' . count($students) . '.</p>';
        $changed = array_filter(Week::changed($ids), static fn($r) => substr($r['slot'], 7) !== $week);
        if ($changed) {
            echo '<h3>Autres semaines à relire</h3><ul>';
            foreach ($changed as $row) {
                $monday = substr($row['slot'], 7);
                $url = self::url(['stage_student' => $row['student_id'], 'stage_date' => $monday, 'stage_group' => $group]);
                echo '<li><a href="' . esc_url($url) . '">' . esc_html($names[$row['student_id']] . ' · ' . Reports::label('search', $monday)) . '</a></li>';
            }
            echo '</ul>';
        }
    }

    private static function expectation(array $calendar, string $week, array $rows): string
    {
        if (!$calendar) {
            return 'En recherche · première visite à venir';
        }
        $expected = Calendar::expected($calendar, $week, current_datetime()->format('Y-m-d'));
        $missing = Week::missing($expected, $rows);
        if (!$expected) {
            return 'Aucun CR attendu';
        }
        return $missing ? 'À recevoir · ' . implode(', ', $missing) : 'Tous les CR attendus sont reçus';
    }

    private static function history(int $student, int $group): void
    {
        global $wpdb;
        $weeks = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT DATE_SUB(period_start, INTERVAL WEEKDAY(period_start) DAY) AS monday
            FROM {$wpdb->prefix}OUINPO_STAGE_REPORTS WHERE student_id=%d ORDER BY monday DESC", $student));
        if (!$weeks) {
            return;
        }
        echo '<details class="stage-card"><summary>Historique des semaines transmises</summary><ul>';
        foreach ($weeks as $monday) {
            $url = self::url(['stage_student' => $student, 'stage_group' => $group, 'stage_date' => $monday]);
            echo '<li><a href="' . esc_url($url) . '">' . esc_html(Reports::label('search', $monday)) . '</a></li>';
        }
        echo '</ul></details>';
    }

    private static function detail(int $student, string $week): void
    {
        $rows = Week::reports($week, $student);
        $calendar = Records::get($student, 'calendar')['data'];
        echo '<h3>' . esc_html(Progress::stage($calendar, current_datetime()->format('Y-m-d'))) . '</h3>';
        $summary = Progress::summary($calendar, Progress::reports([$student])[$student] ?? [], current_datetime()->format('Y-m-d'));
        echo '<p><strong>' . esc_html(Progress::ratio($summary)) . '</strong> · ' . $summary['late_research'] . ' semaine(s) de recherche en retard.</p>';
        if ($summary['late']) {
            echo '<details class="stage-card"><summary>En retard · ' . count($summary['late']) . ' compte(s) rendu(s)</summary><ul>';
            foreach ($summary['late'] as $key => $label) {
                [$kind, $date] = explode(':', $key, 2);
                echo '<li><a href="' . esc_url(self::url(['stage_student' => $student, 'stage_date' => $date])) . '">' . esc_html(Reports::label($kind, $date)) . '</a></li>';
            }
            echo '</ul></details>';
        }
        echo '<p>' . esc_html(self::expectation($calendar, $week, $rows)) . '</p>';
        Calendar::teacherSummary($calendar);
        foreach (array_keys($calendar) as $periodId) {
            Checklist::render($student, (string) $periodId, false);
        }
        $canReview = Capabilities::can(Capabilities::MANAGE_SUBMISSIONS);
        echo '<div id="stage-contact">';
        Contact::render($student, true, $canReview);
        echo '</div>';
        $review = Records::get($student, 'review:' . $week);
        $data = $review['data'];
        if ($canReview) {
            echo '<form method="post" class="stage-entry">';
            Records::form('review', $review['revision'], $student . '_' . $week);
            echo '<input type="hidden" name="report_stamp" value="' . Week::stamp($rows) . '">';
        }
        foreach ($rows as $row) {
            $details = json_decode($row['details'], true);
            echo '<article class="stage-card"><h3>' . esc_html($row['kind'] === 'daily' ? Reports::label('daily', $row['period_start']) : 'CR de recherche de la semaine') . '</h3>';
            foreach (Reports::FIELDS[$row['kind']] as $key => $label) {
                if (($details[$key] ?? '') !== '') {
                    echo '<p class="stage-lines"><strong>' . esc_html($label) . '</strong><br>' . esc_html($details[$key]) . '</p>';
                }
            }
            foreach ($details['applications'] ?? [] as $line) {
                echo '<p>' . esc_html($line) . '</p>';
            }
            if ($row['kind'] === 'daily') {
                Views::gallery((int) $row['id'], false);
            }
            $note = $data['notes'][$row['id']] ?? '';
            if ($canReview) {
                echo '<label>Remarque sur ce CR (facultatif)<textarea name="report_notes[' . (int) $row['id'] . ']" maxlength="4000">' . esc_textarea($note) . '</textarea></label>';
            } elseif ($note) {
                echo '<p>' . esc_html($note) . '</p>';
            }
            echo '</article>';
        }
        echo '<h3>Retour sur la semaine</h3><p>' . esc_html(Week::status($data, $rows)) . '</p>';
        if ($canReview) {
            echo '<label>Statut<select name="review_status">';
            foreach (Week::STATES as $value => $label) {
                echo '<option value="' . $value . '" ' . selected($data['status'] ?? ($rows ? 'read' : 'complete'), $value, false) . '>' . $label . '</option>';
            }
            echo '</select></label><label>Retour à l’élève<textarea name="review_note" maxlength="4000">' . esc_textarea($data['note'] ?? '') . '</textarea></label>';
            echo '<button class="button button-primary">Enregistrer la revue de la semaine</button></form>';
        } else {
            echo '<p>' . esc_html($data['note'] ?? '') . '</p>';
        }
    }
}
