<?php

namespace Kindaw\Modboard\Support;

/**
 * A small TOML reader for mod metadata (META-INF/mods.toml, neoforge.mods.toml).
 *
 * Supports: comments, [tables], [[arrays of tables]], bare/quoted/dotted keys, basic and literal
 * strings (single and multi-line), integers, floats, booleans, arrays and inline tables.
 * Dates and times are returned as strings. Anything else throws TomlException.
 * Mod jars are untrusted: this never evaluates anything, it only builds arrays.
 */
class Toml
{
    private string $s;

    private int $i = 0;

    private int $n;

    private const MAX_DEPTH = 32;

    private function __construct(string $text)
    {
        $this->s = $text;
        $this->n = strlen($text);
    }

    /** @return array<string, mixed> */
    public static function parse(string $text): array
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }

        return (new self($text))->document();
    }

    /** @return array<string, mixed> */
    private function document(): array
    {
        $root = [];
        $current = &$root;
        while (true) {
            $this->skipBlank();
            if ($this->i >= $this->n) {
                break;
            }
            if ($this->s[$this->i] === '[') {
                $isArray = $this->peek(1) === '[';
                $this->i += $isArray ? 2 : 1;
                $path = $this->keyPath();
                $this->skipSpace();
                $close = $isArray ? ']]' : ']';
                if (substr($this->s, $this->i, strlen($close)) !== $close) {
                    $this->fail('expected '.$close);
                }
                $this->i += strlen($close);
                $this->endOfLine();
                unset($current);
                $current = &$this->tableRef($root, $path, $isArray);
                continue;
            }
            $path = $this->keyPath();
            $this->skipSpace();
            $this->expect('=');
            $this->skipSpace();
            $value = $this->value(0);
            $this->assign($current, $path, $value);
            $this->endOfLine();
        }
        unset($current);

        return $root;
    }

    /**
     * Walk to (and create) the table for a [header] or [[header]].
     *
     * @param  list<string>  $path
     */
    private function &tableRef(array &$root, array $path, bool $isArray): array
    {
        $ref = &$root;
        $last = count($path) - 1;
        foreach ($path as $idx => $part) {
            if ($idx === $last && $isArray) {
                if (! isset($ref[$part])) {
                    $ref[$part] = [];
                } elseif (! is_array($ref[$part]) || ! array_is_list($ref[$part])) {
                    $this->fail('key "'.$part.'" is not an array of tables');
                }
                $ref[$part][] = [];
                $ref = &$ref[$part][count($ref[$part]) - 1];
                break;
            }
            if (! isset($ref[$part])) {
                $ref[$part] = [];
            } elseif (! is_array($ref[$part])) {
                $this->fail('key "'.$part.'" is not a table');
            }
            // Inside an array of tables, a dotted header continues its last element.
            if ($ref[$part] !== [] && array_is_list($ref[$part])) {
                if (! is_array($ref[$part][count($ref[$part]) - 1])) {
                    $this->fail('key "'.$part.'" is not a table');
                }
                $ref = &$ref[$part][count($ref[$part]) - 1];
            } else {
                $ref = &$ref[$part];
            }
        }

        return $ref;
    }

    /** @param list<string> $path */
    private function assign(array &$table, array $path, mixed $value): void
    {
        $ref = &$table;
        $last = array_pop($path);
        foreach ($path as $part) {
            if (! isset($ref[$part])) {
                $ref[$part] = [];
            } elseif (! is_array($ref[$part])) {
                $this->fail('key "'.$part.'" is not a table');
            }
            $ref = &$ref[$part];
        }
        if (array_key_exists($last, $ref)) {
            $this->fail('duplicate key "'.$last.'"');
        }
        $ref[$last] = $value;
    }

    /** @return list<string> */
    private function keyPath(int $depth = 0): array
    {
        $parts = [];
        while (true) {
            $this->skipSpace();
            $c = $this->s[$this->i] ?? '';
            if ($c === '"') {
                $parts[] = $this->basicString();
            } elseif ($c === "'") {
                $parts[] = $this->literalString();
            } else {
                $start = $this->i;
                while ($this->i < $this->n && preg_match('/[A-Za-z0-9_-]/', $this->s[$this->i])) {
                    $this->i++;
                }
                if ($this->i === $start) {
                    $this->fail('expected a key');
                }
                $parts[] = substr($this->s, $start, $this->i - $start);
            }
            $this->skipSpace();
            if (($this->s[$this->i] ?? '') === '.') {
                if (++$depth > self::MAX_DEPTH) { // a dotted key nests like an inline table, and sits inside the one that holds it
                    $this->fail('nested too deeply');
                }
                $this->i++;

                continue;
            }

            return $parts;
        }
    }

    private function value(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            $this->fail('nested too deeply');
        }
        $c = $this->s[$this->i] ?? '';
        if ($c === '"') {
            return substr($this->s, $this->i, 3) === '"""' ? $this->multiBasic() : $this->basicString();
        }
        if ($c === "'") {
            return substr($this->s, $this->i, 3) === "'''" ? $this->multiLiteral() : $this->literalString();
        }
        if ($c === '[') {
            return $this->arrayValue($depth);
        }
        if ($c === '{') {
            return $this->inlineTable($depth);
        }

        return $this->scalar();
    }

    private function basicString(): string
    {
        $this->i++; // opening "
        $out = '';
        while (true) {
            if ($this->i >= $this->n) {
                $this->fail('unterminated string');
            }
            $c = $this->s[$this->i];
            if ($c === '"') {
                $this->i++;

                return $out;
            }
            if ($c === "\n") {
                $this->fail('newline in string');
            }
            if ($c === '\\') {
                $out .= $this->escape();

                continue;
            }
            $out .= $c;
            $this->i++;
        }
    }

    private function multiBasic(): string
    {
        $this->i += 3;
        if (($this->s[$this->i] ?? '') === "\r") {
            $this->i++;
        }
        if (($this->s[$this->i] ?? '') === "\n") {
            $this->i++;
        }
        $out = '';
        while (true) {
            if ($this->i >= $this->n) {
                $this->fail('unterminated string');
            }
            if (substr($this->s, $this->i, 3) === '"""') {
                // Up to two quotes may sit right before the closing delimiter.
                $extra = 0;
                while ($extra < 2 && ($this->s[$this->i + 3 + $extra] ?? '') === '"') {
                    $extra++;
                }
                $out .= str_repeat('"', $extra);
                $this->i += 3 + $extra;

                return $out;
            }
            $c = $this->s[$this->i];
            if ($c === '\\') {
                $next = $this->s[$this->i + 1] ?? '';
                if ($next === "\n" || $next === "\r" || $next === ' ' || $next === "\t") {
                    // Line-ending backslash: trim the newline and following whitespace.
                    $j = $this->i + 1;
                    while ($j < $this->n && in_array($this->s[$j], [' ', "\t"], true)) {
                        $j++;
                    }
                    if ($j < $this->n && ($this->s[$j] === "\n" || $this->s[$j] === "\r")) {
                        while ($j < $this->n && in_array($this->s[$j], [' ', "\t", "\r", "\n"], true)) {
                            $j++;
                        }
                        $this->i = $j;

                        continue;
                    }
                }
                $out .= $this->escape();

                continue;
            }
            $out .= $c;
            $this->i++;
        }
    }

    private function literalString(): string
    {
        $end = strpos($this->s, "'", $this->i + 1);
        $nl = strpos($this->s, "\n", $this->i + 1);
        if ($end === false || ($nl !== false && $nl < $end)) {
            $this->fail('unterminated string');
        }
        $out = substr($this->s, $this->i + 1, $end - $this->i - 1);
        $this->i = $end + 1;

        return $out;
    }

    private function multiLiteral(): string
    {
        $this->i += 3;
        if (($this->s[$this->i] ?? '') === "\r") {
            $this->i++;
        }
        if (($this->s[$this->i] ?? '') === "\n") {
            $this->i++;
        }
        $end = strpos($this->s, "'''", $this->i);
        if ($end === false) {
            $this->fail('unterminated string');
        }
        $extra = 0;
        while ($extra < 2 && ($this->s[$end + 3 + $extra] ?? '') === "'") {
            $extra++;
        }
        $out = substr($this->s, $this->i, $end - $this->i).str_repeat("'", $extra);
        $this->i = $end + 3 + $extra;

        return $out;
    }

    private function escape(): string
    {
        $e = $this->s[$this->i + 1] ?? '';
        $this->i += 2;
        $simple = ['b' => "\x08", 't' => "\t", 'n' => "\n", 'f' => "\f", 'r' => "\r", '"' => '"', '\\' => '\\', 'e' => "\x1B"];
        if (isset($simple[$e])) {
            return $simple[$e];
        }
        if ($e === 'u' || $e === 'U') {
            $len = $e === 'u' ? 4 : 8;
            $hex = substr($this->s, $this->i, $len);
            if (strlen($hex) !== $len || ! ctype_xdigit($hex)) {
                $this->fail('bad unicode escape');
            }
            $this->i += $len;
            $cp = hexdec($hex);
            if (! is_int($cp) || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
                $this->fail('bad unicode escape');
            }

            return mb_chr($cp, 'UTF-8');
        }
        $this->fail('bad escape');
    }

    /** @return list<mixed> */
    private function arrayValue(int $depth): array
    {
        $this->i++; // [
        $out = [];
        while (true) {
            $this->skipBlank();
            if (($this->s[$this->i] ?? '') === ']') {
                $this->i++;

                return $out;
            }
            if ($this->i >= $this->n) {
                $this->fail('unterminated array');
            }
            $out[] = $this->value($depth + 1);
            $this->skipBlank();
            $c = $this->s[$this->i] ?? '';
            if ($c === ',') {
                $this->i++;
            } elseif ($c !== ']') {
                $this->fail('expected , or ]');
            }
        }
    }

    /** @return array<string, mixed> */
    private function inlineTable(int $depth): array
    {
        $this->i++; // {
        $out = [];
        $this->skipSpace();
        if (($this->s[$this->i] ?? '') === '}') {
            $this->i++;

            return $out;
        }
        while (true) {
            $path = $this->keyPath($depth);
            $this->skipSpace();
            $this->expect('=');
            $this->skipSpace();
            $this->assign($out, $path, $this->value($depth + 1));
            $this->skipSpace();
            $c = $this->s[$this->i] ?? '';
            $this->i++;
            if ($c === '}') {
                return $out;
            }
            if ($c !== ',') {
                $this->fail('expected , or }');
            }
            $this->skipSpace();
        }
    }

    private function scalar(): mixed
    {
        $start = $this->i;
        while ($this->i < $this->n && ! in_array($this->s[$this->i], [',', ']', '}', "\n", "\r", '#'], true)) {
            $this->i++;
        }
        $tok = rtrim(substr($this->s, $start, $this->i - $start), " \t");
        // A date-time may contain one space between date and time; keep the rest for endOfLine().
        $this->i = $start + strlen($tok);
        if ($tok === 'true') {
            return true;
        }
        if ($tok === 'false') {
            return false;
        }
        $num = str_replace('_', '', $tok);
        if (preg_match('/^[+-]?(0|[1-9][0-9]*)$/', $num)) {
            return (int) $num;
        }
        if (preg_match('/^0x[0-9A-Fa-f]+$/', $num)) {
            return (int) hexdec(substr($num, 2));
        }
        if (preg_match('/^[+-]?(0|[1-9][0-9]*)(\.[0-9]+)?([eE][+-]?[0-9]+)?$/', $num)) {
            return (float) $num;
        }
        if (preg_match('/^[+-]?(inf|nan)$/', $tok)) {
            return $tok;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}([Tt ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?([Zz]|[+-]\d{2}:\d{2})?)?$|^\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $tok)) {
            return $tok;
        }
        $this->fail('bad value');
    }

    private function skipSpace(): void
    {
        while ($this->i < $this->n && ($this->s[$this->i] === ' ' || $this->s[$this->i] === "\t")) {
            $this->i++;
        }
    }

    /** Skip whitespace, newlines and comments. */
    private function skipBlank(): void
    {
        while ($this->i < $this->n) {
            $c = $this->s[$this->i];
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                $this->i++;
            } elseif ($c === '#') {
                $nl = strpos($this->s, "\n", $this->i);
                $this->i = $nl === false ? $this->n : $nl + 1;
            } else {
                return;
            }
        }
    }

    private function endOfLine(): void
    {
        $this->skipSpace();
        if ($this->i >= $this->n) {
            return;
        }
        $c = $this->s[$this->i];
        if ($c === '#') {
            $nl = strpos($this->s, "\n", $this->i);
            $this->i = $nl === false ? $this->n : $nl + 1;

            return;
        }
        if ($c === "\r") {
            $this->i++;
            $c = $this->s[$this->i] ?? "\n";
        }
        if ($c !== "\n") {
            $this->fail('expected end of line');
        }
        $this->i++;
    }

    private function expect(string $c): void
    {
        if (($this->s[$this->i] ?? '') !== $c) {
            $this->fail('expected '.$c);
        }
        $this->i++;
    }

    private function peek(int $offset): string
    {
        return $this->s[$this->i + $offset] ?? '';
    }

    private function fail(string $why): never
    {
        $line = substr_count(substr($this->s, 0, min($this->i, $this->n)), "\n") + 1;

        throw new TomlException("TOML line $line: $why");
    }
}
