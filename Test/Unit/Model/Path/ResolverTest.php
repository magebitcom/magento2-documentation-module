<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Test\Unit\Model\Path;

use Magebit\Documentation\Model\Path\Resolver;
use Magebit\Documentation\Model\Path\SectionPath;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;

class ResolverTest extends TestCase
{
    /**
     * @var string
     */
    private string $root;

    /**
     * @var Resolver
     */
    private Resolver $resolver;

    /**
     * @var SectionPath
     */
    private SectionPath $sectionPath;

    protected function setUp(): void
    {
        $this->root = (string)realpath(sys_get_temp_dir()) . '/magedoc-' . uniqid('', true);

        mkdir($this->root . '/Vendor_A/Docs/advanced', 0777, true);
        mkdir($this->root . '/Vendor_B/Docs', 0777, true);
        mkdir($this->root . '/Vendor_AOther/Docs', 0777, true);
        file_put_contents($this->root . '/Vendor_A/Docs/intro.md', '# Intro');
        file_put_contents($this->root . '/Vendor_A/Docs/advanced/api.md', '# Api');
        file_put_contents($this->root . '/Vendor_A/secret.env', 'KEY=1');
        file_put_contents($this->root . '/Vendor_A/CHANGELOG.md', '# A changes');
        file_put_contents($this->root . '/Vendor_B/Docs/guide.md', '# Guide');
        file_put_contents($this->root . '/Vendor_B/Docs/CHANGELOG.md', '# B changes');
        file_put_contents($this->root . '/Vendor_AOther/Docs/other.md', '# Other');
        mkdir($this->root . '/Vendor_A/Docs/v1.2');
        file_put_contents($this->root . '/Vendor_A/Docs/v1.2/README', 'no extension');

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => $type === ComponentRegistrar::MODULE
                && is_dir($this->root . '/' . $name)
                    ? $this->root . '/' . $name
                    : null
        );

