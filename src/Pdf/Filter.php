<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

use Closure;
use Dealerweb\EInvoice\Exception\InvalidPdf;

/**
 * Decodes the data of a stream as far as reading the structure of a PDF, its attachments and its text needs it:
 * FlateDecode and LZWDecode, with or without the PNG predictors of cross-reference streams, ASCII85Decode,
 * ASCIIHexDecode and RunLengthDecode, one filter or a chain. The filters of images are none of them.
 *
 * The data decoded is limited: a few kilobytes of compressed data can hold gigabytes (a "zip bomb"), and a limit
 * refuses them before the memory runs out.
 *
 * @internal
 */
final class Filter
{
    /** How much a stream may decode to where the caller sets no other limit (16 MiB). */
    public const LIMIT = 16777216;

    /** Compressed data is inflated in pieces of this size - one piece holds at most about 1,000 times as much. */
    private const CHUNK = 4096;

    /** More filters one after the other than these are no stream of a document: each one may expand the data again. */
    private const MAX_FILTERS = 8;

    /** What the filters of a stream may have cost before the next one: bytes, some of them counted several times. */
    private const MAX_WORK = 134217728;

    /**
     * @param int $limit the most bytes the data may decode to
     * @param (Closure(mixed): mixed)|null $resolve the object a reference refers to - a filter and its parameters may
     *                                              be indirect objects of the document
     * @param int $work is raised by the bytes each filter takes and gives - for a caller that counts what it costs
     * @throws InvalidPdf an unsupported filter, damaged data or more data than the limit
     */
    public static function decode(Stream $stream, int $limit = self::LIMIT, ?Closure $resolve = null, int &$work = 0): string
    {
        $resolve ??= static fn(mixed $value): mixed => $value;
        $filters = $resolve($stream->dictionary->get('Filter'));
        $parameters = $resolve($stream->dictionary->get('DecodeParms'));
        $filters = $filters === null ? [] : (is_array($filters) ? $filters : [$filters]);
        $parameters = is_array($parameters) ? $parameters : [$parameters];
        if (count($filters) > self::MAX_FILTERS) {
            throw new InvalidPdf('The PDF uses more filters for a stream than can be read.');
        }

        $data = $stream->data;
        $before = $work;
        foreach ($filters as $index => $filter) {
            if ($index > 0 && $work - $before > self::MAX_WORK) {
                throw new InvalidPdf('A stream of the PDF holds more data than can be read.');
            }
            $filter = $resolve($filter);
            $name = $filter instanceof Name ? $filter->value : '';
            $settings = $resolve($parameters[$index] ?? null);
            // Those that work byte by byte take several times as long, a predictor still longer.
            $effort = match (true) {
                $settings instanceof Dictionary && ($resolve($settings->get('Predictor')) ?? 1) !== 1 => 16,
                in_array($name, ['FlateDecode', 'Fl', 'ASCIIHexDecode', 'AHx'], true) => 1,
                default => 4,
            };
            $work += $effort * strlen($data);
            $data = match ($name) {
                'FlateDecode', 'Fl' => self::unpredict(self::inflate($data, $limit), $settings, $resolve),
                'LZWDecode', 'LZW' => self::unpredict(self::expand($data, $limit, $settings instanceof Dictionary && $resolve($settings->get('EarlyChange')) === 0 ? 0 : 1), $settings, $resolve),
                'ASCII85Decode', 'A85' => self::ascii85($data, $limit),
                'ASCIIHexDecode', 'AHx' => self::hexadecimal($data),
                'RunLengthDecode', 'RL' => self::runLengths($data, $limit),
                default => throw new InvalidPdf("The PDF uses the filter $name, which cannot be read."),
            };
            $work += $effort * strlen($data);
        }

        return $data;
    }

