<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Path;

use Magebit\Documentation\Api\Data\SectionInterface;
use Magebit\Documentation\Api\PathResolverInterface;

/**
 * File and folder rules shared by configured sections and the built tree.
 *
 * @phpstan-type PathConfig array{path: string, isChangelog: bool}
 */
class SectionPath
{
    /**
     * @var string
     */
    private readonly string $path;

    /**
     * @var bool
     */
    private readonly bool $isChangelog;

    /**
     * @param SectionInterface|PathConfig $section
     */
    public function __construct(SectionInterface|array $section)
    {
        $this->path = is_array($section) ? $section['path'] : $section->getPath();
        $this->isChangelog = is_array($section) ? $section['isChangelog'] : $section->isChangelog();
    }

    /**
     * Changelogs always require a file, even when the configured path is invalid.
     *
     * @return bool
     */
    public function isSingleFile(): bool
    {
        return $this->isChangelog || strcasecmp(substr($this->path, -3), '.md') === 0;
    }

    /**
     * Both kinds of single page use the original resolver contract for a registered Markdown file.
     *
     * @param PathResolverInterface $resolver
     * @param string $moduleName
     * @return array{path: string, fileName: string}|null
     */
    public function resolveSingleFile(PathResolverInterface $resolver, string $moduleName): ?array
    {
        return $resolver->resolveChangelogFile($moduleName, $this->path);
    }

    /**
     * Folder sections own their tree. A single page owns only its adjacent <name>.images folder.
     *
     * @param PathResolverInterface $resolver
     * @param string $moduleName
     * @param string $path
     * @param list<string> $extensions
     * @return string|null
     */
    public function resolveImage(
        PathResolverInterface $resolver,
        string $moduleName,
        string $path,
        array $extensions
    ): ?string {
        if (!$this->isSingleFile()) {
            $root = $resolver->resolveSectionRoot($moduleName, $this->path);

            return $root === null ? null : $resolver->resolveFile($root, $path, $extensions);
        }

        $page = $this->resolveSingleFile($resolver, $moduleName);
        if ($page === null) {
            return null;
        }

        $prefix = substr($page['fileName'], 0, -3) . '.images/';
        if (!str_starts_with($path, $prefix)) {
            return null;
        }

        $parent = substr($page['path'], 0, -strlen($page['fileName']));
        $image = $resolver->resolveFile($parent, $path, $extensions);

        // Check the canonical result too, including symlinks in the image directory itself.
        return $image !== null && str_starts_with($image, $parent . $prefix) ? $image : null;
    }
}
