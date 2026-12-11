<?php
/**
 * Filename: Indexer.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Keeps the site index and its stem counts in step with what
 *              happens to content: published, withdrawn, deleted.
 *
 * @package Postlinkly
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Postlinkly\Teme\Index;

use Postlinkly\Suggestion\CandidateWordMapBuilder;
use Postlinkly\Teme\Document\DocumentText;
use Postlinkly\Teme\Links\LinkExtractor;
use Postlinkly\Teme\Storage\ItemIndex;
use Postlinkly\Teme\Storage\LinkStore;
use Postlinkly\Teme\Storage\StemFrequencies;
use Postlinkly\Text\IgnoreWords;
use Postlinkly\Text\StemmerLoader;
use Postlinkly\Text\WordTokenizer;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ReadRefused;

/**
 * Applies each change to the index.
 *
 * The rule it keeps: the stem counts always equal the stems of the rows
 * that are link targets and have words. Every change of a row's target flag,
 * words or language goes through {@see sync()}, which applies the
 * difference.
 *
 * A target's words come from its published revision, the text a visitor
 * reads, through {@see ItemBodyReader}. That needs no person, so a scheduled
 * publication is read like any other, and saving a draft never changes the
 * index: the published words only change when the item is published again.
 *
 * Only `ContentPublished` (with a live address) and the hourly job's walk of
 * `published()` make an item a target. Hooks only mark a target for reading;
 * the `read-item` job reads it outside the request that changed it.
 *
 * @since 1.0.0
 */
final class Indexer
{
    /** @var array<string, WordTokenizer> Tokenizers by language. */
    private array $tokenizers = [];

    /**
     * @since 1.0.0
     * @since 1.1.0 Reads published text through ItemBodyReader instead of ContentReader.
     * @since 1.2.0 Added the $links parameter.
     */
    public function __construct(
        private readonly ItemBodyReader $bodies,
        private readonly ItemIndex $index,
        private readonly LinkStore $links,
    ) {}

    /**
     * An item was published, or published again with a new revision. Answers
     * whether it is a target whose words now need reading.
     *
     * @since 1.0.0
     * @since 1.1.0 Takes no person, and answers whether the item needs reading.
     */
    public function published(ItemRef $item): bool
    {
        if ($item->status !== 'published' || $item->url === null) {
            $this->withdraw($item->id);

            return false;
        }

        $this->listed($item);
        $this->index->markStale($item->id);

        return true;
    }

    /**
     * An item was listed by `published()`: it is a target now. Its words are
     * read later if they're stale.
     *
     * @since 1.0.0
     * @since 1.2.0 Keeps the link counts in step: its own links start counting, and a new row learns its inbound links.
     */
    public function listed(ItemRef $item): void
    {
        $before = $this->index->find($item->id);
        $this->index->touch($item);
        // The words don't change here, only whether they count.
        $this->sync($before, true, $before === null ? null : ItemIndex::words($before->words), $item->language);
        $this->index->setPublic($item->id, true);

        // Links to an item may have been recorded before it had a row here.
        if ($before === null) {
            $this->links->recount([$item->id]);
        }

        if ($before === null || ! $before->public) {
            $this->links->sourceChanged($item->id);
        }
    }

    /**
     * An item's visibility changed. Answers whether it is a target whose
     * words now need reading.
     *
     * @since 1.0.0
     * @since 1.1.0 Takes no person, and answers whether the item needs reading.
     */
    public function visibilityChanged(ItemRef $item, string $to): bool
    {
        if ($to === 'public') {
            return $this->published($item);
        }

        // Private, protected, or a visibility a later Teme adds: anything but
        // public is deliberately not a target, since a visitor can't open it.
        $this->withdraw($item->id);

        return false;
    }

    /**
     * An item stopped being a target: unpublished, trashed, hidden.
     *
     * @since 1.0.0
     * @since 1.2.0 Its links stop counting toward the items they point to.
     */
    public function withdraw(string $itemId): void
    {
        $row = $this->index->find($itemId);

        if ($row === null || ! $row->public) {
            return;
        }

        $this->sync($row, false, ItemIndex::words($row->words), $row->language);
        $this->index->setPublic($itemId, false);
        $this->links->sourceChanged($itemId);
    }

