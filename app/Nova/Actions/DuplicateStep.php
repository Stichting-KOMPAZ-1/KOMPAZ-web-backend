<?php

declare(strict_types=1);

namespace App\Nova\Actions;

use App\Actions\Modules\DuplicateStepAction;
use App\Models\Step;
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

/** Copying a step with its blocks, instead of Nova's own, for the reason {@see DuplicateELearning} gives. */
final class DuplicateStep extends Action
{
    use InteractsWithQueue, Queueable, RunsUseCase;

    public $name = 'Dupliceren';

    public $confirmText = ModuleMessages::DUPLICATE_STEP_EXPLANATION;

    public $confirmButtonText = 'Dupliceren';

    public $cancelButtonText = ModuleMessages::CANCEL_BUTTON;

    public function __construct(private readonly DuplicateStepAction $duplicate) {}

    /** @param  Collection<int, Model>  $models */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $step = $this->target($models, Step::class);

        return $this->attempt(
            fn (): Step => $this->duplicate->execute($this->operator(), $step, (string) $fields->get('name')),
            ModuleMessages::STEP_DUPLICATED,
        );
    }

    /** @return array<int, Field> */
    public function fields(NovaRequest $request): array
    {
        $step = $this->selected(Step::class);

        return [
            Text::make('Naam', 'name')
                ->default($step === null ? null : ModuleMessages::nameOfCopy($step->name, Step::MAXIMUM_NAME_LENGTH))
                ->rules(ContentRules::stepName()),
        ];
    }
}
