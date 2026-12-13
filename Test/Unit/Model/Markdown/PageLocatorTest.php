<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Test\Unit\Model\Markdown;

use Magebit\Documentation\Api\DocumentationTreeInterface;
use Magebit\Documentation\Model\Data\Category;
use Magebit\Documentation\Model\Data\ModuleDocs;
use Magebit\Documentation\Model\Data\Section;
use Magebit\Documentation\Model\Markdown\PageLocator;
use Magebit\Documentation\Model\Markdown\PathNormalizer;
use Magebit\Documentation\Model\Path\Resolver;
use Magebit\Documentation\Model\Path\SectionPath;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;

class PageLocatorTest extends TestCase
{
    /**
     * @var string
     */
    private string $root;

    /**
     * @var PageLocator
     */
    private PageLocator $locator;

    protected function setUp(): void
    {
        $this->root = (string)realpath(sys_get_temp_dir()) . '/magedoc-' . uniqid('', true);
        foreach (['docs/manuals/orders', 'docs/manuals/orders/deep', 'docs/manuals/privacy', 'docs/other'] as $dir) {
            mkdir($this->root . '/' . $dir, 0777, true);
        }
        foreach (['README.md', 'orders/README.md', 'orders/returns.md', 'privacy/cookies.md'] as $file) {
            file_put_contents($this->root . '/docs/manuals/' . $file, "# Page\n");
        }

        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);
        $resolver = new Resolver($this->createMock(ComponentRegistrarInterface::class), new File(), $directoryList);

        $sections = [
            $this->section('Overview', 'docs::manuals/README.md'),
            $this->section('Orders', 'docs::manuals/orders'),
            $this->section('Deep orders', 'docs::manuals/orders/deep'),
            $this->section('Privacy', 'docs::manuals/privacy'),
        ];
        $tree = $this->createMock(DocumentationTreeInterface::class);
        $tree->method('get')->willReturn([
            'UserManual' => new ModuleDocs('UserManual', 'User Manual', null, 10, $sections),
        ]);
        $tree->method('getSection')->willReturnCallback(
            static function (string $module, string $name) use ($sections): ?Section {
                foreach ($sections as $section) {
                    if ($module === 'UserManual' && $section->getName() === $name) {
                        return $section;
                    }
                }

                return null;
            }
        );

        $this->locator = new PageLocator($tree, new SectionPath($resolver), new PathNormalizer());
    }

    protected function tearDown(): void
    {
        // phpcs:ignore Magento2.Security.InsecureFunction
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAOneFileSectionLinksIntoAFolderSection(): void
    {
        $this->assertSame(
            ['module' => 'UserManual', 'section' => 'Orders', 'path' => 'README.md'],
            $this->locator->locate('UserManual', 'Overview', 'README.md', 'orders/README.md')
        );
    }

    public function testAFolderPageLinksUpToAOneFileSection(): void
    {
        $this->assertSame(
            ['module' => 'UserManual', 'section' => 'Overview', 'path' => 'README.md'],
            $this->locator->locate('UserManual', 'Orders', 'returns.md', '../README.md')
        );
    }

    public function testAFolderPageLinksIntoASiblingFolderSection(): void
    {
        $this->assertSame(
            ['module' => 'UserManual', 'section' => 'Privacy', 'path' => 'cookies.md'],
            $this->locator->locate('UserManual', 'Orders', 'returns.md', '../privacy/cookies.md')
        );
    }

    public function testATargetInsideTheCurrentSectionIsLeftToTheCaller(): void
    {
        $this->assertNull($this->locator->locate('UserManual', 'Orders', 'returns.md', 'README.md'));
        $this->assertNull($this->locator->locate('UserManual', 'Overview', 'README.md', 'README.md'));
    }

    public function testTheDeepestSectionHoldingTheTargetWins(): void
    {
        $this->assertSame(
            ['module' => 'UserManual', 'section' => 'Deep orders', 'path' => 'notes.md'],
            $this->locator->locate('UserManual', 'Privacy', 'cookies.md', '../orders/deep/notes.md')
        );
    }

    public function testATargetNoSectionHoldsIsLeftToTheCaller(): void
    {
        $this->assertNull($this->locator->locate('UserManual', 'Orders', 'returns.md', '../../other/page.md'));
        $this->assertNull($this->locator->locate('UserManual', 'Orders', 'returns.md', '../../../../../etc/x.md'));
    }

    public function testAnUnknownCurrentSectionIsLeftToTheCaller(): void
    {
        $this->assertNull($this->locator->locate('UserManual', 'Missing', 'a.md', '../privacy/cookies.md'));
    }

    /**
     * @param string $name
     * @param string $path
     * @return Section
     */
    private function section(string $name, string $path): Section
    {
        return new Section($name, $path, null, 100, new Category('', 100, [], []), false);
    }
}
