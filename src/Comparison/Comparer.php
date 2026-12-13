<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Comparison;

use Closure;
use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Model\VatBreakdown;
use Dealerweb\EInvoice\Pdf\DocumentText;
use Dealerweb\EInvoice\Render\Decimal;
use Dealerweb\EInvoice\Summary;
use Dealerweb\EInvoice\Validation\XPath\Decimal as Number;

/**
 * Looks for the values of an invoice in the text of a PDF - see Comparison.
 *
 * @internal
 */
final class Comparer
{
    /** More accounts, or more amounts of VAT rates, than these are not looked for: no invoice has them. */
    private const MOST = 100;

    /** The payment means that collect the money: direct debit, SEPA direct debit (UNTDID 4461). */
    private const DIRECT_DEBITS = ['49', '59'];

    /** A value longer than this (bytes) is not looked for. */
    private const LONGEST = 200;

    /** Whether what is not found is missing: all of the pages could be read, and nothing had to be recognized. */
    private readonly bool $isReliable;

    /** The text of the pages, as DocumentText divides it. */
    private readonly string $shown;

    private readonly string $recognized;

    private readonly string $hidden;

    public function __construct(DocumentText $text)
    {
        $this->shown = self::plain($text->shown);
        $this->recognized = self::plain($text->recognized);
        $this->hidden = self::plain($text->hidden);
        $this->isReliable = $text->isComplete && trim($this->recognized) === '' && preg_match('/\d/', $this->shown) === 1;
    }

    public function compare(Invoice $invoice): Comparison
    {
        // What follows from the lines as it would be written, in a copy; files attached have no part in it.
        $given = $invoice;
        $invoice = clone $invoice;
        $invoice->attachments = [];
        $facts = Summary::of($invoice->calculate());

        $values = [];
        if ($facts->number !== null) {
            $values[] = new ComparedValue('BT-1', $facts->number, $this->look(
                $facts->number,
                Notation::number(...),
                fn(): bool => preg_match((string) Notation::number((string) $facts->number, alone: false), $this->shown) !== 0,
            ));
        }
        if ($facts->issueDate !== null) {
            $values[] = new ComparedValue('BT-2', $facts->issueDate, $this->lookForDate($facts->issueDate));
        }

        return new Comparison([...$values, ...$this->amounts($invoice, $facts), ...$this->accounts($given)]);
    }

    /**
     * The amounts without VAT, of the VAT and with VAT, but for zero, which pages rarely show.
     *
     * @return list<ComparedValue>
     */
    private function amounts(Invoice $invoice, Summary $facts): array
    {
        // With several rates the pages may show the amounts of each one and no sum.
        $parts = ['BT-109' => [], 'BT-110' => []];
        foreach ($invoice->vatBreakdown as $vat) {
            $parts['BT-109'][] = (string) $vat->taxableAmount;
            $parts['BT-110'][] = (string) $vat->taxAmount;
        }
        $values = [];
        $outcomes = [];
        foreach (['BT-109' => $facts->netAmount, 'BT-110' => $facts->vatAmount, 'BT-112' => $facts->grossAmount] as $id => $amount) {
            if ($amount === null || Decimal::isZero($amount)) {
                continue;
            }
            $outcome = $this->lookForAmount($amount);
            $outcome = $outcome !== Outcome::Shown && $this->showsAll($parts[$id] ?? []) ? Outcome::Shown : $outcome;
            $outcomes[$id] = $outcome;
            $values[] = new ComparedValue($id, $amount, $outcome);
        }
        // A receipt may leave out the amount without VAT, which follows from the two others - or name the rate alone, from
        // which both follow.
        $follows = isset($outcomes['BT-109'], $outcomes['BT-110'], $outcomes['BT-112']) && $outcomes['BT-109'] !== Outcome::Shown && $outcomes['BT-112'] !== Outcome::Missing && self::addUp($facts)
            && ($outcomes['BT-110'] !== Outcome::Missing || $this->showsRateAlone($invoice, (string) $facts->grossAmount));

        return ! $follows ? $values : array_map(static fn(ComparedValue $value): ComparedValue => $value->outcome === Outcome::Missing
            ? new ComparedValue($value->id, $value->value, Outcome::Unclear)
            : $value, $values);
    }

