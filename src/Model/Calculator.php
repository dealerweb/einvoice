<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Model;

use Dealerweb\EInvoice\Invoice;
use Dealerweb\EInvoice\Validation\XPath\Decimal;

/**
 * Completes an invoice by what follows from its lines and its allowances and charges (EN 16931, BR-CO-10 to BR-CO-17
 * and the rules of the lines): the amount of an allowance or charge from its percentage, the net amount of a line, the
 * VAT breakdown, the totals, the amount of a withholding tax from its taxable amount and rate and their total (Peppol
 * in Italy). What is given stays - the validator checks it -, but for an entry of nothing of a category
 * only lines that do not count have, which the rules of EXTENDED-CTC-FR refuse (COUNTED_CATEGORIES); what cannot be
 * calculated because a value it needs is missing stays empty. Amounts are rounded to two decimals, half away from
 * zero; exact decimals throughout.
 *
 * @internal used by Invoice::calculate() and the generator
 */
final class Calculator
{
    /**
     * The VAT breakdown names every category of a line, also one that only lines that do not count have (a group or
     * information line, counted()), with nothing from them: the rules of Factur-X EXTENDED ask for an entry of every
     * category a line has but B, Split payment (BR-FXEXT-S-01 and its siblings of the other categories read every
     * line, their condition on the subtype does not apply); B gets one as well, the rules take it.
     */
    public const EVERY_CATEGORY = 'every';

    /**
     * The VAT breakdown names only the categories of what counts: an entry of nothing given for a category that only
     * lines that do not count have is left out - the rules of EXTENDED-CTC-FR refuse it (BR-FREXT-S-01 and its
     * siblings), it is the one EVERY_CATEGORY adds.
     */
    public const COUNTED_CATEGORIES = 'counted';

    /**
     * @param string|null $categories EVERY_CATEGORY, COUNTED_CATEGORIES, or null (calculate()): the categories of what
     *                                counts, no entry added or left out for lines that do not count
     */
    public static function complete(Invoice $invoice, ?string $categories = null): void
    {
        foreach ($invoice->lines as $line) {
            self::line($line);
        }
        foreach ([...$invoice->allowances, ...$invoice->charges] as $allowanceCharge) {
            self::allowanceCharge($allowanceCharge);
        }
        self::vatBreakdown($invoice, $categories);
        self::totals($invoice);
        self::withholdingTaxes($invoice);
    }

    /**
     * The withholding taxes (Peppol in Italy): the amount of each from its taxable amount and rate, their total. The
     * total does not change the amount due - AgID's examples give it as the paid amount (BT-113) where the buyer pays
     * the withheld amount to the tax office.
     */
    private static function withholdingTaxes(Invoice $invoice): void
    {
        foreach ($invoice->withholdingTaxes as $tax) {
            if (! self::given($tax->amount) && self::given($tax->taxableAmount) && self::given($tax->rate)) {
                $tax->amount = self::tax($tax->taxableAmount, $tax->rate);
            }
        }
        if (! self::given($invoice->totals->withholdingTaxAmount) && $invoice->withholdingTaxes !== []) {
            $invoice->totals->withholdingTaxAmount = self::amount(self::sum(array_map(static fn(WithholdingTax $tax): mixed => $tax->amount, $invoice->withholdingTaxes)));
        }
    }

    /**
     * The difference of two values of the model, exact and with the decimals of the more precise one ("55.00" - "50"
     * is "5.00") - null where one of them is no number.
     */
    public static function difference(mixed $minuend, mixed $subtrahend): ?string
    {
        return self::combine($minuend, $subtrahend, true);
    }

    /**
     * The sum of two values of the model, exact and with the decimals of the more precise one ("50" + "5.00" is
     * "55.00") - null where one of them is no number.
     */
    public static function total(mixed $first, mixed $second): ?string
    {
        return self::combine($first, $second, false);
    }

