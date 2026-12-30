<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Ibexa\Core\Persistence\Doctrine\JoinedTablesTracker;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\CriteriaConverter as MongoDbCriteriaConverter;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Finder;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\SortClauseConverter as MongoDbSortClauseConverter;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\SortClauseHandler\CommonHandler;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\SqlHandlers;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriteriaConverter;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriterionHandler;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\SortClauseConverter;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\SortClauseHandler;
use Ibexa\Core\Search\Legacy\Content\Gateway\DoctrineDatabase as SqlContentGateway;
use Ibexa\Core\Search\Legacy\Content\Gateway\MongoDb as MongoDbContentGateway;
use Ibexa\Core\Search\Legacy\Content\Location\Gateway\DoctrineDatabase as SqlLocationGateway;
use Ibexa\Core\Search\Legacy\Content\Location\Gateway\MongoDb as MongoDbLocationGateway;
use Ibexa\Tests\Core\Persistence\Legacy\MongoDb\MongoDbDatabase;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\TagId;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\TagKeyword;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\Value\TagKeywordValue;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use Netgen\TagsBundle\Core\Search\Legacy\Content\Common\Gateway\CriterionHandler\Tags\TagId as TagIdHandler;
use Netgen\TagsBundle\Core\Search\Legacy\Content\Common\Gateway\CriterionHandler\Tags\TagKeyword as TagKeywordHandler;
use Netgen\TagsBundle\Core\Search\MongoDb\TagsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use ReflectionClass;

use function array_column;
use function array_map;
use function dirname;
use function implode;

/**
 * Asks the search on SQL and on MongoDB for the same tags in the same contents.
 */
#[CoversClass(TagsHandler::class)]
final class TagCriteriaTest extends BaseTagsComparisonTestCase
{
    /** How many items are few to the search: with one, results are large and read in portions. */
    private const array FEW = [2000, 1];

    protected function insertFixtures(): void
    {
        $coreTests = dirname((string) (new ReflectionClass(MongoDbDatabase::class))->getFileName(), 4);
        $this->insertDatabaseFixture($coreTests . '/Search/Legacy/_fixtures/full_dump.php');
        $this->insertTagFixtures();
        $this->insertDatabaseFixture(__DIR__ . '/../_fixtures/content_fields.php');
        $this->insertDatabaseFixture(__DIR__ . '/../_fixtures/content_type_field_definitions.php');

        // In a version that is not the current one
        $this->getDatabaseConnection()->insert(
            TagCollections::LINKS,
            ['id' => 3001, 'keyword_id' => 204, 'objectattribute_id' => 242, 'objectattribute_version' => 99, 'object_id' => 58, 'priority' => 0],
        );
    }

    public function testTheSameContents(): void
    {
        $sql = new SqlContentGateway(
            $this->getDatabaseConnection(),
            $this->createSqlCriteriaConverter(),
            $this->createSqlSortClauseConverter(),
            $this->getLanguageHandler(),
        );
        foreach (self::FEW as $few) {
            $mongoDb = new MongoDbContentGateway($this->storage, $this->createFinder($few), $this->getMaskGenerator());
            $this->assertSameResults(
                static fn (Criterion $criterion): array => $sql->find($criterion, 0, 100, [new SortClause\ContentId()]),
                static fn (Criterion $criterion): array => $mongoDb->find($criterion, 0, 100, [new SortClause\ContentId()]),
                'ezcontentobject_id',
            );
        }
    }

    public function testTheSameLocations(): void
    {
        $sql = new SqlLocationGateway(
            $this->getDatabaseConnection(),
            $this->createSqlCriteriaConverter(),
            $this->createSqlSortClauseConverter(),
            $this->getLanguageHandler(),
        );
        foreach (self::FEW as $few) {
            $mongoDb = new MongoDbLocationGateway($this->storage, $this->createFinder($few), $this->getMaskGenerator());
            $this->assertSameResults(
                static fn (Criterion $criterion): array => $sql->find($criterion, 0, 100, [new SortClause\ContentId()]),
                static fn (Criterion $criterion): array => $mongoDb->find($criterion, 0, 100, [new SortClause\ContentId()]),
                'node_id',
            );
        }
    }

