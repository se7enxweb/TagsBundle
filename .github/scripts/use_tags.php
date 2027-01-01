<?php

declare(strict_types=1);

/**
 * Uses tags with the container that a project has already built. Run in the folder of the project.
 */

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Netgen\TagsBundle\API\Repository\Values\Content\Query\Criterion\TagKeyword;
use Symfony\Component\Dotenv\Dotenv;

require getcwd() . '/vendor/autoload.php';

(new Dotenv())->bootEnv(getcwd() . '/.env');
$kernel = new Kernel('prod', false);
$kernel->boot();
$repository = $kernel->getContainer()->get('test.repository');
$tags = $kernel->getContainer()->get('test.tags');
$repository->getPermissionResolver()->setCurrentUserReference($repository->getUserService()->loadUser(14));

$check = static function (string $name, $expected, $found): void {
    if ($expected !== $found) {
        fwrite(STDERR, $name . ': ' . var_export($found, true) . ' instead of ' . var_export($expected, true) . "\n");

        exit(1);
    }

    echo 'ok ', $name, "\n";
};

$word = uniqid('Über ', false);
$create = $tags->newTagCreateStruct(0, 'eng-GB');
$create->setKeyword($word);
$parent = $tags->createTag($create);
$create = $tags->newTagCreateStruct($parent->id, 'eng-GB');
$create->setKeyword('child');
$child = $tags->createTag($create);

$check('path', [$parent->id, $child->id], $tags->loadTag($child->id)->path);
$check('address', $child->id, $tags->loadTagByUrl($word . '/child', ['eng-GB'])->id);

$update = $tags->newTagUpdateStruct();
$update->setKeyword($word . ' 2', 'eng-GB');
$check('update', $word . ' 2', $tags->updateTag($child, $update)->getKeyword('eng-GB'));
$check('keyword', 1, $tags->getTagsByKeywordCount($word . ' 2', 'eng-GB'));

$query = new Query(['filter' => new TagKeyword(Operator::EQ, $word . ' 2')]);
$check('search', 0, $repository->getSearchService()->findContent($query)->totalCount);

$tags->deleteTag($tags->loadTag($parent->id));
$check('delete', 0, $tags->getTagsByKeywordCount($word . ' 2', 'eng-GB'));
