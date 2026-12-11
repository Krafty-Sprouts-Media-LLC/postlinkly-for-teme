<?php
/**
 * Filename: LinkIndexColumn.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The content lists' "Link suggestions" column: whether each
 *              article is read, waiting, or not a link target.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Lists;

use Postlinkly\Teme\Storage\ItemIndex;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRows;

/**
 * One query for the page of rows, within the column's time budget. An item
 * Postlinkly has never heard of, such as a draft never published, gets no
 * cell, and Teme shows the empty state.
 *
 * @since 1.1.0
 */
final class LinkIndexColumn implements ListColumn
{
    /**
     * The column's id, as the manifest declares it.
     *
     * @since 1.1.0
     */
    public const ID = 'link-index';

    /**
     * The badge for each state, as the filter's options name them.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const BADGES = [
        'read' => ['Read', 'ok'],
        'waiting' => ['Waiting', 'info'],
        'not-target' => ['Not a target', 'neutral'],
    ];

    /**
     * @since 1.1.0
     */
    public function __construct(private readonly ItemIndex $index) {}

    /**
     * @since 1.1.0
     *
     * @return array<string, Cell>
     */
    public function cells(ListRows $rows): array
    {
        $cells = [];

        foreach ($this->index->statesOf($rows->ids()) as $itemId => $state) {
            if (isset(self::BADGES[$state])) {
                [$label, $tone] = self::BADGES[$state];
                $cells[$itemId] = Cell::badge($label, $tone);
            }
        }

        return $cells;
    }
}
