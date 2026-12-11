<?php
/**
 * Filename: PlaceAgain.php
 * Author: Krafty Sprouts Media, LLC
 * Description: After a save, moves an article's waiting link suggestions to
 *              the new draft, or drops the ones that can't be placed now.
 *
 * @package Postlinkly
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Jobs;

use Postlinkly\Teme\Document\DocumentText;
use Postlinkly\Teme\Links\LinkLocator;
use Postlinkly\Teme\Storage\SuggestionStore;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/**
 * A suggestion names "the nth match" of its words, and an edit can move that
 * match (temecms/teme#540), so after each save the waiting suggestions are
 * placed again on the saved draft.
 *
 * Queued by the save, it runs as the person who saved, who may read the
 * draft. A save with no person behind it runs as the administrator who
 * enabled the plugin, who may read every draft.
 *
 * @since 1.0.0
 */
final class PlaceAgain implements JobHandler
{
    /**
     * The job's key, as the manifest declares it.
     *
     * @since 1.0.0
     */
    public const KEY = 'place-again';

    /**
     * @since 1.0.0
     */
    public function __construct(
        private readonly ContentReader $reader,
        private readonly SuggestionStore $suggestions,
        private readonly LinkLocator $locator,
    ) {}

    /**
     * @since 1.0.0
     */
    public function handle(JobContext $context): void
    {
        $itemId = $context->payload()['itemId'] ?? null;

        if (! is_string($itemId) || $itemId === '') {
            throw JobFailed::permanently('No article was named.');
        }

        if (! $this->suggestions->hasWaiting($itemId)) {
            $context->summary('No suggestions were waiting.');

            return;
        }

        try {
            $snapshot = $this->reader->draft($itemId, $context->personId());
        } catch (ReadRefused) {
            // The person lost the right to edit it, or it was deleted; the
            // suggestions wait for the next save by someone who can.
            $context->summary('The draft couldn’t be read, so its suggestions were left as they were.');

            return;
        }

        $this->suggestions->placeAgain($itemId, $snapshot->revisionId, DocumentText::read($snapshot->body), $this->locator);
        $context->summary('Checked the waiting link suggestions against the saved draft.');
    }
}
