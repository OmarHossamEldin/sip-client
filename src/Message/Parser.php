<?php

namespace Reneknox\Sip\Message;

use InvalidArgumentException;

final class Parser
{
    public static function parse(string $raw): Request|Response|null
    {
        $raw = ltrim($raw, "\r\n");
        $separator = preg_match('/\r?\n\r?\n/', $raw, $matches, PREG_OFFSET_CAPTURE) ? $matches[0] : null;
        $head = $separator === null ? $raw : substr($raw, 0, $separator[1]);
        $body = $separator === null ? '' : substr($raw, $separator[1] + strlen($separator[0]));

        $lines = preg_split('/\r?\n/', $head) ?: [];
        $startLine = (string) array_shift($lines);
        $headers = Headers::fromLines(self::headerLines($lines));

        $contentLength = $headers->get('Content-Length');
        if ($contentLength !== null && ctype_digit(trim($contentLength))) {
            $body = substr($body, 0, (int) trim($contentLength));
        }

        try {
            if (preg_match('/^SIP\/2\.0\s+(\d{3})\s*(.*)$/i', $startLine, $status)) {
                return new Response((int) $status[1], trim($status[2]), $headers, $body);
            }

            if (preg_match('/^([A-Za-z]+)\s+(\S+)\s+SIP\/2\.0$/i', $startLine, $request)) {
                return new Request(strtoupper($request[1]), Uri::parse($request[2]), $headers, $body);
            }
        } catch (InvalidArgumentException) {
            return null;
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{string, string}>
     */
    private static function headerLines(array $lines): array
    {
        $headers = [];
        foreach ($lines as $line) {
            if ($headers !== [] && ($line !== '' && ($line[0] === ' ' || $line[0] === "\t"))) {
                $last = array_key_last($headers);
                $headers[$last][1] .= ' '.trim($line);

                continue;
            }

            if (! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $headers[] = [trim($name), trim($value)];
        }

        return $headers;
    }
}
