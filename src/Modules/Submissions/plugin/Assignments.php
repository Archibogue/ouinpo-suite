<?php

defined('ABSPATH') || exit;

interface Ouinpo_Submissions_Assignment_Keys {
    const CPT_ASSIGNMENT = 'ouinpo_assignment';
    const META_ASSIGNMENT = '_ouinpo_assignment';
    const META_RECIPIENTS = '_ouinpo_assignment_recipients';
    const META_ARCHIVED = '_ouinpo_assignment_archived';
    const META_DUE_AT = '_ouinpo_assignment_due_at';
    const META_INSTRUCTION_FILE = '_ouinpo_assignment_instruction_file';
    const META_CORRECTION_PREFIX = '_ouinpo_correction_';
    const ASSIGNMENTS_ADMIN_SLUG = 'ouinpo-submission-assignments';
}

trait Ouinpo_Submissions_Assignments {
    private ?string $submission_upload_message = null;

    private function register_assignment_hooks(): void {
        // Save before any shortcode renders so badges do not depend on shortcode order.
        add_action('template_redirect', function () {
            if (isset($_POST['ouinpo_upload_nonce'])) $this->process_submission_upload();
        });
        add_action('init', function () {
            register_post_type(self::CPT_ASSIGNMENT, array('public' => false, 'show_ui' => false,
                'capability_type' => 'ouinpo_assignment', 'map_meta_cap' => false,
                'capabilities' => array_fill_keys(array('edit_post', 'read_post', 'delete_post', 'edit_posts',
                    'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts'),
                    \Ouinpo\Suite\Core\Capabilities::MANAGE_SUBMISSIONS)));
        });
        add_action('admin_menu', function () {
            add_submenu_page(
                \Ouinpo\Suite\Core\Admin\AdminMenuRegistry::rootSlug(),
                'Devoirs et rendus', 'Devoirs et rendus',
                current_user_can('manage_options') ? 'manage_options' : \Ouinpo\Suite\Core\Capabilities::MANAGE_SUBMISSIONS,
                self::ASSIGNMENTS_ADMIN_SLUG, array($this, 'assignments_admin')
            );
        });
        add_action('admin_post_ouinpo_assignment_save', array($this, 'assignment_save'));
        add_action('admin_post_ouinpo_assignment_archive', array($this, 'assignment_archive'));
        add_action('admin_post_ouinpo_assignment_correction', array($this, 'assignment_correction_save'));
        add_action('admin_post_ouinpo_assignment_zip', array($this, 'assignment_zip'));
    }

    private function assignment_attachment(int $id, string $key): int {
        $att = (int) get_post_meta($id, $key, true);
        $post = $att ? get_post($att) : null;
        $file = $att ? get_attached_file($att) : false;
        return $post && $post->post_type === 'attachment' && $post->post_status !== 'trash'
            && (int) $post->post_parent === $id && $file && is_file($file) && is_readable($file) ? $att : 0;
    }

    private function assignment_correction_attachment(int $id, int $student): int {
        return $this->assignment_attachment($id, self::META_CORRECTION_PREFIX.$student);
    }

    private function assignment_instruction_link(int $id): string {
        $att = $this->assignment_attachment($id, self::META_INSTRUCTION_FILE);
        if (!$att) return '';
        $url = add_query_arg(array('ouinpo_download' => $att, 'o_n' => wp_create_nonce('ouinpo_dl_'.$att)), home_url('/'));
        return '<a href="'.esc_url($url).'">Télécharger les consignes ('.esc_html(wp_basename(get_attached_file($att))).')</a>';
    }

    private function assignment_download_allowed(int $id, int $att, int $viewer): bool {
        if ($this->assignment_attachment($id, self::META_INSTRUCTION_FILE) === $att) {
            return $this->assignment_allowed($id, $viewer) || ouinpo_submissions_user_can_manage($viewer);
        }
        return $this->assignment_correction_download_allowed($id, $att, $viewer);
    }

    private function assignment_correction_link(int $id, int $student): string {
        $att = $this->assignment_correction_attachment($id, $student);
        if (!$att) return '';
        $url = add_query_arg(array('ouinpo_download' => $att, 'o_n' => wp_create_nonce('ouinpo_dl_'.$att)), home_url('/'));
        return '<a href="'.esc_url($url).'">Télécharger la correction PDF</a>';
    }

    private function assignment_correction_download_allowed(int $id, int $att, int $viewer): bool {
        foreach ($this->assignment_recipients($id) as $student) {
            if ($this->assignment_allowed($id, $student)
                && $this->assignment_correction_attachment($id, $student) === $att
                && ($student === $viewer || ouinpo_submissions_user_can_manage($viewer))) return true;
        }
        return false;
    }

