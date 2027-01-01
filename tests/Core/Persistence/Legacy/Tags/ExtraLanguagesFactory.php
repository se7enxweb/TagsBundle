<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags;

use eZ\Publish\SPI\Persistence\Content\Language\Handler as LanguageHandler;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;

/**
 * Further languages that are switched on or off, as the guard of the core tells it.
 */
final class ExtraLanguagesFactory
{
    /** Ids by code of the languages in tags_in_extra_languages.php that have no bit. */
    public const LANGUAGES = ['gsw-CH' => 1000000001, 'nds-DE' => 1000000003];

    public static function create(LanguageHandler $languageHandler, bool $isEnabled = true): ExtraLanguages
    {
        return new ExtraLanguages($languageHandler, self::createGuard($isEnabled));
    }

    /**
     * Answers as the guard of a core that can save in such languages.
     */
    public static function createGuard(bool $isEnabled): object
    {
        return new class($isEnabled) {
            /**
             * @var bool
             */
            private $isEnabled;

            public function __construct(bool $isEnabled)
            {
                $this->isEnabled = $isEnabled;
            }

            public function hasExtraLanguages(): bool
            {
                return $this->isEnabled;
            }
        };
    }
}
