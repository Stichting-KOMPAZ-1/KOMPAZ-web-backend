<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Models\ELearning;
use App\Models\Module;
use App\Models\User;
use App\Support\Access\ModuleAccess;
use App\Support\Modules\ContentCopy;

/** Copies a course whole, and shows the copy in the modules named. With none, nobody reads it yet. */
final readonly class DuplicateELearningAction
{
    /** @param  list<string>  $moduleIds */
    public function execute(User $actor, ELearning $eLearning, string $name, array $moduleIds = []): ELearning
    {
        ModuleAccess::ensureCanManageContent($actor);

        $copy = ContentCopy::ofELearning($eLearning, $name);
        $copy->modules()->sync(Module::query()->whereKey($moduleIds)->pluck('id')->all());

        return $copy;
    }
}
