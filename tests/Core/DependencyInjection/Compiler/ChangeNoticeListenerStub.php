<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\DependencyInjection\Compiler;

final class ChangeNoticeListenerStub
{
    public int $changes = 0;

    public function onChange(): void
    {
        ++$this->changes;
    }
}
