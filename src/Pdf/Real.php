<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * A real number, kept as written (595.280) - integers are PHP ints.
 *
 * @internal
 */
final class Real
{
    public function __construct(public readonly string $text) {}

    /**
     * The value of a number object - an integer or a real -, null for any other object.
     */
    public static function value(mixed $object): ?float
    {
        return match (true) {
            is_int($object) => (float) $object,
            $object instanceof self => (float) $object->text,
            default => null,
        };
    }
}
