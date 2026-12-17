<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Actions\Modules\DuplicateELearningAction;
use App\Enums\ContentBlockType;
use App\Exceptions\ForbiddenAccessException;
use App\Models\CarouselSlide;
use App\Models\Chapter;
use App\Models\ContentBlock;
use App\Models\ELearning;
use App\Models\Module;
use App\Models\Organization;
use App\Models\Step;
use App\Models\User;
use App\Nova\Actions\DuplicateChapter;
use App\Nova\Actions\DuplicateELearning;
use App\Nova\Actions\DuplicateStep;
use App\Support\Modules\BlockCheckboxes;
use App\Support\Modules\BlockTable;
use App\Support\Videos\VideoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Duplicating a course, a chapter or a step from the panel copies what is in it. Nova's own copied
 * the form: a course without its chapters, a step without its blocks.
 */
final class DuplicateContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        Storage::fake(VideoStorage::DISK);
    }

    #[Test]
    public function the_copy_holds_everything_the_course_does(): void
    {
        $operator = $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();

        $this->duplicate($course, 'Prikken voor thuis')->assertOk()->assertJsonMissingPath('danger');

        $copy = ELearning::query()->where('name', 'Prikken voor thuis')->sole();

        $this->assertSame('prikken-voor-thuis', $copy->slug);
        $this->assertSame($course->image_alt, $copy->image_alt);
        $this->assertSame($operator->getKey(), $copy->getAttribute('created_by'));
        $this->assertSame($this->contentOf($course), $this->contentOf($copy));
        $this->assertCount(2, $copy->chapters);

        // No module was ticked, so nobody reads it yet.
        $this->assertCount(1, $course->modules()->get());
        $this->assertCount(0, $copy->modules);
    }

    #[Test]
    public function the_dialog_opens_on_the_modules_of_the_course_and_links_what_is_ticked(): void
    {
        $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();
        $linked = (string) $course->modules()->sole()->getKey();
        $other = (string) Module::factory()->create()->getKey();

        $actions = $this->getJson('/nova-api/e-learnings/actions?resourceId='.$course->getKey())->assertOk()->json('actions');
        $this->assertIsArray($actions);

        $dialog = collect($actions)->firstWhere('uriKey', app(DuplicateELearning::class)->uriKey());
        $this->assertIsArray($dialog);
        $offered = $dialog['fields'][1];
        $this->assertEquals([$linked => true, $other => false], $offered['value']);

        // From the row's own menu, which the table carries with it, as well as from the course's page.
        $row = $this->getJson('/nova-api/e-learnings')->assertOk()->json('resources.0.actions');
        $this->assertIsArray($row);
        $inline = collect($row)->firstWhere('uriKey', app(DuplicateELearning::class)->uriKey());
        $this->assertIsArray($inline);
        $this->assertSame('Prikken (kopie)', $inline['fields'][0]['value']);
        $this->assertEquals($offered['value'], $inline['fields'][1]['value']);

        $this->duplicate($course, 'Kopie', $offered['value'])->assertOk();

        $copy = ELearning::query()->where('name', 'Kopie')->sole();
        $this->assertSame([$linked], $copy->modules()->pluck('modules.id')->all());
        $this->assertSame([$linked], $course->modules()->pluck('modules.id')->all());
    }

    #[Test]
    public function deleting_the_original_leaves_the_files_of_the_copy(): void
    {
        $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();

        $this->duplicate($course, 'Kopie')->assertOk();

        $copy = ELearning::query()->where('name', 'Kopie')->sole();
        $originals = $course->discardableKeys();
        $copies = $copy->discardableKeys();

        // The course's picture, a block's picture, a video and a slide's picture.
        $this->assertCount(4, $originals);
        $this->assertCount(4, $copies);
        $this->assertSame([], array_intersect($originals, $copies));

        $course->delete();

        foreach ($originals as $key) {
            $this->assertFalse(VideoStorage::diskHolding($key)->exists($key));
        }

        foreach ($copies as $key) {
            $this->assertTrue(VideoStorage::diskHolding($key)->exists($key), $key);
        }
    }

    #[Test]
    public function the_copy_of_a_checkbox_keeps_its_own_ticks(): void
    {
        $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();

        $this->duplicate($course, 'Kopie')->assertOk();

        $ids = ContentBlock::query()
            ->where('type', ContentBlockType::Checkboxes)
            ->get()
            ->map(fn (ContentBlock $block): ?string => $block->checkbox_options?->options[0]->id);

        $this->assertCount(2, $ids);
        $this->assertCount(2, $ids->filter()->unique());
    }

    #[Test]
    public function a_file_that_cannot_be_copied_leaves_no_half_a_course_behind(): void
    {
        $operator = User::factory()->platformAdministrator()->for(Organization::factory()->platform())->create();
        $course = $this->courseWithEveryKindOfBlock();
        Storage::delete(CarouselSlide::query()->sole()->file_storage_key);
        $files = count(Storage::allFiles());
        $videos = count(Storage::disk(VideoStorage::DISK)->allFiles());

        try {
            app(DuplicateELearningAction::class)->execute($operator, $course, 'Kopie');
            $this->fail('A course with a missing file was copied.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('e_learnings', 1);
            $this->assertCount($files, Storage::allFiles());
            $this->assertCount($videos, Storage::disk(VideoStorage::DISK)->allFiles());
        }
    }

    #[Test]
    public function only_the_platform_duplicates_a_course(): void
    {
        $administrator = User::factory()->administrator()->for(Organization::factory())->create();
        $course = $this->courseWithEveryKindOfBlock();

        $this->expectException(ForbiddenAccessException::class);

        app(DuplicateELearningAction::class)->execute($administrator, $course, 'Kopie');
    }

    #[Test]
    public function a_name_is_asked_for_and_one_is_offered(): void
    {
        $this->signedInOperator();
        $course = ELearning::factory()->create(['name' => str_repeat('a', ELearning::MAXIMUM_NAME_LENGTH)]);

        $this->duplicate($course, '')
            ->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors('name');

        $actions = $this->getJson('/nova-api/e-learnings/actions?resourceId='.$course->getKey())->assertOk()->json('actions');
        $this->assertIsArray($actions);

        $dialog = collect($actions)->firstWhere('uriKey', app(DuplicateELearning::class)->uriKey());
        $this->assertIsArray($dialog);
        $this->assertSame(str_repeat('a', ELearning::MAXIMUM_NAME_LENGTH - 8).' (kopie)', $dialog['fields'][0]['value']);
    }

    #[Test]
    public function novas_own_duplicate_is_gone(): void
    {
        $this->signedInOperator();
        $course = ELearning::factory()->create();

        $row = $this->getJson('/nova-api/e-learnings')->assertOk()->json('resources.0');
        $this->assertIsArray($row);
        $this->assertFalse($row['authorizedToReplicate']);

        $offered = array_column($row['actions'], 'uriKey');
        $this->assertContains(app(DuplicateELearning::class)->uriKey(), $offered);

        $this->getJson('/nova-api/e-learnings/creation-fields?fromResourceId='.$course->getKey())->assertForbidden();
    }

    #[Test]
    public function a_chapter_is_copied_whole_to_the_end_of_its_course(): void
    {
        $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();
        $chapter = $course->chapters()->where('is_summary', false)->sole();

        $this->post(
            '/nova-api/chapters/action?action='.app(DuplicateChapter::class)->uriKey(),
            ['resources' => (string) $chapter->getKey(), 'name' => 'Nog eens voorbereiden'],
            ['Accept' => 'application/json'],
        )->assertOk();

        $copy = Chapter::query()->where('name', 'Nog eens voorbereiden')->sole();

        $this->assertSame($course->getKey(), $copy->e_learning_id);
        $this->assertSame($chapter->position + 1, $copy->position);
        $this->assertSame($chapter->description, $copy->description);
        $this->assertSame($chapter->steps->pluck('name')->all(), $copy->steps->pluck('name')->all());
        $this->assertCount(6, $copy->steps[0]->blocks);
        $this->assertCount(2, $copy->discardableKeys());
        $this->assertSame([], array_intersect($chapter->discardableKeys(), $copy->discardableKeys()));
    }

    #[Test]
    public function a_step_is_copied_with_its_blocks_to_the_end_of_its_chapter(): void
    {
        $this->signedInOperator();
        $course = $this->courseWithEveryKindOfBlock();
        $step = $course->chapters()->where('is_summary', false)->sole()->steps[0];

        $this->post(
            '/nova-api/steps/action?action='.app(DuplicateStep::class)->uriKey(),
            ['resources' => (string) $step->getKey(), 'name' => 'Nog een keer'],
            ['Accept' => 'application/json'],
        )->assertOk();

        $copy = Step::query()->where('name', 'Nog een keer')->sole();

        $this->assertSame($step->chapter_id, $copy->chapter_id);
        $this->assertSame(2, $copy->position);
        $this->assertSame($step->blocks->pluck('type')->all(), $copy->blocks->pluck('type')->all());
        $this->assertSame($step->blocks->pluck('body')->all(), $copy->blocks->pluck('body')->all());
        $this->assertSame([], array_intersect($step->discardableKeys(), $copy->discardableKeys()));
    }

    #[Test]
    public function novas_own_duplicate_is_gone_from_chapters_and_steps(): void
    {
        $this->signedInOperator();
        $step = Step::factory()->create();

        $tables = [
            '/nova-api/chapters?viaResource=e-learnings&viaRelationship=chapters&viaResourceId='.$step->chapter->e_learning_id => DuplicateChapter::class,
            '/nova-api/steps?viaResource=chapters&viaRelationship=steps&viaResourceId='.$step->chapter_id => DuplicateStep::class,
        ];

        foreach ($tables as $address => $action) {
            $row = $this->getJson($address)->assertOk()->json('resources.0');

            $this->assertIsArray($row);
            $this->assertFalse($row['authorizedToReplicate']);
            $this->assertContains(app($action)->uriKey(), array_column($row['actions'], 'uriKey'));
        }
    }

    /**
     * @param  array<string, bool>  $modules
     * @return TestResponse<Response>
     */
    private function duplicate(ELearning $course, string $name, array $modules = []): TestResponse
    {
        return $this->post(
            '/nova-api/e-learnings/action?action='.app(DuplicateELearning::class)->uriKey(),
            ['resources' => (string) $course->getKey(), 'name' => $name, 'modules' => (string) json_encode($modules)],
            ['Accept' => 'application/json'],
        );
    }

    /** A numbered chapter with one of everything in it, and a summary, in one module. */
    private function courseWithEveryKindOfBlock(): ELearning
    {
        $course = ELearning::factory()->create(['name' => 'Prikken']);
        $course->image_alt = 'Een spuit';
        $course->save();
        $course->modules()->attach(Module::factory()->create());

        $chapter = Chapter::factory()->create([
            'e_learning_id' => $course->getKey(), 'name' => 'Voorbereiden', 'description' => 'Wat je nodig hebt', 'position' => 3,
        ]);
        $summary = Chapter::factory()->create(['e_learning_id' => $course->getKey(), 'is_summary' => true]);

        $step = Step::factory()->create(['chapter_id' => $chapter->getKey(), 'position' => 0]);
        Step::factory()->create(['chapter_id' => $chapter->getKey(), 'position' => 1]);
        $closing = Step::factory()->create(['chapter_id' => $summary->getKey()]);

        ContentBlock::factory()->of($step, 0)->create(['body' => '<div>Was <strong>eerst</strong> je handen.</div>']);
        ContentBlock::factory()->of($step, 1)->image()->create();
        ContentBlock::factory()->of($step, 2)->linkedVideo()->create();
        ContentBlock::factory()->of($step, 3)->uploadedVideo()->create();

        $table = ContentBlock::factory()->of($step, 4)->make(['type' => ContentBlockType::Table, 'body' => null]);
        $table->table_content = BlockTable::fromInput(['columns' => ['Dag'], 'rows' => [['Maandag']]]);
        $table->save();

        $checkboxes = ContentBlock::factory()->of($step, 5)->make(['type' => ContentBlockType::Checkboxes, 'body' => null]);
        $checkboxes->checkbox_options = BlockCheckboxes::fromInput(['Handen gewassen'])?->keepingIdsOf(null);
        $checkboxes->save();

        $carousel = ContentBlock::factory()->of($closing)->create([
            'type' => ContentBlockType::Carousel, 'title' => null, 'body' => null,
        ]);
        CarouselSlide::factory()->create(['content_block_id' => $carousel->getKey()]);

        foreach ($course->discardableKeys() as $key) {
            VideoStorage::diskHolding($key)->put($key, 'bytes of '.$key);
        }

        return $course;
    }

    /**
     * Everything in a course in its order, with what a copy has of its own left out: keys, audit
     * columns and timestamps, and a file by its bytes rather than by where it is.
     *
     * @return list<array<string, mixed>>
     */
    private function contentOf(ELearning $course): array
    {
        $own = array_flip([
            'id', 'e_learning_id', 'chapter_id', 'step_id', 'content_block_id',
            'created_by', 'updated_by', 'created_at', 'updated_at',
        ]);
        $content = [];

        $describe = function (Chapter|Step|ContentBlock|CarouselSlide $row) use ($own, &$content): void {
            $columns = array_diff_key($row->getAttributes(), $own);

            if (isset($columns['file_storage_key'])) {
                $columns['file_storage_key'] = VideoStorage::diskHolding($columns['file_storage_key'])->get($columns['file_storage_key']);
            }

            if ($row instanceof ContentBlock && $row->checkbox_options !== null) {
                $columns['checkbox_options'] = array_column($row->checkbox_options->toArray(), 'label');
            }

            $content[] = $columns;
        };

        foreach ($course->chapters()->get() as $chapter) {
            $describe($chapter);

            foreach ($chapter->steps as $step) {
                $describe($step);

                foreach ($step->blocks as $block) {
                    $describe($block);
                    $block->slides->each($describe);
                }
            }
        }

        return $content;
    }

    private function signedInOperator(): User
    {
        $operator = User::factory()->platformAdministrator()->for(Organization::factory()->platform())->create();
        $this->actingAs($operator);

        return $operator;
    }
}
