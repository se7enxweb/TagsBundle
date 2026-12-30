<?php

declare(strict_types=1);

/*
 * Runs in the directory of an Exponential installation, with its kernel and its extension eztags. Reads a list of
 * operations from the standard input, [[name, arguments], ...], and prints the list of their results as JSON after the
 * word RESULT.
 *
 * "step" is a step of the migrations of Exponential: https://github.com/se7enxweb/exponential, kernel/classes/migration
 */

require_once 'autoload.php';

$script = eZScript::instance([
    'description' => 'The Exponential side of the tests of tags in a shared database',
    'use-session' => false,
    'use-modules' => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

$getIds = static function (array $items): array {
    $ids = array_map(static fn (object $item): int => (int) $item->attribute('id'), $items);
    sort($ids);

    return $ids;
};

$operations = [
    'configuration' => static fn (): array => [
        'engine' => eZDB::instance()->databaseName(),
        'has_eztags' => class_exists('eZTagsObject'),
    ],

    'step' => static function (string $class, array $step): array {
        $type = new $class();
        foreach ($type->schema()['keys'] as $key => $description) {
            if (isset($description['default']) && in_array($step['mode'], $description['modes'] ?? [$step['mode']], true)) {
                $step += [$key => $description['default']];
            }
        }
        $errors = $type->validate($step);
        if ($errors) {
            throw new RuntimeException(implode('; ', $errors));
        }

        return $type->apply($step, null)['values'];
    },

    'tag' => static function (int $id) use ($getIds): ?array {
        $tag = eZTagsObject::fetchWithMainTranslation($id);
        if (!$tag instanceof eZTagsObject) {
            return null;
        }
        $keywords = [];
        foreach ($tag->getTranslations() as $translation) {
            $keywords[$translation->attribute('locale')] = $translation->attribute('keyword');
        }
        ksort($keywords);

        return [
            'keyword' => $tag->attribute('keyword'),
            'keywords' => $keywords,
            'main_language' => $tag->getMainTranslation()->attribute('locale'),
            'always_available' => $tag->isAlwaysAvailable(),
            'parent' => (int) $tag->attribute('parent_id'),
            'main_tag' => (int) $tag->attribute('main_tag_id'),
            'depth' => (int) $tag->attribute('depth'),
            'path' => $tag->attribute('path_string'),
            'remote_id' => $tag->attribute('remote_id'),
            'children' => $getIds(eZTagsObject::fetchByParentID($id, 0, null, true)),
            'synonyms' => $getIds($tag->getSynonyms(true)),
            'objects' => $getIds($tag->getRelatedObjects()),
            'object_count' => $tag->getRelatedObjectsCount(),
        ];
    },

    'field' => static function (int $contentId, string $identifier): array {
        eZContentObject::clearCache();
        $tags = eZContentObject::fetch($contentId)->dataMap()[$identifier]->content();

        return [
            'ids' => array_map('intval', array_filter(explode('|#', $tags->attribute('id_string')))),
            'keywords' => array_filter(explode('|#', $tags->attribute('keyword_string'))),
        ];
    },
];

$results = [];

try {
    $user = eZUser::fetchByName('admin');
    eZUser::setCurrentlyLoggedInUser($user, $user->attribute('contentobject_id'));
    foreach (json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR) as [$name, $arguments]) {
        $results[] = $operations[$name](...$arguments);
    }
} catch (Throwable $e) {
    // Exponential itself shows a general message only
    fwrite(STDERR, (string) $e);
    $script->shutdown(1);
}

echo "\nRESULT", json_encode($results, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";
$script->shutdown(0);
