<?php
// Isolated regression checks: no WordPress database or production files required.
define('ABSPATH', __DIR__);
define('OUINPO_SUITE_URL', '/suite/');
define('DB_NAME', 'assignment_checks');
require dirname(__DIR__).'/src/Core/Capabilities.php';
require dirname(__DIR__).'/src/Modules/Submissions/plugin/Assignments.php';
require dirname(__DIR__).'/src/Modules/Submissions/plugin/StudentSubmissions.php';

class WP_Error {
    public function __construct(public string $code, private string $message) {}
    public function get_error_message() { return $this->message; }
}

$meta = array(1 => array('last_name' => 'Fictif', 'first_name' => 'Échantillon', 'classes' => array(9)));
$postmeta = array(10 => array('_ouinpo_assignment_recipients' => array(1), '_ouinpo_assignment_targets' => array('groups' => array(2))));
$posts = array(10 => (object) array('ID' => 10, 'post_type' => 'ouinpo_assignment', 'post_status' => 'publish', 'post_title' => 'Devoir 1', 'post_content' => 'Consigne'));
$manager = true;
function get_post_meta($id, $key, $single = false) { global $postmeta; return $postmeta[$id][$key] ?? ''; }
function get_user_meta($id, $key, $single = false) { global $meta; return $meta[$id][$key] ?? ''; }
function get_post($id) { global $posts; return $posts[$id] ?? null; }
function get_post_type($id) { return get_post($id)->post_type ?? false; }
function get_the_title($id) { return get_post($id)->post_title ?? ''; }
function get_term($id, $tax) { return (object) array('name' => 'Ancienne classe'); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function remove_accents($value) { return strtr($value, array('É' => 'E', 'é' => 'e')); }
function sanitize_file_name($value) { return str_replace(array('/', '\\', '"', '<', '>'), '', $value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); }
function wp_slash($value) { return $value; }
function wp_unslash($value) { return stripslashes($value); }
function is_user_logged_in() { return true; }
function current_user_can($cap) { return true; }
function get_current_user_id() { return 1; }
function wp_cache_delete($key, $group) {}
function clean_post_cache($id) {}
$wpdb = new class {
    public $prefix = 'qa_';
    public function prepare($sql, $key) { return str_replace('%s', $key, $sql); }
    public function get_var($sql) { return 1; }
};
function absint($value) { return abs((int) $value); }
function wp_verify_nonce($value, $action) { return $value === 'valid'; }
function wp_enqueue_script(...$args) {}
function wp_nonce_field(...$args) {}
function wp_create_nonce($action) { return 'valid'; }
function home_url($path = '') { return 'https://example.test'.$path; }
function admin_url($path) { return home_url('/wp-admin/'.$path); }
function get_permalink() { return home_url('/devoirs'); }
function add_query_arg($args, $url) { return $url.'?'.http_build_query($args); }
function esc_url($value) { return esc_attr($value); }
function wp_basename($value) { return basename($value); }
function get_the_date($format, $post) { return '2026-11-16'; }
function wp_timezone() { return new DateTimeZone('Europe/Paris'); }
function wp_date($format, $timestamp) { return (new DateTimeImmutable('@'.$timestamp))->setTimezone(wp_timezone())->format($format); }
function get_post_time($format, $gmt, $id) {
    $date = get_post($id)->post_date_gmt ?? '';
    return $date ? strtotime($date.' UTC') : false;
}
function get_terms($args) { return array(); }
function get_users($args) { return array((object) array('ID' => 1)); }
function user_can($user, $cap) { return true; }
function selected($a, $b, $echo = true) { return $a == $b ? 'selected' : ''; }
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return esc_attr($value); }
function wpautop($value) { return '<p>'.$value.'</p>'; }
function wp_kses_post($value) { return $value; }
function get_posts($args) {
    global $posts;
    return array_values(array_filter($posts, function ($post) use ($args) {
        return $post->post_type === $args['post_type'] && $post->post_status === 'publish'
            && (!isset($args['author']) || (int) $post->post_author === (int) $args['author'])
            && (!isset($args['meta_key']) || get_post_meta($post->ID, $args['meta_key'], true) == $args['meta_value']);
    }));
}
function ouinpo_submissions_user_can_manage() { global $manager; return $manager; }
function wp_die($message, ...$args) { throw new RuntimeException($message); }
function check_admin_referer($action) { if (($_POST['_wpnonce'] ?? $_GET['_wpnonce'] ?? '') !== 'valid') wp_die('Nonce invalide'); }
class AssignmentRedirect extends RuntimeException {}
function wp_safe_redirect($url) { throw new AssignmentRedirect($url); }
function get_attached_file($id) { global $files; return $files[$id] ?? false; }
function nocache_headers() {}
function wp_update_post($args, $error = false) {
    global $posts, $fail_update;
    if (!empty($fail_update)) return new WP_Error('db', 'Database error');
    foreach ($args as $key => $value) $posts[$args['ID']]->$key = $value;
    return $args['ID'];
}
function update_post_meta($id, $key, $value) {
    global $postmeta, $fail_meta;
    if (!empty($fail_meta)) return false;
    $postmeta[$id][$key] = $value;
    return true;
}
function delete_post_meta($id, $key) { global $postmeta; unset($postmeta[$id][$key]); return true; }
function wp_delete_post($id, $force = false) { global $posts, $postmeta; unset($posts[$id], $postmeta[$id]); }
function wp_insert_post($data, $return_error) {
    global $posts;
    $id = ($data['ID'] ?? 0) ?: max(array_keys($posts)) + 1;
    foreach ($data['meta_input'] ?? array() as $key => $value) update_post_meta($id, $key, $value);
    unset($data['meta_input']);
    $posts[$id] = (object) array_merge((array) ($posts[$id] ?? array()), $data, array('ID' => $id));
    return $id;
}
function wp_trash_post($id) {
    global $posts;
    $posts[$id]->post_status = 'trash';
    return $posts[$id];
}
function wp_delete_attachment($id, $force = false) { global $posts; unset($posts[$id]); return true; }

