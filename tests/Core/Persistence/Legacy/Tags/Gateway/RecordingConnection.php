<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;

/**
 * Notes every statement with its parameters.
 */
final class RecordingConnection extends Connection
{
    /** @var array<int, array{string, array<int|string, mixed>}> */
    public array $statements = [];

    public function executeQuery(string $sql, array $params = [], array $types = [], ?QueryCacheProfile $qcp = null): Result
    {
        $this->statements[] = [$sql, $params];

        return parent::executeQuery($sql, $params, $types, $qcp);
    }

    public function executeStatement(string $sql, array $params = [], array $types = []): int|string
    {
        $this->statements[] = [$sql, $params];

        return parent::executeStatement($sql, $params, $types);
    }
}
