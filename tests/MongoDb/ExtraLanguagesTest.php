<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Closure;
use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway as StorageGateway;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway\DoctrineStorage;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway\MongoDbStorage;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\DoctrineDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\MongoDb;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\ExtraLanguagesFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_map;
use function ksort;
use function sort;

/**
 * Tags in languages that have no bit, on SQL and on MongoDB.
 */
#[CoversClass(MongoDb::class)]
#[CoversClass(MongoDbStorage::class)]
final class ExtraLanguagesTest extends BaseTagsComparisonTestCase
{
    private Gateway $sql;

    private Gateway $mongoDb;

    protected function setUp(): void
    {
        parent::setUp();

        $maskGenerator = new MaskGenerator($this->tagsLanguageHandler);
        $extraLanguages = ExtraLanguagesFactory::create($this->tagsLanguageHandler);
        $this->sql = new DoctrineDatabase($this->getDatabaseConnection(), $this->tagsLanguageHandler, $maskGenerator, $extraLanguages);
        $this->mongoDb = new MongoDb($this->storage, $this->tagsLanguageHandler, $maskGenerator, $extraLanguages);
    }

    public function testReads(): void
    {
        foreach ([16, 301, 302, 304, 999] as $id) {
            $this->assertSameBehavior(fn (): array => $this->sql->getBasicTagData($id), fn (): array => $this->mongoDb->getBasicTagData($id));
        }
        self::assertSame([1000000001, 1000000003], $this->mongoDb->getBasicTagData(301)['extra_language_ids']);
        self::assertSame([1000000003], $this->mongoDb->getBasicTagDataByRemoteId('extra-302')['extra_language_ids']);

        foreach ([null, ['gsw-CH'], ['nds-DE', 'ger-DE'], ['eng-GB'], ['xxx-XX']] as $languages) {
            foreach ([true, false] as $always) {
                $reads = [
                    static fn (Gateway $gateway): array => $gateway->getFullTagData(301, $languages, $always),
                    static fn (Gateway $gateway): array => $gateway->getFullTagData(302, $languages, $always),
                    static fn (Gateway $gateway): array => $gateway->getFullTagDataByRemoteId('extra-304', $languages, $always),
                    static fn (Gateway $gateway): array => $gateway->getFullTagDataByKeywordAndParentId('Bärg', 16, $languages, $always),
                    static fn (Gateway $gateway): array => $gateway->getSynonyms(301, 0, -1, $languages, $always),
                    static fn (Gateway $gateway): int => $gateway->getSynonymCount(301, $languages, $always),
                    static fn (Gateway $gateway): int => $gateway->getChildrenCount(16, $languages, $always),
                    static fn (Gateway $gateway): array => $gateway->getTagsByKeyword('B', $languages[0] ?? 'gsw-CH', $always, false),
                ];
                foreach ($reads as $read) {
                    $this->assertSameBehavior(fn (): mixed => $read($this->sql), fn (): mixed => $read($this->mongoDb));
                }
            }
        }
    }

