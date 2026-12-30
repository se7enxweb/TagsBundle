<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb\Shared;

use Netgen\TagsBundle\Tests\MongoDb\SetupFactory as BaseSetupFactory;

/**
 * The repository on the database of an installed Exponential, which is used as it is.
 */
final class SetupFactory extends BaseSetupFactory
{
    public function insertData(): void {}

    protected function initializeSchema(): void
    {
        self::$schemaInitialized = true;
    }
}
