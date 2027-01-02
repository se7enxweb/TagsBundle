<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags;

use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\SiteData;
use LogicException;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;

/**
 * Further languages that are switched on or off, as the guard of the core tells it.
 */
final class ExtraLanguagesFactory
{
    /** Ids by code of the languages in tags_in_extra_languages.php that have no bit. */
    public const array LANGUAGES = ['gsw-CH' => 1000000001, 'nds-DE' => 1000000003];

    public static function create(LanguageHandler $languageHandler, bool $isEnabled = true): ExtraLanguages
    {
        $siteData = new class($isEnabled ? ExtraLanguagesGuard::STATE_ENABLED : null) implements SiteData {
            public function __construct(
                private ?string $state,
            ) {}

            public function getValue(string $name): ?string
            {
                return $name === ExtraLanguagesGuard::STATE_NAME ? $this->state : null;
            }

            // Asked for by the interface from core 6.0.0.9 on
            public function setValue(string $name, string $value): void
            {
                throw new LogicException('Nothing is written here.');
            }

            // Asked for by the interface of later cores only
            public function replaceValue(string $name, string $value): void
            {
                throw new LogicException('Nothing is written here.');
            }

            public function getDatabaseId(): string
            {
                return 'test';
            }
        };

        return new ExtraLanguages($languageHandler, new ExtraLanguagesGuard($siteData));
    }
}
