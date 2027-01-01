<?php

declare(strict_types=1);

/**
 * Tags as Exponential writes them on a website with more than 62 languages, in addition to tags_of_all_kinds.php.
 * gsw-CH and nds-DE have no bit: they are in no mask, and their keywords have language id 0. xxx-XX is no language.
 */
return [
    'eztags' => [
        // Always available, with both languages
        ['id' => 301, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'mountain', 'depth' => 2, 'path_string' => '/16/301/', 'modified' => 1363263046, 'remote_id' => 'extra-301', 'main_language_id' => 2, 'language_mask' => 7],
        // Not always available, one further keyword is not published
        ['id' => 302, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'Dorf', 'depth' => 2, 'path_string' => '/16/302/', 'modified' => 1363263046, 'remote_id' => 'extra-302', 'main_language_id' => 4, 'language_mask' => 4],
        // A synonym, and a child
        ['id' => 303, 'parent_id' => 16, 'main_tag_id' => 301, 'keyword' => 'peak', 'depth' => 2, 'path_string' => '/16/303/', 'modified' => 1363263046, 'remote_id' => 'extra-303', 'main_language_id' => 2, 'language_mask' => 2],
        ['id' => 304, 'parent_id' => 301, 'main_tag_id' => 0, 'keyword' => 'hut', 'depth' => 3, 'path_string' => '/16/301/304/', 'modified' => 1363263046, 'remote_id' => 'extra-304', 'main_language_id' => 2, 'language_mask' => 3],
    ],
    'eztags_keyword' => [
        ['keyword_id' => 301, 'language_id' => 3, 'keyword' => 'mountain', 'locale' => 'eng-GB', 'status' => 1],
        ['keyword_id' => 301, 'language_id' => 4, 'keyword' => 'Berg', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 301, 'language_id' => 0, 'keyword' => 'Bärg', 'locale' => 'gsw-CH', 'status' => 1],
        ['keyword_id' => 301, 'language_id' => 0, 'keyword' => 'Barg', 'locale' => 'nds-DE', 'status' => 1],
        ['keyword_id' => 302, 'language_id' => 4, 'keyword' => 'Dorf', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 302, 'language_id' => 0, 'keyword' => 'Dorp', 'locale' => 'nds-DE', 'status' => 1],
        ['keyword_id' => 302, 'language_id' => 0, 'keyword' => 'Dörfli', 'locale' => 'gsw-CH', 'status' => 0],
        ['keyword_id' => 303, 'language_id' => 2, 'keyword' => 'peak', 'locale' => 'eng-GB', 'status' => 1],
        ['keyword_id' => 303, 'language_id' => 0, 'keyword' => 'Gipfel', 'locale' => 'gsw-CH', 'status' => 1],
        ['keyword_id' => 304, 'language_id' => 3, 'keyword' => 'hut', 'locale' => 'eng-GB', 'status' => 1],
        ['keyword_id' => 304, 'language_id' => 0, 'keyword' => 'other', 'locale' => 'xxx-XX', 'status' => 1],
    ],
    'eztags_attribute_link' => [
        ['id' => 3001, 'keyword_id' => 301, 'objectattribute_id' => 143, 'objectattribute_version' => 1, 'object_id' => 57, 'priority' => 0],
        ['id' => 3002, 'keyword_id' => 302, 'objectattribute_id' => 143, 'objectattribute_version' => 1, 'object_id' => 57, 'priority' => 1],
    ],
];
