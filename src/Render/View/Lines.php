<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Render\View;

use Dealerweb\EInvoice\CodeList;
use Dealerweb\EInvoice\Generation\Codec;
use Dealerweb\EInvoice\Labels;
use Dealerweb\EInvoice\Render\Decimal;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\Syntax;
use Dealerweb\EInvoice\UnmappedValue;

/**
 * The lines of the invoice as rows of the table of lines: position, article, the texts of the item with their
 * details, quantity, price, VAT and amount - sub-lines below their line, long texts over rows of their own.
 *
 * @phpstan-type LinePrice array{type: string|null, amount: string|null, basis: string|null, unit: string|null, discounts: list<mixed>, extras: list<UnmappedValue>, main: bool}
 *
 * @internal
 */
final class Lines extends Section
{
    /** Longest line identifier shown in the position column - six digits ("000010") fit. */
    private const MAX_POSITION = 6;

    /** Rows of the lines up to which they stay one table, and the rows of each table beyond (tables()). */
    private const MAX_TABLE_ROWS = 100;
    private const TABLE_ROWS = 50;

    /**
     * A path at or below the element of a gross or net price of a CII line: the path of the element, its kind, its
     * position where the line has several of the kind, and the path below it.
     */
    private const PRICE_ELEMENT = '#^(.*/(?:[^/:]+:)?(Gross|Net)PriceProductTradePrice(?:\[(\d+)\])?)(?:/(.+))?$#';

    /** Role of each field of an included product (BG-X-1). */
    private const INCLUDED_ITEM_FIELDS = [
        'BT-X-18' => 'name', 'BT-X-19' => 'description', 'BT-X-20' => 'quantity',
        'BT-X-16' => 'seller_id', 'BT-X-17' => 'buyer_id', 'BT-X-15' => 'global_id', 'BT-X-309' => 'industry_id', 'BT-X-308' => 'id',
    ];

    /**
     * Lines in document order. Sub-lines come from the UBL extension of XRechnung (nested in the
     * model) or from the parent line id of ZUGFeRD EXTENDED (BT-X-304) - a group line is shown
     * before its sub-lines even where the document lists it after them.
     *
     * @return array{tables: list<list<array<string, mixed>>>, hasSubLines: bool, hasArticle: bool, none: string}
     */
    public function build(): array
    {
        $nodes = [];
        foreach ($this->groups($this->data['INVOICE_LINE'] ?? null) as $index => $line) {
            $nodes[] = $this->lineNode($line, 'line:' . $index);
        }

        $rows = [];
        foreach ($this->nest($nodes) as $node) {
            $this->flatten($node, 0, $rows);
        }

        $hasSubLines = false;
        $hasArticle = false;
        foreach ($rows as $row) {
            $hasSubLines = $hasSubLines || $row['depth'] > 0;
            $hasArticle = $hasArticle || $row['article'] !== null;
        }

        return [
            'tables' => $this->tables($this->tableRows($rows)),
            'hasSubLines' => $hasSubLines,
            'hasArticle' => $hasArticle,
            'none' => $this->texts->get('lines.none'),
        ];
    }

    /**
     * The rows of the lines in tables of their own, each with its head: at every page break dompdf
     * lays out the rest of a table anew - a thousand lines in one table took 24 s and 462 MB. Up to
     * MAX_TABLE_ROWS rows stay one table; a longer one is split every TABLE_ROWS rows, never within
     * the rows of one line.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<list<array<string, mixed>>>
     */
    private function tables(array $rows): array
    {
        if (count($rows) <= self::MAX_TABLE_ROWS) {
            return $rows === [] ? [] : [$rows];
        }

        $tables = [];
        $table = [];
        foreach ($rows as $row) {
            if (count($table) >= self::TABLE_ROWS && ! str_contains($row['class'], 'continuation')) {
                $tables[] = $table;
                $table = [];
            }
            $table[] = $row;
        }

        return [...$tables, $table];
    }

