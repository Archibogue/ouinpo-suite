<?php
namespace Ouinpo\Suite\Modules\SqlLab;

use Ouinpo\Suite\Core\ModuleInterface;

final class Module implements ModuleInterface
{
    public function id(): string { return 'sql_lab'; }
    public function name(): string { return 'Ouinpo SQL Lab'; }
    public function boot(): void { Lab::boot(); }
    public function activate(): void { Lab::install(); }
    public function deactivate(): void { /* Preserve student work. */ }
}
