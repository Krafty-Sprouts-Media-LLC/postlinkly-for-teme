<?php
/**
 * Filename: SuggestLinks.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The content lists' "Suggest links" action: finds link
 *              suggestions for a post, ready in its editor's panel.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Jobs;

use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Teme queues it with `{"action": "...", "items": [ids]}` for the items the
 * person may edit. It runs Find links on each, as that person, so the
 * suggestions wait in the Link suggestions panel when the post is opened.
 *
 * @since 1.2.0
 */
final class SuggestLinks implements JobHandler
{
    /**
     * The job's key, as the manifest declares it.
     *
     * @since 1.2.0
     */
    public const KEY = 'suggest-links';

    /**
     * @since 1.2.0
     */
    public function __construct(private readonly FindLinks $finder) {}

    /**
     * @since 1.2.0
     */
    public function handle(JobContext $context): void
    {
        $items = $context->payload()['items'] ?? null;
        $ids = is_array($items) ? array_values(array_filter($items, static fn (mixed $id): bool => is_string($id) && $id !== '')) : [];

        if ($ids === []) {
            throw JobFailed::permanently('No post was chosen.');
        }

        $found = [];

        foreach ($ids as $done => $itemId) {
            $context->progress($done, count($ids), 'Finding links');

            try {
                $found[] = $this->finder->findFor($itemId, $context->personId());
            } catch (ReadRefused) {
                // The person lost the right to edit it since choosing it.
            }
        }

        $context->progress(count($ids), count($ids), 'Done');

        if (count($found) === 1) {
            $title = mb_strlen($found[0]['title']) > 80 ? mb_substr($found[0]['title'], 0, 79).'…' : $found[0]['title'];
            $context->summary($found[0]['count'] === 0
                ? 'No new links found for “'.$title.'”.'
                : 'Found '.$found[0]['count'].($found[0]['count'] === 1 ? ' link' : ' links').' for “'.$title.'”. Open the post to use them in the Link suggestions panel.');

            return;
        }

        $total = array_sum(array_column($found, 'count'));
        $context->summary('Found '.$total.' link suggestions across '.count($found).' posts. Open each post to use them.');
    }
}
