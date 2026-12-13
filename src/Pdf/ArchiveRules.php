<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Dealerweb\EInvoice\Exception\InvalidPdf;
use Dealerweb\EInvoice\Rules;

/**
 * The rules of PDF/A-3 (ISO 19005-3) that PDFs break in practice and that can be told for sure: how the file names
 * itself, the colours and their profile, fonts that are not embedded, pictures, annotations, forms, actions and
 * embedded files. The measure is veraPDF, whose findings these are - it passes over scripts that only the names of the
 * document list. Whether a PDF is PDF/A-3 says veraPDF: it checks more, down to the glyphs of the fonts.
 *
 * What is damaged is passed over: it is no finding, the check is not complete then.
 *
 * @internal
 */
final class ArchiveRules
{
    /** The kinds of annotations PDF/A-3 has (6.3.1). */
    private const ANNOTATIONS = [
        'Text', 'Link', 'FreeText', 'Line', 'Square', 'Circle', 'Polygon', 'PolyLine', 'Highlight', 'Underline', 'Squiggly', 'StrikeOut',
        'Stamp', 'Caret', 'Ink', 'Popup', 'FileAttachment', 'Widget', 'PrinterMark', 'TrapNet', 'Watermark', 'Redact',
    ];

    /** The kinds of actions it has (6.5.1), and the named ones. */
    private const ACTIONS = ['GoTo', 'GoToR', 'GoToE', 'Thread', 'URI', 'Named', 'SubmitForm'];

    private const NAMED_ACTIONS = ['NextPage', 'PrevPage', 'FirstPage', 'LastPage'];

    /** More annotations, bookmarks, actions and files than these, and more items in their lists, are not looked at. */
    private const MAX_OBJECTS = 1000000;

    /** So many objects are looked through for what a file is associated with: each one read stays in memory. */
    private const MAX_PARTS = 50000;

    /** So many names a finding lists. */
    private const MAX_NAMES = 5;

    /** @var list<string> what is wrong, each with the clause of the standard */
    public array $violations = [];

    /** Whether all of the PDF could be read. */
    public bool $isComplete;

    private int $objects = 0;

    private readonly PaintUse $use;

    /**
     * @param Dictionary|null $invoice the file specification of the invoice, which has rules of its own
     */
    public function __construct(private readonly Document $document, private readonly Dictionary $catalog, string $pdf, ?XmpMetadata $metadata, private readonly ?Dictionary $invoice = null)
    {
        $this->use = PaintReader::read($document);
        $this->isComplete = $this->use->isComplete && ! ($metadata !== null && $metadata->isUnread);
        $checks = [
            fn() => $this->checkFile($pdf),
            fn() => $this->checkIdentification($metadata),
            $this->checkColours(...),
            $this->checkPages(...),
            $this->checkAnnotations(...),
            $this->checkForm(...),
            $this->checkActions(...),
            $this->checkFiles(...),
        ];
        foreach ($checks as $check) {
            try {
                $check();
            } catch (InvalidPdf) {
                $this->isComplete = false;
            }
        }
    }

    private function checkFile(string $pdf): void
    {
        if (preg_match('/^%PDF-1\.[0-7]\s/', $pdf) !== 1) {
            $this->add('The file does not start with the header of a PDF 1.0 to 1.7', '6.1.2');
        } elseif (preg_match('/^%PDF-1\.[0-7][\t\f ]*(?:\r\n|\r|\n)%[\x80-\xFF]{4}/', $pdf) !== 1) {
            $this->add('The header is not followed by a comment with four bytes above 127, which mark the file as binary', '6.1.2');
        }
        $end = strrpos($pdf, '%%EOF');
        if ($end !== false && preg_match('/^(?:\r\n|\r|\n)?\z/', substr($pdf, $end + 5, 3)) !== 1) {
            $this->add('After the end of the PDF (%%EOF) the file goes on', '6.1.3');
        }
        $identifier = $this->document->resolve($this->document->trailer->get('ID'));
        $isNamed = false;
        foreach (is_array($identifier) ? array_slice($identifier, 0, 2) : [] as $part) {
            $part = $this->document->resolve($part);
            $isNamed = $isNamed || ($part instanceof Text && $part->bytes !== '');
        }
        if (! $isNamed) {
            $this->add('The PDF has no file identifier (ID)', '6.1.3');
        }
    }