    private static function combine(mixed $a, mixed $b, bool $subtract): ?string
    {
        $first = self::number($a);
        $second = self::number($b);
        if ($first === null || $second === null) {
            return null;
        }
        $places = max(self::places($a), self::places($b));
        $text = ($subtract ? $first->subtract($second) : $first->add($second))->toString();
        $fraction = str_contains($text, '.') ? strlen($text) - strpos($text, '.') - 1 : 0;
        if ($fraction < $places) {
            $text .= ($fraction === 0 ? '.' : '') . str_repeat('0', $places - $fraction);
        }

        return $text;
    }

    /**
     * The decimals a value of the model is written with ("55.00": 2).
     */
    private static function places(mixed $value): int
    {
        $text = is_string($value) ? trim($value) : (is_float($value) ? (string) $value : '');
        $point = strpos($text, '.');

        return $point === false ? 0 : strlen($text) - $point - 1;
    }

    /**
     * Whether two values of the model are the same number ("1", 1 and "1.00").
     */
    public static function same(mixed $first, mixed $second): bool
    {
        $a = self::number($first);
        $b = self::number($second);

        return $a !== null && $b !== null && $a->compare($b) === 0;
    }

    /**
     * The net amount of a line: quantity x (net price / base quantity) + charges - allowances, with the net price the
     * line applies (applied()). And its prices: the net price is the gross price less the price discount - the gross
     * price or the discount follows from the others where no further discount or charge of the price is given
     * (EXTENDED; an empty entry counts for nothing, as it is not written), both prices are of the same type and for the
     * same quantity (sameBase()).
     */
    private static function line(Line $line): void
    {
        foreach ([...$line->allowances, ...$line->charges] as $allowanceCharge) {
            self::allowanceCharge($allowanceCharge);
        }
        foreach ($line->subLines as $subLine) {
            self::line($subLine);
        }
        if (self::given($line->netPrice) && self::onlyEmpty($line->additionalPriceDiscounts) && self::onlyEmpty($line->priceCharges)
            && ! self::given($line->priceDiscountPercentage) && ! self::given($line->priceDiscountBaseAmount)
            && self::type($line->grossPriceTypeCode) === self::type($line->netPriceTypeCode) && self::sameBase($line)) {
            if (self::given($line->grossPrice) && ! self::given($line->priceDiscount)) {
                $line->priceDiscount = self::difference($line->grossPrice, $line->netPrice);
            } elseif (! self::given($line->grossPrice) && self::given($line->priceDiscount)) {
                $line->grossPrice = self::total($line->netPrice, $line->priceDiscount);
            }
        }
        if (self::given($line->netAmount)) {
            return;
        }
        [$netPrice, $baseQuantity] = self::applied($line);
        $quantity = self::number($line->quantity);
        $price = self::number($netPrice);
        $allowances = self::sum(array_map(static fn(AllowanceCharge $item): mixed => $item->amount, $line->allowances));
        $charges = self::sum(array_map(static fn(AllowanceCharge $item): mixed => $item->amount, $line->charges));
        if ($quantity === null || $price === null || $allowances === null || $charges === null) {
            return;
        }
        $base = self::number($baseQuantity);
        $amount = $quantity->multiply($price);
        if ($base !== null && ! $base->isZero()) {
            $amount = $amount->divide($base);
        }
        $line->netAmount = self::amount($amount->add($charges)->subtract($allowances));
    }

