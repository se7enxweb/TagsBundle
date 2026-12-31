<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExponentialNames;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\IdGenerator;
use Ibexa\Tests\Core\Repository\MongoDbImporter;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\MongoDb;
use Netgen\TagsBundle\Tests\API\Repository\SetupFactory\Legacy;
use RuntimeException;

use function sprintf;

/**
 * Runs the tests of the repository with tags on MongoDB. DATABASE_URL has to be a mongodb:// address.
 */
class SetupFactory extends Legacy
{
    public function insertData(): void
    {
        $this->cleanupVarDir($this->getInitialVarDir());

        $importer = $this->createImporter();
        // Every table is emptied, also those the test data does not name
        $importer->clear();
        $importer->import($this->getInitialDataFixture());
        $importer->import($this->getInitialTagsDataFixture());
    }

    public function enableExtraLanguages(array $languages): void
    {
        foreach ($languages as $languageCode => $id) {
            $this->getService(Storage::class)->insert('exp_language', ['id' => $id, 'locale' => $languageCode, 'name' => $languageCode]);
        }

        // By its own name: Exponential writes the state there
        $this->getService(Connection::class)->insertMany('ezsite_data', [self::EXTRA_LANGUAGES_STATE]);
    }

    public function disableExtraLanguages(): void
    {
        $this->getService(Storage::class)->delete('exp_language', ['id' => ['not' => 0]]);
        $this->getService(Connection::class)->delete('ezsite_data', self::EXTRA_LANGUAGES_STATE);
    }

    protected function initializeSchema(): void
    {
        if (self::$schemaInitialized) {
            return;
        }

        $this->getService(Connection::class)->runOutsideTransaction(['dropDatabase' => 1]);
        $this->createImporter()->importSchema();
        self::$schemaInitialized = true;
    }

    /**
     * The one from the container, to know that the address of the database chooses it.
     */
    protected function createTagsGateway(LanguageHandler $languageHandler, MaskGenerator $languageMaskGenerator): Gateway
    {
        return $this->getService(MongoDb::class, 'netgen_tags.api.storage_engine.legacy.handler.tags.gateway.inner');
    }

    private function createImporter(): MongoDbImporter
    {
        return new MongoDbImporter(
            $this->getService(Connection::class),
            $this->getService(CollectionDefinitions::class),
            $this->getService(Storage::class),
            $this->getService(IdGenerator::class),
            $this->getService(ExponentialNames::class, 'ibexa.mongodb.names'),
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param string|null $id the class when not given
     *
     * @return T
     */
    private function getService(string $class, ?string $id = null): object
    {
        $service = $this->getServiceContainer()->get($id ?? $class);
        if (!$service instanceof $class) {
            throw new RuntimeException(sprintf('The service "%s" is no %s', $id ?? $class, $class));
        }

        return $service;
    }
}
