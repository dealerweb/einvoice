<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Validation\XPath;

use LogicException;

/**
 * Regular expressions of XPath (fn:matches, fn:replace, fn:tokenize) as PCRE. A pattern is read as Saxon 12 reads it
 * (net.sf.saxon.regex.RECompiler) into the parts Saxon builds (RegexOperation), these are optimized as Saxon does
 * (Operation.optimize), and PCRE is written from them, each part with Saxon's meaning:
 *  - what Saxon rejects raises FORX0002;
 *  - a class - an escape (\s, \d, \w, \i, \c, their complements, \p{..}, \P{..}), a bracket, "." - is the set of its
 *    code points as Saxon has it: the categories, \w, \d, \i, \c and the blocks from Saxon's own tables of Unicode
 *    (resources/compiled/categories.php), not the newer ones of PCRE - a character Unicode assigned later is
 *    unassigned (Cn) there -; a bracket with its characters, ranges, class escapes, negation and subtraction, each
 *    hyphen read as Saxon reads it. It is written as one PCRE class of code points;
 *  - flag i adds to a character, and to the characters and ranges of a bracket, their case variants of Saxon's table,
 *    not to a class escape ("all other constructs are unaffected by the i flag", F&O 3.1, 5.6.1.1);
 *  - "." is any character but LF and CR unless flag s is set; "^" is the start of the text and "$" its end, with flag
 *    m also after and before a line feed ("^" not after a final one);
 *  - quantifiers: on "^" or "$", one that allows none of it ("^?", "^*", "^{0,2}") leaves nothing, another is ignored;
 *    on a part that can match the empty string anywhere, "?" is dropped and "+" and "{n,m}" become "*"; a part
 *    repeated at most zero times is nothing, its groups keep their numbers;
 *  - Saxon's optimization, applied to every part of a sequence but its last and to what these hold: a repeated
 *    character, string or class gives nothing back (OpUnambiguousRepeat) at a fixed count, before "^" or "$", and
 *    before a part that, as Saxon tells, cannot begin with what it repeats - Saxon looks at that part only, also where
 *    it can match the empty string ("a*(?:b|c?)a" does not match "aa") -; a repetition of a part of length 0 becomes
 *    the part, one of a part that can match the empty string anywhere takes it at least once;
 *  - with flag m, a pattern that does not begin with "^", a character or a class finds no match where what follows a
 *    "^" in it is not at the start of the text (Saxon's preconditions, REProgram.addPrecondition);
 *  - a back-reference \N takes the further digits that keep its number within the groups opened before it, its group
 *    must be closed; to a group that matched nothing it matches the empty string (F&O 3.1, 5.6.1);
 *  - flag x removes whitespace outside brackets, flag q reads the pattern as text.
 * The matching is PCRE's, which follows XPath; where Saxon's matcher departs from XPath, the package does not follow it
 * and rebuilds no such case. Known, in patterns no rule uses: Saxon goes back into a repeated group only in part
 * ("(x?)*xb" does not match "xb") and loses the captures of a repetition it gives back; makes a greedy repetition at
 * most one turn more than characters are left ("(?:^|x){2}" does not match ""); starts a reluctant repetition of a
 * part of varying length with one turn where the part matches ("(a+)??ab" does not match "ab"); never matches a
 * repetition with a minimum of a part of length 0 that its optimization does not reach, as the last part of a sequence
 * ("(a(?:^|$){2})" matches no text); compares a back-reference with flag i by its own case variants (here as PCRE folds
 * case); ends with an error where it backtracks too long ("()+?\p{P}"); accepts flags of its own after ";" (FORX0001
 * here). Reading a bracket with a subtraction, Saxon puts -1 into it, so to its optimization two such brackets are
 * never disjoint; here a bracket holds its characters only ("[a-[b]]*(?:[c-[d]]|x?)a" matches "aa" in Saxon, not
 * here). Every pattern of the rule sets gives Saxon's results on the values of the test documents and on texts derived
 * from them.
 * Where PCRE cannot follow, the expression fails (FOER0000) instead of not matching: a count above 65535, a pattern too
 * large for PCRE even with its large classes written once (a counted group is copied for each repetition), groups
 * nested deeper than the 250 parentheses of PCRE (a group around alternatives takes two), and a text beyond the limits
 * PHP sets for PCRE - pcre.recursion_limit (100,000 by default) for a long text in a repeated group ("^(?:a|b)*$" from
 * about 50,000 characters, "^(a|b)*$" from about 33,000, ten capturing groups in each other from about 8,300),
 * pcre.backtrack_limit (1,000,000) for one a pattern backtracks over long (of the rules, BR-IT-DC-203 of AgID on an
 * address of about 30 characters in many short parts, BR-IT-DC-141 on about 1,400 characters with a line break); a
 * JIT out of stack is tried once more without it. The JIT of PCRE2 10.40 and 10.42 (PHP 8.2, 8.3) misjudges rare
 * patterns (one of 20,000 generated in a review, right without the JIT and in PHP 8.4; none of the rules).
 *
 * @internal
 *
 * @phpstan-type Ranges list<array{0: int, 1: int}>
 * @phpstan-type CharacterClass array{t: 'empty'|'singleton'|'integers'|'predicate'|'category'|'inverse', r: Ranges, id: string|null, in: string|null, set: bool}
 *
 * A class as Saxon represents it for its optimization (net.sf.saxon.regex.charclass): its kind (EmptyCharacterClass,
 * SingletonCharacterClass, IntSetCharacterClass, PredicateCharacterClass, Categories.Category,
 * InverseCharacterClass), the code points it tests, the shared class it is (an escape, a category, the empty class)
 * or for an inverse the shared class it inverts - Saxon compares these by identity -, and whether Saxon has it as a
 * set of code points (getIntSet).
 */
final class Regex
{
    /** Saxon's count without a limit (Integer.MAX_VALUE), also the largest count a quantifier takes. */
    private const UNBOUNDED = 2147483647;

    /** The largest count of a PCRE quantifier. */
    private const PCRE_COUNT = 65535;

    /** What a part can match of the empty string, as Saxon tells (Operation.MATCHES_ZLS_*). */
    private const EMPTY_AT_START = 1;

    private const EMPTY_AT_END = 2;

    private const EMPTY_ANYWHERE = 7;

    private const EMPTY_NEVER = 1024;

    /** A class of more ranges than this is written once in a pattern too large for PCRE otherwise. */
    private const LARGE_CLASS = 8;

    /** What flag i adds to the range a-z or A-Z besides the other case (Saxon's CaseVariants.ROMAN_VARIANTS). */
    private const ROMAN_VARIANTS = [0x130, 0x131, 0x212A, 0x17F];

    /** "*", "+", "?", "{" */
    private const QUANTIFIERS = [0x2A, 0x2B, 0x3F, 0x7B];

    /** What ends an atom: "$", "^", "(", ")", ".", "[", "]", "|" and an escape. */
    private const ATOM_ENDS = [0x24, 0x5E, 0x28, 0x29, 0x2E, 0x5B, 0x5D, 0x7C, 0x5C];

    /** The character an escape stands for: \n, \r, \t and the escaped metacharacters, "$" among them (XPath). */
    private const SINGLE = [
        0x6E => 0xA, 0x72 => 0xD, 0x74 => 0x9, 0x24 => 0x24, 0x28 => 0x28, 0x29 => 0x29, 0x2A => 0x2A, 0x2B => 0x2B,
        0x2D => 0x2D, 0x2E => 0x2E, 0x3F => 0x3F, 0x5B => 0x5B, 0x5C => 0x5C, 0x5D => 0x5D, 0x5E => 0x5E, 0x7B => 0x7B,
        0x7C => 0x7C, 0x7D => 0x7D,
    ];

