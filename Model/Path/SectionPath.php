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
     * @param PathResolverInterface $resolver
     */
    public function __construct(private readonly PathResolverInterface $resolver)
    {
    }

    /**
     * Changelogs always require a file, even when the configured path is invalid.
     *
     * @param SectionInterface|PathConfig $section
     * @return bool
     */
    public function isSingleFile(SectionInterface|array $section): bool
    {
        $changelog = is_array($section) ? $section['isChangelog'] : $section->isChangelog();
        $path = is_array($section) ? $section['path'] : $section->getPath();

        return $changelog || strcasecmp(substr($path, -3), '.md') === 0;
    }

    /**
     * Resolve the registered location. Only a single-page section has a file name.
     *
     * @param string $moduleName
     * @param SectionInterface|PathConfig $section
     * @return array{path: string, fileName: string|null}|null
     */
    public function resolve(string $moduleName, SectionInterface|array $section): ?array
    {
        $path = is_array($section) ? $section['path'] : $section->getPath();
        if ($this->isSingleFile($section)) {
            // Keep the original resolver contract for both kinds of single page.
            return $this->resolver->resolveChangelogFile($moduleName, $path);
        }

        $root = $this->resolver->resolveSectionRoot($moduleName, $path);

        return $root === null ? null : ['path' => $root, 'fileName' => null];
    }

    /**
     * A single-file section always serves its registered page.
     *
     * @param string $moduleName
     * @param SectionInterface $section
     * @param string $relativePath
     * @return string|null
     */
    public function resolvePage(string $moduleName, SectionInterface $section, string $relativePath): ?string
    {
        $location = $this->resolve($moduleName, $section);
        if ($location === null) {
            return null;
        }

        return $location['fileName'] !== null
            ? $location['path']
            : $this->resolver->resolveFile($location['path'], $relativePath, ['md']);
    }

    /**
     * Folder sections own their tree. A single page owns only its adjacent <name>.images folder.
     *
     * @param string $moduleName
     * @param SectionInterface|PathConfig $section
     * @param string $path
     * @param list<string> $extensions
     * @return string|null
     */
    public function resolveImage(
        string $moduleName,
        SectionInterface|array $section,
        string $path,
        array $extensions
    ): ?string {
        $page = $this->resolve($moduleName, $section);
        if ($page === null) {
            return null;
        }

        if ($page['fileName'] === null) {
            return $this->resolver->resolveFile($page['path'], $path, $extensions);
        }

        $prefix = substr($page['fileName'], 0, -3) . '.images/';
        if (!str_starts_with($path, $prefix)) {
            return null;
        }

        $parent = substr($page['path'], 0, -strlen($page['fileName']));
        $image = $this->resolver->resolveFile($parent, $path, $extensions);

        // Check the canonical result too, including symlinks in the image directory itself.
        return $image !== null && str_starts_with($image, $parent . $prefix) ? $image : null;
    }
}
