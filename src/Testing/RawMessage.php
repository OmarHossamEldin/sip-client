<?php

namespace Reneknox\Sip\Testing;

final class RawMessage
{
    /** @param array<string, string> $values */
    public static function fill(string $template, array $values, bool $tidy = true): string
    {
        if ($tidy) {
            $template = (string) preg_replace("/\r\n|\r|\n/", "\r\n", ltrim($template));
            if (! str_contains($template, "\r\n\r\n")) {
                $template = rtrim($template, "\r\n")."\r\n\r\n";
            }
        }

        $placeholders = [];
        foreach ($values as $name => $value) {
            $placeholders["[{$name}]"] = $value;
        }

        $message = strtr($template, $placeholders);
        $headerEnd = strpos($message, "\r\n\r\n");
        $bodyLength = $headerEnd === false ? 0 : strlen($message) - $headerEnd - 4;

        return str_replace('[len]', (string) $bodyLength, $message);
    }

    public static function callId(string $message): ?string
    {
        return preg_match('/^(?:call-id|i)[ \t]*:[ \t]*(\S+)/im', $message, $matches) === 1 ? $matches[1] : null;
    }
}
