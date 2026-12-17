<?php

declare(strict_types=1);

namespace App\Nova;

use App\Models\Step as StepModel;
use App\Models\User;
use App\Nova\Breadcrumbs\NestedResource;
use App\Support\Access\OrganizationAccess;
use App\Support\Modules\ContentRules;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Repeater;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Outl1ne\NovaSortable\Traits\HasSortableRows;

/**
 * One screen of a chapter, and the blocks that are on it.
 *
 * Reached from the chapter's page, like a chapter is from its course. The blocks are a repeater
 * with one row type per kind of block, which is the wireframe's "Type blok": each kind has its own
 * fields, and the arrows put them in the order the screen draws them. Saving is
 * {@see Repeatables\ContentBlockPreset}'s, because Nova's own would lose the kind of every block and
 * leave a removed picture's bytes on the disk.
 */
/**
 * @extends \App\Nova\Resource<StepModel>
 */
class Step extends Resource implements NestedResource
{
    use Concerns\AuthoredByThePlatform;
    use HasSortableRows;

    /**
     * The package caches whether a resource can be sorted once per process, which would carry one
     * operator's answer to the next.
     */
    public static bool $sortableCacheEnabled = false;

    /** @var class-string<StepModel> */
    public static $model = StepModel::class;

    public static $title = 'name';

    /** @var array<int, string> */
    public static $search = ['name'];

    public static $displayInNavigation = false;

    public static function label(): string
    {
        return 'Onderdelen';
    }

    public static function singularLabel(): string
    {
        return 'Onderdeel';
    }

    /**
     * The chapter this step is part of, for the breadcrumbs.
     *
     * @return \App\Nova\Resource<covariant \Illuminate\Database\Eloquent\Model>|null
     */
    public function parentResource(): ?Resource
    {
        return new Chapter($this->model()->chapter);
    }

    /** @return array<int, Field> */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->onlyOnDetail(),

            BelongsTo::make('Hoofdstuk', 'chapter', Chapter::class)
                ->hideFromIndex(),

            Text::make('Naam', 'name')
                ->rules(ContentRules::stepName()),

            // A step is its blocks, so one without any is refused here rather than saved empty.
            Repeater::make('Inhoud', 'blocks')
                ->repeatables([
                    Repeatables\TextBlockRepeatable::make(),
                    Repeatables\ImageBlockRepeatable::make(),
                    Repeatables\VideoBlockRepeatable::make(),
                    Repeatables\TableBlockRepeatable::make(),
                    Repeatables\CheckboxBlockRepeatable::make(),
                    Repeatables\InstructionBlockRepeatable::make(),
                    Repeatables\CarouselBlockRepeatable::make(),
                ])
                ->preset(new Repeatables\ContentBlockPreset)
                ->rules(ContentRules::blockList())
                // The blocks are the form, so they get its whole width with the label above them,
                // rather than the three fifths beside a label every other field gets (KOM-101).
                ->stacked()
                ->fullWidth()
                // Nova's repeater is form-only unless told otherwise, which left a step's own page
                // with a name and nothing else. On detail each block is a card of its own fields.
                ->showOnDetail()
                ->hideFromIndex(),
        ];
    }

    /** In the order the chapter reads them. */
    /**
     * Whether the drag handles are drawn. Only for the platform, who writes courses; the
     * addresses the handles post to ask the same question again.
     *
     * @param  mixed  $resource
     */
    public static function canSort(NovaRequest $request, $resource): bool
    {
        $operator = $request->user();

        return $operator instanceof User && OrganizationAccess::isPlatformAdministrator($operator);
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * Editing from the row's menu, where KOM-42 wants a table's operations; the pencil is off
     * every table. Deleting stays Nova's own, with the trash can beside the menu.
     *
     * @return array<int, Action>
     */
    public function actions(NovaRequest $request): array
    {
        return [
            Actions\EditResource::for(self::class),

            app(Actions\DuplicateStep::class)->sole(),
        ];
    }

    /** Off because Nova's own copies the form and not what is under it: {@see Actions\DuplicateStep}. */
    public function authorizedToReplicate(Request $request): bool
    {
        return false;
    }
}
