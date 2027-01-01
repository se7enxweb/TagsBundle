<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags;

use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content\LanguageHandlerMock;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @covers \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages
 */
final class ExtraLanguagesTest extends TestCase
{
    private const KEYWORDS = [
        ['keyword_id' => '301', 'locale' => 'gsw-CH'],
        ['keyword_id' => '301', 'locale' => 'nds-DE'],
        ['keyword_id' => 302, 'locale' => 'nds-DE'],
        ['keyword_id' => 303, 'locale' => 'ger-DE'],
        ['keyword_id' => 304, 'locale' => 'xxx-XX'],
    ];

    public function testLanguages(): void
    {
        $languages = ExtraLanguagesFactory::create($this->createLanguageHandler());

        self::assertTrue($languages->isEnabled());
        self::assertTrue($languages->isExtra('gsw-CH'));
        self::assertFalse($languages->isExtra('eng-GB'));

        self::assertSame(0, $languages->getKeywordLanguageId('gsw-CH', false));
        self::assertSame(0, $languages->getKeywordLanguageId('gsw-CH', true));
        self::assertSame(4, $languages->getKeywordLanguageId('ger-DE', false));
        self::assertSame(5, $languages->getKeywordLanguageId('ger-DE', true));

        self::assertSame([], $languages->groupByTag([]));
        self::assertSame(
            [301 => ['gsw-CH' => 1000000001, 'nds-DE' => 1000000003], 302 => ['nds-DE' => 1000000003]],
            $languages->groupByTag(self::KEYWORDS),
        );
    }

    public function testMainLanguage(): void
    {
        $languages = ExtraLanguagesFactory::create($this->createLanguageHandler());
        $languages->requireMainLanguage('ger-DE');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('gsw-CH cannot be the main language of the tag');
        $languages->requireMainLanguage('gsw-CH');
    }

    /**
     * No language is even looked at, except for the id of a keyword as before. Up to core 4.6.33.9 the guard cannot be
     * asked for such languages, like the last one here.
     */
    public function testWithoutSuchLanguages(): void
    {
        $handler = $this->createMock(LanguageHandler::class);
        $handler->expects(self::never())->method(self::anything());

        $guards = [null, ExtraLanguagesFactory::createGuard(false), new stdClass()];
        foreach ($guards as $guard) {
            $languages = new ExtraLanguages($handler, $guard);
            self::assertFalse($languages->isEnabled());
            self::assertFalse($languages->isExtra('gsw-CH'));
            $languages->requireMainLanguage('gsw-CH');
        }

        $languages = new ExtraLanguages((new LanguageHandlerMock())($this));
        self::assertSame(5, $languages->getKeywordLanguageId('ger-DE', true));
        self::assertSame(2, $languages->getKeywordLanguageId('eng-GB', false));
    }

    private function createLanguageHandler(): LanguageHandler
    {
        return (new LanguageHandlerMock(ExtraLanguagesFactory::LANGUAGES))($this);
    }
}
