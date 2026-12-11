<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Markdown;

use Magebit\Documentation\Api\Data\SectionInterface;
use Magebit\Documentation\Api\DocumentationTreeInterface;
use Magebit\Documentation\Api\PathResolverInterface;

/**
 * Finds the section that serves a relative link whose target lies outside the page's own section.
 */
class PageLocator
{
    /**
     * Where each section sits on disk, keyed by module and section name, for this request.
     *
     * @var array<string, array{file:bool,path:string}|null>
     */
    private array $locations = [];

    /**
     * @param DocumentationTreeInterface $tree
     * @param PathResolverInterface $pathResolver
     */
    public function __construct(
        private readonly DocumentationTreeInterface $tree,
        private readonly PathResolverInterface $pathResolver
    ) {
    }

    /**
     * The section and page a link opens, or nothing when its target is in the current section or in none.
     *
     * @param string $moduleName
     * @param string $sectionName
     * @param string $pagePath The current page, relative to its section
     * @param string $linkPath The link's path, without query or fragment
     * @return array{module:string,section:string,path:string}|null
     */
    public function locate(string $moduleName, string $sectionName, string $pagePath, string $linkPath): ?array
    {
        $section = $this->tree->getSection($moduleName, $sectionName);
        $current = $section === null ? null : $this->location($moduleName, $section);

        if ($current === null) {
            return null;
        }

        $base = $current['file']
            ? $this->parentOf($current['path'])
            : $current['path'] . '/' . $this->parentOf($pagePath);
        $decoded = implode('/', array_map('rawurldecode', explode('/', $linkPath)));
        $target = $this->normalize($base . '/' . $decoded);

        if ($this->holds($current, $target) !== null) {
            return null;
        }

        return $this->owner($target);
    }

    /**
     * The visible section that holds a file, preferring an exact one-file section, then the deepest folder.
     *
     * @param string $target
     * @return array{module:string,section:string,path:string}|null
     */
    private function owner(string $target): ?array
    {
        $found = null;
        $depth = -1;

        foreach ($this->tree->get() as $moduleName => $module) {
            foreach ($module->getSections() as $section) {
                $location = $this->location($moduleName, $section);
                $relative = $location === null ? null : $this->holds($location, $target);

                if ($relative === null) {
                    continue;
                }

                if ($location['file']) {
                    return ['module' => $moduleName, 'section' => $section->getName(), 'path' => $relative];
                }

                if (strlen($location['path']) > $depth) {
                    $depth = strlen($location['path']);
                    $found = ['module' => $moduleName, 'section' => $section->getName(), 'path' => $relative];
                }
            }
        }

        return $found;
    }

    /**
     * The target's path relative to the section, or nothing when the section does not hold it.
     *
     * @param array{file:bool,path:string} $location
     * @param string $target
     * @return string|null
     */
    private function holds(array $location, string $target): ?string
    {
        if ($location['file']) {
            return $target === $location['path'] ? substr($target, strrpos($target, '/') + 1) : null;
        }

        $prefix = $location['path'] . '/';

        return str_starts_with($target, $prefix) ? substr($target, strlen($prefix)) : null;
    }

    /**
     * The section's file or folder on disk, or nothing when it does not resolve.
     *
     * @param string $moduleName
     * @param SectionInterface $section
     * @return array{file:bool,path:string}|null
     */
    private function location(string $moduleName, SectionInterface $section): ?array
    {
        $key = $moduleName . "\0" . $section->getName();

        if (!array_key_exists($key, $this->locations)) {
            $this->locations[$key] = $this->resolve($moduleName, $section);
        }

        return $this->locations[$key];
    }

    /**
     * Resolve a section's file or folder.
     *
     * @param string $moduleName
     * @param SectionInterface $section
     * @return array{file:bool,path:string}|null
     */
    private function resolve(string $moduleName, SectionInterface $section): ?array
    {
        if ($section->isChangelog()) {
            $file = $this->pathResolver->resolveChangelogFile($moduleName, $section->getPath());

            return $file === null ? null : ['file' => true, 'path' => $file['path']];
        }

        $root = $this->pathResolver->resolveSectionRoot($moduleName, $section->getPath());

        return $root === null ? null : ['file' => false, 'path' => rtrim($root, '/')];
    }

    /**
     * Everything before the last slash of a path, or nothing for a bare name.
     *
     * @param string $path
     * @return string
     */
    private function parentOf(string $path): string
    {
        $slash = strrpos($path, '/');

        return $slash === false ? '' : substr($path, 0, $slash);
    }

    /**
     * Collapse `.` and `..` segments of an absolute path, stopping at the filesystem root.
     *
     * @param string $path
     * @return string
     */
    private function normalize(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        return '/' . implode('/', $segments);
    }
}
