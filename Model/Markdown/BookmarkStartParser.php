<?php

/**
 * @copyright Copyright (c) 2025 Magebit, Ltd. (https://magebit.com/)
 * @author    Magebit <info@magebit.com>
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\Documentation\Model\Markdown;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Recognise a manual bookmark only where Markdown can start a block, never inside code.
 */
class BookmarkStartParser implements BlockStartParserInterface
{
    public const MODULE = 'UserManual';
    public const LINE = '<a id="(\p{L}[\p{L}\p{M}\p{N}_-]*)"></a>';

    /**
     * @inheritDoc
     */
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->getPosition() !== 0 || !preg_match('~^' . self::LINE . '$~u', $cursor->getLine(), $match)) {
            return BlockStart::none();
        }

        $cursor->advanceToEnd();

        return BlockStart::of(new BookmarkParser($match[1]))->at($cursor);
    }
}
