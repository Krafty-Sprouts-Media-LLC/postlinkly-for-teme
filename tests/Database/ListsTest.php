<?php
/**
 * Filename: ListsTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Tests for the content lists' column, filter state and
 *              "Read again" action.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Postlinkly\Teme\PostlinklyTeme;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Tests\Support\DatabaseTestCase;
use Postlinkly\Teme\Tests\Support\Documents as D;
use Postlinkly\Teme\Tests\Support\FakeContentReader;
use Postlinkly\Teme\Tests\Support\FakeJobContext;
use Postlinkly\Teme\Tests\Support\FakeJobs;
use Postlinkly\Teme\Tests\Support\FakeSettingsReader;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Lists\ListRow;
use Teme\Contracts\Lists\ListRows;

uses(DatabaseTestCase::class);

const LIST_READ = 'LISTREAD000000000000000001';
const LIST_WAIT = 'LISTWAIT000000000000000001';
const LIST_HIDE = 'LISTHIDE000000000000000001';
const LIST_NONE = 'LISTNONE000000000000000001';

/**
 * Three indexed items, one in each state, and one the index never heard of.
 */
function listedItems(): void
{
    DB::table('postlinkly_items')->insert([
        ['item_id' => LIST_READ, 'type' => 'post', 'language' => 'en', 'title' => 'Read', 'public' => true, 'stale' => false],
        ['item_id' => LIST_WAIT, 'type' => 'post', 'language' => 'en', 'title' => 'Waiting', 'public' => true, 'stale' => true],
        ['item_id' => LIST_HIDE, 'type' => 'post', 'language' => 'en', 'title' => 'Hidden', 'public' => false, 'stale' => false],
    ]);
}

it('keeps each item\'s filter state in step with its flags', function (): void {
    listedItems();

    expect(DB::table('postlinkly_items')->orderBy('key')->pluck('state')->all())->toBe(['read', 'waiting', 'not-target']);

    (new ItemIndex)->setPublic(LIST_HIDE, true);

    expect(DB::table('postlinkly_items')->where('item_id', LIST_HIDE)->value('state'))->toBe('read');
});

it('shows a badge for each item the index holds, and none for the others', function (): void {
    listedItems();
    $reader = new FakeContentReader;
    $plugin = new PostlinklyTeme($reader, $reader, new FakeSettingsReader, new FakeJobs);

    $rows = array_map(static fn (string $id): ListRow => new ListRow($id, 'published', 'en', '2026-12-11 12:00:00'), [LIST_READ, LIST_WAIT, LIST_HIDE, LIST_NONE]);
    $cells = $plugin->listColumns()['link-index']->cells(new ListRows('post', $rows));

    expect(array_map(static fn ($cell) => $cell->value, $cells))->toBe([
        LIST_READ => 'Read', LIST_WAIT => 'Waiting', LIST_HIDE => 'Not a target',
    ]);
});

it('reads the chosen articles again, and drops one that is no longer public', function (): void {
    $reader = new FakeContentReader;
    $plugin = new PostlinklyTeme($reader, $reader, new FakeSettingsReader, new FakeJobs);
    $reader->put(LIST_READ, 'Peace Lily Care', D::doc(D::paragraph('Water the peace lily every week.')));
    $reader->put(LIST_HIDE, 'Gone Private', D::doc(D::paragraph('Hidden words.')), visibility: 'private');
    $context = new FakeJobContext(['action' => 'read-again', 'items' => [LIST_READ, LIST_HIDE]]);

    $plugin->jobs()['read-items']->handle($context);

    $index = new ItemIndex;
    expect($index->find(LIST_READ)?->public)->toBeTrue()
        ->and($index->find(LIST_READ)?->stale)->toBeFalse()
        ->and($index->find(LIST_HIDE)?->public ?? false)->toBeFalse()
        ->and($context->summary)->toBe('Read 1 article; 1 not published and public, so not linked to.');
});

it('fails for good when no articles were chosen', function (): void {
    $reader = new FakeContentReader;
    $plugin = new PostlinklyTeme($reader, $reader, new FakeSettingsReader, new FakeJobs);

    $plugin->jobs()['read-items']->handle(new FakeJobContext(['action' => 'read-again', 'items' => []]));
})->throws(JobFailed::class);
