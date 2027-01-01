<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;

use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator as LanguageMaskGenerator;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_slice;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function max;
use function mb_substr_count;
use function mb_trim;
use function sort;
use function str_replace;
use function strcmp;
use function time;
use function usort;

/**
 * Tags in the collections of the eztags extension of Exponential.
 *
 * What changes tags is part of the transaction of the tags service, so the reads before a change need no
 * readAtOnce().
 */
final class MongoDb extends Gateway
{
    /** So many tags are read at once while looking for those with a keyword in the wanted languages. */
    private const int PORTION = 500;

    private const int PUBLISHED = 1;

    private ExtraLanguages $extraLanguages;

    public function __construct(
        private Storage $storage,
        private LanguageHandler $languageHandler,
        private LanguageMaskGenerator $languageMaskGenerator,
        ?ExtraLanguages $extraLanguages = null,
    ) {
        $this->extraLanguages = $extraLanguages ?? new ExtraLanguages($languageHandler);
    }

    public function getBasicTagData(int $tagId): array
    {
        return $this->loadTag(['id' => $tagId])
            ?? throw new NotFoundException('tag', $tagId);
    }

    public function getBasicTagDataByRemoteId(string $remoteId): array
    {
        return $this->loadTag(['remote_id' => $remoteId])
            ?? throw new NotFoundException('tag', $remoteId);
    }

    public function getFullTagData(int $tagId, ?array $translations = null, bool $useAlwaysAvailable = true): array
    {
        return $this->loadTags(['id' => $tagId], $translations, $useAlwaysAvailable);
    }

    public function getFullTagDataByRemoteId(string $remoteId, ?array $translations = null, bool $useAlwaysAvailable = true): array
    {
        return $this->loadTags(['remote_id' => $remoteId], $translations, $useAlwaysAvailable);
    }

    public function getFullTagDataByKeywordAndParentId(string $keyword, int $parentId, ?array $translations = null, bool $useAlwaysAvailable = true): array
    {
        return $this->loadTags(['parent_id' => $parentId], $translations, $useAlwaysAvailable, $keyword);
    }

    public function getChildren(int $tagId, int $offset = 0, int $limit = -1, ?array $translations = null, bool $useAlwaysAvailable = true): array
    {
        return $this->storage->readAtOnce(function () use ($tagId, $offset, $limit, $translations, $useAlwaysAvailable): array {
            $tags = $this->findTags(
                ['parent_id' => $tagId, 'main_tag_id' => 0],
                ['keyword' => 1, 'id' => 1],
                $offset,
                $limit,
                $translations,
                $useAlwaysAvailable,
            );

            return $this->sortByKeyword($this->addKeywords($tags, $translations, $useAlwaysAvailable));
        });
    }

    /**
     * @return int<0, max>
     */
    public function getChildrenCount(int $tagId, ?array $translations = null, bool $useAlwaysAvailable = true): int
    {
        return $this->countTags(['parent_id' => $tagId, 'main_tag_id' => 0], $translations, $useAlwaysAvailable);
    }

    public function getTagsByKeyword(string $keyword, string $translation, bool $useAlwaysAvailable = true, bool $exactMatch = true, int $offset = 0, int $limit = -1): array
    {
        return $this->storage->readAtOnce(function () use ($keyword, $translation, $useAlwaysAvailable, $exactMatch, $offset, $limit): array {
            $tagIds = array_slice(
                $this->findIdsByKeyword($keyword, $translation, $useAlwaysAvailable, $exactMatch),
                $offset,
                $limit > 0 ? $limit : null,
            );

            return $this->sortByKeyword(
                $this->loadTags(['id' => ['ids' => $tagIds]], [$translation], $useAlwaysAvailable),
            );
        });
    }

    /**
     * @return int<0, max>
     */
    public function getTagsByKeywordCount(string $keyword, string $translation, bool $useAlwaysAvailable = true, bool $exactMatch = true): int
    {
        return count($this->storage->readAtOnce(
            fn (): array => $this->findIdsByKeyword($keyword, $translation, $useAlwaysAvailable, $exactMatch),
        ));
    }

    public function getSynonyms(int $tagId, int $offset = 0, int $limit = -1, ?array $translations = null, bool $useAlwaysAvailable = true): array
    {
        return $this->storage->readAtOnce(fn (): array => $this->addKeywords(
            $this->findTags(['main_tag_id' => $tagId], ['id' => 1], $offset, $limit, $translations, $useAlwaysAvailable),
            $translations,
            $useAlwaysAvailable,
        ));
    }

