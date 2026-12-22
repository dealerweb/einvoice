<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Generation;

use Dealerweb\EInvoice\Rules;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Writes nodes of a tree (Tree) as a document of a profile: every element in the order of the schema, values as given.
 * What the specification fixes is added where it is missing - the ChargeIndicator of an allowance or charge, the
 * schemeID of a tax registration, the TypeCode of an additional document, the format of a date, the currency of an
 * amount, in UBL of EXTENDED-CTC-FR the number of the invoice itself in the billing reference that names the parent line
 * of a line, in UBL the URI of an extension, with the number of the item of a list it holds a value of where it does
 * (AgID: "urn:fdc:agid.gov.it:fatturapa:TipoRitenuta::2") -, and so are the containers the profile's schema requires
 * although they may be empty (ram:ApplicableHeaderTradeDelivery). A value of several fields (the note of UBL with its
 * subject code) is written as the one text of its element.
 *
 * A node has to be a child of the node it is given in and belong to the profile; a node that may occur once must not be
 * given twice, nor an element that several nodes share more often than its schema allows (the reason code of a charge
 * as BT-105 and BT-177).
 *
 * @phpstan-import-type TreeNode from Tree
 *
 * @internal
 */
final class TreeWriter
{
    private DOMDocument $document;

    /** @var array<string, string> values of the currency nodes (BT-5, BT-6) */
    private array $currencies = [];

    /** @var array<string, string> the first value given for each field, for a fixed value that refers to it ("{BT-1}") */
    private array $values = [];

    /** The profile as the messages name it. */
    private readonly string $profileName;

