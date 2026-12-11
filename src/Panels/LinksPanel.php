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
use Teme\Contracts\Editor\PanelRow;
use Teme\Contracts\Editor\PanelView;
use Teme\Contracts\Editor\SuggestedChange;
use Teme\Contracts\Editor\Suggestion;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Teme asks `view()` each time the panel opens and every five seconds while a
 * job runs, and it must answer within 250 ms. So it reads only the plugin's
 * own tables, in four small queries, and the plugin's settings.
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

        $counts = $this->index->countsIn($context->language);
        $count = count($shown);

        [$status, $tone] = match (true) {
            $count > 0 => [$count === 1 ? '1 link suggestion' : $count.' link suggestions', 'info'],
            $counts['targets'] === 0 => ['Postlinkly is still reading your site. Try again in a few minutes.', 'neutral'],
            default => ['No suggestions yet. Press Find links.', 'neutral'],
        };

        return new PanelView(
            $status,
            $tone,
            $shown,
            $this->rows($context->itemId, $counts),
            saved: [
                'most' => $this->setting('max_suggestions', 1, 20),
                'skip' => $this->setting('skip_paragraphs', 0, 10),
            ],
            rowsHeading: 'About these links',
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
     * What the panel knows about the article and the site, as label and
     * value lines.
     *
     * @param  array{targets: int, waiting: int}  $counts
     *
     * @return list<PanelRow>
     */
    private function rows(string $itemId, array $counts): array
    {
        $history = $this->suggestions->history($itemId);
        $rows = [new PanelRow('Articles it can link to', number_format($counts['targets']))];

        $rows[] = $counts['waiting'] > 0
            ? new PanelRow('Still reading', number_format($counts['waiting']).' articles', 'warn')
            : new PanelRow('Site reading', 'Up to date', 'ok');

        if ($history->lastFound !== null) {
            $rows[] = new PanelRow('Last looked for links', $history->lastFound);
        }

        if ($history->used + $history->discarded > 0) {
            $rows[] = new PanelRow('Your choices here', $history->used.' used, '.$history->discarded.' discarded');
        }

        return $rows;
    }

    /**
     * A number setting, kept within the bounds its field allows.
     */
    private function setting(string $key, int $min, int $max): int
    {
        return max($min, min($max, $this->settings->int(PostlinklyTeme::SETTINGS, $key)));
    }
}