    /**
     * @return int<0, max>
     */
    public function getSynonymCount(int $tagId, ?array $translations = null, bool $useAlwaysAvailable = true): int
    {
        return $this->countTags(['main_tag_id' => $tagId], $translations, $useAlwaysAvailable);
    }

    public function moveSynonym(int $synonymId, array $mainTagData): void
    {
        $this->storage->update(
            TagCollections::TAGS,
            ['id' => $synonymId],
            [
                'parent_id' => $mainTagData['parent_id'],
                'main_tag_id' => $mainTagData['id'],
                'depth' => $mainTagData['depth'],
                'path_string' => $this->getSynonymPathString($synonymId, $mainTagData['path_string']),
            ],
        );
    }

    public function create(CreateStruct $createStruct, ?array $parentTag = null): int
    {
        $this->extraLanguages->requireMainLanguage($createStruct->mainLanguageCode);

        $tagId = $this->storage->getNextId(TagCollections::TAGS);

        $this->insertTag(
            $createStruct,
            [
                'id' => $tagId,
                'parent_id' => $parentTag['id'] ?? 0,
                'main_tag_id' => 0,
                'depth' => $parentTag !== null ? (int) $parentTag['depth'] + 1 : 1,
                'path_string' => ($parentTag['path_string'] ?? '/') . $tagId . '/',
            ],
        );

        return $tagId;
    }

    public function update(UpdateStruct $updateStruct, int $tagId): void
    {
        $this->extraLanguages->requireMainLanguage($updateStruct->mainLanguageCode ?? '');

        $keywords = $updateStruct->keywords ?? [];
        $mainLanguageCode = $updateStruct->mainLanguageCode ?? '';
        $alwaysAvailable = $updateStruct->alwaysAvailable ?? true;

        $this->storage->update(
            TagCollections::TAGS,
            ['id' => $tagId],
            [
                'modified' => time(),
                'keyword' => $keywords[$mainLanguageCode] ?? '',
                'remote_id' => $updateStruct->remoteId,
                ...$this->getLanguageColumns($keywords, $mainLanguageCode, $alwaysAvailable),
            ],
        );

        // The new data names the published keywords in extra languages. Others of language id 0 are not ours to remove
        $this->storage->delete(
            TagCollections::KEYWORDS,
            [
                'keyword_id' => $tagId,
                'or' => [
                    ['language_id' => ['not' => ExtraLanguages::KEYWORD_LANGUAGE_ID]],
                    ['locale' => ['in' => array_keys($keywords + $this->findExtraLanguages($tagId))]],
                ],
            ],
        );
        $this->insertTagKeywords($tagId, $keywords, $mainLanguageCode, $alwaysAvailable);
    }

    public function createSynonym(SynonymCreateStruct $createStruct, array $tag): int
    {
        $this->extraLanguages->requireMainLanguage($createStruct->mainLanguageCode);

        $synonymId = $this->storage->getNextId(TagCollections::TAGS);

        $this->insertTag(
            $createStruct,
            [
                'id' => $synonymId,
                'parent_id' => $tag['parent_id'],
                'main_tag_id' => $createStruct->mainTagId,
                'depth' => $tag['depth'],
                'path_string' => $this->getSynonymPathString($synonymId, $tag['path_string']),
            ],
        );

        return $synonymId;
    }

    public function convertToSynonym(int $tagId, array $mainTagData): void
    {
        $this->storage->update(
            TagCollections::TAGS,
            ['id' => $tagId],
            [
                'parent_id' => $mainTagData['parent_id'],
                'main_tag_id' => $mainTagData['id'],
                'modified' => time(),
                'depth' => $mainTagData['depth'],
                'path_string' => $this->getSynonymPathString($tagId, $mainTagData['path_string']),
            ],
        );
    }