    public function assignment_correction_save(): void {
        if (!ouinpo_submissions_user_can_manage()) wp_die('Accès refusé.', '', array('response' => 403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Méthode non autorisée.', '', array('response' => 405));
        $id = absint($_POST['assignment'] ?? 0);
        $student = absint($_POST['student'] ?? 0);
        check_admin_referer('ouinpo_assignment_correction_'.$id.'_'.$student);
        if (!$this->assignment_allowed($id, $student)) wp_die('Ce devoir ne concerne pas cet élève.');
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $validated = $this->validate_private_upload_file('correction_pdf');
        if (is_wp_error($validated)) wp_die(esc_html($validated->get_error_message()), '', array('back_link' => true));
        if (strtolower(pathinfo($validated, PATHINFO_EXTENSION)) !== 'pdf') wp_die('Choisissez un fichier PDF.', '', array('back_link' => true));
        $old = $this->assignment_correction_attachment($id, $student);
        $att = $this->private_handle_upload_as_attachment('correction_pdf', 'corrections', $id);
        if (is_wp_error($att)) wp_die(esc_html($att->get_error_message()), '', array('back_link' => true));
        if (!update_post_meta($id, self::META_CORRECTION_PREFIX.$student, $att)) {
            wp_delete_attachment($att, true);
            wp_die('Impossible d’enregistrer la correction. La précédente est conservée.');
        }
        if ($old) wp_delete_attachment($old, true);
        wp_safe_redirect(add_query_arg('correction_sent', $student, $this->assignment_url($id)).'#student-'.$student);
        exit;
    }

    private function assignment_url(int $id = 0): string {
        return add_query_arg(array('page' => self::ASSIGNMENTS_ADMIN_SLUG, 'assignment' => $id), admin_url('admin.php'));
    }

    private function assignment_recipients(int $id): array {
        return array_map('intval', (array) get_post_meta($id, self::META_RECIPIENTS, true));
    }

    private function assignment_allowed(int $id, int $user_id): bool {
        $post = get_post($id);
        return $post && $post->post_type === self::CPT_ASSIGNMENT && $post->post_status === 'publish'
            && in_array($user_id, $this->assignment_recipients($id), true);
    }

    private function assignment_archived(int $id): bool {
        return $id > 0 && (bool) get_post_meta($id, self::META_ARCHIVED, true);
    }

    private function assignment_due_at(int $id): int {
        return $id ? (int) get_post_meta($id, self::META_DUE_AT, true) : 0;
    }

    private function parse_assignment_deadline($date, $hour) {
        if ($date === '') return 0;
        if ($hour === '') $hour = '23:59';
        if (is_string($date) && is_string($hour) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) && preg_match('/^\d{2}:\d{2}$/D', $hour)) {
            // The entire chosen minute counts. Round-trip validation also catches DST gaps.
            $value = $date.' '.$hour.':59';
            $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, wp_timezone());
            if ($local && $local->format('Y-m-d H:i:s') === $value) return $local->getTimestamp();
        }
        return new WP_Error('invalid_deadline', 'Choisissez une date et une heure valides dans le fuseau horaire du site.');
    }

    private function assignment_due_label(int $due): string {
        return $due ? ' — Échéance le '.wp_date('d/m/Y à H:i (T)', $due) : '';
    }

    private function submission_file_time(int $submission, int $attachment): int {
        // Replacing a file creates a new attachment. Editing the title leaves its date intact.
        $uploaded = $attachment ? get_post_time('U', true, $attachment) : false;
        return (int) ($uploaded ?: get_post_time('U', true, $submission));
    }

    private function submission_is_late(int $due, int $uploaded): bool {
        return $due !== 0 && $uploaded !== 0 && $uploaded > $due;
    }

    private function submission_late_badge(int $due, int $uploaded): string {
        return $this->submission_is_late($due, $uploaded) ? ' <span class="ouinpo-badge">En retard</span>' : '';
    }

