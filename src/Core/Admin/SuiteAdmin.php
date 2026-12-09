<?php

namespace Ouinpo\Suite\Core\Admin;

use Ouinpo\Suite\Core\Bootstrap;
use Ouinpo\Suite\Core\Assets;
use Ouinpo\Suite\Core\AiSettings;
use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\ModuleSettings;
use Ouinpo\Suite\Core\PedagogicalPackImporter;

if (!defined('ABSPATH')) {
    exit;
}

final class SuiteAdmin
{
    public const ROOT_SLUG = 'ouinpo-suite';
    private const OPTION_BO_DOMAINS = 'ouinpo_suite_bo_domains';

    public static function init(): void
    {
        if (!defined('OUINPO_SUITE_ADMIN_SLUG')) {
            define('OUINPO_SUITE_ADMIN_SLUG', self::ROOT_SLUG);
        }

        add_action('admin_menu', [self::class, 'registerRootMenu'], 5);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminStyles']);
        add_action('admin_head', [self::class, 'adminStyles']);
    }

    public static function enqueueAdminStyles(string $hook = ''): void
    {
        $page = isset($_GET['page'])
            ? sanitize_key(wp_unslash((string) $_GET['page']))
            : '';

        if ($page !== self::ROOT_SLUG && strpos($page, self::ROOT_SLUG . '-') !== 0) {
            return;
        }

        Assets::enqueueStyle(
            'ouinpo-suite-admin',
            'assets/css/admin/suite-admin.css'
        );

        Assets::enqueueScript(
            'ouinpo-suite-admin-js',
            'assets/js/admin/suite-admin.js'
        );
    }

    public static function registerRootMenu(): void
    {
        add_menu_page(
            'OuInPo Suite',
            'OuInPo Suite',
            Capabilities::MANAGE_SUITE,
            self::ROOT_SLUG,
            [self::class, 'renderDashboard'],
            'dashicons-screenoptions',
            55
        );

        add_submenu_page(
            self::ROOT_SLUG,
            'Tableau de bord',
            'Tableau de bord',
            Capabilities::MANAGE_SUITE,
            self::ROOT_SLUG,
            [self::class, 'renderDashboard']
        );

        add_submenu_page(
            self::ROOT_SLUG,
            'Première configuration',
            'Première configuration',
            Capabilities::MANAGE_SETTINGS,
            'ouinpo-suite-first-setup',
            [self::class, 'renderFirstSetup']
        );

        add_submenu_page(
            self::ROOT_SLUG,
            'Préparer',
            'Préparer',
            Capabilities::MANAGE_EXERCISES,
            'ouinpo-suite-contents',
            [self::class, 'renderContentsHub']
        );

        if (ModuleSettings::isEnabled('flashcards')) {
            add_submenu_page(
                self::ROOT_SLUG,
                'Révisions',
                'Révisions',
                Capabilities::MANAGE_EXERCISES,
                'ouinpo-suite-revisions',
                [self::class, 'renderRevisionsHub']
            );
        }

        add_submenu_page(
            self::ROOT_SLUG,
            'Évaluations',
            'Évaluations',
            Capabilities::MANAGE_ASSESSMENTS,
            'ouinpo-suite-evaluations',
            [self::class, 'renderEvaluationsHub']
        );

        add_submenu_page(
            self::ROOT_SLUG,
            'Suivre',
            'Suivre',
            Capabilities::MANAGE_CLASSES,
            'ouinpo-suite-classes',
            [self::class, 'renderClassesHub']
        );

        add_submenu_page(
            self::ROOT_SLUG,
            'Référentiel BO',
            'Référentiel BO',
            Capabilities::MANAGE_COMPETENCIES,
            'ouinpo-suite-referentiel',
            [self::class, 'renderReferentielHub']
        );

        add_submenu_page(
            null,
            'Badges',
            'Badges',
            Capabilities::MANAGE_BADGES,
            'ouinpo-suite-badges',
            [self::class, 'renderBadgesHub']
        );

        if (self::hasAiOrPathModule()) {
            add_submenu_page(
                self::ROOT_SLUG,
                'IA & parcours',
                'IA & parcours',
                Capabilities::MANAGE_AI,
                'ouinpo-suite-ai',
                [self::class, 'renderAiHub']
            );
        }

        add_submenu_page(
            self::ROOT_SLUG,
            'Réglages',
            'Réglages',
            Capabilities::MANAGE_SETTINGS,
            'ouinpo-suite-settings',
            [self::class, 'renderSettingsHub']
        );
    }

    public static function adminStyles(): void
    {
    }

    private static function hasAiOrPathModule(): bool
    {
        return ModuleSettings::isEnabled('segfault')
            || ModuleSettings::isEnabled('gate')
            || ModuleSettings::isEnabled('rechtext')
            || ModuleSettings::isEnabled('projects');
    }

    private static function mainTabs(): array
    {
        $tabs = [
            self::ROOT_SLUG              => 'Tableau de bord',
            'ouinpo-suite-first-setup'   => 'Première configuration',
            'ouinpo-suite-contents'      => 'Préparer',
        ];

        if (ModuleSettings::isEnabled('flashcards')) {
            $tabs['ouinpo-suite-revisions'] = 'Révisions';
        }

        $tabs['ouinpo-suite-evaluations'] = 'Évaluations';
        $tabs['ouinpo-suite-classes'] = 'Suivre';
        $tabs['ouinpo-suite-referentiel'] = 'Référentiel BO';

        if (self::hasAiOrPathModule()) {
            $tabs['ouinpo-suite-ai'] = 'IA & parcours';
        }

        $tabs['ouinpo-suite-settings'] = 'Réglages';

        return $tabs;
    }

    private static function pageIntro(string $title, string $text): void
    {
        ?>
        <div class="wrap ouinpo-suite-wrap">
            <h1><?php echo esc_html($title); ?></h1>
            <p class="ouinpo-suite-muted"><?php echo esc_html($text); ?></p>
        <?php
    }

    private static function endPage(): void
    {
        echo '</div>';
    }

    private static function tabs(array $tabs, string $current): void
    {
        echo '<nav class="nav-tab-wrapper" aria-label="Rubriques de la Suite">';

        foreach ($tabs as $slug => $label) {
            $class = ($slug === $current) ? ' nav-tab-active' : '';
            echo '<a class="nav-tab' . esc_attr($class) . '"' . ($slug === $current ? ' aria-current="page"' : '') . ' href="' . esc_url(admin_url('admin.php?page=' . $slug)) . '">'
                . esc_html($label) . '</a>';
        }

        echo '</nav>';
    }

    private static function currentTab(string $default = 'catalogue'): string
    {
        $tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : $default;
        return $tab !== '' ? $tab : $default;
    }

    private static function isImportablePedagogicalPack(string $path): bool
    {
        if (!is_readable($path) || !str_ends_with($path, '.json')) {
            return false;
        }

        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return false;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return false;
        }

        $pack = $data['pack'] ?? null;

