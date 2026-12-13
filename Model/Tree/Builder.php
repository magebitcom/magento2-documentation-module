<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Tree;

use Magebit\Documentation\Api\Data\CategoryInterface;
use Magebit\Documentation\Api\Data\ModuleDocsInterface;
use Magebit\Documentation\Api\Data\SectionInterface;
use Magebit\Documentation\Api\DirectoryScannerInterface;
use Magebit\Documentation\Model\Config\Converter;
use Magebit\Documentation\Model\Config\Data as ConfigData;
use Magebit\Documentation\Model\Data\Category;
use Magebit\Documentation\Model\Data\ModuleDocs;
use Magebit\Documentation\Model\Data\Page;
use Magebit\Documentation\Model\Data\Section;
use Magebit\Documentation\Model\Path\SectionPath;

/**
 * Builds the full documentation tree from configuration and disk, without any ACL filtering.
 *
 * @phpstan-import-type DocModule from Converter
 * @phpstan-import-type DocSection from Converter
 */
class Builder
{
    private const DEFAULT_SORT_ORDER = 100;

    /**
     * @param ConfigData $config
     * @param SectionPath $sectionPath
     * @param DirectoryScannerInterface $scanner
     */
    public function __construct(
        private readonly ConfigData $config,
        private readonly SectionPath $sectionPath,
        private readonly DirectoryScannerInterface $scanner
    ) {
    }

    /**
     * Build every configured module, dropping whatever does not resolve or holds no pages.
     *
     * @return array<string, ModuleDocsInterface> Keyed by module name, ordered by sort order
     */
    public function build(): array
    {
        /** @var array<string, DocModule> $modules */
        $modules = $this->config->get();
        $tree = [];

        foreach ($modules as $moduleName => $module) {
            $sections = $this->buildSections($moduleName, $module['sections']);

            if ($sections === []) {
                continue;
            }

            $tree[$moduleName] = new ModuleDocs(
                $moduleName,
                $module['title'],
                $module['icon'],
                $module['sortOrder'],
                $sections
            );
        }

        return $this->sortModules($tree);
    }

    /**
     * Build the sections of one module, in sort order.
     *
     * @param string $moduleName
     * @param list<DocSection> $sections
     * @return list<SectionInterface>
     */
    private function buildSections(string $moduleName, array $sections): array
    {
        $built = [];

        foreach ($sections as $section) {
            $location = $this->sectionPath->resolve($moduleName, $section);
            if ($location === null) {
                continue;
            }

            $root = $location['fileName'] === null
                ? $this->scanner->scan($location['path'])
                : $this->buildSingleFileRoot($section['name'], $location['fileName']);
            if ($root->isEmpty()) {
                continue;
            }

            $built[] = new Section(
                $section['name'],
                $section['path'],
                $section['acl'],
                $section['sortOrder'],
                $root,
                $section['isChangelog']
            );
        }

        return $this->sortSections($built);
    }

    /**
     * Wrap a Markdown file in a one-page category.
     *
     * @param string $name
     * @param string $fileName
     * @return CategoryInterface
     */
    private function buildSingleFileRoot(string $name, string $fileName): CategoryInterface
    {
        $page = new Page($fileName, $fileName, $name, self::DEFAULT_SORT_ORDER, true);

        return new Category('', self::DEFAULT_SORT_ORDER, [$page], []);
    }

    /**
     * Order modules by sort order, then by title.
     *
     * @param array<string,ModuleDocsInterface> $modules
     * @return array<string, ModuleDocsInterface>
     */
    private function sortModules(array $modules): array
    {
        uasort($modules, static function (ModuleDocsInterface $a, ModuleDocsInterface $b): int {
            return $a->getSortOrder() <=> $b->getSortOrder()
                ?: strcasecmp($a->getTitle(), $b->getTitle());
        });

        return $modules;
    }

    /**
     * Order sections by sort order, then by name.
     *
     * @param list<SectionInterface> $sections
     * @return list<SectionInterface>
     */
    private function sortSections(array $sections): array
    {
        usort($sections, static function (SectionInterface $a, SectionInterface $b): int {
            return $a->getSortOrder() <=> $b->getSortOrder()
                ?: strcasecmp($a->getName(), $b->getName());
        });

        return $sections;
    }
}
