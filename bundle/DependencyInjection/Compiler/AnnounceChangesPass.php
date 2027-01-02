<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\DependencyInjection\Compiler;

use Netgen\TagsBundle\API\Repository\Events\Tags\AddSynonymEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\ConvertToSynonymEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\CopySubtreeEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\CreateTagEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\DeleteTagEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\MergeTagsEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\MoveSubtreeEvent;
use Netgen\TagsBundle\API\Repository\Events\Tags\UpdateTagEvent;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tells an Exponential that shares the database about changes of tags too, with the listener of the core that does so
 * for content. The listener is only there with "ibexa.shared_database.announce_changes", and not in older cores.
 */
final class AnnounceChangesPass implements CompilerPassInterface
{
    /** As a text, because older cores do not have the class. */
    private const string LISTENER = 'Ibexa\Bundle\Core\EventListener\ChangeNoticeSubscriber';

    private const array CHANGES = [
        AddSynonymEvent::class,
        ConvertToSynonymEvent::class,
        CopySubtreeEvent::class,
        CreateTagEvent::class,
        DeleteTagEvent::class,
        MergeTagsEvent::class,
        MoveSubtreeEvent::class,
        UpdateTagEvent::class,
    ];

    /** As the listener itself: before other listeners, one of which may fail. */
    private const int FIRST = 1000;

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::LISTENER)) {
            return;
        }

        $listener = $container->getDefinition(self::LISTENER);
        foreach (self::CHANGES as $event) {
            $listener->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onChange', 'priority' => self::FIRST]);
        }
    }
}