    /**
     * The rows of the table: a line whose texts need more than one part (TextLayout::itemParts()) goes on in
     * rows that only carry its further texts - one block, without the rule between its rows.
     *
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private function tableRows(array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $parts = $line['parts'] === [] ? [[]] : $line['parts'];
            $last = array_key_last($parts);
            foreach ($parts as $index => $blocks) {
                $class = 'row-' . $line['kind'] . ' depth-' . min(4, $line['depth'])
                    . ($index > 0 ? ' continuation' : '') . ($index < $last ? ' continued' : '');
                unset($line['parts']);
                $rows[] = $index === 0
                    ? ['class' => $class, 'blocks' => $blocks, ...$line]
                    : ['class' => $class, 'blocks' => $blocks, 'position' => null, 'article' => null, 'quantity' => null,
                        'price' => null, 'priceBasis' => null, 'vat' => null, 'amount' => null];
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $line
     * @return array{line: array<string, mixed>, extras: list<UnmappedValue>, skip: int, status: string|null, parent: string|null, id: string|null, children: list<array<string, mixed>>}
     */
    private function lineNode(array $line, string $key): array
    {
        $extras = [];
        $status = null;
        $parent = null;
        foreach ($this->extras->attached($key) as $value) {
            if ($value->id === ExtendedFields::LINE_STATUS) {
                $status = strtoupper(trim($value->value));
            } elseif ($value->id === ExtendedFields::PARENT_LINE) {
                $parent = trim($value->value);
            } else {
                $extras[] = $value;
            }
        }

        $children = [];
        foreach ($this->groups($line['SUB_INVOICE_LINE'] ?? null) as $index => $sub) {
            $children[] = $this->lineNode($sub, $key . '.' . $index);
        }

        return [
            'line' => $line,
            'extras' => $extras,
            'skip' => $this->extras->depth($key),
            'status' => $status,
            'parent' => $parent === '' ? null : $parent,
            'id' => $this->value($line['Invoice_line_identifier'] ?? null),
            'children' => $children,
        ];
    }

    /**
     * Puts lines with a parent line id (BT-X-304) under their parent; cycles are broken.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private function nest(array $nodes): array
    {
        $byId = [];
        foreach ($nodes as $index => $node) {
            if ($node['id'] !== null && ! isset($byId[$node['id']])) {
                $byId[$node['id']] = $index;
            }
        }

        $parentOf = [];
        foreach ($nodes as $index => $node) {
            $parent = $node['parent'] !== null ? ($byId[$node['parent']] ?? null) : null;
            if ($parent !== null && $parent !== $index) {
                $parentOf[$index] = $parent;
            }
        }

        if ($parentOf === []) {
            return $nodes;
        }

        foreach (array_keys($parentOf) as $index) {
            $seen = [$index => true];
            for ($parent = $parentOf[$index]; $parent !== null; $parent = $parentOf[$parent] ?? null) {
                if (isset($seen[$parent])) {
                    unset($parentOf[$index]);
                    break;
                }
                $seen[$parent] = true;
            }
        }

        $childrenOf = [];
        foreach ($parentOf as $index => $parent) {
            $childrenOf[$parent][] = $index;
        }

        $build = static function (int $index) use (&$build, $nodes, $childrenOf): array {
            $node = $nodes[$index];
            foreach ($childrenOf[$index] ?? [] as $child) {
                $node['children'][] = $build($child);
            }

            return $node;
        };

        $roots = [];
        $emitted = [];
        foreach (array_keys($nodes) as $index) {
            $root = $index;
            while (isset($parentOf[$root])) {
                $root = $parentOf[$root];
            }

            if (! isset($emitted[$root])) {
                $emitted[$root] = true;
                $roots[] = $build($root);
            }
        }

        return $roots;
    }

    /**
     * @param array<string, mixed> $node
     * @param list<array<string, mixed>> $rows
     */
    private function flatten(array $node, int $depth, array &$rows): void
    {
        $kind = match (true) {
            $node['status'] === 'INFORMATION' => 'information',
            $node['status'] === 'GROUP' || $node['children'] !== [] => 'group',
            $depth > 0 => 'sub',
            default => 'line',
        };

        $rows[] = $this->lineRow($node['line'], $node['extras'], $node['skip'], $depth, $kind);

        foreach ($node['children'] as $child) {
            $this->flatten($child, $depth + 1, $rows);
        }
    }

