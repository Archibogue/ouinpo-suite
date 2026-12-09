<?php

defined('ABSPATH') || exit;

trait Ouinpo_Submissions_StudentSubmissions {
    private function student_can_change_submission($post): bool {
        return is_user_logged_in() && $post && $post->post_type === self::CPT_SUBMISSION
            && $post->post_status === 'publish' && (int) $post->post_author === get_current_user_id()
            && current_user_can(\Ouinpo\Suite\Core\Capabilities::SUBMIT_WORK)
            && current_user_can(\Ouinpo\Suite\Core\Capabilities::UPLOAD_SUBMISSION);
    }

    public function student_submission_action(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Méthode non autorisée.', '', array('response' => 405));
        $id = absint($_POST['submission_id'] ?? 0);
        $action = sanitize_key($_POST['action'] ?? '');
        check_admin_referer($action.'_'.$id);
        $result = $this->student_submission_change($id, $action);
        if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()), 'Dépôt non modifié', array('back_link' => true));
        $return = wp_validate_redirect(wp_unslash($_POST['return_to'] ?? ''), home_url('/'));
        wp_safe_redirect(add_query_arg('ouinpo_submission_notice', $result, remove_query_arg('ouinpo_submission_notice', $return)));
        exit;
    }

    /** All mutations recheck ownership; form fields never choose the author or assignment. */
    private function student_submission_change(int $id, string $action) {
        $post = get_post($id);
        if (!$this->student_can_change_submission($post)) return new WP_Error('forbidden', 'Vous ne pouvez modifier ou supprimer que vos propres rendus actifs.');
        $assignment = (int) get_post_meta($id, self::META_ASSIGNMENT, true);
        return $this->with_assignment_lock($assignment, function () use ($id, $action, $assignment) {
            if ($this->assignment_archived($assignment)) return new WP_Error('archived', 'Ce devoir est archivé. Votre rendu est en lecture seule.');
            if ($assignment) clean_post_cache($id);
            return $this->update_student_submission($id, $action, $assignment);
        });
    }

    private function update_student_submission(int $id, string $action, int $assignment) {
        $post = get_post($id);
        if (!$this->student_can_change_submission($post)) return new WP_Error('forbidden', 'Vous ne pouvez modifier ou supprimer que vos propres rendus actifs.');
        $old_title = $post->post_title;
        if (!in_array($action, array('ouinpo_submission_edit', 'ouinpo_submission_delete'), true)) return new WP_Error('action', 'Action invalide.');
        if ($action === 'ouinpo_submission_delete') {
            if (empty($_POST['confirm_delete'])) return new WP_Error('confirmation', 'Confirmez la suppression de ce rendu.');
            // Trash is excluded from student lists, assignment statuses and ZIP downloads.
            $attachment_id = (int) get_post_meta($id, self::META_SUB_ATTACHMENT, true);
            $attachment = get_post($attachment_id);
            $owns_attachment = $attachment && $attachment->post_type === 'attachment' && (int) $attachment->post_parent === $id;
            if (!wp_trash_post($id)) return new WP_Error('delete_failed', 'Impossible de supprimer ce rendu.');
            // WordPress can be configured to delete immediately instead of retaining trash.
            if (!get_post($id) && $owns_attachment) wp_delete_attachment($attachment_id, true);
            return 'deleted';
        }

        if ($assignment && !$this->assignment_allowed($assignment, get_current_user_id())) {
            return new WP_Error('assignment', 'Ce devoir ne vous est plus affecté.');
        }
        $identity = $this->submission_identity(get_current_user_id(), $assignment);
        $title = $assignment ? get_the_title($assignment).'_'.$identity : trim(sanitize_text_field(wp_unslash($_POST['ouinpo_title'] ?? '')));
        if ($title === '') return new WP_Error('title', 'Le titre du dépôt est obligatoire.');
        $has_file = isset($_FILES['ouinpo_file']) && (int) ($_FILES['ouinpo_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (($assignment || $has_file) && $identity === '') return new WP_Error('identity', 'Votre classe, votre nom et votre prénom doivent être renseignés dans votre profil. Contactez votre enseignant.');
        $old_attachment = (int) get_post_meta($id, self::META_SUB_ATTACHMENT, true);
        $new_attachment = 0;
        if ($has_file) {
            $new_attachment = $this->receive_student_file($id, $assignment ? get_the_title($assignment) : $title, $identity);
            if (is_wp_error($new_attachment)) return $new_attachment;
        } elseif (!$this->submission_has_file($post)) {
            return new WP_Error('missing_file', 'Veuillez choisir un fichier pour ce rendu.');
        }
        // Keep the old attachment until both the new upload and post update succeed.
        $updated = wp_update_post(wp_slash(array('ID' => $id, 'post_title' => $title)), true);
        if (is_wp_error($updated) || !$updated) {
            if ($new_attachment) wp_delete_attachment($new_attachment, true);
            return new WP_Error('update_failed', 'Impossible de modifier le rendu. Le fichier précédent est conservé.');
        }
        if ($new_attachment) {
            if (!update_post_meta($id, self::META_SUB_ATTACHMENT, $new_attachment)) {
                wp_update_post(wp_slash(array('ID' => $id, 'post_title' => $old_title)));
                wp_delete_attachment($new_attachment, true);
                return new WP_Error('update_failed', 'Impossible de remplacer le fichier. Le fichier précédent est conservé.');
            }
            $old = get_post($old_attachment);
            if ($old && $old->post_type === 'attachment' && (int) $old->post_parent === $id) wp_delete_attachment($old_attachment, true);
        }
        return 'updated';
    }

    protected function receive_student_file(int $id, string $title, string $identity) {
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $validated = $this->validate_private_upload_file('ouinpo_file');
        if (is_wp_error($validated)) return $validated;
        $_FILES['ouinpo_file']['name'] = $this->submission_filename($title, $identity, $validated);
        return $this->private_handle_upload_as_attachment('ouinpo_file', 'submissions', $id);
    }

    private function student_submissions(): string {
        if (!is_user_logged_in()) return '<div class="ouinpo-box">Vous devez être connecté.</div>';
        $posts = get_posts(array('post_type' => self::CPT_SUBMISSION, 'post_status' => 'publish',
            'author' => get_current_user_id(), 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC'));
        ob_start();
        echo '<div class="ouinpo-box"><h3>Mes dépôts</h3>';
        echo '<ul class="ouinpo-list">';
        $archived = array();
        foreach (get_posts(array('post_type' => self::CPT_ASSIGNMENT, 'post_status' => 'publish', 'posts_per_page' => -1)) as $assignment) {
            if (!$this->assignment_allowed($assignment->ID, get_current_user_id())) continue;
            if ($this->assignment_archived($assignment->ID)) {
                $archived[] = $assignment;
                continue;
            }
            echo '<li>'.esc_html($assignment->post_title.$this->assignment_due_label($this->assignment_due_at($assignment->ID))).' <span class="ouinpo-badge">'.$this->assignment_student_status($assignment->ID, get_current_user_id()).'</span> '.$this->assignment_instruction_link($assignment->ID).' '.$this->assignment_correction_link($assignment->ID, get_current_user_id()).'</li>';
        }
        echo '</ul>';
        if ($archived) {
            echo '<details><summary>Devoirs archivés</summary><ul class="ouinpo-list">';
            foreach ($archived as $assignment) {
                echo '<li><strong>'.esc_html($assignment->post_title).'</strong>'.esc_html($this->assignment_due_label($this->assignment_due_at($assignment->ID))).wpautop(wp_kses_post($assignment->post_content))
                    .$this->assignment_instruction_link($assignment->ID).' '.$this->assignment_correction_link($assignment->ID, get_current_user_id()).'</li>';
            }
            echo '</ul></details>';
        }
        $notice = sanitize_key($_GET['ouinpo_submission_notice'] ?? '');
        if ($notice === 'updated') echo '<p role="status">Rendu modifié avec succès.</p>';
        if ($notice === 'deleted') echo '<p role="status">Rendu supprimé. Le statut du devoir a été recalculé.</p>';
        if (!$posts) echo '<p>Aucun fichier envoyé pour le moment.</p>';
        echo '<ul class="ouinpo-list">';
        foreach ($posts as $post) {
            $att = (int) get_post_meta($post->ID, self::META_SUB_ATTACHMENT, true);
            $assignment = (int) get_post_meta($post->ID, self::META_ASSIGNMENT, true);
            $uploaded = $this->submission_file_time($post->ID, $att);
            echo '<li><strong>'.esc_html($post->post_title).'</strong> <span class="ouinpo-badge">'.esc_html($uploaded ? wp_date('d/m/Y à H:i', $uploaded) : get_the_date('', $post)).'</span>';
            if ($this->submission_has_file($post)) {
                $url = add_query_arg(array('ouinpo_download' => $att, 'o_n' => wp_create_nonce('ouinpo_dl_'.$att)), home_url('/'));
                echo $this->submission_late_badge($this->assignment_due_at($assignment), $uploaded).' — <a href="'.esc_url($url).'">Télécharger</a>';
            } else echo ' — Fichier indisponible';
            if ($this->assignment_archived($assignment)) {
                echo ' <span class="ouinpo-badge">Devoir archivé · Lecture seule</span>';
            } elseif ($this->student_can_change_submission($post)) {
                echo '<details class="ouinpo-submission-edit"><summary>Modifier ce rendu</summary><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
                $this->student_submission_fields('ouinpo_submission_edit', $post->ID);
                echo '<p><label>'.($assignment ? 'Titre généré automatiquement' : 'Titre (obligatoire)').'<br><input class="ouinpo-submissions-full-width" name="ouinpo_title" value="'.esc_attr($post->post_title).'"'.($assignment ? ' readonly' : ' required').'></label></p>';
                if ($assignment) echo '<p>Le titre et le devoir associé sont définis automatiquement.</p>';
                echo '<p><label>Remplacer le fichier<br><input type="file" name="ouinpo_file"></label><br>Laissez vide pour conserver le fichier actuel.</p><p><button type="submit">Enregistrer les modifications</button></p></form></details>';
                echo '<details class="ouinpo-submission-delete"><summary>Supprimer ce rendu</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                $this->student_submission_fields('ouinpo_submission_delete', $post->ID);
                echo '<p><label><input type="checkbox" name="confirm_delete" value="1" required> Je confirme la suppression de ce rendu.</label></p><p><button type="submit">Supprimer le rendu</button></p></form></details>';
            }
            echo '</li>';
        }
        echo '</ul></div>';
        return ob_get_clean();
    }

    private function student_submission_fields(string $action, int $id): void {
        wp_nonce_field($action.'_'.$id);
        echo '<input type="hidden" name="action" value="'.esc_attr($action).'">';
        echo '<input type="hidden" name="submission_id" value="'.esc_attr($id).'">';
        echo '<input type="hidden" name="return_to" value="'.esc_attr(get_permalink()).'">';
    }
}
