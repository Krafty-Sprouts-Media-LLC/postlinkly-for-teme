<?php
/**
 * Filename: LinksPanel.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The Link suggestions panel in Teme's editor: what Find links
 *              stored for the revision being edited, what the person did
 *              with each suggestion, and how far the site has been read.
 *
 * @package Postlinkly
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Panels;

use Postlinkly\Teme\PostlinklyTeme;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Storage\SuggestionStore;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelView;
use Teme\Contracts\Editor\SuggestedChange;
use Teme\Contracts\Editor\Suggestion;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Teme asks `view()` each time the panel opens and every five seconds while a
 * job runs, and it must answer within 250 ms. So it reads only the plugin's
 * own tables, in three small queries, and the plugin's settings.
 *
 * A suggestion whose target stopped being public is hidden. Teme would
 * refuse it anyway, and record the refusal against the plugin.
 *
 * The Find links fields start from the site's settings, so those stay the
 * defaults while one run can ask for more, or fewer, suggestions.
 *
 * @since 1.0.0
 */
final class LinksPanel implements EditorPanel
{
    /**
     * The panel's id, as the manifest declares it.
     *
     * @since 1.0.0
     */
    public const ID = 'links';

    /**
     * @since 1.0.0
     * @since 1.1.0 Added the $settings parameter.
     */
    public function __construct(
        private readonly SuggestionStore $suggestions,
        private readonly ItemIndex $index,
        private readonly SettingsReader $settings,
    ) {}

    /**
     * @since 1.0.0
     * @since 1.1.0 Adds rows about the site's reading and the article, and the action's saved values.
     * @since 1.2.0 Says what Postlinkly does and what it leaves out, in place of the rows.
     */
    public function view(EditorPanelContext $context): PanelView
    {
        $rows = $this->suggestions->waiting($context->itemId, $context->revisionId, PanelView::MOST_SUGGESTIONS);
        $public = array_fill_keys($this->index->publicAmong(array_map(static fn (object $row): string => $row->target_id, $rows)), true);
        $shown = [];

        foreach ($rows as $row) {
            if (isset($public[$row->target_id])) {
                $shown[] = new Suggestion($row->key, $row->label, $row->detail, SuggestedChange::link($row->phrase, $row->target_id, $row->occurrence));
            }
        }

        $count = count($shown);

        [$status, $tone] = match (true) {
            $count > 0 => [
                ($count === 1 ? '1 suggestion. ' : $count.' suggestions. ')
                .'Posts this article already links to are left out. Links never go inside a heading or an existing link.',
                'info',
            ],
            ! $this->index->hasPublicIn($context->language) => ['Postlinkly is still scanning your site. Try again in a few minutes.', 'neutral'],
            default => ['Postlinkly reads this article and proposes links to your other posts, in your own sentences. It never adds a link you haven’t approved.', 'neutral'],
        };

        return new PanelView(
            $status,
            $tone,
            $shown,
            saved: [
                'most' => $this->setting('max_suggestions', 1, 20),
                'skip' => $this->setting('skip_paragraphs', 0, 10),
            ],
        );
    }

    /**
     * Keeps what the person did, so the target isn't suggested again for
     * this article.
     *
     * @since 1.0.0
     */
    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void
    {
        $this->suggestions->settle($context->itemId, $suggestionId, $used);
    }

    /**
     * A number setting, kept within the bounds its field allows.
     */
    private function setting(string $key, int $min, int $max): int
    {
        return max($min, min($max, $this->settings->int(PostlinklyTeme::SETTINGS, $key)));
    }
}
