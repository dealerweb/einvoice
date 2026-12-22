<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation\XPath;

/**
 * A part of a regular expression as Saxon's RECompiler builds it (net.sf.saxon.regex.Operation and its kinds): Regex
 * reads a pattern into these parts, optimizes them as Saxon does and writes PCRE from them.
 *
 * @internal
 *
 * @phpstan-import-type Ranges from Regex
 * @phpstan-import-type CharacterClass from Regex
 */
final class RegexOperation
{
    /** Characters in a row (OpAtom). */
    public const ATOM = 'atom';

    /** A class (OpCharClass). */
    public const CHARACTER_CLASS = 'class';

    /** Parts in a row (OpSequence). */
    public const SEQUENCE = 'sequence';

    /** Alternatives (OpChoice). */
    public const CHOICE = 'choice';

    /** A group that captures (OpCapture). */
    public const CAPTURE = 'capture';

    /** A repetition (OpRepeat; of a part of fixed length OpGreedyFixed or OpReluctantFixed). */
    public const REPEAT = 'repeat';

    /** A repetition that gives nothing back (OpUnambiguousRepeat). */
    public const POSSESSIVE = 'possessive';

    /** "^" (OpBOL). */
    public const BOL = 'bol';

    /** "$" (OpEOL). */
    public const EOL = 'eol';

    /** \N (OpBackReference). */
    public const BACK_REFERENCE = 'backref';

    /** The empty string (OpNothing). */
    public const NOTHING = 'nothing';

    /** The end of the pattern (OpEndProgram). */
    public const END = 'end';

    /**
     * @param list<self> $operations the parts of a sequence, the branches of a choice, the part a group or a
     *                               repetition holds
     * @param list<int> $characters the code points of an atom
     * @param Ranges $ranges the code points a class matches
     * @param CharacterClass|null $class a class as Saxon represents it, for the optimization
     * @param bool $fixed a repetition of a part of fixed length
     * @param self|null $hidden of nothing: the part repeated at most zero times, for the numbers of its groups
     */
    public function __construct(
        public readonly string $kind,
        public array $operations = [],
        public readonly array $characters = [],
        public readonly array $ranges = [],
        public readonly ?array $class = null,
        public readonly int $group = 0,
        public int $min = 1,
        public readonly int $max = 1,
        public readonly bool $greedy = true,
        public readonly bool $fixed = false,
        public readonly ?self $hidden = null,
    ) {}
}
