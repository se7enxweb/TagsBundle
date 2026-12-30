<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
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
            'moveSynonym' => static fn () => $gateway->moveSynonym(1, ['id' => 2]),
            'create' => static fn () => $gateway->create(new CreateStruct(), ['id' => 2]),
            'update' => static fn () => $gateway->update(new UpdateStruct(), 1),
            'createSynonym' => static fn () => $gateway->createSynonym(new SynonymCreateStruct(), ['id' => 2]),
            'convertToSynonym' => static fn () => $gateway->convertToSynonym(1, ['id' => 2]),
            'transferTagAttributeLinks' => static fn () => $gateway->transferTagAttributeLinks(1, 2),
            'moveSubtree' => static fn () => $gateway->moveSubtree(['id' => 1], ['id' => 2]),
            'deleteTag' => static fn () => $gateway->deleteTag(1),
        ];
        foreach ($calls as $method => $call) {
            $inner->expects(self::never())->method($method);
            try {
                $call();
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
