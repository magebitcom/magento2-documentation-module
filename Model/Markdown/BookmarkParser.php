<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Markdown;

use League\CommonMark\Extension\Attributes\Node\Attributes;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * A bookmark applies to the next block even across a blank line. The standard
 * attributes parser would attach it to the preceding block in that case.
 */
class BookmarkParser extends AbstractBlockContinueParser
{
    /**
     * @var Attributes
     */
    private readonly Attributes $block;

    /**
     * @param string $id
     */
    public function __construct(string $id)
    {
        $this->block = new Attributes(['id' => $id]);
    }

    /**
     * @inheritDoc
     */
    public function getBlock(): Attributes
    {
        return $this->block;
    }

    /**
     * @inheritDoc
     */
    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): ?BlockContinue
    {
        return BlockContinue::none();
    }
}
