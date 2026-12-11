<?php
/**
 * Filename: LinkExtractor.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Finds the links a Teme document draws: to other items, and to
 *              addresses on other sites.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Links;

/**
 * Teme's editor stores an internal link as `teme:content/{item ID}` on a
 * text node's `link` mark, never as an address, so the target is read from
 * the mark itself. Neighbouring text nodes with the same link (a word in bold
 * inside the link, say) are one link, as a reader sees it.
 *
 * An absolute address on the item's own site is neither internal (Teme can't
 * say which item it is) nor external, so it is left out of both counts.
 *
 * @since 1.2.0
 */
final class LinkExtractor
{
    private const INTERNAL = 'teme:content/';

    /**
     * Every link in the document, in reading order.
     *
     * @since 1.2.0
     *
     * @param  array<mixed>  $document  The Tiptap document.
     * @param  string|null  $siteHost  The host of the item's own address, to tell external links apart.
     *
     * @return list<array{target_id: ?string, url: ?string, external: bool, text: string}>
     */
    public static function extract(array $document, ?string $siteHost): array
    {
        $runs = [];
        self::walk($document, $runs);

        $links = [];
        $previous = null;

        foreach ($runs as [$href, $text]) {
            if ($href === null) {
                $previous = null;

                continue;
            }

            // A link split across formatting is one link: join the text.
            if ($previous === $href && $links !== []) {
                $links[array_key_last($links)]['text'] .= $text;

                continue;
            }

            $previous = $href;
            $link = self::classify($href, $siteHost);

            if ($link !== null) {
                $links[] = $link + ['text' => $text];
            } else {
                $previous = null;
            }
        }

        foreach ($links as &$link) {
            $link['text'] = trim($link['text']);
        }

        return $links;
    }

    /**
     * Collects each text node with its link, or null, in document order.
     * Block boundaries break a link, so a run outside text resets it.
     *
     * @param  array<mixed>  $node
     * @param  list<array{0: ?string, 1: string}>  $runs
     */
    private static function walk(array $node, array &$runs): void
    {
        if (($node['type'] ?? null) === 'text') {
            $runs[] = [self::href($node), is_string($node['text'] ?? null) ? $node['text'] : ''];

            return;
        }

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                self::walk($child, $runs);
            }
        }

        $runs[] = [null, ''];
    }

    /**
     * The address on a text node's link mark, if it has one.
     *
     * @param  array<mixed>  $node
     */
    private static function href(array $node): ?string
    {
        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            if (is_array($mark) && ($mark['type'] ?? null) === 'link') {
                $href = $mark['attrs']['href'] ?? null;

                return is_string($href) && $href !== '' ? $href : null;
            }
        }

        return null;
    }

    /**
     * What a link points at, or null for one that counts as neither internal
     * nor external (a mail address, an anchor, or this site's own address).
     *
     * @return array{target_id: ?string, url: ?string, external: bool}|null
     */
    private static function classify(string $href, ?string $siteHost): ?array
    {
        if (str_starts_with($href, self::INTERNAL)) {
            $id = substr($href, strlen(self::INTERNAL));

            return preg_match('/^[0-9A-Za-z]{26}$/', $id) === 1
                ? ['target_id' => $id, 'url' => null, 'external' => false]
                : null;
        }

        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if ($siteHost !== null && $host === strtolower($siteHost)) {
            return null;
        }

        return ['target_id' => null, 'url' => $href, 'external' => true];
    }
}
