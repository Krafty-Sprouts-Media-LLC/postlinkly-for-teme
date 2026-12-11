<?php
/**
 * Filename: FakeJobs.php
 * Author: Krafty Sprouts Media, LLC
 * Description: A Jobs queue for tests that records what was queued and, once
 *              handed the plugin's handlers, runs each job at once.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Tests\Support;

use RuntimeException;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

/**
 * Teme runs a queued job inside `queue()` when the site's queue is `sync`,
 * as in tests; this does the same once {@see runWith()} is called, so a hook
 * that queues work has done it by the time the hook returns.
 *
 * @since 1.1.0
 */
final class FakeJobs implements Jobs
{
    /** @var list<array{key: string, payload: array<string, mixed>, options: ?QueueOptions}> */
    public array $queued = [];

    /** @var array<string, JobHandler> */
    private array $handlers = [];

    private int $depth = 0;

    private string $personId = '01JD00000000000000000ADMIN';

    /**
     * Runs queued jobs at once with these handlers, as this person.
     *
     * @since 1.1.0
     *
     * @param  array<string, JobHandler>  $handlers  The plugin's jobs, by key.
     * @param  string  $personId  Who each run acts for.
     */
    public function runWith(array $handlers, string $personId = '01JD00000000000000000ADMIN'): void
    {
        $this->handlers = $handlers;
        $this->personId = $personId;
    }

    /**
     * @since 1.1.0
     *
     * @param  array<string, mixed>  $payload
     */
    public function queue(string $key, array $payload = [], ?string $label = null, ?QueueOptions $options = null): string
    {
        $this->queued[] = ['key' => $key, 'payload' => $payload, 'options' => $options];

        if (isset($this->handlers[$key])) {
            // A job that keeps queuing itself would never end a test.
            if (++$this->depth > 20) {
                throw new RuntimeException('Jobs queued themselves more than 20 deep.');
            }

            try {
                $this->handlers[$key]->handle(new FakeJobContext($payload, $this->personId));
            } finally {
                $this->depth--;
            }
        }

        return 'run'.count($this->queued);
    }

    /**
     * The keys queued so far, in order.
     *
     * @since 1.1.0
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_column($this->queued, 'key');
    }
}
