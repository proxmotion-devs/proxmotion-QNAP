<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

/**
 * The plain XML the CGI programs of QTS answer: elements with text, CDATA or
 * other elements. An extension's process has no XML extension, and entities or
 * document types are never expanded.
 */
final readonly class Xml
{
    private const int MAX_BYTES = 2_000_000;

    private function __construct(private string $inner) {}

    /** Null when this is no answer of QTS. */
    public static function parse(string $body): ?self
    {
        if (strlen($body) > self::MAX_BYTES || str_contains($body, '<!DOCTYPE') || str_contains($body, '<!ENTITY')) {
            return null;
        }
        // CDATA becomes escaped text first, so that a name with "<" in it is never read as an element.
        $body = (string) preg_replace_callback('/<!\[CDATA\[(.*?)\]\]>/s', static fn (array $m): string => htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1), $body);
        $body = (string) preg_replace('/<!--.*?-->/s', '', $body);

        return (new self($body))->child('QDocRoot');
    }

    public function child(string $name): ?self
    {
        return $this->children($name)[0] ?? null;
    }

    /** @return list<self> */
    public function children(string $name): array
    {
        $open = '<'.$name;
        $close = '</'.$name.'>';
        $found = [];
        $offset = 0;
        while (count($found) < 1000 && ($start = strpos($this->inner, $open, $offset)) !== false) {
            $offset = $start + strlen($open);
            // <volume> must not match <volumeList>.
            if (strspn($this->inner[$offset] ?? '', "> \t\r\n/") !== 1) {
                continue;
            }
            $end = strpos($this->inner, '>', $offset);
            if ($end === false) {
                break;
            }
            if ($this->inner[$end - 1] === '/') {
                $found[] = new self('');
                $offset = $end + 1;

                continue;
            }
            $stop = strpos($this->inner, $close, $end);
            if ($stop === false) {
                break;
            }
            $found[] = new self(substr($this->inner, $end + 1, $stop - $end - 1));
            $offset = $stop + strlen($close);
        }

        return $found;
    }

    public function text(string $name): ?string
    {
        $inner = $this->child($name)?->inner;
        if ($inner === null || str_contains($inner, '<')) {
            return null;
        }
        $text = trim(html_entity_decode($inner, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1));

        return $text === '' ? null : $text;
    }

    /** The number at the start of a value such as "4.5 %". */
    public function number(string $name): int|float|null
    {
        if (preg_match('/\A(-?\d{1,18}(?:\.\d{1,6})?)(?:\s*%)?\z/', $this->text($name) ?? '', $m) !== 1) {
            return null;
        }

        return str_contains($m[1], '.') ? (float) $m[1] : (int) $m[1];
    }
}
