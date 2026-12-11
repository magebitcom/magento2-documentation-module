<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Config;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Filesystem;

/**
 * Finds every module's documentation.xml, then the project's own app/etc/documentation.xml.
 *
 * The project file comes last, so its entries merge into the module entries of the same name. It is
 * global configuration, so it is added only when the global scope is read.
 */
class FileResolver implements FileResolverInterface
{
    private const GLOBAL_SCOPE = 'global';

    /**
     * @param FileResolverInterface $moduleFileResolver
     * @param Filesystem $filesystem
     */
    public function __construct(
        private readonly FileResolverInterface $moduleFileResolver,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * Every module's file keyed by its path, followed by the project file when it exists.
     *
     * A project file that exists but cannot be read fails the read, so its entries never drop silently.
     *
     * @param string $filename
     * @param string $scope
     * @return array<string, string>
     */
    public function get($filename, $scope): array
    {
        $files = [];

        foreach ($this->moduleFileResolver->get($filename, $scope) as $path => $content) {
            $files[(string)$path] = (string)$content;
        }

        $projectFile = $scope === self::GLOBAL_SCOPE ? $this->projectFile($filename) : null;

        if ($projectFile !== null) {
            $files[$projectFile['path']] = $projectFile['content'];
        }

        return $files;
    }

    /**
     * Read app/etc/<filename>, or nothing when the project has no such file.
     *
     * @param string $filename
     * @return array{path: string, content: string}|null
     * @throws \Magento\Framework\Exception\FileSystemException When the file exists but cannot be read
     */
    private function projectFile(string $filename): ?array
    {
        $configDirectory = $this->filesystem->getDirectoryRead(DirectoryList::CONFIG);

        if (!$configDirectory->isFile($filename)) {
            return null;
        }

        return [
            'path' => $configDirectory->getAbsolutePath($filename),
            'content' => $configDirectory->readFile($filename),
        ];
    }
}
