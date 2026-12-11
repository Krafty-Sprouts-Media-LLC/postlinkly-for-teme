<?php
/**
 * Filename: IndexSite.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Brings the site index in line with what the site publishes,
 *              and reads the words that are out of date.
 *
 * @package Postlinkly
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Jobs;

use Postlinkly\Teme\Index\Indexer;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Storage\LinkStore;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Walks every published item a visitor can open. What it lists is a link
 * target; a target it no longer lists isn't (it was unpublished, hidden or
 * protected while no hook was heard). Then it reads the targets whose words
 * are stale, at most {@see MOST} a run, so one run never holds a worker for
 * long.
 *
 * When stale targets are left, the run queues the next one at once, so a
 * large site's first reading finishes in one sitting instead of one batch an
 * hour. The schedule then only catches what hooks missed.
 *
 * Safe to run twice, as Teme may after an update cuts a run off: listing and
 * reading record the same state again. The settings action "Read the whole
 * site again" queues it with `{"action": "read-site"}`, which marks every
 * item stale first.
 *
 * @since 1.0.0
 */
final class IndexSite implements JobHandler
{
    /**
     * The job's key, as the manifest declares it.
     *
     * @since 1.1.0
     */
    public const KEY = 'index-site';

    /**
     * The most items read in one run.
     *
     * @since 1.0.0
     */
    public const MOST = 2000;

    /**
     * @since 1.0.0
     * @since 1.1.0 Added the $jobs and $most parameters.
     * @since 1.2.0 Added the $links parameter.
     */
    public function __construct(
        private readonly ContentReader $reader,
        private readonly Indexer $indexer,
        private readonly ItemIndex $index,
        private readonly Jobs $jobs,
        private readonly LinkStore $links,
        private readonly int $most = self::MOST,
    ) {}

    /**
     * @since 1.0.0
     * @since 1.1.0 Reads with no person, queues the next run while articles are left, and sets a summary.
     */
    public function handle(JobContext $context): void
    {
        if (($context->payload()['action'] ?? null) === 'read-site') {
            $this->index->markAllStale();
        }

        $context->progress(0, 1, 'Listing published articles');
        $listed = [];
        $after = null;

        do {
            $page = $this->reader->published(new ItemQuery(after: $after, limit: 200));

            foreach ($page->items as $item) {
                $this->indexer->listed($item);
                $listed[$item->id] = true;
            }

            $after = $page->next;
        } while ($after !== null);

        foreach ($this->index->publicIds() as $itemId) {
            if (! isset($listed[$itemId])) {
                $this->indexer->withdraw($itemId);
            }
        }

        $stale = $this->index->staleIds($this->most);
        $total = count($stale);

        foreach ($stale as $done => $itemId) {
            if ($done % 25 === 0) {
                $context->progress($done, $total, 'Scanning articles');
            }

            $this->indexer->read($itemId);
        }

        $context->progress($total, $total, 'Done');
        // Today's totals for the overview's chart, after every run.
        $this->links->recordToday();
        $left = $this->index->staleCount();

        if ($left > 0) {
            // The unique key keeps a burst of runs to one waiting follow-up.
            $this->jobs->queue(self::KEY, ['action' => 'continue'], null, new QueueOptions(uniqueKey: 'index-site:continue'));
        }

        $scanned = $total === 1 ? 'Scanned 1 article' : 'Scanned '.$total.' articles';
        $context->summary($left > 0
            ? $scanned.'; '.$left.' still to scan, continuing now.'
            : $scanned.'. Every published article is scanned.');
    }
}
