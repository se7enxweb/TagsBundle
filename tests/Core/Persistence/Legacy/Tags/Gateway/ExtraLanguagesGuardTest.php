<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use eZ\Publish\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\ExceptionConversion;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExtraLanguagesGuardTest extends TestCase
{
    public function testNoTagIsSaved(): void
    {
        if (!class_exists(ExtraLanguagesGuard::class)) {
            self::markTestSkipped('The installed core has no guard for more than 62 languages.');
        }

        $guard = $this->createMock(ExtraLanguagesGuard::class);
        $guard->method('refuseSaving')->willThrowException(new RuntimeException('refused'));
        $inner = $this->createMock(Gateway::class);
        $gateway = new ExceptionConversion($inner, $guard);

        $calls = [
            'moveSynonym' => [1, ['id' => 2]],
            'create' => [new CreateStruct(), ['id' => 2]],
            'update' => [new UpdateStruct(), 1],
            'createSynonym' => [new SynonymCreateStruct(), ['id' => 2]],
            'convertToSynonym' => [1, ['id' => 2]],
            'transferTagAttributeLinks' => [1, 2],
            'moveSubtree' => [['id' => 1], ['id' => 2]],
            'deleteTag' => [1],
        ];
        foreach ($calls as $method => $arguments) {
            $inner->expects(self::never())->method($method);
            try {
                $gateway->{$method}(...$arguments);
                self::fail($method . '() saves');
            } catch (RuntimeException $e) {
                self::assertSame('refused', $e->getMessage(), $method);
            }
        }
    }

    public function testCoreWithoutGuard(): void
    {
        $inner = $this->createMock(Gateway::class);
        $inner->expects(self::once())->method('deleteTag')->with(1);

        (new ExceptionConversion($inner))->deleteTag(1);
    }
}