class AssignmentHarness implements Ouinpo_Submissions_Assignment_Keys {
    use Ouinpo_Submissions_Assignments;
    use Ouinpo_Submissions_StudentSubmissions;
    public $replacement_error = null;
    const TAX_CLASS = 'class';
    const USERMETA_CLASS = 'classes';
    const CPT_SUBMISSION = 'submission';
    const META_SUB_ATTACHMENT = 'attachment';
    const VERSION = 'test';
    private function get_exo_group_ids_for_user($id) { return array(2, 3); }
    private function get_exo_group_member_ids($group) { return array(1); }
    private function get_exo_groups_indexed() { return array(2 => (object) array('label' => 'Classe Test'), 3 => (object) array('label' => 'Autre')); }
    public function identity($id, $assignment) { return $this->submission_identity($id, $assignment); }
    public function allowed($id, $user) { return $this->assignment_allowed($id, $user); }
    public function upload() { $this->submission_upload_message = null; return $this->assignment_upload(); }
    public function filename($title, $identity, $file) { return $this->submission_filename($title, $identity, $file); }
    public function status($id, $user) { return $this->assignment_student_status($id, $user); }
    public function change($id, $action) { return $this->student_submission_change($id, $action); }
    public function history() { return $this->student_submissions(); }
    public function document($post) { return $this->save_assignment_with_document($post); }
    public function downloadAllowed($id, $att, $viewer) { return $this->assignment_download_allowed($id, $att, $viewer); }
    private function receive_instruction_file(int $id) {
        global $posts, $files, $fixture;
        if ($this->replacement_error) return $this->replacement_error;
        $att = max(array_keys($posts)) + 1;
        $posts[$att] = (object) array('ID' => $att, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $id);
        $files[$att] = $fixture;
        return $att;
    }
    protected function receive_student_file(int $id, string $title, string $identity) {
        global $posts, $files, $fixture;
        if ($this->replacement_error) return $this->replacement_error;
        $att = max(array_keys($posts)) + 1;
        $posts[$att] = (object) array('ID' => $att, 'post_type' => 'attachment', 'post_parent' => $id, 'post_date_gmt' => gmdate('Y-m-d H:i:s'));
        $files[$att] = $fixture;
        return $att;
    }
}
$h = new AssignmentHarness();
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
check(AssignmentHarness::ASSIGNMENTS_ADMIN_SLUG !== 'ouinpo-assignments', 'Homework admin must not replace the existing student-to-class assignment screen');

