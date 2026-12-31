<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\FieldType;

use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Netgen\TagsBundle\API\Repository\TagsService;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\API\Repository\Values\Tags\TagCreateStruct;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content\LanguageHandlerMock;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\ExtraLanguagesFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_column;

#[CoversClass(TagsStorage::class)]
final class TagsStorageTest extends TestCase
{
    public static function provideNewTags(): iterable
    {
        yield 'a language with a bit' => ['ger-DE', true, 'ger-DE', ['ger-DE' => 'neu']];

        yield 'a language without a bit' => ['gsw-CH', true, 'eng-GB', ['gsw-CH' => 'neu', 'eng-GB' => 'neu']];

        yield 'switched off' => ['gsw-CH', false, 'gsw-CH', ['gsw-CH' => 'neu']];

        yield 'a core that does not know them' => ['gsw-CH', null, 'gsw-CH', ['gsw-CH' => 'neu']];
    }

    /**
     * A tag typed into content is created in the language of the field, and in the main one of the content if the
     * language has no bit.
     *
     * @param array<string, string> $keywords
     */
    #[DataProvider('provideNewTags')]
    public function testNewTag(string $languageCode, ?bool $isEnabled, string $mainLanguageCode, array $keywords): void
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->expects(self::once())->method('loadTagData')->with(16, 'neu', $mainLanguageCode)->willReturn([]);
        $gateway->expects(self::once())->method('storeFieldData');

        $tagsService = $this->createMock(TagsService::class);
        $tagsService->method('newTagCreateStruct')->willReturnCallback(
            static fn (int $parentTagId, string $code): TagCreateStruct => new TagCreateStruct(
                ['parentTagId' => $parentTagId, 'mainLanguageCode' => $code],
            ),
        );
        $tagsService->expects(self::once())->method('createTag')->willReturnCallback(
            static function (TagCreateStruct $createStruct) use ($mainLanguageCode, $keywords): Tag {
                self::assertSame($mainLanguageCode, $createStruct->mainLanguageCode);
                self::assertSame($keywords, $createStruct->getKeywords());

                return new Tag(['id' => 77]);
            },
        );

        $field = $this->store($gateway, $tagsService, $isEnabled, $languageCode);
        self::assertSame([77], array_column($field->value->externalData, 'id'));
    }

    public function testExistingTag(): void
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->expects(self::once())->method('loadTagData')->with(16, 'neu', 'eng-GB')->willReturn(['id' => '55']);
        $tagsService = $this->createMock(TagsService::class);
        $tagsService->expects(self::never())->method('createTag');

        $field = $this->store($gateway, $tagsService, true, 'gsw-CH');
        self::assertSame([55], array_column($field->value->externalData, 'id'));
    }

    private function store(Gateway $gateway, TagsService $tagsService, ?bool $isEnabled, string $languageCode): Field
    {
        $languageHandler = (new LanguageHandlerMock(ExtraLanguagesFactory::LANGUAGES))($this);
        $extraLanguages = $isEnabled === null
            ? new ExtraLanguages($languageHandler)
            : ExtraLanguagesFactory::create($languageHandler, $isEnabled);

        $field = new Field(['id' => 142, 'languageCode' => $languageCode, 'value' => new FieldValue()]);
        $field->value->externalData = [
            ['parent_id' => 16, 'keywords' => [$languageCode => 'neu'], 'main_language_code' => $languageCode],
        ];
        $versionInfo = new VersionInfo(
            ['versionNo' => 1, 'contentInfo' => new ContentInfo(['id' => 57, 'mainLanguageCode' => 'eng-GB'])],
        );
        (new TagsStorage($gateway, $tagsService, $extraLanguages))->storeFieldData($versionInfo, $field);

        return $field;
    }
}