    /**
     * Whether the pages name the VAT rate of an invoice with one rate in place of the amounts: the rate is there, and no
     * amounts make up the gross one with their VAT, at one rate on the pages or at two - those would be other ones than
     * the invoice has. The price of an item and a discount on it do not. Where the page says that the VAT is included at
     * the rate of the invoice, another rate counts only with VAT right beside it: "Service 10 % (incl. VAT)" is a charge.
     */
    private function showsRateAlone(Invoice $invoice, string $gross): bool
    {
        $rates = array_values(array_unique(array_map(static fn(VatBreakdown $vat): string => (string) $vat->rate, $invoice->vatBreakdown)));
        $pattern = count($rates) === 1 && strlen($rates[0]) < self::LONGEST ? Notation::rate($rates[0]) : null;
        if ($pattern === null || preg_match($pattern, $this->shown) !== 1) {
            return false;
        }
        $rate = '(?<![\d.,])(\d{1,2})(?:[.,](\d{1,2}))?\s?%';
        $vat = '(?<!\p{L})(?:mwst|ust|mehrwertsteuer|umsatzsteuer|vat|tva|iva|btw|pdv|moms|mva)(?!\p{L}|\.?\p{Zs}(?:comp|inc|ink))';
        $between = '[^\p{L}\n\d%]{0,5}';
        $found = preg_match((string) Notation::rate($rates[0], included: true), $this->shown) === 1
            ? [...$this->figures("/$rate$between$vat/iu"), ...$this->figures("/$vat$between$rate/iu")]
            : $this->figures("/$rate/u");
        $percent = [];
        foreach ($found as [$integer, $fraction]) {
            $percent[] = (int) $integer * 100 + (int) str_pad($fraction, 2, '0');
        }
        $cents = [];
        foreach ($this->figures('/(?<!\d)(\d{1,3}(?:[.,\p{Zs}]?\d{3}){0,3})[.,](\d{2})(?![.,]?\d)/u') as [$integer, $fraction]) {
            $amount = (int) ((preg_replace('/\D+/u', '', $integer) ?? '') . $fraction);
            $cents[$amount] = $amount;
        }
        // What an amount and its VAT, rounded in one way or another, come to, and the rate.
        $sums = [];
        foreach ($cents as $net) {
            foreach (array_unique($percent) as $rate) {
                $exact = (int) round($net * $rate / 10000);
                for ($vat = max(1, $exact - 2); $vat <= $exact + 2; $vat++) {
                    if (isset($cents[$vat])) {
                        $sums[$net + $vat][$rate] = $rate;
                    }
                }
            }
        }
        $all = (int) round(abs((float) $gross) * 100);
        foreach ($sums as $sum => $at) {
            if ($sum === $all || count($at + ($sums[$all - $sum] ?? $at)) > 1 && isset($sums[$all - $sum])) {
                return false;
            }
        }

        return true;
    }

