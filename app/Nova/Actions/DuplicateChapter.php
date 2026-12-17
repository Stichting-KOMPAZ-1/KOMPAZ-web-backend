<?php

declare(strict_types=1);

namespace App\Nova\Actions;

use App\Actions\Modules\DuplicateChapterAction;
use App\Models\Chapter;
use App\Nova\Concerns\RunsUseCase;
use App\Support\Modules\ContentRules;
use App\Support\Modules\ModuleMessages;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

/** Copying a chapter with its steps, instead of Nova's own, for the reason {@see DuplicateELearning} gives. */
final class DuplicateChapter extends Action
{
    use InteractsWithQueue, Queueable, RunsUseCase;

    public $name = 'Dupliceren';

    public $confirmText = ModuleMessages::DUPLICATE_CHAPTER_EXPLANATION;

    public $confirmButtonText = 'Dupliceren';

    public $cancelButtonText = ModuleMessages::CANCEL_BUTTON;

    public function __construct(private readonly DuplicateChapterAction $duplicate) {}

    /** @param  Collection<int, Model>  $models */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $chapter = $this->target($models, Chapter::class);

        return $this->attempt(
            fn (): Chapter => $this->duplicate->execute($this->operator(), $chapter, (string) $fields->get('name')),
            ModuleMessages::CHAPTER_DUPLICATED,
        );
    }

    /** @return array<int, Field> */
    public function fields(NovaRequest $request): array
    {
        $chapter = $this->selected(Chapter::class);

        return [
            Text::make('Naam', 'name')
                ->default($chapter === null ? null : ModuleMessages::nameOfCopy($chapter->name, Chapter::MAXIMUM_NAME_LENGTH))
                ->rules(ContentRules::chapterName()),
        ];
    }
}
