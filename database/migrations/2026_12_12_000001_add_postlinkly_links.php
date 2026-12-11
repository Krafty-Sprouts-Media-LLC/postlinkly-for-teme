<?php
/**
 * Filename: 2026_12_12_000001_add_postlinkly_links.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Adds the record of the links each published item holds, each
 *              item's link counts, and the link health the lists filter by.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the links table, the count columns and their indexes. Teme runs
     * only up().
     *
     * @since 1.2.0
     */
    public function up(): void
    {
        // One row per link a published item draws: to another item by its
        // ID, or to an address on another site. Rows are replaced each time
        // the item is read, so they always match its published text.
        Schema::create('postlinkly_links', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('source_id', 26);
            $table->string('target_id', 26)->nullable();
            $table->text('url')->nullable();
            $table->boolean('external')->default(false);
            $table->text('text');
            $table->unsignedInteger('position')->default(0);
            $table->index('source_id');
            $table->index('target_id');
        });

        Schema::table('postlinkly_items', function (Blueprint $table): void {
            $table->unsignedInteger('links_in')->default(0);
            $table->unsignedInteger('links_out')->default(0);
            $table->unsignedInteger('external_out')->default(0);
            // Computed by PostgreSQL from the flags and counts the plugin
            // keeps, so the lists' filter can never fall out of step. A
            // filter needs a text column that leads a plain index.
            $table->string('link_health', 16)->storedAs(
                "case when not public then 'not-target' when stale then 'unscanned' when links_in > 0 then 'linked' else 'orphaned' end"
            );
            $table->index('link_health');
        });

        // A day's totals, kept so the overview can chart internal links over
        // time. The plugin writes today's row after each reading run.
        Schema::create('postlinkly_daily', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('internal_links')->default(0);
            $table->unsignedInteger('orphaned')->default(0);
            $table->unsignedInteger('broken')->default(0);
        });

        // Items read before this version have no links recorded. Marking them
        // for scanning keeps them "Not scanned yet" until the next scan reads
        // their links, instead of calling every one of them orphaned.
        DB::table('postlinkly_items')->update(['stale' => true]);
    }
};
