<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use Doctrine\DBAL\DriverManager;
use eZ\Publish\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\ExceptionConversion;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

use function call_user_func_array;
use function class_exists;
use function dirname;
use function interface_exists;

final class ExtraLanguagesGuardTest extends TestCase
{
    private const SERVICE = 'ezpublish.persistence.legacy.extra_languages_guard';

    public function testNoTagIsSaved(): void
    {
        $inner = $this->createMock(Gateway::class);
        $gateway = new ExceptionConversion($inner, $this->createGuard('enabled'));

        foreach (self::getCalls() as $method => $arguments) {
            $inner->expects(self::never())->method($method);

            try {
                self::call($gateway, $method, $arguments);
            } catch (RuntimeException $e) {
                self::assertSame(ExtraLanguagesGuard::MESSAGE, $e->getMessage(), $method);

                continue;
            }

            self::fail($method . '() saves');
        }
    }

    public function testReadingGoesOn(): void
    {
        $inner = $this->createMock(Gateway::class);
        $inner->method('getBasicTagData')->with(1)->willReturn(['id' => 1]);

        self::assertSame(['id' => 1], (new ExceptionConversion($inner, $this->createGuard('enabled')))->getBasicTagData(1));
    }

    public function testWithoutExtraLanguages(): void
    {
        $this->assertSaves($this->createGuard(null));
    }

    public function testCoreWithoutGuard(): void
    {
        $this->assertSaves(null);
    }

    /**
     * The service is optional, so a wrong name would never be noticed.
     */
    public function testService(): void
    {
        $this->createGuard(null);

        $services = Yaml::parseFile(__DIR__ . '/../../../../../../bundle/Resources/config/storage/doctrine.yaml')['services'];
        self::assertSame(
            '@?' . self::SERVICE,
            $services['eztags.api.storage_engine.legacy.handler.tags.gateway.exception_conversion']['arguments'][1]
        );

        $core = dirname((string) (new ReflectionClass(ExtraLanguagesGuard::class))->getFileName(), 4);
        $services = Yaml::parseFile($core . '/settings/storage_engines/legacy.yml', Yaml::PARSE_CUSTOM_TAGS)['services'];
        self::assertSame(ExtraLanguagesGuard::class, $services[self::SERVICE]['class']);
    }

    private function assertSaves(?ExtraLanguagesGuard $guard): void
    {
        $inner = $this->createMock(Gateway::class);
        $gateway = new ExceptionConversion($inner, $guard);

        foreach (self::getCalls() as $method => $arguments) {
            $inner->expects(self::once())->method($method)->with(...$arguments);
            self::call($gateway, $method, $arguments);
        }
    }

    /**
     * @param array<int, mixed> $arguments
     */
    private static function call(Gateway $gateway, string $method, array $arguments): void
    {
        $callback = [$gateway, $method];
        self::assertIsCallable($callback);
        call_user_func_array($callback, $arguments);
    }

    /**
     * @return array<string, array<int, mixed>> arguments by method
     */
    private static function getCalls(): array
    {
        return [
            'moveSynonym' => [1, ['id' => 2]],
            'create' => [new CreateStruct(), ['id' => 2]],
            'update' => [new UpdateStruct(), 1],
            'createSynonym' => [new SynonymCreateStruct(), ['id' => 2]],
            'convertToSynonym' => [1, ['id' => 2]],
            'transferTagAttributeLinks' => [1, 2],
            'moveSubtree' => [['id' => 1], ['id' => 2]],
            'deleteTag' => [1],
        ];
    }

    /**
     * The guard of the core, on a database in which Exponential has noted this state. Up to kernel 1.3.50 it reads the
     * database itself.
     */
    private function createGuard(?string $state): ExtraLanguagesGuard
    {
        if (!class_exists(ExtraLanguagesGuard::class)) {
            self::markTestSkipped('The installed core has no guard for more than 62 languages.');
        }

        /** @var class-string $siteData */
        $siteData = 'eZ\Publish\Core\Persistence\Legacy\SharedDatabase\SiteData';
        if (interface_exists($siteData)) {
            $source = $this->createMock($siteData);
            $source->method('getValue')->with('exp-extra-languages')->willReturn($state);
        } else {
            $source = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
            $source->executeStatement('CREATE TABLE ezsite_data (name VARCHAR(60) NOT NULL, value TEXT NOT NULL)');
            if ($state !== null) {
                $source->insert('ezsite_data', ['name' => 'exp-extra-languages', 'value' => $state]);
            }
        }

        return (new ReflectionClass(ExtraLanguagesGuard::class))->newInstance($source);
    }
}
