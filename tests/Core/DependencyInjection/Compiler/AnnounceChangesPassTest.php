<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\DependencyInjection\Compiler;

use Netgen\TagsBundle\API\Repository\Events\Tags\UpdateTagEvent;
use Netgen\TagsBundle\DependencyInjection\Compiler\AnnounceChangesPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function basename;
use function glob;
use function sort;
use function str_starts_with;

final class AnnounceChangesPassTest extends TestCase
{
    /** As a text, because the published core does not have the class yet. */
    private const string LISTENER = 'Ibexa\Bundle\Core\EventListener\ChangeNoticeSubscriber';

    /**
     * @covers \Netgen\TagsBundle\DependencyInjection\Compiler\AnnounceChangesPass::process
     */
    public function testEveryChangeOfTagsIsAnnounced(): void
    {
        $container = $this->getContainer();
        // Stands in for the listener of the core
        $container->setDefinition(
            self::LISTENER,
            new Definition(ChangeNoticeListenerStub::class)->setPublic(true),
        );
        $container->compile();

        $files = glob(__DIR__ . '/../../../../bundle/API/Repository/Events/Tags/*Event.php');
        self::assertIsArray($files);
        $events = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (!str_starts_with($name, 'Before')) {
                $events[] = 'Netgen\TagsBundle\API\Repository\Events\Tags\\' . $name;
            }
        }
        sort($events);

        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcher::class, $dispatcher);
        $heard = [];
        foreach ($dispatcher->getListeners() as $event => $listeners) {
            self::assertCount(1, $listeners, $event);
            self::assertSame(1000, $dispatcher->getListenerPriority($event, $listeners[0]), $event);
            $heard[] = $event;
        }
        sort($heard);
        self::assertCount(8, $events);
        self::assertSame($events, $heard);

        $dispatcher->dispatch(new stdClass(), UpdateTagEvent::class);
        $listener = $container->get(self::LISTENER);
        self::assertInstanceOf(ChangeNoticeListenerStub::class, $listener);
        self::assertSame(1, $listener->changes);
    }

    /**
     * @covers \Netgen\TagsBundle\DependencyInjection\Compiler\AnnounceChangesPass::process
     */
    public function testNothingIsAnnouncedWithoutTheSetting(): void
    {
        $container = $this->getContainer();
        $container->compile();

        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcher::class, $dispatcher);
        self::assertSame([], $dispatcher->getListeners());
    }

    private function getContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->addCompilerPass(new AnnounceChangesPass());
        $container->addCompilerPass(new RegisterListenersPass());

        return $container;
    }
}
