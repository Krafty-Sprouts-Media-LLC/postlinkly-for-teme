<?php
/**
 * Filename: 2026_12_11_000001_add_postlinkly_item_state.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Adds each indexed item's state, read by the content lists'
 *              "Link suggestions" filter.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the column and the index the filter needs. Teme runs only up().
     *
     * @since 1.1.0
     */
    public function up(): void
    {
        Schema::table('postlinkly_items', function (Blueprint $table): void {
            // Computed by PostgreSQL from the two flags the plugin already
            // keeps, so it can never fall out of step with them. Teme's list
            // filter needs a text column that leads a plain index.
            $table->string('state', 16)->storedAs("case when not public then 'not-target' when stale then 'waiting' else 'read' end");
            $table->index('state');
        });
    }
};