    /**
     * An item was deleted for good.
     *
     * @since 1.0.0
     * @since 1.2.0 Forgets the links it held.
     */
    public function deleted(string $itemId): void
    {
        $this->withdraw($itemId);
        $this->links->forget($itemId);
        $this->index->forget($itemId);
    }

    /**
     * Reads an item again now, as a list action asks: a published, public
     * item becomes a target with its current words, and anything else stops
     * being one. Answers the item when it is a target.
     *
     * @since 1.1.0
     */
    public function refresh(string $itemId): ?ItemRef
    {
        $item = $this->read($itemId);

        if ($item === null || $item->url === null) {
            $this->withdraw($itemId);

            return null;
        }

        $this->listed($item);

        return $item;
    }

    /**
     * Reads an item's published revision and records its words. Answers the
     * item when it was read, or null when Teme refused.
     *
     * A refusal means the item isn't published and public any more, or is
     * too large to read in one piece. Its old words stop counting and it is
     * recorded as read with none, so it isn't asked for again every hour;
     * whether it is a target is still the hourly listing's call.
     *
     * @since 1.0.0
     * @since 1.1.0 Reads the published revision with no person, and answers the item or null.
     * @since 1.2.0 Also records the links the published text holds.
     */
    public function read(string $itemId): ?ItemRef
    {
        $before = $this->index->find($itemId);

        try {
            $body = $this->bodies->body($itemId);
        } catch (ReadRefused) {
            if ($before !== null) {
                $this->sync($before, $before->public, [], $before->language);
                $this->index->record($itemId, (string) $before->revision_id, []);
                $this->links->forget($itemId);
            }

            return null;
        }

        $row = $this->index->touch($body->item);
        $language = $body->item->language;
        $words = CandidateWordMapBuilder::build(
            $body->item->title,
            DocumentText::read($body->document)->fullText,
            $this->tokenizer($language),
        );

        $this->sync($before, $row->public, $words, $language);
        $this->index->record($itemId, $body->revisionId, $words);

        // The item's own address tells its site's links apart from external ones.
        $host = $body->item->url === null ? null : parse_url($body->item->url, PHP_URL_HOST);
        $this->links->replace($itemId, LinkExtractor::extract($body->document, is_string($host) ? $host : null));

        return $body->item;
    }

    /**
     * Applies the difference between the stems a row contributed before and
     * the stems it contributes after, by language.
     *
     * A row contributes its stems only while it is a target with words read.
     * Stems are counted once per item however often they occur, because the
     * table holds document frequency.
     *
     * @param  object{public: bool, words: ?string, language: string}|null  $before
     * @param  array<string, int>|null  $wordsAfter  Null when the words haven't been read.
     */
    private function sync(?object $before, bool $publicAfter, ?array $wordsAfter, string $languageAfter): void
    {
        $old = $before !== null && $before->public ? array_keys(ItemIndex::words($before->words)) : [];
        $new = $publicAfter && $wordsAfter !== null ? array_keys($wordsAfter) : [];

        $oldLanguage = $before->language ?? $languageAfter;

        if ($oldLanguage !== $languageAfter) {
            $this->apply($oldLanguage, array_fill_keys($old, -1));
            $this->apply($languageAfter, array_fill_keys($new, 1));

            return;
        }

        $delta = array_fill_keys(array_diff($new, $old), 1) + array_fill_keys(array_diff($old, $new), -1);
        $this->apply($languageAfter, $delta);
    }

    /**
     * Applies stem changes to one language's counts.
     *
     * @param  array<string, int>  $delta
     */
    private function apply(string $language, array $delta): void
    {
        if ($delta !== []) {
            (new StemFrequencies($language))->apply_delta($delta, 0);
        }
    }

    /**
     * The tokenizer for a language, made once. Its stemmer follows the
     * item's language, so each language's stems are counted in its own terms.
     */
    private function tokenizer(string $language): WordTokenizer
    {
        return $this->tokenizers[$language] ??= new WordTokenizer((new StemmerLoader)->for_locale($language), new IgnoreWords);
    }
}
