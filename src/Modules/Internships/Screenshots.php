<?php
namespace Ouinpo\Suite\Modules\Internships;

use Ouinpo\Suite\Core\Storage\PrivateUploadValidator;
use WP_Error;

defined('ABSPATH') || exit;

final class Screenshots
{
    public const MAX_COUNT = 4;
    public const MAX_BYTES = 2 * MB_IN_BYTES;
    private const MIMES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public static function validate(array $upload): array|WP_Error
    {
        if (!$upload) {
            return [];
        }
        $invalid = new WP_Error('image', 'Choisissez une capture PNG, JPEG ou WebP valide, de 2 Mio maximum.');
        foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
            if (!is_array($upload[$key] ?? null)) {
                return $invalid;
            }
        }
        $files = [];
        foreach ($upload['error'] as $index => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = $upload['name'][$index] ?? null;
            $tmp = $upload['tmp_name'][$index] ?? null;
            if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmp) || !is_uploaded_file($tmp)) {
                return $invalid;
            }
            if (count($files) >= self::MAX_COUNT) {
                return new WP_Error('count', 'Sélectionnez au maximum quatre captures.');
            }
            $file = ['name' => $name, 'tmp_name' => $tmp, 'size' => filesize($tmp)];
            $filename = PrivateUploadValidator::validateUploadedFile($file, [
                'allowed_mimes' => self::MIMES,
                'max_size' => self::MAX_BYTES,
                'reject_raw_dotfiles' => true,
            ]);
            if (is_wp_error($filename) || strlen($filename) > 250) {
                return $invalid;
            }
            $mime = wp_get_image_mime($tmp);
            if (!$mime || $mime !== self::MIMES[strtolower(pathinfo($filename, PATHINFO_EXTENSION))]) {
                return $invalid;
            }
            $files[] = ['filename' => $filename, 'tmp_name' => $tmp, 'mime' => $mime];
        }
        return $files;
    }

    public static function url(int $id): string
    {
        return add_query_arg(['action' => 'ouinpo_stage_image', 'image' => $id], admin_url('admin-post.php'));
    }

    public static function serve(): void
    {
        global $wpdb;
        $id = filter_input(INPUT_GET, 'image', FILTER_VALIDATE_INT);
        $images = $wpdb->prefix . 'OUINPO_STAGE_IMAGES';
        $reports = $wpdb->prefix . 'OUINPO_STAGE_REPORTS';
        $owner = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT r.student_id FROM {$images} i JOIN {$reports} r ON r.id = i.report_id WHERE i.id = %d", $id
        ));
        if (!$owner || !Module::canView($owner)) {
            wp_die('Capture inaccessible.', '', ['response' => 403]);
        }
        $file = $wpdb->get_row($wpdb->prepare("SELECT mime, content FROM {$images} WHERE id = %d", $id), ARRAY_A);
        if (!$file || !in_array($file['mime'], self::MIMES, true)) {
            wp_die('Capture introuvable.', '', ['response' => 404]);
        }
        nocache_headers();
        header('Content-Type: ' . $file['mime']);
        header('Content-Disposition: inline');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($file['content']));
        echo $file['content'];
        exit;
    }
}