    /** The class escapes of Saxon's tables (\s apart): letter => the escape of the table. */
    private const ESCAPES = ['w' => 'w', 'd' => 'd', 'i' => 'i', 'c' => 'c'];

    /** Saxon's empty class (EmptyCharacterClass.getInstance()). */
    private const NONE = ['t' => 'empty', 'r' => [], 'id' => 'empty', 'in' => null, 'set' => true];

    /** Saxon's class of every character (EmptyCharacterClass.getComplement()), also the start of "." and of a group. */
    private const ALL = ['t' => 'inverse', 'r' => [[0, 0x10FFFF]], 'id' => null, 'in' => 'empty', 'set' => true];

    /** @var array<string, array{0: string, 1: int, 2: list<array{0: string, 1: int}>}> cache: flags + pattern => PCRE, its number of groups, its preconditions */
    private static array $compiled = [];

    /** @var array{saxon: string, categories: array<string, string>, escapes: array<string, string>, blocks: array<string, string>, variants: array<int|string, string>}|null */
    private static ?array $tables = null;

    /** @var array<string, Ranges> cache: table and name of a class => its ranges */
    private static array $sets = [];

    /** @var array<int, list<int>>|null code point => its case variants (flag i) */
    private static ?array $variants = null;

    /** @var list<int> the code points of the pattern */
    private array $pattern;

    private int $length;

    private int $index = 0;

    /** The number of the next group (Saxon's capturingOpenParenCount). */
    private int $nextGroup = 1;

    /** @var array<int, true> the groups closed so far */
    private array $closed = [];

    private int $countMin = 0;

    private int $countMax = 0;

    /** @var array<string, string> PCRE of a large class => its name, where the classes are written by name */
    private array $definitions = [];

    /**
     * @param list<int> $pattern
     */
    private function __construct(array $pattern, private readonly bool $caseless, private readonly bool $dotAll, private readonly bool $multiLine, private readonly string $source)
    {
        $this->pattern = $pattern;
        $this->length = count($pattern);
    }

    /**
     * @return array{0: string, 1: int, 2: list<array{0: string, 1: int}>} the PCRE pattern, its number of capturing
     *                                                                       groups and its preconditions
     *
     * @throws DynamicError FORX0001 invalid flags, FORX0002 invalid pattern, FOER0000 a pattern beyond PCRE
     */
    public static function compile(string $pattern, string $flags = ''): array
    {
        $key = $flags . "\0" . $pattern;
        if (isset(self::$compiled[$key])) {
            return self::$compiled[$key];
        }
        if (preg_match('/[^smixq]/', $flags)) {
            throw new DynamicError('FORX0001', "Invalid regular expression flags \"$flags\".");
        }
        $characters = preg_split('//u', $pattern, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            throw new DynamicError('FORX0002', 'Invalid regular expression: no UTF-8.');
        }
        $codePoints = array_map(static fn(string $character): int => (int) mb_ord($character, 'UTF-8'), $characters);
        $literal = str_contains($flags, 'q');
        if (! $literal && str_contains($flags, 'x')) {
            $codePoints = self::withoutWhitespace($codePoints);
        }
        $parser = new self($codePoints, str_contains($flags, 'i'), str_contains($flags, 's'), str_contains($flags, 'm'), $pattern);
        $program = $parser->optimize($literal
            ? new RegexOperation(RegexOperation::SEQUENCE, [new RegexOperation(RegexOperation::ATOM, characters: $codePoints), new RegexOperation(RegexOperation::END)])
            : $parser->pattern());

        $compiled = '~' . $parser->write($program) . '~u';
        $reason = self::refused($compiled);
        if ($reason !== null && str_contains($reason, 'too large')) {
            // PCRE copies a counted group for each repetition: its large classes written once, by name
            $body = $parser->write($program, true);
            if ($parser->definitions !== []) {
                $named = '';
                foreach ($parser->definitions as $class => $name) {
                    $named .= '(?<' . $name . '>' . $class . ')';
                }
                // after all groups of the pattern, which keep their numbers
                $compiled = '~' . $body . '(?(DEFINE)' . $named . ')~u';
                $reason = self::refused($compiled);
            }
        }
        if ($reason !== null) {
            throw new DynamicError('FOER0000', "The regular expression \"$pattern\" goes beyond what PCRE can compile ($reason).");
        }

        return self::$compiled[$key] = [$compiled, $parser->nextGroup - 1, $parser->preconditions($program)];
    }

    /**
     * @throws DynamicError FOER0000 PCRE gives up on the text
     */
    public static function matches(string $input, string $pattern, string $flags = ''): bool
    {
        [$compiled, , $preconditions] = self::compile($pattern, $flags);

        return self::holds($preconditions, $input) && self::run($compiled, static fn(string $compiled): int|false => preg_match($compiled, $input)) === 1;
    }

    /**
     * @throws DynamicError FORX0003 the pattern matches an empty string, FORX0004 invalid replacement, FOER0000 PCRE
     *                      gives up on the text
     */
    public static function replace(string $input, string $pattern, string $replacement, string $flags = ''): string
    {
        [$compiled, $groups, $preconditions] = self::compile($pattern, $flags);
        if (preg_match($compiled, '') === 1) {
            throw new DynamicError('FORX0003', "The pattern \"$pattern\" matches a zero-length string.");
        }
        $replacement = str_contains($flags, 'q') ? addcslashes($replacement, '\\$') : self::replacement($replacement, $groups);
        if (! self::holds($preconditions, $input)) {
            return $input;
        }

        return self::run($compiled, static fn(string $compiled): ?string => preg_replace($compiled, $replacement, $input));
    }

    /**
     * @return list<string>
     *
     * @throws DynamicError FORX0003 the pattern matches an empty string, FOER0000 PCRE gives up on the text
     */
    public static function tokenize(string $input, string $pattern, string $flags = ''): array
    {
        if ($input === '') {
            return [];
        }
        [$compiled, , $preconditions] = self::compile($pattern, $flags);
        if (preg_match($compiled, '') === 1) {
            throw new DynamicError('FORX0003', "The pattern \"$pattern\" matches a zero-length string.");
        }
        if (! self::holds($preconditions, $input)) {
            return [$input];
        }

        return self::run($compiled, static fn(string $compiled): array|false => preg_split($compiled, $input));
    }

    /**
     * Why PCRE does not compile the pattern, null if it does.
     */
    private static function refused(string $compiled): ?string
    {
        return @preg_match($compiled, '') === false ? (error_get_last()['message'] ?? preg_last_error_msg()) : null;
    }

