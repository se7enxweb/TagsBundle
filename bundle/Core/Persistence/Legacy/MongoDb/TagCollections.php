<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Core\Persistence\Legacy\MongoDb;

use Ibexa\DoctrineSchema\MongoDb\CollectionProvider;

/**
 * The collections of the tags. Names, fields, types and defaults are those of the eztags extension of Exponential,
 * so both can work with one database.
 *
 * The index idx_eztags_keyword_keyword is only here. It finds an exact keyword directly. A search that ignores upper and
 * lower case still goes through all keywords, but in the index and not in the documents.
 */
final class TagCollections implements CollectionProvider
{
    public const string TAGS = 'eztags';
    public const string KEYWORDS = 'eztags_keyword';
    public const string LINKS = 'eztags_attribute_link';

    /**
     * @return array<string, array{counter: string|null, fields: array<string, array{string, mixed}>, indexes: array<string, array{string[], bool}>}>
     */
    public function getCollections(): array
    {
        return [
            self::TAGS => [
                'counter' => 'id',
                'fields' => [
                    'id' => ['integer', null],
                    'parent_id' => ['integer', 0],
                    'main_tag_id' => ['integer', 0],
                    'keyword' => ['text', ''],
                    'depth' => ['integer', 1],
                    'path_string' => ['text', ''],
                    'modified' => ['integer', 0],
                    'remote_id' => ['text', ''],
                    'main_language_id' => ['integer', 0],
                    'language_mask' => ['integer', 0],
                ],
                'indexes' => [
                    'PRIMARY' => [['id'], true],
                    'idx_eztags_keyword' => [['keyword'], false],
                    'idx_eztags_keyword_id' => [['keyword', 'id'], false],
                    'idx_eztags_remote_id' => [['remote_id'], true],
                ],
            ],
            self::LINKS => [
                'counter' => 'id',
                'fields' => [
                    'id' => ['integer', null],
                    'keyword_id' => ['integer', 0],
                    'objectattribute_id' => ['integer', 0],
                    'objectattribute_version' => ['integer', 0],
                    'object_id' => ['integer', 0],
                    'priority' => ['integer', 0],
                ],
                'indexes' => [
                    'PRIMARY' => [['id'], true],
                    'idx_eztags_attr_link_keyword_id' => [['keyword_id'], false],
                    'idx_eztags_attr_link_kid_oaid_oav' => [['keyword_id', 'objectattribute_id', 'objectattribute_version'], false],
                    'idx_eztags_attr_link_kid_oid' => [['keyword_id', 'object_id'], false],
                    'idx_eztags_attr_link_oaid_oav' => [['objectattribute_id', 'objectattribute_version'], false],
                ],
            ],
            self::KEYWORDS => [
                'counter' => null,
                'fields' => [
                    'keyword_id' => ['integer', 0],
                    'language_id' => ['integer', 0],
                    'keyword' => ['text', ''],
                    'locale' => ['text', ''],
                    'status' => ['integer', 0],
                ],
                'indexes' => [
                    'PRIMARY' => [['keyword_id', 'locale'], true],
                    // Not in the tables of Exponential, which leaves indexes it does not know alone. Without it every
                    // search for a keyword reads all keywords
                    'idx_eztags_keyword_keyword' => [['keyword'], false],
                ],
            ],
        ];
    }
}
