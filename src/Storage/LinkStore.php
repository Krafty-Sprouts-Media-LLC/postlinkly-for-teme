<?php
/**
 * Filename: LinkStore.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Keeps the links each published item holds, each item's link
 *              counts, and answers the questions the Postlinkly pages ask.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Storage;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * A link counts only while the item that holds it is a link target, that is
 * published and public, because that is the text visitors read. Inbound
 * counts are kept on each item's row so the content lists can read them in
 * one query, and recounted whenever a link to the item may have changed.
 *
 * @since 1.2.0
 */
final class LinkStore
{
    private const LINKS = 'postlinkly_links';

    private const ITEMS = 'postlinkly_items';

    private const DAILY = 'postlinkly_daily';

    /**
     * Replaces the links an item holds with the ones just read, and updates
     * its own counts and the inbound counts of every item it linked to
     * before or links to now.
     *
     * @since 1.2.0
     *
     * @param  list<array{target_id: ?string, url: ?string, external: bool, text: string}>  $links
     */
    public function replace(string $sourceId, array $links): void
    {
        DB::transaction(function () use ($sourceId, $links): void {
            $before = $this->targetsOf($sourceId);
            DB::table(self::LINKS)->where('source_id', $sourceId)->delete();

            $rows = [];
            foreach ($links as $position => $link) {
                $rows[] = [
                    'source_id' => $sourceId,
                    'target_id' => $link['target_id'],
                    'url' => $link['url'],
                    'external' => $link['external'],
                    'text' => mb_substr($link['text'], 0, 500),
                    'position' => $position,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table(self::LINKS)->insert($chunk);
            }

            $internal = count(array_filter($links, static fn (array $link): bool => $link['target_id'] !== null));
            DB::table(self::ITEMS)->where('item_id', $sourceId)->update([
                'links_out' => $internal,
                'external_out' => count($links) - $internal,
            ]);

            $this->recount(array_values(array_unique(array_merge($before, $this->targetsOf($sourceId)))));
        });
    }

    /**
     * Forgets the links an item holds, as when it is deleted or can't be
     * read, and recounts the items it linked to.
     *
     * @since 1.2.0
     */
    public function forget(string $sourceId): void
    {
        $targets = $this->targetsOf($sourceId);
        DB::table(self::LINKS)->where('source_id', $sourceId)->delete();
        DB::table(self::ITEMS)->where('item_id', $sourceId)->update(['links_out' => 0, 'external_out' => 0]);
        $this->recount($targets);
    }

    /**
     * Recounts the items an item links to, after it stopped or started being
     * a link target, which changes whether its links count.
     *
     * @since 1.2.0
     */
    public function sourceChanged(string $sourceId): void
    {
        $this->recount($this->targetsOf($sourceId));
    }

    /**
     * Sets each item's inbound count from the links that count now.
     *
     * @since 1.2.0
     *
     * @param  list<string>  $itemIds
     */
    public function recount(array $itemIds): void
    {
        foreach (array_chunk($itemIds, 500) as $chunk) {
            DB::table(self::ITEMS)->whereIn('item_id', $chunk)->update([
                'links_in' => DB::raw(
                    '(select count(*) from '.self::LINKS.' l join '.self::ITEMS.' s on s.item_id = l.source_id and s.public '
                    .'where l.target_id = '.self::ITEMS.'.item_id)'
                ),
            ]);
        }
    }

    /**
     * The site's figures: internal links that count, orphaned and broken.
     *
     * @since 1.2.0
     *
     * @return array{internal: int, orphaned: int, broken: int, read: int}
     */
    public function figures(): array
    {
        $internal = (int) DB::table(self::LINKS.' as l')
            ->join(self::ITEMS.' as s', static fn ($join) => $join->on('s.item_id', '=', 'l.source_id')->where('s.public', true))
            ->whereNotNull('l.target_id')->count();

        $items = DB::table(self::ITEMS)->where('public', true)
            ->selectRaw("count(*) filter (where link_health = 'orphaned') as orphaned")
            ->selectRaw('count(*) filter (where not stale) as read')
            ->first();

        return [
            'internal' => $internal,
            'orphaned' => (int) ($items->orphaned ?? 0),
            'broken' => $this->brokenQuery()->count(),
            'read' => (int) ($items->read ?? 0),
        ];
    }

    /**
     * Writes today's totals for the overview's chart.
     *
     * @since 1.2.0
     */
    public function recordToday(): void
    {
        $figures = $this->figures();

        DB::table(self::DAILY)->upsert(
            [['day' => (new DateTimeImmutable('today'))->format('Y-m-d'), 'internal_links' => $figures['internal'], 'orphaned' => $figures['orphaned'], 'broken' => $figures['broken']]],
            ['day'],
            ['internal_links', 'orphaned', 'broken'],
        );
    }

    /**
     * Internal links on each recorded day between two dates, both included.
     *
     * @since 1.2.0
     *
     * @return array<string, int> By day, `Y-m-d`.
     */
    public function history(string $from, string $to): array
    {
        return DB::table(self::DAILY)->whereBetween('day', [$from, $to])->orderBy('day')
            ->pluck('internal_links', 'day')
            ->mapWithKeys(static fn ($n, $day): array => [substr((string) $day, 0, 10) => (int) $n])
            ->all();
    }

    /**
     * The first day with a recorded total, or null before the first run.
     *
     * @since 1.2.0
     */
    public function firstDay(): ?string
    {
        $day = DB::table(self::DAILY)->min('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * One page of link targets with their counts, for the Link report and
     * Orphaned posts tables.
     *
     * @since 1.2.0
     *
     * @return array{rows: list<stdClass>, total: int}
     */
    public function postPage(bool $orphanedOnly, string $search, ?string $sort, string $direction, int $page, int $perPage): array
    {
        $query = DB::table(self::ITEMS)->where('public', true)->where('stale', false);

        if ($orphanedOnly) {
            $query->where('link_health', 'orphaned');
        }

        if (trim($search) !== '') {
            $query->where('title', 'ilike', '%'.addcslashes(trim($search), '%_\\').'%');
        }

        $column = match ($sort) {
            'links-in' => 'links_in',
            'links-out' => 'links_out',
            'external' => 'external_out',
            'title' => 'title',
            default => $orphanedOnly ? 'title' : 'links_in',
        };

        $total = (clone $query)->count();
        $rows = $query->orderBy($column, $direction === 'asc' ? 'asc' : 'desc')->orderBy('key')
            ->forPage(max(1, $page), max(1, min(100, $perPage)))
            ->get(['item_id', 'title', 'type', 'links_in', 'links_out', 'external_out', 'link_health'])
            ->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * One page of broken links: internal links, in items visitors read, to
     * items visitors can't open.
     *
     * @since 1.2.0
     *
     * @return array{rows: list<stdClass>, total: int}
     */
    public function brokenPage(string $search, int $page, int $perPage): array
    {
        $query = $this->brokenQuery();

        if (trim($search) !== '') {
            $like = '%'.addcslashes(trim($search), '%_\\').'%';
            $query->where(static fn ($q) => $q->where('l.text', 'ilike', $like)->orWhere('s.title', 'ilike', $like));
        }

        $total = (clone $query)->count();
        $rows = $query->orderBy('s.title')->orderBy('l.position')
            ->forPage(max(1, $page), max(1, min(100, $perPage)))
            ->get(['l.id', 'l.text', 'l.target_id', 's.item_id as source_id', 's.title as source_title', 't.title as target_title', 't.public as target_public'])
            ->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * One broken link with the titles of its post and target, or null when
     * it isn't broken any more.
     *
     * @since 1.2.0
     */
    public function brokenLink(string $linkId): ?stdClass
    {
        if (! ctype_digit($linkId)) {
            return null;
        }

        $row = $this->brokenQuery()->where('l.id', (int) $linkId)
            ->first(['l.id', 'l.text', 'l.target_id', 's.item_id as source_id', 's.title as source_title', 't.title as target_title', 't.public as target_public']);

        return $row instanceof stdClass ? $row : null;
    }

    /**
     * A link target's title, or null when it isn't one.
     *
     * @since 1.2.0
     */
    public function titleOf(string $itemId): ?string
    {
        $title = DB::table(self::ITEMS)->where('item_id', $itemId)->where('public', true)->value('title');

        return $title === null ? null : (string) $title;
    }

    /**
     * The links into and out of one item, for its record in the Link report.
     *
     * @since 1.2.0
     *
     * @return array{in: list<string>, out: list<string>, external: list<string>}
     */
    public function linksOf(string $itemId): array
    {
        $in = DB::table(self::LINKS.' as l')
            ->join(self::ITEMS.' as s', static fn ($join) => $join->on('s.item_id', '=', 'l.source_id')->where('s.public', true))
            ->where('l.target_id', $itemId)->orderBy('s.title')
            ->get(['s.title', 'l.text'])
            ->map(static fn (stdClass $r): string => '“'.$r->text.'” in '.$r->title)->all();

        $out = DB::table(self::LINKS.' as l')->leftJoin(self::ITEMS.' as t', 't.item_id', '=', 'l.target_id')
            ->where('l.source_id', $itemId)->whereNotNull('l.target_id')->orderBy('l.position')
            ->get(['l.text', 't.title'])
            ->map(static fn (stdClass $r): string => '“'.$r->text.'” to '.($r->title ?? 'an item that no longer exists'))->all();

        $external = DB::table(self::LINKS)->where('source_id', $itemId)->where('external', true)->orderBy('position')
            ->get(['text', 'url'])
            ->map(static fn (stdClass $r): string => '“'.$r->text.'” to '.$r->url)->all();

        return ['in' => $in, 'out' => $out, 'external' => $external];
    }

    /**
     * Internal links in readable items whose target isn't a link target.
     */
    private function brokenQuery(): Builder
    {
        return DB::table(self::LINKS.' as l')
            ->join(self::ITEMS.' as s', static fn ($join) => $join->on('s.item_id', '=', 'l.source_id')->where('s.public', true))
            ->leftJoin(self::ITEMS.' as t', 't.item_id', '=', 'l.target_id')
            ->whereNotNull('l.target_id')
            ->where(static fn ($q) => $q->whereNull('t.item_id')->orWhere('t.public', false));
    }

    /**
     * The items an item links to now.
     *
     * @return list<string>
     */
    private function targetsOf(string $sourceId): array
    {
        return DB::table(self::LINKS)->where('source_id', $sourceId)->whereNotNull('target_id')
            ->distinct()->pluck('target_id')->map(strval(...))->all();
    }
}