    // An upload or replacement already in progress must finish before archiving succeeds.
    private function with_assignment_lock(int $id, callable $operation) {
        if (!$id) return $operation();
        global $wpdb;
        $key = 'ouinpo_devoir_'.md5(DB_NAME.'|'.$wpdb->prefix.'|'.$id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $key)) !== 1) {
            return new WP_Error('busy', 'Le devoir est en cours de modification. Veuillez réessayer.');
        }
        try {
            wp_cache_delete($id, 'post_meta');
            return $operation();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    public function assignment_archive(): void {
        if (!ouinpo_submissions_user_can_manage()) wp_die('Accès refusé.', '', array('response' => 403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Méthode non autorisée.', '', array('response' => 405));
        $id = absint($_POST['assignment'] ?? 0);
        check_admin_referer('ouinpo_assignment_archive_'.$id);
        $state = $_POST['archive_state'] ?? '';
        if (!$id || get_post_type($id) !== self::CPT_ASSIGNMENT || !in_array($state, array('archive', 'reopen'), true)) wp_die('Demande invalide.');
        $archived = $state === 'archive';
        $result = $this->with_assignment_lock($id, function () use ($id, $archived) {
            if ($archived === $this->assignment_archived($id)) return true;
            return $archived ? update_post_meta($id, self::META_ARCHIVED, 1) : delete_post_meta($id, self::META_ARCHIVED);
        });
        if (is_wp_error($result) || !$result) wp_die(is_wp_error($result) ? esc_html($result->get_error_message()) : 'Impossible de changer le statut du devoir.');
        wp_safe_redirect($this->assignment_url($id));
        exit;
    }

    private function assignment_submissions(int $id): array {
        return get_posts(array('post_type' => self::CPT_SUBMISSION, 'post_status' => 'publish',
            'posts_per_page' => -1, 'meta_key' => self::META_ASSIGNMENT, 'meta_value' => $id,
            'orderby' => 'ID', 'order' => 'ASC'));
    }

    private function submission_has_file($post): bool {
        if (!$post || $post->post_type !== self::CPT_SUBMISSION || $post->post_status !== 'publish') return false;
        $id = (int) get_post_meta($post->ID, self::META_SUB_ATTACHMENT, true);
        $attachment = $id ? get_post($id) : null;
        if (!$attachment || $attachment->post_type !== 'attachment' || ($attachment->post_status ?? '') === 'trash'
            || (int) $attachment->post_parent !== (int) $post->ID) return false;
        $file = get_attached_file($id);
        return $file && is_file($file) && is_readable($file);
    }

    private function assignment_received_statuses(array $submissions, int $due): array {
        $statuses = array();
        foreach ($submissions as $submission) {
            if (!$this->submission_has_file($submission)) continue;
            $author = (int) $submission->post_author;
            $statuses[$author] ??= 'Rendu';
            if ($due) {
                $att = (int) get_post_meta($submission->ID, self::META_SUB_ATTACHMENT, true);
                if ($this->submission_is_late($due, $this->submission_file_time($submission->ID, $att))) $statuses[$author] = 'Rendu · En retard';
            }
        }
        return $statuses;
    }

    private function assignment_student_status(int $id, int $user_id): string {
        $statuses = $this->assignment_received_statuses($this->assignment_submissions($id), $this->assignment_due_at($id));
        return $statuses[$user_id] ?? 'Non rendu';
    }

    private function submission_identity(int $user_id, int $assignment = 0): string {
        $labels = array();
        $groups = $this->get_exo_group_ids_for_user($user_id);
        $classes = array_filter(array_map('intval', (array) get_user_meta($user_id, self::USERMETA_CLASS, true)));
        // Prefer the class targeted by this assignment for students in several classes.
        $targets = (array) get_post_meta($assignment, '_ouinpo_assignment_targets', true);
        $matched_groups = array_values(array_intersect($groups, $targets['groups'] ?? array()));
        $matched_classes = array_values(array_intersect($classes, $targets['classes'] ?? array()));
        if ($matched_groups || $matched_classes) {
            $groups = $matched_groups;
            $classes = $matched_classes;
        }
        $indexed = $this->get_exo_groups_indexed();
        foreach ($groups as $id) {
            if (isset($indexed[$id])) $labels[] = $indexed[$id]->label;
        }
        foreach ($classes as $id) {
            $term = get_term($id, self::TAX_CLASS);
            if ($term && !is_wp_error($term)) $labels[] = $term->name;
        }
        $labels = array_unique($labels);
        sort($labels, SORT_NATURAL | SORT_FLAG_CASE);
        $last = trim((string) get_user_meta($user_id, 'last_name', true));
        $first = trim((string) get_user_meta($user_id, 'first_name', true));
        if (!$labels || $last === '' || $first === '') return '';
        return implode('_', array_map(array($this, 'submission_name_part'), array(implode('-', $labels), $last, $first)));
    }

    private function submission_name_part(string $value): string {
        return sanitize_file_name(preg_replace('/\s+/u', '-', remove_accents(trim($value))));
    }

    private function submission_filename(string $title, string $identity, string $original): string {
        // Bound the title part so long assignment titles do not exceed filesystem limits.
        $base = mb_strcut($this->submission_name_part($title), 0, 80, 'UTF-8');
        return $base.'_'.$identity.'.'.strtolower(pathinfo($original, PATHINFO_EXTENSION));
    }

    public function assignment_save(): void {
        if (!ouinpo_submissions_user_can_manage()) wp_die('Accès refusé.', '', array('response' => 403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Méthode non autorisée.', '', array('response' => 405));
        check_admin_referer('ouinpo_assignment_save');
        $id = absint($_POST['assignment'] ?? 0);
        if ($id && get_post_type($id) !== self::CPT_ASSIGNMENT) wp_die('Devoir introuvable.');
        $title = trim(sanitize_text_field(wp_unslash($_POST['assignment_title'] ?? '')));
        if ($title === '') wp_die('Le titre du devoir est obligatoire.');
        $groups = array_intersect(array_map('intval', (array) ($_POST['groups'] ?? array())), array_keys($this->get_exo_groups_indexed()));
        $terms = get_terms(array('taxonomy' => self::TAX_CLASS, 'hide_empty' => false, 'fields' => 'ids'));
        $classes = is_wp_error($terms) ? array() : array_intersect(array_map('intval', (array) ($_POST['classes'] ?? array())), array_map('intval', $terms));
        $selected_users = array_map('intval', (array) ($_POST['students'] ?? array()));
        $members = $selected_users;
        foreach ($groups as $group) $members = array_merge($members, $this->get_exo_group_member_ids($group));
        $recipients = array();
        foreach (get_users(array('fields' => 'all')) as $user) {
            if (!user_can($user, \Ouinpo\Suite\Core\Capabilities::SUBMIT_WORK)
                || !user_can($user, \Ouinpo\Suite\Core\Capabilities::UPLOAD_SUBMISSION)) continue;
            $user_classes = array_map('intval', (array) get_user_meta($user->ID, self::USERMETA_CLASS, true));
            if (in_array((int) $user->ID, $members, true) || array_intersect($classes, $user_classes)) $recipients[] = (int) $user->ID;
        }
        if (!$recipients) wp_die('Sélectionnez au moins une classe contenant des élèves ou un élève autorisé à déposer.');
        $post = array('ID' => $id, 'post_type' => self::CPT_ASSIGNMENT, 'post_status' => 'publish',
            'post_title' => $title, 'post_content' => wp_kses_post(wp_unslash($_POST['instructions'] ?? '')),
            'meta_input' => array(self::META_RECIPIENTS => array_values(array_unique($recipients)),
                '_ouinpo_assignment_targets' => array('groups' => array_values($groups), 'classes' => array_values($classes), 'students' => $selected_users)));
        if (array_key_exists('due_date', $_POST)) {
            $due = $this->parse_assignment_deadline($_POST['due_date'], $_POST['due_time'] ?? '');
            if (is_wp_error($due)) wp_die(esc_html($due->get_error_message()), '', array('back_link' => true));
            $post['meta_input'][self::META_DUE_AT] = $due;
        }
        $saved = $this->with_assignment_lock($id, function () use ($post) {
            return $this->save_assignment_with_document($post);
        });
        if (is_wp_error($saved)) wp_die(esc_html($saved->get_error_message()), '', array('back_link' => true));
        wp_safe_redirect($this->assignment_url($saved));
        exit;
    }

    private function save_assignment_with_document(array $post) {
        $id = (int) $post['ID'];
        $upload = isset($_FILES['instruction_file']) && ($_FILES['instruction_file']['error'] ?? null) !== UPLOAD_ERR_NO_FILE;
        $remove = !empty($_POST['remove_instruction_file']);
        if (!$upload && !$remove) return wp_insert_post(wp_slash($post), true);

        // Keep a new assignment private until its file has been validated and stored.
        $draft = !$id;
        if ($draft) {
            $id = wp_insert_post(wp_slash(array('post_type' => self::CPT_ASSIGNMENT, 'post_status' => 'draft', 'post_title' => $post['post_title'])), true);
            if (is_wp_error($id)) return $id;
            $post['ID'] = $id;
        }
        $old = $this->assignment_attachment($id, self::META_INSTRUCTION_FILE);
        $new = 0;
        if ($upload) {
            $new = $this->receive_instruction_file($id);
            if (is_wp_error($new)) {
                if ($draft) wp_delete_post($id, true);
                return $new;
            }
            $post['meta_input'][self::META_INSTRUCTION_FILE] = $new;
        }
        $saved = wp_insert_post(wp_slash($post), true);
        if (!is_wp_error($saved)) {
            if ($remove && !$new) delete_post_meta($id, self::META_INSTRUCTION_FILE);
            if ((int) get_post_meta($id, self::META_INSTRUCTION_FILE, true) !== $new) {
                $saved = new WP_Error('instruction_file', 'Impossible d’enregistrer la pièce jointe aux consignes.');
            }
        }
        if (is_wp_error($saved)) {
            if ($new) wp_delete_attachment($new, true);
            if ($draft) wp_delete_post($id, true);
            return $saved;
        }
        if ($old) wp_delete_attachment($old, true);
        return $saved;
    }

    private function receive_instruction_file(int $id) {
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        return $this->private_handle_upload_as_attachment('instruction_file', 'consignes', $id);
    }

    public function assignments_admin(): void {
        if (!ouinpo_submissions_user_can_manage()) wp_die('Accès refusé.');
        $id = absint($_GET['assignment'] ?? 0);
        $assignment = $id ? get_post($id) : null;
        if ($id && (!$assignment || $assignment->post_type !== self::CPT_ASSIGNMENT)) wp_die('Devoir introuvable.');
        $targets = $id ? (array) get_post_meta($id, '_ouinpo_assignment_targets', true) : array();
        echo '<div class="wrap"><h1>Devoirs et rendus</h1><p><a href="'.esc_url($this->assignment_url()).'">Créer un devoir</a></p><ul>';
        foreach (get_posts(array('post_type' => self::CPT_ASSIGNMENT, 'posts_per_page' => -1)) as $item) {
            echo '<li><a href="'.esc_url($this->assignment_url($item->ID)).'">'.esc_html($item->post_title).'</a>'.esc_html($this->assignment_due_label($this->assignment_due_at($item->ID))).($this->assignment_archived($item->ID) ? ' — Archivé' : '').'</li>';
        }
        echo '</ul>';
        if ($id) {
            $archived = $this->assignment_archived($id);
            echo '<h2>'.esc_html($assignment->post_title).'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('ouinpo_assignment_archive_'.$id);
            echo '<input type="hidden" name="action" value="ouinpo_assignment_archive"><input type="hidden" name="assignment" value="'.esc_attr($id).'">';
            echo '<input type="hidden" name="archive_state" value="'.($archived ? 'reopen' : 'archive').'">';
            echo '<p>'.($archived ? 'Devoir archivé. Les élèves peuvent télécharger leurs rendus.' : 'L’archivage ferme les dépôts et conserve les rendus en lecture seule.').'</p>';
            submit_button($archived ? 'Rouvrir le devoir' : 'Archiver le devoir', 'secondary');
            echo '</form>';
        }
        echo '<h2>'.($id ? 'Modifier le devoir' : 'Nouveau devoir').'</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ouinpo_assignment_save');
        echo '<input type="hidden" name="action" value="ouinpo_assignment_save"><input type="hidden" name="assignment" value="'.esc_attr($id).'">';
        echo '<p><label>Titre du devoir<br><input class="regular-text" name="assignment_title" required value="'.esc_attr($assignment->post_title ?? '').'"></label></p>';
        $due = $this->assignment_due_at($id);
        echo '<p><label>Date limite de rendu (facultative)<br><input type="date" name="due_date" value="'.esc_attr($due ? wp_date('Y-m-d', $due) : '').'"></label> ';
        echo '<label>Heure limite <input type="time" name="due_time" value="'.esc_attr($due ? wp_date('H:i', $due) : '').'"></label></p>';
        echo '<p class="description">Sans heure précisée, la limite est fixée à 23 h 59 ('.esc_html(wp_timezone_string()).'). Après la minute indiquée, les dépôts restent ouverts et les fichiers reçus portent la mention « En retard ».</p>';
        echo '<p><label>Consignes<br><textarea class="large-text" name="instructions" rows="4">'.esc_textarea($assignment->post_content ?? '').'</textarea></label></p>';
        $document = $id ? $this->assignment_instruction_link($id) : '';
        if ($document) {
            echo '<p>'.$document.'<br><label><input type="checkbox" name="remove_instruction_file" value="1"> Retirer le document actuel</label></p>';
        }
        echo '<p><label>'.($document ? 'Remplacer le document de consignes' : 'Joindre un document de consignes (facultatif)').'<br><input type="file" name="instruction_file"></label></p>';
        echo '<fieldset><legend><strong>Classes</strong></legend>';
        foreach ($this->get_exo_groups() as $group) {
            echo '<label><input type="checkbox" name="groups[]" value="'.esc_attr($group->id).'" '.checked(in_array((int) $group->id, $targets['groups'] ?? array(), true), true, false).'> '.esc_html($group->label.' — '.$group->year_slug).'</label><br>';
        }
        $terms = get_terms(array('taxonomy' => self::TAX_CLASS, 'hide_empty' => false));
        foreach (is_wp_error($terms) ? array() : $terms as $term) {
            echo '<label><input type="checkbox" name="classes[]" value="'.esc_attr($term->term_id).'" '.checked(in_array((int) $term->term_id, $targets['classes'] ?? array(), true), true, false).'> '.esc_html($term->name).' (profil)</label><br>';
        }
        echo '</fieldset><p><label>Élèves supplémentaires (sélection multiple)<br><select name="students[]" multiple size="8">';
        foreach (\Ouinpo\Suite\Core\StudentName::getUsers() as $student) {
            if (!user_can($student, \Ouinpo\Suite\Core\Capabilities::SUBMIT_WORK) || !user_can($student, \Ouinpo\Suite\Core\Capabilities::UPLOAD_SUBMISSION)) continue;
            echo '<option value="'.esc_attr($student->ID).'" '.selected(in_array((int) $student->ID, $targets['students'] ?? array(), true), true, false).'>'.esc_html(\Ouinpo\Suite\Core\StudentName::format($student).' ('.$student->user_login.')').'</option>';
        }
        echo '</select></label></p><p>Les destinataires sont enregistrés à la sauvegarde. Enregistrez à nouveau après un changement de classe.</p>';
        submit_button('Enregistrer et affecter');
        echo '</form>';
        if ($id) {
            $submissions = $this->assignment_submissions($id);
            $statuses = $this->assignment_received_statuses($submissions, $due);
            $authors = array_map(function ($post) { return (int) $post->post_author; }, $submissions);
            $recipients = $this->assignment_recipients($id);
            echo '<h2>Rendus du devoir</h2><p>'.count(array_intersect(array_keys($statuses), $recipients)).' / '.count($recipients).' élèves ont rendu leur travail.</p>';
            if ($submissions) {
                $zip = wp_nonce_url(add_query_arg(array('action' => 'ouinpo_assignment_zip', 'assignment' => $id), admin_url('admin-post.php')), 'ouinpo_assignment_zip_'.$id);
                echo '<p><a class="button button-primary" href="'.esc_url($zip).'">Télécharger tous les rendus (ZIP)</a></p>';
            }
            if (isset($_GET['correction_sent'])) echo '<p role="status">Correction PDF mise à disposition de l’élève.</p>';
            echo '<table class="widefat striped"><thead><tr><th>Élève</th><th>Statut</th><th>Rendus</th><th>Correction PDF</th></tr></thead><tbody>';
            $labels = array();
            foreach (array_unique(array_merge($recipients, $authors)) as $user_id) {
                $student = get_userdata($user_id);
                $labels[$user_id] = $student ? \Ouinpo\Suite\Core\StudentName::format($student) : 'Utilisateur supprimé #'.$user_id;
            }
            uksort($labels, static function ($a, $b) use ($labels) {
                return \Ouinpo\Suite\Core\StudentName::compare($labels[$a], $labels[$b]) ?: ($a <=> $b);
            });
            foreach (array_keys($labels) as $user_id) {
                $user = get_userdata($user_id);
                echo '<tr><td>'.esc_html($user ? \Ouinpo\Suite\Core\StudentName::format($user) : 'Utilisateur supprimé #'.$user_id).'</td><td><strong>'.esc_html($statuses[$user_id] ?? 'Non rendu').'</strong></td><td>';
                $found = false;
                foreach ($submissions as $submission) {
                    if ((int) $submission->post_author !== $user_id) continue;
                    $found = true;
                    if (!$this->submission_has_file($submission)) {
                        echo esc_html($submission->post_title).' — Fichier indisponible<br>';
                        continue;
                    }
                    $att = (int) get_post_meta($submission->ID, self::META_SUB_ATTACHMENT, true);
                    $url = add_query_arg(array('ouinpo_download' => $att, 'o_n' => wp_create_nonce('ouinpo_dl_'.$att)), home_url('/'));
                    $uploaded = $this->submission_file_time($submission->ID, $att);
                    echo '<a href="'.esc_url($url).'">'.esc_html($submission->post_title).'</a> — '.esc_html($uploaded ? wp_date('d/m/Y à H:i', $uploaded) : $submission->post_date).$this->submission_late_badge($due, $uploaded).'<br>';
                }
                if (!$found) echo 'Non rendu';
                echo '</td><td id="student-'.esc_attr($user_id).'">';
                if (in_array($user_id, $recipients, true)) {
                    $correction = $this->assignment_correction_link($id, $user_id);
                    echo $correction ?: 'Aucune correction envoyée';
                    echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
                    wp_nonce_field('ouinpo_assignment_correction_'.$id.'_'.$user_id);
                    echo '<input type="hidden" name="action" value="ouinpo_assignment_correction"><input type="hidden" name="assignment" value="'.esc_attr($id).'"><input type="hidden" name="student" value="'.esc_attr($user_id).'">';
                    echo '<p><label>PDF pour '.esc_html($user ? \Ouinpo\Suite\Core\StudentName::format($user) : '#'.$user_id).'<br><input type="file" name="correction_pdf" accept="application/pdf,.pdf" required></label></p><button class="button" type="submit">'.($correction ? 'Remplacer la correction' : 'Envoyer la correction').'</button></form>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table><p>Le ZIP contient les rendus actifs. Un fichier remplacé ou un rendu supprimé par son auteur n’y figure plus.</p>';
        }
        echo '</div>';
    }

    private function process_submission_upload(): string {
        if ($this->submission_upload_message !== null) return $this->submission_upload_message;
        if (!is_user_logged_in() || !current_user_can(\Ouinpo\Suite\Core\Capabilities::SUBMIT_WORK) || !current_user_can(\Ouinpo\Suite\Core\Capabilities::UPLOAD_SUBMISSION)) return '';
        $user_id = get_current_user_id();
        $assignment_id = absint($_POST['ouinpo_assignment'] ?? 0);
        if (!isset($_POST['ouinpo_upload_nonce'])) return '';
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ouinpo_upload_nonce'])), 'ouinpo_upload_submit')) {
            return $this->submission_upload_message = 'Votre session a expiré. Rechargez la page avant de réessayer.';
        }
        $result = $this->with_assignment_lock($assignment_id, function () use ($assignment_id, $user_id) {
            return $this->save_student_upload($assignment_id, $user_id);
        });
        return $this->submission_upload_message = is_wp_error($result) ? $result->get_error_message() : $result;
    }

    private function save_student_upload(int $assignment_id, int $user_id): string {
        if ($assignment_id && !$this->assignment_allowed($assignment_id, $user_id)) return 'Ce devoir ne vous est pas affecté.';
        if ($this->assignment_archived($assignment_id)) return 'Ce devoir est archivé. Les dépôts sont fermés.';
        $identity = $this->submission_identity($user_id, $assignment_id);
        $base = $assignment_id ? get_the_title($assignment_id) : trim(sanitize_text_field(wp_unslash($_POST['ouinpo_title'] ?? '')));
        $title = $assignment_id ? $base.'_'.$identity : $base;
        if ($title === '') return 'Le titre du dépôt est obligatoire.';
        if ($identity === '') return 'Votre classe, votre nom et votre prénom doivent être renseignés dans votre profil. Contactez votre enseignant.';
        if (empty($_FILES['ouinpo_file']['name'])) return 'Veuillez choisir un fichier.';
        $sub_id = wp_insert_post(wp_slash(array('post_type' => self::CPT_SUBMISSION, 'post_title' => $title,
            'post_status' => 'publish', 'post_author' => $user_id)), true);
        if (is_wp_error($sub_id) || !$sub_id) return 'Impossible de créer le dépôt.';
        $attachment = $this->receive_student_file($sub_id, $base, $identity);
        if (is_wp_error($attachment)) {
            wp_delete_post($sub_id, true);
            return $attachment->get_error_message();
        }
        $linked = update_post_meta($sub_id, self::META_SUB_ATTACHMENT, $attachment);
        if ($assignment_id) $linked = update_post_meta($sub_id, self::META_ASSIGNMENT, $assignment_id) && $linked;
        if (!$linked) {
            wp_delete_attachment($attachment, true);
            wp_delete_post($sub_id, true);
            return 'Impossible d’enregistrer le rendu. Veuillez réessayer.';
        }
        $due = $this->assignment_due_at($assignment_id);
        if ($due && $this->submission_is_late($due, $this->submission_file_time($sub_id, $attachment))) {
            return 'Fichier envoyé avec succès. Ce rendu est marqué « En retard ».';
        }
        return 'Fichier envoyé avec succès.';
    }

    private function assignment_upload(): string {
        if (!is_user_logged_in()) return '<div class="ouinpo-box">Vous devez être connecté.</div>';
        if (!current_user_can(\Ouinpo\Suite\Core\Capabilities::SUBMIT_WORK) || !current_user_can(\Ouinpo\Suite\Core\Capabilities::UPLOAD_SUBMISSION)) {
            return '<div class="ouinpo-box">Votre rôle ne permet pas le dépôt de travaux.</div>';
        }
        $message = $this->process_submission_upload();
        $user_id = get_current_user_id();
        $assignment_id = absint($_POST['ouinpo_assignment'] ?? 0);
        $title = trim(sanitize_text_field(wp_unslash($_POST['ouinpo_title'] ?? '')));
        wp_enqueue_script('ouinpo-assignment-upload', OUINPO_SUITE_URL.'assets/js/front/submissions-upload.js', array(), (string) filemtime(dirname(__DIR__, 4).'/assets/js/front/submissions-upload.js'), true);
        ob_start();
        if ($message !== '') echo '<div class="ouinpo-box" role="status">'.esc_html($message).'</div>';
        echo '<form class="ouinpo-box ouinpo-assignment-upload" method="post" enctype="multipart/form-data">';
        echo '<p><label>Travail à rendre<br><select name="ouinpo_assignment"><option value="0">Dépôt libre</option>';
        $assignments = array();
        foreach (get_posts(array('post_type' => self::CPT_ASSIGNMENT, 'post_status' => 'publish', 'posts_per_page' => -1)) as $assignment) {
            if (!$this->assignment_allowed($assignment->ID, $user_id) || $this->assignment_archived($assignment->ID)) continue;
            $assignments[] = $assignment;
            $generated = $assignment->post_title.'_'.$this->submission_identity($user_id, $assignment->ID);
            echo '<option value="'.esc_attr($assignment->ID).'" data-title="'.esc_attr($generated).'" '.selected($assignment_id, $assignment->ID, false).'>'.esc_html($assignment->post_title.' — '.$this->assignment_student_status($assignment->ID, $user_id).$this->assignment_due_label($this->assignment_due_at($assignment->ID))).'</option>';
        }
        echo '</select></label></p><p><label><span data-title-label>Titre (obligatoire pour un dépôt libre)</span><br><input type="text" name="ouinpo_title" class="ouinpo-submissions-full-width" value="'.esc_attr($title).'"></label></p>';
        echo '<p>Pour un devoir affecté, le titre est généré automatiquement : titre du devoir_classe_nom_prenom. Le fichier est renommé avec votre classe, votre nom et votre prénom.</p>';
        echo '<noscript><p>Pour un devoir affecté, laissez le titre vide : il sera généré à l’envoi. Pour un dépôt libre, saisissez un titre.</p></noscript>';
        foreach ($assignments as $assignment) {
            echo '<details><summary>Consignes — '.esc_html($assignment->post_title.$this->assignment_due_label($this->assignment_due_at($assignment->ID))).' <span class="ouinpo-badge">'.$this->assignment_student_status($assignment->ID, $user_id).'</span></summary>'.wpautop(wp_kses_post($assignment->post_content)).$this->assignment_instruction_link($assignment->ID).'</details>';
        }
        echo '<p><label>Votre fichier<br><input type="file" name="ouinpo_file" required></label></p>';
        wp_nonce_field('ouinpo_upload_submit', 'ouinpo_upload_nonce');
        echo '<p><button type="submit">Envoyer</button></p><p class="description">Vos dépôts sont visibles uniquement par vous et les profs/administrateurs.</p></form>';
        return ob_get_clean();
    }

    public function assignment_zip(): void {
        if (!ouinpo_submissions_user_can_manage()) wp_die('Accès refusé.', '', array('response' => 403));
        $id = absint($_GET['assignment'] ?? 0);
        check_admin_referer('ouinpo_assignment_zip_'.$id);
        if (get_post_type($id) !== self::CPT_ASSIGNMENT) wp_die('Devoir introuvable.');
        if (!class_exists('ZipArchive')) wp_die('Le téléchargement groupé nécessite l’extension PHP ZIP sur le serveur.');
        $submissions = $this->assignment_submissions($id);
        if (!$submissions) wp_die('Aucun rendu à télécharger.');
        // System temporary storage, never a public uploads URL.
        $tmp = tempnam(sys_get_temp_dir(), 'ouinpo-rendus-');
        if (!$tmp) wp_die('Impossible de créer l’archive temporaire.');
        register_shutdown_function(static function () use ($tmp) { if (is_file($tmp)) unlink($tmp); });
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) wp_die('Impossible de créer l’archive.');
        foreach ($submissions as $submission) {
            $att = (int) get_post_meta($submission->ID, self::META_SUB_ATTACHMENT, true);
            $file = $att ? get_attached_file($att) : false;
            if (!$this->submission_has_file($submission)) {
                $zip->close();
                wp_die('Un fichier est manquant ou inaccessible. Aucun ZIP incomplet n’a été envoyé.');
            }
            // The submission ID prevents collisions and preserves repeat submissions.
            if (!$zip->addFile($file, $submission->ID.'_'.basename($file))) {
                $zip->close();
                wp_die('Impossible d’ajouter un rendu à l’archive.');
            }
        }
        if (!$zip->close()) wp_die('Impossible de finaliser l’archive.');
        nocache_headers();
        header('Content-Type: application/zip');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="devoir-'.$id.'-rendus.zip"');
        header('Content-Length: '.filesize($tmp));
        readfile($tmp);
        exit;
    }
}
