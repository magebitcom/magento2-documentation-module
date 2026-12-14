<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model;

use Magebit\Documentation\Api\Data\SectionInterface;
use Magebit\Documentation\Api\DocumentationTreeInterface;
use Magebit\Documentation\Api\PageRepositoryInterface;
use Magebit\Documentation\Model\Path\SectionPath;
use Magebit\Documentation\Model\Scanner\FrontMatterReader;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Psr\Log\LoggerInterface;

/**
 * Reads pages of sections the current admin may see, through the path resolver only.
 */
class PageRepository implements PageRepositoryInterface
{
    /**
     * @param DocumentationTreeInterface $tree
     * @param SectionPath $sectionPath
     * @param FileDriver $fileDriver
     * @param FrontMatterReader $frontMatterReader
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly DocumentationTreeInterface $tree,
        private readonly SectionPath $sectionPath,
        private readonly FileDriver $fileDriver,
        private readonly FrontMatterReader $frontMatterReader,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getContent(string $moduleName, string $sectionName, string $relativePath): ?string
    {
        $section = $this->tree->getSection($moduleName, $sectionName);

        if ($section === null) {
            return null;
        }

        return $this->getContentForSection($moduleName, $section, $relativePath);
    }

    /**
     * @inheritDoc
     */
    public function getContentForSection(
        string $moduleName,
        SectionInterface $section,
        string $relativePath
    ): ?string {
        $absolutePath = $this->sectionPath->resolvePage($moduleName, $section, $relativePath);

        if ($absolutePath === null) {
            return null;
        }

        try {
            return $this->fileDriver->fileGetContents($absolutePath);
        } catch (FileSystemException $e) {
            $this->logger->warning(
                'Magebit_Documentation could not read a documentation page.',
                ['path' => $absolutePath, 'exception' => $e->getMessage()]
            );

            return null;
        }
    }

    /**
     * @inheritDoc
     */
    public function getFrontMatter(string $moduleName, string $sectionName, string $relativePath): array
    {
        $section = $this->tree->getSection($moduleName, $sectionName);

        if ($section === null) {
            return [];
        }

        $absolutePath = $this->sectionPath->resolvePage($moduleName, $section, $relativePath);

        return $absolutePath === null ? [] : $this->frontMatterReader->read($absolutePath);
    }
}
