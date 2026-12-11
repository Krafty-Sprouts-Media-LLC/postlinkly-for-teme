<?php
/**
 * Filename: PostlinklyTeme.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The class Teme builds for Postlinkly. It is handed Teme's doors
 *              and returns the plugin's hooks, editor panel and jobs.
 *
 * @package Postlinkly
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme;

use Postlinkly\Extension\Filters;
use Postlinkly\Teme\Admin\LinksArea;
use Postlinkly\Teme\Engine\EngineFactory;
use Postlinkly\Teme\Engine\SettingsFilters;
use Postlinkly\Teme\Index\Indexer;
use Postlinkly\Teme\Jobs\FindLinks;
use Postlinkly\Teme\Jobs\IndexSite;
use Postlinkly\Teme\Jobs\PlaceAgain;
use Postlinkly\Teme\Jobs\ReadItem;
use Postlinkly\Teme\Jobs\ReadItems;
use Postlinkly\Teme\Jobs\SuggestLinks;
use Postlinkly\Teme\Links\LinkLocator;
use Postlinkly\Teme\Lists\LinkProfileColumn;
use Postlinkly\Teme\Panels\LinksPanel;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Storage\LinkStore;
use Postlinkly\Teme\Storage\SuggestionStore;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Postlinkly for Teme: suggests internal links in the editor.
 *
 * It is the only class Teme builds; everything else is made here and handed
 * what it needs. Teme hands a constructor only the doors it asks for, so the
 * doors the manifest was granted are added as the features that use them
 * arrive.
 *
 * @since 1.0.0
 */
final class PostlinklyTeme implements HasEditorPanels, HasListColumns, HasPluginArea, Plugin, PluginHasJobs
{
    /**
     * The plugin's settings group, as Teme names it: `plugin.` and the code.
     *
     * @since 1.0.0
     */
    public const SETTINGS = 'plugin.postlinkly';

    private readonly ItemIndex $index;

    private readonly Indexer $indexer;

    private readonly SuggestionStore $suggestions;

    private readonly LinkLocator $locator;

    private readonly LinkStore $links;

    /**
     * Builds the plugin's parts, and routes the core engine's named filters
     * to the plugin's settings before anything can run one.
     *
     * @since 1.0.0
     * @since 1.1.0 Added the $bodies and $jobs parameters.
     *
     * @param  ContentReader  $reader  Reads the draft being edited, and lists published items.
     * @param  ItemBodyReader  $bodies  Reads a published item's text, with no person needed.
     * @param  SettingsReader  $settings  Reads the plugin's settings.
     * @param  Jobs  $jobs  Queues the plugin's background work.
     */
    public function __construct(
        private readonly ContentReader $reader,
        ItemBodyReader $bodies,
        private readonly SettingsReader $settings,
        private readonly Jobs $jobs,
    ) {
        $this->index = new ItemIndex;
        $this->links = new LinkStore;
        $this->indexer = new Indexer($bodies, $this->index, $this->links);
        $this->suggestions = new SuggestionStore;
        $this->locator = new LinkLocator;

        Filters::set_provider(new SettingsFilters($settings));
    }

