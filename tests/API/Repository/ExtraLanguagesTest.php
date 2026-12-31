<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\API\Repository;

use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Ibexa\Tests\Integration\Core\Repository\BaseTestCase;
use Netgen\TagsBundle\API\Repository\TagsService;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\Tests\API\Repository\SetupFactory\Legacy;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

use function array_map;
use function sort;

/**
 * Tags in languages beyond the 62 with a bit, through the public API and with the languages of the core.
 *
 * What the core knows about these languages stays in memory for a while, so nothing is shared with other tests.
 */
#[RunTestsInSeparateProcesses]
final class ExtraLanguagesTest extends BaseTestCase
{
    private const array LANGUAGES = ['gsw-CH' => 1000000001, 'nds-DE' => 1000000003];

    private TagsService $tagsService;

    protected function setUp(): void
    {
        $repository = $this->getRepository();
        $this->getTagsSetupFactory()->enableExtraLanguages(self::LANGUAGES);
        $repository->getPermissionResolver()->setCurrentUserReference(
            $repository->getUserService()->loadUserByLogin('admin'),
        );
        $this->tagsService = $this->getTagsSetupFactory()->getTagsService(false);
    }

    protected function tearDown(): void
    {
        $this->getTagsSetupFactory()->disableExtraLanguages();

        parent::tearDown();
    }

    public function testTranslations(): void
    {
        $createStruct = $this->tagsService->newTagCreateStruct(16, 'eng-GB');
        $createStruct->setKeyword('mountain', 'eng-GB');
        $createStruct->setKeyword('Bärg', 'gsw-CH');
        $tag = $this->tagsService->createTag($createStruct);
        self::assertLanguages(['eng-GB', 'gsw-CH'], $tag);
        self::assertSame('eng-GB', $tag->mainLanguageCode);

        $tag = $this->tagsService->loadTag($tag->id, ['gsw-CH', 'eng-GB']);
        self::assertSame('Bärg', $tag->keyword);
        self::assertSame($tag->id, $this->tagsService->loadTagsByKeyword('Bärg', 'gsw-CH')->getTags()[0]->id);
        self::assertSame(1, $this->tagsService->searchTags('Bär', 'gsw-CH')->totalCount);
        self::assertSame(
            [$tag->id],
            array_map(
                static fn (Tag $child): int => $child->id,
                $this->tagsService->loadTagChildren($this->tagsService->loadTag(16), 0, -1, ['gsw-CH'], false)->getTags(),
            ),
        );

        // The keywords are not named here, so all of them stay
        $updateStruct = $this->tagsService->newTagUpdateStruct();
        $updateStruct->alwaysAvailable = false;
        $tag = $this->tagsService->updateTag($tag, $updateStruct);
        self::assertLanguages(['eng-GB', 'gsw-CH'], $tag);
        self::assertSame('Bärg', $tag->getKeyword('gsw-CH'));

        $updateStruct = $this->tagsService->newTagUpdateStruct();
        $updateStruct->setKeyword('mountain', 'eng-GB');
        $updateStruct->setKeyword('Barg', 'nds-DE');
        self::assertLanguages(['eng-GB', 'nds-DE'], $this->tagsService->updateTag($tag, $updateStruct));

        $copy = $this->tagsService->copySubtree($this->tagsService->loadTag($tag->id), $this->tagsService->loadTag(40));
        self::assertLanguages(['eng-GB', 'nds-DE'], $copy);
        self::assertSame('Barg', $copy->getKeyword('nds-DE'));

        $this->tagsService->deleteTag($copy);
        self::assertSame(1, $this->tagsService->getTagsByKeywordCount('Barg', 'nds-DE'));
    }

    public function testMainLanguage(): void
    {
        $createStruct = $this->tagsService->newTagCreateStruct(16, 'eng-GB');
        $createStruct->setKeyword('mountain', 'eng-GB');
        $createStruct->setKeyword('Bärg', 'gsw-CH');
        $tag = $this->tagsService->createTag($createStruct);

        $updateStruct = $this->tagsService->newTagUpdateStruct();
        $updateStruct->mainLanguageCode = 'gsw-CH';

        try {
            $this->tagsService->updateTag($tag, $updateStruct);
            self::fail('The main language was changed');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('gsw-CH cannot be the main language', $e->getMessage());
        }

        $tag = $this->tagsService->loadTag($tag->id);
        self::assertSame('eng-GB', $tag->mainLanguageCode);
        self::assertLanguages(['eng-GB', 'gsw-CH'], $tag);
    }

    /**
     * @param string[] $languageCodes
     */
    private static function assertLanguages(array $languageCodes, Tag $tag): void
    {
        $found = $tag->languageCodes;
        sort($found);
        self::assertSame($languageCodes, $found);
    }

    private function getTagsSetupFactory(): Legacy
    {
        $setupFactory = $this->getSetupFactory();
        self::assertInstanceOf(Legacy::class, $setupFactory);

        return $setupFactory;
    }
}