        mkdir($this->root . '/project/docs/manuals/images', 0777, true);
        mkdir($this->root . '/project/app/etc', 0777, true);
        file_put_contents($this->root . '/project/docs/manuals/README.md', '# Manual');
        file_put_contents($this->root . '/project/app/etc/env.php', '<?php return [];');

        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root . '/project');

        $this->resolver = new Resolver($registrar, new File(), $directoryList);
        $this->sectionPath = new SectionPath($this->resolver);
    }

    protected function tearDown(): void
    {
        // phpcs:ignore Magento2.Security.InsecureFunction
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testResolvesRelativePathAgainstDeclaringModule(): void
    {
        $this->assertSame(
            $this->root . '/Vendor_A/Docs',
            $this->resolver->resolveSectionRoot('Vendor_A', 'Docs')
        );
    }

    public function testResolvesCrossModulePath(): void
    {
        $this->assertSame(
            $this->root . '/Vendor_B/Docs',
            $this->resolver->resolveSectionRoot('Vendor_A', 'Vendor_B::Docs')
        );
    }

    public function testReturnsNullForUnknownModule(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('Vendor_A', 'Vendor_Missing::Docs'));
    }

    public function testReturnsNullWhenSectionRootDoesNotExist(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('Vendor_A', 'NoSuchFolder'));
    }

    public function testReturnsNullWhenSectionRootIsNotADirectory(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('Vendor_A', 'secret.env'));
    }

    public function testRefusesSectionRootOutsideTheModule(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('Vendor_A', '../Vendor_B/Docs'));
    }

    public function testRefusesEmptyPathAfterAModulePrefix(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('Vendor_A', 'Vendor_B::'));
        $this->assertNull($this->resolver->resolveChangelogFile('Vendor_A', 'Vendor_B::'));
    }

    public function testResolvesFileInsideSectionRoot(): void
    {
        $root = $this->root . '/Vendor_A/Docs';

        $this->assertSame(
            $root . '/advanced/api.md',
            $this->resolver->resolveFile($root, 'advanced/api.md', ['md'])
        );
    }

    public function testRefusesTraversalOutOfSectionRoot(): void
    {
        $root = $this->root . '/Vendor_A/Docs';

        $this->assertNull($this->resolver->resolveFile($root, '../secret.env', ['md']));
        $this->assertNull($this->resolver->resolveFile($root, '../../Vendor_B/Docs/guide.md', ['md']));
    }

    public function testRefusesSiblingDirectorySharingAPrefix(): void
    {
        $root = $this->root . '/Vendor_A';

        $this->assertNull($this->resolver->resolveFile($root, '../Vendor_AOther/Docs/other.md', ['md']));
    }

    public function testRefusesDisallowedExtension(): void
    {
        $root = $this->root . '/Vendor_A';

        $this->assertNull($this->resolver->resolveFile($root, 'secret.env', ['md']));
    }

    public function testExtensionCheckIsCaseInsensitive(): void
    {
        $root = $this->root . '/Vendor_A/Docs';
        file_put_contents($root . '/UPPER.MD', '# Upper');

        $this->assertSame($root . '/UPPER.MD', $this->resolver->resolveFile($root, 'UPPER.MD', ['md']));
        $this->assertSame($root . '/intro.md', $this->resolver->resolveFile($root, 'intro.md', ['MD']));
    }

    public function testRefusesFileWithoutExtensionInsideADottedDirectory(): void
    {
        $root = $this->root . '/Vendor_A/Docs';

        $this->assertNull($this->resolver->resolveFile($root, 'v1.2/README', ['md']));
    }

    public function testRefusesNullByteInPath(): void
    {
        $root = $this->root . '/Vendor_A/Docs';

        $this->assertNull($this->resolver->resolveFile($root, "intro.md\0.png", ['md']));
    }

    public function testResolvesChangelogInsideDeclaringModule(): void
    {
        $this->assertSame(
            ['path' => $this->root . '/Vendor_A/CHANGELOG.md', 'fileName' => 'CHANGELOG.md'],
            $this->resolver->resolveChangelogFile('Vendor_A', 'CHANGELOG.md')
        );
    }

    public function testResolvesChangelogInAnotherModule(): void
    {
        $this->assertSame(
            ['path' => $this->root . '/Vendor_B/Docs/CHANGELOG.md', 'fileName' => 'CHANGELOG.md'],
            $this->resolver->resolveChangelogFile('Vendor_A', 'Vendor_B::Docs/CHANGELOG.md')
        );
    }

    public function testRefusesChangelogOutsideTheModule(): void
    {
        $this->assertNull($this->resolver->resolveChangelogFile('Vendor_A', '../Vendor_B/Docs/CHANGELOG.md'));
    }

    public function testRefusesChangelogWithDisallowedExtension(): void
    {
        $this->assertNull($this->resolver->resolveChangelogFile('Vendor_A', 'secret.env'));
    }

    public function testReturnsNullForChangelogInUnknownModule(): void
    {
        $this->assertNull($this->resolver->resolveChangelogFile('Vendor_A', 'Vendor_Missing::CHANGELOG.md'));
    }

    public function testSinglePageImagesStayInThePagesOwnDirectory(): void
    {
        $root = $this->root . '/project/docs/manuals';
        mkdir($root . '/README.images/nested', 0777, true);
        mkdir($root . '/Team.images');
        file_put_contents($root . '/README.images/nested/map.png', 'map');
        file_put_contents($root . '/README.images/notes.txt', 'text');
        file_put_contents($root . '/Team.images/map.png', 'team');
        symlink($root . '/Team.images', $root . '/README.images/alias');

        $page = ['path' => 'docs::manuals/README.md', 'isChangelog' => false];
        $this->assertSame(
            $root . '/README.images/nested/map.png',
            $this->sectionPath->resolveImage('UserManual', $page, 'README.images/nested/map.png', ['png'])
        );

        foreach (['Team.images/map.png', 'README.images/../Team.images/map.png',
            'README.images/alias/map.png', 'README.images/notes.txt'] as $path) {
            $this->assertNull($this->sectionPath->resolveImage('UserManual', $page, $path, ['png']), $path);
        }
    }

    public function testRefusesARedirectedImageDirectoryAndAMissingPage(): void
    {
        $root = $this->root . '/project/docs/manuals';
        mkdir($root . '/Gone.images');
        file_put_contents($root . '/Gone.images/map.png', 'map');
        symlink($root . '/Gone.images', $root . '/README.images');

        foreach (['README', 'Gone'] as $name) {
            $page = ['path' => 'docs::manuals/' . $name . '.md', 'isChangelog' => false];
            $this->assertNull(
                $this->sectionPath->resolveImage('UserManual', $page, $name . '.images/map.png', ['png'])
            );
        }
    }

    public function testChangelogImagesResolveBesideTheFileInAnotherModule(): void
    {
        $root = $this->root . '/Vendor_B/Docs';
        mkdir($root . '/CHANGELOG.images');
        file_put_contents($root . '/CHANGELOG.images/change.png', 'change');
        $page = ['path' => 'Vendor_B::Docs/CHANGELOG.md', 'isChangelog' => true];

        $this->assertSame(
            $root . '/CHANGELOG.images/change.png',
            $this->sectionPath->resolveImage('Vendor_A', $page, 'CHANGELOG.images/change.png', ['png'])
        );
    }

    public function testProjectDocsPrefixResolvesUnderRootDocs(): void
    {
        $this->assertSame(
            $this->root . '/project/docs/manuals',
            $this->resolver->resolveSectionRoot('UserGuide', 'docs::manuals')
        );
    }

    public function testProjectDocsPrefixIgnoresTheDeclaringModule(): void
    {
        $this->assertSame(
            $this->root . '/project/docs/manuals',
            $this->resolver->resolveSectionRoot('Vendor_A', 'docs::manuals')
        );
    }

    public function testProjectDocsPrefixRefusesTraversal(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('UserGuide', 'docs::../app/etc'));
        $this->assertNull($this->resolver->resolveSectionRoot('UserGuide', 'docs::manuals/../../app'));
    }

    public function testProjectDocsPrefixNeedsAPath(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('UserGuide', 'docs::'));
    }

    public function testProjectDocsPrefixNeedsADirectory(): void
    {
        $this->assertNull($this->resolver->resolveSectionRoot('UserGuide', 'docs::missing'));
        $this->assertNull($this->resolver->resolveSectionRoot('UserGuide', 'docs::manuals/README.md'));
    }

    public function testProjectDocsPrefixServesFilesOnlyInsideTheFolder(): void
    {
        $root = (string)$this->resolver->resolveSectionRoot('UserGuide', 'docs::manuals');

        $this->assertSame($root . '/README.md', $this->resolver->resolveFile($root, 'README.md', ['md']));
        $this->assertNull($this->resolver->resolveFile($root, '../../app/etc/env.php', ['php']));
    }

    public function testModulePrefixStillResolves(): void
    {
        $this->assertSame(
            $this->root . '/Vendor_B/Docs',
            $this->resolver->resolveSectionRoot('UserGuide', 'Vendor_B::Docs')
        );
    }

    public function testADeclaringModuleNamedLikeThePrefixStillResolvesThroughTheRegistrar(): void
    {
        mkdir($this->root . '/docs/Docs', 0777, true);

        $this->assertSame(
            $this->root . '/docs/Docs',
            $this->resolver->resolveSectionRoot('docs', 'Docs')
        );
    }
}
