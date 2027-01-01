<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExponentialNames;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\DoctrineSchema\MongoDb\IdGenerator;
use Ibexa\DoctrineSchema\MongoDb\SchemaInstaller;
use Ibexa\Tests\Core\Persistence\Legacy\MongoDb\BaseGatewayComparisonTestCase;
use Ibexa\Tests\Core\Persistence\Legacy\MongoDb\MongoDbDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content\LanguageHandlerMock;

use function array_filter;
use function array_map;
use function file_get_contents;
use function preg_split;

/**
 * Asks the same of SQL and of MongoDB, on the same tags.
 *
 * Needs a replica set in the environment variable MONGODB_URL. The database in it is emptied.
 */
abstract class BaseTagsComparisonTestCase extends BaseGatewayComparisonTestCase
{
    protected const array TABLES = [TagCollections::TAGS, TagCollections::KEYWORDS, TagCollections::LINKS];

    private const string FIXTURES = __DIR__ . '/../_fixtures/';

    protected LanguageHandler $tagsLanguageHandler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tagsLanguageHandler = (new LanguageHandlerMock($this->getExtraLanguages()))($this);
        $this->storage = $this->fillTagCollections();
    }

    protected function insertFixtures(): void
    {
        parent::insertFixtures();
        $this->insertTagFixtures();
    }

    protected function insertTagFixtures(): void
    {
        $connection = $this->getDatabaseConnection();
        $schema = (string) file_get_contents(self::FIXTURES . 'schema/schema.' . $this->db . '.sql');
        $statements = preg_split('(;\s*$)m', $schema);
        self::assertIsArray($statements);
        foreach (array_filter(array_map(trim(...), $statements), static fn (string $statement): bool => $statement !== '') as $statement) {
            $connection->executeStatement($statement);
        }

        $this->insertDatabaseFixture(self::FIXTURES . 'tags_tree.php');
        // The importer empties the tables of each file first, so the second one is added row by row
        foreach ($this->getFixtureFiles() as $file) {
            foreach (require self::FIXTURES . $file as $table => $rows) {
                foreach ($rows as $row) {
                    $connection->insert($table, $row);
                }
            }
        }
    }

    /**
     * @return string[]
     */
    protected function getFixtureFiles(): array
    {
        return ['tags_of_all_kinds.php'];
    }

    /**
     * @return array<string, int> ids by code of languages that have no bit
     */
    protected function getExtraLanguages(): array
    {
        return [];
    }

    private function fillTagCollections(): Storage
    {
        $connection = new Connection(ConnectionSettings::fromUrl((string) MongoDbDatabase::getUrl()));
        $definitions = new CollectionDefinitions((new TagCollections())->getCollections());
        self::assertSame([], (new SchemaInstaller($connection, $definitions))->install());

        $storage = new Storage($connection, $definitions, new IdGenerator($connection), new ExponentialNames());
        foreach (self::TABLES as $table) {
            $connection->delete($table, []);
            $connection->insertMany($table, array_map(
                static fn (array $row): array => $storage->toDocument($table, $row),
                $this->getDatabaseConnection()->fetchAllAssociative('SELECT * FROM ' . $table),
            ));
        }

        return $storage;
    }
}
