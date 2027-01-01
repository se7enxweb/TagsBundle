<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content;

use function array_values;

use eZ\Publish\SPI\Persistence\Content\Language;
use eZ\Publish\SPI\Persistence\Content\Language\Handler as LanguageHandler;
use Generator;

use function iterator_to_array;

use PHPUnit\Framework\TestCase;

/**
 * Simple mock provider for a Language\Handler.
 */
final class LanguageHandlerMock
{
    /**
     * @var \eZ\Publish\SPI\Persistence\Content\Language[]
     */
    private $languages = [];

    /**
     * @param array<string, int> $extraLanguages ids by code of languages that have no bit
     */
    public function __construct(array $extraLanguages = [])
    {
        foreach ($extraLanguages as $languageCode => $id) {
            $this->languages[$languageCode] = new Language(['id' => $id, 'languageCode' => $languageCode, 'name' => $languageCode]);
        }

        $this->languages['eng-US'] = new Language(
            [
                'id' => 2,
                'languageCode' => 'eng-US',
                'name' => 'English (American)',
            ]
        );
        $this->languages['ger-DE'] = new Language(
            [
                'id' => 4,
                'languageCode' => 'ger-DE',
                'name' => 'German',
            ]
        );
        $this->languages['eng-GB'] = new Language(
            [
                'id' => 8,
                'languageCode' => 'eng-GB',
                'name' => 'English (United Kingdom)',
            ]
        );
    }

    /**
     * @return \eZ\Publish\SPI\Persistence\Content\Language\Handler&\PHPUnit\Framework\MockObject\MockObject
     */
    public function __invoke(TestCase $testCase): LanguageHandler
    {
        $mock = $testCase->getMockBuilder(LanguageHandler::class)
            ->disableOriginalConstructor()
            ->getMock();

        $byId = [];
        $byCode = [];
        foreach ($this->languages as $languageCode => $language) {
            $byId[] = [$language->id, $language];
            $byId[] = [(string) $language->id, $language];
            $byCode[] = [$languageCode, $language];
        }

        $mock
            ->method('load')
            ->willReturnMap($byId);

        $mock
            ->method('loadByLanguageCode')
            ->willReturnMap($byCode);

        $mock
            ->method('loadListByLanguageCodes')
            ->willReturnCallback(
                function (array $languageCodes): array {
                    return iterator_to_array(
                        (function () use ($languageCodes): Generator {
                            foreach ($languageCodes as $languageCode) {
                                if (isset($this->languages[$languageCode])) {
                                    yield $languageCode => $this->languages[$languageCode];
                                }
                            }
                        })()
                    );
                }
            );

        $mock
            ->method('loadAll')
            ->willReturn(array_values($this->languages));

        return $mock;
    }
}