    private function checkIdentification(?XmpMetadata $metadata): void
    {
        if ($metadata === null) {
            $this->add('The PDF has no XMP metadata that says it is PDF/A-3', '6.6.2.1');

            return;
        }
        if ($metadata->isUnread || $metadata->problem !== null) {
            return;
        }
        $part = $metadata->value(XmpMetadata::PDFA, 'part');
        $level = $metadata->value(XmpMetadata::PDFA, 'conformance');
        if ($part === null) {
            $this->add('The XMP metadata does not say that the PDF is PDF/A-3', '6.6.4');
        } elseif (! ctype_digit($part) || (int) $part !== 3) {
            $this->add('The PDF calls itself PDF/A-' . Rules::excerpt($part . strtolower((string) $level)) . ', not PDF/A-3', '6.6.4');
        } elseif (! in_array($level, ['A', 'B', 'U'], true)) {
            $this->add('The XMP metadata names no conformance level of PDF/A-3 (A, B or U)', '6.6.4');
        }
    }

    /**
     * Colours of the device need a profile that says what they look like, and one for such colours.
     */
    private function checkColours(): void
    {
        $colours = $this->use->of(PaintUse::COLOUR);
        $profile = $this->profile();
        if ($profile === null) {
            if ($colours !== []) {
                $this->add('The PDF has no colour profile for PDF/A (an output intent), which its colours need: ' . self::listed($colours), '6.2.4.3');
            }

            return;
        }
        foreach (['DeviceRGB' => 'RGB ', 'DeviceCMYK' => 'CMYK'] as $space => $needed) {
            if (isset($colours[$space]) && $profile !== $needed && $profile !== '') {
                $this->add('The colour profile of the PDF (its output intent) is for ' . self::plain(trim($profile)) . ', not for the colours in ' . self::listed([$space => $colours[$space]]), '6.2.4.3');
            }
        }
    }

    /**
     * What the profile of the output intent of PDF/A is for, as its header writes it ("RGB ", "CMYK", "GRAY"); null
     * without one, empty for one that cannot be read.
     */
    private function profile(): ?string
    {
        $intents = $this->document->resolve($this->catalog->get('OutputIntents'));
        foreach (is_array($intents) ? $intents : [] as $intent) {
            $intent = $this->document->resolve($intent);
            $profile = $intent instanceof Dictionary && $this->document->name($intent, 'S') === 'GTS_PDFA1' ? $this->document->resolve($intent->get('DestOutputProfile')) : null;
            if ($profile instanceof Stream) {
                try {
                    return substr(Filter::decode($profile, Filter::LIMIT, $this->document->resolve(...)), 16, 4);
                } catch (InvalidPdf) {
                    return '';
                }
            }
        }

        return null;
    }

    private function checkPages(): void
    {
        $findings = [
            [PaintUse::FONT, 'A font is not embedded:', '6.2.11.4.1'],
            [PaintUse::INTERPOLATED, 'A picture is to be smoothed when enlarged (Interpolate)', '6.2.8'],
            [PaintUse::ALTERNATE, 'A picture has another one to take its place (Alternates or OPI)', '6.2.8'],
            [PaintUse::OPI, 'A form has another one to take its place (OPI)', '6.2.9'],
            [PaintUse::POSTSCRIPT, 'The pages hold a program for the printer (PostScript)', '6.2.9'],
            [PaintUse::REFERENCE, 'The pages show the page of another PDF', '6.2.9'],
            [PaintUse::RESOURCES, 'A content does not say itself where its fonts, pictures and colours are (Resources)', '6.2.2'],
            [PaintUse::FILTER, 'A content is packed in a way PDF/A-3 does not have:', '6.1.7.2'],
            [PaintUse::INLINE_FILTER, 'A picture in a content is packed in a way PDF/A-3 does not have:', '6.1.10'],
            [PaintUse::EXTERNAL, 'A content stands in another file', '6.1.7.1'],
        ];
        foreach ($findings as [$kind, $text, $clause]) {
            $used = $this->use->of($kind);
            if ($used !== []) {
                $this->add("$text " . self::listed($used), $clause);
            }
        }
    }

