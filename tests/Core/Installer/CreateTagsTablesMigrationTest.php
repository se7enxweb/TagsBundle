<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\Exception\AbortMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationTag;
use Ibexa\DoctrineSchema\Builder\SchemaBuilder;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Netgen\TagsBundle\Installer\BuildSchemaListener;
use Netgen\TagsBundle\Migration\CreateTagsTablesMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function array_keys;
use function array_map;
use function count;
use function implode;
use function in_array;
use function sort;

final class CreateTagsTablesMigrationTest extends TestCase
{
    private const TABLES = ['eztags', 'eztags_attribute_link', 'eztags_keyword'];

    public function testCreatesTheTablesOfTheSchemaFile(): void
    {
        $connection = $this->connect(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach ($this->getStatements($connection) as $sql) {
            $connection->executeStatement($sql);
        }

        $schemaManager = $connection->createSchemaManager();
        $created = array_map(
            static fn (Table $table): string => $table->getObjectName()->toString(),
            $schemaManager->introspectSchema()->getTables(),
        );
        sort($created);

        self::assertSame(self::TABLES, $created);

        foreach ((new SchemaImporter())->importFromFile(self::getSchemaPath())->getTables() as $table) {
            $name = $table->getObjectName()->toString();
            $columns = static fn (Table $table): array => array_map(
                static fn (Column $column): string => $column->getObjectName()->getIdentifier()->getValue(),
                $table->getColumns(),
            );

            self::assertSame($columns($table), $columns($schemaManager->introspectTableByUnquotedName($name)));
        }
    }

    /**
     * @param list<string> $existing
     */
    #[DataProvider('provideExistingTables')]
    public function testCreatesOnlyTheMissingTables(array $existing): void
    {
        $connection = $this->connect(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ($existing as $table) {
            $connection->executeStatement('CREATE TABLE ' . $table . ' (main_language_id INTEGER NOT NULL)');
        }

        $schemaManager = $connection->createSchemaManager();
        foreach ($this->getStatements($connection) as $sql) {
            $connection->executeStatement($sql);
        }

        foreach (self::TABLES as $table) {
            $columns = $schemaManager->introspectTableByUnquotedName($table)->getColumns();

            if (in_array($table, $existing, true)) {
                self::assertCount(1, $columns, $table . ' was changed');
            } else {
                self::assertGreaterThan(1, count($columns), $table . ' was not created');
            }
        }
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideExistingTables(): iterable
    {
        yield 'all' => [self::TABLES];

        yield 'only eztags' => [['eztags']];

        yield 'without eztags_attribute_link' => [['eztags', 'eztags_keyword']];

        yield 'without eztags_keyword' => [['eztags', 'eztags_attribute_link']];

        yield 'without eztags' => [['eztags_attribute_link', 'eztags_keyword']];
    }

    /**
     * A project can hide tables from Doctrine. They exist all the same, and creating them again would stop every run.
     */
    public function testSchemaFilterOfTheProjectHidesNoTable(): void
    {
        $connection = $this->connect(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->getConfiguration()->setSchemaAssetsFilter(static fn (): bool => false);

        foreach ($this->getStatements($connection) as $sql) {
            $connection->executeStatement($sql);
        }

        self::assertSame([], $this->getStatements($connection));
    }

    public function testStopsBeforeTheUpdateOfTagsWithoutLanguages(): void
    {
        $connection = $this->connect(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE eztags (id INTEGER NOT NULL, keyword VARCHAR(255) NOT NULL)');

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('eztags-dbupdate-1.4-to-2.0.sql');

        $this->getStatements($connection);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('provideDatabases')]
    public function testEveryDatabaseGetsItsOwnStatements(array $parameters, string $expected): void
    {
        $sql = implode(";\n", $this->getStatements($this->connectWithoutServer($parameters)));

        foreach (self::TABLES as $table) {
            self::assertStringContainsString('CREATE TABLE ' . $table . ' (', $sql);
        }

        self::assertStringContainsString($expected, $sql);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideDatabases(): iterable
    {
        yield 'MySQL' => [['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0'], 'keyword(191)'];

        yield 'MariaDB' => [['driver' => 'pdo_mysql', 'serverVersion' => '11.4.2-MariaDB'], 'keyword(191)'];

        yield 'PostgreSQL' => [['driver' => 'pdo_pgsql', 'serverVersion' => '16.0'], 'GENERATED BY DEFAULT AS IDENTITY'];
    }

    /**
     * Exponential keeps a full-text table on SQLite. Its columns have no type, so the whole schema cannot be read.
     */
    public function testWorksNextToFullTextTables(): void
    {
        $connection = $this->connect(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE VIRTUAL TABLE full_text USING fts5(search_text)');

        foreach ($this->getStatements($connection) as $sql) {
            $connection->executeStatement($sql);
        }

        self::assertTrue($connection->createSchemaManager()->tablesExist(self::TABLES));
    }

    public function testInstallerFindsTheMigration(): void
    {
        $container = new ContainerBuilder();
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../../bundle/Resources/config'));
        $loader->load('migrations.yaml');

        self::assertSame(
            [CreateTagsTablesMigration::class],
            array_keys($container->findTaggedServiceIds(IbexaMigrationTag::TAG)),
        );
    }

    /**
     * @return string[]
     */
    private function getStatements(Connection $connection): array
    {
        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addSubscriber(new BuildSchemaListener(self::getSchemaPath()));

        $migration = new CreateTagsTablesMigration(
            $connection,
            new NullLogger(),
            new SchemaBuilder($eventDispatcher, new SchemaImporter()),
        );

        // Doctrine reads the whole database when this schema is used, which must not happen
        $schema = $this->createMock(Schema::class);
        $schema->expects(self::never())->method(self::anything());

        $migration->up($schema);

        return array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function connect(array $parameters): Connection
    {
        return DriverManager::getConnection($parameters);
    }

    /**
     * A connection that knows its database and finds no tables, without a server.
     *
     * @param array<string, mixed> $parameters
     */
    private function connectWithoutServer(array $parameters): Connection
    {
        $connection = self::createStub(Connection::class);
        $platform = $this->connect($parameters)->getDatabasePlatform();
        $connection->method('getDatabasePlatform')->willReturn($platform);

        if ($platform instanceof PostgreSQLPlatform) {
            $connection->method('fetchOne')->willReturn(null);
        } else {
            $connection->method('fetchOne')->willThrowException(
                new TableNotFoundException(self::createStub(DriverException::class), null),
            );
        }

        return $connection;
    }

    private static function getSchemaPath(): string
    {
        return __DIR__ . '/../../../bundle/Resources/schema/legacy.yaml';
    }
}
