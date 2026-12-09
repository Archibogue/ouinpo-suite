<?php
namespace Ouinpo\Suite\Modules\Internships;

use WP_Error;

defined('ABSPATH') || exit;

final class Contact
{
    public static function request(int $student, int $version): bool|WP_Error
    {
        $record = Records::get($student, 'contact')['data'];
        if (($record['status'] ?? '') === 'open') {
            return new WP_Error('open', 'Votre demande est déjà ouverte.');
        }
        return Records::put($student, 'contact', $version, ['status' => 'open', 'date' => current_time('mysql'),
            'message' => sanitize_textarea_field(Module::param($_POST, 'contact_note'))]);
    }

    public static function close(int $student, int $version): bool|WP_Error
    {
        $data = Records::get($student, 'contact')['data'];
        if (($data['status'] ?? '') !== 'open') {
            return new WP_Error('closed', 'Cette demande est déjà traitée.');
        }
        $data['status'] = 'closed';
        $data['closed'] = current_time('mysql');
        return Records::put($student, 'contact', $version, $data);
    }

    public static function render(int $student, bool $teacher = false, bool $canClose = false): void
    {
        $record = Records::get($student, 'contact');
        $data = $record['data'];
        if ($teacher && ($data['status'] ?? '') !== 'open') {
            return;
        }
        echo '<section class="stage-card"><h3>Demande de contact</h3>';
        if ($data) {
            echo '<p>' . esc_html(($data['status'] === 'open' ? 'En attente depuis le ' : 'Prise de contact indiquée le ') .
                mysql2date('d/m/Y à H:i', $data['closed'] ?? $data['date'])) . '</p>';
            echo '<p class="stage-lines">' . esc_html($data['message']) . '</p>';
        }
        if (($teacher && $canClose) || (!$teacher && ($data['status'] ?? '') !== 'open')) {
            echo '<form method="post" class="stage-entry">';
            Records::form($teacher ? 'close_contact' : 'contact', $record['revision'], $teacher ? (string) $student : '');
            if (!$teacher) {
                echo '<label>Motif (facultatif)<textarea name="contact_note" maxlength="2000"></textarea></label>';
            }
            echo '<button>' . ($teacher ? 'J’ai pris contact' : 'J’aimerais être recontacté') . '</button></form>';
        }
        echo '</section>';
    }
}
