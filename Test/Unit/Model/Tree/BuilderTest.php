<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Test\Unit\Model\Tree;

use Magebit\Documentation\Api\Data\ModuleDocsInterface;
use Magebit\Documentation\Api\DirectoryScannerInterface;
use Magebit\Documentation\Api\PathResolverInterface;
use Magebit\Documentation\Model\Config\Converter;
use Magebit\Documentation\Model\Config\Data as ConfigData;
use Magebit\Documentation\Model\Data\Category;
use Magebit\Documentation\Model\Data\Page;
use Magebit\Documentation\Model\Path\Resolver;
use Magebit\Documentation\Model\Path\SectionPath;
use Magebit\Documentation\Model\Tree\Builder;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type DocModule from Converter
 * @phpstan-import-type DocSection from Converter
 */
class BuilderTest extends TestCase
{
    public function testOrdersModulesAndSectionsBySortOrder(): void
    {
        $tree = $this->build([
            'Vendor_B' => $this->moduleConfig('B', 20, [
                $this->sectionConfig('Second', 'Docs/Second', 20),
                $this->sectionConfig('First', 'Docs/First', 10),
            ]),
            'Vendor_A' => $this->moduleConfig('A', 10, [$this->sectionConfig('Guide', 'Docs', 100)]),
        ]);

        $this->assertSame(['Vendor_A', 'Vendor_B'], array_keys($tree));
        $this->assertSame(
            ['First', 'Second'],
            array_map(static fn ($section) => $section->getName(), $tree['Vendor_B']->getSections())
        );
    }

    public function testBreaksSortOrderTiesByTitleAndNameIgnoringLetterCase(): void
    {
        $tree = $this->build([
            'Vendor_B' => $this->moduleConfig('Beta', 10, [
                $this->sectionConfig('Zebra', 'Docs/Z', 100),
                $this->sectionConfig('apple', 'Docs/A', 100),
            ]),
            'Vendor_A' => $this->moduleConfig('alpha', 10, [$this->sectionConfig('Guide', 'Docs', 100)]),
        ]);

        $this->assertSame(['Vendor_A', 'Vendor_B'], array_keys($tree));
        $this->assertSame(
            ['apple', 'Zebra'],
            array_map(static fn ($section) => $section->getName(), $tree['Vendor_B']->getSections())
        );
    }

    public function testDropsSectionsWhosePathDoesNotResolve(): void
    {
        $tree = $this->build(
            ['Vendor_A' => $this->moduleConfig('A', 10, [$this->sectionConfig('Guide', 'Missing', 100)])],
            resolves: false
        );

        $this->assertSame([], $tree);
    }

    public function testDropsSectionsThatScanEmpty(): void
    {
        $tree = $this->build(
            ['Vendor_A' => $this->moduleConfig('A', 10, [$this->sectionConfig('Guide', 'Docs', 100)])],
            empty: true
        );

        $this->assertSame([], $tree);
    }

    public function testPassesABlankTitleThroughForModuleDocsToFallBackOn(): void
    {
        $tree = $this->build(
            ['Vendor_A' => $this->moduleConfig('', 10, [$this->sectionConfig('Guide', 'Docs', 100)])]
        );

        $this->assertSame('Vendor_A', $tree['Vendor_A']->getTitle());
    }

    public function testSortsAChangelogAgainstDocumentationSectionsByItsOwnSortOrder(): void
    {
        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->method('resolveSectionRoot')->willReturn('/abs/path');
        $resolver->method('resolveChangelogFile')
            ->willReturn(['path' => '/abs/path/docs/CHANGELOG.md', 'fileName' => 'CHANGELOG.md']);

        $sections = $this->builder(
            ['Vendor_A' => $this->moduleConfig('A', 10, [
                $this->sectionConfig('Guide', 'Docs', 10),
                $this->changelogConfig('Changelog', 5),
            ])],
            $resolver,
            $this->scanner()
        )->build()['Vendor_A']->getSections();

        $this->assertSame(
            ['Changelog', 'Guide'],
            array_map(static fn ($section) => $section->getName(), $sections)
        );
    }

    public function testKeepsTheSectionsOfAModuleWhoseOtherSectionIsDropped(): void
    {
        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->method('resolveSectionRoot')->willReturnCallback(
            static fn (string $module, string $path): ?string => $path === 'Missing' ? null : '/abs/path'
        );

        $sections = $this->builder(
            ['Vendor_A' => $this->moduleConfig('A', 10, [
                $this->sectionConfig('Gone', 'Missing', 10),
                $this->sectionConfig('Guide', 'Docs', 20),
            ])],
            $resolver,
            $this->scanner()
        )->build()['Vendor_A']->getSections();

        $this->assertSame(
            ['Guide'],
            array_map(static fn ($section) => $section->getName(), $sections)
        );
    }

    public function testBuildsASingleDocumentationPageWithoutMarkingItAsAChangelog(): void
    {
        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->expects($this->never())->method('resolveSectionRoot');
        $resolver->expects($this->once())->method('resolveChangelogFile')
            ->with('Vendor_A', 'Docs/Start.MD')
            ->willReturn(['path' => '/abs/Docs/Start.MD', 'fileName' => 'Start.MD']);
        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->expects($this->never())->method('scan');

        $config = $this->sectionConfig('Overview', 'Docs/Start.MD', 10);
        $tree = $this->builder(['Vendor_A' => $this->moduleConfig('A', 10, [$config])], $resolver, $scanner)->build();
        $section = $tree['Vendor_A']->getSections()[0];

        $this->assertFalse($section->isChangelog());
        $this->assertSame('Overview', $section->getRoot()->getPages()[0]->getTitle());
        $this->assertSame('Start.MD', $section->getRoot()->getPages()[0]->getRelativePath());
    }

