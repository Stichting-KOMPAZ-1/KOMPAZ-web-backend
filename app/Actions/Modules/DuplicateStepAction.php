<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Models\Step;
use App\Models\User;
use App\Support\Access\ModuleAccess;
use App\Support\Modules\ContentCopy;

/** Copies a step with its blocks, at the end of its chapter. */
final readonly class DuplicateStepAction
{
    public function execute(User $actor, Step $step, string $name): Step
    {
        ModuleAccess::ensureCanManageContent($actor);

        return ContentCopy::ofStep($step, $name);
    }
}
