<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Render\View;

use Dealerweb\EInvoice\CodeList;
use Dealerweb\EInvoice\Labels;
use Dealerweb\EInvoice\Render\Decimal;

/**
 * Payment: the due date, payment terms with cash discount and late payment written out, the payment
 * instructions with their accounts - and the payments of third parties of the XRechnung extension.
 *
 * @internal
 */
final class Payment extends Section
{
    /** Payment means "not defined" and "mutually defined" (BT-81) - the text of the sender says more. */
    private const UNDEFINED_PAYMENT_MEANS = ['1', 'ZZZ'];

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $terms = $this->paymentTerms($this->text($this->data['Payment_terms'] ?? null));

        // A cash discount of 0 % is no discount - XRechnung software writes "net within 14 days" so. It
        // joins the terms, unless they already name its days: their text or a net term before it. Late
        // payment joins them too; its numbers are no days of the terms.
        $termsText = $terms['text'];
        $named = (string) $terms['text'];
        $discounts = [];
        foreach ([...$terms['discounts'], ...$this->extensionTerms()] as $term) {
            if (! $term['late'] && ! $term['net']) {
                $discounts[] = $term['text'];
                continue;
            }
            if ($term['net']) {
                if (preg_match('/(?<!\d)' . preg_quote((string) $term['days'], '/') . '(?!\d)/', $named)) {
                    continue;
                }
                $named .= "\n" . $term['text'];
            }
            $termsText = $termsText === null ? $term['text'] : $termsText . "\n" . $term['text'];
        }

        $instructions = [];
        foreach ($this->groups($this->data['PAYMENT_INSTRUCTIONS'] ?? null) as $index => $instruction) {
            $code = $this->value($instruction['Payment_means_type_code'] ?? null);
            $means = $code === null ? null : $this->codeName(CodeList::PaymentMeans, $code);
            $text = $this->text($instruction['Payment_means_text'] ?? null);

            // "Zahlungsmittel nicht definiert" (1) or mutually defined (ZZZ) says less than the text of the sender.
            if ($text !== null && in_array($code, self::UNDEFINED_PAYMENT_MEANS, true)) {
                $means = null;
            }

            $rows = [];
            foreach ($this->groups($instruction['CREDIT_TRANSFER'] ?? null) as $transfer) {
                // An account can come with IBAN and account number - each is recognized on its own.
                foreach ($this->distinctValues($transfer['Payment_account_identifier'] ?? null) as $account) {
                    $this->add($rows, $this->format->isIban($account) ? 'payment.iban' : 'payment.account', $this->format->account($account));
                }
                $this->add($rows, 'payment.account_name', $this->value($transfer['Payment_account_name'] ?? null));
                $this->add($rows, 'payment.bic', $this->value($transfer['Payment_service_provider_identifier'] ?? null));
            }

            $card = $this->groups($instruction['PAYMENT_CARD_INFORMATION'] ?? null)[0] ?? [];
            $this->add($rows, 'payment.card', $this->value($card['Payment_card_primary_account_number'] ?? null));
            $this->add($rows, 'payment.card_holder', $this->value($card['Payment_card_holder_name'] ?? null));

            $debit = $this->groups($instruction['DIRECT_DEBIT'] ?? null)[0] ?? [];
            $this->add($rows, 'payment.mandate', $this->value($debit['Mandate_reference_identifier'] ?? null));
            $this->add($rows, 'payment.creditor_id', $this->value($debit['Bank_assigned_creditor_identifier'] ?? null));
            $debited = array_map(fn(string $account): string => $this->format->account($account), $this->distinctValues($debit['Debited_account_identifier'] ?? null));
            $this->add($rows, 'payment.debited_account', $debited === [] ? null : implode(', ', $debited));

            $this->add($rows, 'payment.remittance', $this->value($instruction['Remittance_information'] ?? null));

            $instructions[] = [
                'title' => $means ?? $text,
                'text' => $means !== null && $text !== null && ! $this->sameText($text, $means) ? $text : null,
                'rows' => $rows,
                'extras' => $this->attachedRows('payment:' . $index),
            ];
        }