    /**
     * Keeps the site index in step with content. Each listener runs after
     * the change is saved, and does only quick bookkeeping: reading an
     * article is queued, so the person saving never waits for it.
     *
     * @since 1.0.0
     * @since 1.1.0 Listeners queue jobs instead of reading in the request.
     *
     * @param  Hooks  $hooks  Teme's hook registry.
     */
    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, fn (ContentPublished $hook) => $this->published($hook->item));
        $hooks->on(ContentRestored::class, fn (ContentRestored $hook) => $this->published($hook->item));
        $hooks->on(ContentSaved::class, function (ContentSaved $hook): void {
            // A saved draft doesn't change what visitors read, so the index
            // stays; only suggestions waiting on this draft need placing again.
            if ($this->suggestions->hasWaiting($hook->item->id)) {
                $this->jobs->queue(PlaceAgain::KEY, ['itemId' => $hook->item->id], null, new QueueOptions(10, self::uniqueKey('place', $hook->item->id)));
            }
        });
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $hook) => $this->indexer->withdraw($hook->item->id));
        $hooks->on(ContentTrashed::class, fn (ContentTrashed $hook) => $this->indexer->withdraw($hook->item->id));
        $hooks->on(ContentVisibilityChanged::class, function (ContentVisibilityChanged $hook): void {
            if ($this->indexer->visibilityChanged($hook->item, $hook->to)) {
                $this->queueRead($hook->item->id);
            }
        });
        $hooks->on(ContentDeleted::class, function (ContentDeleted $hook): void {
            $this->indexer->deleted($hook->id);
            $this->suggestions->forget($hook->id);
        });
    }

    /**
     * Returns the plugin's editor panels, by the id the manifest declares.
     *
     * @since 1.0.0
     *
     * @return array<string, EditorPanel>
     */
    public function editorPanels(): array
    {
        return [
            LinksPanel::ID => new LinksPanel($this->suggestions, $this->index, $this->settings),
        ];
    }

    /**
     * Returns the plugin's content-list columns, by the id the manifest
     * declares.
     *
     * @since 1.1.0
     * @since 1.2.0 Links in, links out and link health, in place of the reading state.
     *
     * @return array<string, ListColumn>
     */
    public function listColumns(): array
    {
        return [
            LinkProfileColumn::IN => new LinkProfileColumn($this->index, LinkProfileColumn::IN),
            LinkProfileColumn::OUT => new LinkProfileColumn($this->index, LinkProfileColumn::OUT),
            LinkProfileColumn::HEALTH => new LinkProfileColumn($this->index, LinkProfileColumn::HEALTH),
        ];
    }

    /**
     * Returns Postlinkly's own pages: the site's internal links.
     *
     * @since 1.1.0
     * @since 1.2.0 The overview, link report, orphaned posts and broken links.
     */
    public function pluginArea(): PluginArea
    {
        return new LinksArea($this->links);
    }

    /**
     * Returns a handler for each job the manifest declares.
     *
     * @since 1.0.0
     * @since 1.1.0 Added read-item, place-again and read-items.
     * @since 1.2.0 Added suggest-links.
     *
     * @return array<string, JobHandler>
     */
    public function jobs(): array
    {
        $finder = new FindLinks($this->reader, $this->index, new EngineFactory($this->index), $this->suggestions, $this->locator, $this->settings);

        return [
            IndexSite::KEY => new IndexSite($this->reader, $this->indexer, $this->index, $this->jobs, $this->links),
            ReadItem::KEY => new ReadItem($this->indexer),
            ReadItems::KEY => new ReadItems($this->indexer),
            PlaceAgain::KEY => new PlaceAgain($this->reader, $this->suggestions, $this->locator),
            SuggestLinks::KEY => new SuggestLinks($finder),
            'find-links' => $finder,
        ];
    }

    /**
     * An item was published or restored: a target now, read in the
     * background.
     */
    private function published(ItemRef $item): void
    {
        if ($this->indexer->published($item)) {
            $this->queueRead($item->id);
        }
    }

    /**
     * Queues reading an item's published words. Saving several times in a
     * burst keeps one waiting run, which reads the latest published text.
     */
    private function queueRead(string $itemId): void
    {
        $this->jobs->queue(ReadItem::KEY, ['itemId' => $itemId], null, new QueueOptions(30, self::uniqueKey('read', $itemId)));
    }

    /**
     * A job's unique key for one item. Teme allows only lower-case keys,
     * and an item ID isn't promised to be lower case.
     */
    private static function uniqueKey(string $kind, string $itemId): string
    {
        return $kind.':'.strtolower($itemId);
    }
}
