<?php
namespace Ouinpo\Suite\Modules\Internships;

use Ouinpo\Suite\Core\Capabilities;

defined('ABSPATH') || exit;

final class Student
{
    private static string $error = '';
    private static array $submitted = [];

    public static function handlePage(): void
    {
        if (!is_singular() || (!isset($_POST['stage_save']) && !isset($_POST['stage_action'])
            && !has_shortcode((string) get_post_field('post_content', get_queried_object_id()), Module::TAG))) {
            return;
        }
        nocache_headers();
        Module::styles();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        if (!$_POST && !empty($_SERVER['CONTENT_LENGTH'])) {
            self::$error = 'L’envoi dépasse la taille acceptée par le site. Ajoutez vos captures en plusieurs enregistrements.';
            return;
        }
        if (!isset($_POST['stage_save']) && !isset($_POST['stage_action'])) {
            return;
        }
        $student = get_current_user_id();
        if (!Module::isStudent($student)) {
            wp_die('Accès réservé aux élèves.', '', ['response' => 403]);
        }
        $calendar = Calendar::ensureSearch($student);
        if (is_wp_error($calendar)) {
            wp_die(esc_html($calendar->get_error_message()), '', ['response' => 503, 'back_link' => true]);
        }
        if (isset($_POST['stage_action'])) {
            $action = Module::param($_POST, 'stage_action');
            $version = Records::version($action);
            $result = match ($action) {
                'calendar' => Calendar::save($student, $version),
                'found' => Calendar::confirm($student, $version),
                'placement' => Calendar::save($student, $version, true),
                'checklist' => Checklist::save($student, $version),
                'applications' => Applications::save($student, $version),
                'contact' => Contact::request($student, $version),
                'portfolio' => Portfolio::save($student, $version),
                default => new \WP_Error('action', 'Action inconnue.'),
            };
            if (is_wp_error($result)) {
                wp_die(esc_html($result->get_error_message()), '', ['response' => 400, 'back_link' => true]);
            }
            $args = ['stage_tab' => in_array($action, ['calendar', 'found', 'placement', 'checklist'], true) ? 'reports' : $action, 'stage_updated' => 1];
            wp_safe_redirect(add_query_arg($args, get_permalink()), 303);
            exit;
        }
        [$kind, $period] = Views::selection();
        if ($kind === '' || !$period || !wp_verify_nonce(Module::param($_POST, 'stage_nonce'), 'ouinpo_stage_' . $kind . '_' . $period)) {
            self::$error = 'Le formulaire a expiré. Rouvrez le compte rendu avant de réessayer.';
            return;
        }
        $revision = filter_var(Module::param($_POST, 'stage_revision'), FILTER_VALIDATE_INT);
        $remove = $_POST['stage_remove'] ?? [];
        if ($revision === false || !is_array($remove) || array_filter($remove, static fn($id) => !is_string($id) || !ctype_digit($id))) {
            self::$error = 'Formulaire invalide. Rouvrez la période.';
            return;
        }
        self::$submitted = isset($_POST['stage_fields']) && is_array($_POST['stage_fields']) ? wp_unslash($_POST['stage_fields']) : [];
        $result = Reports::save($student, $kind, $period, $revision, self::$submitted, $_FILES['stage_images'] ?? [], $remove);
        if (is_wp_error($result)) {
            self::$error = $result->get_error_message();
            return;
        }
        wp_safe_redirect(add_query_arg(['stage_kind' => $kind, 'stage_date' => $period, 'stage_saved' => 1], get_permalink()), 303);
        exit;
    }

