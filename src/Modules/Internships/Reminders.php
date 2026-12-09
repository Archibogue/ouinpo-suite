<?php
namespace Ouinpo\Suite\Modules\Internships;

use DateTimeImmutable;
use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\ModuleSettings;

defined('ABSPATH') || exit;

final class Reminders
{
    private const HOOK = 'ouinpo_stages_check_week';
    private const OPTION = 'ouinpo_stages_email_reminders';

    public static function boot(): void
    {
        add_action(self::HOOK, [self::class, 'run']);
        add_action('update_option_' . ModuleSettings::OPTION_KEY, static function ($old, $new): void {
            if (!in_array('internships', (array) $new, true)) {
                self::stop();
            }
        }, 10, 2);
        // Hourly checks keep 08:00 in the site's timezone across daylight-saving changes.
        if (self::enabled()) {
            if (wp_get_schedule(self::HOOK) !== 'hourly') {
                self::stop();
                wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
            }
        } else {
            self::stop();
        }
    }

    private static function enabled(): bool
    {
        // Existing explicit opt-outs are preserved; a new installation starts with both reminders enabled.
        return (bool) get_option(self::OPTION, '1');
    }

    public static function stop(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function configure(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            wp_die('Accès refusé.', '', ['response' => 403]);
        }
        check_admin_referer('ouinpo_stage_reminders');
        update_option(self::OPTION, isset($_POST['enabled']) ? '1' : '', false);
        if (!self::enabled()) {
            self::stop();
        }
    }

    public static function settings(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            return;
        }
        echo '<details class="stage-card"><summary>Rappels aux élèves</summary><form method="post">';
        wp_nonce_field('ouinpo_stage_reminders');
        echo '<input type="hidden" name="stage_action" value="reminders"><label><input type="checkbox" name="enabled" value="1" ' .
            checked(self::enabled(), true, false) . '> Envoyer les rappels du vendredi et du lundi</label>';
        echo '<p>Vendredi à partir de 8 h : rappel des comptes rendus encore à rendre cette semaine. Lundi à partir de 8 h : relance si un compte rendu manque pour la semaine précédente. Un seul courriel par élève et par rappel, en tenant compte des dates et absences.</p>';
        echo '<p>Heure du site : ' . esc_html(wp_timezone_string()) . '. Les envois dépendent des tâches planifiées et de la messagerie de WordPress. Sans visite du site ni tâche serveur, ils peuvent être retardés.</p><button class="button">Enregistrer les rappels</button></form></details>';
    }

    /** Select the due week using the local calendar, without sending on other days. */
    public static function window(DateTimeImmutable $now): ?array
    {
        $now = $now->setTimezone(wp_timezone());
        $day = (int) $now->format('N');
        if (!in_array($day, [1, 5], true) || (int) $now->format('G') < 8) {
            return null;
        }
        $week = $now->modify('monday this week');
        if ($day === 1) {
            $week = $week->modify('-7 days');
        }
        return ['type' => $day === 5 ? 'friday' : 'monday', 'week' => $week->format('Y-m-d'),
            'through' => $day === 5 ? $now->format('Y-m-d') : $week->modify('+6 days')->format('Y-m-d')];
    }

    public static function run(?DateTimeImmutable $now = null): void
    {
        if (!ModuleSettings::isEnabled('internships') || !self::enabled()) {
            return;
        }
        $window = self::window($now ?? current_datetime());
        if (!$window) {
            return;
        }
        global $wpdb;
        $week = $window['week'];
        $slot = 'reminder:' . $window['type'] . ':' . $week;
        $pages = get_posts(['post_type' => 'page', 'post_status' => 'publish', 's' => '[' . Module::TAG, 'posts_per_page' => 20]);
        $link = home_url('/');
        foreach ($pages as $page) {
            if (has_shortcode($page->post_content, Module::TAG)) {
                $link = get_permalink($page);
                break;
            }
        }
        $calendars = $wpdb->get_col("SELECT student_id FROM {$wpdb->prefix}OUINPO_STAGE_RECORDS WHERE slot='calendar'") ?: [];
        foreach ($calendars as $id) {
            $id = (int) $id;
            if (!Module::isStudent($id)) {
                continue;
            }
            $sent = Records::get($id, $slot);
            if ($sent['data'] && empty($sent['data']['failed'])) {
                continue;
            }
            // Do not repeat a Monday reminder already delivered by the previous version.
            $legacy = Records::get($id, 'reminder')['data'];
            if ($window['type'] === 'monday' && ($legacy['week'] ?? '') === $week && empty($legacy['failed'])) {
                continue;
            }
            $expected = Calendar::expected(Records::get($id, 'calendar')['data'], $week, $window['through']);
            $missing = Week::missing($expected, Week::reports($week, $id));
            $user = get_userdata($id);
            if (!$missing || !$user || !is_email($user->user_email)) {
                continue;
            }
            // Claim before delivery so concurrent cron requests cannot send the same reminder.
            if (Records::put($id, $slot, $sent['revision'], ['week' => $week]) !== true) {
                continue;
            }
            $friday = $window['type'] === 'friday';
            $message = Reports::label('search', $week) . "\n\n" . ($friday
                ? 'Pensez à transmettre vos comptes rendus de la semaine ce vendredi.'
                : 'Vous êtes en retard : les comptes rendus suivants manquent pour la semaine passée.') . "\n\n";
            $message .= implode("\n", array_values($missing)) . "\n\nOuvrez votre suivi pour les transmettre :\n" . $link;
            if (!wp_mail($user->user_email, $friday ? 'Suivi de stage · Rappel du vendredi' : 'Suivi de stage · Rapports en retard', $message)) {
                Records::put($id, $slot, $sent['revision'] + 1, ['week' => $week, 'failed' => true]);
            }
        }
    }
}
