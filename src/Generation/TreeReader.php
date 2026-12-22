<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Generation;

use Closure;
use Dealerweb\EInvoice\Rules;
use Dealerweb\EInvoice\Specification;
use Dealerweb\EInvoice\Validation\Scenario;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

/**
 * Reads a document into the nodes of its tree (Tree) - every element and attribute with its id, in document order,
 * values as written. What the tree does not know (elements outside the syntax the tree covers, attributes of other
 * namespaces) is left out and listed by unknown() - unless it carries no information, by the rules of
 * Document::unmapped(): the currency of an amount that is the invoice or VAT accounting currency, the provenance of a
 * code or identifier, the list or scheme id of an element that is read, xsi:schemaLocation, the version of UBL.
 *
 * Elements with the same name in the same place are told apart like the workbook does: by the fixed values in their
 * subtree (ChargeIndicator of allowances and charges, schemeID of tax registrations, TypeCode of additional documents,
 * listID of a non-VAT tax code; in UBL of EXTENDED-CTC-FR the number of the invoice itself in the billing reference
 * that names the parent line of a line; the URI of a UBL extension, with the number of the item of a list it holds a
 * value of where it does) or by the currency of an amount (VAT total in invoice or in accounting currency - in UBL the
 * currency of the amount in the VAT total).
 *
 * A text of several fields is read as its fields (the note of UBL with its subject code), where it holds them in some
 * profiles only as these in an invoice whose specification identifier names one of them (the subject code of a line
 * note in EXTENDED-CTC-FR) - in any other the text is the one field.
 *
 * The places of UBL that Annex A of the French standard XP Z12-012 gives the fields of EXTENDED-CTC-FR are read in an
 * invoice that names that profile only: the annex gives these elements their meaning for it (the manufacturer party
 * of an item is the seller of a line there, a billing reference to the invoice itself names the parent line), in any
 * other invoice they stay unknown, as EN 16931 does not know them. So are the places of AgID's extension for FatturaPA
 * in an invoice with an identifier of AgID (Peppol in Italy): the agent party of the seller is its permanent
 * establishment there, its sales agent in EXTENDED-CTC-FR.
 *
 * @internal
 */
final class TreeReader
{
    /** The profiles whose own places are read in a document that names the profile only. */
    public const NAMED_ONLY = ['EXTENDED-CTC-FR', 'PEPPOL-IT'];

    /** @var list<string> */
    private array $unknown = [];

    /** @var array<string, string> values of the currency nodes (BT-5 invoice currency, BT-6 accounting currency) */
    private array $currencies = [];

    /** @var array<string, string> values of the fields a fixed value refers to ("{BT-1}"), as read */
    private array $values = [];

    /** The profile the specification identifier (BT-24) of the document names, as Specification reads it. */
    private ?string $profile = null;

    private ?DOMXPath $xpath = null;

    /** @var (Closure(DOMElement|DOMAttr, string, bool, int|null): void)|null */
    private ?Closure $visit = null;

    public function __construct(private readonly Tree $tree) {}

    /**
     * @param (Closure(DOMElement|DOMAttr, string, bool, int|null): void)|null $visit called with every element and
     *                 attribute the tree knows: the id of its node, whether it has the fixed value of that node, and the
     *                 number of the item of a list an extension of UBL holds a value of (Node::$number)
     * @param string|null $profile the profile the document is read as, null: the one its identifier (BT-24) names
     * @return list<Node> the children of the root element
     */
    public function read(DOMDocument $document, ?Closure $visit = null, ?string $profile = null): array
    {
        $this->visit = $visit;
        $root = $document->documentElement;
        $expected = $this->tree->root();
        $local = str_contains($expected['name'], ':') ? substr($expected['name'], strpos($expected['name'], ':') + 1) : $expected['name'];
        if ($root === null || $root->namespaceURI !== $expected['namespace'] || $root->localName !== $local) {
            throw new InvalidArgumentException("The document is no {$this->tree->label()} invoice ({$expected['name']}).");
        }

        $this->unknown = [];
        $this->currencies = [];
        $this->values = [];
        $this->xpath = new DOMXPath($document);
        foreach ($this->tree->declared() as $prefix) {
            $this->xpath->registerNamespace($prefix, $this->tree->namespace($prefix));
        }
        foreach (['BT-5', 'BT-6'] as $id) {
            $value = $this->value($id);
            if ($value !== '') {
                $this->currencies[$id] = $value;
            }
        }
        $this->profile = $profile ?? self::named($this->value('BT-24'));

        return $this->children($root, null, '/' . $root->nodeName);
    }

    /**
     * The profile a specification identifier (BT-24) names - Peppol in Italy by an identifier of AgID
     * (Scenario::italian()).
     */
    public static function named(string $identifier): ?string
    {
        return Scenario::italian($identifier) ? 'PEPPOL-IT' : Specification::parse($identifier)->profile;
    }

