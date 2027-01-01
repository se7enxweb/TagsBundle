<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;

/**
 * Notes every statement with its parameters.
 */
final class RecordingConnection extends Connection
{
    /** @var array<int, array{string, array<int|string, mixed>}> */
    public array $statements = [];

    public function prepare($sql)
    {
        $this->statements[] = [$sql, []];

        return parent::prepare($sql);
    }

    public function executeQuery($sql, array $params = [], $types = [], ?QueryCacheProfile $qcp = null)
    {
        $this->statements[] = [$sql, $params];

        return parent::executeQuery($sql, $params, $types, $qcp);
    }

    public function executeStatement($sql, array $params = [], array $types = [])
    {
        $this->statements[] = [$sql, $params];

        return parent::executeStatement($sql, $params, $types);
    }
}
