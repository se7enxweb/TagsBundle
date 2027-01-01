<?php

declare(strict_types=1);

/**
 * Opens pages of the separate administration of tags, at least one of each controller, in a project without the Netgen
 * Admin UI bundle. Run in the folder of the project.
 */

use App\Kernel;
use Ibexa\Core\MVC\Symfony\Security\User;
use Ibexa\Core\Repository\Values\User\UserReference;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

require getcwd() . '/vendor/autoload.php';

(new Dotenv())->bootEnv(getcwd() . '/.env');
$kernel = new Kernel('prod', false);
$kernel->boot();
$container = $kernel->getContainer();
$repository = $container->get('test.repository');
$tags = $container->get('test.tags');
$repository->getPermissionResolver()->setCurrentUserReference(new UserReference(14));
$user = $repository->getUserService()->loadUser(14);

$signIn = static function () use ($kernel, $container, $repository, $user): void {
    // After a request, this resets the services and with them the user
    $kernel->boot();
    $repository->getPermissionResolver()->setCurrentUserReference($user);
    // The firewall looks at main requests only, so the requests below keep this user
    $container->get('test.token_storage')->setToken(new UsernamePasswordToken(new User($user, ['ROLE_USER']), 'main', ['ROLE_USER']));
};
$signIn();

$create = $tags->newTagCreateStruct(0, 'eng-GB');
$create->setKeyword(uniqid('Page ', false));
$tag = $tags->createTag($create);

$session = new Session(new MockArraySessionStorage());
$opened = 0;

$pages = [
    'tag' => [
        ['netgen_tags_admin_tag_show', ['tagId' => 0]],
        ['netgen_tags_admin_tag_show', ['tagId' => $tag->id]],
        ['netgen_tags_admin_tag_add', ['parentId' => 0, 'languageCode' => 'eng-GB']],
        ['netgen_tags_admin_tag_update', ['tagId' => $tag->id, 'languageCode' => 'eng-GB']],
        ['netgen_tags_admin_tag_delete', ['tagId' => $tag->id]],
    ],
    'related_content' => [['netgen_tags_admin_tag_related_content', ['tagId' => $tag->id]]],
    'synonym' => [['netgen_tags_admin_synonym_add', ['mainTagId' => $tag->id, 'languageCode' => 'eng-GB']]],
    'tree' => [['netgen_tags_admin_tree_get_children', ['tagId' => 0, 'isRoot' => 'true']]],
    'field' => [['netgen_tags_admin_field_autocomplete', ['searchString' => 'Page', 'subTreeLimit' => 0, 'hideRootTag' => 0, 'locale' => 'eng-GB']]],
    'access' => [['netgen_tags_admin_access_add_tags', []]],
];

foreach ($pages as $controller => $routes) {
    foreach ($routes as [$route, $parameters]) {
        $signIn();
        $request = Request::create($container->get('router')->generate($route, $parameters));
        $request->setSession($session);

        try {
            $response = $kernel->handle($request, HttpKernelInterface::SUB_REQUEST, false);
            $json = strpos((string) $response->headers->get('Content-Type'), 'json') !== false;
            $ok = $response->getStatusCode() === 200
                && strpos((string) $request->attributes->get('_controller'), 'netgen_tags.admin.controller.' . $controller . '::') === 0
                && ($json || strpos((string) $response->getContent(), '<div class="ng-tags-logo">') !== false);
            $problem = $response->getStatusCode() . ' ' . $request->attributes->get('_controller');
        } catch (Throwable $e) {
            $ok = false;
            $problem = get_class($e) . ': ' . $e->getMessage();
        }

        $opened += $ok ? 1 : 0;
        echo $ok ? 'ok ' : 'FAILED ', $route, ' ', $request->getPathInfo(), $ok ? '' : ' ' . $problem, "\n";
    }
}

$signIn();
$tags->deleteTag($tag);

echo $opened, " of 10 pages opened\n";

exit($opened === 10 ? 0 : 1);