    private function checkAnnotations(): void
    {
        $kinds = [];
        $hidden = null;
        $bare = null;
        $several = null;
        foreach ($this->annotations() as [$annotation, $page]) {
            try {
                $kind = $this->document->name($annotation, 'Subtype') ?? '';
                if (! in_array($kind, self::ANNOTATIONS, true)) {
                    $kinds[self::plain($kind)] ??= $page;
                }
                $flags = Real::value($this->document->resolve($annotation->get('F')));
                // To be printed (4), and not invisible (1), hidden (2), without a view (32) or changing between the two
                // (256); the window of a note may leave it open.
                if ($flags === null ? $kind !== 'Popup' : ((int) $flags & (1 | 2 | 4 | 32 | 256)) !== 4) {
                    $hidden ??= $page;
                }
                $appearance = $this->document->resolve($annotation->get('AP'));
                if (! in_array($kind, ['Popup', 'Link'], true) && $appearance === null && $this->hasArea($annotation)) {
                    $bare ??= $page;
                }
                if ($appearance instanceof Dictionary && array_diff(array_keys($appearance->entries), ['N']) !== []) {
                    $several ??= $page;
                }
            } catch (InvalidPdf) {
                $this->isComplete = false;
            }
        }
        if ($kinds !== []) {
            $this->add('PDF/A-3 does not have annotations of this kind: ' . self::listed($kinds), '6.3.1');
        }
        if ($hidden !== null) {
            $this->add("An annotation is hidden or not set to be printed (page $hidden)", '6.3.2');
        }
        if ($bare !== null) {
            $this->add("An annotation does not bring what it looks like, AP (page $bare)", '6.3.3');
        }
        if ($several !== null) {
            $this->add("An annotation looks different under the mouse or when pressed, AP (page $several)", '6.3.3');
        }
    }

    private function hasArea(Dictionary $annotation): bool
    {
        $place = $this->document->resolve($annotation->get('Rect'));
        $place = is_array($place) ? array_map(fn(mixed $side): ?float => Real::value($this->document->resolve($side)), array_slice($place, 0, 4)) : [];

        return count($place) !== 4 || $place[0] !== $place[2] || $place[1] !== $place[3];
    }

    private function checkForm(): void
    {
        $form = $this->dictionary($this->catalog->get('AcroForm'));
        if ($form !== null && $this->isSet($form, 'NeedAppearances')) {
            $this->add('The program that shows the PDF has to draw the fields of its form (NeedAppearances)', '6.4.1');
        }
        if (($form !== null && $this->has($form, 'XFA')) || $this->isSet($this->catalog, 'NeedsRendering')) {
            $this->add('The PDF holds a form in XML (XFA)', '6.4.2');
        }
        $starts = false;
        foreach ($this->annotations() as [$annotation]) {
            try {
                $starts = $starts || ($this->document->name($annotation, 'Subtype') === 'Widget' && ($this->has($annotation, 'A') || $this->has($annotation, 'AA')));
            } catch (InvalidPdf) {
                $this->isComplete = false;
            }
        }
        foreach ($this->fields() as $field) {
            $starts = $starts || $this->has($field, 'AA');
        }
        if ($starts) {
            $this->add('A field of the form starts an action', '6.4.1');
        }
    }

