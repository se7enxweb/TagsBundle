<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\API\Repository\SetupFactory;

use Doctrine\DBAL\Connection;
use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\PoliciesConfigBuilder;
use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Contracts\Core\Test\Persistence\Fixture;
use Ibexa\Contracts\Core\Test\Persistence\Fixture\FixtureImporter;
use Ibexa\Contracts\Core\Test\Persistence\Fixture\PhpArrayFileFixture;
use Ibexa\Contracts\Core\Test\Repository\SetupFactory\Legacy as BaseLegacy;
use Ibexa\Core\Base\Container\Compiler\Search\FieldRegistryPass;
use Ibexa\Core\Base\Container\Compiler\Storage\Legacy\MongoDbServicesPass;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
use Netgen\TagsBundle\API\Repository\TagsService as APITagsService;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\DoctrineDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\ExceptionConversion;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Handler;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Mapper;
use Netgen\TagsBundle\Core\Repository\TagsMapper;
use Netgen\TagsBundle\Core\Repository\TagsService;
use Netgen\TagsBundle\DependencyInjection\Compiler\DefaultStorageEnginePass;
use Netgen\TagsBundle\DependencyInjection\Security\PolicyProvider\TagsPolicyProvider;
use ReflectionClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

use function array_filter;
use function class_exists;
use function file_get_contents;
use function preg_split;
use function trim;

/**
 * A Test Factory is used to setup the infrastructure for a tests, based on a
 * specific repository implementation to test.
 */
class Legacy extends BaseLegacy
{
    protected const array EXTRA_LANGUAGES_STATE = ['name' => 'exp-extra-languages', 'value' => 'enabled'];

    /**
     * Initial data for eztags field type.
     */
    private static Fixture $tagsInitialData;

    private static bool $savesContentInExtraLanguages = false;

    private Connection $connection;

    /**
     * Returns a configured tags service for testing.
     */
    public function getTagsService(bool $initializeFromScratch = true): APITagsService
    {
        $repository = $this->getRepository($initializeFromScratch);

        /** @var \Ibexa\Contracts\Core\Persistence\Content\Language\Handler $languageHandler */
        $languageHandler = $this->getServiceContainer()->get('netgen_tags.ibexa.spi.persistence.legacy.language.handler');

        /** @var \Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator $languageMaskGenerator */
        $languageMaskGenerator = $this->getServiceContainer()->get('netgen_tags.ibexa.persistence.legacy.language.mask_generator');

        $tagsHandler = new Handler(
            new ExceptionConversion(
                $this->createTagsGateway($languageHandler, $languageMaskGenerator),
            ),
            new Mapper(
                $languageHandler,
                $languageMaskGenerator,
            ),
        );

        return new TagsService(
            $repository,
            $tagsHandler,
            new TagsMapper($languageHandler),
        );
    }

    /**
     * Switches languages without a bit on, as Exponential does. Nothing may have asked for languages before.
     *
     * @param array<string, int> $languages ids by code
     */
    public function enableExtraLanguages(array $languages): void
    {
        foreach ($languages as $languageCode => $id) {
            $this->getDatabaseConnection()->insert('exp_language', ['id' => $id, 'locale' => $languageCode, 'name' => $languageCode]);
        }

        $this->getDatabaseConnection()->insert('ibexa_site_data', self::EXTRA_LANGUAGES_STATE);
    }