    /**
     * Whether a list holds nothing but empty entries, which are not written.
     *
     * @param array<array-key, Element> $items
     */
    private static function onlyEmpty(array $items): bool
    {
        foreach ($items as $item) {
            if (! $item->isEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the gross and the net price of a line are prices of the same quantity: where only one of them gives a
     * base quantity, they count as the same - UBL writes one for both prices, as KoSIT reads one from CII
     * (FieldWriter); where both give one, it is the same number of the same unit where both give a unit. A discount is
     * the difference of two prices of the same quantity only: 6,000.00 per 100 and 500.00 per 10 are no discount of
     * 5,500.00.
     */
    private static function sameBase(Line $line): bool
    {
        if (! self::given($line->grossPriceBaseQuantity) || ! self::given($line->priceBaseQuantity)) {
            return true;
        }
        $units = ! self::given($line->grossPriceBaseUnit) || ! self::given($line->priceBaseUnit)
            || trim((string) $line->grossPriceBaseUnit) === trim((string) $line->priceBaseUnit);

        return $units && self::same($line->grossPriceBaseQuantity, $line->priceBaseQuantity);
    }

    /**
     * The net price a line applies and its base quantity: the first net price without a type, as the prices are
     * written (netPrices()). Since Factur-X 1.10.0 a line of EXTENDED may give an old and a new price beside it, typed
     * AAL and AAK; the line net amount follows from the one without (BR-FXEXT-CO-32, BR-FXEXT-BR-26). Without one:
     * none.
     *
     * @return array{mixed, mixed}
     */
    private static function applied(Line $line): array
    {
        $price = self::netPrice($line, null);

        return [$price?->amount, $price?->baseQuantity];
    }

    /**
     * The net prices of a line in the order they are written: the one of the line itself - netPrice with its base
     * quantity, type, amount including VAT and included tax - where the line gives any of them, then the further ones
     * (additionalNetPrices) that give anything. A reader takes the first of a type for it, the first without a type as
     * the price applied - also where the line gives that one among the further ones only.
     *
     * @return list<NetPrice>
     */
    public static function netPrices(Line $line): array
    {
        $own = new NetPrice($line->netPrice, $line->priceBaseQuantity, $line->priceBaseUnit, $line->netPriceTypeCode, $line->netPriceIncludingVat, $line->includedTax);

        return array_values(array_filter([$own, ...$line->additionalNetPrices], static fn(NetPrice $price): bool => ! $price->isEmpty()));
    }

    /**
     * The first net price of a type among the net prices of a line as they are written (netPrices()): of the type of a
     * gross price to pair with it, without a type (null, '') the price the line applies - null where there is none.
     */
    public static function netPrice(Line $line, ?string $type): ?NetPrice
    {
        foreach (self::netPrices($line) as $price) {
            if (self::type($price->typeCode) === self::type($type)) {
                return $price;
            }
        }

        return null;
    }

    /**
     * The type of a price as its code gives it: null for a price without one.
     */
    private static function type(?string $code): ?string
    {
        return $code === null || $code === '' ? null : trim($code);
    }

    /**
     * The amount of an allowance or charge from its base amount and percentage.
     */
    private static function allowanceCharge(AllowanceCharge $allowanceCharge): void
    {
        if (self::given($allowanceCharge->amount)) {
            return;
        }
        $base = self::number($allowanceCharge->baseAmount);
        $percentage = self::number($allowanceCharge->percentage);
        if ($base !== null && $percentage !== null) {
            $allowanceCharge->amount = self::amount($base->multiply($percentage)->divide(Decimal::of('100')));
        }
    }

    /**
     * The VAT breakdown: per VAT category and rate the net amounts of the lines that count (counted()) plus the
     * charges and the logistics service charges (EXTENDED) minus the allowances of the document, and the tax on them,
     * with the exemption reason, text and code together, of the first of its items that gives one, in this order: the
     * VAT of the lines (a VAT repeated in a line with the same category and rate in its place), the charges, the
     * allowances, the logistics service charges (a tax repeated likewise in its place), the other further VAT of the
     * lines. A further VAT of a line (EXTENDED), the entry of nothing of EVERY_CATEGORY and the entries
     * COUNTED_CATEGORIES leaves out: see below and at the constants.
     * Entries are added to a breakdown given, and the taxable amount of a given entry without one is filled, only where
     * the invoice has lines and every line that counts, every allowance and every charge names its category and
     * amount; the tax amount of a given entry without one is calculated from its taxable amount and rate wherever it
     * has a taxable amount, its exemption reason stays as given.
     */
    private static function vatBreakdown(Invoice $invoice, ?string $categories): void
    {
        /** @var array<string, array{category: string, rate: string|int|float|null, taxable: Decimal, reason: string|null, reasonCode: string|null}> $computed */
        $computed = [];
        $complete = true;
        $add = static function (?string $category, mixed $rate, mixed $amount, bool $negate, ?string $reason, ?string $reasonCode) use (&$computed, &$complete): void {
            $number = self::number($amount);
            if (! self::given($category) || $number === null) {
                $complete = false;

                return;
            }
            $key = self::key((string) $category, $rate);
            $computed[$key] ??= ['category' => (string) $category, 'rate' => $rate, 'taxable' => Decimal::of('0'), 'reason' => null, 'reasonCode' => null];
            $computed[$key]['taxable'] = $computed[$key]['taxable']->add($negate ? $number->negate() : $number);
            // the exemption reason of the first item that gives one, text and code together: never a pair of two items
            if ($computed[$key]['reason'] === null && $computed[$key]['reasonCode'] === null && (self::given($reason) || self::given($reasonCode))) {
                $computed[$key]['reason'] = self::given($reason) ? $reason : null;
                $computed[$key]['reasonCode'] = self::given($reasonCode) ? $reasonCode : null;
            }
        };
        // The categories of what counts, and the categories and rates of the lines that do not; a further VAT of a
        // line comes after the rest.
        $counted = [];
        $uncounted = [];
        $uncountedKeys = [];
        $further = [];
        foreach ($invoice->lines as $line) {
            foreach (self::taxes($line) as $index => [$category, $rate, $reason, $reasonCode]) {
                if (! self::counts($line)) {
                    $uncounted[self::category($category)] = true;
                    $uncountedKeys[self::key((string) $category, $rate)] = true;
                    continue;
                }
                $counted[self::category($category)] = true;
                if ($index === 0) {
                    $add($category, $rate, $line->netAmount, false, $reason, $reasonCode);
                } else {
                    $further[] = [$category, $rate, $line->netAmount, $reason, $reasonCode];
                }
            }
        }
        foreach ($invoice->charges as $charge) {
            $counted[self::category($charge->vatCategory)] = true;
            $add($charge->vatCategory, $charge->vatRate, $charge->amount, false, $charge->vatExemptionReason, $charge->vatExemptionReasonCode);
        }
        foreach ($invoice->allowances as $allowance) {
            $counted[self::category($allowance->vatCategory)] = true;
            $add($allowance->vatCategory, $allowance->vatRate, $allowance->amount, true, $allowance->vatExemptionReason, $allowance->vatExemptionReasonCode);
        }
        // A logistics service charge without its amount, a tax of it without its category count for nothing: the
        // validator names what they lack. A tax of the same category and rate once more counts for nothing, its
        // exemption reason as that of any item.
        foreach ($invoice->logisticsServiceCharges as $charge) {
            if (self::number($charge->amount) === null) {
                continue;
            }
            $seen = [];
            foreach ($charge->taxes as $tax) {
                if (! self::given($tax->category)) {
                    continue;
                }
                $key = self::key((string) $tax->category, $tax->rate);
                $counted[self::category($tax->category)] = true;
                $add($tax->category, $tax->rate, isset($seen[$key]) ? '0' : $charge->amount, false, $tax->exemptionReason, $tax->exemptionReasonCode);
                $seen[$key] = true;
            }
        }
        unset($counted[''], $uncounted['']);
        if ($categories === self::COUNTED_CATEGORIES) {
            $invoice->vatBreakdown = array_values(array_filter(
                $invoice->vatBreakdown,
                static fn(VatBreakdown $breakdown): bool => ! (isset($uncounted[self::category($breakdown->category)]) && ! isset($counted[self::category($breakdown->category)])
                    && self::nothing($breakdown->taxableAmount) && self::nothing($breakdown->taxAmount)),
            ));
        }
        // A further VAT of a line counts with the net amount of the line, decided on the rest and the breakdown given,
        // not on another further VAT (whatever the order of the lines): in the entry of its category and rate they
        // have (BR-FXEXT-S08b reads a line at each of its VAT), and in an entry of its own where they have none of its
        // category (BR-FXEXT-Z-01 and its siblings). In no new entry of another rate of a category they have: no rule
        // asks for one. An invoice the rules accepted has an entry of each category of its lines but B (Split payment,
        // no rule asks for one): only an entry of B can come in. The rules of FeRD also count a line or a logistics
        // service charge where one of its VATs has the category and another the rate of an entry: where that makes a
        // difference, the validator names it.
        $keys = array_fill_keys([...array_keys($computed), ...array_map(static fn(VatBreakdown $breakdown): string => self::key((string) $breakdown->category, $breakdown->rate), $invoice->vatBreakdown)], true);
        $present = [];
        foreach (array_keys($keys) as $key) {
            $present[(string) strstr((string) $key, '|', true)] = true;
        }
        foreach ($further as [$category, $rate, $amount, $reason, $reasonCode]) {
            if (isset($keys[self::key((string) $category, $rate)]) || ! isset($present[self::category($category)])) {
                $add($category, $rate, $amount, false, $reason, $reasonCode);
            }
        }
        // A category only lines that do not count have, where the breakdown has none of it yet (one entry of a
        // category is what the rules ask for): with the rate of the first of these lines and the exemption reason of
        // the first of them, of any rate of the category, that gives one (BR-E-10 and its siblings ask for one).
        $named = $counted + array_fill_keys(array_map(static fn(VatBreakdown $breakdown): string => self::category($breakdown->category), $invoice->vatBreakdown), true);
        $nothing = [];
        foreach ($categories === self::EVERY_CATEGORY ? $invoice->lines : [] as $line) {
            foreach (self::counts($line) ? [] : self::taxes($line) as [$category, $rate, $reason, $reasonCode]) {
                $name = self::category($category);
                if ($name === '') {
                    continue;
                }
                if (! isset($named[$name])) {
                    $named[$name] = true;
                    $nothing[$name] = $rate;
                } elseif (! array_key_exists($name, $nothing)) {
                    continue;
                }
                $add($category, $nothing[$name], '0', false, $reason, $reasonCode);
            }
        }
        if ($invoice->lines === [] || ! $complete) {
            $computed = [];
        }

        foreach ($invoice->vatBreakdown as $breakdown) {
            $key = self::key((string) $breakdown->category, $breakdown->rate);
            if (! self::given($breakdown->taxableAmount) && isset($computed[$key])) {
                $breakdown->taxableAmount = self::amount($computed[$key]['taxable']);
            } elseif ($complete && ! self::given($breakdown->taxableAmount) && isset($uncountedKeys[$key])) {
                // a category and rate only lines that do not count have: its taxable amount is nothing - where the rest
                // is complete, an amount of nothing beside the VAT of a line that could not be counted would look whole
                $breakdown->taxableAmount = self::amount(Decimal::of('0'));
            }
            if (! self::given($breakdown->taxAmount)) {
                $breakdown->taxAmount = self::tax($breakdown->taxableAmount, $breakdown->rate);
            }
            unset($computed[$key]);
        }
        foreach ($computed as $entry) {
            $breakdown = new VatBreakdown(
                category: $entry['category'],
                rate: $entry['rate'],
                taxableAmount: self::amount($entry['taxable']),
                exemptionReason: $entry['reason'],
                exemptionReasonCode: $entry['reasonCode'],
            );
            $breakdown->taxAmount = self::tax($breakdown->taxableAmount, $breakdown->rate);
            $invoice->vatBreakdown[] = $breakdown;
        }
    }

    /**
     * The lines that count towards the totals and the VAT breakdown: those without a subtype (BT-X-8) or of the subtype
     * DETAIL - a group line (GROUP) sums lines of its own, an information line (INFORMATION) counts for nothing, as the
     * rules of Factur-X EXTENDED and of EXTENDED-CTC-FR count them (BR-FXEXT-CO-10, BR-FREXT-CO-10).
     *
     * @return list<Line>
     */
    private static function counted(Invoice $invoice): array
    {
        return array_values(array_filter($invoice->lines, self::counts(...)));
    }

    private static function counts(Line $line): bool
    {
        return ! self::given($line->subtypeCode) || $line->subtypeCode === 'DETAIL';
    }

    /**
     * The VAT of a line, each category and rate once: its own, then its further VAT with a category (EXTENDED); the
     * same category and rate once more gives its exemption reason where the first gives none.
     *
     * @return list<array{0: string|null, 1: string|int|float|null, 2: string|null, 3: string|null}> category, rate,
     *                                                                                               exemption reason
     *                                                                                               and its code
     */
    private static function taxes(Line $line): array
    {
        $taxes = [self::key((string) $line->vatCategory, $line->vatRate) => [$line->vatCategory, $line->vatRate, $line->vatExemptionReason, $line->vatExemptionReasonCode]];
        foreach ($line->additionalTaxes as $tax) {
            // one without a category is in no entry of the breakdown (EXTENDED has the category of a line tax 0..1)
            if (! self::given($tax->category)) {
                continue;
            }
            $key = self::key((string) $tax->category, $tax->rate);
            if (! isset($taxes[$key])) {
                $taxes[$key] = [$tax->category, $tax->rate, $tax->exemptionReason, $tax->exemptionReasonCode];
            } elseif (! self::given($taxes[$key][2]) && ! self::given($taxes[$key][3])) {
                $taxes[$key][2] = $tax->exemptionReason;
                $taxes[$key][3] = $tax->exemptionReasonCode;
            }
        }

        return array_values($taxes);
    }

    /**
     * A VAT category as the breakdown is keyed by it.
     */
    private static function category(?string $category): string
    {
        return strtoupper(trim((string) $category));
    }

    /**
     * An amount of nothing: none, or zero.
     */
    private static function nothing(mixed $amount): bool
    {
        if (! self::given($amount)) {
            return true;
        }
        $number = self::number($amount);

        return $number !== null && $number->isZero();
    }

    /**
     * The totals (BR-CO-10 to BR-CO-16): the sums of the lines and of the allowances and charges - the charges with
     * the logistics service charges (EXTENDED: BR-FXEXT-CO-12, BR-FXEXT-CO-13) -, the net, VAT and gross amount and
     * the amount due - with the amounts of third parties (BR-DEX-09, BR-FXEXT-CO-16).
     */
    private static function totals(Invoice $invoice): void
    {
        $totals = $invoice->totals;
        if (! self::given($totals->lineNetAmount) && $invoice->lines !== []) {
            $totals->lineNetAmount = self::amount(self::sum(array_map(static fn(Line $line): mixed => $line->netAmount, self::counted($invoice))));
        }
        if (! self::given($totals->allowanceAmount) && $invoice->allowances !== []) {
            $totals->allowanceAmount = self::amount(self::sum(array_map(static fn(AllowanceCharge $item): mixed => $item->amount, $invoice->allowances)));
        }
        // a logistics service charge without its amount counts for nothing, as in the VAT breakdown
        $logistics = array_values(array_filter($invoice->logisticsServiceCharges, static fn(LogisticsServiceCharge $item): bool => self::number($item->amount) !== null));
        if (! self::given($totals->chargeAmount) && ($invoice->charges !== [] || $logistics !== [])) {
            $totals->chargeAmount = self::amount(self::sum([
                ...array_map(static fn(AllowanceCharge $item): mixed => $item->amount, $invoice->charges),
                ...array_map(static fn(LogisticsServiceCharge $item): mixed => $item->amount, $logistics),
            ]));
        }
        if (! self::given($totals->netAmount)) {
            $lines = self::number($totals->lineNetAmount);
            $allowances = self::given($totals->allowanceAmount) ? self::number($totals->allowanceAmount) : Decimal::of('0');
            $charges = self::given($totals->chargeAmount) ? self::number($totals->chargeAmount) : Decimal::of('0');
            if ($lines !== null && $allowances !== null && $charges !== null) {
                $totals->netAmount = self::amount($lines->subtract($allowances)->add($charges));
            }
        }
        if (! self::given($totals->vatAmount) && $invoice->vatBreakdown !== []) {
            $totals->vatAmount = self::amount(self::sum(array_map(static fn(VatBreakdown $item): mixed => $item->taxAmount, $invoice->vatBreakdown)));
        }
        if (! self::given($totals->grossAmount)) {
            $net = self::number($totals->netAmount);
            $vat = self::number($totals->vatAmount);
            if ($net !== null && $vat !== null) {
                $totals->grossAmount = self::amount($net->add($vat));
            }
        }
        if (! self::given($totals->dueAmount)) {
            $gross = self::number($totals->grossAmount);
            $paid = self::given($totals->paidAmount) ? self::number($totals->paidAmount) : Decimal::of('0');
            $rounding = self::given($totals->roundingAmount) ? self::number($totals->roundingAmount) : Decimal::of('0');
            $thirdParties = self::sum(array_map(static fn(ThirdPartyPayment $item): mixed => $item->amount, $invoice->thirdPartyPayments));
            if ($gross !== null && $paid !== null && $rounding !== null && $thirdParties !== null) {
                $totals->dueAmount = self::amount($gross->subtract($paid)->add($rounding)->add($thirdParties));
            }
        }
    }

    /**
     * The tax of a taxable amount at a rate - none where no rate is given (a category without VAT).
     */
    private static function tax(mixed $taxable, mixed $rate): ?string
    {
        $amount = self::number($taxable);
        if ($amount === null) {
            return null;
        }
        $percent = self::given($rate) ? self::number($rate) : Decimal::of('0');

        return $percent === null ? null : self::amount($amount->multiply($percent)->divide(Decimal::of('100')));
    }

    /**
     * The key of a VAT category and rate: 19 and "19.00" are the same rate, no rate (a category without VAT) is 0.
     */
    private static function key(string $category, mixed $rate): string
    {
        $number = self::given($rate) ? self::number($rate) : Decimal::of('0');

        return strtoupper(trim($category)) . '|' . ($number?->toString() ?? (is_scalar($rate) ? (string) $rate : ''));
    }

    /**
     * The sum of amounts - null where one of them is missing or no number.
     *
     * @param list<mixed> $values
     */
    private static function sum(array $values): ?Decimal
    {
        $sum = Decimal::of('0');
        foreach ($values as $value) {
            $number = self::number($value);
            if ($number === null) {
                return null;
            }
            $sum = $sum->add($number);
        }

        return $sum;
    }

    /**
     * A value of the model as decimal: a numeric string, an int or a float as it reads ("0.1", not its binary form).
     */
    private static function number(mixed $value): ?Decimal
    {
        if (is_int($value)) {
            return Decimal::of((string) $value);
        }
        if (is_float($value)) {
            if (! is_finite($value)) {
                return null;
            }
            // Rounded to 10 decimals and written with as few of them as read back the same number (as Fields does).
            $rounded = round($value, 10);
            for ($places = 0; $places < 10; $places++) {
                if ((float) sprintf("%.{$places}F", $rounded) === $rounded) {
                    break;
                }
            }

            return Decimal::parse(sprintf("%.{$places}F", $rounded));
        }

        return is_string($value) ? Decimal::parse(trim($value)) : null;
    }

    /**
     * An amount with two decimals, rounded half away from zero ("12.50").
     */
    private static function amount(?Decimal $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $negative = $value->compare(Decimal::of('0')) < 0;
        $rounded = $value->abs()->round(2);
        $text = $rounded->toString();
        [$integer, $fraction] = str_contains($text, '.') ? explode('.', $text) : [$text, ''];
        $text = $integer . '.' . str_pad($fraction, 2, '0');

        return $negative && ! $rounded->isZero() ? "-$text" : $text;
    }

    private static function given(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
