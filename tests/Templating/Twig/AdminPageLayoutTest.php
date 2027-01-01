<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Templating\Twig;

use FilesystemIterator;
use Netgen\TagsBundle\Templating\Twig\Extension\NetgenTagsExtension;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bridge\Twig\Extension\AssetExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Asset\Package;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

use function file_get_contents;
use function mb_strlen;
use function mb_substr;
use function preg_match_all;
use function str_replace;
use function str_starts_with;

final class AdminPageLayoutTest extends TestCase
{
    private const VIEWS = __DIR__ . '/../../../bundle/Resources/views/';

    /**
     * The pages that only work with the Netgen Admin UI bundle.
     */
    private const NETGEN_ADMIN_UI = 'admin/netgen_admin_ui/';

    public function testDefaultLayoutNeedsNoOtherBundle(): void
    {
        $settings = Yaml::parseFile(__DIR__ . '/../../../bundle/Resources/config/default_settings.yaml');
        $layout = str_replace('@@', '@', $settings['parameters']['netgen_tags.default.admin.pagelayout']);

        $page = $this->createTwig()->render('page.html.twig', ['layout' => $layout]);

        self::assertStringContainsString('The page', $page);
        self::assertStringContainsString('class="tags-tree"', $page);
        self::assertStringContainsString('class="ng-tags-logo"', $page);
        self::assertStringContainsString('bundles/netgentags/admin/css/style.css', $page);
    }

    public function testLayoutForNetgenAdminUiCanBeChosen(): void
    {
        $twig = $this->createTwig(['@NetgenAdminUI/pagelayout.html.twig' => '{% block pagelayout_content %}{% endblock %}']);
        $layout = $twig->load('@NetgenTags/' . self::NETGEN_ADMIN_UI . 'pagelayout.html.twig');

        self::assertTrue($layout->hasBlock('pagelayout_content'));
        self::assertTrue($layout->hasBlock('pre_content'));
    }

    public function testTemplatesNeedNoOtherBundle(): void
    {
        $others = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::VIEWS, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $template = mb_substr($file->getPathname(), mb_strlen(self::VIEWS));
            if (str_starts_with($template, self::NETGEN_ADMIN_UI)) {
                continue;
            }

            // Ibexa Admin UI is a requirement of this bundle, and its templates are found through the design
            preg_match_all(
                '~["\']@!?(?!NetgenTags/|ibexadesign/)[\w-]+/|["\']design:|\bnetgen_admin_ui\.|\bbundles/(?!netgentags/)\w+~',
                (string) file_get_contents($file->getPathname()),
                $found,
            );

            if ($found[0] !== []) {
                $others[$template] = $found[0];
            }
        }

        self::assertSame([], $others);
    }

    /**
     * @param array<string, string> $templates
     */
    private function createTwig(array $templates = []): Environment
    {
        $views = new FilesystemLoader();
        $views->addPath(self::VIEWS, 'NetgenTags');

        $templates['page.html.twig'] = '{% extends layout %}{% block content %}The page{% endblock %}';
        $twig = new Environment(new ChainLoader([$views, new ArrayLoader($templates)]), ['strict_variables' => true]);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);

        $twig->addExtension(new RoutingExtension($urlGenerator));
        $twig->addExtension(new AssetExtension(new Packages(new Package(new EmptyVersionStrategy()))));
        $twig->addExtension(new TranslationExtension());
        $twig->addExtension(new NetgenTagsExtension());

        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/tags/admin'));
        $app = new AppVariable();
        $app->setRequestStack($requestStack);
        $twig->addGlobal('app', $app);

        return $twig;
    }
}
