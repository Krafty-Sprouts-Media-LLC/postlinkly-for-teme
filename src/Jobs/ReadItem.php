<?php
/**
 * Filename: ReadItem.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Reads one published article's words into the site index,
 *              queued when it is published.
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
 * Publishing an article only marks it for reading; this job reads it, so the
 * save the person waits for doesn't stem the whole article.
 *
 * It reads the published revision, which needs no person, and is safe to run
 * twice: a second run records the same words.
 *
 * @since 1.1.0
 */
final class ReadItem implements JobHandler
{
    /**
     * The job's key, as the manifest declares it.
     *
     * @since 1.1.0
     */
    public const KEY = 'read-item';

    /**
     * @since 1.1.0
     */
    public function __construct(private readonly Indexer $indexer) {}

    /**
     * @since 1.1.0
     */
    public function handle(JobContext $context): void
    {
        $itemId = $context->payload()['itemId'] ?? null;

        if (! is_string($itemId) || $itemId === '') {
            throw JobFailed::permanently('No article was named to read.');
        }

        $item = $this->indexer->read($itemId);

        $context->summary($item === null
            ? 'That article isn’t published and public any more, so it isn’t a link target.'
            : 'Read “'.mb_substr($item->title, 0, 120).'” for link suggestions.');
    }
}