// A child process streams the real ZIP response, as the endpoint exits after sending it.
if (($argv[1] ?? '') === 'zip') {
    $files = array(101 => $argv[2], 102 => $argv[2]);
    foreach (array(11 => 101, 12 => 102) as $submission => $attachment) {
        $posts[$submission] = (object) array('ID' => $submission, 'post_type' => 'submission', 'post_status' => 'publish', 'post_author' => 1);
        $posts[$attachment] = (object) array('ID' => $attachment, 'post_type' => 'attachment', 'post_parent' => $submission);
        $postmeta[$submission] = array('_ouinpo_assignment' => 10, 'attachment' => $attachment);
    }
    $posts[13] = (object) array('ID' => 13, 'post_type' => 'submission', 'post_status' => 'trash', 'post_author' => 1);
    $postmeta[13] = array('_ouinpo_assignment' => 10, 'attachment' => 101);
    $_GET = array('assignment' => 10, '_wpnonce' => 'valid');
    $h->assignment_zip();
}

check($h->allowed(10, 1), 'Assigned student must have access');
check(!$h->allowed(10, 2), 'Other student must be denied');
$posts[10]->post_status = 'draft';
check(!$h->allowed(10, 1), 'Unpublished assignment must be denied');
$posts[10]->post_status = 'publish';
check(!$h->allowed(99, 1), 'Missing assignment must be denied');
check($h->identity(1, 10) === 'Classe-Test_Fictif_Echantillon', 'Identity must prefer assigned class and normalize accents');
check($h->filename('Devoir 1', $h->identity(1, 10), 'reponse.PDF') === 'Devoir-1_Classe-Test_Fictif_Echantillon.pdf', 'Filename must include assignment, class, surname and first name');
$_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_title' => '   ');
check(str_contains($h->upload(), 'Le titre du dépôt est obligatoire.'), 'Blank title must be rejected server-side');
$_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_assignment' => 10, 'ouinpo_title' => '');
check(str_contains($h->upload(), 'Veuillez choisir un fichier.'), 'Assigned work accepts empty title and proceeds to file validation');
$_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_assignment' => 99, 'ouinpo_title' => 'Forged');
check(str_contains($h->upload(), 'Ce devoir ne vous est pas affecté.'), 'Forged assignment must be rejected');
$_POST = array('ouinpo_upload_nonce' => 'invalid');
check(str_contains($h->upload(), 'Votre session a expiré.'), 'Invalid nonce must be rejected');
$meta[1]['first_name'] = '';
check($h->identity(1, 10) === '', 'Incomplete identity must not generate a misleading filename');
$_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_assignment' => 10);
check(str_contains($h->upload(), 'Contactez votre enseignant.'), 'Missing profile must produce an actionable error');
$manager = false;
try { $h->assignment_zip(); throw new LogicException('Unauthorized ZIP was permitted'); }
catch (RuntimeException $e) { check($e->getMessage() === 'Accès refusé.', 'ZIP must deny students before reading files'); }
$manager = true;
$_GET = array('assignment' => 10, '_wpnonce' => 'invalid');
try { $h->assignment_zip(); throw new LogicException('ZIP nonce was ignored'); }
catch (RuntimeException $e) { check($e->getMessage() === 'Nonce invalide', 'ZIP must require a valid nonce'); }