    /**
     * The fields of the form, with those they are made of.
     *
     * @return list<Dictionary>
     */
    private function fields(): array
    {
        $pending = $this->items($this->dictionary($this->catalog->get('AcroForm'))?->get('Fields'));
        $fields = [];
        while ($pending !== [] && $this->isCounted()) {
            $field = $this->dictionary(array_pop($pending));
            if ($field === null || isset($fields[spl_object_id($field)])) {
                continue;
            }
            $fields[spl_object_id($field)] = $field;
            foreach ($this->items($field->get('Kids')) as $kid) {
                $pending[] = $kid;
            }
        }

        return array_values($fields);
    }

    /**
     * Whether a dictionary has a value for a key - a reference to nothing is none, nor is a damaged one.
     */
    private function has(Dictionary $dictionary, string $key): bool
    {
        try {
            return $this->document->resolve($dictionary->get($key)) !== null;
        } catch (InvalidPdf) {
            return $this->isComplete = false;
        }
    }

    /**
     * Whether a dictionary says true for a key.
     */
    private function isSet(Dictionary $dictionary, string $key): bool
    {
        try {
            return $this->document->resolve($dictionary->get($key)) === true;
        } catch (InvalidPdf) {
            return $this->isComplete = false;
        }
    }

    /**
     * The dictionary a value is; a damaged one is passed over, so that what the others break is found all the same.
     */
    private function dictionary(mixed $value): ?Dictionary
    {
        try {
            $value = $this->document->resolve($value);
        } catch (InvalidPdf) {
            $this->isComplete = false;
        }

        return $value instanceof Dictionary ? $value : null;
    }

    private function checkActions(): void
    {
        $pending = [$this->catalog->get('OpenAction'), ...$this->bookmarks()];
        $additional = [];
        $starts = false;
        foreach ([$this->catalog, ...$this->use->pages] as $holder) {
            $starts = $starts || $this->has($holder, 'AA');
            $additional[] = $holder->get('AA');
        }
        if ($starts) {
            $this->add('Opening, showing or printing the PDF or a page starts an action (AA)', '6.5.2');
        }
        foreach ($this->annotations() as [$annotation]) {
            $pending[] = $annotation->get('A');
            $additional[] = $annotation->get('AA');
        }
        foreach ($this->fields() as $field) {
            $additional[] = $field->get('AA');
        }
        foreach ($additional as $actions) {
            $actions = $this->dictionary($actions);
            foreach ($actions !== null ? $this->items(array_values($actions->entries)) : [] as $action) {
                $pending[] = $action;
            }
        }

        $forbidden = [];
        $names = $this->dictionary($this->catalog->get('Names'));
        if ($names !== null && $this->leaves($names->get('JavaScript')) !== []) {
            $forbidden['JavaScript'] = 0;
        }
        $seen = [];
        while ($pending !== [] && $this->isCounted()) {
            $action = $this->dictionary(array_pop($pending));
            if ($action === null || isset($seen[spl_object_id($action)])) {
                continue;
            }
            $seen[spl_object_id($action)] = true;
            try {
                $kind = $this->document->name($action, 'S');
                // What opens first may also be a place in the document, without a kind.
                if ($kind === null) {
                    continue;
                }
                if (! in_array($kind, self::ACTIONS, true)) {
                    $forbidden[self::plain($kind)] = 0;
                } elseif ($kind === 'Named' && ! in_array($this->document->name($action, 'N'), self::NAMED_ACTIONS, true)) {
                    $forbidden[self::plain($this->document->name($action, 'N') ?? $kind)] = 0;
                }
                $next = $this->document->resolve($action->get('Next'));
                foreach (is_array($next) ? $this->items($next) : [$next] as $other) {
                    $pending[] = $other;
                }
            } catch (InvalidPdf) {
                $this->isComplete = false;
            }
        }
        if ($forbidden !== []) {
            $this->add('PDF/A-3 does not have actions of this kind: ' . self::listed($forbidden), '6.5.1');
        }
    }

