<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\MongoDb\Shared;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Netgen\TagsBundle\API\Repository\TagsService;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\API\Repository\Values\Tags\TagList;
use Netgen\TagsBundle\Core\FieldType\Tags\Value;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

use function array_fill;
use function array_map;
use function array_unique;
use function bin2hex;
use function count;
use function explode;
use function getenv;
use function implode;
use function iterator_to_array;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sort;
use function sprintf;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Exponential with eztags and the Exponential Platform with this bundle, on one MongoDB database: each reads the tags
 * the other writes.
 *
 * EXPONENTIAL_DIR is an installed Exponential on MongoDB, and DATABASE_URL the address of its database. The tests add to
 * that database, so it has to be one that is thrown away afterwards.
 */
final class TagsTest extends TestCase
{
    private const string TYPE = 'shared_tagged';

    private static bool $isPrepared = false;

    private Repository $repository;

    private TagsService $tagsService;

    public static function setUpBeforeClass(): void
    {
        if ((string) getenv('EXPONENTIAL_DIR') === '' || !str_starts_with((string) getenv('DATABASE_URL'), 'mongodb')) {
            self::markTestSkipped('Set EXPONENTIAL_DIR to an Exponential on MongoDB, and DATABASE_URL to its database.');
        }
        if (self::$isPrepared) {
            return;
        }

        $configuration = self::runInExponential('configuration');
        self::assertSame(['engine' => 'mongo', 'has_eztags' => true], $configuration);
        // The container of the tests is set up with eng-US and eng-GB, and a search stops at a language that does not exist
        foreach (['eng-US', 'eng-GB', 'ger-DE'] as $locale) {
            self::runStep('Language', ['mode' => 'ensure', 'locale' => $locale]);
        }
        self::runStep('ContentClass', [
            'mode' => 'ensure',
            'language' => 'eng-US',
            'identifier' => self::TYPE,
            'name' => 'Tagged',
            'attributes' => [
                ['identifier' => 'title', 'type' => 'ezstring', 'name' => 'Title'],
                ['identifier' => 'tags', 'type' => 'eztags', 'name' => 'Tags'],
            ],
        ]);
        self::$isPrepared = true;
    }

    protected function setUp(): void
    {
        $setupFactory = new SetupFactory();
        $this->repository = $setupFactory->getRepository(false);
        $this->tagsService = $setupFactory->getTagsService(false);
    }

    public function testPlatformReadsTagsOfExponential(): void
    {
        $remoteId = self::createRemoteId();
        $parentId = $this->createInExponential('Sport', [
            'remote_id' => $remoteId,
            'keywords' => ['ger-DE' => 'Leibesübung'],
            'always_available' => true,
            'synonyms' => ['Athletics'],
        ]);
        $childId = $this->createInExponential('Skiing', ['parent' => $parentId]);

        $parent = $this->tagsService->loadTagByRemoteId($remoteId, ['eng-US', 'ger-DE']);
        self::assertSame($parentId, $parent->id);
        self::assertSame(['eng-US' => 'Sport', 'ger-DE' => 'Leibesübung'], $parent->getKeywords(['eng-US', 'ger-DE']));
        self::assertSame(['eng-US', true, 0, 1], [$parent->mainLanguageCode, $parent->alwaysAvailable, $parent->parentTagId, $parent->depth]);
        self::assertSame('/' . $parentId . '/', $parent->pathString);

        $child = $this->tagsService->loadTag($childId);
        self::assertSame([$parentId, 2, false], [$child->parentTagId, $child->depth, $child->alwaysAvailable]);
        self::assertSame('/' . $parentId . '/' . $childId . '/', $child->pathString);

        self::assertSame([$childId], self::getIds($this->tagsService->loadTagChildren($parent)));
        $synonyms = $this->tagsService->loadTagSynonyms($parent);
        self::assertSame(['Athletics'], array_map(static fn (Tag $tag): string => $tag->keyword, iterator_to_array($synonyms, false)));
        self::assertContains($parentId, self::getIds($this->tagsService->loadTagsByKeyword('Leibesübung', 'ger-DE')));
    }