$fixture = tempnam(sys_get_temp_dir(), 'ouinpo-student-test-');
try {
    file_put_contents($fixture, 'Original answer');
    $files = array(101 => $fixture, 102 => $fixture);
    $meta[1]['first_name'] = 'Échantillon';
    foreach (array(11 => 101, 12 => 102) as $submission => $attachment) {
        $posts[$submission] = (object) array('ID' => $submission, 'post_type' => 'submission', 'post_status' => 'publish', 'post_author' => '1', 'post_title' => 'Original title');
        $posts[$attachment] = (object) array('ID' => $attachment, 'post_type' => 'attachment', 'post_parent' => $submission);
        $postmeta[$submission] = array('_ouinpo_assignment' => 10, 'attachment' => $attachment);
    }
    check($h->status(10, 1) === 'Rendu', 'String author IDs must count as received');
    check($h->status(10, 2) === 'Non rendu', 'Another student must not inherit the status');
    $posts[11]->post_author = 2;
    $_POST = array('confirm_delete' => 1);
    check(is_wp_error($h->change(11, 'ouinpo_submission_delete')), 'Another student cannot delete a submission');
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Another student cannot edit a submission');
    $posts[11]->post_author = 1;
    // Exercise the teacher's save action, both sides of the cutoff, and the student actions.
    $manager = true;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $settings = array('assignment' => 10, 'assignment_title' => 'Devoir 1', 'instructions' => 'Consigne',
        'groups' => array(2), 'students' => array(1), '_wpnonce' => 'valid');
    $saveDeadline = function (array $fields) use ($h, $settings) {
        $_POST = $settings + $fields;
        try { $h->assignment_save(); }
        catch (AssignmentRedirect $redirect) {}
    };
    $saveDeadline(array('due_date' => '2026-07-12', 'due_time' => '18:15'));
    $deadlineKey = AssignmentHarness::META_DUE_AT;
    $deadline = $postmeta[10][$deadlineKey];
    check($deadline === strtotime('2026-07-12 16:15:59 UTC'), 'Deadline is the last second of the selected minute in the site timezone');
    $saveDeadline(array());
    check($postmeta[10][$deadlineKey] === $deadline, 'An older form without the new field preserves the existing deadline');
    foreach (array(array('2026-02-30', ''), array('2026-07-12', '25:10'), array('2026-03-29', '02:30')) as [$date, $hour]) {
        try { $saveDeadline(array('due_date' => $date, 'due_time' => $hour)); throw new LogicException('Invalid date accepted'); }
        catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'date et une heure valides'), 'Invalid dates and nonexistent local times are rejected'); }
        check($postmeta[10][$deadlineKey] === $deadline, 'A failed date change preserves the previous deadline');
    }
    $posts[101]->post_date_gmt = gmdate('Y-m-d H:i:s', $deadline);
    $posts[102]->post_date_gmt = gmdate('Y-m-d H:i:s', $deadline - 1);
    $posts[11]->post_modified_gmt = gmdate('Y-m-d H:i:s', $deadline + 60);
    check($h->status(10, 1) === 'Rendu', 'The deadline minute counts as on time even after a later title change');
    $posts[102]->post_date_gmt = gmdate('Y-m-d H:i:s', $deadline + 1);
    $history = $h->history();
    check($h->status(10, 1) === 'Rendu · En retard' && substr_count($history, '>En retard</span>') === 1, 'Only the file after the deadline carries the late badge');
    check(str_contains($history, '12/07/2026 à 18:15') && str_contains($history, 'Modifier ce rendu') && str_contains($history, 'ouinpo_download=102'), 'Students see the deadline and retain download and editing');
    check($h->status(10, 2) === 'Non rendu', 'No submission never counts as late');
    $saveDeadline(array('due_date' => '2026-07-12', 'due_time' => '18:16'));
    check($h->status(10, 1) === 'Rendu', 'Moving the deadline recalculates existing submissions');
    $saveDeadline(array('due_date' => '2001-01-01', 'due_time' => ''));
    check($postmeta[10][$deadlineKey] === strtotime('2001-01-01 22:59:59 UTC'), 'Date alone includes the full local day in winter');
    $_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_assignment' => 10);
    $_FILES = array('ouinpo_file' => array('name' => 'tardif.pdf', 'error' => UPLOAD_ERR_OK));
    $upload = $h->upload();
    check(str_contains($upload, 'Ce rendu est marqué « En retard »') && str_contains($upload, '<option value="10"'), 'A late upload is accepted and the assignment stays selectable');
    $latePost = 103;
    $lateAttachment = $postmeta[$latePost]['attachment'];
    $posts[$lateAttachment]->post_date_gmt = '2000-12-31 12:00:00';
    $oldCount = substr_count($h->history(), '>En retard</span>');
    check($h->change($latePost, 'ouinpo_submission_edit') === 'updated'
        && substr_count($h->history(), '>En retard</span>') === $oldCount + 1, 'Replacing an on-time file after the deadline is allowed and tags the new file');
    wp_delete_attachment($postmeta[$latePost]['attachment'], true);
    wp_delete_post($latePost, true);
    $_FILES = array();
    $saveDeadline(array('due_date' => '', 'due_time' => '18:15'));
    check($postmeta[10][$deadlineKey] === 0 && !str_contains($h->history(), 'En retard'), 'Clearing the date removes labels even if an hour is still set');
    $_POST = array();
    $assignmentPost = (array) $posts[10];
    $_FILES = array('instruction_file' => array('error' => UPLOAD_ERR_OK));
    check($h->document($assignmentPost) === 10, 'A teacher can attach instructions to an existing assignment');
    $doc = $postmeta[10][AssignmentHarness::META_INSTRUCTION_FILE];
    $manager = false;
    check($h->downloadAllowed(10, $doc, 1) && !$h->downloadAllowed(10, $doc, 2), 'Only the addressed student can download the instructions');
    $_POST = array();
    check(str_contains($h->upload(), 'Télécharger les consignes'), 'Document is visible in the submission form');
    $h->replacement_error = new WP_Error('upload', 'Upload failed');
    check(is_wp_error($h->document($assignmentPost)) && $h->downloadAllowed(10, $doc, 1), 'A failed replacement preserves the existing document');
    $newPost = $assignmentPost;
    $newPost['ID'] = 0;
    $before = count($posts);
    check(is_wp_error($h->document($newPost)) && count($posts) === $before, 'Failed new assignment upload cleans up its draft');
    $h->replacement_error = null;
    $newID = $h->document($newPost);
    $newDoc = $postmeta[$newID][AssignmentHarness::META_INSTRUCTION_FILE];
    check($posts[$newID]->post_status === 'publish' && $posts[$newDoc]->post_parent === $newID, 'Creation publishes a document attached to the new assignment');
    wp_delete_attachment($newDoc, true);
    wp_delete_post($newID, true);
    $h->document($assignmentPost);
    $replacement = $postmeta[10][AssignmentHarness::META_INSTRUCTION_FILE];
    check(!isset($posts[$doc]) && !$h->downloadAllowed(10, $doc, 1) && $h->downloadAllowed(10, $replacement, 1), 'Replacement retires the old document');
    $_FILES = array('instruction_file' => array('error' => UPLOAD_ERR_NO_FILE));
    $h->document($assignmentPost);
    check($h->downloadAllowed(10, $replacement, 1), 'Editing other fields retains the document');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array('assignment' => 10, 'archive_state' => 'archive', '_wpnonce' => 'valid');
    try { $h->assignment_archive(); throw new LogicException('Student archived an assignment'); }
    catch (RuntimeException $e) { check($e->getMessage() === 'Accès refusé.', 'Archiving requires a manager'); }
    $manager = true;
    $_POST['_wpnonce'] = 'invalid';
    try { $h->assignment_archive(); throw new LogicException('Archive nonce was ignored'); }
    catch (RuntimeException $e) { check($e->getMessage() === 'Nonce invalide', 'Archiving requires a valid nonce'); }
    $_POST['_wpnonce'] = 'valid';
    try { $h->assignment_archive(); } catch (AssignmentRedirect $e) {}
    $manager = false;
    $_POST = array('ouinpo_upload_nonce' => 'valid', 'ouinpo_assignment' => 10);
    $upload = $h->upload();
    check(str_contains($upload, 'Les dépôts sont fermés') && !str_contains($upload, '<option value="10"') && !str_contains($upload, 'Consignes — Devoir 1'), 'Archived work is absent from the selector and stale uploads are refused');
    $_POST = array('confirm_delete' => 1, 'ouinpo_assignment' => 0);
    $_FILES = array('ouinpo_file' => array('name' => 'replacement.pdf', 'error' => UPLOAD_ERR_OK));
    foreach (array('ouinpo_submission_edit', 'ouinpo_submission_delete') as $action) {
        $result = $h->change(11, $action);
        check(is_wp_error($result) && $result->code === 'archived', 'Archived copies reject stale or forged mutations');
    }
    $history = $h->history();
    check(str_contains($history, 'Devoirs archivés') && str_contains($history, 'ouinpo_download=101') && str_contains($history, 'Lecture seule')
        && !str_contains($history, 'Modifier ce rendu') && !str_contains($history, 'Supprimer ce rendu'), 'Archived submissions retain their download in read-only history');
    check($h->downloadAllowed(10, $replacement, 1) && !$h->downloadAllowed(10, $replacement, 2), 'Archived instructions retain recipient-only access');
    $manager = true;
    $_POST = array('assignment' => 10, 'archive_state' => 'reopen', '_wpnonce' => 'valid');
    try { $h->assignment_archive(); } catch (AssignmentRedirect $e) {}
    check(str_contains($h->upload(), '<option value="10"') && str_contains($h->history(), 'Modifier ce rendu'), 'Reopening restores submission and editing');
    $_POST = array('remove_instruction_file' => 1);
    $_FILES = array();
    $h->document($assignmentPost);
    check(!isset($posts[$replacement]) && !$h->downloadAllowed(10, $replacement, 1), 'Removing a document revokes its download');
    $_POST = array();
    check(is_wp_error($h->change(11, 'ouinpo_submission_delete')), 'Deletion requires explicit confirmation');
    $_FILES = array();
    $_POST = array('ouinpo_title' => 'Forged title', 'ouinpo_assignment' => 99);
    check($h->change(11, 'ouinpo_submission_edit') === 'updated', 'Assigned work can be edited without a new file');
    check($posts[11]->post_title === 'Devoir 1_Classe-Test_Fictif_Echantillon', 'Assigned title is enforced on edit');
    check($postmeta[11]['_ouinpo_assignment'] === 10, 'Forged reassignment is ignored');
    $_FILES = array('ouinpo_file' => array('name' => 'replacement.pdf', 'error' => UPLOAD_ERR_OK));
    $h->replacement_error = new WP_Error('upload', 'Upload failed');
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Replacement upload failures must be reported');
    check($postmeta[11]['attachment'] === 101 && isset($posts[101]) && $h->status(10, 1) === 'Rendu', 'Failed upload preserves old file and received status');
    $h->replacement_error = null;
    $fail_update = true;
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Failed post update must be reported');
    check(isset($posts[101]) && !isset($posts[103]), 'Failed update removes new attachment only');
    $fail_update = false;
    $fail_meta = true;
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Failed attachment association must be reported');
    check($postmeta[11]['attachment'] === 101 && isset($posts[101]) && !isset($posts[103]), 'Failed association keeps the old file');
    $fail_meta = false;
    check($h->change(11, 'ouinpo_submission_edit') === 'updated', 'Replacement succeeds');
    check($postmeta[11]['attachment'] === 103 && !isset($posts[101]) && $h->status(10, 1) === 'Rendu', 'Replacement updates attachment and retires old download');
    $_FILES = array();
    $postmeta[11]['_ouinpo_assignment'] = 0;
    $_POST = array('ouinpo_title' => '  ');
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Free submission edits reject blank titles');
    $_POST = array('ouinpo_title' => 'New free title');
    check($h->change(11, 'ouinpo_submission_edit') === 'updated' && $posts[11]->post_title === 'New free title', 'Free submission title can be changed');
    $postmeta[11]['_ouinpo_assignment'] = 10;
    $_POST = array('confirm_delete' => 1);
    check($h->change(11, 'ouinpo_submission_delete') === 'deleted', 'Own submission can be deleted');
    check($h->status(10, 1) === 'Rendu', 'Deleting one of multiple submissions keeps received status');
    check(is_wp_error($h->change(11, 'ouinpo_submission_edit')), 'Trashed submissions cannot be edited');
    $files[102] = $fixture.'.missing';
    check($h->status(10, 1) === 'Non rendu', 'Missing files do not count as received');
    $files[102] = $fixture;
    check($h->change(12, 'ouinpo_submission_delete') === 'deleted' && $h->status(10, 1) === 'Non rendu', 'Deleting last submission resets status');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    try { $h->student_submission_action(); throw new LogicException('GET mutation was permitted'); }
    catch (RuntimeException $e) { check($e->getMessage() === 'Méthode non autorisée.', 'Edits require POST'); }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = array('_wpnonce' => 'invalid');
    $_POST = array('action' => 'ouinpo_submission_delete', 'submission_id' => 12);
    try { $h->student_submission_action(); throw new LogicException('Nonce was ignored'); }
    catch (RuntimeException $e) { check($e->getMessage() === 'Nonce invalide', 'Student mutations require nonce'); }
    $posts[201] = (object) array('ID' => 201, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => 10);
    $files[201] = $fixture;
    $postmeta[10]['_ouinpo_correction_1'] = 201;
    $access = new ReflectionMethod(AssignmentHarness::class, 'assignment_correction_download_allowed');
    $manager = false;
    check($access->invoke($h, 10, 201, 1), 'Student can download own correction');
    check(!$access->invoke($h, 10, 201, 2), 'Another student cannot download correction');
    $manager = true;
    check($access->invoke($h, 10, 201, 2), 'Manager can download correction');
    $postmeta[10]['_ouinpo_correction_1'] = 202;
    check(!$access->invoke($h, 10, 201, 1), 'Replaced correction link is rejected');
    $postmeta[10]['_ouinpo_correction_1'] = 201;
    $posts[201]->post_parent = 999;
    check(!$access->invoke($h, 10, 201, 1), 'Unrelated attachment is rejected');
    $posts[201]->post_parent = 10;
    $postmeta[10]['_ouinpo_assignment_recipients'] = array();
    check(!$access->invoke($h, 10, 201, 1), 'Removed recipient loses correction access');
} finally { unlink($fixture); }

