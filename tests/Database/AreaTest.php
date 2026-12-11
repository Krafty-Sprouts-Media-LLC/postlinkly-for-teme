<?php
/**
 * Filename: AreaTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Tests for the plugin's card under Tools.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Postlinkly\Teme\PostlinklyTeme;
use Postlinkly\Teme\Tests\Support\DatabaseTestCase;
use Postlinkly\Teme\Tests\Support\FakeContentReader;
use Postlinkly\Teme\Tests\Support\FakeJobs;
use Postlinkly\Teme\Tests\Support\FakeSettingsReader;
use Teme\Contracts\Admin\AreaContext;

uses(DatabaseTestCase::class);

it('counts the articles it can link to, read and waiting, and the links used', function (): void {
    $reader = new FakeContentReader;
    $plugin = new PostlinklyTeme($reader, $reader, new FakeSettingsReader, new FakeJobs);

    DB::table('postlinkly_items')->insert([
        ['item_id' => 'AREA0000000000000000000001', 'type' => 'post', 'language' => 'en', 'title' => 'Read', 'public' => true, 'stale' => false],
        ['item_id' => 'AREA0000000000000000000002', 'type' => 'post', 'language' => 'fr', 'title' => 'Waiting', 'public' => true, 'stale' => true],
        ['item_id' => 'AREA0000000000000000000003', 'type' => 'post', 'language' => 'en', 'title' => 'Draft', 'public' => false, 'stale' => true],
    ]);
    DB::table('postlinkly_suggestions')->insert([
        ['item_id' => 'AREA0000000000000000000001', 'revision_id' => 'rev1', 'key' => 'link-a', 'target_id' => 'AREA0000000000000000000002',
            'phrase' => 'x', 'occurrence' => 1, 'sentence' => 'x', 'label' => 'x', 'detail' => 'x', 'settled' => 'used'],
        ['item_id' => 'AREA0000000000000000000001', 'revision_id' => 'rev1', 'key' => 'link-b', 'target_id' => 'AREA0000000000000000000003',
            'phrase' => 'y', 'occurrence' => 1, 'sentence' => 'y', 'label' => 'y', 'detail' => 'y', 'settled' => 'discarded'],
    ]);

    $figures = $plugin->pluginArea()->figures('overview', 'site', new AreaContext('01JD00000000000000000ADMIN', 'en', 'UTC'));

    expect(array_map(static fn ($figure) => $figure->value, $figures))->toBe([
        'targets' => 2, 'read' => 1, 'waiting' => 1, 'used' => 1,
    ]);
});