    /**
     * The actions of the bookmarks.
     *
     * @return list<mixed>
     */
    private function bookmarks(): array
    {
        $actions = [];
        $seen = [];
        $pending = [$this->dictionary($this->catalog->get('Outlines'))?->get('First')];
        while ($pending !== [] && $this->isCounted()) {
            $bookmark = $this->dictionary(array_pop($pending));
            if ($bookmark === null || isset($seen[spl_object_id($bookmark)])) {
                continue;
            }
            $seen[spl_object_id($bookmark)] = true;
            $actions[] = $bookmark->get('A');
            $pending[] = $bookmark->get('Next');
            $pending[] = $bookmark->get('First');
        }

        return $actions;
    }

    /**
     * The files embedded beside the invoice, which has rules of its own.
     */
    private function checkFiles(): void
    {
        $files = $this->leaves($this->dictionary($this->catalog->get('Names'))?->get('EmbeddedFiles'));
        $holders = [$this->catalog, ...$this->use->pages];
        foreach ($this->annotations() as [$annotation]) {
            // Only an annotation that is a file has one (FS) - other kinds have none.
            $holders[] = $annotation;
            $files[] = $annotation->get('FS');
        }
        $associated = [];
        foreach ($holders as $holder) {
            foreach ([$this->dictionary($holder->get('AF')), ...$this->items($holder->get('AF'))] as $file) {
                $file = $this->dictionary($file);
                if ($file !== null) {
                    $files[] = $file;
                    $associated[spl_object_id($file)] = true;
                }
            }
        }

        $found = [];
        $seen = [];
        $loose = [];
        foreach ($files as $file) {
            $file = $this->dictionary($file);
            if ($file === null || $file === $this->invoice || isset($seen[spl_object_id($file)])) {
                continue;
            }
            $seen[spl_object_id($file)] = true;
            try {
                $embedded = $this->document->resolve($file->get('EF'));
                if (! $embedded instanceof Dictionary) {
                    continue;
                }
                $plain = $this->document->resolve($file->get('F'));
                $unicode = $this->document->resolve($file->get('UF'));
                $name = self::plain($unicode instanceof Text ? $unicode->utf8() : ($plain instanceof Text ? $plain->utf8() : ''));
                if (! isset($associated[spl_object_id($file)])) {
                    $loose[spl_object_id($file)] = $name;
                }
                if (! $plain instanceof Text || ! $unicode instanceof Text) {
                    $found['lacks one of its two names, F and UF'][$name] = 0;
                }
                if ($this->document->name($file, 'AFRelationship') === null) {
                    $found['does not say what it is to the document, AFRelationship'][$name] = 0;
                }
                $stream = $this->document->resolve($embedded->get('F') ?? $embedded->get('UF'));
                if ($stream instanceof Stream && preg_match('~^[-\w+.]+/[-\w+.]+$~', $this->document->name($stream->dictionary, 'Subtype') ?? '') !== 1) {
                    $found['does not say what it is, its MIME type'][$name] = 0;
                }
            } catch (InvalidPdf) {
                $this->isComplete = false;
            }
        }
        foreach ($loose === [] ? [] : $this->withoutAssociation($loose) as $name) {
            $found['is not associated with the document or a part of it, AF'][$name] = 0;
        }
        foreach ($found as $what => $names) {
            $this->add("An embedded file $what: " . self::listed($names), '6.8');
        }
    }

