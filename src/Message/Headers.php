<?php

namespace Reneknox\Sip\Message;

final class Headers
{
    private const COMPACT_NAMES = [
        'i' => 'call-id',
        'm' => 'contact',
        'e' => 'content-encoding',
        'l' => 'content-length',
        'c' => 'content-type',
        'f' => 'from',
        's' => 'subject',
        'k' => 'supported',
        't' => 'to',
        'v' => 'via',
        'o' => 'event',
        'r' => 'refer-to',
        'u' => 'allow-events',
        'b' => 'referred-by',
    ];

    private const DISPLAY_NAMES = [
        'call-id' => 'Call-ID',
        'cseq' => 'CSeq',
        'www-authenticate' => 'WWW-Authenticate',
        'sip-etag' => 'SIP-ETag',
        'sip-if-match' => 'SIP-If-Match',
        'rseq' => 'RSeq',
        'rack' => 'RAck',
        'mime-version' => 'MIME-Version',
    ];

    private const COMMA_SEPARATED = [
        'via', 'route', 'record-route', 'contact', 'allow', 'supported', 'require', 'proxy-require',
        'unsupported', 'accept', 'accept-encoding', 'accept-language', 'allow-events', 'path',
    ];

    /** @param list<array{string, string}> $lines */
    private function __construct(private readonly array $lines = []) {}

    /** @param array<string, string|list<string>> $headers */
    public static function from(array $headers): self
    {
        $result = new self;
        foreach ($headers as $name => $values) {
            $result = $result->with($name, $values);
        }

        return $result;
    }

    /** @param list<array{string, string}> $lines */
    public static function fromLines(array $lines): self
    {
        return new self($lines);
    }

    public static function key(string $name): string
    {
        $name = strtolower(trim($name));

        return self::COMPACT_NAMES[$name] ?? $name;
    }

    public static function displayName(string $name): string
    {
        $key = self::key($name);

        return self::DISPLAY_NAMES[$key] ?? implode('-', array_map('ucfirst', explode('-', $key)));
    }

    public function has(string $name): bool
    {
        return $this->all($name) !== [];
    }

    public function get(string $name): ?string
    {
        return $this->all($name)[0] ?? null;
    }

    /** @return list<string> */
    public function all(string $name): array
    {
        $key = self::key($name);
        $values = [];
        foreach ($this->lines as [$lineName, $value]) {
            if (self::key($lineName) !== $key) {
                continue;
            }

            if (in_array($key, self::COMMA_SEPARATED, true)) {
                array_push($values, ...self::splitOnTopLevelCommas($value));
            } else {
                $values[] = $value;
            }
        }

        return $values;
    }

    /** @param string|list<string> $values */
    public function with(string $name, string|array $values): self
    {
        $key = self::key($name);
        $replacement = array_map(fn (string $value) => [self::displayName($name), $value], (array) $values);

        $lines = [];
        $inserted = false;
        foreach ($this->lines as $line) {
            if (self::key($line[0]) !== $key) {
                $lines[] = $line;
            } elseif (! $inserted) {
                array_push($lines, ...$replacement);
                $inserted = true;
            }
        }

        if (! $inserted) {
            array_push($lines, ...$replacement);
        }

        return new self($lines);
    }

    public function withAdded(string $name, string $value): self
    {
        return new self([...$this->lines, [self::displayName($name), $value]]);
    }

    public function withPrepended(string $name, string $value): self
    {
        return new self([[self::displayName($name), $value], ...$this->lines]);
    }

    public function without(string $name): self
    {
        $key = self::key($name);

        return new self(array_values(array_filter($this->lines, fn (array $line) => self::key($line[0]) !== $key)));
    }

    /** @return list<array{string, string}> */
    public function lines(): array
    {
        return $this->lines;
    }

    public function render(): string
    {
        $rendered = '';
        foreach ($this->lines as [$name, $value]) {
            $rendered .= "{$name}: {$value}\r\n";
        }

        return $rendered;
    }

    /** @return list<string> */
    public static function splitOnTopLevelCommas(string $value): array
    {
        $parts = [];
        $part = '';
        $inQuotes = false;
        $inAngleBrackets = false;
        $length = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($char === '\\' && $inQuotes && $i + 1 < $length) {
                $part .= $char.$value[++$i];

                continue;
            }

            if ($char === '"' && ! $inAngleBrackets) {
                $inQuotes = ! $inQuotes;
            } elseif (! $inQuotes && $char === '<') {
                $inAngleBrackets = true;
            } elseif (! $inQuotes && $char === '>') {
                $inAngleBrackets = false;
            } elseif ($char === ',' && ! $inQuotes && ! $inAngleBrackets) {
                $parts[] = $part;
                $part = '';

                continue;
            }

            $part .= $char;
        }
        $parts[] = $part;

        return array_values(array_filter(array_map('trim', $parts), fn (string $part) => $part !== ''));
    }
}
