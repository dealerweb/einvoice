<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

/**
 * Whether the pages of a PDF show what the invoice says (Invoice::compareWithPdf(), Invoice::compareWithOcrText()): its
 * number and issue date, the amounts without VAT, of the VAT and with VAT, and the account to pay to.
 *
 * A PDF does not say what its texts mean. So each value of the invoice is looked for on the pages, in the notations in
 * use ("1.234,56", "1,234.56", "11.12.26", "11 décembre 2026"). What is missing on pages that can be read is a
 * difference; what is there may still be something else than the invoice says - a hint for a person, no proof.
 */
final readonly class Comparison
{
    /**
     * @param list<ComparedValue> $values the values looked for - those the invoice has; amounts of zero are left out
     */
    public function __construct(public array $values) {}

    /**
     * Whether the pages show every value looked for.
     */
    public function matches(): bool
    {
        return $this->values !== [] && count($this->with(Outcome::Shown)) === count($this->values);
    }

    /**
     * The values that are missing on the pages: where the PDF and the invoice differ. Empty where nothing is wrong - and
     * where the pages cannot be read (matches() is false then, the values are unclear).
     *
     * @return list<ComparedValue>
     */
    public function differences(): array
    {
        return $this->with(Outcome::Missing);
    }

    /**
     * @return list<ComparedValue>
     */
    private function with(Outcome $outcome): array
    {
        return array_values(array_filter($this->values, static fn(ComparedValue $value): bool => $value->outcome === $outcome));
    }

    /**
     * @return array{matches: bool, values: list<array{id: string, value: string, outcome: string, instead: list<string>}>}
     */
    public function toArray(): array
    {
        return [
            'matches' => $this->matches(),
            'values' => array_map(static fn(ComparedValue $value): array => $value->toArray(), $this->values),
        ];
    }
}
