<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Asks the database whether it has a table. The schema manager of Doctrine would not see a table that the schema filter
 * of the project hides.
 */
final class TableCheck
{
    public static function exists(Connection $connection, string $table): bool
    {
        // After a failed statement PostgreSQL gives up the open transaction, which may be one of the caller
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return $connection->fetchOne('SELECT to_regclass(?)', [$table]) !== null;
        }

        try {
            $connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE 1 = 0');
        } catch (TableNotFoundException) {
            return false;
        }

        return true;
    }
}