    public function transferTagAttributeLinks(int $tagId, int $targetTagId): void
    {
        $targetFields = [];
        foreach ($this->findLinks($targetTagId) as $link) {
            $targetFields[$link['objectattribute_id']][$link['objectattribute_version']] = true;
        }

        $updateLinkIds = [];
        $deleteLinkIds = [];
        foreach ($this->findLinks($tagId) as $link) {
            if (isset($targetFields[$link['objectattribute_id']][$link['objectattribute_version']])) {
                $deleteLinkIds[] = $link['id'];
            } else {
                $updateLinkIds[] = $link['id'];
            }
        }

        if (count($deleteLinkIds) > 0) {
            $this->storage->delete(TagCollections::LINKS, ['id' => ['ids' => $deleteLinkIds]]);
        }

        if (count($updateLinkIds) > 0) {
            $this->storage->update(
                TagCollections::LINKS,
                ['id' => ['ids' => $updateLinkIds]],
                ['keyword_id' => $targetTagId],
            );
        }
    }

    public function moveSubtree(array $sourceTagData, ?array $destinationParentTagData = null): void
    {
        $rows = $this->storage->findColumns(
            TagCollections::TAGS,
            ['id', 'parent_id', 'main_tag_id', 'path_string'],
            [
                'or' => [
                    ['path_string' => ['prefix' => $sourceTagData['path_string']]],
                    ['main_tag_id' => $sourceTagData['id']],
                ],
            ],
        );

        $oldParentPathString = implode('/', array_slice(explode('/', $sourceTagData['path_string']), 0, -2)) . '/';
        $updates = [];
        foreach ($rows as $row) {
            // Prefixing ensures correct replacement when there is no parent
            $newPathString = str_replace(
                'prefix' . $oldParentPathString,
                is_array($destinationParentTagData)
                    ? $destinationParentTagData['path_string']
                    : '/',
                'prefix' . $row['path_string'],
            );

            $newParentId = $row['parent_id'];
            if ($row['path_string'] === $sourceTagData['path_string'] || $row['main_tag_id'] === (int) $sourceTagData['id']) {
                $newParentId = (int) implode('', array_slice(explode('/', $newPathString), -3, 1));
            }

            $updates[] = [
                ['id' => $row['id']],
                [
                    'path_string' => $newPathString,
                    'depth' => mb_substr_count($newPathString, '/') - 1,
                    'modified' => time(),
                    'parent_id' => $newParentId,
                ],
            ];
        }

        if (count($updates) > 0) {
            $this->storage->updateEach(TagCollections::TAGS, $updates);
        }
    }

