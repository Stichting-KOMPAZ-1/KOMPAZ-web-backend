<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Models\ELearning;
use App\Models\User;
use App\Support\Access\ModuleAccess;
use App\Support\Modules\ContentCopy;

/** Copies a course whole. Nobody reads the copy until an operator links it to a module. */
final readonly class DuplicateELearningAction
{
    public function execute(User $actor, ELearning $eLearning, string $name): ELearning
    {
        ModuleAccess::ensureCanManageContent($actor);

        return ContentCopy::ofELearning($eLearning, $name);
    }
}