    /**
     * @param array<string, mixed> $line
     * @param list<UnmappedValue> $extras
     * @param int $skip element names of the line's own path, left out of the labels of its extras
     * @return array<string, mixed>
     */
    private function lineRow(array $line, array $extras, int $skip, int $depth, string $kind): array
    {
        $item = $this->groups($line['ITEM_INFORMATION'] ?? null)[0] ?? [];
        $price = $this->groups($line['PRICE_DETAILS'] ?? null)[0] ?? [];
        // Expected once, but a line can name more than one tax - none of them is dropped.
        $vats = [];
        foreach ($this->groups($line['LINE_VAT_INFORMATION'] ?? null) as $vat) {
            $vats[] = $this->vatText($this->value($vat['Invoiced_item_VAT_category_code'] ?? null), $this->value($vat['Invoiced_item_VAT_rate'] ?? null));
        }
        $vats = array_values(array_unique(array_filter($vats, static fn(?string $text): bool => $text !== null)));

        // The line identifier is chosen by the seller - mostly 1, 2, 3 or 0101, sometimes a text.
        // A long one moves from the narrow column to the details of the line.
        $position = $this->value($line['Invoice_line_identifier'] ?? null);
        $identifiers = [];
        if ($position !== null && mb_strlen($position) > self::MAX_POSITION) {
            $this->addInline($identifiers, $this->texts->get('lines.pos'), $position);
            $position = null;
        }
        // The buyer's item identifier only where it is not the one of the seller in the article column.
        $buyerItem = $this->value($item['Item_Buyers_identifier'] ?? null);
        if (! $this->sameText($buyerItem, $this->value($item['Item_Sellers_identifier'] ?? null))) {
            $this->addInline($identifiers, $this->texts->get($this->buyerItemKey()), $buyerItem);
        }
        foreach ($this->leaves($item['Item_standard_identifier'] ?? null) as $identifier) {
            [$label, $value] = $this->schemed('lines.item_standard_id', (string) $this->value($identifier), $this->attribute($identifier, 'scheme_identifier'), CodeList::IdentifierScheme);
            $this->addInline($identifiers, $label, $value);
        }
        $this->addInline($identifiers, $this->texts->get('lines.order_line'), $this->value($line['Referenced_purchase_order_line_reference'] ?? null));
        $this->addInline($identifiers, $this->texts->get('lines.object'), $this->identifier($line['Invoice_line_object_identifier'] ?? null, CodeList::ReferenceQualifier));
        $this->addInline($identifiers, $this->texts->get('lines.accounting'), $this->value($line['Invoice_line_Buyer_accounting_reference'] ?? null));

        // The delivery date of the line (EXTENDED) and its period only where they add something to the
        // head of the document: a period of one day is a date, and none if it is the delivery date.
        $delivery = null;
        $extras = array_values(array_filter($extras, function (UnmappedValue $value) use (&$delivery): bool {
            if ($value->id === ExtendedFields::LINE_DELIVERY_DATE && $delivery === null) {
                $delivery = $this->isoDate($value->value);

                return false;
            }

            return true;
        }));

        $details = [];
        $period = $this->groups($line['INVOICE_LINE_PERIOD'] ?? null)[0] ?? [];
        $start = $this->value($period['Invoice_line_period_start_date'] ?? null);
        $end = $this->value($period['Invoice_line_period_end_date'] ?? null);
        if ($start !== $this->dates['start'] || $end !== $this->dates['end']) {
            [$periodKey, $periodText] = $this->periodOrDate($start, $end, $delivery ?? $this->dates['delivery'], 'lines.period');
            $this->addInline($details, $this->texts->get($periodKey), $periodText);
        }
        if ($delivery !== null && $delivery !== $this->dates['delivery']) {
            $this->addInline($details, $this->texts->get('field.delivery_date'), $this->date($delivery));
        }
        foreach ($this->groups($item['ITEM_ATTRIBUTES'] ?? null) as $attribute) {
            $this->addInline($details, (string) $this->value($attribute['Item_attribute_name'] ?? null), $this->value($attribute['Item_attribute_value'] ?? null));
        }
        foreach ($this->leaves($item['Item_classification_identifier'] ?? null) as $classification) {
            $this->addInline($details, $this->texts->get('lines.classification'), $this->classification($classification));
        }
        $origin = $this->value($item['Item_country_of_origin'] ?? null);
        $this->addInline($details, $this->texts->get('lines.origin'), $origin === null ? null : $this->codeName(CodeList::Country, $origin));

        // Discounts and charges on the gross price, each with its reason - matched by their element, a
        // discount without reason next to one with a reason must not take its reason.
        ['charges' => $charges, 'reasons' => $reasons, 'rest' => $extras] = $this->priceAllowanceCharges($extras);
        $withReason = function (string $amount, ?string $key) use (&$reasons): string {
            $texts = array_filter(array_map(fn(UnmappedValue $value): string => $this->clean($value->value), $reasons[$key ?? ''] ?? []));
            unset($reasons[$key ?? '']);

            return $this->format->amount($amount) . ($texts === [] ? '' : ' (' . implode(', ', $texts) . ')');
        };

        // The prices of the line. EN 16931 has one net price, the gross price it follows from and one base quantity for
        // both; a line with several prices or a price with a type gives each from its own element (pricesByElement()):
        // the price of the line is the net price it applies, every other price a detail with its type.
        $own = $this->pricesByElement($price, $extras);
        if ($own === null) {
            $netPrice = $this->value($price['Item_net_price'] ?? null);
            $priceBasis = $this->priceBasis($price);
            $grossPrices = [[
                'type' => null, 'amount' => $this->value($price['Item_gross_price'] ?? null), 'basis' => null, 'unit' => null,
                'discounts' => $this->leaves($price['Item_price_discount'] ?? null), 'extras' => [], 'main' => true,
            ]];
            $netPrices = [];
        } else {
            $netPrice = $own['applied']['amount'] ?? null;
            $priceBasis = $own['applied'] === null ? null : $this->per($own['applied']['basis'], $own['applied']['unit']);
            $grossPrices = $own['gross'];
            $netPrices = $own['net'];
            $extras = $own['rest'];
        }
        foreach ($grossPrices as $gross) {
            $discounts = [];
            $surcharges = [];
            foreach ($gross['discounts'] as $discount) {
                $amount = $this->value($discount);
                if ($amount !== null) {
                    $key = $this->priceAllowanceCharge($this->source($discount));
                    if ($key !== null && isset($charges[$key])) {
                        $surcharges[] = $withReason($amount, $key);
                    } else {
                        $discounts[] = $withReason($amount, $key);
                    }
                }
            }
            $grossPrice = $gross['amount'];
            $per = $this->per($gross['basis'], $gross['unit']);
            if ($gross['main']) {
                // The list price the price of the line follows from: equal to it, it says nothing - nor does its base
                // quantity where it is that of the price.
                $sameBasis = $per === null || $per === $priceBasis;
                if ($sameBasis && $discounts === [] && $surcharges === [] && Decimal::equals($grossPrice, $netPrice)) {
                    $grossPrice = null;
                }
                $per = $sameBasis ? null : $per;
            }
            $parts = [];
            $label = $this->texts->get('lines.gross_price') . ($gross['type'] === null ? '' : ' (' . $this->codeName(CodeList::PriceType, $gross['type']) . ')');
            $this->addInline($parts, $label, $grossPrice === null ? null : $this->format->amount($grossPrice) . ($per === null ? '' : ' ' . $per));
            $this->addInline($parts, $this->texts->get('lines.price_discount'), $discounts === [] ? null : implode(', ', $discounts));
            $this->addInline($parts, $this->texts->get('lines.charge'), $surcharges === [] ? null : implode(', ', $surcharges));
            foreach ($this->extraRows($gross['extras'], $skip) as [$extraLabel, $extraValue]) {
                $this->addInline($parts, $extraLabel, $extraValue);
            }
            if ($parts !== []) {
                $details[] = implode(' · ', $parts);
            }
        }
        // The further net prices: an old or a new price by the name of its type, with its own base quantity - a price
        // without a type or with one the code list does not know as a unit price, with that code.
        foreach ($netPrices as $net) {
            $per = $this->per($net['basis'], $net['unit']);
            $parts = [];
            $label = $net['type'] === null ? $this->texts->get('lines.unit_price') : $this->codeName(CodeList::PriceType, $net['type']);
            if ($label === $net['type']) {
                $label = $this->texts->get('lines.unit_price') . ' (' . $net['type'] . ')';
            }
            $this->addInline($parts, $label, $net['amount'] === null ? null : $this->format->amount($net['amount']) . ($per === null ? '' : ' ' . $per));
            foreach ($this->extraRows($net['extras'], $skip) as [$extraLabel, $extraValue]) {
                $this->addInline($parts, $extraLabel, $extraValue);
            }
            if ($parts !== []) {
                $details[] = implode(' · ', $parts);
            }
        }
        foreach ($reasons as $unused) {
            array_push($extras, ...$unused);
        }

        foreach ($this->groups($line['INVOICE_LINE_ALLOWANCES'] ?? null) as $allowance) {
            if (! Allowances::isZero($allowance, 'Invoice_line_allowance')) {
                $details[] = $this->allowanceText('lines.allowance', $allowance, 'Invoice_line_allowance', true);
            }
        }
        foreach ($this->groups($line['INVOICE_LINE_CHARGES'] ?? null) as $charge) {
            if (! Allowances::isZero($charge, 'Invoice_line_charge')) {
                $details[] = $this->allowanceText('lines.charge', $charge, 'Invoice_line_charge', false);
            }
        }

        [$note, $extras] = $this->lineNote($line['Invoice_line_note'] ?? null, $extras);
        array_push($details, ...$this->lineExtras($extras, $skip));

        // Name and description as a person reads them (the same rule as the subject of the summary);
        // the note often only repeats them.
        [$name, $description] = Rules::itemName(
            $this->text($item['Item_name'] ?? null),
            $this->text($item['Item_description'] ?? null),
            $this->value($item['Item_Sellers_identifier'] ?? null),
        );
        if ($this->sameText($note, $name) || $this->sameText($note, $description)) {
            $note = null;
        }

        $quantity = $this->value($line['Invoiced_quantity'] ?? null);
        $amount = $this->value($line['Invoice_line_net_amount'] ?? null);
        $unit = $this->value($line['Invoiced_quantity_unit_of_measure_code'] ?? null);

        $blocks = [];
        foreach ([['item-name', $name], ['item-text', $description], ['item-text muted', $note],
            ['item-details', $identifiers === [] ? null : implode(' · ', $identifiers)]] as [$class, $text]) {
            if ($text !== null) {
                $blocks[] = ['class' => $class, 'text' => $text];
            }
        }
        foreach ($details as $detail) {
            $blocks[] = ['class' => 'item-details', 'text' => $detail];
        }
        if ($kind === 'information') {
            $blocks[] = ['class' => 'tag', 'text' => $this->texts->get('lines.information')];
        }

        return [
            'depth' => $depth,
            'kind' => $kind,
            'position' => $position,
            'article' => $this->value($item['Item_Sellers_identifier'] ?? null),
            'parts' => TextLayout::itemParts($blocks),
            'quantity' => $quantity === null ? null : trim($this->format->quantity($quantity) . ' ' . $this->unitName($unit, $quantity)),
            'price' => $netPrice === null ? null : $this->format->amount($netPrice),
            'priceBasis' => $priceBasis,
            'vat' => $vats === [] ? null : implode(', ', $vats),
            'amount' => $amount === null ? null : $this->format->amount($amount),
        ];
    }

