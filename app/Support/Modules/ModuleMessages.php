<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\CarouselSlide;
use App\Support\Links\WebAddress;

/**
 * The words the product chose for modules, in one place.
 *
 * Rule 15: anything a caller or an operator reads is Dutch, and wording the product dictates lives
 * in a constant when more than one thing has to say it — or, as here, when the exact sentence was
 * written down in the ticket and a paraphrase would be a different promise. The deletion warning
 * in particular is a promise: it tells an operator what will *not* be deleted, and it is asserted
 * by a test so that the panel and the ticket cannot drift apart.
 */
final class ModuleMessages
{
    /** What an operator reads before deleting a module, word for word as the product wrote it. */
    public const string DELETE_MODULE_CONFIRMATION = 'Weet je zeker dat je deze module wilt verwijderen? '
        .'De module wordt volledig uit het systeem gehaald en zal niet zichtbaar meer zijn voor organisaties. '
        .'Herstellen is daarna niet meer mogelijk. '
        .'De e-learnings binnen deze module worden NIET verwijderd. '
        .'Deze kunnen herbruikt worden in andere modules, of los verwijderd worden.';

    /** The same, for a course. Also a promise: the modules that show it are not deleted with it. */
    public const string DELETE_E_LEARNING_CONFIRMATION = 'Weet je zeker dat je deze e-learning wilt verwijderen? '
        .'De e-learning wordt volledig uit het systeem gehaald en zal niet zichtbaar meer zijn voor organisaties. '
        .'Herstellen is daarna niet meer mogelijk. '
        .'Mogelijke gelinkte modules worden hierbij NIET verwijderd.';

    public const string E_LEARNING_DELETED = 'De e-learning is verwijderd.';

    /** What an operator reads before duplicating a course: what is copied. */
    public const string DUPLICATE_E_LEARNING_EXPLANATION = 'De e-learning wordt gekopieerd met alle hoofdstukken, '
        .'onderdelen, afbeeldingen en video\'s.';

    /** Under the modules: linking the copy is what makes it visible. */
    public const string DUPLICATE_E_LEARNING_MODULES = 'De kopie is direct zichtbaar in de aangevinkte modules. '
        .'Vink ze uit om de kopie eerst aan te passen.';

    public const string E_LEARNING_DUPLICATED = 'De e-learning is gedupliceerd.';

    public const string DUPLICATE_CHAPTER_EXPLANATION = 'Het hoofdstuk wordt gekopieerd met alle onderdelen, afbeeldingen '
        .'en video\'s. De kopie komt achteraan in dezelfde e-learning.';

    public const string CHAPTER_DUPLICATED = 'Het hoofdstuk is gedupliceerd.';

    public const string DUPLICATE_STEP_EXPLANATION = 'Het onderdeel wordt gekopieerd met alle inhoud, afbeeldingen '
        .'en video\'s. De kopie komt achteraan in hetzelfde hoofdstuk.';

    public const string STEP_DUPLICATED = 'Het onderdeel is gedupliceerd.';

    /** What a picture block added to a step without a picture is refused with. */
    public const string BLOCK_NEEDS_IMAGE = 'Upload een afbeelding voor dit blok.';

    /** A text block with no text, as the API refuses it. A video's are in VideoMessages. */
    public const string BLOCK_NEEDS_BODY = 'Vul de tekst van dit blok in.';

    /** What a step with no blocks at all is refused with: the blocks are what a step is. */
    public const string STEP_NEEDS_A_BLOCK = 'Voeg minstens één blok toe.';

    /** A "Stap" block with no title: the title is what the step says to do (KOM-99). */
    public const string INSTRUCTION_NEEDS_TITLE = 'Vul de titel van deze stap in.';

    /** A carousel with no slides at all: the slides are what the block is (KOM-100). */
    public const string CAROUSEL_NEEDS_A_SLIDE = 'Voeg minstens één slide toe.';

    /** A list of slides that came in a shape no form produces. */
    public const string SLIDES_ARE_MALFORMED = 'Deze slides konden niet worden gelezen.';

    /** A checkbox block with no options at all, once the blank ones are dropped (KOM-107). */
    public const string CHECKBOXES_NEED_AN_OPTION = 'Voeg minstens één optie toe.';

    /** A set of options that came in a shape no form produces. */
    public const string CHECKBOXES_ARE_MALFORMED = 'Deze opties konden niet worden gelezen.';

    /** A table block with no columns at all. */
    public const string TABLE_NEEDS_A_COLUMN = 'Voeg minstens één kolom toe aan de tabel.';

    /** A column whose header was left empty. */
    public const string TABLE_COLUMN_NEEDS_A_HEADER = 'Vul voor elke kolom een kolomkop in.';

    /** A table that came in a shape no form produces. */
    public const string TABLE_IS_MALFORMED = 'Deze tabel kon niet worden gelezen.';

