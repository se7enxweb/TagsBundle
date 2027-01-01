<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway;

use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\TagsBundle\Core\FieldType\Tags\TagsStorage\Gateway;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;

use function array_column;
use function array_keys;
use function array_unique;
use function array_values;

/**
 * The tags of a field in the collections of the eztags extension of Exponential.
 */
final class MongoDbStorage extends Gateway
{
    public function __construct(
        private Storage $storage,
        private LanguageHandler $languageHandler,
        private ?ExtraLanguages $extraLanguages = null,
    ) {}

    public function storeFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $links = [];
        foreach ($field->value->externalData as $priority => $tag) {
            $links[] = [
                'keyword_id' => $tag['id'],
                'objectattribute_id' => $field->id,
                'objectattribute_version' => $versionInfo->versionNo,
                'object_id' => $versionInfo->contentInfo->id,
                'priority' => $priority,
            ];
        }

        $this->storage->insertAll(TagCollections::LINKS, $links);
    }

    public function getFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $field->value->externalData = $this->storage->readAtOnce(
            fn (): array => $this->loadFieldData($field->id, $versionInfo->versionNo),
        );
    }

    public function deleteFieldData(VersionInfo $versionInfo, array $fieldIds): void
    {
        $this->storage->delete(
            TagCollections::LINKS,
            [
                'objectattribute_id' => ['in' => $fieldIds],
                'objectattribute_version' => $versionInfo->versionNo,
            ],
        );
    }

    public function loadTagData(int $parentTagId, string $keyword, string $language): array
    {
        return $this->storage->findOne(
            TagCollections::TAGS,
            [
                'parent_id' => $parentTagId,
                'keyword' => $keyword,
                'main_language_id' => $this->languageHandler->loadByLanguageCode($language)->id,
            ],
            ['id' => 1],
        ) ?? [];
    }

    /**
     * Returns the data for the given $fieldId and $versionNo.
     */
    private function loadFieldData(int $fieldId, int $versionNo): array
    {
        $links = $this->storage->findColumns(
            TagCollections::LINKS,
            ['keyword_id'],
            ['objectattribute_id' => $fieldId, 'objectattribute_version' => $versionNo],
            ['priority' => 1, 'id' => 1],
        );
        if ($links === []) {
            return [];
        }

        $tagIds = array_values(array_unique(array_column($links, 'keyword_id')));
        $tags = array_column($this->storage->find(TagCollections::TAGS, ['id' => ['ids' => $tagIds]]), null, 'id');

        $filter = ['keyword_id' => ['ids' => $tagIds]];
        if ($this->extraLanguages?->isEnabled() === true) {
            // A keyword in such a language counts when it is published
            $filter['or'] = [['language_id' => ['not' => ExtraLanguages::KEYWORD_LANGUAGE_ID]], ['status' => 1]];
        }

        $keywords = [];
        $keywordRows = $this->storage->findColumns(
            TagCollections::KEYWORDS,
            ['keyword_id', 'keyword', 'locale'],
            $filter,
            ['keyword_id' => 1, 'locale' => 1],
        );
        foreach ($keywordRows as $row) {
            $keywords[$row['keyword_id']][$row['locale']] = $row['keyword'];
        }

        $tagList = [];
        foreach ($tagIds as $tagId) {
            if (!isset($tags[$tagId], $keywords[$tagId])) {
                continue;
            }

            $tag = $tags[$tagId];
            $tagList[] = [
                'id' => $tagId,
                'parent_id' => $tag['parent_id'],
                'main_tag_id' => $tag['main_tag_id'],
                'keywords' => $keywords[$tagId],
                'depth' => $tag['depth'],
                'path_string' => $tag['path_string'],
                'modified' => $tag['modified'],
                'remote_id' => $tag['remote_id'],
                'always_available' => ($tag['language_mask'] & 1) === 1,
                'main_language_code' => $this->languageHandler->load($tag['main_language_id'])->languageCode,
                'language_codes' => array_keys($keywords[$tagId]),
            ];
        }

        return $tagList;
    }
}
