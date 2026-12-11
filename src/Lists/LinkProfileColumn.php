<?php
/**
 * Filename: LinkProfileColumn.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The content lists' link profile: links in, links out, and
 *              each post's link health.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Lists;

use Postlinkly\Teme\Storage\ItemIndex;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRow;
use Teme\Contracts\Lists\ListRows;

/**
 * One column object per declared column, each reading the same counts in one
 * query for the page of rows. A Teme list cell holds one value, so the link
 * profile is three columns where the WordPress plugin draws one cell of
 * pills.
 *
 * Only published, public posts are scanned. Anything else shows "Not
 * included" in the health column and no counts, as the WordPress plugin
 * does for statuses it doesn't scan.
 *
 * @since 1.2.0
 */
final class LinkProfileColumn implements ListColumn
{
    /**
     * The columns' ids, as the manifest declares them.
     *
     * @since 1.2.0
     */
    public const IN = 'links-in';

    /**
     * @since 1.2.0
     */
    public const OUT = 'links-out';

    /**
     * @since 1.2.0
     */
    public const HEALTH = 'link-health';

    /**
     * @since 1.2.0
     *
     * @param  string  $which  One of the column ids above.
     */
    public function __construct(
        private readonly ItemIndex $index,
        private readonly string $which,
    ) {}

    /**
     * @since 1.2.0
     *
     * @return array<string, Cell>
     */
    public function cells(ListRows $rows): array
    {
        $profiles = $this->index->linkProfilesOf($rows->ids());
        $cells = [];

        foreach ($rows->rows as $row) {
            $cell = $this->cell($row, $profiles[$row->id] ?? null);

            if ($cell !== null) {
                $cells[$row->id] = $cell;
            }
        }

        return $cells;
    }

    /**
     * One row's cell, or null for an empty cell.
     *
     * @param  array{links_in: int, links_out: int, external_out: int, health: string}|null  $profile
     */
    private function cell(ListRow $row, ?array $profile): ?Cell
    {
        $scanned = $profile !== null && in_array($profile['health'], ['linked', 'orphaned'], true);

        return match ($this->which) {
            self::IN => $scanned ? Cell::number($profile['links_in']) : null,
            self::OUT => $scanned ? Cell::number($profile['links_out']) : null,
            default => match (true) {
                $row->status !== 'published' || $row->trashed => Cell::badge('Not included', 'neutral'),
                $profile === null || $profile['health'] === 'unscanned' => Cell::badge('Not scanned yet', 'neutral'),
                $profile['health'] === 'not-target' => Cell::badge('Not included', 'neutral'),
                $profile['health'] === 'linked' => Cell::badge('Linked', 'ok'),
                default => Cell::badge('Orphaned', 'warn'),
            },
        };
    }
}