    /**
     * @param string $profile the part of the tree written in: MINIMUM, BASIC WL, BASIC, EN16931, EXTENDED, XRECHNUNG,
     *                        PEPPOL or EXTENDED-CTC-FR in CII; CORE, XRECHNUNG, PEPPOL or EXTENDED-CTC-FR in UBL
     * @param string|null $name the profile as the messages name it, where it writes in the part of another (CIUS-RO
     *                          in CORE)
     * @param bool $preview written to be shown (Generator::preview()): a subject code a note would not give back as its
     *                      code is written into its text all the same, as the invoice holds it
     * @param string|null $release the release of ZUGFeRD / Factur-X written, for the messages (Tree::inProfiles()) -
     *                             by default the one that applies on the day
     */
    public function __construct(private readonly Tree $tree, private readonly string $profile, ?string $name = null, private readonly bool $preview = false, private readonly ?string $release = null)
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->profileName = $name ?? $profile;
    }

    /**
     * @param list<Node> $nodes the children of the root element
     * @throws InvalidArgumentException a node is not allowed where it is given
     */
    public function write(array $nodes): DOMDocument
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->document->formatOutput = true;
        $root = $this->tree->root();
        $element = $this->document->createElementNS($root['namespace'], $root['name']);
        // The prefixes of the syntax, and the one of UBL's extensions where an extension is written.
        foreach ([...$this->tree->declared(), ...$this->used($nodes)] as $prefix) {
            $element->setAttributeNS('http://www.w3.org/2000/xmlns/', "xmlns:$prefix", $this->tree->namespace($prefix));
        }
        $this->document->appendChild($element);

        $this->currencies = [];
        $this->values = [];
        $this->collectValues($nodes);
        $this->writeChildren($element, null, $nodes);

        return $this->document;
    }

    /**
     * Writes the given children of an element, adds the implied ones and puts them in the order of the schema.
     *
     * @param list<Node> $nodes
     * @param int|null $number the number of the item of a list the element holds a value of (Node::$number)
     */
    private function writeChildren(DOMElement $element, ?string $parent, array $nodes, ?int $number = null): void
    {
        $counts = [];
        $shared = [];
        foreach ($nodes as $node) {
            $row = $this->tree->node($node->id);
            if ($row['parent'] !== $parent) {
                throw new InvalidArgumentException($this->label($node) . ' is not a part of ' . ($parent ?? 'the document') . '.');
            }
            if (! in_array($this->profile, $row['profiles'], true)) {
                throw new InvalidArgumentException($this->label($node) . " is not a part of the profile {$this->profileName}. " . $this->tree->inProfiles($node->id, $this->release));
            }
            $counts[$node->id] = ($counts[$node->id] ?? 0) + 1;
            $max = $row['maxima'][$this->profile] ?? $row['max'];
            if ($max > 0 && $counts[$node->id] > $max) {
                throw new InvalidArgumentException($this->label($node) . " may occur at most $max time(s) in the profile {$this->profileName}." . $this->tree->newerLimit($node->id, $this->profile));
            }
            if (isset($row['occurs'][$this->profile])) {
                $shared[$row['name']][] = $node->given ?? $node->id;
                $occurs = $row['occurs'][$this->profile];
                if ($occurs > 0 && count($shared[$row['name']]) > $occurs) {
                    throw new InvalidArgumentException("{$row['name']} may occur at most $occurs time(s) in the profile {$this->profileName}, given for " . implode(', ', array_unique($shared[$row['name']])) . '.');
                }
            }
            if ($node->value !== null && $node->children !== [] && ! $this->onlyAttributes($node->children)) {
                throw new InvalidArgumentException("{$node->id} has a value and child elements.");
            }
        }

        $nodes = [...$nodes, ...$this->implied($parent, $nodes, $number)];

        // Attributes first, then the elements in schema order; nodes at the same position keep their order.
        $positions = [];
        foreach ($nodes as $index => $node) {
            $row = $this->tree->node($node->id);
            $positions[$index] = str_starts_with($row['name'], '@') ? -1 : $row['order'];
        }
        $indexes = array_keys($nodes);
        usort($indexes, static fn(int $a, int $b): int => [$positions[$a], $a] <=> [$positions[$b], $b]);

        $parts = [];
        foreach ($indexes as $index) {
            $node = $nodes[$index];
            $row = $this->tree->node($node->id);
            $name = $row['name'];
            if ($row['virtual'] ?? false) {
                // A code written into the text is read back as such only in the form of the subject codes of UNTDID
                // 4451 (Codec::decode()); another would be read as part of the text.
                if (! $this->preview && $name === '#code' && ($node->value ?? '') !== '' && preg_match('/^' . Codec::CODE . '\z/', (string) $node->value) !== 1) {
                    throw new InvalidArgumentException("{$node->id}: \"" . Rules::excerpt((string) $node->value) . '" does not look like a subject code of UNTDID 4451 (AAI, GS7) - it is written into the text (#AAI#text) and would not be read back as a code.');
                }
                $parts[$name] = $node->value ?? '';
                continue;
            }
            if (str_starts_with($name, '@')) {
                $element->setAttribute(substr($name, 1), $node->value ?? '');
                continue;
            }

            $child = $this->document->createElementNS($this->tree->namespace(strstr($name, ':', true) ?: ''), $name);
            $element->appendChild($child);
            $this->writeChildren($child, $node->id, $node->children, $node->number);
            if ($node->value !== null) {
                $child->appendChild($this->document->createTextNode($node->value));
            }
        }
        $codec = $parent === null ? null : ($this->tree->node($parent)['codec'] ?? null);
        if ($codec !== null && $parts !== []) {
            $element->appendChild($this->document->createTextNode(Codec::encode($codec, $parts)));
        }
    }

    /**
     * The children the writer adds to an element when they are not given: fixed values, defaults, the currency of an
     * amount, required containers whose content is implied (ChargeIndicator), required containers that may be empty.
     *
     * @param list<Node> $given
     * @param int|null $number the number of the item of a list the parent holds a value of, for a fixed value "{n}" or "{::n}"
     * @return list<Node>
     */
    private function implied(?string $parent, array $given, ?int $number): array
    {
        $present = [];
        foreach ($given as $node) {
            $present[$node->id] = true;
            $present[$this->tree->node($node->id)['name']] = true;
        }

        $implied = [];
        $parentRow = $parent === null ? null : $this->tree->node($parent);
        foreach ($this->tree->children($parent) as $id) {
            if (isset($present[$id])) {
                continue;
            }
            $row = $this->tree->node($id);
            if (! in_array($this->profile, $row['profiles'], true) || ($row['virtual'] ?? false)) {
                continue;
            }

            if (isset($row['fixed']) || (isset($row['default']) && in_array($this->profile, $row['defaultIn'] ?? [$this->profile], true))) {
                $value = $row['fixed'] ?? $row['default'];
                if (preg_match('/^\{(B[GT]-[\w-]+)\}$/', $value, $reference) === 1) {
                    $value = $this->values[$reference[1]] ?? '';
                } elseif (str_contains($value, '{n}') || str_contains($value, '{::n}')) {
                    $number ?? throw new InvalidArgumentException("$parent is written without the number of the item it holds a value of.");
                    $value = str_replace(['{::n}', '{n}'], ["::$number", (string) $number], $value);
                }
                $implied[] = new Node($id, $value);
            } elseif ($row['name'] === '@currencyID' && isset($parentRow['currency'], $this->currencies[$parentRow['currency']])) {
                $implied[] = new Node($id, $this->currencies[$parentRow['currency']]);
            } elseif ($this->minimum($row) > 0 && ! isset($row['type']) && $this->structural($id)) {
                $implied[] = new Node($id);
            } else {
                continue;
            }
            $present[$row['name']] = true;
        }

        foreach ($parentRow['required'][$this->profile] ?? [] as $name) {
            if (isset($present[$name])) {
                continue;
            }
            foreach ($this->tree->children($parent) as $id) {
                if ($this->tree->node($id)['name'] === $name) {
                    $implied[] = new Node($id);
                    break;
                }
            }
        }

        return $implied;
    }

    /**
     * How often a node has to occur at least in the part written: the minimum of its schema, of the part of an older
     * release where that differs (CII: the delivery of an invoice in Factur-X 1.09.2).
     *
     * @param TreeNode $row
     */
    private function minimum(array $row): int
    {
        return $row['minima'][$this->profile] ?? $row['min'] ?? 0;
    }

    /**
     * A container whose content the writer adds by itself: its subtree holds fixed values or defaults reached through
     * containers only - the ChargeIndicator of an allowance or charge, the tax scheme of a tax registration in UBL, not
     * the tax registration whose identifier the user gives.
     */
    private function structural(string $id): bool
    {
        foreach ($this->tree->children($id) as $child) {
            $row = $this->tree->node($child);
            if ((isset($row['fixed']) || isset($row['default'])) && $this->minimum($row) > 0) {
                return true;
            }
            if (! isset($row['type']) && $this->minimum($row) > 0 && $this->structural($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A node as a message names it: by the field given for it where that is another one - "BT-9 (BT-20-00,
     * ram:SpecifiedTradePaymentTerms)" for the payment terms a due date needs.
     */
    private function label(Node $node): string
    {
        return $node->given === null || $node->given === $node->id
            ? $node->id
            : "{$node->given} ({$node->id}, " . $this->tree->node($node->id)['name'] . ')';
    }

    /**
     * Whether the children of a node are attributes or parts of its value only.
     *
     * @param list<Node> $nodes
     */
    private function onlyAttributes(array $nodes): bool
    {
        foreach ($nodes as $node) {
            $row = $this->tree->node($node->id);
            if (! str_starts_with($row['name'], '@') && ! ($row['virtual'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The prefixes the nodes use beyond those the root element always declares: ext of an extension of UBL.
     *
     * @param list<Node> $nodes
     * @return list<string>
     */
    private function used(array $nodes): array
    {
        $prefixes = [];
        foreach ($nodes as $node) {
            $name = $this->tree->node($node->id)['name'];
            if (str_contains($name, ':') && ! str_starts_with($name, '@')) {
                $prefixes[explode(':', $name)[0]] = true;
            }
            foreach ($this->used($node->children) as $prefix) {
                $prefixes[$prefix] = true;
            }
        }

        return array_values(array_diff(array_keys($prefixes), $this->tree->declared()));
    }

    /**
     * The currencies and the first value of each field given.
     *
     * @param list<Node> $nodes
     */
    private function collectValues(array $nodes): void
    {
        foreach ($nodes as $node) {
            if ($node->value !== null) {
                $this->values[$node->id] ??= trim($node->value);
                if ($node->id === 'BT-5' || $node->id === 'BT-6') {
                    $this->currencies[$node->id] ??= trim($node->value);
                }
            }
            $this->collectValues($node->children);
        }
    }
}
