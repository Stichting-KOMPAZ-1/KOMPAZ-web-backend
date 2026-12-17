<?php

declare(strict_types=1);

namespace App\Nova\Actions;

use App\Actions\Modules\DuplicateELearningAction;
use App\Models\ELearning;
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

/**
 * Copying a course with everything in it.
 *
 * Instead of Nova's own "Dupliceren", which opens a create form filled in from the course and so
 * copies only what is on that form: a name and no chapters. The name is asked for because the
 * copy's shared address is made from it and never changes afterwards (rule 30).
 */
final class DuplicateELearning extends Action
{
    use InteractsWithQueue, Queueable, RunsUseCase;

    public $name = 'Dupliceren';

    public $confirmText = ModuleMessages::DUPLICATE_E_LEARNING_EXPLANATION;

    public $confirmButtonText = 'Dupliceren';

    public $cancelButtonText = ModuleMessages::CANCEL_BUTTON;

    public function __construct(private readonly DuplicateELearningAction $duplicate) {}

    /** @param  Collection<int, Model>  $models */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $eLearning = $this->target($models, ELearning::class);

        return $this->attempt(
            fn (): ELearning => $this->duplicate->execute($this->operator(), $eLearning, (string) $fields->get('name')),
            ModuleMessages::E_LEARNING_DUPLICATED,
        );
    }

    /** @return array<int, Field> */
    public function fields(NovaRequest $request): array
    {
        $eLearning = $this->selected(ELearning::class);

        return [
            Text::make('Naam', 'name')
                ->default($eLearning === null ? null : ModuleMessages::nameOfCopy($eLearning->name, ELearning::MAXIMUM_NAME_LENGTH))
                ->rules(ContentRules::eLearningName()),
        ];
    }
}