    /**
     * The figures on the pages that a pattern finds, before and after the point - not more than an invoice has.
     *
     * @return list<array{string, string}>
     */
    private function figures(string $pattern): array
    {
        $figures = [];
        $position = 0;
        while (count($figures) < self::MOST && preg_match($pattern, $this->shown, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            $position = $match[0][1] + strlen($match[0][0]);
            $figures[] = [$match[1][0], $match[2][0] ?? ''];
        }

        return $figures;
    }

    private function lookForAmount(string $amount): Outcome
    {
        return $this->look($amount, Notation::amount(...), fn(): bool => preg_match((string) Notation::amount($amount, alone: false), $this->shown) !== 0);
    }

    /**
     * The accounts to pay to. Pages that name none say nothing about them - it may be part of the picture at the head of
     * a letter, or the money is collected; pages that name another one do. With a direct debit that one may be the account
     * of the buyer.
     *
     * @return list<ComparedValue>
     */
    private function accounts(Invoice $invoice): array
    {
        $accounts = [];
        foreach ($invoice->paymentMeans as $means) {
            $iban = Iban::of($means->accountId);
            if ($iban !== null && ! isset($accounts[$iban])) {
                $outcome = count($accounts) < self::MOST ? $this->look($iban, Notation::iban(...)) : Outcome::Unclear;
                $isCollected = in_array($means->typeCode, self::DIRECT_DEBITS, true);
                $accounts[$iban] = $outcome === Outcome::Missing && $isCollected ? Outcome::Unclear : $outcome;
            }
        }
        $others = in_array(Outcome::Missing, $accounts, true) ? $this->otherAccounts($invoice) : [];

        $values = [];
        foreach ($accounts as $iban => $outcome) {
            $values[] = $outcome !== Outcome::Missing
                ? new ComparedValue('BT-84', $iban, $outcome)
                : new ComparedValue('BT-84', $iban, $others === [] ? Outcome::Unclear : Outcome::Missing, $others);
        }

        return $values;
    }

    /**
     * The accounts on the pages that the invoice names nowhere - not even in a text, or in a part of the document read
     * that the model has no place for.
     *
     * @return list<string>
     */
    private function otherAccounts(Invoice $invoice): array
    {
        $named = json_encode($invoice, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) . ' ' . $invoice->sourceXml();
        $named = preg_replace('/[^A-Z0-9]/', '', strtoupper($named)) ?? '';

        return array_values(array_filter(Iban::in($this->shown), static fn(string $iban): bool => ! str_contains($named, $iban)));
    }

    /**
     * Whether the pages show each of several amounts; one alone is the sum itself.
     *
     * @param list<string> $amounts
     */
    private function showsAll(array $amounts): bool
    {
        $amounts = array_filter($amounts, static fn(string $amount): bool => $amount !== '' && ! Decimal::isZero($amount));
        if (count($amounts) < 2 || count($amounts) > self::MOST) {
            return false;
        }
        foreach ($amounts as $amount) {
            if ($this->lookForAmount($amount) !== Outcome::Shown) {
                return false;
            }
        }

        return true;
    }

    /**
     * Looks for a value that a pattern finds.
     *
     * @param Closure(string, bool=): (string|null) $notation the patterns that find the value
     * @param (Closure(): bool)|null $isSimilar whether the pages show what could be the value in another notation, or a
     *                                          part of a longer one
     */
    private function look(string $value, Closure $notation, ?Closure $isSimilar = null): Outcome
    {
        $isLong = strlen($value) > self::LONGEST;
        $pattern = $isLong ? null : $notation($value);
        $tolerant = $isLong ? null : $notation($value, true);
        if ($pattern === null || $tolerant === null) {
            return Outcome::Unclear;
        }

        return $this->outcome(
            static fn(string $text, bool $recognized): bool => preg_match($recognized ? $tolerant : $pattern, $text) === 1,
            $isSimilar ?? static fn(): bool => false,
        );
    }

    private function lookForDate(string $date): Outcome
    {
        $texts = [];
        $text = static function (string $text) use (&$texts): DateNotation {
            return $texts[$text] ??= new DateNotation($text);
        };

        return $this->outcome(
            static fn(string $shown, bool $recognized): bool => $text($shown)->shows($date, $recognized),
            fn(): bool => $text($this->shown)->resembles($date),
        );
    }

    /**
     * What came of looking for a value: in what a reader sees, then in what a text recognition read - as written, or with the
     * mistakes it makes. What is found only in hidden text, or only nearly (with a letter O for a 0), is not missing.
     *
     * @param Closure(string, bool): bool $shows whether a text shows the value, also with the mistakes of a text recognition
     * @param Closure(): bool $isSimilar
     */
    private function outcome(Closure $shows, Closure $isSimilar): Outcome
    {
        return match (true) {
            $shows($this->shown, false), $shows($this->recognized, false), $shows($this->recognized, true) => Outcome::Shown,
            $this->isReliable && ! $shows($this->shown, true) && ! $shows($this->hidden, false) && ! $isSimilar() => Outcome::Missing,
            default => Outcome::Unclear,
        };
    }

    /**
     * A text with one kind of line ends, a tab where several spaces divide columns, words divided at the end of a line in
     * one, and without the accents that stand as characters of their own after their letter and what has no width.
     */
    private static function plain(string $text): string
    {
        return preg_replace(['/\r\n?/', '/\p{Zs}{2,}/u', '/[\p{M}\p{Cf}]+/u', '/(?<=\p{L})\p{Pd}\n(?=\p{Ll})/u'], ["\n", "\t", '', ''], $text) ?? $text;
    }

    private static function addUp(Summary $facts): bool
    {
        $net = Number::parse((string) $facts->netAmount);
        $vat = Number::parse((string) $facts->vatAmount);
        $gross = Number::parse((string) $facts->grossAmount);

        return $net !== null && $vat !== null && $gross !== null && $net->add($vat)->compare($gross) === 0;
    }
}
