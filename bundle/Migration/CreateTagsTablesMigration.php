<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Migration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\Contracts\DoctrineSchema\Builder\SchemaBuilderInterface;
use Netgen\TagsBundle\Installer\TableCheck;
use Psr\Log\LoggerInterface;

use function in_array;

/**
 * Creates each table of this bundle that is missing.
 *
 * A new site is installed from the migrations of the packages. The schema event, which describes the same
 * tables, is only used to compare a database with its schema.
 */
final class CreateTagsTablesMigration extends AbstractMigration implements IbexaMigrationInterface
{
    private const TABLES = ['eztags', 'eztags_attribute_link', 'eztags_keyword'];

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly SchemaBuilderInterface $schemaBuilder,
    ) {
        parent::__construct($connection, $logger);
    }

    public static function getTargetVersion(): string
    {
        return '4.6.0';
    }

    public static function getCreationDate(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-29 00:00:00');
    }

    public function getDescription(): string
    {
        return 'Creates the tables of the tags bundle';
    }

    /**
     * MySQL and MariaDB commit by themselves when a table is created.
     */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Only these tables are looked up: reading the whole schema fails on SQLite where Exponential keeps full-text tables
        // Tags in one language only: the update creates eztags_keyword itself and fills it from the tags
        $this->abortIf(
            TableCheck::exists($this->connection, 'eztags')
            && !$this->sm->introspectTableByUnquotedName('eztags')->hasColumn('main_language_id'),
            'The table "eztags" has the structure of eztags 1.x, without languages. Update it first with the files of the Exponential extension eztags: '
            . 'extension/eztags/update/database/mysql/2.0/eztags-dbupdate-1.4-to-2.0.sql, '
            . 'then extension/eztags/update/common/scripts/2.0/initializetagtranslations.php. After that, run this migration again.',
        );

        foreach ($this->schemaBuilder->buildSchema()->getTables() as $table) {
            $tableName = $table->getObjectName()->toString();

            // Exponential uses the same tables, so each one that exists stays as it is
            if (!in_array($tableName, self::TABLES, true) || TableCheck::exists($this->connection, $tableName)) {
                continue;
            }

            foreach ($this->platform->getCreateTableSQL($table) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    /**
     * The tables may be older than this migration and hold data, so they stay.
     */
    public function down(Schema $schema): void {}
}