    public function deleteTag(int $tagId): void
    {
        $tagIds = $this->storage->findColumn(
            TagCollections::TAGS,
            'id',
            [
                'or' => [
                    ['path_string' => ['contains' => '/' . $tagId . '/']],
                    ['main_tag_id' => $tagId],
                ],
            ],
        );

        if (count($tagIds) === 0) {
            return;
        }

        $this->storage->delete(TagCollections::LINKS, ['keyword_id' => ['ids' => $tagIds]]);
        $this->storage->delete(TagCollections::KEYWORDS, ['keyword_id' => ['ids' => $tagIds]]);
        $this->storage->delete(TagCollections::TAGS, ['id' => ['ids' => $tagIds]]);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>|null
     */
    private function loadTag(array $filter): ?array
    {
        if (!$this->extraLanguages->isEnabled()) {
            return $this->storage->findOne(TagCollections::TAGS, $filter);
        }

        return $this->storage->readAtOnce(function () use ($filter): ?array {
            $tag = $this->storage->findOne(TagCollections::TAGS, $filter);

            return $tag === null
                ? null
                : $this->addExtraLanguages([$tag], $this->findKeywords([$tag['id']]))[0];
        });
    }

    /**
     * Adds the ids of the languages that the mask of a tag cannot name, as "extra_language_ids".
     *
     * @param array<int, array<string, mixed>> $tags
     * @param array<int, array<int, array<string, mixed>>> $keywords published keywords by tag id
     *
     * @return array<int, array<string, mixed>>
     */
    private function addExtraLanguages(array $tags, array $keywords): array
    {
        if (!$this->extraLanguages->isEnabled()) {
            return $tags;
        }

        $languageIds = $this->extraLanguages->groupByTag(array_filter(
            array_merge(...array_values($keywords)),
            static fn (array $row): bool => $row['language_id'] === ExtraLanguages::KEYWORD_LANGUAGE_ID,
        ));

        return array_map(
            static fn (array $tag): array => ['extra_language_ids' => array_values($languageIds[$tag['id']] ?? [])] + $tag,
            $tags,
        );
    }

    /**
     * Complete data of tags, one row for each keyword.
     *
     * @param string|null $keyword only rows with this keyword
     */
    private function loadTags(array $filter, ?array $translations, bool $useAlwaysAvailable, ?string $keyword = null): array
    {
        return $this->storage->readAtOnce(fn (): array => $this->addKeywords(
            $this->storage->find(TagCollections::TAGS, $filter, ['id' => 1]),
            $translations,
            $useAlwaysAvailable,
            $keyword,
        ));
    }

    /**
     * Tags with a keyword in one of the languages. Without languages, tags without any keyword belong to them too.
     *
     * @param array<string, mixed> $filter
     * @param array<string, int> $order
     *
     * @return array<int, array<string, mixed>>
     */
    private function findTags(array $filter, array $order, int $offset, int $limit, ?array $translations, bool $useAlwaysAvailable): array
    {
        if (count($translations ?? []) === 0) {
            return $this->storage->find(TagCollections::TAGS, $filter, $order, $offset, $limit > 0 ? $limit : 0);
        }

        $found = [];
        $start = 0;
        do {
            $tags = $this->storage->find(TagCollections::TAGS, $filter, $order, $start, self::PORTION);
            $keywords = $this->findKeywords(array_column($tags, 'id'));
            foreach ($tags as $tag) {
                if (count($this->selectKeywords($tag, $keywords[$tag['id']] ?? [], $translations, $useAlwaysAvailable)) > 0) {
                    $found[] = $tag;
                }
            }

            $start += self::PORTION;
        } while (count($tags) === self::PORTION && ($limit <= 0 || count($found) < $offset + $limit));

        return array_slice($found, $offset, $limit > 0 ? $limit : null);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return int<0, max>
     */
    private function countTags(array $filter, ?array $translations, bool $useAlwaysAvailable): int
    {
        return count($translations ?? []) === 0
            ? max(0, $this->storage->count(TagCollections::TAGS, $filter))
            : count($this->storage->readAtOnce(
                fn (): array => $this->findTags($filter, ['id' => 1], 0, -1, $translations, $useAlwaysAvailable),
            ));
    }

    /**
     * @return int[]
     */
    private function findIdsByKeyword(string $keyword, string $translation, bool $useAlwaysAvailable, bool $exactMatch): array
    {
        $rows = $this->storage->findColumns(
            TagCollections::KEYWORDS,
            ['keyword_id', 'language_id', 'locale'],
            [
                // In SQL a percent sign in the text stands for any characters, too
                'keyword' => $exactMatch ? $keyword : ['likeText' => explode('%', $keyword . '%')],
                'status' => self::PUBLISHED,
            ],
        );

        $keywords = [];
        foreach ($rows as $row) {
            $keywords[$row['keyword_id']][] = $row;
        }

        $tags = $this->storage->findColumns(
            TagCollections::TAGS,
            ['id', 'main_language_id', 'language_mask'],
            ['id' => ['ids' => array_keys($keywords)]],
        );

        $tagIds = [];
        foreach ($tags as $tag) {
            if (count($this->selectKeywords($tag, $keywords[$tag['id']], [$translation], $useAlwaysAvailable)) > 0) {
                $tagIds[] = $tag['id'];
            }
        }

        sort($tagIds);

        return $tagIds;
    }

    /**
     * @param array<int, array<string, mixed>> $tags
     *
     * @return array<int, array<string, mixed>>
     */
    private function addKeywords(array $tags, ?array $translations, bool $useAlwaysAvailable, ?string $keyword = null): array
    {
        $translations ??= [];
        $keywords = $this->findKeywords(array_column($tags, 'id'));
        $tags = $this->addExtraLanguages($tags, $keywords);

        $rows = [];
        foreach ($tags as $tag) {
            $ownKeywords = $keywords[$tag['id']] ?? [];
            if (count($ownKeywords) === 0 && count($translations) === 0 && $keyword === null) {
                $rows[] = ['keyword' => null, 'locale' => null] + $tag;
            }

            foreach ($this->selectKeywords($tag, $ownKeywords, $translations, $useAlwaysAvailable) as $row) {
                if ($keyword === null || $row['keyword'] === $keyword) {
                    $rows[] = ['keyword' => $row['keyword'], 'locale' => $row['locale']] + $tag;
                }
            }
        }

        return $rows;
    }

    /**
     * @param int[] $tagIds
     *
     * @return array<int, array<int, array<string, mixed>>> published keywords by tag id
     */
    private function findKeywords(array $tagIds): array
    {
        if (count($tagIds) === 0) {
            return [];
        }

        $keywords = [];
        $rows = $this->storage->find(
            TagCollections::KEYWORDS,
            ['keyword_id' => ['ids' => $tagIds], 'status' => self::PUBLISHED],
            ['keyword_id' => 1, 'locale' => 1],
        );
        foreach ($rows as $row) {
            $keywords[$row['keyword_id']][] = $row;
        }

        return $keywords;
    }

    /**
     * The keywords in the given languages, and the one in the main language if the tag is always available.
     *
     * @param array<string, mixed> $tag
     * @param array<int, array<string, mixed>> $keywords
     *
     * @return array<int, array<string, mixed>>
     */
    private function selectKeywords(array $tag, array $keywords, ?array $translations, bool $useAlwaysAvailable): array
    {
        $translations ??= [];
        if (count($translations) === 0) {
            return $keywords;
        }

        $useMainLanguage = $useAlwaysAvailable && ($tag['language_mask'] & 1) === 1;

        return array_values(array_filter(
            $keywords,
            static fn (array $row): bool => in_array($row['locale'], $translations, true)
                || ($useMainLanguage && ($row['language_id'] & -2) === $tag['main_language_id']),
        ));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function sortByKeyword(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['keyword'], (string) $b['keyword']));

        return $rows;
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function findLinks(int $tagId): array
    {
        return $this->storage->findColumns(
            TagCollections::LINKS,
            ['id', 'objectattribute_id', 'objectattribute_version'],
            ['keyword_id' => $tagId],
        );
    }

    /**
     * @return array<string, int> ids of the languages without a bit that the tag has a published keyword in, by code
     */
    private function findExtraLanguages(int $tagId): array
    {
        if (!$this->extraLanguages->isEnabled()) {
            return [];
        }

        return $this->extraLanguages->groupByTag($this->storage->findColumns(
            TagCollections::KEYWORDS,
            ['keyword_id', 'locale'],
            ['keyword_id' => $tagId, 'language_id' => ExtraLanguages::KEYWORD_LANGUAGE_ID, 'status' => self::PUBLISHED],
        ))[$tagId] ?? [];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertTag(CreateStruct|SynonymCreateStruct $createStruct, array $row): void
    {
        $alwaysAvailable = $createStruct->alwaysAvailable ?? true;

        $this->storage->insert(
            TagCollections::TAGS,
            [
                ...$row,
                'modified' => time(),
                'keyword' => $createStruct->keywords[$createStruct->mainLanguageCode],
                'remote_id' => $createStruct->remoteId,
                ...$this->getLanguageColumns($createStruct->keywords, $createStruct->mainLanguageCode, $alwaysAvailable),
            ],
        );
        $this->insertTagKeywords($row['id'], $createStruct->keywords, $createStruct->mainLanguageCode, $alwaysAvailable);
    }

    /**
     * @param array<string, string> $keywords
     *
     * @return array<string, int>
     */
    private function getLanguageColumns(array $keywords, string $mainLanguageCode, bool $alwaysAvailable): array
    {
        return [
            'main_language_id' => $this->languageHandler->loadByLanguageCode($mainLanguageCode)->id,
            'language_mask' => $this->languageMaskGenerator->generateLanguageMaskFromLanguageCodes(
                array_keys($keywords),
                $alwaysAvailable,
            ),
        ];
    }

    /**
     * @param array<string, string> $keywords
     */
    private function insertTagKeywords(int $tagId, array $keywords, string $mainLanguageCode, bool $alwaysAvailable): void
    {
        $rows = [];
        foreach ($keywords as $languageCode => $keyword) {
            $rows[] = [
                'keyword_id' => $tagId,
                'language_id' => $this->extraLanguages->getKeywordLanguageId(
                    $languageCode,
                    $languageCode === $mainLanguageCode && $alwaysAvailable,
                ),
                'keyword' => $keyword,
                'locale' => $languageCode,
                'status' => self::PUBLISHED,
            ];
        }

        $this->storage->insertAll(TagCollections::KEYWORDS, $rows);
    }

    /**
     * Returns the path string of a synonym for main tag path string.
     */
    private function getSynonymPathString(int $synonymId, string $mainTagPathString): string
    {
        $pathStringElements = explode('/', mb_trim($mainTagPathString, '/'));
        array_pop($pathStringElements);

        return (count($pathStringElements) > 0 ? '/' . implode('/', $pathStringElements) : '') . '/' . $synonymId . '/';
    }
}
