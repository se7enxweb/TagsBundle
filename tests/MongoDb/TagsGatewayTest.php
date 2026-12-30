<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Closure;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\DoctrineDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\MongoDb;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;

use function array_column;
use function count;
use function range;

#[CoversClass(MongoDb::class)]
final class TagsGatewayTest extends BaseTagsComparisonTestCase
{
    private const array LANGUAGES = [
        'any language' => null,
        'no language' => [],
        'English' => ['eng-GB'],
        'German' => ['ger-DE'],
        'two languages' => ['ger-DE', 'eng-US'],
        'unknown language' => ['cro-HR'],
    ];

    private Gateway $sql;

    private Gateway $mongoDb;

    protected function setUp(): void
    {
        parent::setUp();

        $maskGenerator = new MaskGenerator($this->tagsLanguageHandler);
        $this->sql = new DoctrineDatabase($this->getDatabaseConnection(), $this->tagsLanguageHandler, $maskGenerator);
        $this->mongoDb = new MongoDb($this->storage, $this->tagsLanguageHandler, $maskGenerator);
    }

    private static function provideReads(): iterable
    {
        foreach ([40, 201, 204, 999] as $id) {
            yield "basic data of tag {$id}" => [static fn (Gateway $gateway): array => $gateway->getBasicTagData($id)];
        }

        yield 'basic data by remote id' => [static fn (Gateway $gateway): array => $gateway->getBasicTagDataByRemoteId('kinds-202')];

        yield 'basic data by unknown remote id' => [static fn (Gateway $gateway): array => $gateway->getBasicTagDataByRemoteId('unknown')];

        foreach (self::LANGUAGES as $name => $languages) {
            foreach ([true, false] as $always) {
                $case = $name . ($always ? ', always available' : '');

                foreach ([40, 201, 202, 203, 204, 206, 207, 999] as $id) {
                    yield "tag {$id}, {$case}" => [static fn (Gateway $gateway): array => $gateway->getFullTagData($id, $languages, $always)];
                }

                yield "remote id, {$case}" => [static fn (Gateway $gateway): array => $gateway->getFullTagDataByRemoteId('kinds-202', $languages, $always)];

                foreach (['always', 'immer', 'Zebra', 'zebra', 'draft', 'nothing', 'unknown'] as $keyword) {
                    yield "keyword {$keyword} below a tag, {$case}" => [static fn (Gateway $gateway): array => $gateway->getFullTagDataByKeywordAndParentId($keyword, 16, $languages, $always)];
                }

                foreach ([0, 16, 201, 999] as $id) {
                    yield "number of children of {$id}, {$case}" => [static fn (Gateway $gateway): int => $gateway->getChildrenCount($id, $languages, $always)];

                    yield "synonyms of {$id}, {$case}" => [static fn (Gateway $gateway): array => $gateway->getSynonyms($id, 0, -1, $languages, $always)];

                    yield "number of synonyms of {$id}, {$case}" => [static fn (Gateway $gateway): int => $gateway->getSynonymCount($id, $languages, $always)];
                }
            }
        }

        foreach (['eztags', 'EZTAGS', 'ez', 'Z', 'immer', 'draft', '100%', '%sure', '(really)', '.', '', 'unknown'] as $keyword) {
            foreach (['eng-GB', 'ger-DE', 'cro-HR'] as $language) {
                foreach ([true, false] as $always) {
                    foreach ([true, false] as $exact) {
                        $case = "'{$keyword}' in {$language}" . ($always ? ', always available' : '') . ($exact ? ', exact' : '');

                        yield "tags with {$case}" => [static fn (Gateway $gateway): array => $gateway->getTagsByKeyword($keyword, $language, $always, $exact)];

                        yield "number of tags with {$case}" => [static fn (Gateway $gateway): int => $gateway->getTagsByKeywordCount($keyword, $language, $always, $exact)];
                    }
                }
            }
        }
    }

    /**
     * Reading changes nothing, so all cases share one filled database.
     */
    public function testReads(): void
    {
        $differences = [];
        foreach (self::provideReads() as $case => [$read]) {
            try {
                $this->assertSameBehavior(fn (): mixed => $read($this->sql), fn (): mixed => $read($this->mongoDb));
            } catch (ExpectationFailedException $e) {
                $differences[] = $case . ': ' . $e->getMessage() . ($e->getComparisonFailure()?->getDiff() ?? '');
            }
        }

        self::assertSame([], $differences);
    }

