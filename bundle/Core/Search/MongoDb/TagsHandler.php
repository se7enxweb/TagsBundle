<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Core\Search\MongoDb;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\Content\Type\Gateway as ContentTypeGateway;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Condition;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Context;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\CriterionHandler;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\TagId;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\TagKeyword;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\Value\TagKeywordValue;
use Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb\TagCollections;

use function array_column;
use function array_filter;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function in_array;

/**
 * Finds content by the tags in the fields of its current version.
 */
final class TagsHandler implements CriterionHandler
{
    private const int PUBLISHED = 1;

    public function getCondition(CriterionInterface $criterion, Context $context): ?Condition
    {
        if ($criterion instanceof TagId) {
            return $this->getTagsCondition(['in' => array_values((array) $criterion->value)], $criterion->target, $context);
        }

        if ($criterion instanceof TagKeyword) {
            return $this->getTagsCondition(
                ['ids' => $this->findTagIds($criterion, $context->getStorage())],
                $criterion->target,
                $context,
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $tagIds the condition of the column with the id of the tag
     */
    private function getTagsCondition(array $tagIds, ?string $fieldIdentifier, Context $context): Condition
    {
        $fieldDefinitionIds = $this->findSearchableFields($fieldIdentifier, $context->getStorage());

        $links = $context->findRows(
            TagCollections::LINKS,
            ['object_id', 'objectattribute_id', 'objectattribute_version'],
            ['keyword_id' => $tagIds],
            'object_id',
        );
        if ($links === null) {
            return Condition::unknown();
        }

        $links = $this->selectCurrentVersions($links, $context->getStorage());
        if ($fieldDefinitionIds !== null) {
            $links = $this->selectFields($links, $fieldDefinitionIds, $context->getStorage());
        }

        return Condition::contentIn(array_values(array_unique(array_column($links, 'object_id'))));
    }

    /**
     * @param array<int, array<string, int>> $links
     *
     * @return array<int, array<string, int>>
     */
    private function selectCurrentVersions(array $links, Storage $storage): array
    {
        if (count($links) === 0) {
            return [];
        }

        $currentVersions = array_column(
            $storage->findColumns(
                ContentGateway::CONTENT_ITEM_TABLE,
                ['id', 'current_version'],
                ['id' => ['ids' => array_values(array_unique(array_column($links, 'object_id')))]],
            ),
            'current_version',
            'id',
        );

        return array_filter(
            $links,
            static fn (array $link): bool => ($currentVersions[$link['object_id']] ?? null) === $link['objectattribute_version'],
        );
    }

    /**
     * @param array<int, array<string, int>> $links
     * @param int[] $fieldDefinitionIds
     *
     * @return array<int, array<string, int>>
     */
    private function selectFields(array $links, array $fieldDefinitionIds, Storage $storage): array
    {
        if (count($links) === 0) {
            return [];
        }

        $fields = [];
        $rows = $storage->findColumns(
            ContentGateway::CONTENT_FIELD_TABLE,
            ['id', 'version'],
            [
                'id' => ['ids' => array_values(array_unique(array_column($links, 'objectattribute_id')))],
                'content_type_field_definition_id' => ['ids' => $fieldDefinitionIds],
            ],
        );
        foreach ($rows as $row) {
            $fields[$row['id']][$row['version']] = true;
        }

        return array_filter(
            $links,
            static fn (array $link): bool => isset($fields[$link['objectattribute_id']][$link['objectattribute_version']]),
        );
    }

    /**
     * @return int[] ids of the tags with the keyword in one of the wanted languages
     */
    private function findTagIds(TagKeyword $criterion, Storage $storage): array
    {
        $values = array_values((array) $criterion->value);

        $keywords = [];
        $rows = $storage->findColumns(
            TagCollections::KEYWORDS,
            ['keyword_id', 'language_id', 'locale'],
            [
                'keyword' => $criterion->operator === Operator::LIKE
                    ? ['likeText' => explode('%', (string) $values[0])]
                    : ['in' => $values],
                'status' => self::PUBLISHED,
            ],
        );
        foreach ($rows as $row) {
            $keywords[$row['keyword_id']][] = $row;
        }

        $tags = $storage->findColumns(
            TagCollections::TAGS,
            ['id', 'main_language_id'],
            ['id' => ['ids' => array_keys($keywords)]],
        );

        $valueData = $criterion->valueData;
        $languages = $valueData instanceof TagKeywordValue ? $valueData->languages ?? [] : [];
        $useMainLanguage = $valueData instanceof TagKeywordValue && $valueData->useAlwaysAvailable;

        $tagIds = [];
        foreach ($tags as $tag) {
            foreach ($keywords[$tag['id']] as $row) {
                if (
                    count($languages) === 0
                    || in_array($row['locale'], $languages, true)
                    || ($useMainLanguage && ($row['language_id'] & -2) === $tag['main_language_id'])
                ) {
                    $tagIds[] = $tag['id'];

                    break;
                }
            }
        }

        return $tagIds;
    }

    /**
     * @throws \Ibexa\Core\Base\Exceptions\InvalidArgumentException If no searchable fields are found for the given $fieldIdentifier
     *
     * @return int[]|null
     */
    private function findSearchableFields(?string $fieldIdentifier, Storage $storage): ?array
    {
        if ($fieldIdentifier === null) {
            return null;
        }

        $fieldDefinitionIds = $storage->findColumn(
            ContentTypeGateway::FIELD_DEFINITION_TABLE,
            'id',
            ['is_searchable' => 1, 'data_type_string' => 'eztags', 'identifier' => $fieldIdentifier],
        );

        if (count($fieldDefinitionIds) === 0) {
            throw new InvalidArgumentException(
                '$criterion->target',
                "No searchable fields found for the given criterion target '{$fieldIdentifier}'.",
            );
        }

        return array_values(array_unique($fieldDefinitionIds));
    }
}
