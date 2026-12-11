<?php
/**
 * Filename: ReadItems.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The content lists' "Read again for link suggestions" action:
 *              reads the chosen articles now.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Jobs;

use Postlinkly\Teme\Index\Indexer;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Teme queues it with `{"action": "...", "items": [ids]}`, at most 100 items,
 * only those the person may edit. Each is read from its published text, so
 * the person's rights don't change what is read; a draft or private item
 * simply stops being a target. Safe to run twice.
 *
 * @since 1.1.0
 */
final class ReadItems implements JobHandler
{
    /**
     * The job's key, as the manifest declares it.
     *
     * @since 1.1.0
     */
    public const KEY = 'read-items';

    /**
     * @since 1.1.0
     */
    public function __construct(private readonly Indexer $indexer) {}

    /**
     * @since 1.1.0
     */
    public function handle(JobContext $context): void
    {
        $items = $context->payload()['items'] ?? null;

        if (! is_array($items) || $items === []) {
            throw JobFailed::permanently('No articles were chosen.');
        }

        $ids = array_values(array_filter($items, static fn (mixed $id): bool => is_string($id) && $id !== ''));
        $total = count($ids);
        $targets = 0;

        foreach ($ids as $done => $itemId) {
            $context->progress($done, $total, 'Scanning articles');

            if ($this->indexer->refresh($itemId) !== null) {
                $targets++;
            }
        }

        $context->progress($total, $total, 'Done');
        $others = $total - $targets;
        $context->summary(
            ($targets === 1 ? 'Scanned 1 article' : 'Scanned '.$targets.' articles')
            .match (true) {
                $others === 1 => '; 1 isn’t published and public, so it was left out.',
                $others > 1 => '; '.$others.' aren’t published and public, so they were left out.',
                default => '.',
            }
        );
    }
}