    private static function providePages(): iterable
    {
        foreach (self::LANGUAGES as $name => $languages) {
            foreach ([[0, -1], [0, 0], [0, 3], [2, 3], [6, 3], [50, 3], [3, -1]] as [$offset, $limit]) {
                yield "{$name}, {$limit} from {$offset}" => [$offset, $limit, $languages];
            }
        }
    }

    /**
     * The order matters here, so the lists are compared as they are.
     */
    public function testChildrenAreInTheSameOrder(): void
    {
        foreach (self::providePages() as $case => [$offset, $limit, $languages]) {
            foreach ([0, 16, 47] as $tagId) {
                foreach ([true, false] as $always) {
                    $sql = $this->sql->getChildren($tagId, $offset, $limit, $languages, $always);
                    $mongoDb = $this->mongoDb->getChildren($tagId, $offset, $limit, $languages, $always);

                    self::assertSame(array_column($sql, 'keyword'), array_column($mongoDb, 'keyword'), $case);
                    self::assertSame(array_column($sql, 'id'), array_column($mongoDb, 'id'), $case);
                }
            }
        }
    }

    /**
     * SQL gives synonyms and search results of a page without a definite order, so only the pages together are compared.
     */
    public function testPagesTogetherAreTheWholeList(): void
    {
        $lists = [
            fn (int $offset, int $limit): array => $this->mongoDb->getSynonyms(16, $offset, $limit),
            fn (int $offset, int $limit): array => $this->mongoDb->getSynonyms(16, $offset, $limit, ['ger-DE']),
            fn (int $offset, int $limit): array => $this->mongoDb->getTagsByKeyword('e', 'eng-GB', true, false, $offset, $limit),
        ];
        foreach ($lists as $list) {
            $ids = array_column($list(0, -1), 'id');
            self::assertGreaterThan(1, count($ids));

            $pages = [];
            foreach (range(0, count($ids)) as $offset) {
                $page = array_column($list($offset, 1), 'id');
                self::assertLessThanOrEqual(1, count($page));
                $pages = [...$pages, ...$page];
            }

            self::assertEqualsCanonicalizing($ids, $pages);
        }
    }

    /**
     * Tags are read in portions while looking for a language.
     */
    public function testLanguageOfFewAmongManyChildren(): void
    {
        $sql = $this->getDatabaseConnection();
        $tags = [];
        $keywords = [];
        foreach (range(1000, 2200) as $id) {
            $isGerman = $id % 400 === 0;
            $tag = ['id' => $id, 'parent_id' => 94, 'keyword' => 'tag ' . $id, 'path_string' => "/50/94/{$id}/", 'remote_id' => 'many-' . $id, 'main_language_id' => $isGerman ? 4 : 2, 'language_mask' => $isGerman ? 4 : 2];
            $keyword = ['keyword_id' => $id, 'language_id' => $isGerman ? 4 : 2, 'keyword' => 'tag ' . $id, 'locale' => $isGerman ? 'ger-DE' : 'eng-GB', 'status' => 1];
            $sql->insert(TagCollections::TAGS, $tag);
            $sql->insert(TagCollections::KEYWORDS, $keyword);
            $tags[] = $this->storage->toDocument(TagCollections::TAGS, $tag);
            $keywords[] = $keyword;
        }

        $this->storage->getConnection()->insertMany(TagCollections::TAGS, $tags);
        $this->storage->insertAll(TagCollections::KEYWORDS, $keywords);

        foreach ([[0, -1], [0, 2], [1, 2], [2, 2]] as [$offset, $limit]) {
            self::assertSame(
                array_column($this->sql->getChildren(94, $offset, $limit, ['ger-DE']), 'id'),
                array_column($this->mongoDb->getChildren(94, $offset, $limit, ['ger-DE']), 'id'),
            );
        }

        self::assertSame(3, $this->mongoDb->getChildrenCount(94, ['ger-DE']));
        self::assertSame(1201, $this->mongoDb->getChildrenCount(94));
    }