    public static function render(): string
    {
        if (!is_user_logged_in()) {
            return '<p><a href="' . esc_url(wp_login_url(get_permalink())) . '">Se connecter pour ouvrir son suivi de stage</a></p>';
        }
        $student = get_current_user_id();
        if (!Module::isStudent($student)) {
            if (Capabilities::can(Capabilities::VIEW_STUDENT_DATA)) {
                return '<p><a href="' . esc_url(Teacher::url()) . '">Ouvrir le suivi enseignant des stages</a></p>';
            }
            return '<p>Le suivi de stage est réservé aux élèves de la classe.</p>';
        }
        $record = Calendar::ensureSearch($student);
        if (is_wp_error($record)) {
            return '<p role="alert">' . esc_html($record->get_error_message()) . '</p>';
        }
        [$kind, $period] = Views::selection();
        $base = get_permalink();
        $today = current_datetime()->format('Y-m-d');
        $calendar = $record['data'];
        $phase = Calendar::phase($calendar, $today);
        $tab = Module::param($_GET, 'stage_tab', 'reports');
        $labels = ['search' => 'Ma recherche', 'daily' => 'Mes CRA', 'waiting' => 'Mon stage',
            'finished' => 'Mon bilan', 'upcoming' => 'Mon suivi'];
        $tabs = ['reports' => $labels[$phase['state']]];
        if ($phase['state'] === 'search' || $tab === 'applications') {
            $tabs['applications'] = 'Candidatures';
        }
        if ($phase['state'] === 'daily' || $tab === 'portfolio') {
            $tabs['portfolio'] = 'Mon bilan';
        }
        $tabs += ['calendar' => 'Calendrier', 'history' => 'Historique', 'contact' => 'Contact'];
        if (!isset($tabs[$tab])) {
            $tab = 'reports';
        }
        $historical = $tab === 'reports' && ($kind !== $phase['state']
            || $period !== Reports::period($kind, $today)) && (isset($_GET['stage_kind']) || isset($_GET['stage_date']));
        $activeTab = $historical ? 'history' : $tab;
        ob_start();
        echo '<nav class="stage-nav" aria-label="Suivi de stage">';
        foreach ($tabs as $key => $title) {
            echo '<a ' . ($activeTab === $key ? 'aria-current="page" ' : '') . 'href="' . esc_url(add_query_arg('stage_tab', $key, $base)) . '">' . esc_html($title) . '</a>';
        }
        echo '</nav>';
        Progress::student($student, $calendar, $base);
        if (Module::param($_GET, 'stage_updated') === '1') {
            echo '<p role="status">Modification enregistrée.</p>';
        }
        $nav = (string) ob_get_clean();
        if ($tab !== 'reports' && isset($tabs[$tab])) {
            ob_start();
            echo '<div class="ouinpo-stages">' . $nav;
            switch ($tab) {
                case 'calendar': Calendar::render($student); break;
                case 'applications': Applications::render($student); break;
                case 'contact': Contact::render($student); break;
                case 'portfolio': Portfolio::render($student, $base); break;
                case 'history':
                    Week::studentInbox($student, $base);
                    echo '<h2>Mes anciens comptes rendus</h2>';
                    foreach (array_keys(Reports::KINDS) as $type) {
                        Views::history($base, $student, $type, $today, true);
                        Views::filters($base, $type, $today);
                    }
                    echo '<p><a href="' . esc_url(add_query_arg('stage_tab', 'applications', $base)) . '">Retrouver le carnet de candidatures</a></p>';
                    echo '<p><a href="' . esc_url(add_query_arg('stage_tab', 'portfolio', $base)) . '">Retrouver mon bilan de stage</a></p>';
                    break;
            }
            echo '</div>';
            return (string) ob_get_clean();
        }
        if (!$period || $period > current_datetime()->format('Y-m-d')) {
            return '<p>Période invalide. <a href="' . esc_url($base) . '">Revenir au suivi</a></p>';
        }
        if ($kind === '') {
            ob_start();
            echo '<div class="ouinpo-stages">' . $nav;
            $selectedPhase = Calendar::phase($calendar, $period);
            Views::phasePanel($selectedPhase, $base);
            Week::studentInbox($student, $base);
            if ($selectedPhase['state'] === 'finished') {
                Portfolio::render($student, $base);
            }
            echo '</div>';
            return (string) ob_get_clean();
        }
        $report = Reports::find($student, $kind, $period);
        $week = Reports::period('search', $period);
        $applications = $kind === 'search' ? Applications::summary($student, $week) : [];
        $formUrl = add_query_arg(['stage_kind' => $kind, 'stage_date' => $period], $base);
        $details = self::$submitted ?: json_decode($report['details'] ?? '{}', true);
        $lastApplications = json_decode($report['details'] ?? '{}', true)['applications'] ?? [];
        $revision = self::$submitted ? Module::param($_POST, 'stage_revision') : (int) ($report['revision'] ?? 0);
        ob_start();
        ?>
        <div class="ouinpo-stages">
            <?php echo $nav; ?>
            <?php if ($historical): ?>
                <p><a href="<?php echo esc_url($base); ?>">← Revenir à mon suivi actuel</a></p>
            <?php else: ?>
                <?php Views::phasePanel($phase, $base); ?>
            <?php endif; ?>
            <?php Week::studentInbox($student, $base); ?>
            <?php Views::filters($base, $kind, $period); ?>
            <h2><?php echo esc_html(Reports::label($kind, $period)); ?></h2>
            <?php Week::studentFeedback($student, $week); ?>
            <?php if ($lastApplications && $lastApplications !== $applications): ?>
                <details class="stage-card"><summary>Démarches jointes au dernier envoi</summary><ul>
                    <?php foreach ($lastApplications as $line): ?><li><?php echo esc_html($line); ?></li><?php endforeach; ?>
                </ul></details>
            <?php endif; ?>
            <p><?php echo $kind === 'search' ? 'Compte rendu de recherche de stage' : 'Compte rendu d’activité en entreprise'; ?>
                · <?php echo $report ? 'Transmis le ' . esc_html(mysql2date('d/m/Y à H:i', $report['updated_at'])) : 'À renseigner'; ?></p>
            <?php if (self::$error !== ''): ?>
                <p class="stage-error" role="alert"><?php echo esc_html(self::$error); ?> <a href="<?php echo esc_url($formUrl); ?>">Recharger la période</a></p>
            <?php elseif ($report && Module::param($_GET, 'stage_saved') === '1'): ?>
                <p class="stage-success" role="status">Votre compte rendu a été transmis.</p>
            <?php endif; ?>
            <form class="stage-entry" method="post" enctype="multipart/form-data" action="<?php echo esc_url($formUrl); ?>">
                <?php wp_nonce_field('ouinpo_stage_' . $kind . '_' . $period, 'stage_nonce', false); ?>
                <input type="hidden" name="stage_save" value="1">
                <input type="hidden" name="stage_revision" value="<?php echo esc_attr($revision); ?>">
                <?php if ($applications): ?>
                    <div><strong>Démarches du carnet jointes à la transmission</strong><ul>
                        <?php foreach ($applications as $line): ?><li><?php echo esc_html($line); ?></li><?php endforeach; ?>
                    </ul></div>
                <?php endif; ?>
                <?php foreach (Reports::FIELDS[$kind] as $key => $label):
                    $required = in_array($key, ['activities', 'technologies'], true) || ($key === 'actions' && !$applications); ?>
                    <label><?php echo esc_html($label . ($required ? ' (obligatoire)' : '')); ?>
                        <textarea name="stage_fields[<?php echo esc_attr($key); ?>]" rows="3" maxlength="4000" <?php echo $required ? 'required' : ''; ?>><?php echo esc_textarea(is_string($details[$key] ?? null) ? $details[$key] : ''); ?></textarea>
                    </label>
                <?php endforeach; ?>
                <?php if ($kind === 'daily'): ?>
                    <fieldset>
                        <legend>Captures d’écran</legend>
                        <?php if ($report) { Views::gallery((int) $report['id'], true); } ?>
                        <label>Ajouter des captures (PNG, JPEG ou WebP)
                            <input type="file" name="stage_images[]" multiple accept="image/png,image/jpeg,image/webp">
                        </label>
                        <p>Quatre captures maximum par journée, de 2 Mio chacune. Masquez les données confidentielles de l’entreprise.</p>
                    </fieldset>
                <?php endif; ?>
                <button type="submit" class="button button-primary"><?php echo $report ? 'Mettre à jour le compte rendu' : 'Transmettre le compte rendu'; ?></button>
            </form>
            <?php if ($report && $kind === 'daily') { Portfolio::editor($student, $report); } ?>
            <?php Views::history($base, $student, $kind, $period); ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
