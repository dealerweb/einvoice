<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

use Dealerweb\EInvoice\Labels;

/**
 * A value of the invoice that was looked for on the pages of a PDF, and what came of it.
 */
final readonly class ComparedValue
{
    /**
     * @param string $id the field: BT-1 (invoice number), BT-2 (issue date), BT-109 (amount without VAT), BT-110 (VAT
     *                   amount), BT-112 (amount with VAT) or BT-84 (the account to pay to)
     * @param string $value the value of the invoice: a date as YYYY-MM-DD, an amount as decimal text, an IBAN without
     *                      spaces
     * @param list<string> $instead what the pages show instead where that can be told: the accounts (IBAN) on them that
     *                              the invoice does not name
     */
    public function __construct(
        public string $id,
        public string $value,
        public Outcome $outcome,
        public array $instead = [],
    ) {}

    /**
     * The name of the field (de, en, fr, nl, hr, ro, it), e.g. "Summen › Bruttobetrag" - see Labels::name().
     */
    public function label(string $language = 'en'): string
    {
        return Labels::name($this->id, $language) ?? $this->id;
    }

    /**
     * @return array{id: string, value: string, outcome: string, instead: list<string>}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'value' => $this->value, 'outcome' => $this->outcome->value, 'instead' => $this->instead];
    }
}
