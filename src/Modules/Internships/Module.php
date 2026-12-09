<?php
namespace Ouinpo\Suite\Modules\Internships;

use Ouinpo\Suite\Core\Admin\AdminMenuRegistry;
use Ouinpo\Suite\Core\Assets;
use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\ModuleInterface;
use Ouinpo\Suite\Core\Privacy\LearningAudiencePolicy;
use Ouinpo\Suite\Core\Privacy\LearningDataPolicy;

defined('ABSPATH') || exit;

final class Module implements ModuleInterface
{
    public const MENU = 'ouinpo-suite-stages';
    public const TAG = 'ouinpo_stages';

    public function id(): string { return 'internships'; }
    public function name(): string { return 'Suivi des stages'; }
    public function activate(): void {}
    public function deactivate(): void { Reminders::stop(); }

    public function boot(): void
    {
        Reports::install();
        Reminders::boot();
        add_shortcode(self::TAG, [Student::class, 'render']);
        add_action('template_redirect', [Student::class, 'handlePage']);
        add_action('admin_post_ouinpo_stage_image', [Screenshots::class, 'serve']);
        add_action('admin_post_ouinpo_stage_portfolio', [Portfolio::class, 'download']);
        add_action('admin_init', [Teacher::class, 'handlePost']);
        add_action('admin_menu', static function (): void {
            AdminMenuRegistry::addSuiteSubmenu('Suivi des stages', 'Suivi des stages',
                Capabilities::VIEW_STUDENT_DATA, self::MENU, [Teacher::class, 'render']);
        });
        add_action('admin_enqueue_scripts', static function (): void {
            if (self::param($_GET, 'page') === self::MENU) {
                self::styles();
            }
        });
    }

    public static function styles(): void
    {
        Assets::enqueueStyle('ouinpo-stages', 'assets/css/front/internships.css');
    }

    public static function isStudent(int $id): bool
    {
        return $id > 0 && user_can($id, Capabilities::SUBMIT_WORK)
            && LearningAudiencePolicy::isClassStudent($id)
            && (new LearningDataPolicy())->canStoreLearningData($id);
    }

    public static function canView(int $student): bool
    {
        return self::isStudent($student) && (get_current_user_id() === $student || Capabilities::can(Capabilities::VIEW_STUDENT_DATA));
    }

    public static function param(array $source, string $key, string $default = ''): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? wp_unslash($source[$key]) : $default;
    }
}
