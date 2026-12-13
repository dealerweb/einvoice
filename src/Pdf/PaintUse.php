<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * What the pages of a PDF paint with that PDF/A has rules for, each with the first page it is on.
 *
 * @internal
 */
final class PaintUse
{
    /** A colour space of the device (DeviceRGB, DeviceCMYK, DeviceGray): how it looks depends on the screen or printer. */
    public const COLOUR = 'colour';

    /** A font that is not embedded, by its name. */
    public const FONT = 'font';

    /** A picture to be smoothed when enlarged (Interpolate). */
    public const INTERPOLATED = 'interpolated';

    /** A picture with another one to take its place (Alternates, OPI). */
    public const ALTERNATE = 'alternate';

    /** A form with another one to take its place (OPI). */
    public const OPI = 'opi';

    /** A program for the printer (PostScript). */
    public const POSTSCRIPT = 'postscript';

    /** A form whose content stands in another PDF (Ref). */
    public const REFERENCE = 'reference';

    /** A content that uses fonts, pictures or colours without naming where it has them from (Resources). */
    public const RESOURCES = 'resources';

    /** A filter that PDF/A does not have, by its name. */
    public const FILTER = 'filter';

    /** The same for a picture that stands in a content itself. */
    public const INLINE_FILTER = 'inline-filter';

    /** A content whose data stands in another file (F). */
    public const EXTERNAL = 'external';

    /** More names of a kind are not kept. */
    private const MAX_NAMES = 1000;

    /** Whether all of the pages could be read. */
    public bool $isComplete = true;

    /** @var list<Dictionary> the pages read, as the file has them */
    public array $pages = [];

    /** @var array<string, array<string, int>> by their kinds: what is used, and the number of the first page */
    private array $used = [];

    public function add(string $kind, int $page, string $name = ''): void
    {
        if (count($this->used[$kind] ?? []) < self::MAX_NAMES) {
            $this->used[$kind][$name] ??= $page;
        }
    }

    /**
     * What is used of a kind, with the number of its first page; a name that looks like a number is an int here.
     *
     * @return array<int|string, int>
     */
    public function of(string $kind): array
    {
        return $this->used[$kind] ?? [];
    }
}
