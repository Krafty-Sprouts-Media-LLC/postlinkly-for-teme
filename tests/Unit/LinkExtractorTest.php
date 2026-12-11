<?php
/**
 * Filename: LinkExtractorTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Tests for finding the links a Teme document draws.
 *
 * @package Postlinkly
 *
 * @since   1.2.0
 */

declare(strict_types=1);

use Postlinkly\Teme\Links\LinkExtractor;
use Postlinkly\Teme\Tests\Support\Documents as D;

const TARGET_A = '01JD00000000000000000000AA';

it('finds internal links by item ID and external links by address', function (): void {
    $links = LinkExtractor::extract(D::doc(D::paragraph(
        'See ',
        ['link' => 'our mold guide', 'to' => TARGET_A],
        ' or ',
        ['link' => 'the CDC', 'href' => 'https://www.cdc.gov/mold'],
        '.',
    )), 'balafama.test');

    expect($links)->toBe([
        ['target_id' => TARGET_A, 'url' => null, 'external' => false, 'text' => 'our mold guide'],
        ['target_id' => null, 'url' => 'https://www.cdc.gov/mold', 'external' => true, 'text' => 'the CDC'],
    ]);
});

it('counts a link split by formatting once', function (): void {
    $document = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'our ', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.TARGET_A]]]],
        ['type' => 'text', 'text' => 'mold', 'marks' => [['type' => 'bold'], ['type' => 'link', 'attrs' => ['href' => 'teme:content/'.TARGET_A]]]],
        ['type' => 'text', 'text' => ' guide', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.TARGET_A]]]],
    ]]]];

    expect(LinkExtractor::extract($document, null))->toHaveCount(1)
        ->and(LinkExtractor::extract($document, null)[0]['text'])->toBe('our mold guide');
});

it('leaves out mail addresses and this site\'s own addresses', function (): void {
    $links = LinkExtractor::extract(D::doc(D::paragraph(
        ['link' => 'write to us', 'href' => 'mailto:hello@example.com'],
        ' ',
        ['link' => 'home', 'href' => 'https://balafama.test/about'],
    )), 'balafama.test');

    expect($links)->toBe([]);
});

it('keeps two links to the same place in different paragraphs apart', function (): void {
    $links = LinkExtractor::extract(D::doc(
        D::paragraph(['link' => 'mold', 'to' => TARGET_A]),
        D::paragraph(['link' => 'mold', 'to' => TARGET_A]),
    ), null);

    expect($links)->toHaveCount(2);
});
