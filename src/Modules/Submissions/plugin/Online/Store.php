<?php
namespace Ouinpo\Online;
defined('ABSPATH') || exit;

final class Store {
    public static function table(): string { global $wpdb; return $wpdb->prefix . 'ouinpo_online'; }
    public static function install(): void {
        global $wpdb;
        if (get_option('ouinpo_online_schema') === '1') return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::table(); $collate = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            kind varchar(12) NOT NULL,
            owner bigint(20) unsigned NOT NULL,
            revision bigint(20) unsigned NOT NULL DEFAULT 0,
            payload longtext NOT NULL,
            PRIMARY KEY  (id),
            KEY kind_owner (kind,owner)
        ) ENGINE=InnoDB $collate;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) update_option('ouinpo_online_schema', '1', false);
    }
    public static function get(int $id, string $kind): array {
        global $wpdb; $t = self::table();
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d AND kind=%s", $id, $kind), ARRAY_A);
        Rules::check((bool) $r, 'Élément introuvable.', 404);
        $r['data'] = json_decode($r['payload'], true, 512, JSON_THROW_ON_ERROR); unset($r['payload']);
        return $r;
    }
    public static function listing(string $kind): array {
        global $wpdb; $t = self::table();
        return $wpdb->get_results($wpdb->prepare("SELECT id,owner,revision,payload FROM $t WHERE kind=%s ORDER BY id DESC", $kind), ARRAY_A) ?: [];
    }
    public static function insert(string $kind, array $data): int {
        global $wpdb;
        Rules::check($wpdb->insert(self::table(), ['kind' => $kind, 'owner' => get_current_user_id(), 'payload' => wp_json_encode($data)]) !== false, 'Écriture impossible.', 503);
        return (int) $wpdb->insert_id;
    }
    public static function cas(array $r, array $data): bool {
        global $wpdb; $t = self::table();
        $result = $wpdb->query($wpdb->prepare("UPDATE $t SET payload=%s,revision=revision+1 WHERE id=%d AND revision=%d", wp_json_encode($data), $r['id'], $r['revision']));
        Rules::check($result !== false, 'Sauvegarde impossible. Réessayez.', 503);
        return $result === 1;
    }
    public static function mutate(int $id, callable $fn): array {
        for ($i = 0; $i < 8; $i++) {
            $r = self::get($id, 'session'); $s = $r['data'];
            $fn($s, $r);
            if ($s === $r['data'] || self::cas($r, $s)) return $s;
        }
        throw new \RuntimeException('Session occupée. Réessayez la même requête.', 409);
    }
    public static function expire(int $id): array {
        return self::mutate($id, static function (&$s) { Rules::expire($s, time()); });
    }
    public static function sweep(): void {
        foreach (self::listing('session') as $r) {
            try { self::expire((int) $r['id']); } catch (\RuntimeException $e) { /* Next cron/read retries without accepting late answers. */ }
        }
    }
}