if (class_exists('ZipArchive')) {
    $fixture = tempnam(sys_get_temp_dir(), 'ouinpo-test-');
    $archive = tempnam(sys_get_temp_dir(), 'ouinpo-test-');
    try {
        file_put_contents($fixture, 'Student answer');
        $command = array(PHP_BINARY);
        if (PHP_OS_FAMILY === 'Windows') $command = array_merge($command, array('-d', 'extension=zip'));
        $command = array_merge($command, array(__FILE__, 'zip', $fixture));
        $process = proc_open($command, array(1 => array('file', $archive, 'w'), 2 => array('pipe', 'w')), $pipes);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        check(proc_close($process) === 0, 'ZIP endpoint failed: '.$errors);
        $zip = new ZipArchive();
        check($zip->open($archive) === true, 'Response must be a valid ZIP');
        check($zip->numFiles === 2, 'Repeated submissions must both be retained');
        check($zip->getNameIndex(0) !== $zip->getNameIndex(1), 'ZIP names must not collide');
        check($zip->getFromIndex(0) === 'Student answer' && $zip->getFromIndex(1) === 'Student answer', 'ZIP file contents must be unchanged');
        $zip->close();
    } finally { unlink($fixture); unlink($archive); }
} else {
    echo "ZIP integration skipped: run with PHP ZIP enabled.\n";
}
echo "Assignment deadlines, late uploads and replacements, documents, archiving, permissions, status and ZIP checks: OK.\n";
