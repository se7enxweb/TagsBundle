<?php

declare(strict_types=1);

/**
 * Tags in several languages and states, in addition to tags_tree.php. Languages: 2 eng-US, 4 ger-DE, 8 eng-GB.
 */
return [
    'eztags' => [
        // In two languages, German first, not always available
        ['id' => 201, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'Zebra', 'depth' => 2, 'path_string' => '/16/201/', 'modified' => 1363263046, 'remote_id' => 'kinds-201', 'main_language_id' => 4, 'language_mask' => 12],
        // In two languages, always available
        ['id' => 202, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'always', 'depth' => 2, 'path_string' => '/16/202/', 'modified' => 1363263046, 'remote_id' => 'kinds-202', 'main_language_id' => 2, 'language_mask' => 7],
        // Its keyword is not published
        ['id' => 203, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'draft', 'depth' => 2, 'path_string' => '/16/203/', 'modified' => 1363263046, 'remote_id' => 'kinds-203', 'main_language_id' => 2, 'language_mask' => 2],
        // Without any keyword
        ['id' => 204, 'parent_id' => 16, 'main_tag_id' => 0, 'keyword' => 'nothing', 'depth' => 2, 'path_string' => '/16/204/', 'modified' => 1363263046, 'remote_id' => 'kinds-204', 'main_language_id' => 2, 'language_mask' => 3],
        ['id' => 205, 'parent_id' => 201, 'main_tag_id' => 0, 'keyword' => '100% sure (really)', 'depth' => 3, 'path_string' => '/16/201/205/', 'modified' => 1363263046, 'remote_id' => 'kinds-205', 'main_language_id' => 2, 'language_mask' => 2],
        // Synonyms, one of them only in German
        ['id' => 206, 'parent_id' => 0, 'main_tag_id' => 16, 'keyword' => 'unterwegs', 'depth' => 1, 'path_string' => '/206/', 'modified' => 1363263046, 'remote_id' => 'kinds-206', 'main_language_id' => 4, 'language_mask' => 4],
        ['id' => 207, 'parent_id' => 0, 'main_tag_id' => 16, 'keyword' => 'handy', 'depth' => 1, 'path_string' => '/207/', 'modified' => 1363263046, 'remote_id' => 'kinds-207', 'main_language_id' => 4, 'language_mask' => 5],
        // The same keyword as tag 40 and 51, always available
        ['id' => 208, 'parent_id' => 201, 'main_tag_id' => 0, 'keyword' => 'eztags', 'depth' => 3, 'path_string' => '/16/201/208/', 'modified' => 1363263046, 'remote_id' => 'kinds-208', 'main_language_id' => 2, 'language_mask' => 3],
    ],
    'eztags_keyword' => [
        ['keyword_id' => 201, 'language_id' => 4, 'keyword' => 'Zebra', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 201, 'language_id' => 8, 'keyword' => 'zebra', 'locale' => 'eng-GB', 'status' => 1],
        ['keyword_id' => 202, 'language_id' => 3, 'keyword' => 'always', 'locale' => 'eng-US', 'status' => 1],
        ['keyword_id' => 202, 'language_id' => 4, 'keyword' => 'immer', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 203, 'language_id' => 2, 'keyword' => 'draft', 'locale' => 'eng-US', 'status' => 0],
        ['keyword_id' => 205, 'language_id' => 2, 'keyword' => '100% sure (really)', 'locale' => 'eng-US', 'status' => 1],
        ['keyword_id' => 206, 'language_id' => 4, 'keyword' => 'unterwegs', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 207, 'language_id' => 5, 'keyword' => 'handy', 'locale' => 'ger-DE', 'status' => 1],
        ['keyword_id' => 208, 'language_id' => 3, 'keyword' => 'eztags', 'locale' => 'eng-US', 'status' => 1],
    ],
    'eztags_attribute_link' => [
        // Next to tag 16 in one field, and alone in another
        ['id' => 2001, 'keyword_id' => 201, 'objectattribute_id' => 142, 'objectattribute_version' => 1, 'object_id' => 57, 'priority' => 2],
        ['id' => 2002, 'keyword_id' => 201, 'objectattribute_id' => 142, 'objectattribute_version' => 2, 'object_id' => 57, 'priority' => 0],
        ['id' => 2003, 'keyword_id' => 202, 'objectattribute_id' => 142, 'objectattribute_version' => 1, 'object_id' => 57, 'priority' => 3],
        ['id' => 2004, 'keyword_id' => 205, 'objectattribute_id' => 942, 'objectattribute_version' => 1, 'object_id' => 62, 'priority' => 0],
    ],
];