    public static function provideChanges(): iterable
    {
        $create = [
            'mainLanguageCode' => 'ger-DE',
            'keywords' => ['eng-GB' => 'New', 'ger-DE' => 'Neu'],
            'remoteId' => 'new-tag',
            'alwaysAvailable' => true,
        ];

        yield 'create' => [static fn (Gateway $gateway): int => $gateway->create(new CreateStruct($create), $gateway->getBasicTagData(40))];

        yield 'create at the top' => [static fn (Gateway $gateway): int => $gateway->create(new CreateStruct(['alwaysAvailable' => false] + $create))];

        yield 'create two' => [
            static fn (Gateway $gateway): array => [
                $gateway->create(new CreateStruct($create)),
                $gateway->create(new CreateStruct(['remoteId' => 'second'] + $create)),
            ],
        ];

        yield 'create synonym' => [static fn (Gateway $gateway): int => $gateway->createSynonym(new SynonymCreateStruct(['mainTagId' => 40] + $create), $gateway->getBasicTagData(40))];

        yield 'create synonym at the top' => [static fn (Gateway $gateway): int => $gateway->createSynonym(new SynonymCreateStruct(['mainTagId' => 16] + $create), $gateway->getBasicTagData(16))];

        yield 'update' => [static fn (Gateway $gateway) => $gateway->update(new UpdateStruct($create), 202)];

        yield 'update, not always available' => [static fn (Gateway $gateway) => $gateway->update(new UpdateStruct(['alwaysAvailable' => false] + $create), 202)];

        yield 'update of a tag that does not exist' => [static fn (Gateway $gateway) => $gateway->update(new UpdateStruct(['keywords' => ['ger-DE' => 'Neu']] + $create), 999)];

        yield 'move synonym' => [static fn (Gateway $gateway) => $gateway->moveSynonym(95, $gateway->getBasicTagData(40))];

        yield 'convert to synonym' => [static fn (Gateway $gateway) => $gateway->convertToSynonym(80, $gateway->getBasicTagData(40))];

        yield 'transfer links' => [static fn (Gateway $gateway) => $gateway->transferTagAttributeLinks(201, 16)];

        yield 'transfer links of a tag without any' => [static fn (Gateway $gateway) => $gateway->transferTagAttributeLinks(5, 16)];

        yield 'move' => [static fn (Gateway $gateway) => $gateway->moveSubtree($gateway->getBasicTagData(16), $gateway->getBasicTagData(40))];

        yield 'move to the top' => [static fn (Gateway $gateway) => $gateway->moveSubtree($gateway->getBasicTagData(201))];

        yield 'move from below to another tag' => [static fn (Gateway $gateway) => $gateway->moveSubtree($gateway->getBasicTagData(7), $gateway->getBasicTagData(47))];

        yield 'delete' => [static fn (Gateway $gateway) => $gateway->deleteTag(16)];

        yield 'delete a synonym' => [static fn (Gateway $gateway) => $gateway->deleteTag(206)];

        yield 'delete a tag that does not exist' => [static fn (Gateway $gateway) => $gateway->deleteTag(999)];
    }

    #[DataProvider('provideChanges')]
    public function testChange(Closure $change): void
    {
        $this->assertSameBehavior(
            fn (): mixed => $change($this->sql),
            fn (): mixed => $change($this->mongoDb),
            self::TABLES,
        );
    }

    public function testRemoteIdIsUnique(): void
    {
        $create = static fn (Gateway $gateway): int => $gateway->create(
            new CreateStruct([
                'mainLanguageCode' => 'eng-GB',
                'keywords' => ['eng-GB' => 'New'],
                'remoteId' => 'kinds-201',
                'alwaysAvailable' => true,
            ]),
        );

        $this->assertSameBehavior(fn (): int => $create($this->sql), fn (): int => $create($this->mongoDb), self::TABLES);
    }

    /**
     * Exponential stores a keyword in a language beyond the 62 with language id 0.
     */
    public function testKeywordsInFurtherLanguages(): void
    {
        $further = ['keyword_id' => 202, 'language_id' => 0, 'keyword' => 'ever', 'locale' => 'x-further', 'status' => 1];
        $this->getDatabaseConnection()->insert(TagCollections::KEYWORDS, $further);
        $this->storage->insert(TagCollections::KEYWORDS, $further);

        foreach ([null, ['x-further'], ['eng-GB'], ['ger-DE']] as $languages) {
            foreach ([true, false] as $always) {
                $read = static fn (Gateway $gateway): array => $gateway->getFullTagData(202, $languages, $always);
                $this->assertSameBehavior(fn (): array => $read($this->sql), fn (): array => $read($this->mongoDb));
            }
        }

        $this->mongoDb->update(
            new UpdateStruct([
                'mainLanguageCode' => 'eng-GB',
                'keywords' => ['eng-GB' => 'New'],
                'remoteId' => 'kinds-202',
                'alwaysAvailable' => false,
            ]),
            202,
        );
        self::assertSame($further, $this->storage->findOne(TagCollections::KEYWORDS, ['keyword_id' => 202, 'locale' => 'x-further']));
        self::assertSame(2, $this->storage->count(TagCollections::KEYWORDS, ['keyword_id' => 202]));

        $this->mongoDb->deleteTag(202);
        self::assertSame(0, $this->storage->count(TagCollections::KEYWORDS, ['keyword_id' => 202]));
    }
}