    public function testBuildsAChangelogFromASingleFileWithoutScanning(): void
    {
        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->expects($this->never())->method('resolveSectionRoot');
        $resolver->expects($this->once())
            ->method('resolveChangelogFile')
            ->with('Vendor_A', 'docs/CHANGELOG.md')
            ->willReturn(['path' => '/abs/path/docs/CHANGELOG.md', 'fileName' => 'CHANGELOG.md']);

        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->expects($this->never())->method('scan');

        $sections = $this->builder(
            ['Vendor_A' => $this->moduleConfig('A', 10, [$this->changelogConfig('Release notes')])],
            $resolver,
            $scanner
        )->build()['Vendor_A']->getSections();

        $this->assertTrue($sections[0]->isChangelog());
        $this->assertSame('docs/CHANGELOG.md', $sections[0]->getPath());

        $pages = $sections[0]->getRoot()->getPages();
        $this->assertCount(1, $pages);
        $this->assertSame('CHANGELOG.md', $pages[0]->getRelativePath());
        $this->assertSame('CHANGELOG.md', $pages[0]->getFileName());
        $this->assertSame('Release notes', $pages[0]->getTitle());
    }

    public function testDropsAChangelogWhoseFileDoesNotResolve(): void
    {
        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->method('resolveChangelogFile')->willReturn(null);

        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->expects($this->never())->method('scan');

        $tree = $this->builder(
            ['Vendor_A' => $this->moduleConfig('A', 10, [$this->changelogConfig('Changelog')])],
            $resolver,
            $scanner
        )->build();

        $this->assertSame([], $tree);
    }

    public function testDropsAProjectSectionWhoseFolderIsMissingAndKeepsTheOthers(): void
    {
        [$resolver, $root] = $this->projectResolver();
        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->method('scan')->willReturn(new Category('', 100, [new Page('a.md', 'a.md', 'A', 1, false)], []));

        try {
            $tree = $this->builder(
                ['ProjectGuide' => $this->moduleConfig('Project Guide', 10, [
                    $this->sectionConfig('Guide', 'docs::manuals', 10),
                    $this->sectionConfig('Old', 'docs::missing', 20),
                ])],
                $resolver,
                $scanner
            )->build();
        } finally {
            // phpcs:ignore Magento2.Security.InsecureFunction
            exec('rm -rf ' . escapeshellarg($root));
        }

        $this->assertSame(['Guide'], array_map(
            static fn ($section): string => $section->getName(),
            $tree['ProjectGuide']->getSections()
        ));
    }

    /**
     * @param array<string, DocModule> $config
     * @param bool $resolves
     * @param bool $empty
     * @return array<string, ModuleDocsInterface>
     */
    private function build(array $config, bool $resolves = true, bool $empty = false): array
    {
        $configData = $this->createStub(ConfigData::class);
        $configData->method('get')->willReturn($config);

        $resolver = $this->createMock(PathResolverInterface::class);
        $resolver->method('resolveSectionRoot')->willReturn($resolves ? '/abs/path' : null);

        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->method('scan')->willReturn(
            $empty
                ? new Category('', 100, [], [])
                : new Category('', 100, [new Page('a.md', 'a.md', 'A', 1, false)], [])
        );

        return (new Builder($configData, new SectionPath($resolver), $scanner))->build();
    }

    /**
     * @param array<string, DocModule> $config
     * @param PathResolverInterface $resolver
     * @param DirectoryScannerInterface $scanner
     * @return Builder
     */
    private function builder(
        array $config,
        PathResolverInterface $resolver,
        DirectoryScannerInterface $scanner
    ): Builder {
        $configData = $this->createStub(ConfigData::class);
        $configData->method('get')->willReturn($config);

        return new Builder($configData, new SectionPath($resolver), $scanner);
    }

    /**
     * @param string $title
     * @param int $sortOrder
     * @param list<DocSection> $sections
     * @return DocModule
     */
    private function moduleConfig(string $title, int $sortOrder, array $sections): array
    {
        return ['title' => $title, 'sortOrder' => $sortOrder, 'icon' => null, 'sections' => $sections];
    }

    /**
     * @param string $name
     * @param string $path
     * @param int $sortOrder
     * @return DocSection
     */
    private function sectionConfig(string $name, string $path, int $sortOrder): array
    {
        return [
            'name' => $name,
            'path' => $path,
            'acl' => null,
            'sortOrder' => $sortOrder,
            'isChangelog' => false,
        ];
    }

    /**
     * @param string $name
     * @param int $sortOrder
     * @return DocSection
     */
    private function changelogConfig(string $name, int $sortOrder = 1000): array
    {
        return [
            'name' => $name,
            'path' => 'docs/CHANGELOG.md',
            'acl' => null,
            'sortOrder' => $sortOrder,
            'isChangelog' => true,
        ];
    }

    /**
     * A scanner that always finds one page.
     *
     * @return DirectoryScannerInterface
     */
    private function scanner(): DirectoryScannerInterface
    {
        $scanner = $this->createMock(DirectoryScannerInterface::class);
        $scanner->method('scan')->willReturn(new Category('', 100, [new Page('a.md', 'a.md', 'A', 1, false)], []));

        return $scanner;
    }

    /**
     * A real resolver whose Magento root holds docs/manuals and no module.
     *
     * @return array{Resolver, string} The resolver and the temporary root to remove afterwards
     */
    private function projectResolver(): array
    {
        $root = (string)realpath(sys_get_temp_dir()) . '/magedoc-' . uniqid('', true);
        mkdir($root . '/docs/manuals', 0777, true);

        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($root);

        return [new Resolver($this->createMock(ComponentRegistrarInterface::class), new File(), $directoryList), $root];
    }
}