        return (string) ($data['schema_version'] ?? '') === '1.0'
            && is_array($pack)
            && trim((string) ($pack['slug'] ?? '')) !== ''
            && trim((string) ($pack['title'] ?? '')) !== '';
    }

    private static function subTabs(string $page, array $tabs, string $current): void
    {
        if (empty($tabs)) {
            return;
        }

        echo '<nav class="nav-tab-wrapper ouinpo-suite-tabs" aria-label="Sections de la rubrique">';

        foreach ($tabs as $slug => $label) {
            $class = ($slug === $current) ? ' nav-tab-active' : '';
            $url = add_query_arg([
                'page' => $page,
                'tab'  => $slug,
            ], admin_url('admin.php'));

            echo '<a class="nav-tab' . esc_attr($class) . '"' . ($slug === $current ? ' aria-current="page"' : '') . ' href="' . esc_url($url) . '">'
                . esc_html($label) . '</a>';
        }

        echo '</nav>';
    }

    private static function metricCard(string $title, string $value, string $caption = '', ?string $url = null): void
    {
        ?>
        <div class="card ouinpo-suite-card">
            <h2 class="ouinpo-suite-card-title"><?php echo esc_html($title); ?></h2>
            <div class="ouinpo-suite-metric-value">
                <?php echo esc_html($value); ?>
            </div>
            <?php if ($caption !== ''): ?>
                <p class="ouinpo-suite-muted ouinpo-suite-card-caption"><?php echo esc_html($caption); ?></p>
            <?php endif; ?>
            <?php if ($url): ?>
                <p class="ouinpo-suite-no-margin">
                    <a class="button button-secondary" href="<?php echo esc_url($url); ?>">Voir</a>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function quickAction(string $title, string $text, string $url): void
    {
        ?>
        <div class="card ouinpo-suite-card">
            <h3 class="ouinpo-suite-card-title"><?php echo esc_html($title); ?></h3>
            <p><?php echo esc_html($text); ?></p>
            <p class="ouinpo-suite-bottomless">
                <a class="button button-primary" href="<?php echo esc_url($url); ?>">Ouvrir</a>
            </p>
        </div>
        <?php
    }

    private static function statusBadge(bool $ok, string $okLabel = 'OK', string $koLabel = 'À vérifier'): void
    {
        $label  = $ok ? $okLabel : $koLabel;
        $class = $ok ? 'ouinpo-suite-status ouinpo-suite-status--ok' : 'ouinpo-suite-status ouinpo-suite-status--warning';

        echo '<span class="' . esc_attr($class) . '">'
            . esc_html($label)
            . '</span>';
    }

    private static function tableExists(string $table): bool
    {
        global $wpdb;

        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $found === $table;
    }

    private static function safeTableCount(string $table, string $where = '1=1'): ?int
    {
        global $wpdb;

        if (!self::tableExists($table)) {
            return null;
        }

        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $value = $wpdb->get_var($sql);

        return ($value === null) ? null : (int) $value;
    }

    private static function recentPosts(string $postType, int $limit = 5): array
    {
        if (!post_type_exists($postType)) {
            return [];
        }

        $posts = get_posts([
            'post_type'      => $postType,
            'post_status'    => 'any',
            'posts_per_page' => $limit,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        return is_array($posts) ? $posts : [];
    }

    private static function renderRecentPostsPanel(string $title, string $postType, string $listUrl): void
    {
        $posts = self::recentPosts($postType, 5);
        ?>
        <div class="card ouinpo-suite-card">
            <h2 class="ouinpo-suite-card-title"><?php echo esc_html($title); ?></h2>

            <?php if (!$posts): ?>
                <div class="ouinpo-suite-empty">Aucun élément récent.</div>
            <?php else: ?>
                <ul class="ouinpo-suite-list">
                    <?php foreach ($posts as $post): ?>
                        <li class="ouinpo-suite-list-item">
                            <a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>">
                                <?php echo esc_html(get_the_title($post->ID) ?: '(sans titre)'); ?>
                            </a>
                            <br>
                            <span class="ouinpo-suite-muted">
                                <?php echo esc_html(get_the_date('d/m/Y H:i', $post->ID)); ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <p class="ouinpo-suite-bottomless">
                <a class="button button-secondary" href="<?php echo esc_url($listUrl); ?>">Voir tout</a>
            </p>
        </div>
        <?php
    }

    public static function renderFirstSetup(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            wp_die('Accès refusé.');
        }

        self::pageIntro(
            'Première configuration',
            'Checklist prudente pour préparer une installation OuInPo Suite avant usage avec des collègues ou des élèves.'
        );
        self::tabs(self::mainTabs(), 'ouinpo-suite-first-setup');

        $modules = [
            'exercises' => 'Exercices',
            'flashcards' => 'Flashcards',
            'gate' => 'Gate',
            'segfault' => 'SegFault / IA',
            'submissions' => 'Submissions',
            'projects' => 'SPOPI Projects',
            'internships' => 'Suivi des stages',
            'ticket_simulator' => 'PataDesk',
            'sql_lab' => 'Ouinpo SQL Lab',
            'rechtext' => 'RechText',
            'meta' => 'Meta',
        ];
        ?>
        <div class="ouinpo-suite-grid ouinpo-suite-grid-spaced">
            <div class="card ouinpo-suite-card">
                <h2 class="ouinpo-suite-card-title">Modules principaux</h2>
                <table class="widefat striped"><tbody>
                    <?php foreach ($modules as $id => $label): ?>
                        <tr>
                            <th><?php echo esc_html($label); ?></th>
                            <td><?php self::statusBadge(ModuleSettings::isEnabled($id), 'Actif', 'Inactif'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody></table>
            </div>
            <div class="card ouinpo-suite-card">
                <h2 class="ouinpo-suite-card-title">Checklist de première installation</h2>
                <ul class="ouinpo-suite-disc-list">
                    <li>Créer ou réparer les pages publiques nécessaires.</li>
                    <li>Importer le pack démo minimal <code>packs/ouinpo-pack-demo-minimal.json</code> pour un test rapide, ou importer <code>packs/ouinpo-pack-referentiel-snt-nsi.json</code>, puis <code>packs/ouinpo-pack-flashcards-nsi.json</code> et <code>packs/ouinpo-pack-exercices-site-origine.json</code> pour une installation professeur.</li>
                    <li>Vérifier que l'IA reste désactivée tant qu'aucun fournisseur n'est configuré.</li>
                    <li>Contrôler les rôles enseignant et élève avant de créer les comptes.</li>
                    <li>Lancer le diagnostic final avant partage.</li>
                </ul>
            </div>
        </div>
        <div class="ouinpo-suite-grid ouinpo-suite-grid-spaced">
            <?php
            self::quickAction(
                'Pages & shortcodes',
                'Créer les pages manquantes ou ajouter les shortcodes attendus.',
                admin_url('admin.php?page=ouinpo-suite-settings&tab=pages')
            );
            self::quickAction(
                'Import pédagogique',
                'Importer le pack démo minimal pour un test rapide, ou le référentiel, puis les flashcards et les exercices pour une installation professeur.',
                admin_url('admin.php?page=ouinpo-suite-settings&tab=import')
            );
            self::quickAction(
                'Réglages IA',
                'Vérifier que l\'IA est désactivée ou configurer explicitement Albert/OpenAI.',
                admin_url('admin.php?page=ouinpo-suite-settings&tab=ai')
            );
            self::quickAction(
                'Rôles et droits',
                'Vérifier les capacités attribuées aux enseignants et aux élèves.',
                admin_url('admin.php?page=ouinpo-suite-settings&tab=rights')
            );
            self::quickAction(
                'Diagnostic',
                'Vérifier les tables, options sensibles et données à ne pas exporter.',
                admin_url('admin.php?page=ouinpo-suite-settings&tab=diagnostic')
            );
            ?>
        </div>
        <?php
        self::endPage();
    }

    private static function dashboardStats(): array
    {
        global $wpdb;

        $t_exercises   = $wpdb->prefix . 'ouin_exo_exercises';
        $t_groups      = $wpdb->prefix . 'ouin_exo_groups';
        $t_members     = $wpdb->prefix . 'ouin_exo_group_members';
        $t_paths       = $wpdb->prefix . 'ouin_sf_paths';
        $t_suggestions = $wpdb->prefix . 'ouin_sf_suggestions';
        $t_progress    = $wpdb->prefix . 'ouinpo_progress';

        $submissionTotal = 0;
        $resourceTotal   = 0;
        $submission7d    = 0;

        if (ModuleSettings::isEnabled('submissions') && post_type_exists('ouinpo_submission')) {
            $c = wp_count_posts('ouinpo_submission');

            if ($c) {
                foreach (get_object_vars($c) as $n) {
                    $submissionTotal += (int) $n;
                }
            }

            $submission7d = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(ID)
                 FROM {$wpdb->posts}
                 WHERE post_type = %s
                   AND post_status NOT IN ('trash','auto-draft')
                   AND post_date_gmt >= %s",
                'ouinpo_submission',
                gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)
            ));
        }

        if (ModuleSettings::isEnabled('submissions') && post_type_exists('ouinpo_resource')) {
            $c = wp_count_posts('ouinpo_resource');

            if ($c) {
                foreach (get_object_vars($c) as $n) {
                    $resourceTotal += (int) $n;
                }
            }
        }

        return [
            'exercises_total'   => self::safeTableCount($t_exercises),
            'exercises_active'  => self::safeTableCount($t_exercises, 'is_active = 1'),
            'groups_total'      => self::safeTableCount($t_groups),
            'members_total'     => self::safeTableCount($t_members),
            'paths_active'      => ModuleSettings::isEnabled('segfault') ? self::safeTableCount($t_paths, 'is_active = 1') : null,
            'suggestions_total' => ModuleSettings::isEnabled('segfault') ? self::safeTableCount($t_suggestions) : null,
            'gate_progress'     => ModuleSettings::isEnabled('gate') ? self::safeTableCount($t_progress) : null,
            'submissions_total' => $submissionTotal,
            'submissions_7d'    => $submission7d,
            'resources_total'   => $resourceTotal,
        ];
    }

    public static function renderDashboard(): void
    {
        $stats = self::dashboardStats();

        self::pageIntro('OuInPo Suite', 'Vue d’ensemble de la suite et accès rapides aux actions les plus utiles.');
        self::tabs(self::mainTabs(), self::ROOT_SLUG);
        ?>

        <h2 class="ouinpo-suite-section">Vue d’ensemble</h2>
        <div class="ouinpo-suite-grid-compact">
            <?php
            self::metricCard(
                'Exercices',
                ($stats['exercises_total'] !== null ? number_format_i18n($stats['exercises_total']) : '—'),
                ($stats['exercises_active'] !== null ? number_format_i18n($stats['exercises_active']) . ' actifs' : 'table non disponible'),
                admin_url('admin.php?page=ouinpo-suite-contents')
            );

            self::metricCard(
                'Suivre',
                ($stats['groups_total'] !== null ? number_format_i18n($stats['groups_total']) : '—'),
                ($stats['members_total'] !== null ? number_format_i18n($stats['members_total']) . ' affectations' : 'groupes ou affectations indisponibles'),
                admin_url('admin.php?page=ouinpo-suite-classes')
            );

            if (ModuleSettings::isEnabled('submissions')) {
                self::metricCard(
                    'Dépôts élèves',
                    number_format_i18n((int) $stats['submissions_total']),
                    number_format_i18n((int) $stats['submissions_7d']) . ' sur 7 jours',
                    admin_url('edit.php?post_type=ouinpo_submission')
                );
            }

            if (self::hasAiOrPathModule()) {
                self::metricCard(
                    'IA & parcours',
                    ($stats['suggestions_total'] !== null ? number_format_i18n($stats['suggestions_total']) : '—'),
                    'suggestions' . ($stats['paths_active'] !== null ? ' · ' . number_format_i18n($stats['paths_active']) . ' parcours actifs' : ''),
                    admin_url('admin.php?page=ouinpo-suite-ai')
                );
            }
            ?>
        </div>

        <h2 class="ouinpo-suite-section">Actions rapides</h2>
        <div class="ouinpo-suite-grid">
            <?php
            self::quickAction(
                'Préparer les contenus',
                'Accéder aux exercices, annales, sujets pratiques, flashcards et imports.',
                admin_url('admin.php?page=ouinpo-suite-contents')
            );

            self::quickAction(
                'Devoirs surveillés',
                'Gérer les DS et évaluations.',
                admin_url('admin.php?page=ouinpo-suite-evaluations')
            );

            if (Capabilities::can(Capabilities::MANAGE_CLASSES)) {
                self::quickAction(
                    'Suivre les élèves',
                    'Organiser les classes, affectations, dépôts, compétences et badges.',
                    admin_url('admin.php?page=ouinpo-suite-classes')
                );
            }

            if (Capabilities::can(Capabilities::MANAGE_AI) && self::hasAiOrPathModule()) {
                self::quickAction(
                    'IA & parcours',
                    'Configurer les assistants, les parcours et l’indexation.',
                    admin_url('admin.php?page=ouinpo-suite-ai')
                );
            }
            ?>
        </div>

        <?php if (ModuleSettings::isEnabled('submissions')): ?>
            <h2 class="ouinpo-suite-section">Activité récente</h2>
            <div class="ouinpo-suite-grid-wide">
                <?php
                self::renderRecentPostsPanel(
                    'Derniers dépôts élèves',
                    'ouinpo_submission',
                    admin_url('edit.php?post_type=ouinpo_submission')
                );

                self::renderRecentPostsPanel(
                    'Dernières ressources prof',
                    'ouinpo_resource',
                    admin_url('edit.php?post_type=ouinpo_resource')
                );
                ?>
            </div>
        <?php endif; ?>

        <?php
        self::endPage();
    }

    public static function renderContentsHub(): void
    {
        $tab   = self::currentTab('exercices');
        $stats = self::dashboardStats();

        self::pageIntro('Préparer', 'Exercices, annales, sujets pratiques, flashcards, imports et paramètres des contenus pédagogiques.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-contents');

        $contentTabs = [
            'exercices' => 'Exercices',
            'ecrits'    => 'Annales écrites',
            'pratiques' => 'Sujets pratiques',
        ];

        if (ModuleSettings::isEnabled('flashcards')) {
            $contentTabs['flashcards'] = 'Flashcards';
        }

        $contentTabs['parcours'] = 'Parcours';
        $contentTabs['import'] = 'Import';
        $contentTabs['options'] = 'Options';

        if (!isset($contentTabs[$tab])) {
            $tab = 'exercices';
        }

        self::subTabs('ouinpo-suite-contents', $contentTabs, $tab);

        if ($tab === 'exercices') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Exercices',
                    ($stats['exercises_total'] !== null ? number_format_i18n($stats['exercises_total']) : '—'),
                    ($stats['exercises_active'] !== null ? number_format_i18n($stats['exercises_active']) . ' actifs' : 'table non disponible'),
                    admin_url('admin.php?page=ouinpo-exercices')
                );

                self::quickAction(
                    'Exercices',
                    'Créer, modifier et organiser les exercices du catalogue.',
                    admin_url('admin.php?page=ouinpo-exercices')
                );

                self::quickAction(
                    'Creer avec l IA',
                    'Generer un exercice avec l assistant IA du catalogue.',
                    admin_url('admin.php?page=ouinpo-ai-exercise-builder')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'ecrits') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Annales écrites',
                    'Gérer les annales écrites, leurs fichiers, exercices et questions.',
                    admin_url('admin.php?page=ouinpo-written-subjects')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'pratiques') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Sujets pratiques',
                    'Gérer les sujets pratiques et leurs appels.',
                    admin_url('admin.php?page=ouinpo-practical-subjects')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'flashcards' && ModuleSettings::isEnabled('flashcards')) {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Flashcards',
                    'Créer les paquets, modifier les cartes et préparer les révisions.',
                    admin_url('admin.php?page=ouinpo-flashcards')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'parcours') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_COMPETENCIES)) {
                    self::quickAction(
                        'Parcours',
                        'Creer, gerer et affecter les parcours d entrainement.',
                        admin_url('admin.php?page=ouinpo-paths')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Parcours</h3>
                        <p>La gestion des parcours est reservee aux profils autorises.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'import') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Import',
                    'Importer des exercices, annales, sujets ou contenus pédagogiques.',
                    admin_url('admin.php?page=ouinpo-import-exercises')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'options') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
                    self::quickAction(
                        'Options',
                        'Configurer les réglages du module Exercices.',
                        admin_url('admin.php?page=ouinpo-exercises-settings')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Options</h3>
                        <p>Ces réglages sont réservés aux administrateurs.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        }

        self::endPage();
    }

    public static function renderRevisionsHub(): void
    {
        if (!ModuleSettings::isEnabled('flashcards')) {
            wp_safe_redirect(admin_url('admin.php?page=' . self::ROOT_SLUG));
            exit;
        }

        global $wpdb;

        $tab = self::currentTab('flashcards');

        $tDecks = $wpdb->prefix . 'ouin_fc_decks';
        $tCards = $wpdb->prefix . 'ouin_fc_cards';

        $decksCount = self::safeTableCount($tDecks);
        $cardsCount = self::safeTableCount($tCards);

        self::pageIntro('Révisions', 'Flashcards, paquets de cartes et mémorisation active.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-revisions');

        self::subTabs('ouinpo-suite-revisions', [
            'flashcards' => 'Flashcards',
            'import'     => 'Import',
        ], $tab);

        if ($tab === 'flashcards') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Paquets de cartes',
                    ($decksCount !== null ? number_format_i18n($decksCount) : '—'),
                    $decksCount !== null ? 'paquets enregistrés' : 'table non disponible',
                    Capabilities::can(Capabilities::MANAGE_EXERCISES) ? admin_url('admin.php?page=ouinpo-flashcards&tab=decks') : null
                );

                self::metricCard(
                    'Cartes',
                    ($cardsCount !== null ? number_format_i18n($cardsCount) : '—'),
                    $cardsCount !== null ? 'cartes enregistrées' : 'table non disponible',
                    Capabilities::can(Capabilities::MANAGE_EXERCISES) ? admin_url('admin.php?page=ouinpo-flashcards&tab=cards') : null
                );

                if (Capabilities::can(Capabilities::MANAGE_EXERCISES)) {
                    self::quickAction(
                        'Gérer les flashcards',
                        'Créer les paquets, modifier les cartes et préparer les révisions.',
                        admin_url('admin.php?page=ouinpo-flashcards')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Flashcards</h3>
                        <p>La gestion des flashcards est réservée aux administrateurs.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'import') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_EXERCISES)) {
                    self::quickAction(
                        'Importer des cartes',
                        'Importer des flashcards dans un paquet existant.',
                        admin_url('admin.php?page=ouinpo-flashcards&tab=import')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Import</h3>
                        <p>Import réservé aux administrateurs.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        }

        self::endPage();
    }

    public static function renderClassesHub(): void
    {
        $tab   = self::currentTab('classes');
        $stats = self::dashboardStats();

        self::pageIntro('Suivre', 'Organisation des classes, affectations, productions, compétences et badges des élèves.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-classes');

        $classTabs = [
            'classes'      => 'Classes',
            'affectations' => 'Affectations',
        ];

        if (ModuleSettings::isEnabled('submissions')) {
            $classTabs['depots'] = 'Dépôts';
            $classTabs['ressources'] = 'Ressources';
        }

        $classTabs['competences'] = 'Compétences';
        $classTabs['badges'] = 'Badges';

        if (!isset($classTabs[$tab])) {
            $tab = 'classes';
        }

        self::subTabs('ouinpo-suite-classes', $classTabs, $tab);

        if ($tab === 'classes') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Classes',
                    ($stats['groups_total'] !== null ? number_format_i18n($stats['groups_total']) : '—'),
                    ($stats['members_total'] !== null ? number_format_i18n($stats['members_total']) . ' affectations' : 'indisponible'),
                    Capabilities::can(Capabilities::MANAGE_CLASSES) ? admin_url('admin.php?page=ouinpo-groups') : null
                );

                if (Capabilities::can(Capabilities::MANAGE_CLASSES)) {
                    self::quickAction(
                        'Classes',
                        'Créer, modifier et organiser les groupes.',
                        admin_url('admin.php?page=ouinpo-groups')
                    );

                    self::quickAction(
                        'Niveaux scolaires',
                        'Créer ou modifier les niveaux utilisés par les classes et les contenus.',
                        admin_url('admin.php?page=ouinpo-levels')
                    );

                    self::quickAction(
                        'Cycles pedagogiques',
                        'Gerer les cycles et periodes pedagogiques de suivi.',
                        admin_url('admin.php?page=ouinpo-cycles')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Groupes</h3>
                        <p>La gestion des groupes est réservée aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'affectations') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Affectations',
                    ($stats['members_total'] !== null ? number_format_i18n($stats['members_total']) : '—'),
                    'élèves liés à des classes',
                    Capabilities::can(Capabilities::MANAGE_CLASSES) ? admin_url('admin.php?page=ouinpo-assignments') : null
                );

                if (Capabilities::can(Capabilities::MANAGE_CLASSES)) {
                    self::quickAction(
                        'Affectations',
                        'Associer les élèves aux classes.',
                        admin_url('admin.php?page=ouinpo-assignments')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Affectations</h3>
                        <p>La gestion des affectations est réservée aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'depots' && ModuleSettings::isEnabled('submissions')) {
            ?>
            <div class="ouinpo-suite-grid-wide">
                <?php
                self::metricCard(
                    'Dépôts élèves',
                    number_format_i18n((int) $stats['submissions_total']),
                    number_format_i18n((int) $stats['submissions_7d']) . ' sur 7 jours',
                    admin_url('edit.php?post_type=ouinpo_submission')
                );

                self::quickAction(
                    'Dépôts',
                    'Accéder à la liste complète des travaux déposés.',
                    admin_url('edit.php?post_type=ouinpo_submission')
                );

                self::quickAction(
                    'Devoirs et rendus',
                    'Affecter un devoir, suivre les rendus et télécharger tous les fichiers en ZIP.',
                    admin_url('admin.php?page=ouinpo-submission-assignments')
                );

                self::renderRecentPostsPanel(
                    'Derniers dépôts élèves',
                    'ouinpo_submission',
                    admin_url('edit.php?post_type=ouinpo_submission')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'ressources' && ModuleSettings::isEnabled('submissions')) {
            ?>
            <div class="ouinpo-suite-grid-wide">
                <?php
                self::metricCard(
                    'Ressources prof',
                    number_format_i18n((int) $stats['resources_total']),
                    'ressources enregistrées',
                    admin_url('edit.php?post_type=ouinpo_resource')
                );

                self::quickAction(
                    'Ressources',
                    'Accéder à la liste complète des ressources pédagogiques.',
                    admin_url('edit.php?post_type=ouinpo_resource')
                );

                self::renderRecentPostsPanel(
                    'Dernières ressources prof',
                    'ouinpo_resource',
                    admin_url('edit.php?post_type=ouinpo_resource')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'competences') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::VIEW_STUDENT_DATA)) {
                    self::quickAction(
                        'Compétences',
                        'Suivre les acquis par année, classe, domaine et élève.',
                        admin_url('admin.php?page=ouinpo-competencies')
                    );

                    if (ModuleSettings::isEnabled('segfault')) {
                        self::quickAction(
                            'Suivi eleves SegFault',
                            'Consulter le suivi des parcours et progressions SegFault.',
                            admin_url('admin.php?page=ouinpo-segfault-progress')
                        );
                    }
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Compétences</h3>
                        <p>Le suivi des compétences est réservé aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'badges') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_BADGES)) {
                    self::quickAction(
                        'Badges',
                        'Créer, modifier et organiser les badges disponibles.',
                        admin_url('admin.php?page=ouinpo-badges')
                    );

                    self::quickAction(
                        'Attributions de badges',
                        'Attribuer ou retirer des badges aux élèves.',
                        admin_url('admin.php?page=ouinpo-badge-assignments')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Badges</h3>
                        <p>La gestion des badges est réservée aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        }

        self::endPage();
    }

    private static function boTrackOptions(): array
    {
        return [
            'SNT' => 'SNT',
            'NSI' => 'NSI',
        ];
    }

    private static function boSchoolLevels(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'ouin_exo_school_levels';
        $levels = [];
        $hasTable = self::tableExists($table);

        if ($hasTable) {
            $hasSortOrder = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'sort_order'));
            $orderBy = $hasSortOrder ? 'sort_order ASC, id ASC' : 'id ASC';
            $rows = $wpdb->get_results(
                "SELECT id, slug, label FROM {$table} ORDER BY {$orderBy}",
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                $label = trim((string) ($row['label'] ?? ''));

                if ($id <= 0 || $label === '') {
                    continue;
                }

                $levels[$id] = [
                    'id'    => $id,
                    'slug'  => sanitize_key((string) ($row['slug'] ?? '')),
                    'label' => $label,
                ];
            }
        }
        return $levels;
    }

    private static function boLevelOptions(): array
    {
        $options = ['transversal' => 'Transversal'];

        foreach (self::boSchoolLevels() as $level) {
            $options[(string) $level['id']] = (string) $level['label'];
        }

        return $options;
    }

    private static function normalizeBoTrack(string $track): string
    {
        $track = strtoupper(trim($track));
        return array_key_exists($track, self::boTrackOptions()) ? $track : 'NSI';
    }

    private static function normalizeBoLevel(string $level): string
    {
        return (string) self::boLevelContext($level)['level'];
    }

    private static function normalizeBoDomainSlug(string $slug, string $domain = ''): string
    {
        $source = trim($slug) !== '' ? $slug : $domain;
        $source = sanitize_title(remove_accents((string) $source));
        return $source !== '' ? $source : 'domaine';
    }

    private static function boLevelContext($raw): array
    {
        $levels = self::boSchoolLevels();
        $rawString = trim((string) $raw);
        $normalized = strtolower(remove_accents($rawString));
        $normalized = str_replace('è', 'e', $normalized);
        $normalized = str_replace('è', 'e', $normalized);

        if ($normalized === 'transversal' || $rawString === '0') {
            return [
                'key'            => 'transversal',
                'level_id'       => 0,
                'level_slug'     => 'transversal',
                'level'          => 'Transversal',
                'is_transversal' => true,
            ];
        }

        if (!$levels) {
            return [
                'key'            => 'transversal',
                'level_id'       => 0,
                'level_slug'     => 'transversal',
                'level'          => 'Transversal',
                'is_transversal' => true,
            ];
        }

        if (ctype_digit($rawString) && isset($levels[(int) $rawString])) {
            $level = $levels[(int) $rawString];

            return [
                'key'            => (string) $level['id'],
                'level_id'       => (int) $level['id'],
                'level_slug'     => (string) $level['slug'],
                'level'          => (string) $level['label'],
                'is_transversal' => false,
            ];
        }

        foreach ($levels as $level) {
            $levelLabel = strtolower(remove_accents((string) $level['label']));
            $levelSlug = sanitize_key((string) $level['slug']);

            if ($normalized === $levelLabel || sanitize_key($rawString) === $levelSlug) {
                return [
                    'key'            => (string) $level['id'],
                    'level_id'       => (int) $level['id'],
                    'level_slug'     => (string) $level['slug'],
                    'level'          => (string) $level['label'],
                    'is_transversal' => false,
                ];
            }
        }

        if ($rawString === '' || $normalized === 'premiere') {
            foreach ($levels as $level) {
                $levelLabel = strtolower(remove_accents((string) $level['label']));

                if ($level['slug'] === 'premiere' || $levelLabel === 'premiere') {
                    return [
                        'key'            => (string) $level['id'],
                        'level_id'       => (int) $level['id'],
                        'level_slug'     => (string) $level['slug'],
                        'level'          => (string) $level['label'],
                        'is_transversal' => false,
                    ];
                }
            }
        }

        $first = reset($levels);

        return [
            'key'            => (string) $first['id'],
            'level_id'       => (int) $first['id'],
            'level_slug'     => (string) $first['slug'],
            'level'          => (string) $first['label'],
            'is_transversal' => false,
        ];
    }

    private static function boDomainKey(string $domainSlug, string $track, $level): string
    {
        $levelContext = self::boLevelContext($level);

        return self::normalizeBoDomainSlug($domainSlug) . '|' . self::normalizeBoTrack($track) . '|' . $levelContext['key'];
    }

    private static function parseBoDomainKey(string $domainKey): array
    {
        $parts = explode('|', $domainKey);
        $levelContext = self::boLevelContext($parts[2] ?? '');

        return [
            'domain_slug' => isset($parts[0]) ? self::normalizeBoDomainSlug((string) $parts[0]) : '',
            'track'       => isset($parts[1]) ? self::normalizeBoTrack((string) $parts[1]) : 'NSI',
            'level_id'    => $levelContext['level_id'],
            'level_key'   => $levelContext['key'],
            'level_slug'  => $levelContext['level_slug'],
            'level'       => $levelContext['level'],
        ];
    }

    private static function storedBoDomains(): array
    {
        $raw = get_option(self::OPTION_BO_DOMAINS, []);

        if (!is_array($raw)) {
            return [];
        }

        $domains = [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }

            $domain = isset($item['domain'])
                ? sanitize_text_field((string) $item['domain'])
                : '';

            $domainSlug = isset($item['domain_slug'])
                ? self::normalizeBoDomainSlug((string) $item['domain_slug'], $domain)
                : self::normalizeBoDomainSlug('', $domain);

            $track = isset($item['track'])
                ? self::normalizeBoTrack((string) $item['track'])
                : 'NSI';

            $level = isset($item['level'])
                ? self::normalizeBoLevel((string) $item['level'])
                : 'Première';

            $levelContext = self::boLevelContext($item['level_id'] ?? ($item['level_key'] ?? $level));
            $active = isset($item['active']) ? (int) $item['active'] : 1;

            if ($domain === '' || $domainSlug === '') {
                continue;
            }

            $key = self::boDomainKey($domainSlug, $track, $levelContext['key']);

            $domains[$key] = [
                'domain'       => $domain,
                'domain_slug'  => $domainSlug,
                'track'        => $track,
                'level'        => $levelContext['level'],
                'level_id'     => $levelContext['level_id'],
                'level_key'    => $levelContext['key'],
                'level_slug'   => $levelContext['level_slug'],
                'active'       => $active === 1 ? 1 : 0,
                'total'        => 0,
                'active_total' => 0,
            ];
        }

        return $domains;
    }

    private static function saveStoredBoDomains(array $domains): void
    {
        update_option(self::OPTION_BO_DOMAINS, array_values($domains), false);
    }

    private static function referentielBoDomains(string $tComp, bool $activeOnly = false): array
    {
        global $wpdb;

        $domains = self::storedBoDomains();
        $tCompLevel = $wpdb->prefix . 'ouin_exo_competency_school_level';
        $tLevels = $wpdb->prefix . 'ouin_exo_school_levels';

        if (self::tableExists($tComp) && self::tableExists($tCompLevel) && self::tableExists($tLevels)) {
            $rows = $wpdb->get_results(
                "SELECT
                    c.domain,
                    c.domain_slug,
                    c.track,
                    CASE WHEN c.level = 'Transversal' THEN 'transversal' ELSE CAST(sl.id AS CHAR) END AS level_key,
                    CASE WHEN c.level = 'Transversal' THEN 0 ELSE sl.id END AS level_id,
                    CASE WHEN c.level = 'Transversal' THEN 'Transversal' ELSE sl.label END AS level,
                    CASE WHEN c.level = 'Transversal' THEN 'transversal' ELSE sl.slug END AS level_slug,
                    COUNT(DISTINCT c.id) AS total,
                    COUNT(DISTINCT CASE WHEN c.active = 1 THEN c.id END) AS active_total
                FROM {$tComp} c
                LEFT JOIN {$tCompLevel} csl ON csl.competency_id = c.id
                LEFT JOIN {$tLevels} sl ON sl.id = csl.school_level_id
                WHERE c.domain IS NOT NULL
                  AND c.domain <> ''
                  AND c.domain_slug IS NOT NULL
                  AND c.domain_slug <> ''
                  AND (c.level = 'Transversal' OR sl.id IS NOT NULL)
                GROUP BY c.domain, c.domain_slug, c.track, level_key, level_id, level, level_slug
                ORDER BY
                    FIELD(c.track, 'SNT', 'NSI'),
                    level_key,
                    c.domain ASC"
            );

            foreach ($rows as $row) {
                $domain = sanitize_text_field((string) $row->domain);
                $domainSlug = self::normalizeBoDomainSlug((string) $row->domain_slug, $domain);
                $track = self::normalizeBoTrack((string) $row->track);
                $levelContext = self::boLevelContext((string) $row->level_key);

                if ($domain === '' || $domainSlug === '') {
                    continue;
                }

                $key = self::boDomainKey($domainSlug, $track, $levelContext['key']);

                if (!isset($domains[$key])) {
                    $domains[$key] = [
                        'domain'       => $domain,
                        'domain_slug'  => $domainSlug,
                        'track'        => $track,
                        'level'        => (string) $row->level,
                        'level_id'     => (int) $row->level_id,
                        'level_key'    => $levelContext['key'],
                        'level_slug'   => (string) $row->level_slug,
                        'active'       => ((int) $row->active_total > 0) ? 1 : 0,
                        'total'        => (int) $row->total,
                        'active_total' => (int) $row->active_total,
                    ];
                } else {
                    $domains[$key]['domain'] = $domain;
                    $domains[$key]['domain_slug'] = $domainSlug;
                    $domains[$key]['track'] = $track;
                    $domains[$key]['level'] = (string) $row->level;
                    $domains[$key]['level_id'] = (int) $row->level_id;
                    $domains[$key]['level_key'] = $levelContext['key'];
                    $domains[$key]['level_slug'] = (string) $row->level_slug;
                    $domains[$key]['total'] = (int) $row->total;
                    $domains[$key]['active_total'] = (int) $row->active_total;
                }
            }
        }

        if ($activeOnly) {
            $domains = array_filter($domains, static function ($domain) {
                return (int) ($domain['active'] ?? 1) === 1;
            });
        }

        uasort($domains, static function ($a, $b) {
            return strcasecmp(
                ($a['track'] ?? '') . ' ' . ($a['level_key'] ?? '') . ' ' . ($a['domain'] ?? ''),
                ($b['track'] ?? '') . ' ' . ($b['level_key'] ?? '') . ' ' . ($b['domain'] ?? '')
            );
        });

        return $domains;
    }

    private static function referentielLevelIdsForKey($levelKey): array
    {
        $levelContext = self::boLevelContext($levelKey);

        if (!empty($levelContext['is_transversal'])) {
            return array_map('intval', array_keys(self::boSchoolLevels()));
        }

        return $levelContext['level_id'] > 0 ? [(int) $levelContext['level_id']] : [];
    }

    private static function syncReferentielCompetencyLevels(int $competencyId, $levelKey): void
    {
        if ($competencyId <= 0) {
            return;
        }

        global $wpdb;

        $table = $wpdb->prefix . 'ouin_exo_competency_school_level';
        if (!self::tableExists($table)) {
            return;
        }

        $wpdb->delete($table, ['competency_id' => $competencyId], ['%d']);

        foreach (self::referentielLevelIdsForKey($levelKey) as $levelId) {
            $wpdb->insert(
                $table,
                [
                    'competency_id'   => $competencyId,
                    'school_level_id' => $levelId,
                ],
                ['%d', '%d']
            );
        }
    }

    private static function referentielLevelKeyForCompetency(int $competencyId, string $legacyLevel = ''): string
    {
        if ($legacyLevel === 'Transversal') {
            return 'transversal';
        }

        global $wpdb;

        $table = $wpdb->prefix . 'ouin_exo_competency_school_level';
        if (self::tableExists($table)) {
            $levelId = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT school_level_id
                   FROM {$table}
                  WHERE competency_id = %d
                  ORDER BY school_level_id ASC
                  LIMIT 1",
                $competencyId
            ));

            if ($levelId > 0) {
                return (string) $levelId;
            }
        }

        return (string) self::boLevelContext($legacyLevel)['key'];
    }

    private static function referentielCompetencyIdsForDomain(string $tComp, array $domain): array
    {
        global $wpdb;

        $domainSlug = self::normalizeBoDomainSlug((string) ($domain['domain_slug'] ?? ''));
        $track = self::normalizeBoTrack((string) ($domain['track'] ?? 'NSI'));
        $levelContext = self::boLevelContext($domain['level_key'] ?? ($domain['level_id'] ?? ($domain['level'] ?? '')));

        if ($domainSlug === '' || !self::tableExists($tComp)) {
            return [];
        }

        if (!empty($levelContext['is_transversal'])) {
            return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT id
                   FROM {$tComp}
                  WHERE domain_slug = %s
                    AND track = %s
                    AND level = 'Transversal'",
                $domainSlug,
                $track
            )));
        }

        $table = $wpdb->prefix . 'ouin_exo_competency_school_level';
        if (self::tableExists($table)) {
            return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT c.id
                   FROM {$tComp} c
                   JOIN {$table} csl ON csl.competency_id = c.id
                  WHERE c.domain_slug = %s
                    AND c.track = %s
                    AND csl.school_level_id = %d",
                $domainSlug,
                $track,
                (int) $levelContext['level_id']
            )));
        }

        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT id
               FROM {$tComp}
              WHERE domain_slug = %s
                AND track = %s
                AND level = %s",
            $domainSlug,
            $track,
            (string) $levelContext['level']
        )));
    }

    public static function renderReferentielHub(): void
    {
        $tab = self::currentTab('competences');

        self::pageIntro('Référentiel BO', 'Domaines, compétences officielles et associations pédagogiques.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-referentiel');

        self::subTabs('ouinpo-suite-referentiel', [
            'competences' => 'Compétences BO',
            'domaines'   => 'Domaines BO',
            'courses'    => 'Cours ↔ compétences',
            'years'      => 'Années scolaires',
        ], $tab);

        if ($tab === 'domaines') {
            self::renderReferentielDomainsTable();

        } elseif ($tab === 'courses') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Cours ↔ compétences BO',
                    'Associer les cours WordPress aux compétences du BO.',
                    admin_url('admin.php?page=ouinpo-courses-competencies')
                );
                ?>
            </div>
            <?php

        } elseif ($tab === 'years') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Années scolaires',
                    'Créer les futures années et choisir l’année active.',
                    admin_url('admin.php?page=ouinpo-years')
                );

                if (Capabilities::can(Capabilities::MANAGE_CLASSES)) {
                    self::quickAction(
                        'Cloture annuelle',
                        'Preparer et executer la cloture scolaire de fin d annee.',
                        admin_url('admin.php?page=ouinpo-year-closure')
                    );
                }
                ?>
            </div>
            <?php

        } else {
            self::renderReferentielCompetenciesTable();
        }

        self::endPage();
    }

    private static function renderReferentielCompetenciesTable(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_COMPETENCIES)) {
            ?>
            <div class="card ouinpo-suite-card-bounded">
                <h2 class="ouinpo-suite-card-title">Compétences BO</h2>
                <p>Accès réservé aux profils autorisés.</p>
            </div>
            <?php
            return;
        }

        global $wpdb;

        $tComp = $wpdb->prefix . 'ouin_exo_competencies';
        $tPost = $wpdb->prefix . 'ouin_exo_post_competency';
        $tExo  = $wpdb->prefix . 'ouin_exo_exercise_competency';
        $tCompLevel = $wpdb->prefix . 'ouin_exo_competency_school_level';
        $tLevels = $wpdb->prefix . 'ouin_exo_school_levels';

        self::handleReferentielBoActions($tComp);
        settings_errors('ouinpo_ref_bo');

        if (!self::tableExists($tComp)) {
            ?>
            <div class="card ouinpo-suite-card-bounded">
                <h2 class="ouinpo-suite-card-title">Compétences BO</h2>
                <p>La table des compétences n’existe pas encore.</p>
            </div>
            <?php
            return;
        }

        $hasDynamicLevelTables = self::tableExists($tCompLevel) && self::tableExists($tLevels);

        $trackRaw = isset($_GET['ref_track']) ? sanitize_text_field((string) $_GET['ref_track']) : '';
        $levelRaw = isset($_GET['ref_level']) ? sanitize_text_field((string) $_GET['ref_level']) : '';

        $track = $trackRaw !== '' ? self::normalizeBoTrack($trackRaw) : '';
        $level = $levelRaw !== '' ? (string) self::boLevelContext($levelRaw)['key'] : '';
        $search = isset($_GET['ref_s']) ? sanitize_text_field((string) $_GET['ref_s']) : '';

        if ($track !== '' && !isset(self::boTrackOptions()[$track])) {
            $track = '';
        }

        if ($level !== '' && !isset(self::boLevelOptions()[$level])) {
            $level = '';
        }

        $where = ['1=1'];
        $args  = [];

        if ($track !== '') {
            $where[] = 'c.track = %s';
            $args[] = $track;
        }

        if ($level !== '') {
            $levelContext = self::boLevelContext($level);

            if (!empty($levelContext['is_transversal'])) {
                $where[] = "c.level = 'Transversal'";
            } elseif ($hasDynamicLevelTables) {
                $where[] = "EXISTS (
                    SELECT 1
                      FROM {$tCompLevel} csl_filter
                     WHERE csl_filter.competency_id = c.id
                       AND csl_filter.school_level_id = %d
                )";
                $args[] = (int) $levelContext['level_id'];
            } else {
                $where[] = 'c.level = %s';
                $args[] = (string) $levelContext['level'];
            }
        }

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(c.domain LIKE %s OR c.competency LIKE %s OR c.slug LIKE %s)';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }

        $levelLabelsSql = $hasDynamicLevelTables
            ? "CASE
                    WHEN c.level = 'Transversal' THEN 'Transversal'
                    ELSE (
                        SELECT GROUP_CONCAT(DISTINCT sl2.label ORDER BY sl2.id SEPARATOR ', ')
                        FROM {$tCompLevel} csl2
                        JOIN {$tLevels} sl2 ON sl2.id = csl2.school_level_id
                        WHERE csl2.competency_id = c.id
                    )
                END AS level_labels"
            : 'c.level AS level_labels';

        $sql = "
            SELECT
                c.id,
                c.domain,
                c.domain_slug,
                c.track,
                c.level,
                {$levelLabelsSql},
                c.competency,
                c.slug,
                c.active,
                (
                    SELECT COUNT(*)
                    FROM {$tPost} pc
                    WHERE pc.competency_id = c.id
                ) AS course_count,
                (
                    SELECT COUNT(*)
                    FROM {$tExo} ec
                    WHERE ec.competency_id = c.id
                ) AS exercise_count
            FROM {$tComp} c
            WHERE " . implode(' AND ', $where) . "
            ORDER BY
                FIELD(c.track, 'SNT', 'NSI'),
                FIELD(c.level, 'Seconde', 'Première', 'Terminale', 'Transversal'),
                c.domain ASC,
                c.id ASC
        ";

        if (!empty($args)) {
            $sql = $wpdb->prepare($sql, ...$args);
        }

        $rows = $wpdb->get_results($sql);

        $editId = isset($_GET['edit_competency_id']) ? (int) $_GET['edit_competency_id'] : 0;
        $editRow = null;

        if ($editId > 0 && Capabilities::can(Capabilities::MANAGE_COMPETENCIES)) {
            $editRow = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tComp} WHERE id = %d",
                $editId
            ));
        }

        $domainOptions = self::referentielBoDomains($tComp, true);
        $selectedDomainKey = '';

        if ($editRow) {
            $selectedDomainKey = self::boDomainKey(
                (string) $editRow->domain_slug,
                (string) $editRow->track,
                self::referentielLevelKeyForCompetency((int) $editRow->id, (string) $editRow->level)
            );
        }
        ?>

        <?php if (Capabilities::can(Capabilities::MANAGE_COMPETENCIES)): ?>
            <div id="ouinpo-bo-form" class="card ouinpo-suite-form-card">
                <h2 class="ouinpo-suite-card-title">
                    <?php echo $editRow ? 'Modifier une compétence BO' : 'Ajouter une compétence BO'; ?>
                </h2>

                <form method="post">
                    <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>
                    <input type="hidden" name="ouinpo_ref_action" value="save_competency">
                    <input type="hidden" name="competency_id" value="<?php echo $editRow ? (int) $editRow->id : 0; ?>">

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th><label for="bo_domain_choice">Domaine BO</label></th>
                                <td>
                                    <?php if (!$domainOptions): ?>
                                        <p class="description">
                                            Aucun domaine BO n’est disponible. Crée d’abord un domaine dans l’onglet “Domaines BO”.
                                        </p>
                                    <?php else: ?>
                                        <select id="bo_domain_choice" required>
                                            <option value="">— Choisir un domaine —</option>

                                            <?php foreach ($domainOptions as $key => $domainItem): ?>
                                                <option
                                                    value="<?php echo esc_attr($key); ?>"
                                                    data-domain="<?php echo esc_attr($domainItem['domain']); ?>"
                                                    data-domain-slug="<?php echo esc_attr($domainItem['domain_slug']); ?>"
                                                    data-track="<?php echo esc_attr($domainItem['track']); ?>"
                                                    data-level="<?php echo esc_attr($domainItem['level']); ?>"
                                                    data-level-id="<?php echo esc_attr($domainItem['level_key'] ?? $domainItem['level_id'] ?? ''); ?>"
                                                    <?php selected($selectedDomainKey, $key); ?>
                                                >
                                                    <?php echo esc_html($domainItem['domain'] . ' — ' . $domainItem['track'] . ' / ' . $domainItem['level']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <p id="bo_domain_summary" class="description"></p>
                                    <?php endif; ?>

                                    <input id="bo_domain" type="hidden" name="domain" value="<?php echo esc_attr($editRow->domain ?? ''); ?>">
                                    <input id="bo_domain_slug" type="hidden" name="domain_slug" value="<?php echo esc_attr($editRow->domain_slug ?? ''); ?>">
                                    <input id="bo_track" type="hidden" name="track" value="<?php echo esc_attr($editRow->track ?? 'NSI'); ?>">
                                    <input id="bo_level_id" type="hidden" name="level_id" value="<?php echo esc_attr($editRow ? self::referentielLevelKeyForCompetency((int) $editRow->id, (string) $editRow->level) : ''); ?>">
                                    <input id="bo_level" type="hidden" name="level" value="<?php echo esc_attr($editRow->level ?? 'Première'); ?>">
                                </td>
                            </tr>

                            <tr>
                                <th><label for="bo_competency">Compétence</label></th>
                                <td>
                                    <textarea id="bo_competency" name="competency" rows="4" class="large-text" required><?php
                                        echo esc_textarea($editRow->competency ?? '');
                                    ?></textarea>
                                </td>
                            </tr>

                            <tr>
                                <th><label for="bo_slug">Slug compétence</label></th>
                                <td>
                                    <input id="bo_slug" type="text" name="slug" class="regular-text"
                                        value="<?php echo esc_attr($editRow->slug ?? ''); ?>"
                                        placeholder="ex : algorithmique-parcours-tableau">
                                    <p class="description">
                                        Laisse vide pour générer automatiquement le slug à partir du domaine et de la compétence.
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th>Active</th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="active" value="1" <?php checked((int)($editRow->active ?? 1), 1); ?>>
                                        Compétence active
                                    </label>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <?php submit_button($editRow ? 'Enregistrer les modifications' : 'Ajouter la compétence'); ?>

                    <?php if ($editRow): ?>
                        <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=ouinpo-suite-referentiel&tab=competences')); ?>">
                            Annuler
                        </a>
                    <?php endif; ?>
                </form>

            </div>
        <?php endif; ?>

        <div class="card ouinpo-suite-card-bounded">
            <h2 class="ouinpo-suite-card-title">Compétences BO</h2>

            <form method="get" class="ouinpo-suite-filter-form">
                <input type="hidden" name="page" value="ouinpo-suite-referentiel">
                <input type="hidden" name="tab" value="competences">

                <select name="ref_track">
                    <option value="">Toutes les pistes</option>
                    <?php foreach (self::boTrackOptions() as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($track, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="ref_level">
                    <option value="">Tous les niveaux</option>
                    <?php foreach (self::boLevelOptions() as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($level, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>

                <input type="search" name="ref_s" value="<?php echo esc_attr($search); ?>" placeholder="Rechercher domaine / compétence / slug">

                <?php submit_button('Filtrer', 'secondary', '', false); ?>
            </form>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th class="ouinpo-suite-col-22">Domaine</th>
                        <th class="ouinpo-suite-col-10">Piste</th>
                        <th class="ouinpo-suite-col-10">Niveau</th>
                        <th>Compétence</th>
                        <th class="ouinpo-suite-col-8">Cours</th>
                        <th class="ouinpo-suite-col-8">Exos</th>
                        <th class="ouinpo-suite-col-8">Actif</th>
                        <th class="ouinpo-suite-col-18">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$rows): ?>
                        <tr>
                            <td colspan="8">Aucune compétence trouvée.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($row->domain); ?></strong><br>
                                    <span class="ouinpo-suite-muted"><?php echo esc_html((string) $row->slug); ?></span>
                                </td>
                                <td><?php echo esc_html($row->track); ?></td>
                                <td><?php echo esc_html($row->level_labels ?: $row->level); ?></td>
                                <td><?php echo esc_html($row->competency); ?></td>
                                <td><?php echo number_format_i18n((int) $row->course_count); ?></td>
                                <td><?php echo number_format_i18n((int) $row->exercise_count); ?></td>
                                <td><?php echo ((int) $row->active === 1) ? 'Oui' : 'Non'; ?></td>
                                <td>
                                    <?php if (Capabilities::can(Capabilities::MANAGE_COMPETENCIES)): ?>
                                        <a class="button button-small" href="<?php echo esc_url(add_query_arg([
                                            'page' => 'ouinpo-suite-referentiel',
                                            'tab' => 'competences',
                                            'edit_competency_id' => (int) $row->id,
                                        ], admin_url('admin.php'))); ?>#ouinpo-bo-form">
                                            Modifier
                                        </a>

                                        <form method="post" class="ouinpo-suite-inline-form">
                                            <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>
                                            <input type="hidden" name="ouinpo_ref_action" value="toggle_competency">
                                            <input type="hidden" name="competency_id" value="<?php echo (int) $row->id; ?>">
                                            <input type="hidden" name="active" value="<?php echo ((int) $row->active === 1) ? '0' : '1'; ?>">
                                            <?php submit_button(((int) $row->active === 1) ? 'Désactiver' : 'Réactiver', 'secondary small', '', false); ?>
                                        </form>

                                        <form method="post" class="ouinpo-suite-inline-form" data-confirm="Supprimer cette compétence ? Si elle est liée à des exercices, cours ou suivis, elle sera seulement désactivée.">
                                            <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>
                                            <input type="hidden" name="ouinpo_ref_action" value="delete_competency">
                                            <input type="hidden" name="competency_id" value="<?php echo (int) $row->id; ?>">
                                            <?php submit_button('Supprimer', 'delete small', '', false); ?>
                                        </form>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function renderReferentielDomainsTable(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_COMPETENCIES)) {
            ?>
            <div class="card ouinpo-suite-card-bounded">
                <h2 class="ouinpo-suite-card-title">Domaines BO</h2>
                <p>Accès réservé aux profils autorisés.</p>
            </div>
            <?php
            return;
        }

        global $wpdb;

        $tComp = $wpdb->prefix . 'ouin_exo_competencies';

        self::handleReferentielBoActions($tComp);
        settings_errors('ouinpo_ref_bo');

        $domains = self::referentielBoDomains($tComp, false);

        $editDomainKey = isset($_GET['edit_domain_key'])
            ? sanitize_text_field((string) wp_unslash($_GET['edit_domain_key']))
            : '';

        $editDomain = null;

        if ($editDomainKey !== '' && Capabilities::can(Capabilities::MANAGE_COMPETENCIES) && isset($domains[$editDomainKey])) {
            $editDomain = $domains[$editDomainKey];
        }

        $defaultDomainLevelKey = (string) self::boLevelContext('Première')['key'];
        $editDomainLevelKey = $editDomain
            ? (string) self::boLevelContext($editDomain['level_key'] ?? ($editDomain['level_id'] ?? ($editDomain['level'] ?? $defaultDomainLevelKey)))['key']
            : $defaultDomainLevelKey;
        ?>

        <?php if (Capabilities::can(Capabilities::MANAGE_COMPETENCIES)): ?>
            <div id="ouinpo-bo-domain-form" class="card ouinpo-suite-form-card">
                <h2 class="ouinpo-suite-card-title">
                    <?php echo $editDomain ? 'Modifier un domaine BO' : 'Créer un domaine BO'; ?>
                </h2>

                <form method="post">
                    <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>

                    <input type="hidden" name="ouinpo_ref_action" value="save_domain">
                    <input type="hidden" name="old_domain_key" value="<?php echo esc_attr($editDomainKey); ?>">

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th><label for="bo_domain_name">Nom du domaine</label></th>
                                <td>
                                    <input id="bo_domain_name" type="text" name="domain" class="regular-text"
                                        value="<?php echo esc_attr($editDomain['domain'] ?? ''); ?>" required>
                                </td>
                            </tr>

                            <tr>
                                <th><label for="bo_domain_slug">Slug domaine</label></th>
                                <td>
                                    <input id="bo_domain_slug" type="text" name="domain_slug" class="regular-text"
                                        value="<?php echo esc_attr($editDomain['domain_slug'] ?? ''); ?>" required>
                                    <p class="description">Il est rempli automatiquement à partir du nom, mais peut être corrigé avant enregistrement.</p>
                                </td>
                            </tr>

                            <tr>
                                <th><label for="bo_domain_track">Piste</label></th>
                                <td>
                                    <select id="bo_domain_track" name="track">
                                        <?php foreach (self::boTrackOptions() as $value => $label): ?>
                                            <option value="<?php echo esc_attr($value); ?>" <?php selected($editDomain['track'] ?? 'NSI', $value); ?>>
                                                <?php echo esc_html($label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>

                            <tr>
                                <th><label for="bo_domain_level">Niveau</label></th>
                                <td>
                                    <select id="bo_domain_level" name="level_id">
                                        <?php foreach (self::boLevelOptions() as $value => $label): ?>
                                            <option value="<?php echo esc_attr($value); ?>" <?php selected($editDomainLevelKey, $value); ?>>
                                                <?php echo esc_html($label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <?php submit_button($editDomain ? 'Enregistrer le domaine' : 'Créer le domaine'); ?>

                    <?php if ($editDomain): ?>
                        <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=ouinpo-suite-referentiel&tab=domaines')); ?>">
                            Annuler
                        </a>
                    <?php endif; ?>
                </form>

            </div>
        <?php endif; ?>

        <div class="card ouinpo-suite-card-bounded">
            <h2 class="ouinpo-suite-card-title">Domaines BO</h2>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Domaine</th>
                        <th>Slug</th>
                        <th>Piste</th>
                        <th>Niveau</th>
                        <th class="ouinpo-suite-col-10">Compétences</th>
                        <th class="ouinpo-suite-col-10">Actives</th>
                        <th class="ouinpo-suite-col-10">État</th>
                        <th class="ouinpo-suite-col-24">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$domains): ?>
                        <tr>
                            <td colspan="8">Aucun domaine trouvé.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($domains as $domainKey => $row): ?>
                            <?php
                            $total = isset($row['total']) ? (int) $row['total'] : 0;
                            $activeTotal = isset($row['active_total']) ? (int) $row['active_total'] : 0;
                            $isActive = (int) ($row['active'] ?? 1) === 1;
                            ?>
                            <tr>
                                <td><?php echo esc_html($row['domain']); ?></td>
                                <td><code><?php echo esc_html($row['domain_slug']); ?></code></td>
                                <td><?php echo esc_html($row['track']); ?></td>
                                <td><?php echo esc_html($row['level']); ?></td>
                                <td><?php echo number_format_i18n($total); ?></td>
                                <td><?php echo number_format_i18n($activeTotal); ?></td>
                                <td><?php echo $isActive ? 'Actif' : 'Masqué'; ?></td>
                                <td>
                                    <?php if (Capabilities::can(Capabilities::MANAGE_COMPETENCIES)): ?>
                                        <a class="button button-small" href="<?php echo esc_url(add_query_arg([
                                            'page' => 'ouinpo-suite-referentiel',
                                            'tab' => 'domaines',
                                            'edit_domain_key' => $domainKey,
                                        ], admin_url('admin.php'))); ?>#ouinpo-bo-domain-form">
                                            Modifier
                                        </a>

                                        <form method="post" class="ouinpo-suite-inline-form">
                                            <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>
                                            <input type="hidden" name="ouinpo_ref_action" value="toggle_domain">
                                            <input type="hidden" name="domain_key" value="<?php echo esc_attr($domainKey); ?>">
                                            <input type="hidden" name="active" value="<?php echo $isActive ? '0' : '1'; ?>">
                                            <?php submit_button($isActive ? 'Masquer' : 'Réactiver', 'secondary small', '', false); ?>
                                        </form>

                                        <form method="post" class="ouinpo-suite-inline-form" data-confirm="Supprimer ce domaine du registre ? Les compétences déjà liées ne seront pas supprimées.">
                                            <?php wp_nonce_field('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce'); ?>
                                            <input type="hidden" name="ouinpo_ref_action" value="delete_domain">
                                            <input type="hidden" name="domain_key" value="<?php echo esc_attr($domainKey); ?>">
                                            <?php submit_button('Supprimer', 'delete small', '', false); ?>
                                        </form>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function handleReferentielBoActions(string $tComp): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!Capabilities::can(Capabilities::MANAGE_COMPETENCIES)) {
            return;
        }

        $action = isset($_POST['ouinpo_ref_action'])
            ? sanitize_key((string) wp_unslash($_POST['ouinpo_ref_action']))
            : '';

        if ($action === '') {
            return;
        }

        check_admin_referer('ouinpo_ref_bo_action', 'ouinpo_ref_bo_nonce');

        global $wpdb;

        if ($action === 'save_competency') {
            if (!self::tableExists($tComp)) {
                add_settings_error('ouinpo_ref_bo', 'bo_missing_table', 'La table des compétences n’existe pas encore.', 'error');
                return;
            }

            $id = isset($_POST['competency_id']) ? (int) $_POST['competency_id'] : 0;

            $domain = isset($_POST['domain'])
                ? sanitize_text_field((string) wp_unslash($_POST['domain']))
                : '';

            $domainSlug = isset($_POST['domain_slug'])
                ? self::normalizeBoDomainSlug((string) wp_unslash($_POST['domain_slug']), $domain)
                : self::normalizeBoDomainSlug('', $domain);

            $track = isset($_POST['track'])
                ? self::normalizeBoTrack((string) wp_unslash($_POST['track']))
                : 'NSI';

            $level = isset($_POST['level'])
                ? self::normalizeBoLevel((string) wp_unslash($_POST['level']))
                : 'Première';

            $levelContext = self::boLevelContext($_POST['level_id'] ?? ($_POST['level'] ?? $level));
            $level = (string) $levelContext['level'];

            $competency = isset($_POST['competency'])
                ? wp_kses_post((string) wp_unslash($_POST['competency']))
                : '';

            $slug = isset($_POST['slug'])
                ? sanitize_title((string) wp_unslash($_POST['slug']))
                : '';

            $active = isset($_POST['active']) ? 1 : 0;

            if ($domain === '' || $domainSlug === '' || trim(wp_strip_all_tags($competency)) === '') {
                add_settings_error('ouinpo_ref_bo', 'bo_missing', 'Domaine et compétence sont obligatoires.', 'error');
                return;
            }

            $domainKey = self::boDomainKey($domainSlug, $track, $levelContext['key']);
            $domains = self::referentielBoDomains($tComp, true);

            if (!isset($domains[$domainKey])) {
                add_settings_error('ouinpo_ref_bo', 'bo_domain_unknown', 'Choisis un domaine BO existant avant de créer une compétence.', 'error');
                return;
            }

            if ($slug === '') {
                $slug = sanitize_title($domainSlug . '-' . wp_strip_all_tags($competency));
                $slug = substr($slug, 0, 120);
            }

            $duplicateId = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$tComp} WHERE slug = %s AND id <> %d LIMIT 1",
                $slug,
                $id
            ));

            if ($duplicateId > 0) {
                add_settings_error('ouinpo_ref_bo', 'bo_duplicate_slug', 'Ce slug de compétence existe déjà.', 'error');
                return;
            }

            $label = trim(wp_strip_all_tags($domain . ' — ' . $competency));

            $data = [
                'domain'      => $domain,
                'domain_slug' => $domainSlug,
                'track'       => $track,
                'level'       => $level,
                'competency'  => $competency,
                'slug'        => $slug,
                'active'      => $active,
                'label'       => $label,
            ];

            $formats = ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s'];

            if ($id > 0) {
                $updated = $wpdb->update($tComp, $data, ['id' => $id], $formats, ['%d']);
                if ($updated === false) {
                    add_settings_error('ouinpo_ref_bo', 'bo_update_failed', 'Impossible de modifier cette competence BO.', 'error');
                    return;
                }
                self::syncReferentielCompetencyLevels($id, $levelContext['key']);
                add_settings_error('ouinpo_ref_bo', 'bo_updated', 'Compétence BO modifiée.', 'updated');
            } else {
                $inserted = $wpdb->insert($tComp, $data, $formats);
                if ($inserted === false || (int) $wpdb->insert_id <= 0) {
                    add_settings_error('ouinpo_ref_bo', 'bo_insert_failed', 'Impossible d ajouter cette competence BO.', 'error');
                    return;
                }
                self::syncReferentielCompetencyLevels((int) $wpdb->insert_id, $levelContext['key']);
                add_settings_error('ouinpo_ref_bo', 'bo_inserted', 'Compétence BO ajoutée.', 'updated');
            }

            return;
        }

        if ($action === 'toggle_competency') {
            if (!self::tableExists($tComp)) {
                return;
            }

            $id = isset($_POST['competency_id']) ? (int) $_POST['competency_id'] : 0;
            $active = isset($_POST['active']) ? (int) $_POST['active'] : 0;
            $active = $active === 1 ? 1 : 0;

            if ($id > 0) {
                $wpdb->update($tComp, ['active' => $active], ['id' => $id], ['%d'], ['%d']);
                add_settings_error(
                    'ouinpo_ref_bo',
                    'bo_toggled',
                    $active ? 'Compétence réactivée.' : 'Compétence désactivée.',
                    'updated'
                );
            }

            return;
        }

        if ($action === 'delete_competency') {
            if (!self::tableExists($tComp)) {
                return;
            }

            $id = isset($_POST['competency_id']) ? (int) $_POST['competency_id'] : 0;

            if ($id <= 0) {
                return;
            }

            $refs = self::referentielCompetencyReferenceCount($id);

            if ($refs > 0) {
                $wpdb->update($tComp, ['active' => 0], ['id' => $id], ['%d'], ['%d']);
                add_settings_error(
                    'ouinpo_ref_bo',
                    'bo_soft_deleted',
                    'Cette compétence est liée à des contenus ou suivis. Elle a été désactivée au lieu d’être supprimée.',
                    'updated'
                );
                return;
            }

            $wpdb->delete($tComp, ['id' => $id], ['%d']);
            add_settings_error('ouinpo_ref_bo', 'bo_deleted', 'Compétence supprimée définitivement.', 'updated');
            return;
        }

        if ($action === 'save_domain') {
            $oldKey = isset($_POST['old_domain_key'])
                ? sanitize_text_field((string) wp_unslash($_POST['old_domain_key']))
                : '';

            $domain = isset($_POST['domain'])
                ? sanitize_text_field((string) wp_unslash($_POST['domain']))
                : '';

            $domainSlug = isset($_POST['domain_slug'])
                ? self::normalizeBoDomainSlug((string) wp_unslash($_POST['domain_slug']), $domain)
                : self::normalizeBoDomainSlug('', $domain);

            $track = isset($_POST['track'])
                ? self::normalizeBoTrack((string) wp_unslash($_POST['track']))
                : 'NSI';

            $levelContext = self::boLevelContext($_POST['level_id'] ?? ($_POST['level'] ?? 'Première'));
            $level = (string) $levelContext['level'];

            if ($domain === '' || $domainSlug === '') {
                add_settings_error('ouinpo_ref_bo', 'domain_missing', 'Nom de domaine obligatoire.', 'error');
                return;
            }

            $domains = self::storedBoDomains();
            $newKey = self::boDomainKey($domainSlug, $track, $levelContext['key']);
            $allDomains = self::referentielBoDomains($tComp, false);

            if ($oldKey === '' && isset($allDomains[$newKey])) {
                add_settings_error('ouinpo_ref_bo', 'domain_conflict', 'Un domaine avec ce slug, cette piste et ce niveau existe déjà.', 'error');
                return;
            }

            if ($oldKey !== '' && $oldKey !== $newKey) {
                if (isset($allDomains[$newKey])) {
                    add_settings_error('ouinpo_ref_bo', 'domain_conflict', 'Un domaine avec ce slug, cette piste et ce niveau existe déjà.', 'error');
                    return;
                }

                if (self::tableExists($tComp)) {
                    $old = self::parseBoDomainKey($oldKey);

                    foreach (self::referentielCompetencyIdsForDomain($tComp, $old) as $competencyId) {
                        $wpdb->update(
                            $tComp,
                            [
                                'domain'      => $domain,
                                'domain_slug' => $domainSlug,
                                'track'       => $track,
                                'level'       => $level,
                            ],
                            ['id' => $competencyId],
                            ['%s', '%s', '%s', '%s'],
                            ['%d']
                        );

                        self::syncReferentielCompetencyLevels((int) $competencyId, $levelContext['key']);
                    }
                }

                if (isset($domains[$oldKey])) {
                    unset($domains[$oldKey]);
                }
            }

            if ($oldKey !== '' && $oldKey === $newKey && self::tableExists($tComp)) {
                $old = self::parseBoDomainKey($oldKey);

                foreach (self::referentielCompetencyIdsForDomain($tComp, $old) as $competencyId) {
                    $wpdb->update(
                        $tComp,
                        [
                            'domain'      => $domain,
                            'domain_slug' => $domainSlug,
                            'track'       => $track,
                            'level'       => $level,
                        ],
                        ['id' => $competencyId],
                        ['%s', '%s', '%s', '%s'],
                        ['%d']
                    );

                    self::syncReferentielCompetencyLevels((int) $competencyId, $levelContext['key']);
                }
            }

            $domains[$newKey] = [
                'domain'       => $domain,
                'domain_slug'  => $domainSlug,
                'track'        => $track,
                'level'        => $levelContext['level'],
                'level_id'     => $levelContext['level_id'],
                'level_key'    => $levelContext['key'],
                'level_slug'   => $levelContext['level_slug'],
                'active'       => 1,
                'total'        => 0,
                'active_total' => 0,
            ];

            self::saveStoredBoDomains($domains);

            add_settings_error('ouinpo_ref_bo', 'domain_saved', 'Domaine BO enregistré.', 'updated');
            return;
        }

        if ($action === 'toggle_domain') {
            $domainKey = isset($_POST['domain_key'])
                ? sanitize_text_field((string) wp_unslash($_POST['domain_key']))
                : '';

            $active = isset($_POST['active']) ? (int) $_POST['active'] : 0;
            $active = $active === 1 ? 1 : 0;

            if ($domainKey === '') {
                return;
            }

            $allDomains = self::referentielBoDomains($tComp, false);
            $domains = self::storedBoDomains();

            if (isset($allDomains[$domainKey])) {
                $domains[$domainKey] = [
                    'domain'       => (string) $allDomains[$domainKey]['domain'],
                    'domain_slug'  => (string) $allDomains[$domainKey]['domain_slug'],
                    'track'        => (string) $allDomains[$domainKey]['track'],
                    'level'        => (string) $allDomains[$domainKey]['level'],
                    'level_id'     => (int) ($allDomains[$domainKey]['level_id'] ?? 0),
                    'level_key'    => (string) ($allDomains[$domainKey]['level_key'] ?? ''),
                    'level_slug'   => (string) ($allDomains[$domainKey]['level_slug'] ?? ''),
                    'active'       => $active,
                    'total'        => 0,
                    'active_total' => 0,
                ];

                self::saveStoredBoDomains($domains);

                add_settings_error(
                    'ouinpo_ref_bo',
                    'domain_toggled',
                    $active ? 'Domaine réactivé.' : 'Domaine masqué pour les nouvelles compétences.',
                    'updated'
                );
            }

            return;
        }

        if ($action === 'delete_domain') {
            $domainKey = isset($_POST['domain_key'])
                ? sanitize_text_field((string) wp_unslash($_POST['domain_key']))
                : '';

            if ($domainKey === '') {
                return;
            }

            $domains = self::storedBoDomains();

            if (isset($domains[$domainKey])) {
                unset($domains[$domainKey]);
                self::saveStoredBoDomains($domains);
            } else {
                $allDomains = self::referentielBoDomains($tComp, false);

                if (isset($allDomains[$domainKey])) {
                    $domains[$domainKey] = [
                        'domain'       => (string) $allDomains[$domainKey]['domain'],
                        'domain_slug'  => (string) $allDomains[$domainKey]['domain_slug'],
                        'track'        => (string) $allDomains[$domainKey]['track'],
                        'level'        => (string) $allDomains[$domainKey]['level'],
                        'level_id'     => (int) ($allDomains[$domainKey]['level_id'] ?? 0),
                        'level_key'    => (string) ($allDomains[$domainKey]['level_key'] ?? ''),
                        'level_slug'   => (string) ($allDomains[$domainKey]['level_slug'] ?? ''),
                        'active'       => 0,
                        'total'        => 0,
                        'active_total' => 0,
                    ];

                    self::saveStoredBoDomains($domains);
                }
            }

            add_settings_error('ouinpo_ref_bo', 'domain_deleted', 'Domaine BO retiré du registre. Les compétences existantes ne sont pas supprimées.', 'updated');
            return;
        }
    }

    private static function referentielCompetencyReferenceCount(int $competencyId): int
    {
        global $wpdb;

        $prefixExo = $wpdb->prefix . 'ouin_exo_';
        $prefixFc  = $wpdb->prefix . 'ouin_fc_';

        $checks = [
            [$prefixExo . 'post_competency', 'competency_id'],
            [$prefixExo . 'exercise_competency', 'competency_id'],
            [$prefixExo . 'user_competencies', 'competency_id'],
            [$prefixExo . 'competency_teaching', 'competency_id'],
            [$prefixExo . 'assessment_competencies', 'competency_id'],
            [$prefixExo . 'assessment_results', 'competency_id'],
            [$prefixFc . 'card_competency', 'competency_id'],
        ];

        $total = 0;

        foreach ($checks as [$table, $column]) {
            if (!self::tableExists($table)) {
                continue;
            }

            $total += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE {$column} = %d",
                $competencyId
            ));
        }

        return $total;
    }

    public static function renderEvaluationsHub(): void
    {
        $tab = self::currentTab('ds');

        self::pageIntro('Évaluations', 'Devoirs surveillés, conception de devoirs et corrections assistées par IA.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-evaluations');

        $tabs = [
            'ds'          => 'Devoirs surveillés',
            'builder'     => 'Concepteur',
            'corrections' => 'Corrections IA',
        ];

        if (!isset($tabs[$tab])) {
            $tab = 'ds';
        }

        self::subTabs('ouinpo-suite-evaluations', $tabs, $tab);

        if ($tab === 'ds') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Devoirs surveillés',
                    'Créer et gérer les DS.',
                    admin_url('admin.php?page=ouinpo-assessments')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'builder') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php

                self::quickAction(
                    'Concepteur de devoirs',
                    'Composer un devoir à partir des exercices du catalogue.',
                    admin_url('admin.php?page=ouinpo-assessment-builder')
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'corrections') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_ASSESSMENTS)) {
                    self::quickAction(
                        'Correction IA',
                        'Corriger des copies numérisées avec le workflow scans/OCR.',
                        admin_url('admin.php?page=ouinpo-ai-corrections')
                    );

                    self::quickAction(
                        'Correction IA fichiers',
                        'Corriger des fichiers rendus par les élèves.',
                        admin_url('admin.php?page=ouinpo-ai-file-corrections')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Corrections IA</h3>
                        <p>Les corrections assistées par IA sont réservées aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        }

        self::endPage();
    }

    public static function renderAiHub(): void
    {
        $aiTabs = [];

        if (ModuleSettings::isEnabled('segfault')) {
            $aiTabs['segfault'] = 'SegFault';
        }

        if (ModuleSettings::isEnabled('gate')) {
            $aiTabs['gate'] = 'Gate';
        }

        if (ModuleSettings::isEnabled('rechtext')) {
            $aiTabs['rechtext'] = 'Recherche textuelle';
        }

        if (ModuleSettings::isEnabled('projects')) {
            $aiTabs['projects'] = 'Projects';
        }

        $defaultTab = array_key_first($aiTabs) ?: 'none';
        $tab = self::currentTab($defaultTab);

        if (!isset($aiTabs[$tab])) {
            $tab = $defaultTab;
        }

        $stats = self::dashboardStats();

        self::pageIntro('IA & parcours', 'Outils d’accompagnement, recommandations, parcours et assistants.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-ai');

        if (empty($aiTabs)) {
            ?>
            <div class="card ouinpo-suite-card-bounded">
                <h2 class="ouinpo-suite-card-title">IA & parcours</h2>
                <p>Aucun module IA ou parcours n’est activé.</p>
            </div>
            <?php
            self::endPage();
            return;
        }

        self::subTabs('ouinpo-suite-ai', $aiTabs, $tab);

        if ($tab === 'segfault') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Suggestions',
                    ($stats['suggestions_total'] !== null ? number_format_i18n($stats['suggestions_total']) : '—'),
                    'suggestions enregistrées',
                    Capabilities::can(Capabilities::MANAGE_AI) ? admin_url('admin.php?page=ouinpo-segfault') : null
                );

                if (Capabilities::can(Capabilities::MANAGE_AI)) {
                    self::quickAction(
                        'Ouvrir SegFault',
                        'Accéder aux outils, sources, indexation et paramètres SegFault.',
                        admin_url('admin.php?page=ouinpo-segfault')
                    );

                    self::quickAction(
                        'Suivi élèves SegFault',
                        'Consulter le suivi des élèves lié à SegFault.',
                        admin_url('admin.php?page=ouinpo-segfault-progress')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">SegFault</h3>
                        <p>Les réglages SegFault sont réservés aux administrateurs.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'gate') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::metricCard(
                    'Progressions Gate',
                    ($stats['gate_progress'] !== null ? number_format_i18n($stats['gate_progress']) : '—'),
                    'entrées de progression',
                    Capabilities::can(Capabilities::MANAGE_AI) ? admin_url('admin.php?page=ouinpo') : null
                );

                if (Capabilities::can(Capabilities::MANAGE_AI)) {
                    self::quickAction(
                        'Ouvrir Gate',
                        'Accéder au suivi global et aux certificats.',
                        admin_url('admin.php?page=ouinpo')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Gate</h3>
                        <p>L’accès à Gate est réservé aux profils autorisés.</p>
                    </div>
                    <?php
                }
                ?>
            </div>
            <?php
        } elseif ($tab === 'rechtext') {
            ?>
            <div class="ouinpo-suite-grid">
                <div class="card ouinpo-suite-card">
                    <h3 class="ouinpo-suite-card-title">Recherche textuelle</h3>
                    <p>
                        Le module Recherche textuelle fournit principalement un shortcode pédagogique
                        pour visualiser la recherche dans un texte. Il n’a pas encore d’écran d’administration dédié.
                    </p>
                    <p><code>[ouinpo_recherche_textuelle]</code></p>
                </div>
            </div>
            <?php
        } elseif ($tab === 'projects') {
            ?>
            <div class="ouinpo-suite-grid">
                <div class="card ouinpo-suite-card">
                    <h3 class="ouinpo-suite-card-title">Projects</h3>
                    <p>
                        Les assistants Projects restent optionnels : l'IA globale et l'IA eleve Projects
                        doivent etre activees explicitement avant usage.
                    </p>
                    <p>
                        <?php self::statusBadge(((int) get_option('ouinpo_ai_enabled', 0) === 1), 'IA active', 'IA desactivee'); ?>
                        <?php self::statusBadge(((int) get_option('ouinpo_projects_student_ai_enabled', 0) === 1), 'IA eleve active', 'IA eleve fermee'); ?>
                    </p>
                    <p class="ouinpo-suite-bottomless">
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ouinpo-projects')); ?>">Ouvrir Projects</a>
                        <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page=ouinpo-suite-settings&tab=ai')); ?>">Reglages IA</a>
                    </p>
                </div>
                <div class="card ouinpo-suite-card">
                    <h3 class="ouinpo-suite-card-title">Confirmation</h3>
                    <p>
                        Les suggestions enseignant peuvent creer des taches, livrables ou liens competence
                        uniquement apres selection et confirmation dans l'interface Projects.
                    </p>
                </div>
            </div>
            <?php
        }

        self::endPage();
    }

    private static function renderAiSettingsEntry(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_AI)) {
            ?>
            <div class="card ouinpo-suite-card-bounded">
                <h2 class="ouinpo-suite-card-title">IA</h2>
                <p>Les reglages IA sont reserves aux profils autorises.</p>
            </div>
            <?php
            return;
        }

        $segfaultEnabled = ModuleSettings::isEnabled('segfault');
        $aiEnabled = ((int) get_option('ouinpo_ai_enabled', 0) === 1);
        $publicAiEnabled = ((int) get_option('ouinpo_ai_public_enabled', 0) === 1);
        $projectsStudentAiEnabled = ((int) get_option('ouinpo_projects_student_ai_enabled', 0) === 1);
        $writtenSubjectAnswersAiEnabled = AiSettings::enabled_for_usage('written_subject_answers');
        $writtenSubjectReportAiEnabled = AiSettings::enabled_for_usage('written_subject_report');
        ?>
        <div class="ouinpo-suite-grid">
            <div class="card ouinpo-suite-card">
                <h3 class="ouinpo-suite-card-title">Reglages IA</h3>
                <p>
                    Les reglages complets de l'IA se trouvent dans l'ecran SegFault :
                    activation globale, IA publique, usages, fournisseurs, cles API, modeles,
                    quotas, prompts, personas, RAG et logs.
                </p>
                <p>
                    <?php self::statusBadge($aiEnabled, 'IA active', 'IA desactivee'); ?>
                    <?php self::statusBadge($publicAiEnabled, 'IA publique active', 'IA publique fermee'); ?>
                    <?php self::statusBadge($projectsStudentAiEnabled, 'IA eleve Projects active', 'IA eleve Projects fermee'); ?>
                    <?php self::statusBadge($writtenSubjectAnswersAiEnabled, 'Annales écrites : aide réponses active', 'Annales écrites : aide réponses désactivée'); ?>
                    <?php self::statusBadge($writtenSubjectReportAiEnabled, 'Annales écrites : rapport actif', 'Annales écrites : rapport désactivé'); ?>
                </p>
                <?php if ($segfaultEnabled): ?>
                    <p class="ouinpo-suite-bottomless">
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ouinpo-segfault')); ?>">
                            Ouvrir les reglages IA
                        </a>
                    </p>
                <?php else: ?>
                    <p class="description">
                        Le module SegFault est desactive. Active-le dans l'onglet Modules pour afficher le formulaire IA complet.
                    </p>
                <?php endif; ?>
            </div>

            <div class="card ouinpo-suite-card">
                <h3 class="ouinpo-suite-card-title">Acces publics</h3>
                <p>Les routes anonymes des exercices, indices, solutions, sujets pratiques et fichiers associes se reglent aussi dans l'ecran IA.</p>
                <p>
                    <?php self::statusBadge(((int) get_option('ouinpo_public_exercises_enabled', 0) === 1), 'Exercices publics', 'Exercices connectes'); ?>
                    <?php self::statusBadge(((int) get_option('ouinpo_public_solutions_enabled', 0) === 1), 'Solutions publiques', 'Solutions connectees'); ?>
                    <?php self::statusBadge(AiSettings::public_written_subjects_enabled(), 'Annales écrites publiques', 'Annales écrites connectées'); ?>
                    <?php self::statusBadge(AiSettings::public_written_files_enabled(), 'Fichiers annales publics', 'Fichiers annales fermés'); ?>
                    <?php self::statusBadge(AiSettings::public_written_answer_zones_enabled(), 'Réponses anonymes visibles', 'Réponses anonymes fermées'); ?>
                    <?php self::statusBadge(AiSettings::public_written_ai_enabled(), 'IA publique annales active', 'IA publique annales désactivée'); ?>
                </p>
            </div>
        </div>
        <?php
    }

    private static function renderDiagnosticHub(): void
    {
        global $wpdb;

        $upload = wp_upload_dir();
        $upload_ok = empty($upload['error']) && !empty($upload['basedir']) && is_writable((string) $upload['basedir']);
        $fkFailures = get_option('ouinpo_suite_fk_failures', []);
        $fkFailureCount = is_array($fkFailures) ? count($fkFailures) : 0;
        $blockedPracticalFiles = class_exists(\Ouinpo\Exercises\PracticalFiles::class)
            ? \Ouinpo\Exercises\PracticalFiles::count_blocked_existing_files()
            : 0;

        $environment = [
            'Version OuInPo Suite' => defined('OUINPO_SUITE_VERSION') ? OUINPO_SUITE_VERSION : '—',
            'Version WordPress'    => get_bloginfo('version'),
            'Version PHP'          => PHP_VERSION,
            'Préfixe des tables'   => $wpdb->prefix,
            'Jeu de caractères BD' => $wpdb->get_charset_collate(),
            'Fuseau horaire'       => wp_timezone_string() ?: '—',
            'Dossier uploads'      => $upload_ok ? 'Accessible en écriture' : 'À vérifier',
        ];

        $options = [
            'Version BD suite'       => (string) get_option('ouinpo_suite_version', 'non installée'),
            'Version BD exercices'   => (string) get_option('ouinpo_exo_db_version', 'non installée'),
            'Version BD flashcards'  => (string) get_option('ouinpo_flashcards_db_version', 'non installée'),
            'IA Albert'              => ((int) get_option('ouinpo_sf_albert_enabled', 0) === 1) ? 'Activée' : 'Désactivée',
            'IA publique Albert'     => ((int) get_option('ouinpo_sf_public_albert_enabled', 0) === 1) ? 'Activée' : 'Désactivée',
            'Clé IA unifiée'         => AiSettings::secret_status_label('ouinpo_ai_api_key'),
            'Clé Albert'             => AiSettings::secret_status_label('ouinpo_sf_albert_api_key'),
            'Clé OpenAI'             => AiSettings::secret_status_label('ouinpo_sf_openai_api_key'),
            'Index WXR SegFault'     => trim((string) get_option('ouinpo_sf_wxr_path', '')) !== '' ? 'Chemin configuré' : 'Non configuré',
        ];
        ?>
        <div class="notice notice-info ouinpo-suite-notice">
            <p class="ouinpo-suite-no-margin">
                <strong>Diagnostic de diffusion.</strong>
                Cette page sert à vérifier qu’une installation OuInPo est saine et à repérer ce qui ne doit jamais partir dans une archive partagée : clés API, données élèves, logs, réponses, chemins locaux.
            </p>
        </div>

        <div class="ouinpo-suite-grid ouinpo-suite-grid-spaced">
            <?php
            self::renderKeyValueCard('Environnement', $environment);
            $options['Contraintes SQL SegFault'] = $fkFailureCount === 0 ? 'OK' : $fkFailureCount . ' échec(s) à vérifier';
            $options['Fichiers pratiques bloqués'] = $blockedPracticalFiles === 0 ? 'OK' : $blockedPracticalFiles . ' fichier(s) masqué(s) par sécurité';
            self::renderKeyValueCard('Options principales', $options);
            self::renderKeyValueCard('Quotas IA / Albert', self::aiQuotaDiagnosticRows());
            ?>
        </div>
        <?php
        self::renderAiQuotaWarnings();
        self::renderTablesDiagnostic();
        self::renderProjectsIntegrityDiagnostic();
        self::renderDistributionWarnings();
    }

    private static function renderKeyValueCard(string $title, array $rows): void
    {
        ?>
        <div class="card ouinpo-suite-card">
            <h2 class="ouinpo-suite-card-title"><?php echo esc_html($title); ?></h2>
            <table class="widefat striped">
                <tbody>
                    <?php foreach ($rows as $label => $value): ?>
                        <tr>
                            <th class="ouinpo-suite-col-42"><?php echo esc_html((string) $label); ?></th>
                            <td><?php echo esc_html((string) $value); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function aiQuotaDiagnosticRows(): array
    {
        return [
            'Public anonyme / IP / minute' => AiSettings::quota('ouinpo_ai_public_ip_per_minute'),
            'Public anonyme / IP / jour' => AiSettings::quota('ouinpo_ai_public_ip_per_day'),
            'Public global / minute' => AiSettings::quota('ouinpo_ai_public_global_per_minute'),
            'Public global / jour' => AiSettings::quota('ouinpo_ai_public_global_per_day'),
            'Eleve connecte / minute' => AiSettings::quota('ouinpo_ai_student_per_minute'),
            'Eleve connecte / jour' => AiSettings::quota('ouinpo_ai_student_per_day'),
            'Correction exercice / minute' => AiSettings::quota('ouinpo_ai_exercise_ai_per_minute'),
            'Correction exercice / jour' => AiSettings::quota('ouinpo_ai_exercise_ai_per_day'),
            'Sujet pratique / minute' => AiSettings::quota('ouinpo_ai_practical_ai_per_minute'),
            'Sujet pratique / jour' => AiSettings::quota('ouinpo_ai_practical_ai_per_day'),
            'Enseignant / minute' => AiSettings::quota('ouinpo_ai_teacher_per_minute'),
            'Enseignant / jour' => AiSettings::quota('ouinpo_ai_teacher_per_day'),
            'Projects IA eleve / minute' => AiSettings::quota('ouinpo_ai_projects_student_per_minute'),
            'Projects IA eleve / jour' => AiSettings::quota('ouinpo_ai_projects_student_per_day'),
            'Projects IA eleve / tokens' => AiSettings::maxTokens('ouinpo_ai_projects_student_max_tokens'),
            'Reference Albert indicative' => 'openai/gpt-oss-120b : 50 RPM / 5000 RPD',
        ];
    }

    private static function aiQuotaWarnings(): array
    {
        $known_rpm = 50;
        $known_rpd = 5000;
        $warnings = [];

        foreach ([
            'Public anonyme / IP / minute' => ['ouinpo_ai_public_ip_per_minute', $known_rpm],
            'Public global / minute' => ['ouinpo_ai_public_global_per_minute', $known_rpm],
            'Eleve connecte / minute' => ['ouinpo_ai_student_per_minute', $known_rpm],
            'Correction exercice / minute' => ['ouinpo_ai_exercise_ai_per_minute', $known_rpm],
            'Sujet pratique / minute' => ['ouinpo_ai_practical_ai_per_minute', $known_rpm],
            'Enseignant / minute' => ['ouinpo_ai_teacher_per_minute', $known_rpm],
            'Projects IA eleve / minute' => ['ouinpo_ai_projects_student_per_minute', $known_rpm],
            'Public anonyme / IP / jour' => ['ouinpo_ai_public_ip_per_day', $known_rpd],
            'Public global / jour' => ['ouinpo_ai_public_global_per_day', $known_rpd],
            'Eleve connecte / jour' => ['ouinpo_ai_student_per_day', $known_rpd],
            'Correction exercice / jour' => ['ouinpo_ai_exercise_ai_per_day', $known_rpd],
            'Sujet pratique / jour' => ['ouinpo_ai_practical_ai_per_day', $known_rpd],
            'Enseignant / jour' => ['ouinpo_ai_teacher_per_day', $known_rpd],
            'Projects IA eleve / jour' => ['ouinpo_ai_projects_student_per_day', $known_rpd],
        ] as $label => [$option, $limit]) {
            $value = AiSettings::quota($option);
            if ($value > $limit) {
                $warnings[] = sprintf('%s configure a %d, au-dessus de la reference Albert %d.', $label, $value, $limit);
            }
        }

        return $warnings;
    }

    private static function renderAiQuotaWarnings(): void
    {
        $warnings = self::aiQuotaWarnings();

        if (empty($warnings)) {
            return;
        }
        ?>
        <div class="notice notice-warning ouinpo-suite-notice">
            <p><strong>Quotas IA / Albert :</strong> certains quotas internes depassent les limites Albert connues. Cela peut provoquer une saturation, une indisponibilite temporaire ou un epuisement du quota quotidien.</p>
            <ul>
                <?php foreach ($warnings as $warning): ?>
                    <li><?php echo esc_html($warning); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }

    private static function diagnosticTableGroups(): array
    {
        global $wpdb;

        $p = $wpdb->prefix;

        return [
            'Noyau OuInPo / Gate' => [
                $p . 'ouinpo_progress'   => 'Progression Gate',
                $p . 'ouinpo_logs'       => 'Logs Gate',
                $p . 'ouinpo_signatures' => 'Signatures / certificats',
            ],
            'SegFault / parcours' => [
                $p . 'ouin_sf_paths'        => 'Parcours individualisés',
                $p . 'ouin_sf_path_items'   => 'Éléments de parcours',
                $p . 'ouin_sf_path_targets' => 'Affectations de parcours',
                $p . 'ouin_sf_suggestions'  => 'Suggestions IA / exercices',
            ],
            'Exercices' => [
                $p . 'ouin_exo_academic_years'          => 'Années scolaires',
                $p . 'ouin_exo_school_levels'           => 'Niveaux',
                $p . 'ouin_exo_groups'                  => 'Classes / groupes',
                $p . 'ouin_exo_group_members'           => 'Membres des classes',
                $p . 'ouin_exo_exercises'               => 'Exercices',
                $p . 'ouin_exo_exercise_school_level'   => 'Niveaux des exercices',
                $p . 'ouin_exo_difficulties'            => 'Difficultés',
                $p . 'ouin_exo_hints'                   => 'Indices',
                $p . 'ouin_exo_solutions'               => 'Solutions',
                $p . 'ouin_exo_competencies'            => 'Compétences BO',
                $p . 'ouin_exo_exercise_competency'     => 'Liens exercices / compétences',
                $p . 'ouin_exo_post_competency'         => 'Liens cours / compétences',
                $p . 'ouin_exo_user_status'             => 'Statuts élèves',
                $p . 'ouin_exo_user_reveals'            => 'Indices / solutions révélés',
                $p . 'ouin_exo_user_competencies'       => 'Compétences élèves',
                $p . 'ouin_exo_competency_teaching'     => 'Compétences vues en classe',
                $p . 'ouin_exo_exam_meta'               => 'Métadonnées bac',
                $p . 'ouin_exo_practical_calls'         => 'Appels pratiques',
                $p . 'ouin_exo_practical_files'         => 'Fichiers pratiques',
                $p . 'ouin_exo_practical_call_attempts' => 'Tentatives pratiques',
                $p . 'ouin_exo_practical_call_status'   => 'Statuts pratiques',
                $p . 'ouin_exo_badges'                  => 'Badges',
                $p . 'ouin_exo_user_badges'             => 'Badges élèves',
                $p . 'ouin_exo_assessments'             => 'Devoirs',
                $p . 'ouin_exo_assessment_items'        => 'Exercices des devoirs',
                $p . 'ouin_exo_assessment_competencies' => 'Compétences des devoirs',
                $p . 'ouin_exo_assessment_results'      => 'Résultats des devoirs',
                $p . 'ouin_exo_assessment_attendance'   => 'Présences aux devoirs',
                $p . 'ouin_exo_ai_attempts'             => 'Tentatives IA',
            ],
            'Flashcards' => [
                $p . 'ouin_fc_decks'           => 'Paquets de cartes',
                $p . 'ouin_fc_cards'           => 'Cartes',
                $p . 'ouin_fc_card_competency' => 'Liens cartes / compétences',
                $p . 'ouin_fc_user_cards'      => 'État des cartes par élève',
                $p . 'ouin_fc_reviews'         => 'Historique de révision',
            ],
            'Projects' => [
                $p . 'ouinpo_projects'                 => 'Projets BTS SIO',
                $p . 'ouinpo_project_members'          => 'Membres des projets',
                $p . 'ouinpo_project_columns'          => 'Colonnes Kanban',
                $p . 'ouinpo_project_tasks'            => 'Taches',
                $p . 'ouinpo_project_task_comments'    => 'Commentaires',
                $p . 'ouinpo_project_checklist_items'  => 'Checklist',
                $p . 'ouinpo_project_logs'             => 'Journaux de bord',
                $p . 'ouinpo_project_deliverables'     => 'Livrables',
                $p . 'ouinpo_project_evidence'         => 'Preuves',
                $p . 'ouinpo_project_competency_links' => 'Liens competences',
            ],
        ];
    }

    private static function renderTablesDiagnostic(): void
    {
        ?>
        <div class="card ouinpo-suite-card-bounded ouinpo-suite-card-spaced">
            <h2 class="ouinpo-suite-card-title">Tables attendues</h2>
            <p class="ouinpo-suite-muted">
                Les compteurs sont utiles pour vérifier une installation. Pour une archive de diffusion, les tables contenant des données élèves doivent être vides ou absentes du paquet exporté.
            </p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th class="ouinpo-suite-col-22">Module</th>
                        <th>Table</th>
                        <th class="ouinpo-suite-col-26">Rôle</th>
                        <th class="ouinpo-suite-col-12">État</th>
                        <th class="ouinpo-suite-col-10">Lignes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (self::diagnosticTableGroups() as $group => $tables): ?>
                        <?php foreach ($tables as $table => $label): ?>
                            <?php
                            $exists = self::tableExists($table);
                            $count = $exists ? self::safeTableCount($table) : null;
                            ?>
                            <tr>
                                <td><?php echo esc_html((string) $group); ?></td>
                                <td><code><?php echo esc_html((string) $table); ?></code></td>
                                <td><?php echo esc_html((string) $label); ?></td>
                                <td><?php self::statusBadge($exists, 'OK', 'Absente'); ?></td>
                                <td><?php echo $count === null ? '—' : esc_html(number_format_i18n($count)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function projectsIntegrityChecks(): array
    {
        global $wpdb;

        $p = $wpdb->prefix;
        $projects = $p . 'ouinpo_projects';
        $columns = $p . 'ouinpo_project_columns';
        $tasks = $p . 'ouinpo_project_tasks';
        $deliverables = $p . 'ouinpo_project_deliverables';
        $evidence = $p . 'ouinpo_project_evidence';
        $links = $p . 'ouinpo_project_competency_links';

        return [
            [
                'label' => 'Taches dont le projet n existe plus',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$tasks} t LEFT JOIN {$projects} p ON p.id = t.project_id WHERE p.id IS NULL",
                    [$tasks, $projects]
                ),
                'action' => 'Verifier le projet d origine avant archivage ou rattachement manuel.',
            ],
            [
                'label' => 'Taches dont la colonne n existe plus',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$tasks} t LEFT JOIN {$columns} c ON c.id = t.column_id WHERE c.id IS NULL",
                    [$tasks, $columns]
                ),
                'action' => 'Recreer une colonne Kanban puis deplacer les taches concernees.',
            ],
            [
                'label' => 'Colonnes sans projet',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$columns} c LEFT JOIN {$projects} p ON p.id = c.project_id WHERE p.id IS NULL",
                    [$columns, $projects]
                ),
                'action' => 'Controler le projet attendu avant nettoyage manuel.',
            ],
            [
                'label' => 'Livrables sans projet',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$deliverables} d LEFT JOIN {$projects} p ON p.id = d.project_id WHERE p.id IS NULL",
                    [$deliverables, $projects]
                ),
                'action' => 'Rattacher ou archiver apres verification pedagogique.',
            ],
            [
                'label' => 'Preuves sans projet',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$evidence} e LEFT JOIN {$projects} p ON p.id = e.project_id WHERE p.id IS NULL",
                    [$evidence, $projects]
                ),
                'action' => 'Verifier les fichiers et le contexte avant toute action.',
            ],
            [
                'label' => 'Liens competences sans projet',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$links} l LEFT JOIN {$projects} p ON p.id = l.project_id WHERE p.id IS NULL",
                    [$links, $projects]
                ),
                'action' => 'Recreer le rattachement projet ou supprimer manuellement le lien obsolete.',
            ],
            [
                'label' => 'Liens competences sans objet',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*)
                     FROM {$links} l
                     LEFT JOIN {$projects} op ON l.object_type = 'project' AND op.id = l.object_id
                     LEFT JOIN {$tasks} ot ON l.object_type = 'task' AND ot.id = l.object_id
                     LEFT JOIN {$deliverables} od ON l.object_type = 'deliverable' AND od.id = l.object_id
                     LEFT JOIN {$evidence} oe ON l.object_type = 'evidence' AND oe.id = l.object_id
                     WHERE (l.object_type = 'project' AND op.id IS NULL)
                        OR (l.object_type = 'task' AND ot.id IS NULL)
                        OR (l.object_type = 'deliverable' AND od.id IS NULL)
                        OR (l.object_type = 'evidence' AND oe.id IS NULL)
                        OR l.object_type NOT IN ('project', 'task', 'deliverable', 'evidence')",
                    [$links, $projects, $tasks, $deliverables, $evidence]
                ),
                'action' => 'Ouvrir le projet et recreer le lien competence correct.',
            ],
            [
                'label' => 'Projets sans colonne Kanban',
                'count' => self::projectsIntegrityCount(
                    "SELECT COUNT(*) FROM {$projects} p LEFT JOIN {$columns} c ON c.project_id = p.id WHERE c.id IS NULL",
                    [$projects, $columns]
                ),
                'action' => 'Recreer les colonnes par defaut depuis l administration Projects.',
            ],
        ];
    }

    private static function projectsIntegrityCount(string $sql, array $tables): ?int
    {
        global $wpdb;

        foreach ($tables as $table) {
            if (!self::tableExists((string) $table)) {
                return null;
            }
        }

        $value = $wpdb->get_var($sql);

        return ($value === null) ? null : (int) $value;
    }

    private static function renderProjectsIntegrityDiagnostic(): void
    {
        if (!ModuleSettings::isEnabled('projects')) {
            return;
        }

        $checks = self::projectsIntegrityChecks();
        ?>
        <div class="card ouinpo-suite-card-bounded ouinpo-suite-card-spaced">
            <h2 class="ouinpo-suite-card-title">Integrite Projects</h2>
            <p class="ouinpo-suite-muted">
                Ce diagnostic signale uniquement les incoherences relationnelles. Aucune donnee projet n est modifiee automatiquement.
            </p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Controle</th>
                        <th class="ouinpo-suite-col-12">Anomalies</th>
                        <th>Action recommandee</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($checks as $check): ?>
                        <?php $count = $check['count']; ?>
                        <tr>
                            <td><?php echo esc_html((string) $check['label']); ?></td>
                            <td><?php echo $count === null ? '—' : esc_html(number_format_i18n((int) $count)); ?></td>
                            <td>
                                <?php
                                if ($count === null) {
                                    self::statusBadge(false, 'Table absente', 'Table absente');
                                } elseif ((int) $count === 0) {
                                    self::statusBadge(true, 'OK', 'OK');
                                } else {
                                    self::statusBadge(false, 'A verifier', 'A verifier');
                                    echo '<br><span class="ouinpo-suite-muted">' . esc_html((string) $check['action']) . '</span>';
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function renderDistributionWarnings(): void
    {
        global $wpdb;

        $sensitiveTables = [
            $wpdb->prefix . 'ouinpo_logs'                    => 'réponses aux énigmes / exercices interactifs',
            $wpdb->prefix . 'ouinpo_progress'                => 'progression Gate',
            $wpdb->prefix . 'ouinpo_signatures'              => 'signatures et messages',
            $wpdb->prefix . 'ouin_exo_group_members'         => 'composition des classes',
            $wpdb->prefix . 'ouin_exo_user_status'           => 'statuts d’exercices par élève',
            $wpdb->prefix . 'ouin_exo_user_reveals'          => 'indices et solutions révélés',
            $wpdb->prefix . 'ouin_exo_user_competencies'     => 'compétences attribuées aux élèves',
            $wpdb->prefix . 'ouin_exo_user_badges'           => 'badges attribués',
            $wpdb->prefix . 'ouin_exo_assessment_results'    => 'résultats de devoirs',
            $wpdb->prefix . 'ouin_exo_assessment_attendance' => 'présences aux devoirs',
            $wpdb->prefix . 'ouin_exo_ai_attempts'           => 'traces de tentatives IA',
            $wpdb->prefix . 'ouin_fc_user_cards'             => 'état des flashcards par élève',
            $wpdb->prefix . 'ouin_fc_reviews'                => 'historique des révisions',
            $wpdb->prefix . 'ouin_sf_suggestions'            => 'suggestions personnalisées',
            $wpdb->prefix . 'ouinpo_project_members'         => 'membres des projets',
            $wpdb->prefix . 'ouinpo_project_logs'            => 'journaux de bord projets',
            $wpdb->prefix . 'ouinpo_project_evidence'        => 'preuves et traces projets',
        ];
        ?>
        <div class="card ouinpo-suite-card-bounded ouinpo-suite-card-spaced">
            <h2 class="ouinpo-suite-card-title">Contrôle avant partage</h2>
            <p class="ouinpo-suite-muted">
                Ces éléments ne doivent pas être inclus dans une archive destinée à d’autres professeurs.
            </p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Élément sensible</th>
                        <th class="ouinpo-suite-col-16">Lignes</th>
                        <th class="ouinpo-suite-col-22">Conclusion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sensitiveTables as $table => $label): ?>
                        <?php $count = self::safeTableCount($table); ?>
                        <tr>
                            <td>
                                <code><?php echo esc_html($table); ?></code><br>
                                <span class="ouinpo-suite-muted"><?php echo esc_html($label); ?></span>
                            </td>
                            <td><?php echo $count === null ? '—' : esc_html(number_format_i18n($count)); ?></td>
                            <td>
                                <?php
                                if ($count === null || $count === 0) {
                                    self::statusBadge(true, 'OK', 'OK');
                                } else {
                                    self::statusBadge(false, 'Ne pas exporter', 'Ne pas exporter');
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><code>ouinpo_ai_api_key</code><br><span class="ouinpo-suite-muted">clé API IA unifiée</span></td>
                        <td>—</td>
                        <td><?php self::statusBadge(!AiSettings::secret_configured('ouinpo_ai_api_key'), 'Absente', 'Présente : ne pas exporter'); ?></td>
                    </tr>
                    <tr>
                        <td><code>ouinpo_sf_albert_api_key</code><br><span class="ouinpo-suite-muted">clé API Albert</span></td>
                        <td>—</td>
                        <td><?php self::statusBadge(!AiSettings::secret_configured('ouinpo_sf_albert_api_key'), 'Absente', 'Présente : ne pas exporter'); ?></td>
                    </tr>
                    <tr>
                        <td><code>ouinpo_sf_openai_api_key</code><br><span class="ouinpo-suite-muted">clé API OpenAI</span></td>
                        <td>—</td>
                        <td><?php self::statusBadge(!AiSettings::secret_configured('ouinpo_sf_openai_api_key'), 'Absente', 'Présente : ne pas exporter'); ?></td>
                    </tr>
                    <tr>
                        <td><code>ouinpo_sf_wxr_path</code><br><span class="ouinpo-suite-muted">chemin local vers un export WordPress / RAG</span></td>
                        <td>—</td>
                        <td><?php self::statusBadge(trim((string) get_option('ouinpo_sf_wxr_path', '')) === '', 'Absent', 'Présent : chemin local à nettoyer'); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function renderAppearanceSettings(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            ?>
            <div class="notice notice-error">
                <p>Ces réglages sont réservés aux administrateurs.</p>
            </div>
            <?php
            return;
        }

        $option_name = 'ouinpo_suite_style_mode';

        $current = get_option($option_name, 'ouinpo');

        if (!in_array($current, ['ouinpo', 'neutral', 'bsio'], true)) {
            $current = 'ouinpo';
        }

        ?>
        <div class="card ouinpo-suite-card-bounded">
            <h2 class="ouinpo-suite-card-title">Apparence publique</h2>

            <p class="ouinpo-suite-muted">
                Choisissez le style utilisé par les pages publiques de la suite.
                Le style sobre est recommandé pour une installation partagée avec d’autres enseignants.
            </p>

            <form method="post" action="options.php">
                <?php settings_fields('ouinpo_suite_settings'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">Style de l’interface</th>
                            <td>
                                <fieldset>
                                    <label class="ouinpo-suite-settings-choice">
                                        <input
                                            type="radio"
                                            name="<?php echo esc_attr($option_name); ?>"
                                            value="ouinpo"
                                            <?php checked($current, 'ouinpo'); ?>
                                        >
                                        <strong>OuInPo</strong>
                                        <span class="ouinpo-suite-muted">
                                            — style actuel, plus marqué et pataphysique.
                                        </span>
                                    </label>

                                    <label class="ouinpo-suite-settings-choice">
                                        <input
                                            type="radio"
                                            name="<?php echo esc_attr($option_name); ?>"
                                            value="bsio"
                                            <?php checked($current, 'bsio'); ?>
                                        >
                                        <strong>B.S.I.O. &mdash; Bureau des Services Informatiques Ouinpiens</strong>
                                        <span class="ouinpo-suite-muted">
                                            &mdash; intranet clair, tickets, procedures et rapports d'incident.
                                        </span>
                                    </label>

                                    <label class="ouinpo-suite-settings-choice">
                                        <input
                                            type="radio"
                                            name="<?php echo esc_attr($option_name); ?>"
                                            value="neutral"
                                            <?php checked($current, 'neutral'); ?>
                                        >
                                        <strong>Sobre</strong>
                                        <span class="ouinpo-suite-muted">
                                            — style neutre, clair, adapté à une version partageable.
                                        </span>
                                    </label>

                                    <p class="description">
                                        Ce réglage ne supprime aucun fichier CSS. Il choisit simplement le thème chargé côté public.
                                    </p>
                                </fieldset>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button('Enregistrer l’apparence'); ?>
            </form>
        </div>
        <?php

        self::renderThemeCssDiagnostic();
    }

    private static function renderThemeCssDiagnostic(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            return;
        }

        $current = get_option('ouinpo_suite_style_mode', 'neutral');
        if (!in_array($current, ['neutral', 'ouinpo', 'bsio'], true)) {
            $current = 'neutral';
        }

        ?>
        <div class="card ouinpo-suite-card-bounded ouinpo-suite-card-spaced">
            <h2 class="ouinpo-suite-card-title">Diagnostic CSS thematique</h2>
            <p class="ouinpo-suite-muted">
                Mode de style actif : <strong><?php echo esc_html((string) $current); ?></strong>.
                Les CSS modules sont charges conditionnellement par shortcode ou par module ; leur presence ici indique seulement les fichiers et handles attendus.
            </p>

            <h3>Fichiers CSS attendus</h3>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th class="ouinpo-suite-col-22">Mode</th>
                        <th>Fichier</th>
                        <th class="ouinpo-suite-col-12">Etat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (self::themeCssExpectedFiles() as $row): ?>
                        <?php $exists = is_file(self::suiteRootPath($row['file'])); ?>
                        <tr>
                            <td><?php echo esc_html($row['mode']); ?></td>
                            <td><code><?php echo esc_html($row['file']); ?></code></td>
                            <td><?php self::statusBadge($exists, 'OK', 'Absent'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h3>Handles CSS attendus</h3>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th class="ouinpo-suite-col-26">Handle public</th>
                        <th class="ouinpo-suite-col-26">Handle theme attendu</th>
                        <th>Contexte</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (self::themeCssExpectedHandles() as $row): ?>
                        <tr>
                            <td><code><?php echo esc_html($row['public']); ?></code></td>
                            <td><code><?php echo esc_html($row['theme']); ?></code></td>
                            <td><?php echo esc_html($row['context']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function themeCssExpectedFiles(): array
    {
        $rows = [
            ['mode' => 'neutral', 'file' => 'assets/css/themes/neutral.css'],
            ['mode' => 'compat', 'file' => 'assets/css/themes/ouinpo.css'],
            ['mode' => 'compat', 'file' => 'assets/css/themes/bsio.css'],
        ];

        foreach (['ouinpo', 'bsio'] as $theme) {
            foreach (['foundation.css', 'content.css', 'components.css', 'legacy-overrides.css'] as $file) {
                $rows[] = ['mode' => $theme, 'file' => 'assets/css/themes/' . $theme . '/' . $file];
            }

            foreach (array_keys(self::themeCssModuleHandles()) as $module) {
                $rows[] = ['mode' => $theme, 'file' => 'assets/css/themes/' . $theme . '/modules/' . $module . '.css'];
            }
        }

        return $rows;
    }

    private static function themeCssExpectedHandles(): array
    {
        $rows = [
            [
                'public' => 'ouinpo-theme-css',
                'theme' => 'ouinpo-theme-css',
                'context' => 'Theme global : neutral.css ou pile decoupee foundation/content/components/legacy.',
            ],
            [
                'public' => '-',
                'theme' => 'ouinpo-theme-foundation-css',
                'context' => 'Couche theme foundation.',
            ],
            [
                'public' => '-',
                'theme' => 'ouinpo-theme-content-css',
                'context' => 'Couche theme content.',
            ],
            [
                'public' => '-',
                'theme' => 'ouinpo-theme-components-css',
                'context' => 'Couche theme components.',
            ],
            [
                'public' => '-',
                'theme' => 'ouinpo-theme-legacy-overrides-css',
                'context' => 'Couche finale legacy-overrides.',
            ],
        ];

        foreach (self::themeCssModuleHandles() as $module => $handles) {
            $rows[] = [
                'public' => $handles['public'],
                'theme' => $handles['theme'],
                'context' => $module,
            ];
        }

        return $rows;
    }

    private static function themeCssModuleHandles(): array
    {
        return [
            'exercises' => ['public' => 'ouinpo-exo-css', 'theme' => 'ouinpo-theme-exercises-css'],
            'practical' => ['public' => 'ouinpo-practical-css', 'theme' => 'ouinpo-theme-practical-css'],
            'written' => ['public' => 'ouinpo-written-css', 'theme' => 'ouinpo-theme-written-css'],
            'teacher' => ['public' => 'ouinpo-teacher-css', 'theme' => 'ouinpo-theme-teacher-css'],
            'flashcards' => ['public' => 'ouinpo-flashcards', 'theme' => 'ouinpo-theme-flashcards-css'],
            'segfault' => ['public' => 'ouinpo-sf', 'theme' => 'ouinpo-theme-segfault-css'],
            'rechtext' => ['public' => 'ouinpo-rechtext-css', 'theme' => 'ouinpo-theme-rechtext-css'],
            'projects' => ['public' => 'ouinpo-projects', 'theme' => 'ouinpo-theme-projects-css'],
            'submissions' => ['public' => 'ouinpo-submissions', 'theme' => 'ouinpo-theme-submissions-css'],
            'titles' => ['public' => 'ouinpo-titles-css', 'theme' => 'ouinpo-theme-titles-css'],
        ];
    }

    private static function suiteRootPath(string $relative): string
    {
        $root = defined('OUINPO_SUITE_DIR')
            ? (string) OUINPO_SUITE_DIR
            : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;

        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
    }

    private static function renderModulesSettings(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            ?>
            <div class="notice notice-error">
                <p>Ces réglages sont réservés aux administrateurs.</p>
            </div>
            <?php
            return;
        }

        $plugin = Bootstrap::makePlugin();

        $modules = [];
        foreach ($plugin->modules() as $module) {
            $modules[$module->id()] = $module->name();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ouinpo_suite_modules_nonce'])) {
            check_admin_referer('ouinpo_suite_modules', 'ouinpo_suite_modules_nonce');

            $posted = isset($_POST['ouinpo_suite_enabled_modules']) && is_array($_POST['ouinpo_suite_enabled_modules'])
                ? array_map('sanitize_key', wp_unslash($_POST['ouinpo_suite_enabled_modules']))
                : [];

            ModuleSettings::saveEnabledModules($posted);

            wp_safe_redirect(add_query_arg(
                [
                    'page'    => 'ouinpo-suite-settings',
                    'tab'     => 'modules',
                    'updated' => '1',
                ],
                admin_url('admin.php')
            ));
            exit;
        }

        $enabled = ModuleSettings::getEnabledModules();
        $locked  = ModuleSettings::lockedModules();

        if (isset($_GET['updated']) && $_GET['updated'] === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>Réglages des modules enregistrés.</p></div>';
        }
        ?>
        <div class="card ouinpo-suite-card-bounded">
            <h2 class="ouinpo-suite-card-title">Modules de la suite</h2>

            <p class="ouinpo-suite-muted">
                Désactiver un module empêche son chargement, ses menus, shortcodes ou fonctionnalités,
                mais ne supprime aucune table ni aucune donnée.
            </p>

            <form method="post">
                <?php wp_nonce_field('ouinpo_suite_modules', 'ouinpo_suite_modules_nonce'); ?>

                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th class="ouinpo-suite-col-22">État</th>
                            <th>Module</th>
                            <th class="ouinpo-suite-col-35">Remarque</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($modules as $id => $name): ?>
                            <?php
                            $isLocked  = in_array($id, $locked, true);
                            $isEnabled = in_array($id, $enabled, true) || $isLocked;
                            ?>
                            <tr>
                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="ouinpo_suite_enabled_modules[]"
                                            value="<?php echo esc_attr($id); ?>"
                                            <?php checked($isEnabled); ?>
                                            <?php disabled($isLocked); ?>
                                        >
                                        <?php echo $isEnabled ? 'Activé' : 'Désactivé'; ?>
                                    </label>

                                    <?php if ($isLocked): ?>
                                        <input type="hidden" name="ouinpo_suite_enabled_modules[]" value="<?php echo esc_attr($id); ?>">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html($name); ?></strong><br>
                                    <code><?php echo esc_html($id); ?></code>
                                </td>
                                <td>
                                    <?php if ($id === 'exercises'): ?>
                                        Socle de la suite. Non désactivable dans cette version.
                                    <?php elseif ($id === 'segfault'): ?>
                                        Chat, RAG, suggestions et parcours individualisés.
                                    <?php elseif ($id === 'flashcards'): ?>
                                        Cartes de révision et mémorisation.
                                    <?php elseif ($id === 'submissions'): ?>
                                        Dépôts élèves et ressources.
                                    <?php elseif ($id === 'projects'): ?>
                                        Suivi pedagogique de projets BTS SIO, Kanban et journal de bord.
                                    <?php elseif ($id === 'internships'): ?>
                                        Recherche de stage hebdomadaire et comptes rendus quotidiens avec captures. Page élève <code>[ouinpo_stages]</code>.
                                    <?php elseif ($id === 'sql_lab'): ?>
                                        Laboratoire SQLite WASM, bases individuelles et séances distribuées. Shortcode : [ouinpo_sql_lab].
                                    <?php elseif ($id === 'ticket_simulator'): ?>
                                        Simulation de centre de services : scénarios, tickets et suivi des tentatives.
                                    <?php elseif ($id === 'gate'): ?>
                                        Énigmes, progression Gate et certificats.
                                    <?php elseif ($id === 'rechtext'): ?>
                                        Recherche textuelle.
                                    <?php elseif ($id === 'meta'): ?>
                                        Balises meta, Open Graph et image sociale.
                                    <?php else: ?>
                                        Module optionnel.
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <p><?php submit_button('Enregistrer les modules', 'primary', 'submit', false); ?></p>
            </form>
        </div>
        <?php
    }

    private static function renderPedagogicalImportHub(): void
    {
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            ?>
            <div class="notice notice-error">
                <p>Import réservé aux administrateurs.</p>
            </div>
            <?php
            return;
        }

        $result = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ouinpo_pack_import_nonce'])) {
            check_admin_referer('ouinpo_pack_import', 'ouinpo_pack_import_nonce');

            $source = isset($_POST['ouinpo_pack_source'])
                ? sanitize_text_field((string) wp_unslash($_POST['ouinpo_pack_source']))
                : '';

            if ($source === 'bundled') {
                $pack = isset($_POST['ouinpo_pack_file'])
                    ? sanitize_file_name((string) wp_unslash($_POST['ouinpo_pack_file']))
                    : '';

                $path = trailingslashit(OUINPO_SUITE_DIR) . 'packs/' . $pack;

                if ($pack === '' || !str_ends_with($pack, '.json') || !self::isImportablePedagogicalPack($path)) {
                    $result = [
                        'ok' => false,
                        'message' => 'Pack intégré invalide.',
                        'details' => [],
                    ];
                } else {
                    $result = PedagogicalPackImporter::importFromFile($path);
                }
            } elseif ($source === 'upload') {
                if (
                    empty($_FILES['ouinpo_pack_upload'])
                    || !isset($_FILES['ouinpo_pack_upload']['tmp_name'])
                    || !is_uploaded_file((string) $_FILES['ouinpo_pack_upload']['tmp_name'])
                ) {
                    $result = [
                        'ok' => false,
                        'message' => 'Aucun fichier JSON envoyé.',
                        'details' => [],
                    ];
                } else {
                    $name = isset($_FILES['ouinpo_pack_upload']['name'])
                        ? sanitize_file_name((string) $_FILES['ouinpo_pack_upload']['name'])
                        : '';

                    if (!str_ends_with($name, '.json')) {
                        $result = [
                            'ok' => false,
                            'message' => 'Le fichier envoyé doit être un JSON.',
                            'details' => [],
                        ];
                    } else {
                        $result = PedagogicalPackImporter::importFromFile((string) $_FILES['ouinpo_pack_upload']['tmp_name']);
                    }
                }
            } else {
                $result = [
                    'ok' => false,
                    'message' => 'Source d’import inconnue.',
                    'details' => [],
                ];
            }
        }

        $packsDir = trailingslashit(OUINPO_SUITE_DIR) . 'packs/';
        $bundledPacks = [];

        if (is_dir($packsDir)) {
            foreach (glob($packsDir . '*.json') ?: [] as $file) {
                $base = basename($file);

                if ($base === 'ouinpo-pack.schema.json' || !self::isImportablePedagogicalPack($file)) {
                    continue;
                }

                $bundledPacks[] = $base;
            }

            sort($bundledPacks);
        }

        if ($result !== null) {
            $class = !empty($result['ok']) ? 'notice notice-success' : 'notice notice-error';
            ?>
            <div class="<?php echo esc_attr($class); ?> is-dismissible">
                <p><strong><?php echo esc_html((string) $result['message']); ?></strong></p>

                <?php if (!empty($result['details']) && is_array($result['details'])): ?>
                    <ul class="ouinpo-suite-disc-list">
                        <?php foreach ($result['details'] as $key => $value): ?>
                            <?php if ($key === 'warnings' && is_array($value)): ?>
                                <li>
                                    <strong>Avertissements :</strong>
                                    <?php echo esc_html((string) count($value)); ?>
                                </li>
                            <?php elseif ($key === 'errors' && is_array($value)): ?>
                                <li>
                                    <strong>Erreurs :</strong>
                                    <?php echo esc_html((string) count($value)); ?>
                                </li>
                            <?php elseif (!is_array($value)): ?>
                                <li>
                                    <?php echo esc_html((string) $key); ?> :
                                    <?php echo esc_html((string) $value); ?>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (!empty($result['details']['warnings']) && is_array($result['details']['warnings'])): ?>
                        <details>
                            <summary>Voir les avertissements</summary>
                            <ul class="ouinpo-suite-disc-list">
                                <?php foreach ($result['details']['warnings'] as $warning): ?>
                                    <li><?php echo esc_html((string) $warning); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>

                    <?php if (!empty($result['details']['errors']) && is_array($result['details']['errors'])): ?>
                        <details open>
                            <summary>Voir les erreurs</summary>
                            <ul class="ouinpo-suite-disc-list">
                                <?php foreach ($result['details']['errors'] as $error): ?>
                                    <li><?php echo esc_html((string) $error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php
        }

        ?>
        <div class="card ouinpo-suite-card-bounded">
            <h2 class="ouinpo-suite-card-title">Import pédagogique</h2>

            <p class="ouinpo-suite-muted">
                L'import peut traiter les niveaux, domaines, difficultes, competences, exercices,
                indices, solutions, metadonnees d'examen, sujets et fichiers pratiques, ainsi que les flashcards.
                Le contenu effectivement importe depend des sections presentes dans le fichier JSON.
            </p>

            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('ouinpo_pack_import', 'ouinpo_pack_import_nonce'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">Pack intégré</th>
                            <td>
                                <label>
                                    <input type="radio" name="ouinpo_pack_source" value="bundled" checked>
                                    Importer un pack fourni avec l’extension
                                </label>

                                <br><br>

                                <select name="ouinpo_pack_file">
                                    <?php if (!$bundledPacks): ?>
                                        <option value="">Aucun pack disponible</option>
                                    <?php else: ?>
                                        <?php foreach ($bundledPacks as $pack): ?>
                                            <option value="<?php echo esc_attr($pack); ?>">
                                                <?php echo esc_html($pack); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">Fichier externe</th>
                            <td>
                                <label>
                                    <input type="radio" name="ouinpo_pack_source" value="upload">
                                    Importer un fichier JSON depuis l’ordinateur
                                </label>

                                <br><br>

                                <input type="file" name="ouinpo_pack_upload" accept="application/json,.json">
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button('Importer le pack'); ?>
            </form>
        </div>
        <?php
    }

    public static function renderBadgesHub(): void
    {
        $tab = self::currentTab('catalogue');

        self::pageIntro(
            'Badges',
            'Gestion des badges, titres et attributions manuelles.'
        );

        self::tabs(self::mainTabs(), 'ouinpo-suite-badges');

        self::subTabs('ouinpo-suite-badges', [
            'catalogue'    => 'Catalogue des badges',
            'attributions' => 'Attributions manuelles',
        ], $tab);

        if ($tab === 'catalogue') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Catalogue des badges',
                    'Créer, modifier et organiser les badges disponibles.',
                    admin_url('admin.php?page=ouinpo-badges')
                );

                self::quickAction(
                    'Attributions manuelles',
                    'Attribuer ou retirer des badges à des élèves.',
                    admin_url('admin.php?page=ouinpo-badge-assignments')
                );
                ?>
            </div>
            <?php

        } elseif ($tab === 'attributions') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Attributions manuelles',
                    'Attribuer un badge à un élève, une classe ou vérifier les badges existants.',
                    admin_url('admin.php?page=ouinpo-badge-assignments')
                );

                self::quickAction(
                    'Catalogue des badges',
                    'Revenir à la gestion des badges.',
                    admin_url('admin.php?page=ouinpo-badges')
                );
                ?>
            </div>
            <?php
        }

        self::endPage();
    }

    public static function renderSettingsHub(): void
    {
        $tab = self::currentTab('modules');

        self::pageIntro('Réglages', 'Paramètres, diagnostic et maintenance légère de la suite.');
        self::tabs(self::mainTabs(), 'ouinpo-suite-settings');

        $settingsTabs = [
            'modules' => 'Modules',
            'appearance' => 'Apparence',
            'ai' => 'IA',
            'pages' => 'Pages & shortcodes',
            'rights' => 'Droits',
        ];

        if (ModuleSettings::isEnabled('meta')) {
            $settingsTabs['meta'] = 'Meta & Social';
        }

        $settingsTabs['import'] = 'Import pédagogique';
        $settingsTabs['diagnostic'] = 'Diagnostic';
        $settingsTabs['maintenance'] = 'Maintenance';

        if (!isset($settingsTabs[$tab])) {
            $tab = 'modules';
        }

        self::subTabs('ouinpo-suite-settings', $settingsTabs, $tab);

        if ($tab === 'modules') {
            self::renderModulesSettings();

        } elseif ($tab === 'appearance') {
            self::renderAppearanceSettings();

        } elseif ($tab === 'ai') {
            self::renderAiSettingsEntry();

        } elseif ($tab === 'pages') {
            settings_errors('ouinpo_suite_pages');
            PagesSetup::render();

        } elseif ($tab === 'rights') {
            RightsPage::render();

        } elseif ($tab === 'meta' && ModuleSettings::isEnabled('meta')) {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                if (Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
                    self::quickAction(
                        'Meta & Social',
                        'Gérer les balises meta, Open Graph et réglages sociaux.',
                        admin_url('admin.php?page=ouinpo-meta-social')
                    );
                } else {
                    ?>
                    <div class="card ouinpo-suite-card">
                        <h3 class="ouinpo-suite-card-title">Meta & Social</h3>
                        <p>Ces réglages avancés sont réservés aux administrateurs.</p>
                    </div>
                    <?php
                }

                self::quickAction(
                    'Retour au tableau de bord',
                    'Revenir à la vue d’ensemble de la suite.',
                    admin_url('admin.php?page=' . self::ROOT_SLUG)
                );
                ?>
            </div>
            <?php
        } elseif ($tab === 'import') {
            self::renderPedagogicalImportHub();

        } elseif ($tab === 'diagnostic') {
            self::renderDiagnosticHub();
        } elseif ($tab === 'maintenance') {
            ?>
            <div class="ouinpo-suite-grid">
                <?php
                self::quickAction(
                    'Importer des exercices',
                    'Accéder rapidement à l’écran d’import.',
                    admin_url('admin.php?page=ouinpo-import-exercises')
                );

                self::quickAction(
                    'Options exercices',
                    'Accéder aux réglages spécifiques du module Exercices.',
                    admin_url('admin.php?page=ouinpo-suite-contents&tab=options')
                );

                if (ModuleSettings::isEnabled('submissions')) {
                    self::quickAction(
                        'Voir les dépôts élèves',
                        'Consulter les productions récentes.',
                        admin_url('edit.php?post_type=ouinpo_submission')
                    );

                    self::quickAction(
                        'Voir les ressources prof',
                        'Accéder aux ressources pédagogiques.',
                        admin_url('edit.php?post_type=ouinpo_resource')
                    );
                }

                if (Capabilities::can(Capabilities::MANAGE_AI) && ModuleSettings::isEnabled('segfault')) {
                    self::quickAction(
                        'SegFault',
                        'Accéder aux réglages et outils SegFault.',
                        admin_url('admin.php?page=ouinpo-segfault')
                    );
                }
                ?>
            </div>

            <div class="card ouinpo-suite-card-bounded ouinpo-suite-card-spaced">
                <h2 class="ouinpo-suite-card-title">Rappel</h2>
                <p>Les opérations lourdes ou sensibles restent volontairement sur leurs écrans métier d’origine. Cette page sert surtout de point d’entrée, de contrôle et d’accès rapide.</p>
            </div>
            <?php
        }

        self::endPage();
    }
}