    /**
     * The extra information of the discounts and charges on the gross price of a line (CII), by the
     * path of their element: which of them are charges - KoSIT takes every one as discount (BT-147),
     * the indicator of a charge comes as extra information - and their reasons (EXTENDED). The rest
     * stays extra information of the line. (UBL values carry no field id and go to the further
     * information; a UBL charge on the price is left out by KoSIT and shows up there.)
     *
     * @param list<UnmappedValue> $extras
     * @return array{charges: array<string, true>, reasons: array<string, list<UnmappedValue>>, rest: list<UnmappedValue>}
     */
    private function priceAllowanceCharges(array $extras): array
    {
        $charges = [];
        $reasons = [];
        $rest = [];
        foreach ($extras as $value) {
            $key = $this->priceAllowanceCharge($value->path);
            $name = $value->names[count($value->names) - 1];
            if ($key !== null && $name === 'Indicator' && Rules::indicator($value->value) === true) {
                $charges[$key] = true;
            } elseif ($key !== null && $name === 'Reason') {
                $reasons[$key][] = $value;
            } else {
                $rest[] = $value;
            }
        }

        return ['charges' => $charges, 'reasons' => $reasons, 'rest' => $rest];
    }

    /**
     * The path of the discount or charge on a gross price of a line that a path lies in, or null.
     */
    private function priceAllowanceCharge(string $path): ?string
    {
        return preg_match('#^(.*/(?:[^/:]+:)?GrossPriceProductTradePrice(?:\[\d+\])?/(?:[^/:]+:)?AppliedTradeAllowanceCharge(?:\[\d+\])?)(?:/|$)#', $path, $match)
            ? $match[1]
            : null;
    }

