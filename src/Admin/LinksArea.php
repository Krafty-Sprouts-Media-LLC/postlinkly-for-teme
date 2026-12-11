<?php
/**
 * Filename: LinksArea.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The plugin's card under Tools: how far the site has been read,
 *              the button that reads it again, and the settings tab.
 *
 * @package Postlinkly
 *
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Admin;

use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Storage\SuggestionStore;
use RuntimeException;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;

/**
 * The area has one page, with figures and the "Read the whole site again"
 * button; Teme adds the settings tab itself. It keeps no records, so the
 * record methods are never called for it, and say so if they are.
 *
 * The figures describe the site now, not a period: how many articles can be
 * linked to, how many have been read, how many still wait, and how many
 * suggestions people have used.
 *
 * @since 1.1.0
 */
final class LinksArea implements PluginArea
{
    /**
     * @since 1.1.0
     */
    public function __construct(
        private readonly ItemIndex $index,
        private readonly SuggestionStore $suggestions,
    ) {}

    /**
     * @since 1.1.0
     *
     * @return array<string, Figure>
     */
    public function figures(string $page, string $block, AreaContext $context): array
    {
        $counts = $this->index->countsAll();

        return [
            'targets' => Figure::number($counts['targets']),
            'read' => Figure::number($counts['targets'] - $counts['waiting']),
            'waiting' => Figure::number($counts['waiting']),
            'used' => Figure::number($this->suggestions->usedCount()),
        ];
    }

    /**
     * @since 1.1.0
     */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        return new Chart([], []);
    }

    /**
     * @since 1.1.0
     */
    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        return new RowPage([], 0);
    }

    /**
     * @since 1.1.0
     *
     * @return array<string, mixed>|null
     */
    public function values(string $record, string $id, AreaContext $context): ?array
    {
        return null;
    }

    /**
     * @since 1.1.0
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        throw new RuntimeException('Postlinkly keeps no records to save here.');
    }

    /**
     * @since 1.1.0
     *
     * @param  list<string>  $ids
     */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        throw new RuntimeException('Postlinkly keeps no records to act on here.');
    }
}
