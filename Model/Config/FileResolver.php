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
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;

/**
 * Finds every module's documentation.xml, then the project's own app/etc/documentation.xml.
 *
 * The project file comes last, so its entries merge into the module entries of the same name.
 */
class FileResolver implements FileResolverInterface
{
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

        $projectFile = $this->projectFile($filename);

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
     */
    private function projectFile(string $filename): ?array
    {
        $configDirectory = $this->filesystem->getDirectoryRead(DirectoryList::CONFIG);

        try {
            if (!$configDirectory->isFile($filename)) {
                return null;
            }

            return [
                'path' => $configDirectory->getAbsolutePath($filename),
                'content' => $configDirectory->readFile($filename),
            ];
        } catch (FileSystemException $e) {
            return null;
        }
    }
}