    /**
     * The prices of a CII line that gives several gross or several net prices or a price with a type, each from its own
     * element - null for a line with the prices of EN 16931. ZUGFeRD / Factur-X EXTENDED gives each price a base
     * quantity of its own and, since Factur-X 1.10.0, an old and a new price (UNTDID 5387: AAL, AAK) beside the one
     * the line applies; the model has one net price, one gross price and one base quantity, the view of KoSIT joins
     * what several prices give ("5500.00, 500.00", the base quantities 100 and 10 as "10010"). The amounts and the
     * discounts of the view name the element they come from, the type and the base quantity of each price come as
     * extra information of the line (Coverage reports the base quantities of such a line).
     *
     * The price the line applies is its first net price without a type, the list price that one follows from its first
     * gross price without a type ("main"): what else their elements hold stays extra information of the line, named by
     * its field. What else the element of a further price holds goes with that price ("extras"). A price without an
     * amount is none to show: its type and base quantity stay extra information. The result: the price applied, the
     * gross prices, the net prices beside the one applied and the extra information left to the line.
     *
     * @param array<string, mixed> $price the price details of the line (BG-29)
     * @param list<UnmappedValue> $extras the extra information of the line
     * @return array{applied: LinePrice|null, gross: list<LinePrice>, net: list<LinePrice>, rest: list<UnmappedValue>}|null
     */
    private function pricesByElement(array $price, array $extras): ?array
    {
        // each price by the path of its element: its kind and position, what the view gives of it - its amount, its
        // discounts - and what the extra information in its element says: its type, its base quantity with the unit
        $order = [];
        $amounts = [];
        $discounts = [];
        $types = [];
        $bases = [];
        $several = false;
        foreach (['Item_gross_price' => true, 'Item_net_price' => true, 'Item_price_discount' => false] as $field => $isAmount) {
            foreach ($this->leaves($price[$field] ?? null) as $leaf) {
                $element = self::priceElement($this->source($leaf));
                if ($element === null) {
                    continue;
                }
                $order[$element['key']] = [$element['kind'], $element['position'] ?? 1];
                $several = $several || $element['position'] !== null;
                if ($isAmount) {
                    $amounts[$element['key']] = $this->value($leaf);
                } else {
                    $discounts[$element['key']][] = $leaf;
                }
            }
        }
        $placed = [];
        foreach ($extras as $index => $value) {
            $element = self::priceElement($value->path);
            if ($element === null) {
                continue;
            }
            $placed[$index] = $element;
            $order[$element['key']] = [$element['kind'], $element['position'] ?? 1];
            $several = $several || $element['position'] !== null;
            if ($element['below'] === 'TypeCode') {
                $types[$element['key']] = trim($value->value);
            } elseif ($element['below'] === 'BasisQuantity') {
                $bases[$element['key']] = [trim($value->value), $value->attributes['unitCode'] ?? null];
            }
        }
        if (! $several && $types === []) {
            return null;
        }

        // in the order of the document: the gross prices, then the net prices
        asort($order);
        $applied = null;
        $list = null;
        foreach ($order as $key => [$kind]) {
            if (isset($types[$key])) {
                continue;
            }
            if ($kind === 'Gross') {
                $list ??= $key;
            } elseif (($amounts[$key] ?? null) !== null) {
                $applied ??= $key;
            }
        }

        $rest = [];
        $with = [];
        foreach ($extras as $index => $value) {
            $element = $placed[$index] ?? null;
            if ($element === null || ($amounts[$element['key']] ?? null) === null) {
                $rest[] = $value;
            } elseif (! in_array($element['below'], ['TypeCode', 'BasisQuantity'], true)) {
                if ($element['key'] === $applied || $element['key'] === $list) {
                    $rest[] = $value;
                } else {
                    $with[$element['key']][] = $value;
                }
            }
        }

        $result = ['applied' => null, 'gross' => [], 'net' => [], 'rest' => $rest];
        foreach ($order as $key => [$kind]) {
            $found = [
                'type' => $types[$key] ?? null, 'amount' => $amounts[$key] ?? null, 'basis' => $bases[$key][0] ?? null, 'unit' => $bases[$key][1] ?? null,
                'discounts' => $discounts[$key] ?? [], 'extras' => $with[$key] ?? [], 'main' => $key === $applied || $key === $list,
            ];
            if ($kind === 'Gross') {
                $result['gross'][] = $found;
            } elseif ($key === $applied) {
                $result['applied'] = $found;
            } else {
                $result['net'][] = $found;
            }
        }

        return $result;
    }