    /**
     * Inflates zlib data (FlateDecode), also where writers used raw deflate data or gzip. Data cut off before its end
     * gives what it holds, as readers take it.
     */
    private static function inflate(string $data, int $limit): string
    {
        $encoding = match (true) {
            str_starts_with($data, "\x1F\x8B") => ZLIB_ENCODING_GZIP,
            strlen($data) >= 2 && (ord($data[0]) & 0x0F) === 8 && (ord($data[0]) * 256 + ord($data[1])) % 31 === 0 => ZLIB_ENCODING_DEFLATE,
            default => ZLIB_ENCODING_RAW,
        };
        $context = inflate_init($encoding);
        if ($context === false) {
            throw new InvalidPdf('A compressed stream of the PDF cannot be read.');
        }

        $output = '';
        $length = strlen($data);
        for ($offset = 0; $offset < $length; $offset += self::CHUNK) {
            $last = $offset + self::CHUNK >= $length;
            $part = @inflate_add($context, substr($data, $offset, self::CHUNK), $last ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
            if ($part === false) {
                throw new InvalidPdf('A compressed stream of the PDF is damaged.');
            }
            $output .= $part;
            if (strlen($output) > $limit) {
                throw new InvalidPdf('A compressed stream of the PDF holds more data than can be read.');
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                break;
            }
        }
        if ($output === '' && $length > 0 && inflate_get_status($context) !== ZLIB_STREAM_END) {
            throw new InvalidPdf('A compressed stream of the PDF is damaged.');
        }

        return $output;
    }

    /**
     * Expands LZW data (LZWDecode), the compression of PDFs before FlateDecode: codes of 9 to 12 bits for the byte
     * sequences met so far.
     *
     * @param int $early 1 where the codes get longer one code early (EarlyChange, the default of the format), 0 where not
     */
    private static function expand(string $data, int $limit, int $early): string
    {
        $output = '';
        $sequences = [];
        $next = 258;
        $width = 9;
        $previous = null;
        $buffer = 0;
        $bits = 0;
        $length = strlen($data);
        for ($i = 0; $i < $length; $i++) {
            $buffer = (($buffer << 8) | ord($data[$i])) & 0xFFFFFF;
            $bits += 8;
            if ($bits < $width) {
                continue;
            }
            $bits -= $width;
            $code = ($buffer >> $bits) & ((1 << $width) - 1);
            if ($code === 256) {
                [$sequences, $next, $width, $previous] = [[], 258, 9, null];

                continue;
            }
            if ($code === 257) {
                break;
            }
            $sequence = match (true) {
                $code < 256 => chr($code),
                isset($sequences[$code]) => $sequences[$code],
                // The sequence being added: the one before with its own first byte.
                $previous !== null && $code === $next => $previous . $previous[0],
                default => throw new InvalidPdf('A compressed stream of the PDF is damaged.'),
            };
            $output .= $sequence;
            if (strlen($output) > $limit) {
                throw new InvalidPdf('A compressed stream of the PDF holds more data than can be read.');
            }
            if ($previous !== null && $next < 4096) {
                $sequences[$next++] = $previous . $sequence[0];
            }
            $width = match (true) {
                $next + $early >= 2048 => 12,
                $next + $early >= 1024 => 11,
                $next + $early >= 512 => 10,
                default => 9,
            };
            $previous = $sequence;
        }

        return $output;
    }

    /**
     * Five characters of "!" to "u" for four bytes (ASCII85Decode), "z" for four zero bytes, up to "~>".
     */
    private static function ascii85(string $data, int $limit): string
    {
        $data = preg_replace('/[\0\t\n\f\r ]+/', '', $data) ?? '';
        $data = explode('~', str_starts_with($data, '<~') ? substr($data, 2) : $data, 2)[0];
        if (preg_match('/[^!-uz]/', $data) === 1) {
            throw new InvalidPdf('An encoded stream of the PDF is damaged.');
        }
        if (intdiv(strlen($data) + 4 * substr_count($data, 'z'), 5) * 4 > $limit) {
            throw new InvalidPdf('An encoded stream of the PDF holds more data than can be read.');
        }
        $data = str_replace('z', '!!!!!', $data);
        // The last group may be shorter: n characters for n - 1 bytes.
        $missing = (5 - strlen($data) % 5) % 5;
        $data .= str_repeat('u', $missing);
        $output = '';
        for ($start = 0, $length = strlen($data); $start < $length; $start += 5) {
            $value = 0;
            for ($i = $start; $i < $start + 5; $i++) {
                $value = $value * 85 + ord($data[$i]) - 33;
            }
            $output .= pack('N', $value & 0xFFFFFFFF);
        }

        return $missing === 0 ? $output : substr($output, 0, -$missing);
    }

    /**
     * Two hexadecimal digits for a byte (ASCIIHexDecode), up to ">".
     */
    private static function hexadecimal(string $data): string
    {
        $digits = explode('>', preg_replace('/[\0\t\n\f\r ]+/', '', $data) ?? '', 2)[0];
        if (preg_match('/[^0-9A-Fa-f]/', $digits) === 1) {
            throw new InvalidPdf('An encoded stream of the PDF is damaged.');
        }

        return (string) hex2bin(strlen($digits) % 2 === 1 ? $digits . '0' : $digits);
    }

    /**
     * Runs of bytes (RunLengthDecode): a length up to 127 and one more bytes as they are, or a length from 129 and one
     * byte that stands 257 less the length times, up to the length 128.
     */
    private static function runLengths(string $data, int $limit): string
    {
        $output = '';
        $length = strlen($data);
        $position = 0;
        while ($position < $length) {
            $run = ord($data[$position++]);
            if ($run === 128) {
                break;
            }
            if ($run < 128) {
                $output .= substr($data, $position, $run + 1);
                $position += $run + 1;
            } else {
                $output .= str_repeat($data[$position] ?? '', 257 - $run);
                $position++;
            }
            if (strlen($output) > $limit) {
                throw new InvalidPdf('A compressed stream of the PDF holds more data than can be read.');
            }
        }

        return $output;
    }

    /**
     * Reverses a predictor (DecodeParms /Predictor): none (1), or one of the PNG predictors (10 to 15) per row.
     *
     * @param Closure(mixed): mixed $resolve
     */
    private static function unpredict(string $data, mixed $parameters, Closure $resolve): string
    {
        if (! $parameters instanceof Dictionary) {
            return $data;
        }
        $predictor = $resolve($parameters->get('Predictor'));
        if (! is_int($predictor) || $predictor <= 1) {
            return $data;
        }
        if ($predictor < 10) {
            throw new InvalidPdf('The PDF uses the TIFF predictor, which cannot be read.');
        }

        $colors = $resolve($parameters->get('Colors')) ?? 1;
        $bits = $resolve($parameters->get('BitsPerComponent')) ?? 8;
        $columns = $resolve($parameters->get('Columns')) ?? 1;
        $length = strlen($data);
        // A row is never longer than the data - more columns are a damaged or hostile file.
        if (! is_int($colors) || $colors < 1 || $colors > 32 || ! in_array($bits, [1, 2, 4, 8, 16], true) || ! is_int($columns) || $columns < 1 || $columns > intdiv(8 * $length, $colors * $bits) + 1) {
            throw new InvalidPdf('The predictor of a stream of the PDF is damaged.');
        }
        $pixel = max(1, intdiv($colors * $bits + 7, 8));
        $row = intdiv($colors * $bits * $columns + 7, 8);

        $result = '';
        $previous = str_repeat("\0", $row);
        for ($offset = 0; $offset + 1 <= $length; $offset += $row + 1) {
            $type = ord($data[$offset]);
            $line = str_pad(substr($data, $offset + 1, $row), $row, "\0");
            $current = '';
            for ($i = 0; $i < $row; $i++) {
                $left = $i >= $pixel ? ord($current[$i - $pixel]) : 0;
                $up = ord($previous[$i]);
                $upLeft = $i >= $pixel ? ord($previous[$i - $pixel]) : 0;
                $value = ord($line[$i]);
                $value += match ($type) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => self::paeth($left, $up, $upLeft),
                    default => throw new InvalidPdf('A compressed stream of the PDF is damaged.'),
                };
                $current .= chr($value & 0xFF);
            }
            $result .= $current;
            $previous = $current;
        }

        return $result;
    }

    private static function paeth(int $left, int $up, int $upLeft): int
    {
        $estimate = $left + $up - $upLeft;
        $distanceLeft = abs($estimate - $left);
        $distanceUp = abs($estimate - $up);
        $distanceUpLeft = abs($estimate - $upLeft);
        if ($distanceLeft <= $distanceUp && $distanceLeft <= $distanceUpLeft) {
            return $left;
        }

        return $distanceUp <= $distanceUpLeft ? $up : $upLeft;
    }
}
