<?php

namespace Netgen\TagsBundle\Tests\API\Repository\SetupFactory;

use Doctrine\DBAL\Connection;
use eZ\Publish\API\Repository\Tests\SetupFactory\Legacy as BaseLegacy;
use eZ\Publish\Core\Base\ServiceContainer;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\DoctrineDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\ExceptionConversion;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Handler;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Mapper;
use Netgen\TagsBundle\Core\Repository\TagsService;

/**
 * A Test Factory is used to setup the infrastructure for a tests, based on a
 * specific repository implementation to test.
 */
class Legacy extends BaseLegacy
{
    private const EXTRA_LANGUAGES_STATE = ['name' => 'exp-extra-languages', 'value' => 'enabled'];

    /**
     * Initial data for eztags field type.
     *
     * @var array
     */
    protected static $tagsInitialData;

    /**
     * Returns the service container used for initialization of the repository.
     *
     * @return \eZ\Publish\Core\Base\ServiceContainer
     */
    public function getServiceContainer()
    {
        /** @var \Symfony\Component\DependencyInjection\Loader\YamlFileLoader $loader */
        $loader = null;

        if (!isset(self::$serviceContainer)) {
            $config = include __DIR__ . '/../../../../vendor/se7enxweb/ezpublish-kernel/config.php';
            $installDir = $config['install_dir'];

            /** @var \Symfony\Component\DependencyInjection\ContainerBuilder $containerBuilder */
            $containerBuilder = include $config['container_builder_path'];

            $loader->load('search_engines/legacy.yml');
            $loader->load('tests/integration_legacy.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/papi.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/limitations.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/fieldtypes.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/persistence.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/storage/doctrine.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/storage/cache_disabled.yml');
            $loader->load(__DIR__ . '/../../../../bundle/Resources/config/search/legacy.yml');

            $loader->load(__DIR__ . '/../../../../tests/settings/settings.yml');
            $loader->load(__DIR__ . '/../../../../tests/settings/integration/legacy.yml');

            $containerBuilder->setParameter(
                'legacy_dsn',
                self::$dsn
            );

            self::$serviceContainer = new ServiceContainer(
                $containerBuilder,
                $installDir,
                $config['cache_dir'],
                true,
                true
            );
        }

        return self::$serviceContainer;
    }

    /**
     * Returns a configured tags service for testing.
     *
     * @param bool $initializeFromScratch if the back end should be initialized
     *                                    from scratch or re-used
     *
     * @return \Netgen\TagsBundle\API\Repository\TagsService
     */
    public function getTagsService($initializeFromScratch = true)
    {
        $repository = $this->getRepository($initializeFromScratch);

        $languageHandler = $this->getServiceContainer()->get('ezpublish.spi.persistence.legacy.language.handler');
        $languageMaskGenerator = $this->getServiceContainer()->get('ezpublish.persistence.legacy.language.mask_generator');

        /** @var \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages $extraLanguages */
        $extraLanguages = $this->getServiceContainer()->get('eztags.test.extra_languages');

        $tagsHandler = new Handler(
            new ExceptionConversion(
                new DoctrineDatabase(
                    $this->getDatabaseHandler(),
                    $languageHandler,
                    $languageMaskGenerator,
                    $extraLanguages
                )
            ),
            new Mapper(
                $languageHandler,
                $languageMaskGenerator
            )
        );

        return new TagsService(
            $repository,
            $tagsHandler,
            $languageHandler
        );
    }

    /**
     * Switches languages without a bit on, as Exponential does. Nothing may have asked for languages before.
     *
     * @param array<string, int> $languages ids by code
     */
    public function enableExtraLanguages(array $languages): void
    {
        $connection = $this->getDatabaseConnection();
        // Up to kernel 7.5.45 only Exponential makes this table
        if ($connection->getSchemaManager()->tablesExist(['exp_language'])) {
            foreach ($languages as $languageCode => $id) {
                $connection->insert('exp_language', ['id' => $id, 'locale' => $languageCode, 'name' => $languageCode]);
            }
        }

        $connection->insert('ezsite_data', self::EXTRA_LANGUAGES_STATE);
    }

    public function disableExtraLanguages(): void
    {
        $connection = $this->getDatabaseConnection();
        if ($connection->getSchemaManager()->tablesExist(['exp_language'])) {
            $connection->executeStatement('DELETE FROM exp_language');
        }

        $connection->delete('ezsite_data', self::EXTRA_LANGUAGES_STATE);
    }

    public function getDatabaseConnection(): Connection
    {
        /* @var \Doctrine\DBAL\Connection $connection */
        return $this->getServiceContainer()->get('ezpublish.persistence.connection');
    }

    /**
     * Returns statements to be executed after data insert.
     *
     * @return string[]
     */
    protected function getPostInsertStatements()
    {
        $statements = parent::getPostInsertStatements();

        if (self::$db === 'pgsql') {
            $setvalPath = __DIR__ . '/../../../_fixtures/schema/setval.pgsql.sql';

            return array_merge($statements, array_filter(preg_split('(;\\s*$)m', file_get_contents($setvalPath))));
        }

        return $statements;
    }

    /**
     * Returns the initial database data.
     *
     * @return array
     */
    protected function getInitialData()
    {
        parent::getInitialData();

        if (!isset(self::$tagsInitialData)) {
            self::$tagsInitialData = include __DIR__ . '/../../../_fixtures/tags_tree.php';
            self::$initialData = array_merge(self::$initialData, self::$tagsInitialData);
        }

        return self::$initialData;
    }

    /**
     * Returns the database schema as an array of SQL statements.
     *
     * @return string[]
     */
    protected function getTagsSchemaStatements()
    {
        $tagsSchemaPath = __DIR__ . '/../../../_fixtures/schema/schema.' . self::$db . '.sql';

        return array_filter(preg_split('(;\\s*$)m', file_get_contents($tagsSchemaPath)));
    }

    /**
     * Initializes the database schema.
     */
    protected function initializeSchema()
    {
        parent::initializeSchema();

        $statements = $this->getTagsSchemaStatements();
        $this->applyStatements($statements);
    }
}