    public function testExponentialReadsTagsOfThePlatform(): void
    {
        $remoteId = self::createRemoteId();
        $struct = $this->tagsService->newTagCreateStruct(0, 'eng-US');
        $struct->setKeyword('Music');
        $struct->setKeyword('Müsik', 'ger-DE');
        $struct->remoteId = $remoteId;
        $parent = $this->tagsService->createTag($struct);
        $child = $this->createOnPlatform('Jazz', $parent->id, false);
        $synonymStruct = $this->tagsService->newSynonymCreateStruct($parent->id, 'eng-US');
        $synonymStruct->setKeyword('Tunes');
        $synonym = $this->tagsService->addSynonym($synonymStruct);

        self::assertSame([
            'keyword' => 'Music',
            'keywords' => ['eng-US' => 'Music', 'ger-DE' => 'Müsik'],
            'main_language' => 'eng-US',
            'always_available' => true,
            'parent' => 0,
            'main_tag' => 0,
            'depth' => 1,
            'path' => '/' . $parent->id . '/',
            'remote_id' => $remoteId,
            'children' => [$child->id],
            'synonyms' => [$synonym->id],
            'objects' => [],
            'object_count' => 0,
        ], self::readTag($parent->id));

        $read = self::readTag($child->id);
        self::assertSame([$parent->id, 2, false], [$read['parent'], $read['depth'], $read['always_available']]);
        self::assertSame('/' . $parent->id . '/' . $child->id . '/', $read['path']);
        self::assertSame([$parent->id, 'Tunes'], [self::readTag($synonym->id)['main_tag'], self::readTag($synonym->id)['keyword']]);
    }

