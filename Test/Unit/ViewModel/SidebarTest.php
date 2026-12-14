<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Test\Unit\ViewModel;

use Magebit\Documentation\Api\DocumentationTreeInterface;
use Magebit\Documentation\Api\PathResolverInterface;
use Magebit\Documentation\Model\CurrentPage;
use Magebit\Documentation\Model\Data\Category;
use Magebit\Documentation\Model\Data\ModuleDocs;
use Magebit\Documentation\Model\Data\Page;
use Magebit\Documentation\Model\Data\Section;
use Magebit\Documentation\Model\Markdown\UrlBuilder;
use Magebit\Documentation\Model\Path\SectionPath;
use Magebit\Documentation\ViewModel\Sidebar;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

class SidebarTest extends TestCase
{
    public function testHandsTheTreeStraightToTheTemplate(): void
    {
        $tree = $this->tree();

        $this->assertSame($tree->get(), $this->sidebar([], $tree)->getTree());
    }

    public function testHasNoCurrentAndNoActivePageWhenThereIsNoDocumentation(): void
    {
        $empty = $this->createMock(DocumentationTreeInterface::class);
        $empty->method('get')->willReturn([]);
        $empty->method('getFirst')->willReturn(null);

        $sidebar = $this->sidebar([], $empty);

        $this->assertSame([], $sidebar->getTree());
        $this->assertNull($sidebar->getCurrent());
        $this->assertFalse($sidebar->isActive('Vendor_A', 'Guide', 'intro.md'));
    }

    public function testOnlySingleFilesOpenDirectlyEvenWhenAFolderHasOnePage(): void
    {
        $sidebar = new Sidebar(
            $this->createStub(DocumentationTreeInterface::class),
            $this->createStub(CurrentPage::class),
            $this->createStub(UrlBuilder::class),
            new SectionPath($this->createStub(PathResolverInterface::class))
        );
        $root = new Category('', 100, [new Page('README.md', 'README.md', 'Overview', 100, true)], []);

        $this->assertTrue($sidebar->isSingleFile(new Section('Overview', 'Docs/README.md', null, 10, $root, false)));
        $this->assertTrue($sidebar->isSingleFile(new Section('Changes', 'CHANGELOG.md', null, 20, $root, true)));
        $this->assertFalse($sidebar->isSingleFile(new Section('Guide', 'Docs', null, 30, $root, false)));
    }

    public function testBuildsThePageUrlOfATreeEntry(): void
    {
        $this->assertSame(
            'https://admin/doc?module=Vendor_A&section=Guide&path=advanced%2Fapi.md',
            $this->sidebar()->getPageUrl('Vendor_A', 'Guide', 'advanced/api.md')
        );
    }

    public function testMarksOnlyTheRequestedPageAsActive(): void
    {
        $sidebar = $this->sidebar(['module' => 'Vendor_A', 'section' => 'Guide', 'path' => 'usage.md']);

        $this->assertTrue($sidebar->isActive('Vendor_A', 'Guide', 'usage.md'));
        $this->assertFalse($sidebar->isActive('Vendor_A', 'Guide', 'intro.md'));
        $this->assertFalse($sidebar->isActive('Vendor_A', 'Manual', 'usage.md'));
        $this->assertFalse($sidebar->isActive('Vendor_B', 'Guide', 'usage.md'));
    }

    public function testMarksTheFirstPageAsActiveWhenTheRequestNamesNone(): void
    {
        $sidebar = $this->sidebar();

        $this->assertTrue($sidebar->isActive('Vendor_A', 'Guide', 'intro.md'));
        $this->assertFalse($sidebar->isActive('Vendor_A', 'Guide', 'usage.md'));
    }

    public function testReportsTheCurrentPage(): void
    {
        $current = $this->sidebar(['module' => 'Vendor_A', 'section' => 'Guide', 'path' => 'usage.md'])->getCurrent();

        $this->assertSame(['module' => 'Vendor_A', 'section' => 'Guide', 'path' => 'usage.md'], $current);
    }

    /**
     * @param array<string, string> $params
     * @param DocumentationTreeInterface|null $tree
     * @return Sidebar
     */
    private function sidebar(array $params = [], ?DocumentationTreeInterface $tree = null): Sidebar
    {
        $tree ??= $this->tree();

        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            fn ($key, $default = null) => $params[$key] ?? $default
        );

        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            function (string $route, ?array $params = null): string {
                $query = $params['_query'] ?? [];

                return 'https://admin/doc?' . http_build_query(is_array($query) ? $query : []);
            }
        );

        return new Sidebar(
            $tree,
            new CurrentPage($request, $tree),
            new UrlBuilder($url),
            new SectionPath($this->createStub(PathResolverInterface::class))
        );
    }

    /**
     * @return DocumentationTreeInterface
     */
    private function tree(): DocumentationTreeInterface
    {
        $intro = new Page('intro.md', 'intro.md', 'Intro', 10, true);
        $usage = new Page('usage.md', 'usage.md', 'Usage', 20, false);
        $section = new Section('Guide', 'Vendor_A::Docs', null, 10, new Category('', 0, [$intro, $usage], []), false);
        $module = new ModuleDocs('Vendor_A', 'Vendor A', null, 10, [$section]);

        $tree = $this->createMock(DocumentationTreeInterface::class);
        $tree->method('get')->willReturn(['Vendor_A' => $module]);
        $tree->method('getFirst')->willReturn(['module' => $module, 'section' => $section, 'page' => $intro]);

        return $tree;
    }
}
