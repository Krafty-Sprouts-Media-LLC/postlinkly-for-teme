<?php
/**
 * Filename: LinksArea.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Postlinkly's own pages: the overview of the site's internal
 *              links, the link report, orphaned posts and broken links.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Admin;

use DateInterval;
use DateTimeImmutable;
use Postlinkly\Teme\Storage\LinkStore;
use stdClass;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasAreaEarliest;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Lists\Cell;

/**
 * Every figure and table comes from the link record Postlinkly keeps while
 * it scans published articles ({@see LinkStore}). The records are reports
 * of what the articles say, so they can be opened but never saved: links
 * change by editing the articles themselves.
 *
 * @since 1.1.0
 * @since 1.2.0 The site's internal links: overview with a chart, link report, orphaned posts and broken links.
 */
final class LinksArea implements HasAreaEarliest, PluginArea
{
    /**
     * @since 1.1.0
     * @since 1.2.0 Takes the link record instead of the index and suggestions.
     */
    public function __construct(private readonly LinkStore $links) {}

    /**
     * @since 1.1.0
     * @since 1.2.0 Internal links, orphaned posts, broken links and links per post.
     *
     * @return array<string, Figure>
     */
    public function figures(string $page, string $block, AreaContext $context): array
    {
        $figures = $this->links->figures();

        if ($figures['read'] === 0) {
            return [];
        }

        return [
            'internal' => Figure::number($figures['internal']),
            'orphaned' => Figure::number($figures['orphaned']),
            'broken' => Figure::number($figures['broken']),
            'per-post' => Figure::text(number_format($figures['internal'] / $figures['read'], 1)),
        ];
    }

    /**
     * Internal links over the chosen period, from each day's recorded total.
     * A day with no total carries the last one before it, since links only
     * change when articles do.
     *
     * @since 1.1.0
     * @since 1.2.0 Charts internal links over the period.
     */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        $period = $context->period;

        if ($period === null) {
            return new Chart([], ['internal' => []]);
        }

        $history = $this->links->history('1970-01-01', $period->end);
        $labels = [];
        $values = [];

        foreach (self::buckets($period) as [$label, $lastDay]) {
            $value = 0;

            foreach ($history as $day => $count) {
                if ($day > $lastDay) {
                    break;
                }

                $value = $count;
            }

            $labels[] = $label;
            $values[] = $value;
        }

        return new Chart($labels, ['internal' => $values]);
    }

    /**
     * The first day a total was recorded, so the period menu can offer
     * "All time".
     *
     * @since 1.2.0
     */
    public function earliest(AreaContext $context): ?string
    {
        return $this->links->firstDay();
    }

    /**
     * @since 1.1.0
     * @since 1.2.0 Rows for the link report, orphaned posts and broken links.
     */
    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        if ($record === 'broken') {
            $page = $this->links->brokenPage($query->search, $query->page, $query->perPage);

            return new RowPage(array_map(static fn (stdClass $r): Row => new Row((string) $r->id, [
                'text' => Cell::text((string) $r->text),
                'post' => Cell::text((string) $r->source_title),
                'target' => Cell::text(self::targetName($r)),
                'why' => Cell::badge(self::why($r), 'warn'),
            ], ['duplicate', 'enable', 'disable', 'delete']), $page['rows']), $page['total']);
        }

        $page = $this->links->postPage($record === 'orphans', $query->search, $query->sort, $query->direction, $query->page, $query->perPage);

        return new RowPage(array_map(static fn (stdClass $r): Row => new Row((string) $r->item_id, [
            'title' => Cell::text((string) $r->title),
            'links-in' => Cell::number((int) $r->links_in),
            'links-out' => Cell::number((int) $r->links_out),
            'external' => Cell::number((int) $r->external_out),
            'health' => (int) $r->links_in > 0 ? Cell::badge('Linked', 'ok') : Cell::badge('Orphaned', 'warn'),
        ], ['duplicate', 'enable', 'disable', 'delete']), $page['rows']), $page['total']);
    }

    /**
     * A post's links, or a broken link's details, as the record's form shows
     * them.
     *
     * @since 1.1.0
     * @since 1.2.0 A post's links in, out and to other sites; a broken link's details.
     *
     * @return array<string, mixed>|null
     */
    public function values(string $record, string $id, AreaContext $context): ?array
    {
        if ($record === 'broken') {
            $row = $this->links->brokenLink($id);

            return $row === null ? null : [
                'text' => (string) $row->text,
                'post' => (string) $row->source_title,
                'why' => self::why($row).': '.self::targetName($row),
            ];
        }

        $title = $this->links->titleOf($id);

        if ($title === null) {
            return null;
        }

        $links = $this->links->linksOf($id);
        $none = 'None.';

        return [
            'title' => $title,
            'links_in' => $links['in'] === [] ? $none : implode("\n", $links['in']),
            'links_out' => $links['out'] === [] ? $none : implode("\n", $links['out']),
            'external' => $links['external'] === [] ? $none : implode("\n", $links['external']),
        ];
    }

    /**
     * @since 1.1.0
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        throw new WriteRefused('These are reports of what your posts link to. Change the links by editing the posts.');
    }

    /**
     * @since 1.1.0
     *
     * @param  list<string>  $ids
     */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        throw new WriteRefused('These are reports of what your posts link to. Change the links by editing the posts.');
    }

    /**
     * The period's chart points: each label in the unit's format, with the
     * last day it covers.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function buckets(AreaPeriod $period): array
    {
        $start = new DateTimeImmutable($period->start);
        $end = new DateTimeImmutable($period->end);
        $buckets = [];

        if ($period->unit === 'hour') {
            for ($hour = 0; $hour < 24; $hour++) {
                $buckets[] = [$start->format('Y-m-d').sprintf(' %02d:00', $hour), $start->format('Y-m-d')];
            }

            return $buckets;
        }

        [$step, $format, $first] = match ($period->unit) {
            'week' => ['P1W', 'Y-m-d', $start->modify('monday this week')],
            'month' => ['P1M', 'Y-m', $start->modify('first day of this month')],
            default => ['P1D', 'Y-m-d', $start],
        };

        for ($at = $first; $at <= $end && count($buckets) < 366; $at = $at->add(new DateInterval($step))) {
            $last = $at->add(new DateInterval($step))->modify('-1 day');
            $buckets[] = [$at->format($format), ($last > $end ? $end : $last)->format('Y-m-d')];
        }

        return $buckets;
    }

    /**
     * Why readers can't open a broken link's target.
     */
    private static function why(stdClass $row): string
    {
        return $row->target_public === null ? 'Not found' : 'Not published';
    }

    /**
     * A broken link's target by title, when Postlinkly knows it.
     */
    private static function targetName(stdClass $row): string
    {
        return $row->target_title !== null ? (string) $row->target_title : 'An article that was deleted or never published';
    }
}