    public function testNewIdsNeverMeet(): void
    {
        $ids = [];
        for ($i = 0; $i < 3; ++$i) {
            $ids[] = $this->createInExponential(self::createKeyword('Exponential ' . $i));
            $ids[] = $this->createOnPlatform('Platform ' . $i)->id;
        }

        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids);
        self::assertCount(6, array_unique($ids));
    }

    public function testPlatformReadsContentTaggedInExponential(): void
    {
        $keyword = self::createKeyword('First');
        $first = $this->createInExponential($keyword);
        $second = $this->createOnPlatform('Second')->id;
        // A tag with the ID 0 is a new one
        $contentId = $this->publishInExponential([[$second, 'Second', 0], [$first, $keyword, 0], [0, 'Third of ' . $first, 0]]);

        $value = $this->loadTags($contentId);
        self::assertSame(['Second', $keyword, 'Third of ' . $first], array_map(static fn (Tag $tag): string => $tag->keyword, $value->tags));
        self::assertSame([$second, $first], [$value->tags[0]->id, $value->tags[1]->id]);
        foreach ($value->tags as $tag) {
            self::assertSame(1, $this->tagsService->getRelatedContentCount($tag));
            self::assertSame([$contentId], self::getIds($this->tagsService->getRelatedContent($tag)));
        }
    }

    public function testExponentialReadsContentTaggedOnThePlatform(): void
    {
        $keyword = self::createKeyword('First');
        $first = $this->tagsService->loadTag($this->createInExponential($keyword));
        $second = $this->createOnPlatform('Second');
        $content = $this->publishOnPlatform([$second, $first]);

        self::assertSame(['ids' => [$second->id, $first->id], 'keywords' => ['Second', $keyword]], self::runInExponential('field', [$content->id, 'tags']));
        foreach ([$first, $second] as $tag) {
            $read = self::readTag($tag->id);
            self::assertSame([[$content->id], 1], [$read['objects'], $read['object_count']]);
        }

        // Another version without one of the tags
        $contentService = $this->repository->getContentService();
        $struct = $contentService->newContentUpdateStruct();
        $struct->setField('tags', new Value([$first]), 'eng-US');
        $draft = $contentService->createContentDraft($content->contentInfo);
        $contentService->publishVersion($contentService->updateContent($draft->versionInfo, $struct)->versionInfo);

        self::assertSame([$first->id], self::runInExponential('field', [$content->id, 'tags'])['ids']);
        self::assertSame([[], 0], [self::readTag($second->id)['objects'], self::readTag($second->id)['object_count']]);
    }

    public function testPlatformSeesChangesOfExponential(): void
    {
        $from = $this->createOnPlatform('From')->id;
        $to = $this->createInExponential(self::createKeyword('To'));
        $moved = $this->createOnPlatform('Moved', $from)->id;
        $below = $this->createInExponential('Below', ['parent' => $moved]);
        $contentId = $this->publishInExponential([[$below, 'Below', $moved]]);

        self::runStep('Tag', ['mode' => 'move', 'tag' => $moved, 'parent' => $to]);
        self::runStep('Tag', ['mode' => 'update', 'tag' => $moved, 'language' => 'eng-US', 'keyword' => 'Renamed', 'keywords' => ['ger-DE' => 'Umbenannt']]);
        $tag = $this->tagsService->loadTag($moved, ['eng-US', 'ger-DE']);
        self::assertSame([$to, '/' . $to . '/' . $moved . '/'], [$tag->parentTagId, $tag->pathString]);
        self::assertSame(['eng-US' => 'Renamed', 'ger-DE' => 'Umbenannt'], $tag->getKeywords(['eng-US', 'ger-DE']));
        self::assertSame('/' . $to . '/' . $moved . '/' . $below . '/', $this->tagsService->loadTag($below)->pathString);

        self::runStep('Tag', ['mode' => 'merge', 'tag' => $below, 'into' => $to]);
        self::assertSame([$to], array_map(static fn (Tag $tag): int => $tag->id, $this->loadTags($contentId)->tags));
        $this->assertTagIsMissing($below);

        self::runStep('Tag', ['mode' => 'delete', 'tag' => $to]);
        $this->assertTagIsMissing($to);
        $this->assertTagIsMissing($moved);
        self::assertSame([], $this->loadTags($contentId)->tags);
    }

    public function testExponentialSeesChangesOfThePlatform(): void
    {
        $from = $this->createInExponential(self::createKeyword('From'));
        $to = $this->tagsService->loadTag($this->createInExponential(self::createKeyword('To')));
        $moved = $this->createInExponential('Moved', ['parent' => $from]);
        $below = $this->createInExponential('Below', ['parent' => $moved]);
        $contentId = $this->publishInExponential([[$below, 'Below', $moved]]);

        $this->tagsService->moveSubtree($this->tagsService->loadTag($moved), $to);
        $struct = $this->tagsService->newTagUpdateStruct();
        $struct->setKeyword('Renamed', 'eng-US');
        $struct->setKeyword('Umbenannt', 'ger-DE');
        $this->tagsService->updateTag($this->tagsService->loadTag($moved), $struct);
        $read = self::readTag($moved);
        self::assertSame([$to->id, '/' . $to->id . '/' . $moved . '/'], [$read['parent'], $read['path']]);
        self::assertSame(['eng-US' => 'Renamed', 'ger-DE' => 'Umbenannt'], $read['keywords']);
        self::assertSame('/' . $to->id . '/' . $moved . '/' . $below . '/', self::readTag($below)['path']);

        $this->tagsService->mergeTags($this->tagsService->loadTag($below), $to);
        self::assertNull(self::runInExponential('tag', [$below]));
        self::assertSame([$to->id], self::runInExponential('field', [$contentId, 'tags'])['ids']);

        $this->tagsService->deleteTag($to);
        self::assertNull(self::runInExponential('tag', [$to->id]));
        self::assertNull(self::runInExponential('tag', [$moved]));
        self::assertSame([], self::runInExponential('field', [$contentId, 'tags'])['ids']);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function createInExponential(string $keyword, array $values = []): int
    {
        return (int) self::runStep('Tag', $values + ['mode' => 'create', 'language' => 'eng-US', 'keyword' => $keyword])['tag_id'];
    }

    /**
     * Exponential accepts a keyword only once at the top.
     */
    private static function createKeyword(string $keyword): string
    {
        return $keyword . ' ' . bin2hex(random_bytes(4));
    }

    private function createOnPlatform(string $keyword, int $parentId = 0, bool $alwaysAvailable = true): Tag
    {
        $struct = $this->tagsService->newTagCreateStruct($parentId, 'eng-US');
        $struct->setKeyword($keyword);
        $struct->alwaysAvailable = $alwaysAvailable;

        return $this->tagsService->createTag($struct);
    }

    /**
     * @param list<array{int, string, int}> $tags the ID, the keyword and the ID of the parent of each
     */
    private function publishInExponential(array $tags): int
    {
        $parts = [];
        foreach ([0, 1, 2] as $column) {
            foreach ($tags as $tag) {
                $parts[] = $tag[$column];
            }
        }

        return (int) self::runStep('Content', [
            'mode' => 'create',
            'language' => 'eng-US',
            'class' => self::TYPE,
            'parent' => 2,
            'fields' => ['title' => 'Tagged', 'tags' => implode('|#', [...$parts, ...array_fill(0, count($tags), 'eng-US')])],
        ])['object_id'];
    }

    /**
     * @param Tag[] $tags
     */
    private function publishOnPlatform(array $tags): Content
    {
        $contentService = $this->repository->getContentService();
        $struct = $contentService->newContentCreateStruct(
            $this->repository->getContentTypeService()->loadContentTypeByIdentifier(self::TYPE),
            'eng-US',
        );
        $struct->setField('title', 'Tagged');
        $struct->setField('tags', new Value($tags));
        $location = $this->repository->getLocationService()->newLocationCreateStruct(2);

        return $contentService->publishVersion($contentService->createContent($struct, [$location])->versionInfo);
    }

    private function loadTags(int $contentId): Value
    {
        $value = $this->repository->getContentService()->loadContent($contentId)->getFieldValue('tags');
        self::assertInstanceOf(Value::class, $value);

        return $value;
    }

    private function assertTagIsMissing(int $id): void
    {
        try {
            $this->tagsService->loadTag($id);
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail(sprintf('The tag %d is still there', $id));
    }

    /**
     * @param TagList|array<\Ibexa\Contracts\Core\Repository\Values\Content\Content|\Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo> $items
     *
     * @return list<int>
     */
    private static function getIds(TagList|array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[] = $item->id;
        }

        return $ids;
    }

    private static function createRemoteId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @return array<string, mixed>
     */
    private static function readTag(int $id): array
    {
        $tag = self::runInExponential('tag', [$id]);
        self::assertIsArray($tag, sprintf('Exponential finds no tag %d', $id));

        return $tag;
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    private static function runStep(string $type, array $step): array
    {
        return self::runInExponential('step', ['expMigrationStep' . $type, $step]);
    }

    /**
     * A process of its own for each call: nothing Exponential keeps in memory hides what is in the database.
     *
     * @phpstan-impure
     *
     * @param array<mixed> $arguments
     */
    private static function runInExponential(string $operation, array $arguments = []): mixed
    {
        $process = new Process(
            [PHP_BINARY, '-d', 'memory_limit=1G', __DIR__ . '/_fixtures/exponential.php'],
            (string) getenv('EXPONENTIAL_DIR'),
            null,
            json_encode([[$operation, $arguments]], JSON_THROW_ON_ERROR),
            300,
        );
        $process->run();
        $parts = explode("\nRESULT", $process->getOutput());
        if (!$process->isSuccessful() || count($parts) !== 2) {
            throw new RuntimeException(sprintf("Exponential failed with %s:\n%s\n%s", $process->getExitCodeText(), $process->getOutput(), $process->getErrorOutput()));
        }

        return json_decode($parts[1], true, 512, JSON_THROW_ON_ERROR)[0];
    }
}