    /**
     * The value of a field of the document at its place, without whitespace around it - empty where it has none.
     */
    private function value(string $id): string
    {
        if (! isset($this->values[$id])) {
            $value = $this->xpath?->evaluate('string(/*/' . $this->tree->node($id)['path'] . ')');
            $this->values[$id] = is_string($value) ? trim($value) : '';
        }

        return $this->values[$id];
    }

    /**
     * The profile the document read last names by its specification identifier (BT-24) - EXTENDED-CTC-FR, PEPPOL-IT
     * (an identifier of AgID), XRECHNUNG ..., null for none known.
     */
    public function profile(): ?string
    {
        return $this->profile;
    }

    /**
     * The paths of the elements and attributes the last read() left out.
     *
     * @return list<string>
     */
    public function unknown(): array
    {
        return $this->unknown;
    }

    /**
     * The attributes and child elements of an element as nodes.
     *
     * @return list<Node>
     */
    private function children(DOMElement $element, ?string $id, string $path): array
    {
        $nodes = [];
        foreach ($element->attributes as $attribute) {
            $child = $attribute->namespaceURI === null ? $this->candidate($id, '@' . $attribute->localName) : null;
            if ($child === null) {
                if (! $this->carriesNothing($attribute)) {
                    $this->unknown[] = "$path/@{$attribute->nodeName}";
                }
                continue;
            }
            $this->visit?->__invoke($attribute, $child, $this->isFixed($child, $attribute->value), null);
            $nodes[] = new Node($child, $attribute->value);
        }

        $position = [];
        foreach ($element->childNodes as $childElement) {
            if (! $childElement instanceof DOMElement) {
                continue;
            }
            $prefix = $this->tree->prefix((string) $childElement->namespaceURI);
            $name = $prefix === null ? null : $prefix . ':' . $childElement->localName;
            $position[$childElement->nodeName] = ($position[$childElement->nodeName] ?? 0) + 1;
            $childPath = "$path/{$childElement->nodeName}[{$position[$childElement->nodeName]}]";

            $child = $name === null ? null : $this->choose($childElement, $this->candidates($id, $name));
            if ($child === null) {
                if (! Rules::isSyntaxVersion($childElement)) {
                    $this->unknown[] = $childPath;
                }
                continue;
            }

            $node = new Node($child);
            $node->number = $this->number($childElement, $child);
            $this->visit?->__invoke($childElement, $child, $this->isFixed($child, $childElement->textContent), $node->number);
            $node->children = $this->children($childElement, $child, $childPath);
            if (! $this->hasElementChildren($childElement)) {
                $codec = $this->tree->node($child)['codec'] ?? null;
                $codecIn = $this->tree->node($child)['codecIn'] ?? null;
                if ($codec === null) {
                    $node->value = $childElement->textContent;
                } else {
                    // A text of several fields: each part as the virtual child of its name - in a profile without them
                    // the text alone.
                    $parts = $codecIn === null || in_array($this->profile, $codecIn, true)
                        ? Codec::decode($codec, $childElement->textContent)
                        : ['#text' => $childElement->textContent];
                    foreach ($parts as $part => $value) {
                        $node->children[] = new Node($this->candidate($child, $part) ?? throw new InvalidArgumentException("$child has no part $part."), $value);
                    }
                }
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * An attribute the tree does not know that holds nothing the model could lose (Rules::isNoise), or the list or
     * scheme id of an element that is read - its value is what the model holds. Attributes are read only of the
     * elements the tree knows.
     */
    private function carriesNothing(DOMAttr $attribute): bool
    {
        return Rules::isNoise($attribute, array_values($this->currencies)) || in_array($attribute->localName, ['listID', 'schemeID'], true);
    }

    /**
     * The one candidate for an attribute (attributes of an element cannot repeat).
     */
    private function candidate(?string $id, string $name): ?string
    {
        return $this->candidates($id, $name)[0] ?? null;
    }

    /**
     * @return list<string> the child ids of a node with the given name - those of a profile read in its documents only
     *                      where the document names it
     */
    private function candidates(?string $id, string $name): array
    {
        return array_values(array_filter(
            $this->tree->children($id),
            function (string $child) use ($name): bool {
                $node = $this->tree->node($child);

                return $node['name'] === $name
                    && (array_diff($node['profiles'], self::NAMED_ONLY) !== [] || in_array($this->profile, $node['profiles'], true));
            }
        ));
    }

    /**
     * Which of the nodes with the element's name the element is: the one whose fixed values or currency it has,
     * otherwise the one without fixed values.
     *
     * @param list<string> $candidates
     */
    private function choose(DOMElement $element, array $candidates): ?string
    {
        if (count($candidates) < 2) {
            return $candidates[0] ?? null;
        }

        $default = null;
        $distinguishing = $this->tree->distinguishing($candidates);
        foreach ($candidates as $candidate) {
            $node = $this->tree->node($candidate);
            if (isset($node['currency'])) {
                if (($this->currencies[$node['currency']] ?? null) === self::currency($element)) {
                    return $candidate;
                }
                $default ??= $candidate;
                continue;
            }

            $fixed = $distinguishing[$candidate];
            if ($fixed === []) {
                $default ??= $candidate;
            } elseif ($this->hasFixed($element, $fixed)) {
                return $candidate;
            }
        }

        return $default;
    }

    /**
     * The currency of an element: its own for an amount, the one of the amount in it for a total (cac:TaxTotal).
     */
    private static function currency(DOMElement $element): string
    {
        if ($element->hasAttribute('currencyID')) {
            return trim($element->getAttribute('currencyID'));
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->hasAttribute('currencyID')) {
                return trim($child->getAttribute('currencyID'));
            }
        }

        return '';
    }

    /**
     * Whether the subtree of an element holds the given fixed values (paths like "/ram:TypeCode" or
     * "/ram:ID/@schemeID"; indicators compared as xs:boolean; "{BT-1}" is the value of that field of the document).
     *
     * @param array<string, string> $fixed
     * @param int|null $number set to the number a fixed value "{n}" reads (matches())
     */
    private function hasFixed(DOMElement $element, array $fixed, ?int &$number = null): bool
    {
        foreach ($fixed as $path => $expected) {
            $current = $element;
            $actual = null;
            foreach (array_slice(explode('/', $path), 1) as $step) {
                if (str_starts_with($step, '@')) {
                    $actual = $current->hasAttribute(substr($step, 1)) ? $current->getAttribute(substr($step, 1)) : null;
                    break;
                }
                [$prefix, $local] = explode(':', $step);
                $next = null;
                foreach ($current->childNodes as $child) {
                    if ($child instanceof DOMElement && $child->localName === $local && $child->namespaceURI === $this->tree->namespace($prefix)) {
                        $next = $child;
                        break;
                    }
                }
                if ($next === null) {
                    return false;
                }
                $current = $next;
                $actual = $current->textContent;
            }
            if ($actual === null || ! $this->matches($expected, $actual, $number)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a value is the fixed one of the tree: the same (indicators compared as xs:boolean), for "{BT-1}" the value
     * of that field of the document, for "{n}" with the number of the item of a list an extension holds a value of
     * ("...:Arrotondamento::{n}") - "{::n}" is that number after "::", which the first item may leave out
     * ("...:TipoRitenuta" is "...:TipoRitenuta::1").
     *
     * @param int|null $number set to the number of the item where the value has one
     */
    private function matches(string $expected, string $actual, ?int &$number = null): bool
    {
        if (preg_match('/^\{(B[GT]-[\w-]+)\}$/', $expected, $reference) === 1) {
            $expected = $this->value($reference[1]);
        }
        if (! self::isNumbered($expected)) {
            return self::normalize($actual) === self::normalize($expected);
        }

        $pattern = str_replace(['\{\:\:n\}', '\{n\}'], ['(?:\:\:([1-9][0-9]{0,8}))?', '([1-9][0-9]{0,8})'], preg_quote(self::normalize($expected), '/'));
        if (preg_match("/^$pattern\\z/", self::normalize($actual), $match) !== 1) {
            return false;
        }
        $number = (int) ($match[1] ?? 1);

        return true;
    }

    /**
     * Whether a fixed value of the tree holds the number of an item of a list.
     */
    private static function isNumbered(string $fixed): bool
    {
        return str_contains($fixed, '{n}') || str_contains($fixed, '{::n}');
    }

    /**
     * Whether a value is the one the tree fixes for its node.
     */
    private function isFixed(string $id, string $value): bool
    {
        $fixed = $this->tree->node($id)['fixed'] ?? null;

        return $fixed !== null && $this->matches($fixed, $value);
    }

    /**
     * The number of the item of a list an element holds a value of (Tree::linkedAbove()), read from the fixed value of
     * its node with "{n}" or "{::n}" ("urn:fdc:agid.gov.it:fatturapa:TipoRitenuta::2") - null for another node or a
     * value without the number.
     */
    private function number(DOMElement $element, string $id): ?int
    {
        if (! isset($this->tree->node($id)['linked'])) {
            return null;
        }
        foreach ($this->tree->fixedBelow($id) as $path => $expected) {
            $number = null;
            if (self::isNumbered($expected) && $this->hasFixed($element, [$path => $expected], $number)) {
                return $number;
            }
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        $value = trim($value);

        return match (strtolower($value)) {
            'true', '1' => 'true',
            'false', '0' => 'false',
            default => $value,
        };
    }

    private function hasElementChildren(DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return true;
            }
        }

        return false;
    }
}
