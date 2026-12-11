<?php
/**
 * Filename: AreaTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Tests for the link record and Postlinkly's own pages: the
 *              overview, link report, orphaned posts and broken links.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

use Postlinkly\Teme\PostlinklyTeme;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Tests\Support\DatabaseTestCase;
use Postlinkly\Teme\Tests\Support\Documents as D;
use Postlinkly\Teme\Tests\Support\FakeContentReader;
use Postlinkly\Teme\Tests\Support\FakeHooks;
use Postlinkly\Teme\Tests\Support\FakeJobContext;
use Postlinkly\Teme\Tests\Support\FakeJobs;
use Postlinkly\Teme\Tests\Support\FakeSettingsReader;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\WriteRefused;

uses(DatabaseTestCase::class);

const MOLD = 'MOLD0000000000000000000001';
const BOOTS = 'BOOTS000000000000000000001';
const TOWEL = 'TOWEL000000000000000000001';
const GONE = 'GONE0000000000000000000001';

/**
 * Three published posts: boots links to mold twice and to a draft that was
 * never published, and out to another site; towels links to mold; nothing
 * links to boots or towels.
 *
 * @return array{0: FakeContentReader, 1: FakeHooks, 2: PostlinklyTeme}
 */
function linkedSite(): array
{
    $reader = new FakeContentReader;
    $hooks = new FakeHooks;
    $jobs = new FakeJobs;
    $plugin = new PostlinklyTeme($reader, $reader, new FakeSettingsReader, $jobs);
    $plugin->register($hooks);
    $jobs->runWith($plugin->jobs());

    $posts = [
        MOLD => ['What Is a Mold?', D::doc(D::paragraph('Mold grows where it is damp.'))],
        BOOTS => ['How to Clean Hiking Boots', D::doc(D::paragraph(
            'Damp boots grow ', ['link' => 'mold', 'to' => MOLD], '. Read ', ['link' => 'more about mold', 'to' => MOLD],
            ', the ', ['link' => 'old guide', 'to' => GONE], ' and ', ['link' => 'the CDC', 'href' => 'https://www.cdc.gov/mold'], '.',
        ))],
        TOWEL => ['How Many Towels Do You Have?', D::doc(D::paragraph('Damp towels grow ', ['link' => 'mold', 'to' => MOLD], '.'))],
    ];

    foreach ($posts as $id => [$title, $body]) {
        $hooks->send(new ContentPublished($reader->put($id, $title, $body), 'rev', true, FakeContentReader::now(), null));
    }

    return [$reader, $hooks, $plugin];
}

function areaContext(?AreaPeriod $period = null): AreaContext
{
    return new AreaContext('01JD00000000000000000ADMIN', 'en', 'UTC', ['manage'], $period);
}

function tableQuery(string $search = '', ?string $sort = null): TableQuery
{
    return new TableQuery(1, 25, $search, [], $sort, 'desc');
}

it('records each post\'s links and counts links in, out and external', function (): void {
    linkedSite();
    $index = new ItemIndex;

    expect($index->linkProfilesOf([MOLD, BOOTS, TOWEL]))->toEqual([
        MOLD => ['links_in' => 3, 'links_out' => 0, 'external_out' => 0, 'health' => 'linked'],
        BOOTS => ['links_in' => 0, 'links_out' => 3, 'external_out' => 1, 'health' => 'orphaned'],
        TOWEL => ['links_in' => 0, 'links_out' => 1, 'external_out' => 0, 'health' => 'orphaned'],
    ]);
});

it('stops counting a post\'s links when it is unpublished, and forgets them when it is deleted', function (): void {
    [$reader, $hooks] = linkedSite();

    $hooks->send(new ContentUnpublished($reader->put(TOWEL, 'How Many Towels Do You Have?', D::doc(D::paragraph('x')), 'draft'), null, null));
    expect((new ItemIndex)->linkProfilesOf([MOLD])[MOLD]['links_in'])->toBe(2);

    $hooks->send(new ContentDeleted(BOOTS, 'post', 'How to Clean Hiking Boots', null));
    expect((new ItemIndex)->linkProfilesOf([MOLD])[MOLD]['health'])->toBe('orphaned');
});

it('shows the site\'s figures on the overview', function (): void {
    [, , $plugin] = linkedSite();

    $figures = $plugin->pluginArea()->figures('overview', 'links', areaContext());

    expect(array_map(static fn ($figure) => $figure->value, $figures))->toBe([
        'internal' => 4, 'orphaned' => 2, 'broken' => 1, 'per-post' => '1.3',
    ]);
});

it('lists every post\'s links in the link report, most linked first', function (): void {
    [, , $plugin] = linkedSite();

    $page = $plugin->pluginArea()->rows('posts', tableQuery(), areaContext());

    expect($page->total)->toBe(3)
        ->and($page->rows[0]->id)->toBe(MOLD)
        ->and($page->rows[0]->cells['links-in']->value)->toBe(3)
        ->and($page->rows[0]->cells['health']->value)->toBe('Linked');
});

it('lists orphaned posts', function (): void {
    [, , $plugin] = linkedSite();

    $page = $plugin->pluginArea()->rows('orphans', tableQuery(), areaContext());

    expect(array_map(static fn ($row) => $row->id, $page->rows))->toEqualCanonicalizing([BOOTS, TOWEL]);
});

it('lists broken links with why readers can\'t open them', function (): void {
    [, , $plugin] = linkedSite();

    $page = $plugin->pluginArea()->rows('broken', tableQuery(), areaContext());

    expect($page->total)->toBe(1)
        ->and($page->rows[0]->cells['text']->value)->toBe('old guide')
        ->and($page->rows[0]->cells['post']->value)->toBe('How to Clean Hiking Boots')
        ->and($page->rows[0]->cells['why']->value)->toBe('Not found');
});

it('opens a post\'s record with its links, and refuses to save it', function (): void {
    [, , $plugin] = linkedSite();
    $area = $plugin->pluginArea();

    $values = $area->values('posts', MOLD, areaContext());

    expect($values['links_in'] ?? '')->toContain('“mold” in How Many Towels Do You Have?')
        ->and($values['links_out'] ?? '')->toBe('None.');

    $area->save('posts', MOLD, [], areaContext());
})->throws(WriteRefused::class);

it('charts internal links from each day\'s recorded total', function (): void {
    [, , $plugin] = linkedSite();
    $plugin->jobs()['index-site']->handle(new FakeJobContext);
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $weekAgo = (new DateTimeImmutable('-6 days'))->format('Y-m-d');

    $chart = $plugin->pluginArea()->chart('overview', 'history', areaContext(new AreaPeriod(AreaPeriod::LAST_7_DAYS, $weekAgo, $today, $weekAgo, $today)));

    $values = $chart->series['internal'];

    expect($chart->labels)->toHaveCount(7)
        ->and($chart->labels[6])->toBe($today)
        ->and($values[6])->toBe(4)
        ->and($values[0])->toBe(0);
});