    /** A link or a video's address that leads nowhere, with an example of one that does. */
    public const string INVALID_WEB_ADDRESS = 'Vul een geldig webadres in, bijvoorbeeld www.voorbeeld.nl.';

    /** The confirm and cancel buttons under it. */
    public const string DELETE_MODULE_CONFIRM_BUTTON = 'Verwijderen';

    public const string CANCEL_BUTTON = 'Annuleren';

    public const string MODULE_DELETED = 'De module is verwijderd.';

    /** A category's name, blank. */
    public const string CATEGORY_NAME_REQUIRED = 'Vul een naam voor de categorie in.';

    /** A category's name that another one already has, compared without regard to case. */
    public const string CATEGORY_NAME_TAKEN = 'Er bestaat al een categorie met deze naam.';

    public const string CATEGORY_CREATED = 'De categorie is aangemaakt.';

    public const string CATEGORY_RENAMED = 'De categorie is hernoemd.';

    public const string CATEGORY_DELETED = 'De categorie is verwijderd.';

    public const string DELETE_CATEGORY_CONFIRMATION = 'Weet je zeker dat je deze categorie wilt verwijderen? '
        .'Dit kan alleen als geen enkele module er nog onder valt.';

    public static function categoryNameTooLong(int $maximum): string
    {
        return sprintf('Gebruik voor de naam van de categorie maximaal %d tekens.', $maximum);
    }

    /** Why a category that modules still wear cannot go: they would be left filed under nothing. */
    public static function categoryInUse(int $modules): string
    {
        return $modules === 1
            ? 'Deze categorie wordt nog gebruikt door 1 module. Kies daar eerst een andere categorie.'
            : sprintf('Deze categorie wordt nog gebruikt door %d modules. Kies daar eerst een andere categorie.', $modules);
    }

    /** The name a copy is offered, cut so that it still fits the column it is for. */
    public static function nameOfCopy(string $name, int $maximum): string
    {
        $suffix = ' (kopie)';

        return mb_substr($name, 0, $maximum - mb_strlen($suffix)).$suffix;
    }

    /** How many videos one module or one organization's copy of it may carry. */
    public static function maximumVideos(): int
    {
        return (int) config('kompaz.modules.maximum_videos');
    }

    public static function maximumLinks(): int
    {
        return (int) config('kompaz.modules.maximum_links');
    }

    public static function maximumContacts(): int
    {
        return (int) config('kompaz.modules.maximum_contacts');
    }

    /** What an operator reads when they try to add an eleventh of something. */
    public static function tooManyVideos(): string
    {
        return sprintf('Voeg maximaal %d video\'s toe.', self::maximumVideos());
    }

    public static function tooManyLinks(): string
    {
        return sprintf('Voeg maximaal %d links toe.', self::maximumLinks());
    }

    public static function tooManyContacts(): string
    {
        return sprintf('Voeg maximaal %d contactpersonen toe.', self::maximumContacts());
    }

    public static function webAddressTooLong(): string
    {
        return sprintf('Een webadres mag maximaal %d tekens lang zijn.', WebAddress::MAXIMUM_LENGTH);
    }

    public static function tooManySlides(): string
    {
        return sprintf('Een carrousel heeft maximaal %d slides.', CarouselSlide::MAXIMUM_PER_CAROUSEL);
    }

    /**
     * A slide without a title. Numbered, because in the panel every slide's message lands under the
     * one editor that holds them all.
     */
    public static function slideNeedsTitle(int $number): string
    {
        return sprintf('Vul de titel van slide %d in.', $number);
    }

    /** A slide without a picture: a slide is the picture with words beside it. */
    public static function slideNeedsImage(int $number): string
    {
        return sprintf('Upload een afbeelding voor slide %d.', $number);
    }

    public static function checkboxesTooMany(): string
    {
        return sprintf('Een blok met checkboxes heeft maximaal %d opties.', BlockCheckboxes::MAXIMUM_OPTIONS);
    }

    public static function checkboxLabelTooLong(): string
    {
        return sprintf('Een optie is maximaal %d tekens lang.', BlockCheckboxes::MAXIMUM_LABEL_LENGTH);
    }

    public static function tableTooManyColumns(): string
    {
        return sprintf('Een tabel heeft maximaal %d kolommen.', BlockTable::MAXIMUM_COLUMNS);
    }

    public static function tableTooManyRows(): string
    {
        return sprintf('Een tabel heeft maximaal %d rijen.', BlockTable::MAXIMUM_ROWS);
    }

    public static function tableHeaderTooLong(): string
    {
        return sprintf('Een kolomkop is maximaal %d tekens lang.', BlockTable::MAXIMUM_HEADER_LENGTH);
    }

    public static function tableCellTooLong(): string
    {
        return sprintf('Een cel is maximaal %d tekens lang.', BlockTable::MAXIMUM_CELL_LENGTH);
    }
}