    /**
     * Whether the text has what Saxon's preconditions need at their places; where it has not, Saxon finds no match in
     * it at all.
     *
     * @param list<array{0: string, 1: int}> $preconditions PCRE for the place, the place (a code point)
     *
     * @throws DynamicError FOER0000
     */
    private static function holds(array $preconditions, string $input): bool
    {
        foreach ($preconditions as [$condition, $position]) {
            if ($position > mb_strlen($input, 'UTF-8')) {
                return false;
            }
            $offset = strlen(mb_substr($input, 0, $position, 'UTF-8'));
            if (self::run($condition, static fn(string $compiled): int|false => preg_match($compiled, $input, $match, 0, $offset)) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Runs a PCRE function with the pattern: where its JIT runs out of stack - a long text in a repeated group -
     * once more without JIT, which keeps its matching on the heap. Any other failure, a limit of backtracking or
     * recursion included, fails the expression: a silent "no match" would decide the rule.
     *
     * @template T
     *
     * @param callable(string): (T|false|null) $call
     *
     * @return T
     *
     * @throws DynamicError FOER0000
     */
    private static function run(string $compiled, callable $call): mixed
    {
        $result = $call($compiled);
        if ($result === false || $result === null) {
            if (preg_last_error() === PREG_JIT_STACKLIMIT_ERROR) {
                // (*NO_JIT) opens the pattern, right after its delimiter
                $result = $call(substr_replace($compiled, '(*NO_JIT)', 1, 0));
            }
            if ($result === false || $result === null) {
                throw new DynamicError('FOER0000', 'The regular expression cannot be applied to the text (' . preg_last_error_msg() . ').');
            }
        }

        return $result;
    }
    /**
     * The whole pattern (Saxon's compile): an expression that takes all of it, then the end of the pattern.
     */
    private function pattern(): RegexOperation
    {
        $expression = $this->expression(true);
        if ($this->index !== $this->length) {
            throw $this->invalid($this->pattern[$this->index] === 0x29 ? 'unmatched close paren' : 'unexpected input remains');
        }

        return self::sequenceOf($expression, new RegexOperation(RegexOperation::END));
    }

    /**
     * Branches separated by "|", in a group unless at the top (Saxon's parseExpr).
     */
    private function expression(bool $top): RegexOperation
    {
        $paren = 0;
        $group = 0;
        if (! $top && $this->pattern[$this->index] === 0x28) {
            if ($this->index + 2 < $this->length && $this->pattern[$this->index + 1] === 0x3F && $this->pattern[$this->index + 2] === 0x3A) {
                $paren = 2;
                $this->index += 3;
            } else {
                $paren = 1;
                $this->index++;
                $group = $this->nextGroup++;
            }
        }
        $branches = [$this->branch()];
        while ($this->index < $this->length && $this->pattern[$this->index] === 0x7C) {
            $this->index++;
            $branches[] = $this->branch();
        }
        $expression = count($branches) === 1 ? $branches[0] : new RegexOperation(RegexOperation::CHOICE, $branches);
        if ($paren === 0) {
            return $expression;
        }
        if ($this->index >= $this->length || $this->pattern[$this->index] !== 0x29) {
            throw $this->invalid('missing close paren');
        }
        $this->index++;
        if ($paren === 2) {
            return $expression;
        }
        $this->closed[$group] = true;

        return new RegexOperation(RegexOperation::CAPTURE, [$expression], group: $group);
    }

    /**
     * Pieces up to "|" or ")" (Saxon's parseBranch).
     */
    private function branch(): RegexOperation
    {
        $branch = null;
        while ($this->index < $this->length && $this->pattern[$this->index] !== 0x7C && $this->pattern[$this->index] !== 0x29) {
            $piece = $this->piece();
            $branch = $branch === null ? $piece : self::sequenceOf($branch, $piece);
        }

        return $branch ?? new RegexOperation(RegexOperation::NOTHING);
    }

    /**
     * Two parts in a row (Saxon's makeSequence): a sequence takes in the other part, or the parts of the other.
     */
    private static function sequenceOf(RegexOperation $first, RegexOperation $second): RegexOperation
    {
        if ($first->kind === RegexOperation::SEQUENCE) {
            array_push($first->operations, ...($second->kind === RegexOperation::SEQUENCE ? $second->operations : [$second]));

            return $first;
        }
        if ($second->kind === RegexOperation::SEQUENCE) {
            array_unshift($second->operations, $first);

            return $second;
        }

        return new RegexOperation(RegexOperation::SEQUENCE, [$first, $second]);
    }

    /**
     * A terminal and its quantifier (Saxon's piece).
     */
    private function piece(): RegexOperation
    {
        $terminal = $this->terminal();
        if ($this->index >= $this->length) {
            return $terminal;
        }
        $quantifier = $this->pattern[$this->index];
        if (! in_array($quantifier, self::QUANTIFIERS, true)) {
            $quantifier = 0;
        } elseif ($quantifier === 0x7B) {
            $this->count();
        } else {
            $this->index++;
        }
        if ($quantifier !== 0) {
            if ($terminal->kind === RegexOperation::BOL || $terminal->kind === RegexOperation::EOL) {
                // "^" or "$" repeated: none of it allowed leaves nothing, else it stays as it is
                if ($quantifier === 0x3F || $quantifier === 0x2A || ($quantifier === 0x7B && $this->countMin === 0)) {
                    return new RegexOperation(RegexOperation::NOTHING);
                }
                $quantifier = 0;
            } elseif (self::emptiness($terminal) === self::EMPTY_ANYWHERE) {
                $quantifier = $quantifier === 0x3F ? 0 : 0x2A;
            }
        }
        $greedy = true;
        if ($this->index < $this->length && $this->pattern[$this->index] === 0x3F) {
            $this->index++;
            $greedy = false;
        }
        [$min, $max] = match ($quantifier) {
            0x7B => [$this->countMin, $this->countMax],
            0x3F => [0, 1],
            0x2B => [1, self::UNBOUNDED],
            0x2A => [0, self::UNBOUNDED],
            default => [1, 1],
        };
        if ($max === 0) {
            return new RegexOperation(RegexOperation::NOTHING, hidden: $terminal);
        }
        if ($min === 1 && $max === 1) {
            return $terminal;
        }

        return new RegexOperation(RegexOperation::REPEAT, [$terminal], min: $min, max: $max, greedy: $greedy, fixed: self::length($terminal) !== -1);
    }

    /**
     * {n}, {n,} or {n,m} into $countMin and $countMax (Saxon's bracket).
     */
    private function count(): void
    {
        $this->index++;
        $this->countMin = $this->number();
        if ($this->at() === -1) {
            throw $this->invalid('expected comma or right bracket');
        }
        if ($this->at() === 0x7D) {
            $this->index++;
            $this->countMax = $this->countMin;

            return;
        }
        if ($this->at() !== 0x2C) {
            throw $this->invalid('expected comma');
        }
        $this->index++;
        if ($this->at() === -1) {
            throw $this->invalid('expected comma or right bracket');
        }
        if ($this->at() === 0x7D) {
            $this->index++;
            $this->countMax = self::UNBOUNDED;

            return;
        }
        $this->countMax = $this->number();
        if ($this->countMax < $this->countMin) {
            throw $this->invalid('bad range');
        }
        if ($this->at() !== 0x7D) {
            throw $this->invalid('missing close brace');
        }
        $this->index++;
    }

    /**
     * The code point at the index, -1 past the end.
     */
    private function at(): int
    {
        return $this->pattern[$this->index] ?? -1;
    }

    /**
     * The digits at the index as a number, at most Java's largest int.
     */
    private function number(): int
    {
        $digits = '';
        while ($this->index < $this->length && self::digit($this->pattern[$this->index])) {
            $digits .= chr($this->pattern[$this->index++]);
        }
        if ($digits === '') {
            throw $this->invalid('expected digit');
        }
        $digits = ltrim($digits, '0');
        if (strlen($digits) > 10 || (int) $digits > self::UNBOUNDED) {
            throw $this->invalid('expected valid number');
        }

        return (int) $digits;
    }

    /**
     * A terminal (Saxon's parseTerminal): an anchor, a class, a group, a back-reference or an atom.
     */
    private function terminal(): RegexOperation
    {
        switch ($this->pattern[$this->index]) {
            case 0x24:
                $this->index++;

                return new RegexOperation(RegexOperation::EOL);
            case 0x5E:
                $this->index++;

                return new RegexOperation(RegexOperation::BOL);
            case 0x2E:
                $this->index++;

                // for the optimization "." is no class of Saxon's but a test that may take any character
                return new RegexOperation(RegexOperation::CHARACTER_CLASS, ranges: $this->dotAll ? [[0, 0x10FFFF]] : self::complement([[0xA, 0xA], [0xD, 0xD]]), class: self::ALL);
            case 0x5B:
                $class = $this->bracket();

                return new RegexOperation(RegexOperation::CHARACTER_CLASS, ranges: $class['r'], class: $class);
            case 0x28:
                return $this->expression(false);
            case 0x29:
                throw $this->invalid("unexpected closing ')'");
            case 0x5D:
                throw $this->invalid("unexpected closing ']'");
            case 0:
                throw $this->invalid('unexpected end of input');
            case 0x2A:
            case 0x2B:
            case 0x3F:
            case 0x7B:
                throw $this->invalid('no expression before quantifier');
            case 0x5C:
                [$kind, $value] = $this->escape(false);
                if ($kind === 'backref') {
                    return new RegexOperation(RegexOperation::BACK_REFERENCE, group: $value);
                }
                $class = is_int($value) ? self::singletonClass($value) : $value;

                return new RegexOperation(RegexOperation::CHARACTER_CLASS, ranges: $class['r'], class: $class);
            default:
                return $this->atom();
        }
    }

    /**
     * Characters as they are, up to one a quantifier follows (Saxon's parseAtom).
     */
    private function atom(): RegexOperation
    {
        $characters = [];
        while ($this->index < $this->length) {
            $character = $this->pattern[$this->index];
            if ($characters !== [] && in_array($this->pattern[$this->index + 1] ?? -1, self::QUANTIFIERS, true)) {
                break;
            }
            if (in_array($character, self::ATOM_ENDS, true)) {
                break;
            }
            if (in_array($character, self::QUANTIFIERS, true)) {
                if ($characters === []) {
                    throw $this->invalid('no expression before quantifier');
                }

                break;
            }
            if ($character === 0x7D) {
                throw $this->invalid('unescaped right curly brace');
            }
            $characters[] = $character;
            $this->index++;
        }
        if ($characters === []) {
            throw new LogicException("An atom without characters in \"$this->source\".");
        }

        return new RegexOperation(RegexOperation::ATOM, characters: $characters);
    }

    /**
     * The escape at the index (Saxon's escape): a character, a class or - outside brackets - a back-reference.
     *
     * @return array{0: 'char', 1: int}|array{0: 'set', 1: CharacterClass}|array{0: 'backref', 1: int}
     */
    private function escape(bool $inBracket): array
    {
        if ($this->index + 1 === $this->length) {
            throw $this->invalid('escape terminates string');
        }
        $this->index += 2;
        $letter = $this->pattern[$this->index - 1];
        if (isset(self::SINGLE[$letter])) {
            return ['char', self::SINGLE[$letter]];
        }
        $name = $letter < 0x80 ? chr($letter) : '';
        if ($name === 's' || $name === 'S') {
            $class = self::integerClass([[0x9, 0xA], [0xD, 0xD], [0x20, 0x20]], 'escape:s');

            return ['set', $name === 's' ? $class : self::inverseClass($class)];
        }
        $lower = strtolower($name);
        if (isset(self::ESCAPES[$lower])) {
            $ranges = self::named('escapes', self::ESCAPES[$lower]) ?? throw new LogicException("resources/compiled/categories.php has no class \\$name.");
            // \d is Saxon's category Nd, \i, \c and \w are predicates
            $class = $lower === 'd' ? self::categoryClass('Nd', $ranges) : self::predicateClass($ranges, 'escape:' . $lower);

            return ['set', ctype_lower($name) ? $class : self::inverseClass($class)];
        }
        if ($name === 'p' || $name === 'P') {
            $class = $this->property();

            return ['set', $name === 'p' ? $class : self::inverseClass($class)];
        }
        if ($name === '0') {
            throw $this->invalid('octal escapes not allowed');
        }
        if (! self::digit($letter)) {
            throw $this->invalid('escape character not allowed');
        }
        if ($inBracket) {
            throw $this->invalid('backreference not allowed within character class');
        }
        // further digits while the number stays within the groups opened so far
        $group = $letter - 0x30;
        while ($this->index < $this->length && self::digit($this->pattern[$this->index])) {
            $longer = $group * 10 + $this->pattern[$this->index] - 0x30;
            if ($longer > $this->nextGroup - 1) {
                break;
            }
            $group = $longer;
            $this->index++;
        }
        if (! isset($this->closed[$group])) {
            throw $this->invalid("invalid backreference \\$group (" . ($group > $this->nextGroup - 1 ? 'no such group' : 'group not yet closed') . ')');
        }

        return ['backref', $group];
    }

    /**
     * The name in braces after \p or \P: a category of one or two characters, or Is and a block.
     *
     * @return CharacterClass
     */
    private function property(): array
    {
        if ($this->index === $this->length || $this->pattern[$this->index] !== 0x7B) {
            throw $this->invalid("expected '{' after \\p");
        }
        $this->index++;
        $close = $this->index;
        while ($close < $this->length && $this->pattern[$close] !== 0x7D) {
            $close++;
        }
        if ($close === $this->length) {
            throw $this->invalid("no closing '}' after \\p");
        }
        $codePoints = array_slice($this->pattern, $this->index, $close - $this->index);
        $name = implode('', array_map(static fn(int $codePoint): string => (string) mb_chr($codePoint, 'UTF-8'), $codePoints));
        // the length of the name as Java counts it, in UTF-16 units
        $units = count($codePoints) + count(array_filter($codePoints, static fn(int $codePoint): bool => $codePoint > 0xFFFF));
        if ($units === 1 || $units === 2) {
            $class = self::categoryClass($name, self::named('categories', $name) ?? throw $this->invalid("unknown character category $name"));
        } elseif (str_starts_with($name, 'Is')) {
            $block = (string) preg_replace('/[\t\n\r _]/', '', substr($name, 2));
            $class = self::integerClass(self::named('blocks', $block) ?? throw $this->invalid('unknown Unicode block: ' . substr($name, 2)));
        } else {
            throw $this->invalid("unknown character category: $name");
        }
        $this->index = $close + 1;

        return $class;
    }
    /**
     * A bracket expression at the index as Saxon builds it (parseCharacterClass): its characters and ranges a new
     * set, joined with its class escapes, negated, less the subtrahend.
     *
     * @return CharacterClass
     */
    private function bracket(): array
    {
        $this->index++;
        if ($this->index + 1 >= $this->length || $this->pattern[$this->index] === 0x5D) {
            throw $this->invalid("missing ']'");
        }
        $positive = true;
        $defining = false;
        $rangeStart = -1;
        $ranges = [];
        $escapes = null;
        $subtrahend = null;
        if ($this->follows(0x5E)) {
            if ($this->follows(0x5E, 0x2D, 0x5B)) {
                throw $this->invalid('nothing before subtraction operator');
            }
            if ($this->follows(0x5E, 0x5D)) {
                throw $this->invalid('empty negative character group');
            }
            $positive = false;
            $this->index++;
        } elseif ($this->follows(0x2D, 0x5B)) {
            throw $this->invalid('nothing before subtraction operator');
        }
        while ($this->index < $this->length && $this->pattern[$this->index] !== 0x5D) {
            $character = $this->pattern[$this->index];
            if ($character === 0x5B) {
                throw $this->invalid("unescaped '[' within square brackets");
            }
            if ($character === 0x5C) {
                $value = $this->escape(true)[1];
                if (! is_int($value)) {
                    if ($defining) {
                        throw $this->invalid("multi-character escape cannot follow '-'");
                    }
                    $escapes = $escapes === null ? $value : self::unionClass($escapes, $value);

                    continue;
                }
                $simple = $value;
            } elseif ($character === 0x2D) {
                if ($this->follows(0x2D, 0x5B)) {
                    $this->index++;
                    $subtrahend = $this->bracket();
                    if (! $this->follows(0x5D)) {
                        throw $this->invalid("expected closing ']' after subtraction");
                    }

                    continue;
                }
                if ($this->follows(0x2D, 0x5D)) {
                    $simple = 0x2D;
                    $this->index++;
                } elseif ($rangeStart >= 0) {
                    $defining = true;
                    $this->index++;

                    continue;
                } elseif ($defining) {
                    throw $this->invalid('bad range');
                } elseif ($this->follows(0x2D, 0x2D) && ! $this->follows(0x2D, 0x2D, 0x5B)) {
                    throw $this->invalid('unescaped hyphen as start of range');
                } else {
                    // XML Schema 1.1: a hyphen anywhere else is a character
                    $simple = 0x2D;
                    $this->index++;
                }
            } else {
                $simple = $character;
                $this->index++;
            }

            if ($defining) {
                if ($rangeStart > $simple) {
                    throw $this->invalid('bad character range: start > end');
                }
                $ranges[] = [$rangeStart, $simple];
                if ($this->caseless) {
                    array_push($ranges, ...self::rangeVariants($rangeStart, $simple));
                }
                $defining = false;
                $rangeStart = -1;

                continue;
            }
            if ($this->follows(0x2D)) {
                // before a subtraction or the closing bracket, the character takes no case variants (as Saxon)
                if ($this->follows(0x2D, 0x5B) || $this->follows(0x2D, 0x5D) || $this->follows(0x2D, 0x2D, 0x5B)) {
                    $ranges[] = [$simple, $simple];

                    continue;
                }
                if ($this->follows(0x2D, 0x2D)) {
                    throw $this->invalid('unescaped hyphen cannot act as end of range');
                }
                $rangeStart = $simple;

                continue;
            }
            $ranges[] = [$simple, $simple];
            if ($this->caseless) {
                foreach (self::variantsOf($simple) as $variant) {
                    $ranges[] = [$variant, $variant];
                }
            }
        }
        if ($this->index === $this->length) {
            throw $this->invalid('unterminated character class');
        }
        $this->index++;
        $class = self::integerClass(self::normalize($ranges));
        if ($escapes !== null) {
            $class = self::unionClass($class, $escapes);
        }
        if (! $positive) {
            $class = self::inverseClass($class);
        }

        return $subtrahend === null ? $class : self::differenceClass($class, $subtrahend);
    }

    /**
     * Whether the characters follow at the index (Saxon's thereFollows).
     */
    private function follows(int ...$characters): bool
    {
        foreach (array_values($characters) as $offset => $character) {
            if (($this->pattern[$this->index + $offset] ?? -1) !== $character) {
                return false;
            }
        }

        return true;
    }

    /**
     * The case variants flag i adds to a range of a bracket: for a-z and A-Z the other case and the Roman variants,
     * else the variants of each character in it.
     *
     * @return Ranges
     */
    private static function rangeVariants(int $first, int $last): array
    {
        if (($first === 0x61 && $last === 0x7A) || ($first === 0x41 && $last === 0x5A)) {
            return [$first === 0x61 ? [0x41, 0x5A] : [0x61, 0x7A], ...array_map(static fn(int $variant): array => [$variant, $variant], self::ROMAN_VARIANTS)];
        }
        $ranges = [];
        foreach (self::variantTable() as $character => $variants) {
            if ($character >= $first && $character <= $last) {
                foreach ($variants as $variant) {
                    $ranges[] = [$variant, $variant];
                }
            }
        }

        return $ranges;
    }

    /**
     * Saxon's optimization of a part (Operation.optimize): a sequence optimizes its parts but the last and lets a
     * repeated character, string or class give nothing back where it finds no ambiguity with the next part; a
     * repetition of a part of fixed length 0 becomes the part; one of a part that can match the empty string
     * anywhere takes it at least once.
     */
    private function optimize(RegexOperation $operation): RegexOperation
    {
        switch ($operation->kind) {
            case RegexOperation::SEQUENCE:
                $parts = $operation->operations;
                if ($parts === []) {
                    return new RegexOperation(RegexOperation::NOTHING);
                }
                if (count($parts) === 1) {
                    return $parts[0];
                }
                for ($i = 0; $i < count($parts) - 1; $i++) {
                    $original = $parts[$i];
                    $part = $this->optimize($original);
                    $parts[$i] = $part;
                    if ($part->kind !== RegexOperation::REPEAT && $part->kind !== RegexOperation::POSSESSIVE) {
                        continue;
                    }
                    $repeated = $original->operations[0];
                    if (($repeated->kind === RegexOperation::ATOM || $repeated->kind === RegexOperation::CHARACTER_CLASS)
                        && ($original->min === $original->max || $this->unambiguous($repeated, $parts[$i + 1], ! $original->greedy))) {
                        $parts[$i] = new RegexOperation(RegexOperation::POSSESSIVE, [$repeated], min: $original->min, max: $original->max);
                    }
                }
                $operation->operations = $parts;

                return $operation;
            case RegexOperation::CHOICE:
                $operation->operations = array_map($this->optimize(...), $operation->operations);

                return $operation;
            case RegexOperation::CAPTURE:
            case RegexOperation::POSSESSIVE:
                $operation->operations = [$this->optimize($operation->operations[0])];

                return $operation;
            case RegexOperation::REPEAT:
                $part = $operation->operations[0];
                if ($operation->fixed && $operation->greedy && self::length($part) === 0) {
                    // OpGreedyFixed
                    return $part;
                }
                $operation->operations = [$this->optimize($part)];
                if (! $operation->fixed && $operation->min === 0 && self::emptiness($operation->operations[0]) === self::EMPTY_ANYWHERE) {
                    // OpRepeat
                    $operation->min = 1;
                }

                return $operation;
            default:
                return $operation;
        }
    }

    /**
     * Whether a repeated character, string or class can give nothing back before the next part (Saxon's
     * noAmbiguity): at the end only if greedy, before "^" or "$" always, before a repetition that may be empty never,
     * else where Saxon finds the first characters of both disjoint.
     */
    private function unambiguous(RegexOperation $repeated, RegexOperation $next, bool $reluctant): bool
    {
        if ($next->kind === RegexOperation::END) {
            return ! $reluctant;
        }
        if ($next->kind === RegexOperation::BOL || $next->kind === RegexOperation::EOL) {
            return true;
        }
        if (($next->kind === RegexOperation::REPEAT || $next->kind === RegexOperation::POSSESSIVE) && $next->min === 0) {
            return false;
        }

        return self::disjoint($this->initial($repeated), $this->initial($next));
    }

    /**
     * The characters a part can begin with, as Saxon tells (getInitialCharacterClass): a sequence its parts' up to
     * one that does not match the empty string, a choice its branches', a group, an anchor or a back-reference any.
     *
     * @return CharacterClass
     */
    private function initial(RegexOperation $operation): array
    {
        switch ($operation->kind) {
            case RegexOperation::ATOM:
                if ($operation->characters === []) {
                    return self::NONE;
                }
                $first = $operation->characters[0];
                $variants = $this->caseless ? self::variantsOf($first) : [];

                return $variants === [] ? self::singletonClass($first) : self::integerClass(self::normalize(array_map(static fn(int $member): array => [$member, $member], [$first, ...$variants])));
            case RegexOperation::CHARACTER_CLASS:
                return $operation->class ?? self::ALL;
            case RegexOperation::SEQUENCE:
                $class = self::NONE;
                foreach ($operation->operations as $part) {
                    $class = self::unionClass($class, $this->initial($part));
                    if (self::emptiness($part) === self::EMPTY_NEVER) {
                        return $class;
                    }
                }

                return $class;
            case RegexOperation::CHOICE:
                $class = self::NONE;
                foreach ($operation->operations as $branch) {
                    $class = self::unionClass($class, $this->initial($branch));
                }

                return $class;
            case RegexOperation::REPEAT:
            case RegexOperation::POSSESSIVE:
                return $this->initial($operation->operations[0]);
            default:
                return self::ALL;
        }
    }

    /**
     * Whether Saxon finds two classes disjoint (isDisjoint of the first): sets by their members, a character by the
     * other's test, categories by their names, an inverse only with the class it inverts; else not.
     *
     * @param CharacterClass $first
     * @param CharacterClass $second
     */
    private static function disjoint(array $first, array $second): bool
    {
        return match ($first['t']) {
            'empty' => true,
            'inverse' => self::inverts($first, $second),
            'singleton' => ! self::contains($second['r'], $first['r'][0][0]),
            'integers' => $second['t'] === 'integers' ? self::intersect($first['r'], $second['r']) === [] : self::inverts($second, $first),
            'predicate' => self::inverts($second, $first),
            'category' => match ($second['t']) {
                'category' => self::categoriesDisjoint(substr((string) $first['id'], 9), substr((string) $second['id'], 9)),
                'inverse' => self::inverts($second, $first),
                'singleton' => ! self::contains($first['r'], $second['r'][0][0]),
                'integers' => self::size($second['r']) <= 100 && self::intersect($first['r'], $second['r']) === [],
                default => false,
            },
        };
    }

    /**
     * Saxon's test of two categories (Categories.Category.isDisjoint): another letter, or two other subcategories.
     */
    private static function categoriesDisjoint(string $first, string $second): bool
    {
        return $first[0] !== $second[0] || (strlen($first) > 1 && strlen($second) > 1 && $first !== $second);
    }

    /**
     * @return CharacterClass Saxon's SingletonCharacterClass
     */
    private static function singletonClass(int $codePoint): array
    {
        return ['t' => 'singleton', 'r' => [[$codePoint, $codePoint]], 'id' => null, 'in' => null, 'set' => true];
    }

    /**
     * @param Ranges $ranges
     *
     * @return CharacterClass Saxon's IntSetCharacterClass, a new one unless it is \s
     */
    private static function integerClass(array $ranges, ?string $id = null): array
    {
        return ['t' => 'integers', 'r' => $ranges, 'id' => $id, 'in' => null, 'set' => true];
    }

    /**
     * @param Ranges $ranges
     *
     * @return CharacterClass Saxon's PredicateCharacterClass, a new one unless it is \i, \c or \w
     */
    private static function predicateClass(array $ranges, ?string $id = null): array
    {
        return ['t' => 'predicate', 'r' => $ranges, 'id' => $id, 'in' => null, 'set' => false];
    }

    /**
     * @param Ranges $ranges
     *
     * @return CharacterClass a category of Saxon's, shared by its name; a subcategory is a set, a category of one
     *                        letter the union of them
     */
    private static function categoryClass(string $name, array $ranges): array
    {
        return ['t' => 'category', 'r' => $ranges, 'id' => 'category:' . $name, 'in' => null, 'set' => strlen($name) > 1];
    }

    /**
     * @param CharacterClass $class
     *
     * @return CharacterClass its complement (Saxon's makeComplement)
     */
    private static function inverseClass(array $class): array
    {
        if ($class['t'] === 'inverse') {
            throw new LogicException('An inverse class is never inverted again: Saxon builds none.');
        }

        return ['t' => 'inverse', 'r' => self::complement($class['r']), 'id' => null, 'in' => $class['id'], 'set' => $class['set']];
    }

    /**
     * @param CharacterClass $first
     * @param CharacterClass $second
     *
     * @return CharacterClass both (Saxon's makeUnion): the other where one is the empty class, else a set or a
     *                        predicate
     */
    private static function unionClass(array $first, array $second): array
    {
        if ($first['t'] === 'empty') {
            return $second;
        }
        if ($second['t'] === 'empty') {
            return $first;
        }
        $ranges = self::union($first['r'], $second['r']);

        return $first['set'] && $second['set'] ? self::integerClass($ranges) : self::predicateClass($ranges);
    }

    /**
     * @param CharacterClass $first
     * @param CharacterClass $second
     *
     * @return CharacterClass the first less the second (Saxon's makeDifference)
     */
    private static function differenceClass(array $first, array $second): array
    {
        if ($first['t'] === 'empty' || $second['t'] === 'empty') {
            return $first;
        }
        $ranges = self::intersect($first['r'], self::complement($second['r']));

        return $first['set'] && $second['set'] ? self::integerClass($ranges) : self::predicateClass($ranges);
    }

    /**
     * Saxon's preconditions that put a part at a fixed place (REProgram.addPrecondition): what follows a "^" at the
     * start of the text, after the parts of fixed length before it. Saxon tests them where the pattern begins with
     * none of "^", a character or a class (REMatcher.match); without flag m they follow from the pattern itself.
     *
     * @return list<array{0: string, 1: int}> PCRE that matches the part at the place, the place (a code point)
     */
    private function preconditions(RegexOperation $program): array
    {
        $first = $program->operations[0] ?? null;
        if (! $this->multiLine || $first === null || in_array($first->kind, [RegexOperation::BOL, RegexOperation::ATOM, RegexOperation::CHARACTER_CLASS], true)) {
            return [];
        }
        $found = [];
        $this->precondition($program, -1, $found);

        return array_map(fn(array $precondition): array => ['~\G(?:' . $this->write($precondition[0]) . ')~u', $precondition[1]], $found);
    }

    /**
     * @param int $position the place of the part, -1 where it has none
     * @param list<array{0: RegexOperation, 1: int}> $found
     */
    private function precondition(RegexOperation $operation, int $position, array &$found): void
    {
        switch ($operation->kind) {
            case RegexOperation::ATOM:
            case RegexOperation::CHARACTER_CLASS:
                if ($position !== -1) {
                    $found[] = [$operation, $position];
                }

                return;
            case RegexOperation::REPEAT:
            case RegexOperation::POSSESSIVE:
                if ($operation->min < 1) {
                    return;
                }
                $part = $operation->operations[0];
                if ($part->kind !== RegexOperation::ATOM && $part->kind !== RegexOperation::CHARACTER_CLASS) {
                    $this->precondition($part, $position, $found);
                } elseif ($position !== -1) {
                    $found[] = [$operation->min === 1 ? $operation : new RegexOperation(RegexOperation::REPEAT, [$part], min: $operation->min, max: $operation->min), $position];
                }

                return;
            case RegexOperation::CAPTURE:
                $this->precondition($operation->operations[0], $position, $found);

                return;
            case RegexOperation::SEQUENCE:
                foreach ($operation->operations as $part) {
                    if ($part->kind === RegexOperation::BOL) {
                        $position = 0;
                    }
                    $this->precondition($part, $position, $found);
                    $length = self::length($part);
                    $position = $position !== -1 && $length !== -1 ? $position + $length : -1;
                }
        }
    }

    /**
     * What a part can match of the empty string, as Saxon tells (matchesEmptyString).
     */
    private static function emptiness(RegexOperation $operation): int
    {
        return match ($operation->kind) {
            RegexOperation::ATOM => $operation->characters === [] ? self::EMPTY_ANYWHERE : self::EMPTY_NEVER,
            RegexOperation::CHARACTER_CLASS => self::EMPTY_NEVER,
            RegexOperation::SEQUENCE => self::sequenceEmptiness(array_map(self::emptiness(...), $operation->operations)),
            RegexOperation::CHOICE => array_reduce($operation->operations, static fn(int $empty, RegexOperation $branch): int => self::emptiness($branch) === self::EMPTY_NEVER ? $empty : $empty | self::emptiness($branch), 0),
            RegexOperation::CAPTURE => self::emptiness($operation->operations[0]),
            RegexOperation::REPEAT, RegexOperation::POSSESSIVE => $operation->min === 0 ? self::EMPTY_ANYWHERE : self::emptiness($operation->operations[0]),
            RegexOperation::BOL => self::EMPTY_AT_START,
            RegexOperation::EOL => self::EMPTY_AT_END,
            RegexOperation::BACK_REFERENCE => 0,
            default => self::EMPTY_ANYWHERE,
        };
    }

    /**
     * What a sequence can match of the empty string, from its parts (Saxon's OpSequence.matchesEmptyString, which
     * stops at the first part that does not match it anywhere).
     *
     * @param list<int> $parts
     */
    private static function sequenceEmptiness(array $parts): int
    {
        foreach ($parts as $part) {
            if ($part === self::EMPTY_NEVER) {
                return self::EMPTY_NEVER;
            }
            if ($part !== self::EMPTY_ANYWHERE) {
                foreach ([self::EMPTY_AT_START, self::EMPTY_AT_END] as $where) {
                    if (array_filter($parts, static fn(int $part): bool => ($part & $where) === 0) === []) {
                        return $where;
                    }
                }

                return 0;
            }
        }

        return self::EMPTY_ANYWHERE;
    }

    /**
     * The fixed length of what a part matches, -1 if it varies (Saxon's getMatchLength).
     */
    private static function length(RegexOperation $operation): int
    {
        switch ($operation->kind) {
            case RegexOperation::ATOM:
                return count($operation->characters);
            case RegexOperation::CHARACTER_CLASS:
                return 1;
            case RegexOperation::SEQUENCE:
                $length = 0;
                foreach ($operation->operations as $part) {
                    $partLength = self::length($part);
                    if ($partLength === -1) {
                        return -1;
                    }
                    $length += $partLength;
                }

                return $length;
            case RegexOperation::CHOICE:
                $lengths = array_unique(array_map(self::length(...), $operation->operations));

                return count($lengths) === 1 ? $lengths[0] : -1;
            case RegexOperation::CAPTURE:
                return self::length($operation->operations[0]);
            case RegexOperation::REPEAT:
            case RegexOperation::POSSESSIVE:
                $length = self::length($operation->operations[0]);

                return $operation->min === $operation->max && $length >= 0 ? $operation->min * $length : -1;
            case RegexOperation::BACK_REFERENCE:
                return -1;
            default:
                return 0;
        }
    }
    /**
     * Whether an inverse is the complement of the very class (Saxon compares the two by identity).
     *
     * @param CharacterClass $inverse
     * @param CharacterClass $class
     */
    private static function inverts(array $inverse, array $class): bool
    {
        return $inverse['t'] === 'inverse' && $inverse['in'] !== null && $class['id'] === $inverse['in'];
    }

    /**
     * PCRE of a part; by name, a large class is called by its name, defined once after the pattern ($definitions).
     */
    private function write(RegexOperation $operation, bool $byName = false): string
    {
        switch ($operation->kind) {
            case RegexOperation::ATOM:
                return implode('', array_map($this->literal(...), $operation->characters));
            case RegexOperation::CHARACTER_CLASS:
                $class = self::classPattern($operation->ranges);
                if (! $byName || count($operation->ranges) <= self::LARGE_CLASS) {
                    return $class;
                }
                $this->definitions[$class] ??= 'c' . count($this->definitions);

                return '(?&' . $this->definitions[$class] . ')';
            case RegexOperation::SEQUENCE:
                $parts = '';
                foreach ($operation->operations as $part) {
                    $parts .= $this->write($part, $byName);
                }

                return $parts;
            case RegexOperation::CHOICE:
                $branches = [];
                foreach ($operation->operations as $branch) {
                    $branches[] = $this->write($branch, $byName);
                }

                return '(?:' . implode('|', $branches) . ')';
            case RegexOperation::CAPTURE:
                return '(' . $this->write($operation->operations[0], $byName) . ')';
            case RegexOperation::REPEAT:
                return $this->repetition($operation, $byName) . ($operation->greedy ? '' : '?');
            case RegexOperation::POSSESSIVE:
                return $this->repetition($operation, $byName) . '+';
            case RegexOperation::BOL:
                return $this->multiLine ? '(?:\A|(?<=\n)(?!\z))' : '\A';
            case RegexOperation::EOL:
                return $this->multiLine ? '(?![^\n])' : '\z';
            case RegexOperation::BACK_REFERENCE:
                // a group that matched nothing matches the empty string; with flag i case-blind, as PCRE folds
                $reference = '\g{' . $operation->group . '}';

                return '(?(' . $operation->group . ')' . ($this->caseless ? '(?i:' . $reference . ')' : $reference) . ')';
            case RegexOperation::NOTHING:
                // a part repeated at most zero times keeps the numbers of its groups
                $groups = $operation->hidden === null ? '' : self::groups($operation->hidden);

                return $groups === '' ? '' : '(?:' . $groups . '){0}';
            default:
                return '';
        }
    }

    /**
     * PCRE of a repetition, without its greed.
     */
    private function repetition(RegexOperation $operation, bool $byName): string
    {
        $min = $operation->min;
        $max = $operation->max;
        if ($min > self::PCRE_COUNT || ($max !== self::UNBOUNDED && $max > self::PCRE_COUNT)) {
            throw new DynamicError('FOER0000', "The regular expression \"$this->source\" repeats more often than PCRE can count (" . self::PCRE_COUNT . ').');
        }
        $part = $operation->operations[0];
        $repeated = $this->write($part, $byName);
        // a character, a class, a group and a back-reference repeat as they are written
        $single = match ($part->kind) {
            RegexOperation::CHARACTER_CLASS, RegexOperation::CAPTURE, RegexOperation::CHOICE, RegexOperation::BACK_REFERENCE => true,
            RegexOperation::ATOM => count($part->characters) === 1,
            default => false,
        };

        return ($single ? $repeated : '(?:' . $repeated . ')') . match (true) {
            $min === 0 && $max === self::UNBOUNDED => '*',
            $min === 1 && $max === self::UNBOUNDED => '+',
            $min === 0 && $max === 1 => '?',
            $max === self::UNBOUNDED => '{' . $min . ',}',
            $min === $max => '{' . $min . '}',
            default => '{' . $min . ',' . $max . '}',
        };
    }

    /**
     * The groups of a part, empty: what keeps their numbers where the part is not matched.
     */
    private static function groups(RegexOperation $operation): string
    {
        $groups = '';
        foreach ($operation->operations as $part) {
            $groups .= self::groups($part);
        }
        if ($operation->hidden !== null) {
            $groups .= self::groups($operation->hidden);
        }

        return $operation->kind === RegexOperation::CAPTURE ? '(' . $groups . ')' : $groups;
    }

    /**
     * A character as it is; with flag i, with its case variants as a class.
     */
    private function literal(int $character): string
    {
        $variants = $this->caseless ? self::variantsOf($character) : [];
        if ($variants !== []) {
            return self::classPattern(self::normalize(array_map(static fn(int $member): array => [$member, $member], [$character, ...$variants])));
        }
        if (($character >= 0x30 && $character <= 0x39) || ($character >= 0x41 && $character <= 0x5A) || ($character >= 0x61 && $character <= 0x7A)) {
            return chr($character);
        }

        return self::hex($character);
    }

    /**
     * A class of code points as one PCRE class.
     *
     * @param Ranges $ranges
     */
    private static function classPattern(array $ranges): string
    {
        $members = '';
        foreach ($ranges as [$first, $last]) {
            // the surrogates are no characters of a text in UTF-8, and PCRE refuses them
            foreach ([[$first, min($last, 0xD7FF)], [max($first, 0xE000), $last]] as [$from, $to]) {
                if ($from <= $to) {
                    $members .= $from === $to ? self::hex($from) : self::hex($from) . '-' . self::hex($to);
                }
            }
        }

        // a class without a character never matches
        return $members === '' ? '[^\x{0}-\x{10FFFF}]' : '[' . $members . ']';
    }

    private static function hex(int $codePoint): string
    {
        return '\x{' . strtoupper(dechex($codePoint)) . '}';
    }

    private static function digit(int $codePoint): bool
    {
        return $codePoint >= 0x30 && $codePoint <= 0x39;
    }

    /**
     * @param Ranges $ranges
     *
     * @return Ranges sorted, overlapping and adjacent ranges joined
     */
    private static function normalize(array $ranges): array
    {
        usort($ranges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $result = [];
        foreach ($ranges as [$first, $end]) {
            $previous = array_pop($result);
            if ($previous !== null && $first <= $previous[1] + 1) {
                $result[] = [$previous[0], max($previous[1], $end)];
            } else {
                if ($previous !== null) {
                    $result[] = $previous;
                }
                $result[] = [$first, $end];
            }
        }

        return $result;
    }

    /**
     * @param Ranges $a
     * @param Ranges $b
     *
     * @return Ranges
     */
    private static function union(array $a, array $b): array
    {
        return self::normalize([...$a, ...$b]);
    }

    /**
     * @param Ranges $ranges normalized
     *
     * @return Ranges the code points up to U+10FFFF not in them
     */
    private static function complement(array $ranges): array
    {
        $result = [];
        $next = 0;
        foreach ($ranges as [$first, $last]) {
            if ($first > $next) {
                $result[] = [$next, $first - 1];
            }
            $next = $last + 1;
        }
        if ($next <= 0x10FFFF) {
            $result[] = [$next, 0x10FFFF];
        }

        return $result;
    }

    /**
     * @param Ranges $a normalized
     * @param Ranges $b normalized
     *
     * @return Ranges
     */
    private static function intersect(array $a, array $b): array
    {
        $result = [];
        $i = 0;
        $j = 0;
        while ($i < count($a) && $j < count($b)) {
            $first = max($a[$i][0], $b[$j][0]);
            $last = min($a[$i][1], $b[$j][1]);
            if ($first <= $last) {
                $result[] = [$first, $last];
            }
            if ($a[$i][1] < $b[$j][1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $result;
    }

    /**
     * @param Ranges $ranges
     */
    private static function contains(array $ranges, int $codePoint): bool
    {
        foreach ($ranges as [$first, $last]) {
            if ($codePoint >= $first && $codePoint <= $last) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Ranges $ranges
     *
     * @return int the number of code points in them
     */
    private static function size(array $ranges): int
    {
        return array_sum(array_map(static fn(array $range): int => $range[1] - $range[0] + 1, $ranges));
    }
    /**
     * A class of Saxon's tables, or null if the table has no such name.
     *
     * @param 'categories'|'escapes'|'blocks' $table
     *
     * @return Ranges|null
     */
    private static function named(string $table, string $name): ?array
    {
        $key = $table . ':' . $name;
        if (isset(self::$sets[$key])) {
            return self::$sets[$key];
        }
        $ranges = self::tables()[$table][$name] ?? null;
        if ($ranges === null) {
            return null;
        }
        $set = [];
        foreach ($ranges === '' ? [] : explode(' ', $ranges) as $range) {
            [$first, $last] = explode('-', $range) + [1 => $range];
            $set[] = [(int) hexdec($first), (int) hexdec($last)];
        }

        return self::$sets[$key] = $set;
    }

    /**
     * @return list<int> the case variants of a character in Saxon's table
     */
    private static function variantsOf(int $character): array
    {
        return self::variantTable()[$character] ?? [];
    }

    /**
     * @return array<int, list<int>>
     */
    private static function variantTable(): array
    {
        if (self::$variants === null) {
            self::$variants = [];
            foreach (self::tables()['variants'] as $character => $variants) {
                self::$variants[(int) hexdec((string) $character)] = array_map(static fn(string $variant): int => (int) hexdec($variant), explode(',', $variants));
            }
        }

        return self::$variants;
    }

    /**
     * @return array{saxon: string, categories: array<string, string>, escapes: array<string, string>, blocks: array<string, string>, variants: array<int|string, string>}
     */
    private static function tables(): array
    {
        if (self::$tables === null) {
            /** @var array{saxon: string, categories: array<string, string>, escapes: array<string, string>, blocks: array<string, string>, variants: array<int|string, string>} $tables */
            $tables = require dirname(__DIR__, 3) . '/resources/compiled/categories.php';
            self::$tables = $tables;
        }

        return self::$tables;
    }

    private function invalid(string $reason): DynamicError
    {
        return new DynamicError('FORX0002', "Invalid regular expression \"$this->source\": $reason.");
    }

    /**
     * Flag x: whitespace removed outside brackets, as Saxon does it (a bracket counts until its closing one).
     *
     * @param list<int> $pattern
     *
     * @return list<int>
     */
    private static function withoutWhitespace(array $pattern): array
    {
        $result = [];
        $depth = 0;
        $escaped = false;
        foreach ($pattern as $character) {
            if ($character === 0x5C && ! $escaped) {
                $escaped = true;
            } elseif ($character === 0x5B && ! $escaped) {
                $depth++;
                $escaped = false;
            } elseif ($character === 0x5D && ! $escaped) {
                $depth--;
                $escaped = false;
            } elseif ($depth === 0 && in_array($character, [0x9, 0xA, 0xD, 0x20], true)) {
                continue;
            } else {
                $escaped = false;
            }
            $result[] = $character;
        }

        return $result;
    }

    /**
     * XPath replacement string -> PCRE, as Saxon reads it: \\ and \$ are characters; $ and a digit refer to a group -
     * with more than nine groups further digits too, while the number stays within them -, to none it is empty.
     */
    private static function replacement(string $replacement, int $groups): string
    {
        $result = '';
        $length = strlen($replacement);
        for ($i = 0; $i < $length; $i++) {
            $char = $replacement[$i];
            if ($char === '\\') {
                $next = $replacement[$i + 1] ?? '';
                if ($next !== '\\' && $next !== '$') {
                    throw new DynamicError('FORX0004', "Invalid replacement string \"$replacement\".");
                }
                $result .= '\\' . $next;
                $i++;
            } elseif ($char === '$') {
                $next = $replacement[$i + 1] ?? '';
                if (! ctype_digit($next)) {
                    throw new DynamicError('FORX0004', "Invalid replacement string \"$replacement\".");
                }
                $i++;
                $group = (int) $next;
                if ($groups > 9) {
                    while ($i + 1 < $length && ctype_digit($replacement[$i + 1]) && $group * 10 + (int) $replacement[$i + 1] <= $groups) {
                        $group = $group * 10 + (int) $replacement[++$i];
                    }
                }
                $result .= $group > $groups ? '' : '${' . $group . '}';
            } else {
                $result .= $char;
            }
        }

        return $result;
    }
}
