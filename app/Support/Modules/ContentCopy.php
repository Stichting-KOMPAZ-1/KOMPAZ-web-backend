<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Events\ContentFileDiscarded;
use App\Models\CarouselSlide;
use App\Models\Chapter;
use App\Models\ContentBlock;
use App\Models\ELearning;
use App\Models\Step;
use App\Support\Files\StoredFile;
use App\Support\Videos\VideoStorage;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies a course, a chapter or a step with everything under it.
 *
 * Every file is copied as well. Two rows on one file would each delete the other's bytes
 * (rule 28), so the copy has to own its own. The bytes are written before any row that names them
 * (rule 13), and outside the transaction, since copying a video is a request to Azure. A copy that
 * fails halfway saves no row and lets go of the files it had made.
 */
final class ContentCopy
{
    /** What belongs to the original row alone. The key and the timestamps are Eloquent's to leave out. */
    private const array NOT_COPIED = ['created_by', 'updated_by'];

    /** @var list<Model> the copies, each after the one it hangs under */
    private array $rows = [];

    /** @var list<string> */
    private array $copiedKeys = [];

    private function __construct() {}

    /** With a slug of its own, made from its new name. Which modules show it is the caller's to say. */
    public static function ofELearning(ELearning $eLearning, string $name): ELearning
    {
        // Read afresh, here and below: a model from a listing carries counts, which are not
        // columns to insert.
        $original = ELearning::query()->with('chapters.steps.blocks.slides')->findOrFail($eLearning->getKey());

        return self::write(static function (self $copy) use ($original, $name): ELearning {
            $row = $copy->add($original, ['slug']);
            $row->name = trim($name);
            $row->applyImage($copy->file($original->image(), ELearning::IMAGE_PREFIX, $row));

            foreach ($original->chapters as $chapter) {
                $copy->chapter($chapter)->e_learning_id = $row->id;
            }

            return $row;
        });
    }

    /** At the end of the same course, where a new chapter goes. */
    public static function ofChapter(Chapter $chapter, string $name): Chapter
    {
        $original = Chapter::query()->with('steps.blocks.slides')->findOrFail($chapter->getKey());

        return self::write(static function (self $copy) use ($original, $name): Chapter {
            $row = $copy->chapter($original, ['position']);
            $row->name = trim($name);

            return $row;
        });
    }

    /** At the end of the same chapter, where a new step goes. */
    public static function ofStep(Step $step, string $name): Step
    {
        $original = Step::query()->with('blocks.slides')->findOrFail($step->getKey());

        return self::write(static function (self $copy) use ($original, $name): Step {
            $row = $copy->step($original, ['position']);
            $row->name = trim($name);

            return $row;
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Closure(self): TModel  $build
     * @return TModel
     */
    private static function write(Closure $build): Model
    {
        $copy = new self;

        try {
            $root = $build($copy);

            DB::transaction(static function () use ($copy): void {
                foreach ($copy->rows as $row) {
                    $row->save();
                }
            });
        } catch (Throwable $failure) {
            foreach ($copy->copiedKeys as $key) {
                ContentFileDiscarded::dispatch($key);
            }

            throw $failure;
        }

        return $root;
    }

    /** @param  list<string>  $except */
    private function chapter(Chapter $chapter, array $except = []): Chapter
    {
        $row = $this->add($chapter, $except);

        foreach ($chapter->steps as $step) {
            $this->step($step)->chapter_id = $row->id;
        }

        return $row;
    }

    /** @param  list<string>  $except */
    private function step(Step $step, array $except = []): Step
    {
        $row = $this->add($step, $except);

        foreach ($step->blocks as $block) {
            $this->block($block)->step_id = $row->id;
        }

        return $row;
    }

    private function block(ContentBlock $block): ContentBlock
    {
        $row = $this->add($block);

        // A reader's ticks are kept by option, so the copy's options are new ones.
        $row->checkbox_options = $block->checkbox_options?->keepingIdsOf(null);

        $file = $block->file();

        if ($file !== null) {
            $row->applyFile($this->file($file, ContentBlock::FILE_PREFIX, $row));
        }

        foreach ($block->slides as $slide) {
            $this->slide($slide)->content_block_id = $row->id;
        }

        return $row;
    }

    private function slide(CarouselSlide $slide): CarouselSlide
    {
        $row = $this->add($slide);
        $file = $slide->file();

        if ($file !== null) {
            $row->applyFile($this->file($file, CarouselSlide::FILE_PREFIX, $row));
        }

        return $row;
    }

    /**
     * An unsaved copy that already has its key, so its files and its children can be filed under it.
     *
     * @template TModel of ELearning|Chapter|Step|ContentBlock|CarouselSlide
     *
     * @param  TModel  $model
     * @param  list<string>  $except
     * @return TModel
     */
    private function add(Model $model, array $except = []): Model
    {
        $row = $model->replicate([...self::NOT_COPIED, ...$except])->unsetRelations();
        $row->setAttribute('id', $row->newUniqueId());

        $this->rows[] = $row;

        return $row;
    }

    /**
     * The same bytes under a key of the copy's own, on the disk they were already on. Azure copies
     * a video itself, so its bytes do not pass through here.
     */
    private function file(StoredFile $file, string $prefix, Model $owner): StoredFile
    {
        $key = VideoStorage::holds($file->key)
            ? VideoStorage::keyFor((string) Str::uuid7())
            : StoredFile::mintKey($prefix, (string) $owner->getKey(), 'image', pathinfo($file->key, PATHINFO_EXTENSION));

        if (! VideoStorage::diskHolding($file->key)->copy($file->key, $key)) {
            throw new RuntimeException(sprintf('The file %s could not be copied.', $file->key));
        }

        $this->copiedKeys[] = $key;

        return new StoredFile($key, $file->contentType, $file->byteCount);
    }
}