    /**
     * The element of a gross or net price of a CII line that a path lies in or names: its path ("key"), its kind
     * ("Gross", "Net"), its position where the line has several of the kind, and the path below it without the prefix
     * of its first name ("TypeCode", "BasisQuantity", '' for the element itself) - null for any other path.
     *
     * @return array{key: string, kind: string, position: int|null, below: string}|null
     */
    private static function priceElement(string $path): ?array
    {
        if (preg_match(self::PRICE_ELEMENT, $path, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        return [
            'key' => (string) $match[1],
            'kind' => (string) $match[2],
            'position' => $match[3] === null ? null : (int) $match[3],
            'below' => $match[4] === null ? '' : (preg_replace('#^[^/:]+:#', '', $match[4]) ?? $match[4]),
        ];
    }

    /**
     * "je 10 Stück" where the net price refers to more than one unit (BT-149, BT-150).
     *
     * @param array<string, mixed> $price
     */
    private function priceBasis(array $price): ?string
    {
        return $this->per($this->value($price['Item_price_base_quantity'] ?? null), $this->value($price['Item_price_base_quantity_unit_of_measure'] ?? null));
    }

    /**
     * "je 10 Stück" for a price that refers to more than one unit - null for a price of one unit or without a base
     * quantity.
     */
    private function per(?string $basis, ?string $unit): ?string
    {
        if ($basis === null || Decimal::isOne($basis)) {
            return null;
        }

        return $this->texts->get('lines.per', ['quantity' => trim($this->format->quantity($basis) . ' ' . $this->unitName($unit, $basis, $this->texts->get('lines.per_case')))]);
    }

    /**
     * The text of the buyer's item identifier: "your" in a letter to the buyer, the customer's where the buyer issues
     * the document itself (self-billing) and writes to the seller.
     */
    private function buyerItemKey(): string
    {
        return $this->invoice->isSelfBilled() ? 'lines.customer_item_id' : 'lines.item_buyer_id';
    }

    private function classification(mixed $node): ?string
    {
        $value = $this->value($node);
        if ($value === null) {
            return null;
        }

        $scheme = $this->attribute($node, 'scheme_identifier');
        $version = $this->attribute($node, 'scheme_version_identifier');
        $schemeName = $scheme === null ? null : $this->shortName($this->codeName(CodeList::ItemType, $scheme));

        return $value . ($schemeName !== null ? ' (' . $schemeName . ($version !== null ? ' ' . $version : '') . ')' : '');
    }

    /**
     * "Nachlass (Mengenrabatt): 5 % von 40,00 = -2,00"
     *
     * @param array<string, mixed> $group
     */
    private function allowanceText(string $labelKey, array $group, string $prefix, bool $allowance): string
    {
        $reason = $this->reason($group, $prefix, $allowance);
        $base = $this->value($group[$prefix . '_base_amount'] ?? null);
        $percent = $this->value($group[$prefix . '_percentage'] ?? null);
        $amount = $this->value($group[$prefix . '_amount'] ?? null);

        $calculation = $percent === null ? null : ($base === null
            ? $this->format->percent($percent)
            : $this->texts->get('lines.percent_of', ['percent' => $this->format->percent($percent), 'base' => $this->format->amount($base)]));
        $value = $amount === null ? null : $this->format->amount($allowance ? Decimal::negate($amount) : $amount);

        return $this->labelled(
            $this->texts->get($labelKey) . ($reason !== null ? ' (' . $reason . ')' : ''),
            implode(' = ', array_filter([$calculation, $value], static fn(?string $part): bool => $part !== null)),
        );
    }

    /**
     * Extension values of a line: included products as one line each, the rest as "label: value".
     *
     * @param list<UnmappedValue> $values
     * @return list<string>
     */
    private function lineExtras(array $values, int $skip): array
    {
        $details = [];
        foreach ($this->byParent($values) as $group) {
            if (in_array(ExtendedFields::INCLUDED_ITEM, $group[0]->groups, true)) {
                $details[] = $this->includedItem($group);
                continue;
            }

            foreach ($this->extraRows($group, $skip) as [$label, $value]) {
                $details[] = $this->labelled($label, $value);
            }
        }

        return $details;
    }

    /**
     * The notes of a line, each on a line of its own and with the codes the extension gives it (BT-X-9,
     * BT-X-10) - "Zolltarifnr=87089997 (Zolltarifnummer)" instead of three rows with their names.
     *
     * @param list<UnmappedValue> $extras
     * @return array{0: string|null, 1: list<UnmappedValue>} the notes and the extras not used by them
     */
    private function lineNote(mixed $node, array $extras): array
    {
        $notes = [];
        foreach ($this->leaves($node) as $leaf) {
            $text = $this->text($leaf);
            if ($text === null) {
                continue;
            }

            $source = $this->source($leaf);
            $element = $source === '' ? '' : substr($source, 0, (int) strrpos($source, '/'));
            $codes = [];
            foreach ($extras as $index => $value) {
                if ($element !== '' && in_array($value->id, [ExtendedFields::LINE_NOTE_CONTENT_CODE, ExtendedFields::LINE_NOTE_SUBJECT_CODE], true)
                    && ! isset($codes[$value->id]) && str_starts_with($value->path, $element . '/')) {
                    $codes[$value->id] = $this->clean($value->value);
                    unset($extras[$index]);
                }
            }

            $subject = $codes[ExtendedFields::LINE_NOTE_SUBJECT_CODE] ?? null;
            // In UBL, EXTENDED-CTC-FR gives the subject code of a line note in its text (#AAI#text): read as the model
            // reads it (Codec, the text as the document gives it), in a document of that profile read from UBL only -
            // the preview of a built invoice holds the codes of the model as their element.
            if ($subject === null && ! $this->invoice->isBuilt() && $this->invoice->syntax() !== Syntax::Cii && $this->invoice->specification()->profile === 'EXTENDED-CTC-FR') {
                $raw = is_array($leaf) ? ($leaf['value'] ?? null) : $leaf;
                $parts = Codec::decode('note', is_string($raw) ? $raw : $text);
                if (isset($parts['#code'])) {
                    $subject = $parts['#code'];
                    $text = $this->clean($parts['#text']);
                }
            }

            $notes[] = $this->codedText($text, $codes[ExtendedFields::LINE_NOTE_CONTENT_CODE] ?? null, $subject);
        }

        return [$notes === [] ? null : implode("\n", $notes), array_values($extras)];
    }

    /**
     * An included product (BG-X-1): "Enthält: 20 Stück Erdbeer 20 x 150g Becher (Art.-Nr. JOG103 · GTIN 4123...)".
     *
     * @param list<UnmappedValue> $values
     */
    private function includedItem(array $values): string
    {
        $fields = [];
        foreach ($values as $value) {
            $fields[self::INCLUDED_ITEM_FIELDS[$value->id ?? ''] ?? $value->label($this->language)][] = $value;
        }

        $quantity = null;
        if (isset($fields['quantity'][0])) {
            $unit = $fields['quantity'][0]->attributes['unitCode'] ?? null;
            $quantity = trim($this->format->quantity($fields['quantity'][0]->value) . ' ' . $this->unitName($unit, $fields['quantity'][0]->value));
        }

        $name = isset($fields['name'][0]) ? $this->clean($fields['name'][0]->value) : null;

        $identifiers = [];
        foreach (['seller_id' => 'lines.item_seller_id', 'buyer_id' => $this->buyerItemKey()] as $role => $key) {
            foreach ($fields[$role] ?? [] as $value) {
                $this->addInline($identifiers, $this->texts->get($key), $this->clean($value->value));
            }
        }
        foreach (['global_id', 'industry_id', 'id'] as $role) {
            foreach ($fields[$role] ?? [] as $value) {
                [$label, $text] = $this->schemed('lines.item_standard_id', $this->clean($value->value), $value->attributes['schemeID'] ?? null, CodeList::IdentifierScheme);
                $this->addInline($identifiers, $label, $text);
            }
        }
        foreach ($fields as $role => $list) {
            if (! in_array($role, self::INCLUDED_ITEM_FIELDS, true)) {
                foreach ($this->extraRows($list, Labels::depth(ExtendedFields::INCLUDED_ITEM) ?? 0) as [$label, $value]) {
                    $this->addInline($identifiers, $label, $value);
                }
            }
        }

        $description = isset($fields['description'][0]) ? $this->clean($fields['description'][0]->value) : null;
        $text = trim(implode(' ', array_filter([$quantity, $name])));
        $additions = array_filter([$description, $identifiers === [] ? null : implode(' · ', $identifiers)]);

        return $this->labelled($this->texts->get('lines.included'), $text . ($additions === [] ? '' : ' (' . implode($this->texts->get('label.semicolon'), $additions) . ')'));
    }
}