    /**
     * Those of the files that no part of the document is associated with either: a part may be any object, such as an
     * element of the structure, a form or a picture - only now all of them are looked through. None where they cannot
     * all be: what is associated with the file may be in the rest.
     *
     * @param array<int, string> $files the names by the ids of their file specifications
     * @return array<int, string>
     */
    private function withoutAssociation(array $files): array
    {
        $seen = [];
        $pending = [$this->catalog];
        $parts = 0;
        try {
            while ($pending !== [] && $files !== []) {
                $value = $this->document->resolve(array_pop($pending));
                $value = $value instanceof Stream ? $value->dictionary : $value;
                if ($value instanceof Dictionary) {
                    if (isset($seen[spl_object_id($value)])) {
                        continue;
                    }
                    $seen[spl_object_id($value)] = true;
                    $associated = $this->document->resolve($value->get('AF'));
                    foreach (is_array($associated) ? $associated : [$associated] as $file) {
                        $file = $this->document->resolve($file);
                        if ($file instanceof Dictionary) {
                            unset($files[spl_object_id($file)]);
                        }
                    }
                    $value = $value->entries;
                }
                $value = is_array($value) ? $value : [];
                $inner = array_filter($value, static fn(mixed $item): bool => $item instanceof Reference || $item instanceof Dictionary || is_array($item));
                // Numbers and names lead on to no file, but take some of the memory: ten of them count as one part.
                $parts += 1 + count($inner) + intdiv(count($value), 10);
                if ($parts > self::MAX_PARTS) {
                    throw new InvalidPdf('The PDF has more parts than are looked through.');
                }
                foreach ($inner as $item) {
                    $pending[] = $item;
                }
            }
        } catch (InvalidPdf) {
            $this->isComplete = false;

            return [];
        }

        return $files;
    }

    /**
     * The values of a name tree.
     *
     * @return list<mixed>
     */
    private function leaves(mixed $root): array
    {
        $values = [];
        $seen = [];
        $pending = [$root];
        while ($pending !== [] && $this->isCounted()) {
            $node = $this->dictionary(array_pop($pending));
            if ($node === null || isset($seen[spl_object_id($node)])) {
                continue;
            }
            $seen[spl_object_id($node)] = true;
            foreach ($this->items($node->get('Names')) as $index => $value) {
                if ($index % 2 === 1) {
                    $values[] = $value;
                }
            }
            foreach ($this->items($node->get('Kids')) as $kid) {
                $pending[] = $kid;
            }
        }

        return $values;
    }

    /**
     * The annotations with the numbers of their pages.
     *
     * @return iterable<array{Dictionary, int}>
     */
    private function annotations(): iterable
    {
        foreach ($this->use->pages as $index => $page) {
            foreach ($this->items($page->get('Annots')) as $annotation) {
                $annotation = $this->dictionary($annotation);
                if ($annotation !== null) {
                    yield [$annotation, $index + 1];
                }
            }
        }
    }

    /**
     * The items of an array, none of a damaged one or where there are more than any document has: many objects may
     * share one.
     *
     * @return list<mixed>
     */
    private function items(mixed $array): array
    {
        try {
            $array = $this->document->resolve($array);
        } catch (InvalidPdf) {
            $this->isComplete = false;
        }

        return is_array($array) && $this->isCounted(count($array)) ? array_values($array) : [];
    }

    /**
     * Counts what is looked at: false once it is more than any document has.
     */
    private function isCounted(int $count = 1): bool
    {
        $this->objects += $count;
        if ($this->objects > self::MAX_OBJECTS) {
            $this->isComplete = false;

            return false;
        }

        return true;
    }

    private function add(string $violation, string $clause): void
    {
        $this->violations[] = "$violation (ISO 19005-3, $clause).";
    }

    /**
     * Names with the first page each is on (0: none), the first ones of many.
     *
     * @param array<int|string, int> $names
     */
    private static function listed(array $names): string
    {
        $listed = [];
        foreach (array_slice($names, 0, self::MAX_NAMES, true) as $name => $page) {
            $listed[] = trim($name . ($page === 0 ? '' : " (page $page)"));
        }
        $more = count($names) - count($listed);

        return implode(', ', $listed) . ($more > 0 ? " and $more more" : '');
    }

    private static function plain(string $name): string
    {
        return $name === '' ? 'one without a name' : Rules::excerpt(mb_scrub($name, 'UTF-8'));
    }
}
