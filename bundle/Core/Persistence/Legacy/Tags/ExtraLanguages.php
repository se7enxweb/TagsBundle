<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Core\Persistence\Legacy\Tags;

use eZ\Publish\Core\Base\Exceptions\InvalidArgumentException;
use eZ\Publish\SPI\Persistence\Content\Language\Handler as LanguageHandler;

use function array_column;
use function array_unique;
use function array_values;
use function count;
use function method_exists;
use function sprintf;

/**
 * The content languages beyond the 62 that have a bit in a language mask, and what a tag has in them.
 *
 * Such a language is in no mask. A keyword in it is in eztags_keyword all the same, with its code in "locale" and with
 * language id 0, and counts when it is published. The main language of a tag always has a bit.
 *
 * Without such languages, and with a core that does not know them, nothing is asked and every list is empty.
 */
final class ExtraLanguages
{
    /** The language id of a keyword in such a language. */
    public const KEYWORD_LANGUAGE_ID = 0;

    /**
     * @var \eZ\Publish\SPI\Persistence\Content\Language\Handler
     */
    private $languageHandler;

    /**
     * @var object|null
     */
    private $guard;

    /**
     * @param object|null $guard the ExtraLanguagesGuard of the core. Up to kernel 1.3.50 it only refuses to save and
     *                           cannot be asked for such languages
     */
    public function __construct(LanguageHandler $languageHandler, ?object $guard = null)
    {
        $this->languageHandler = $languageHandler;
        $this->guard = $guard;
    }

    public function isEnabled(): bool
    {
        return $this->guard !== null
            && method_exists($this->guard, 'hasExtraLanguages')
            && $this->guard->hasExtraLanguages() === true;
    }

    public function isExtra(string $languageCode): bool
    {
        return $this->isEnabled()
            && $this->isExtraId($this->languageHandler->loadByLanguageCode($languageCode)->id);
    }

    /**
     * @throws \eZ\Publish\Core\Base\Exceptions\InvalidArgumentException If the language has no bit
     */
    public function requireMainLanguage(string $languageCode): void
    {
        if ($this->isExtra($languageCode)) {
            throw new InvalidArgumentException(
                'mainLanguageCode',
                sprintf(
                    '%s cannot be the main language of the tag: only the first 62 languages of a website can. Choose another main language and add %1$s as a translation',
                    $languageCode
                )
            );
        }
    }

    /**
     * The language id of a keyword, with the bit for "always available" if the tag is and this is its main language.
     */
    public function getKeywordLanguageId(string $languageCode, bool $isAlwaysAvailable): int
    {
        return $this->isExtra($languageCode)
            ? self::KEYWORD_LANGUAGE_ID
            : $this->languageHandler->loadByLanguageCode($languageCode)->id + (int) $isAlwaysAvailable;
    }

    /**
     * @param array<int, array<string, mixed>> $keywords published ones with language id 0, with keyword_id and locale
     *
     * @return array<int, array<string, int>> ids of the languages by tag id and language code
     */
    public function groupByTag(array $keywords): array
    {
        if (count($keywords) === 0) {
            return [];
        }

        $languages = $this->languageHandler->loadListByLanguageCodes(
            array_values(array_unique(array_column($keywords, 'locale')))
        );
        $extraIds = [];
        foreach ($languages as $language) {
            if ($this->isExtraId($language->id)) {
                $extraIds[$language->languageCode] = $language->id;
            }
        }

        $languageIds = [];
        foreach ($keywords as $keyword) {
            if (isset($extraIds[$keyword['locale']])) {
                $languageIds[(int) $keyword['keyword_id']][$keyword['locale']] = $extraIds[$keyword['locale']];
            }
        }

        return $languageIds;
    }

    /**
     * The id of a language in the mask is a single bit, that of an extra language is not.
     */
    private function isExtraId(int $languageId): bool
    {
        return ($languageId & ($languageId - 1)) !== 0;
    }
}
