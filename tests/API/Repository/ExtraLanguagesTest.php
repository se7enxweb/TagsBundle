<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\API\Repository;

use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Language;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExtraLanguagesGuard;
use Ibexa\Tests\Integration\Core\Repository\BaseTestCase;
use Netgen\TagsBundle\API\Repository\TagsService;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\Core\FieldType\Tags\Value;
use Netgen\TagsBundle\Tests\API\Repository\SetupFactory\Legacy;
use RuntimeException;

use function array_map;
use function get_class_methods;
use function in_array;
use function sort;

/**
 * Tags in languages beyond the 62 with a bit, through the public API and with the languages of the core.
 *
 * What the core knows about these languages stays in memory for a while, so nothing is shared with other tests.
 *
 * @runTestsInSeparateProcesses
 */
final class ExtraLanguagesTest extends BaseTestCase
{
    private const array LANGUAGES = ['gsw-CH' => 1000000001, 'nds-DE' => 1000000003];

    private TagsService $tagsService;

    protected function setUp(): void
    {
        $repository = $this->getRepository();
        if ($this->getName() !== 'testSavingWithoutExtraLanguages') {
            $this->getTagsSetupFactory()->enableExtraLanguages(self::LANGUAGES);
        }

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
        $this->requireSupport();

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
        $this->requireSupport();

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
     * A core that cannot save in such languages refuses it for tags, too.
     */
    public function testCoreRefusesToSave(): void
    {
        if ($this->isSupported()) {
            self::markTestSkipped('This core can save in languages beyond the 62.');
        }

        // As Exponential writes it
        $connection = $this->getTagsSetupFactory()->getDatabaseConnection();
        $connection->insert(
            'eztags_keyword',
            ['keyword_id' => 40, 'language_id' => 0, 'keyword' => 'Schlagwörter', 'locale' => 'gsw-CH', 'status' => 1],
        );
        $keywords = $connection->fetchAllAssociative('SELECT * FROM eztags_keyword ORDER BY keyword_id, locale');

        $service = $this->getServiceOfWebsite();
        $tag = $service->loadTag(40);
        $number = $service->getTagChildrenCount($service->loadTag(16));
        $createStruct = $service->newTagCreateStruct(16, 'eng-GB');
        $createStruct->setKeyword('mountain', 'eng-GB');
        $updateStruct = $service->newTagUpdateStruct();
        $updateStruct->setKeyword('changed', 'eng-GB');

        $calls = [
            static fn (): Tag => $service->createTag($createStruct),
            static fn (): Tag => $service->updateTag($tag, $updateStruct),
            static fn () => $service->deleteTag($tag),
        ];
        foreach ($calls as $call) {
            try {
                $call();
            } catch (RuntimeException $e) {
                self::assertStringContainsString(ExtraLanguagesGuard::MESSAGE, $e->getMessage());

                continue;
            }

            self::fail('Saved');
        }

        self::assertSame($number, $service->getTagChildrenCount($service->loadTag(16)));
        self::assertSame('eztags', $service->loadTag(40)->getKeyword('eng-GB'));
        self::assertSame(
            $keywords,
            $connection->fetchAllAssociative('SELECT * FROM eztags_keyword ORDER BY keyword_id, locale'),
        );
    }

    public function testSavingWithoutExtraLanguages(): void
    {
        $service = $this->getServiceOfWebsite();
        $createStruct = $service->newTagCreateStruct(16, 'eng-GB');
        $createStruct->setKeyword('mountain', 'eng-GB');
        $tag = $service->createTag($createStruct);
        $updateStruct = $service->newTagUpdateStruct();
        $updateStruct->setKeyword('changed', 'eng-GB');
        self::assertSame('changed', $service->updateTag($tag, $updateStruct)->getKeyword('eng-GB'));
        $service->deleteTag($tag);
        self::assertSame(0, $service->getTagsByKeywordCount('changed', 'eng-GB'));
    }

    /**
     * An editor types a new tag into a translation of content in such a language.
     */
    public function testNewTagInContent(): void
    {
        $this->requireSupport();

        $contentService = $this->getRepository(false)->getContentService();
        $draft = $this->createContentWithTags();
        self::assertSame([], self::getTags($draft, 'eng-GB'));

        $updateStruct = $contentService->newContentUpdateStruct();
        $updateStruct->initialLanguageCode = 'gsw-CH';
        $updateStruct->setField('tags', new Value([self::createNewTag('Bärg'), $this->tagsService->loadTag(40)]), 'gsw-CH');
        $draft = $contentService->updateContent($draft->getVersionInfo(), $updateStruct);

        $content = $contentService->loadContent($draft->id, Language::ALL, $draft->getVersionInfo()->versionNo);
        self::assertSame([], self::getTags($content, 'eng-GB'));
        $tags = self::getTags($content, 'gsw-CH');
        self::assertCount(2, $tags);
        self::assertSame(40, $tags[1]->id);
        self::assertSame('eng-GB', $tags[0]->mainLanguageCode);
        self::assertLanguages(['eng-GB', 'gsw-CH'], $tags[0]);
        // The tags of a field come with the keywords in the languages of the website, so the tag is read on its own
        $tag = $this->tagsService->loadTag($tags[0]->id);
        self::assertSame(['Bärg', 'Bärg'], [$tag->getKeyword('eng-GB'), $tag->getKeyword('gsw-CH')]);

        // The same word again is the same tag
        $updateStruct = $contentService->newContentUpdateStruct();
        $updateStruct->initialLanguageCode = 'nds-DE';
        $updateStruct->setField('tags', new Value([$this->tagsService->loadTag(40)]), 'nds-DE');
        $updateStruct->setField('tags', new Value([self::createNewTag('Bärg')]), 'gsw-CH');
        $draft = $contentService->updateContent($draft->getVersionInfo(), $updateStruct);
        self::assertSame([$tags[0]->id], array_map(static fn (Tag $tag): int => $tag->id, self::getTags($draft, 'gsw-CH')));
        self::assertSame(1, $this->tagsService->getTagsByKeywordCount('Bärg', 'gsw-CH'));

        $content = $contentService->publishVersion($draft->getVersionInfo());
        self::assertSame([$tags[0]->id], array_map(static fn (Tag $tag): int => $tag->id, self::getTags($content, 'gsw-CH')));
        $draft = $contentService->createContentDraft($content->contentInfo);
        self::assertSame([$tags[0]->id], array_map(static fn (Tag $tag): int => $tag->id, self::getTags(
            $contentService->loadContent($draft->id, Language::ALL, $draft->getVersionInfo()->versionNo),
            'gsw-CH',
        )));
    }

    /**
     * Whether the core can save in such languages; up to 5.1.6 it only refuses to.
     */
    private function isSupported(): bool
    {
        return in_array('hasExtraLanguages', get_class_methods(ExtraLanguagesGuard::class), true);
    }

    private function requireSupport(): void
    {
        if (!$this->isSupported()) {
            self::markTestSkipped('This core refuses to save in languages beyond the 62.');
        }
    }

    private static function createNewTag(string $keyword): Tag
    {
        return new Tag(
            [
                'parentTagId' => 16,
                'keywords' => ['gsw-CH' => $keyword],
                'mainLanguageCode' => 'gsw-CH',
                'alwaysAvailable' => true,
            ],
        );
    }

    /**
     * @return \Netgen\TagsBundle\API\Repository\Values\Tags\Tag[]
     */
    private static function getTags(Content $content, string $languageCode): array
    {
        $value = $content->getFieldValue('tags', $languageCode);
        self::assertInstanceOf(Value::class, $value, $languageCode);

        return $value->tags;
    }

    private function createContentWithTags(): Content
    {
        $repository = $this->getRepository(false);
        $typeService = $repository->getContentTypeService();
        $typeStruct = $typeService->newContentTypeCreateStruct('with_tags');
        $typeStruct->mainLanguageCode = 'eng-GB';
        $typeStruct->names = ['eng-GB' => 'With tags'];
        $typeStruct->nameSchema = '<tags>';
        $fieldStruct = $typeService->newFieldDefinitionCreateStruct('tags', 'eztags');
        $fieldStruct->names = ['eng-GB' => 'Tags'];
        $fieldStruct->isTranslatable = true;
        $fieldStruct->position = 1;
        $typeStruct->addFieldDefinition($fieldStruct);
        $type = $typeService->createContentType($typeStruct, [$typeService->loadContentTypeGroupByIdentifier('Content')]);
        $typeService->publishContentTypeDraft($type);

        $contentStruct = $repository->getContentService()->newContentCreateStruct(
            $typeService->loadContentTypeByIdentifier('with_tags'),
            'eng-GB',
        );
        $contentStruct->setField('tags', new Value());

        return $repository->getContentService()->createContent(
            $contentStruct,
            [$repository->getLocationService()->newLocationCreateStruct(2)],
        );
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

    private function getServiceOfWebsite(): TagsService
    {
        $service = $this->getTagsSetupFactory()->getServiceContainer()->get('netgen_tags.test.service');
        self::assertInstanceOf(TagsService::class, $service);

        return $service;
    }

    private function getTagsSetupFactory(): Legacy
    {
        $setupFactory = $this->getSetupFactory();
        self::assertInstanceOf(Legacy::class, $setupFactory);

        return $setupFactory;
    }
}