        // Payment means and terms stand side by side in one row, which dompdf never splits - where they
        // are long, they stand one below the other.
        $texts = [$termsText, ...$discounts];
        foreach ($instructions as $instruction) {
            array_push($texts, $instruction['title'], $instruction['text'], ...array_column([...$instruction['rows'], ...$instruction['extras']], 1));
        }
        $texts = array_filter($texts, static fn(?string $text): bool => $text !== null);

        return [
            'dueDate' => $this->date($this->data['Payment_due_date'] ?? null),
            'terms' => $termsText,
            'discounts' => $discounts,
            'instructions' => $instructions,
            'long' => TextLayout::isLong(implode("\n", $texts)),
        ];
    }

    /**
     * Third party payments of the XRechnung extension (BG-DEX-09).
     *
     * @return list<array{type: string|null, description: string|null, more: list<string>, amount: string|null}>
     */
    public function thirdParty(): array
    {
        $payments = [];
        foreach ($this->groups($this->data['THIRD_PARTY_PAYMENT'] ?? null) as $payment) {
            $amount = $this->value($payment['Third_party_payment_amount'] ?? null);
            [$description, $more] = TextLayout::cellParts($this->text($payment['Third_party_payment_description'] ?? null));
            $payments[] = [
                'type' => $this->value($payment['Third_party_payment_type'] ?? null),
                'description' => $description,
                'more' => $more,
                'amount' => $amount === null ? null : $this->format->amount($amount),
            ];
        }

        return $payments;
    }

    /**
     * Payment terms (BT-20) with the cash discount of the XRechnung convention
     * ("#SKONTO#TAGE=14#PROZENT=2.00#BASISBETRAG=100.00#") and late payment written the same way ("#VERZUG#...")
     * written out; other text stays as it is.
     *
     * @return array{text: string|null, discounts: list<array{text: string, late: bool, net: bool, days: string|null}>}
     */
    private function paymentTerms(?string $terms): array
    {
        $discounts = [];
        $text = preg_replace_callback('/#(SKONTO|VERZUG)#((?:[A-Za-z]+=[^#]*#)+)/i', function (array $match) use (&$discounts): string {
            $fields = [];
            foreach (explode('#', $match[2]) as $part) {
                if (str_contains($part, '=')) {
                    [$key, $value] = explode('=', $part, 2);
                    $fields[strtoupper(trim($key))] = trim($value);
                }
            }

            $discounts[] = $this->term(
                strtoupper($match[1]) === 'VERZUG',
                $fields['TAGE'] ?? null,
                null,
                $fields['PROZENT'] ?? null,
                $fields['BASISBETRAG'] ?? null,
                null,
                [],
            );

            return '';
        }, (string) $terms);

        return ['text' => $this->clean((string) $text) ?: null, 'discounts' => $discounts];
    }

    /**
     * Cash discount (BG-X-44) and late payment terms (BG-X-43) of ZUGFeRD EXTENDED.
     *
     * @return list<array{text: string, late: bool, net: bool, days: string|null}>
     */
    private function extensionTerms(): array
    {
        $fields = [
            ExtendedFields::DISCOUNT_TERMS => ['period' => 'BT-X-283', 'percent' => 'BT-X-286', 'base' => 'BT-X-285', 'amount' => 'BT-X-287'],
            ExtendedFields::PENALTY_TERMS => ['period' => 'BT-X-277', 'percent' => 'BT-X-280', 'base' => 'BT-X-279', 'amount' => 'BT-X-281'],
        ];

        $texts = [];
        foreach ($fields as $group => $ids) {
            foreach ($this->byElement($this->extras->special($group), ExtendedFields::GROUP_ELEMENTS[$group]) as $values) {
                $byId = [];
                $other = [];
                foreach ($values as $value) {
                    if (in_array($value->id, $ids, true)) {
                        $byId[(string) $value->id] = $value;
                    } else {
                        $other[] = $value;
                    }
                }

                $period = $byId[$ids['period']] ?? null;
                $texts[] = $this->term(
                    $group === ExtendedFields::PENALTY_TERMS,
                    $period?->value,
                    $period?->attributes['unitCode'] ?? null,
                    ($byId[$ids['percent']] ?? null)?->value,
                    ($byId[$ids['base']] ?? null)?->value,
                    ($byId[$ids['amount']] ?? null)?->value,
                    // Named without the term, which its text names.
                    $this->extraRows($other, Labels::depth($group) ?? 0),
                );
            }
        }

        return $texts;
    }

    /**
     * A term with what the payment block needs to know of it: whether it is late payment, whether it is a
     * cash discount of 0 % ("net within 14 days") and its number of days.
     *
     * @param list<array{0: string, 1: string}> $other
     * @return array{text: string, late: bool, net: bool, days: string|null}
     */
    private function term(bool $late, ?string $count, ?string $unit, ?string $percent, ?string $base, ?string $amount, array $other): array
    {
        $days = $count === null || trim($count) === '' ? null : $this->format->quantity($count);

        return [
            'text' => $this->termText($late, $count, $unit, $percent, $base, $amount, $other),
            'late' => $late,
            'net' => ! $late && $days !== null && $percent !== null && Decimal::isZero($percent),
            'days' => $days,
        ];
    }

    /**
     * The text of a term: what it says, its further values in brackets. Every part of a term of ZUGFeRD EXTENDED is
     * optional - the text names the parts there are.
     *
     * @param list<array{0: string, 1: string}> $other further values of the term (label, value), e.g. a reference date
     */
    private function termText(bool $late, ?string $count, ?string $unit, ?string $percent, ?string $base, ?string $amount, array $other): string
    {
        $period = null;
        if ($count !== null && trim($count) !== '') {
            // A period without a unit counts days.
            $period = $this->format->quantity($count) . ' ' . $this->unitName($unit ?? 'DAY', $count, $this->texts->get('payment.period_case'));
        }

        $percentText = $percent === null || trim($percent) === '' ? null : $this->format->percent($percent);

        $text = match (true) {
            $late && $percentText !== null && $period !== null => $this->texts->get('payment.late_text', ['percent' => $percentText, 'period' => $period]),
            $late && $percentText !== null => $this->texts->get('payment.late_percent', ['percent' => $percentText]),
            $late && $period !== null => $this->texts->get('payment.late_period', ['period' => $period]),
            $late => $this->texts->get('payment.late'),
            $percentText !== null && $period !== null && Decimal::isZero((string) $percent) => $this->texts->get('payment.net_text', ['period' => $period]),
            $percentText !== null && $period !== null => $this->texts->get('payment.discount_text', ['percent' => $percentText, 'period' => $period]),
            $percentText !== null => $this->texts->get('payment.discount_only', ['percent' => $percentText]),
            $period !== null => $this->texts->get('payment.discount_period', ['period' => $period]),
            default => $this->texts->get('payment.discount'),
        };

        $additions = [];
        if ($base !== null && trim($base) !== '') {
            $additions[] = $this->texts->get('payment.discount_base', ['amount' => $this->format->money($base, $this->currency)]);
        }
        if ($amount !== null && trim($amount) !== '') {
            $additions[] = $this->texts->get($late ? 'payment.late_amount' : 'payment.discount_amount', ['amount' => $this->format->money($amount, $this->currency)]);
        }
        foreach ($other as [$label, $value]) {
            $additions[] = $this->format->inSentence($label) . ' ' . $value;
        }

        return $text . ($additions === [] ? '' : ' (' . implode(', ', $additions) . ')');
    }
}