    /**
     * Whether this core can save content in languages without a bit, though it still refuses to outside of tests.
     */
    public static function canSaveContentInExtraLanguages(): bool
    {
        if (!class_exists(ExtraLanguagesGuard::class)) {
            return false;
        }

        foreach ((new ReflectionClass(ExtraLanguagesGuard::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->getName() === 'isSavingSupported') {
                return true;
            }
        }

        return false;
    }

    /**
     * Has to be called before the first use of the container.
     */
    public static function saveContentInExtraLanguages(): void
    {
        self::$savesContentInExtraLanguages = true;
    }

    public function disableExtraLanguages(): void
    {
        $this->getDatabaseConnection()->executeStatement('DELETE FROM exp_language');
        $this->getDatabaseConnection()->delete('ibexa_site_data', self::EXTRA_LANGUAGES_STATE);
    }

    public function insertData(): void
    {
        parent::insertData();

        $connection = $this->getDatabaseConnection();

        $fixtureImporter = new FixtureImporter($connection);
        $fixtureImporter->import($this->getInitialTagsDataFixture());

        $this->execPostInsertStatements();
    }

    protected function createTagsGateway(LanguageHandler $languageHandler, MaskGenerator $languageMaskGenerator): Gateway
    {
        /** @var \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages $extraLanguages */
        $extraLanguages = $this->getServiceContainer()->get('netgen_tags.test.extra_languages');

        return new DoctrineDatabase($this->getDatabaseConnection(), $languageHandler, $languageMaskGenerator, $extraLanguages);
    }

    protected function externalBuildContainer(ContainerBuilder $containerBuilder): void
    {
        $loader = new YamlFileLoader(
            $containerBuilder,
            new FileLocator(__DIR__ . '/../../../../'),
        );

        // Netgen Tags config
        $loader->load('bundle/Resources/config/papi.yaml');
        $loader->load('bundle/Resources/config/limitations.yaml');
        $loader->load('bundle/Resources/config/fieldtypes.yaml');
        $loader->load('bundle/Resources/config/persistence.yaml');
        $loader->load('bundle/Resources/config/storage/doctrine.yaml');
        $loader->load('bundle/Resources/config/storage/cache_disabled.yaml');
        $loader->load('bundle/Resources/config/search/legacy.yaml');
        if (class_exists(MongoDbServicesPass::class)) {
            $loader->load('bundle/Resources/config/storage/mongodb.yaml');
        }

        $loader->load('tests/settings/settings.yaml');
        $loader->load('tests/settings/integration/legacy.yaml');

        if (self::$savesContentInExtraLanguages) {
            $containerBuilder->getDefinition(ExtraLanguagesGuard::class)->setArgument('$isSavingSupported', true);
        }

        $containerBuilder->addCompilerPass(new FieldRegistryPass());
        $containerBuilder->addCompilerPass(new DefaultStorageEnginePass());

        $policiesBuilder = new PoliciesConfigBuilder($containerBuilder);
        $tagsPolicyProvider = new TagsPolicyProvider();
        $tagsPolicyProvider->addPolicies($policiesBuilder);
    }

    protected function execPostInsertStatements(): void
    {
        if (self::$db !== 'pgsql') {
            return;
        }

        $setValPath = __DIR__ . '/../../../_fixtures/schema/setval.postgresql.sql';

        $queries = preg_split('(;\s*$)m', (string) file_get_contents($setValPath));

        if (!is_array($queries)) {
            return;
        }

        foreach (array_filter($queries, static fn (string $query): bool => trim($query) !== '') as $query) {
            $this->getDatabaseConnection()->executeStatement($query);
        }
    }

    protected function getInitialTagsDataFixture(): Fixture
    {
        self::$tagsInitialData ??= new PhpArrayFileFixture(
            __DIR__ . '/../../../_fixtures/tags_tree.php',
        );

        return self::$tagsInitialData;
    }

    protected function initializeSchema(): void
    {
        parent::initializeSchema();

        $statements = $this->getTagsSchemaStatements();

        foreach ($statements as $statement) {
            $this->getDatabaseConnection()->executeStatement($statement);
        }
    }

    /**
     * Returns the database schema as an array of SQL statements.
     */
    private function getTagsSchemaStatements(): array
    {
        $tagsSchemaPath = __DIR__ . '/../../../_fixtures/schema/schema.' . self::$db . '.sql';

        $queries = preg_split('(;\s*$)m', (string) file_get_contents($tagsSchemaPath));

        if (!is_array($queries)) {
            return [];
        }

        return array_filter($queries, static fn (string $query): bool => trim($query) !== '');
    }

    private function getDatabaseConnection(): Connection
    {
        if (!isset($this->connection)) {
            /** @var \Doctrine\DBAL\Connection $connection */
            $connection = $this->getServiceContainer()->get('ibexa.persistence.connection');
            $this->connection = $connection;
        }

        return $this->connection;
    }
}
