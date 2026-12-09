<?php
namespace Ouinpo\Suite\Modules\SqlLab;

defined('ABSPATH') || exit;

/** Read-only export. No user supplied value is ever used as a filesystem path. */
final class ClassExport
{
    const MAX_BYTES = 134217728; // Uncompressed, including history and CSV.
    const MAX_FILES = 10000;

    public static function form(): void
    {
        if (!Lab::teacher()) return;
        global $wpdb;
        $sessions = $wpdb->get_results('SELECT id,title FROM '.Lab::table()." WHERE kind='space' ORDER BY id DESC", ARRAY_A);
        echo '<h2>Export collectif complet</h2><p>Bases SQLite, scripts SQL et historique conservé ; bilan de tous les inscrits. Maximum 128 Mio et 10 000 fichiers. Dernières sauvegardes serveur uniquement.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ouinpo_sql_class_export');
        echo '<input type="hidden" name="action" value="ouinpo_sql_class_export"><label>Séance <select required name="session"><option value="">Choisir une séance</option>';
        foreach ($sessions ?: [] as $s) echo '<option value="'.(int)$s['id'].'">'.esc_html($s['title'].' (#'.$s['id'].')').'</option>';
        echo '</select></label> <label>Groupe <select name="group"><option value="0">Tous les inscrits</option>';
        foreach (Audience::catalog()['groups'] as $g) echo '<option value="'.esc_attr((string)$g['id']).'">'.esc_html($g['label']).'</option>';
        echo '</select></label> <button class="button button-primary">Télécharger le ZIP complet</button></form>';
    }

    public static function authorize($nonce): bool
    {
        return is_user_logged_in() && Lab::teacher() && is_string($nonce) && (bool)wp_verify_nonce($nonce, 'ouinpo_sql_class_export');
    }

    private static function number($value): int
    {
        if (!is_scalar($value) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string)$value) || (float)$value > PHP_INT_MAX) throw new \RuntimeException('Identifiant de séance ou de groupe invalide.');
        return (int)$value;
    }

    public static function csvCell($value): string
    {
        $value = (string)$value;
        return preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) ? "'".$value : $value;
    }

    /** Returns an automatically deleted, open temporary handle, or WP_Error. */
    public static function build($sessionId, $groupId = 0)
    {
        if (!Lab::teacher()) return Lab::error('Accès enseignant requis.', 403);
        if (!class_exists('ZipArchive')) return Lab::error('Export indisponible : activer l’extension PHP ZipArchive.', 503);
        global $wpdb;
        $handle = null; $zip = null; $transaction = false; $staging = []; $archivePath = null;
        try {
            $sessionId = self::number($sessionId);
            if(!is_int($groupId)&&!is_string($groupId))throw new \RuntimeException('Identifiant de groupe invalide.');
            if(!str_starts_with((string)$groupId,'subgroup:'))$groupId=self::number($groupId);
            $catalog = Audience::catalog()['groups']; $groups = array_column($catalog, null, 'id');
            if ($groupId && !isset($groups[$groupId])) throw new \RuntimeException('Groupe inconnu ou indisponible.');
            if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false || $wpdb->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY') === false) throw new \RuntimeException('Impossible de lire un instantané cohérent des sauvegardes.');
            $transaction = true;
            $session = Lab::row($sessionId);
            if (!$session || $session['kind'] !== 'space') throw new \RuntimeException('Séance introuvable.');
            $members = array_map('intval', json_decode($session['members'], true) ?: []);
            $workRows = $wpdb->get_results($wpdb->prepare('SELECT id,owner FROM '.Lab::table()." WHERE kind='work' AND parent=%d ORDER BY id", $sessionId), ARRAY_A);
            if ($wpdb->last_error) throw new \RuntimeException('Lecture des travaux impossible.');
            // Preserve work of former recipients as well as current non-submitters.
            $members = array_values(array_unique(array_merge($members, array_map('intval', array_column($workRows, 'owner')))));
            if ($groupId) $members = array_values(array_intersect($members, $groups[$groupId]['students']));
            if (!$members) throw new \RuntimeException('Aucun élève pour cette séance et ce groupe.');
            if (count($members) > 1000) throw new \RuntimeException('Export limité à 1 000 élèves. Filtrez par groupe.');
            $handle = tmpfile();
            if (!$handle) throw new \RuntimeException('Impossible de créer l’archive temporaire privée.');
            $path = stream_get_meta_data($handle)['uri'];
            // Refuse a misconfigured temporary directory inside the web tree.
            foreach ([ABSPATH, WP_CONTENT_DIR] as $webRoot) {
                $root = str_replace('\\', '/', realpath($webRoot) ?: $webRoot);
                if (stripos(str_replace('\\', '/', $path), rtrim($root, '/').'/') === 0) throw new \RuntimeException('Le répertoire temporaire PHP doit être hors du répertoire web.');
            }
            // libzip replaces its target at close; an open tmpfile is locked on Windows.
            $archivePath = tempnam(dirname($path), 'osql-');
            if ($archivePath === false) throw new \RuntimeException('Création du fichier ZIP impossible.');
            $cleanupPath = $archivePath;
            register_shutdown_function(static function() use ($cleanupPath) { if (is_file($cleanupPath)) @unlink($cleanupPath); });
            $zip = new \ZipArchive();
            if ($zip->open($archivePath, \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Création du ZIP impossible.');
            $bytes = 0; $files = 0;
            $add = static function($name, $content) use ($zip, &$bytes, &$files, &$staging) {
                $bytes += strlen($content); $files++;
                if ($bytes > self::MAX_BYTES || $files > self::MAX_FILES) throw new \RuntimeException('Export trop volumineux (128 Mio ou 10 000 fichiers). Filtrez par groupe.');
                // libzip retains added strings until close; store in private staging
                // files instead, bounded by the same total size limit.
                $part = tmpfile();
                if (!$part) throw new \RuntimeException('Espace temporaire indisponible.');
                $staging[] = $part;
                if (fwrite($part, $content) !== strlen($content) || !fflush($part) || !$zip->addFile(stream_get_meta_data($part)['uri'], $name)) throw new \RuntimeException('Ajout au ZIP impossible (espace disque insuffisant).');
            };
            $csv = fopen('php://temp', 'w+');
            if (!$csv) throw new \RuntimeException('Création du bilan impossible.');
            try {
                fwrite($csv, "\xEF\xBB\xBF");
                fputcsv($csv, ['identifiant','identite','compte','groupe','derniere_sauvegarde_utc','etat_du_rendu'], ';', '"', '');
                foreach ($members as $uid) {
                    $user = get_userdata($uid);
                    $identity = $user ? trim($user->first_name.' '.$user->last_name) : 'Compte supprimé';
                    if ($identity === '') $identity = $user->display_name;
                    $labels = [];
                    foreach ($catalog as $g) if (in_array($uid, $g['students'], true)) $labels[] = $g['label'];
                    $latest = ''; $count = 0;
                    $folder = 'eleve-'.$uid.'/'; // Immutable numeric IDs prevent traversal/collisions.
                    if (!$zip->addEmptyDir(rtrim($folder, '/'))) throw new \RuntimeException('Création du dossier élève impossible.');
                    foreach ($workRows as $entry) {
                        if ((int)$entry['owner'] !== $uid) continue;
                        $work = Lab::row((int)$entry['id']);
                        $versions = $wpdb->get_col($wpdb->prepare('SELECT id FROM '.Lab::table()." WHERE kind='version' AND parent=%d ORDER BY id", $work['id']));
                        if ($wpdb->last_error) throw new \RuntimeException('Lecture de l’historique impossible.');
                        foreach (array_merge([(int)$work['id']], array_map('intval', $versions)) as $id) {
                            $row = $id === (int)$work['id'] ? $work : Lab::row($id);
                            $p = json_decode($row['payload'], true);
                            if (Lab::payload($p) === false) throw new \RuntimeException('Sauvegarde invalide pour le travail #'.$work['id'].'. Export annulé sans modification.');
                            $base = $folder.'base-'.(int)$work['id'].'/'.($id === (int)$work['id'] ? 'courant' : 'historique/version-'.$id);
                            $add($base.'.sqlite', base64_decode($p['db'], true));
                            $add($base.'.sql', $p['sql']);
                        }
                        $latest = max($latest, $work['updated']); $count++;
                    }
                    $cells = [$uid,$identity,$user ? $user->user_login : '',implode(' | ', $labels),$latest,$count ? 'travail sauvegardé (pas de remise formelle)' : 'sans rendu'];
                    if (fputcsv($csv, array_map([self::class,'csvCell'], $cells), ';', '"', '') === false) throw new \RuntimeException('Écriture du bilan impossible.');
                }
                rewind($csv); $add('bilan_classe.csv', stream_get_contents($csv));
            } finally { fclose($csv); }
            if (!$zip->close()) throw new \RuntimeException('Finalisation du ZIP impossible (espace disque insuffisant).');
            $zip = null;
            $input = fopen($archivePath, 'rb');
            if (!$input) throw new \RuntimeException('Lecture du ZIP impossible.');
            try {
                if (stream_copy_to_stream($input, $handle) !== filesize($archivePath)) throw new \RuntimeException('Copie du ZIP interrompue : espace temporaire insuffisant.');
            } finally { fclose($input); }
            if ($wpdb->query('COMMIT') === false) throw new \RuntimeException('Lecture de l’instantané interrompue.');
            $transaction = false;
            rewind($handle);
            return $handle;
        } catch (\Throwable $e) {
            if ($zip) { try { $zip->close(); } catch (\Throwable $ignored) {} }
            if (is_resource($handle)) fclose($handle);
            return Lab::error($e->getMessage(), 400);
        } finally {
            if ($transaction) $wpdb->query('ROLLBACK');
            foreach ($staging as $part) if (is_resource($part)) fclose($part);
            if ($archivePath && is_file($archivePath)) @unlink($archivePath);
        }
    }

    public static function download(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::authorize($_POST['_wpnonce'] ?? null)) wp_die('Accès enseignant ou jeton de sécurité invalide.', '', ['response'=>403]);
        $file = self::build($_POST['session'] ?? '', $_POST['group'] ?? '0');
        if (is_wp_error($file)) wp_die(esc_html($file->get_error_message()), 'Export collectif impossible', ['response'=>$file->get_error_data()['status'] ?? 400]);
        register_shutdown_function(static function() use ($file) { if (is_resource($file)) fclose($file); });
        ignore_user_abort(true);
        try {
            while (ob_get_level()) ob_end_clean();
            nocache_headers();
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="sql-lab-seance-'.(int)$_POST['session'].'-complet.zip"');
            header('Content-Length: '.fstat($file)['size']);
            fpassthru($file);
        } finally { fclose($file); }
        exit;
    }
}
