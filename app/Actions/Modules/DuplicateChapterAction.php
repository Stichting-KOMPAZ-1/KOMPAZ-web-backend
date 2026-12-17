<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Models\Chapter;
use App\Models\User;
use App\Support\Access\ModuleAccess;
use App\Support\Modules\ContentCopy;

/** Copies a chapter whole, at the end of its course. */
final readonly class DuplicateChapterAction
{
    public function execute(User $actor, Chapter $chapter, string $name): Chapter
    {
        ModuleAccess::ensureCanManageContent($actor);

        return ContentCopy::ofChapter($chapter, $name);
    }
}
