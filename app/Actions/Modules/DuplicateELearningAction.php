<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Events\ContentFileDiscarded;
use App\Models\CarouselSlide;
use App\Models\Chapter;
use App\Models\ContentBlock;
use App\Models\ELearning;
use App\Models\Step;
use App\Models\User;
use App\Support\Access\ModuleAccess;
use App\Support\Files\StoredFile;
use App\Support\Videos\VideoStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies a course whole: its picture, its chapters, their steps, and every block and slide in them.
 *
 * Every file is copied as well. Two rows on one file would each delete the other's bytes
 * (rule 28), so the copy has to own its own. The bytes are written before any row that names them
 * (rule 13), and outside the transaction, since copying a video is a request to Azure.
 *
 * The copy is linked to no module, so nobody reads it until an operator has finished changing it,
 * and it gets a slug of its own from its new name.
 */
final readonly class DuplicateELearningAction
{
    /** What belongs to the original row alone. The key and the timestamps are Eloquent's to leave out. */
    private const array NOT_COPIED = ['created_by', 'updated_by'];

    public function execute(User $actor, ELearning $eLearning, string $name): ELearning
    {
        ModuleAccess::ensureCanManageContent($actor);

        // Read afresh: a model from a listing carries counts, which are not columns to insert.
        $original = ELearning::query()
            ->with('chapters.steps.blocks.slides')
            ->findOrFail($eLearning->getKey());

        $copy = self::replicate($original, ['slug']);
        $copy->name = trim($name);

        $rows = [$copy];
        $copiedKeys = [];

        try {
            $copy->applyImage(self::copyFile($original->image(), ELearning::IMAGE_PREFIX, $copy, $copiedKeys));

            foreach ($original->chapters as $chapter) {
                $rows[] = $chapterCopy = self::replicate($chapter);
                $chapterCopy->e_learning_id = $copy->id;

                foreach ($chapter->steps as $step) {
                    $rows[] = $stepCopy = self::replicate($step);
                    $stepCopy->chapter_id = $chapterCopy->id;

                    foreach ($step->blocks as $block) {
                        $rows[] = $blockCopy = self::copyBlock($block, $stepCopy, $copiedKeys);

                        foreach ($block->slides as $slide) {
                            $rows[] = self::copySlide($slide, $blockCopy, $copiedKeys);
                        }
                    }
                }
            }

            DB::transaction(static function () use ($rows): void {
                foreach ($rows as $row) {
                    $row->save();
                }
            });
        } catch (Throwable $failure) {
            foreach ($copiedKeys as $key) {
                ContentFileDiscarded::dispatch($key);
            }

            throw $failure;
        }

        return $copy;
    }

    /** @param  list<string>  $copiedKeys */
    private static function copyBlock(ContentBlock $block, Step $step, array &$copiedKeys): ContentBlock
    {
        $copy = self::replicate($block);
        $copy->step_id = $step->id;

        // A reader's ticks are kept by option, so the copy's options are new ones.
        $copy->checkbox_options = $block->checkbox_options?->keepingIdsOf(null);

        $file = $block->file();

        if ($file !== null) {
            $copy->applyFile(self::copyFile($file, ContentBlock::FILE_PREFIX, $copy, $copiedKeys));
        }

        return $copy;
    }

    /** @param  list<string>  $copiedKeys */
    private static function copySlide(CarouselSlide $slide, ContentBlock $block, array &$copiedKeys): CarouselSlide
    {
        $copy = self::replicate($slide);
        $copy->content_block_id = $block->id;

        $file = $slide->file();

        if ($file !== null) {
            $copy->applyFile(self::copyFile($file, CarouselSlide::FILE_PREFIX, $copy, $copiedKeys));
        }

        return $copy;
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
    private static function replicate(Model $model, array $except = []): Model
    {
        $copy = $model->replicate([...self::NOT_COPIED, ...$except])->unsetRelations();
        $copy->setAttribute('id', $copy->newUniqueId());

        return $copy;
    }

    /**
     * The same bytes under a key of the copy's own, on the disk they were already on. Azure copies
     * a video itself, so its bytes do not pass through here.
     *
     * @param  list<string>  $copiedKeys
     */
    private static function copyFile(StoredFile $file, string $prefix, Model $owner, array &$copiedKeys): StoredFile
    {
        $key = VideoStorage::holds($file->key)
            ? VideoStorage::keyFor((string) Str::uuid7())
            : StoredFile::mintKey($prefix, (string) $owner->getKey(), 'image', pathinfo($file->key, PATHINFO_EXTENSION));

        if (! VideoStorage::diskHolding($file->key)->copy($file->key, $key)) {
            throw new RuntimeException(sprintf('The file %s could not be copied.', $file->key));
        }

        $copiedKeys[] = $key;

        return new StoredFile($key, $file->contentType, $file->byteCount);
    }
}
