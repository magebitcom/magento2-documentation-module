<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Test\Unit\Model\Config;

use Magebit\Documentation\Model\Config\Converter;
use Magebit\Documentation\Model\Config\FileResolver;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Config\Reader\Filesystem as FilesystemReader;
use Magento\Framework\Config\SchemaLocatorInterface;
use Magento\Framework\Config\ValidationStateInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use PHPUnit\Framework\TestCase;

class FileResolverTest extends TestCase
{
    private const MODULE_FILE = '/magento/vendor/x/etc/documentation.xml';

    private const PROJECT_FILE = '/magento/app/etc/documentation.xml';

    private const MODULE_XML = <<<XML
<?xml version="1.0"?>
<config>
    <module name="Vendor_X" title="Module X" sortOrder="20">
        <documentation name="How to use" path="Docs" sortOrder="10"/>
    </module>
</config>
XML;

    private const PROJECT_XML = <<<XML
<?xml version="1.0"?>
<config>
    <module name="Vendor_X">
        <documentation name="Guide" path="docs::guide" sortOrder="20"/>
    </module>
    <module name="ProjectGuide" title="Project Guide" sortOrder="10">
        <documentation name="Guide" path="docs::guide" acl="Vendor_X::guide"/>
    </module>
</config>
XML;

    public function testReturnsModuleFilesWhenProjectFileIsMissing(): void
    {
        $resolver = $this->resolver(null);

        $this->assertSame([self::MODULE_FILE => self::MODULE_XML], $resolver->get('documentation.xml', 'global'));
    }

    public function testAppendsProjectFileLast(): void
    {
        $files = $this->resolver(self::PROJECT_XML)->get('documentation.xml', 'global');

        $this->assertSame([self::MODULE_FILE, self::PROJECT_FILE], array_keys($files));
        $this->assertSame(self::PROJECT_XML, $files[self::PROJECT_FILE]);
    }

    public function testProjectEntryMergesWithModuleEntryOfTheSameName(): void
    {
        $validationState = $this->createMock(ValidationStateInterface::class);
        $validationState->method('isValidationRequired')->willReturn(false);

        $reader = new FilesystemReader(
            $this->resolver(self::PROJECT_XML),
            new Converter(),
            $this->createMock(SchemaLocatorInterface::class),
            $validationState,
            'documentation.xml',
            [
                '/config/module' => 'name',
                '/config/module/documentation' => 'name',
                '/config/module/changelog' => 'path',
            ]
        );

        $modules = $reader->read();

        $this->assertSame('Module X', $modules['Vendor_X']['title']);
        $this->assertSame(
            ['How to use', 'Guide'],
            array_column($modules['Vendor_X']['sections'], 'name')
        );
        $this->assertSame('Project Guide', $modules['ProjectGuide']['title']);
        $this->assertSame('docs::guide', $modules['ProjectGuide']['sections'][0]['path']);
        $this->assertSame('Vendor_X::guide', $modules['ProjectGuide']['sections'][0]['acl']);
    }

    /**
     * @param string|null $projectXml The project file's content, or null when it does not exist
     * @return FileResolver
     */
    private function resolver(?string $projectXml): FileResolver
    {
        $moduleResolver = $this->createMock(FileResolverInterface::class);
        $moduleResolver->method('get')->willReturn([self::MODULE_FILE => self::MODULE_XML]);

        $configDirectory = $this->createMock(ReadInterface::class);
        $configDirectory->method('isFile')->with('documentation.xml')->willReturn($projectXml !== null);
        $configDirectory->method('getAbsolutePath')->with('documentation.xml')->willReturn(self::PROJECT_FILE);
        $configDirectory->method('readFile')->with('documentation.xml')->willReturn((string)$projectXml);

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryRead')->with(DirectoryList::CONFIG)->willReturn($configDirectory);

        return new FileResolver($moduleResolver, $filesystem);
    }
}
