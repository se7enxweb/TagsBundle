<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway\DoctrineStorage;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway\MongoDbStorage;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use PHPUnit\Framework\Attributes\CoversClass;

use function array_map;
use function ksort;
use function sort;

#[CoversClass(MongoDbStorage::class)]
final class FieldStorageTest extends BaseTagsComparisonTestCase
{
    private Gateway $sql;

    private Gateway $mongoDb;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sql = new DoctrineStorage($this->getDatabaseConnection(), $this->tagsLanguageHandler);
        $this->mongoDb = new MongoDbStorage($this->storage, $this->tagsLanguageHandler);
    }

    public function testLoad(): void
    {
        foreach ([[142, 1], [142, 2], [942, 1], [1856, 1], [142, 3], [999, 1]] as [$fieldId, $versionNo]) {
            self::assertSame(
                $this->load($this->sql, $fieldId, $versionNo),
                $this->load($this->mongoDb, $fieldId, $versionNo),
                "Field {$fieldId}, version {$versionNo}",
            );
        }

        self::assertSame([16, 40, 201, 202], array_map(
            static fn (array $tag): int => $tag['id'],
            $this->load($this->mongoDb, 142, 1),
        ));
    }

    /**
     * Tag 203 has an unpublished keyword only, tag 204 none, and tag 999 does not exist.
     */
    public function testStore(): void
    {
        $store = static function (Gateway $gateway): void {
            $field = self::createField(142);
            $field->value->externalData = [2 => ['id' => 40], 0 => ['id' => 203], 1 => ['id' => 204], 3 => ['id' => 999], 4 => ['id' => 201]];
            $gateway->deleteFieldData(self::createVersion(1), [142]);
            $gateway->storeFieldData(self::createVersion(1), $field);
        };
        $this->assertSameBehavior(fn () => $store($this->sql), fn () => $store($this->mongoDb), [TagCollections::LINKS]);

        $tags = $this->load($this->mongoDb, 142, 1);
        self::assertSame($this->load($this->sql, 142, 1), $tags);
        self::assertSame([203, 40, 201], array_map(static fn (array $tag): int => $tag['id'], $tags));
    }

    public function testStoreNothing(): void
    {
        $store = static function (Gateway $gateway): void {
            $field = self::createField(142);
            $field->value->externalData = [];
            $gateway->storeFieldData(self::createVersion(1), $field);
        };
        $this->assertSameBehavior(fn () => $store($this->sql), fn () => $store($this->mongoDb), [TagCollections::LINKS]);
    }

    public function testDelete(): void
    {
        foreach ([[142, 242], [942], [999]] as $fieldIds) {
            $this->assertSameBehavior(
                fn () => $this->sql->deleteFieldData(self::createVersion(1), $fieldIds),
                fn () => $this->mongoDb->deleteFieldData(self::createVersion(1), $fieldIds),
                [TagCollections::LINKS],
            );
        }

        self::assertSame(1, $this->storage->count(TagCollections::LINKS, ['objectattribute_id' => 142]));
    }

    public function testLoadTagData(): void
    {
        $cases = [[16, 'Zebra', 'ger-DE'], [16, 'zebra', 'eng-US'], [16, 'always', 'eng-GB'], [0, 'always', 'eng-GB'], [16, 'unknown', 'eng-GB']];
        foreach ($cases as $case) {
            $this->assertSameBehavior(
                fn (): array => $this->sql->loadTagData(...$case),
                fn (): array => $this->mongoDb->loadTagData(...$case),
            );
        }
    }

    /**
     * The tags as they are ordered. SQL promises no order for the keywords of one tag.
     */
    private function load(Gateway $gateway, int $fieldId, int $versionNo): array
    {
        $field = self::createField($fieldId);
        $gateway->getFieldData(self::createVersion($versionNo), $field);

        return array_map(
            static function (array $tag): array {
                ksort($tag['keywords']);
                sort($tag['language_codes']);

                return $tag;
            },
            $field->value->externalData,
        );
    }

    private static function createField(int $id): Field
    {
        return new Field(['id' => $id, 'value' => new FieldValue()]);
    }

    private static function createVersion(int $versionNo): VersionInfo
    {
        return new VersionInfo(['versionNo' => $versionNo, 'contentInfo' => new ContentInfo(['id' => 57])]);
    }
}