    public static function provideChanges(): iterable
    {
        $update = static function (int $tagId, array $keywords, string $mainLanguageCode, bool $always): Closure {
            return static function (Gateway $gateway) use ($tagId, $keywords, $mainLanguageCode, $always): void {
                $updateStruct = new UpdateStruct();
                $updateStruct->keywords = $keywords;
                $updateStruct->mainLanguageCode = $mainLanguageCode;
                $updateStruct->remoteId = 'extra-' . $tagId;
                $updateStruct->alwaysAvailable = $always;
                $gateway->update($updateStruct, $tagId);
            };
        };

        yield 'one changed, one added, one removed' => [$update(301, ['eng-GB' => 'mountain', 'gsw-CH' => 'Gebirg', 'eng-US' => 'mount'], 'eng-GB', true)];

        yield 'another main language' => [$update(301, ['eng-GB' => 'mountain', 'ger-DE' => 'Berg', 'gsw-CH' => 'Bärg', 'nds-DE' => 'Barg'], 'ger-DE', true)];

        yield 'not always available' => [$update(301, ['eng-GB' => 'mountain', 'gsw-CH' => 'Bärg'], 'eng-GB', false)];

        yield 'unpublished keyword stays' => [$update(302, ['ger-DE' => 'Dorf'], 'ger-DE', false)];

        yield 'unpublished keyword is replaced' => [$update(302, ['ger-DE' => 'Dorf', 'gsw-CH' => 'Dorf'], 'ger-DE', false)];

        yield 'unknown language stays' => [$update(304, ['eng-GB' => 'cabin'], 'eng-GB', true)];

        yield 'main language without a bit' => [$update(301, ['eng-GB' => 'mountain', 'gsw-CH' => 'Bärg'], 'gsw-CH', true)];

        foreach (['ger-DE', 'gsw-CH'] as $mainLanguageCode) {
            yield "new tag, main language {$mainLanguageCode}" => [static function (Gateway $gateway) use ($mainLanguageCode): void {
                $createStruct = new CreateStruct();
                $createStruct->parentTagId = 301;
                $createStruct->mainLanguageCode = $mainLanguageCode;
                $createStruct->keywords = ['gsw-CH' => 'Hüsli', 'ger-DE' => 'Haus'];
                $createStruct->remoteId = 'new-tag';
                $createStruct->alwaysAvailable = true;
                $gateway->create($createStruct, $gateway->getBasicTagData(301));
            }];

            yield "new synonym, main language {$mainLanguageCode}" => [static function (Gateway $gateway) use ($mainLanguageCode): void {
                $createStruct = new SynonymCreateStruct();
                $createStruct->mainTagId = 301;
                $createStruct->mainLanguageCode = $mainLanguageCode;
                $createStruct->keywords = ['gsw-CH' => 'Hüsli', 'ger-DE' => 'Haus'];
                $createStruct->remoteId = 'new-synonym';
                $createStruct->alwaysAvailable = false;
                $gateway->createSynonym($createStruct, $gateway->getBasicTagData(301));
            }];
        }

        yield 'delete' => [static fn (Gateway $gateway) => $gateway->deleteTag(301)];
    }

    /**
     * @param \Closure(\Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway): mixed $change
     */
    #[DataProvider('provideChanges')]
    public function testChanges(Closure $change): void
    {
        $this->assertSameBehavior(fn (): mixed => $change($this->sql), fn (): mixed => $change($this->mongoDb), self::TABLES);
    }

    /**
     * The unpublished keyword is left out.
     */
    public function testField(): void
    {
        $extraLanguages = ExtraLanguagesFactory::create($this->tagsLanguageHandler);
        $sql = $this->loadField(new DoctrineStorage($this->getDatabaseConnection(), $this->tagsLanguageHandler, $extraLanguages));

        self::assertSame($sql, $this->loadField(new MongoDbStorage($this->storage, $this->tagsLanguageHandler, $extraLanguages)));
        self::assertSame(['eng-GB', 'ger-DE', 'gsw-CH', 'nds-DE'], $sql[0]['language_codes']);
        self::assertSame(['ger-DE' => 'Dorf', 'nds-DE' => 'Dorp'], $sql[1]['keywords']);
    }

    protected function getFixtureFiles(): array
    {
        return [...parent::getFixtureFiles(), 'tags_in_extra_languages.php'];
    }

    protected function getExtraLanguages(): array
    {
        return ExtraLanguagesFactory::LANGUAGES;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadField(StorageGateway $gateway): array
    {
        $field = new Field(['id' => 143, 'value' => new FieldValue()]);
        $gateway->getFieldData(new VersionInfo(['versionNo' => 1, 'contentInfo' => new ContentInfo(['id' => 57])]), $field);

        return array_map(
            static function (array $tag): array {
                ksort($tag['keywords']);
                sort($tag['language_codes']);

                return $tag;
            },
            $field->value->externalData,
        );
    }
}
