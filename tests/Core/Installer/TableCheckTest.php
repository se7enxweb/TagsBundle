<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Netgen\TagsBundle\Installer\TableCheck;
use PHPUnit\Framework\TestCase;

use function getenv;
use function is_string;

/**
 * Runs on the database in the variable DATABASE, or on SQLite.
 */
final class TableCheckTest extends TestCase
{
    private const TABLE = 'eztags_table_check';

    private Connection $connection;

    protected function setUp(): void
    {
        $url = getenv('DATABASE');
        $this->connection = DriverManager::getConnection(
            is_string($url) && $url !== ''
                ? (new DsnParser(['mysql' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse($url)
                : ['driver' => 'pdo_sqlite', 'memory' => true],
        );
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
        $this->connection->close();
    }

    public function testFindsATableThatTheProjectHides(): void
    {
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (): bool => false);
        self::assertFalse(TableCheck::exists($this->connection, self::TABLE));

        $this->connection->executeStatement('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL)');
        self::assertTrue(TableCheck::exists($this->connection, self::TABLE));
    }

    /**
     * PostgreSQL gives up a transaction in which a statement failed.
     */
    public function testAMissingTableLeavesTheTransactionOpen(): void
    {
        $this->connection->beginTransaction();
        self::assertFalse(TableCheck::exists($this->connection, self::TABLE));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT 1'));
        $this->connection->rollBack();
    }
}
