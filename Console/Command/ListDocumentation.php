<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Console\Command;

use Magebit\Documentation\Api\Data\CategoryInterface;
use Magebit\Documentation\Api\Data\ModuleDocsInterface;
use Magebit\Documentation\Api\Data\SectionInterface;
use Magebit\Documentation\Api\PathResolverInterface;
use Magebit\Documentation\Model\Path\SectionPath;
use Magebit\Documentation\Model\Tree\Builder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows every registered documentation section and where it resolves to on disk. The tree is
 * taken unfiltered, because the command line has no admin session to filter it against.
 */
class ListDocumentation extends Command
{
    private const NAME = 'magebit:documentation:list';

    private const OPTION_PATHS = 'paths';

    /**
     * @param Builder $builder
     * @param PathResolverInterface $pathResolver
     * @param string|null $name
     */
    public function __construct(
        private readonly Builder $builder,
        private readonly PathResolverInterface $pathResolver,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName(self::NAME)
            ->setDescription('List every registered documentation section and where it resolves to.')
            ->addOption(
                self::OPTION_PATHS,
                null,
                InputOption::VALUE_NONE,
                'After the table, list each section\'s folder and the path of every page in it.'
            );

        parent::configure();
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tree = $this->builder->build();

        if ($tree === []) {
            $output->writeln('<comment>No documentation is registered.</comment>');

            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Module', 'Title', 'Section', 'Resolved path', 'Pages']);

        foreach ($tree as $module) {
            foreach ($module->getSections() as $section) {
                $table->addRow([
                    $module->getModuleName(),
                    $module->getTitle(),
                    $section->getName(),
                    $this->resolvedPath($module->getModuleName(), $section),
                    (string)$this->countPages($section->getRoot()),
                ]);
            }
        }

        $table->render();

        if ($input->getOption(self::OPTION_PATHS)) {
            $this->writePaths($tree, $output);
        }

        return Command::SUCCESS;
    }

    /**
     * Print each section's resolved folder and its page paths, one per line, sorted by path.
     *
     * @param array<string,ModuleDocsInterface> $tree
     * @param OutputInterface $output
     * @return void
     */
    private function writePaths(array $tree, OutputInterface $output): void
    {
        foreach ($tree as $module) {
            foreach ($module->getSections() as $section) {
                $output->writeln('');
                $output->writeln($module->getModuleName() . ' / ' . $section->getName());
                $output->writeln('  root: ' . $this->resolvedPath($module->getModuleName(), $section));

                $pages = $this->pagePaths($section->getRoot());
                sort($pages, SORT_STRING);

                foreach ($pages as $page) {
                    $output->writeln('  page: ' . $page);
                }
            }
        }
    }

    /**
     * The path of every page of a category and of everything below it, relative to the section root.
     *
     * @param CategoryInterface $category
     * @return list<string>
     */
    private function pagePaths(CategoryInterface $category): array
    {
        $paths = [];

        foreach ($category->getPages() as $page) {
            $paths[] = $page->getRelativePath();
        }

        foreach ($category->getCategories() as $child) {
            $paths = [...$paths, ...$this->pagePaths($child)];
        }

        return $paths;
    }

    /**
     * Where a section points on disk, falling back to the configured path when it no longer resolves.
     *
     * @param string $moduleName
     * @param SectionInterface $section
     * @return string
     */
    private function resolvedPath(string $moduleName, SectionInterface $section): string
    {
        $path = new SectionPath($section);
        if ($path->isSingleFile()) {
            $file = $path->resolveSingleFile($this->pathResolver, $moduleName);

            return $file === null ? $section->getPath() : $file['path'];
        }

        return $this->pathResolver->resolveSectionRoot($moduleName, $section->getPath()) ?? $section->getPath();
    }

    /**
     * Count the pages of a category and of everything below it.
     *
     * @param CategoryInterface $category
     * @return int
     */
    private function countPages(CategoryInterface $category): int
    {
        $count = count($category->getPages());

        foreach ($category->getCategories() as $child) {
            $count += $this->countPages($child);
        }

        return $count;
    }
}