    private static function provideCriteria(): iterable
    {
        yield 'tag' => new TagId(40);

        yield 'tags' => new TagId([40, 41]);

        yield 'tag in an old version too' => new TagId(201);

        yield 'tag in an old version only' => new TagId(204);

        yield 'unknown tag' => new TagId(999);

        yield 'tag in a field' => new TagId(61, 'tags');

        yield 'tag in another field' => new TagId(40, 'tags');

        yield 'tag in an unknown field' => new TagId(40, 'unknown');

        yield 'all of two' => new Criterion\LogicalAnd([new TagId(16), new TagId(40)]);

        yield 'one of two' => new Criterion\LogicalOr([new TagId(41), new TagKeyword(Operator::EQ, 'template')]);

        yield 'not the tag' => new Criterion\LogicalNot(new TagId(16));

        yield 'one without the other' => new Criterion\LogicalAnd([new TagId(16), new Criterion\LogicalNot(new TagKeyword(Operator::EQ, 'eztags'))]);

        foreach ([null, 'tags', 'unknown'] as $field) {
            foreach ([null, ['eng-GB'], ['ger-DE'], ['cro-HR', 'eng-US']] as $languages) {
                foreach ([true, false] as $always) {
                    $value = $languages === null ? null : new TagKeywordValue($languages, $always);
                    $case = ($field ?? 'any field') . ', ' . implode(' ', $languages ?? ['any language']) . ($always ? ', always available' : '');

                    foreach (['eztags', 'EZTAGS', 'template', 'php', 'immer', 'zebra', 'unknown'] as $keyword) {
                        yield "{$keyword}: {$case}" => new TagKeyword(Operator::EQ, $keyword, $field, $value);
                    }

                    yield "two keywords: {$case}" => new TagKeyword(Operator::IN, ['eztags', 'cms'], $field, $value);

                    foreach (['%e%', 'ez%', 'EZ%', '%tags', 'eztags', '100% sure (%', '%.%', '%'] as $pattern) {
                        yield "like {$pattern}: {$case}" => new TagKeyword(Operator::LIKE, $pattern, $field, $value);
                    }
                }
            }
        }
    }

    private function assertSameResults(callable $sql, callable $mongoDb, string $key): void
    {
        $select = static fn (array $result): array => [
            'count' => [(int) $result['count']],
            'ids' => array_map('intval', array_column($result['rows'], $key)),
        ];

        $differences = [];
        foreach (self::provideCriteria() as $case => $criterion) {
            try {
                $this->assertSameBehavior(
                    static fn (): array => $select($sql($criterion)),
                    static fn (): array => $select($mongoDb($criterion)),
                );
            } catch (ExpectationFailedException $e) {
                $differences[] = $case . ': ' . ($e->getComparisonFailure()?->getDiff() ?? $e->getMessage());
            }
        }

        self::assertSame([], $differences);
        self::assertNotSame([], $select($mongoDb(new TagId(40)))['ids']);
    }

    private function createFinder(int $few): Finder
    {
        $permissionResolver = self::createStub(PermissionResolver::class);

        return new Finder(
            $this->storage,
            new MongoDbCriteriaConverter([new TagsHandler()], new SqlHandlers([], [TagIdHandler::class, TagKeywordHandler::class])),
            new MongoDbSortClauseConverter([new CommonHandler($permissionResolver)]),
            $few,
        );
    }

    private function getMaskGenerator(): MaskGenerator
    {
        return new MaskGenerator($this->getLanguageHandler());
    }

    private function createSqlCriteriaConverter(): CriteriaConverter
    {
        $connection = $this->getDatabaseConnection();

        return new CriteriaConverter([
            new TagIdHandler($connection, new JoinedTablesTracker()),
            new TagKeywordHandler($connection, new JoinedTablesTracker()),
            new CriterionHandler\LogicalAnd($connection, new JoinedTablesTracker()),
            new CriterionHandler\LogicalOr($connection, new JoinedTablesTracker()),
            new CriterionHandler\LogicalNot($connection, new JoinedTablesTracker()),
        ]);
    }

    private function createSqlSortClauseConverter(): SortClauseConverter
    {
        return new SortClauseConverter([new SortClauseHandler\ContentId($this->getDatabaseConnection())]);
    }
}
