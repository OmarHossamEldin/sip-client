<?php

namespace Reneknox\Sip\Message;

final class Parameters
{
    /** @return array<string, string|null> */
    public static function parse(string $parameters): array
    {
        $parsed = [];
        foreach (explode(';', $parameters) as $parameter) {
            $parameter = trim($parameter);
            if ($parameter === '') {
                continue;
            }

            $pair = explode('=', $parameter, 2);
            $value = $pair[1] ?? null;
            $parsed[strtolower(trim($pair[0]))] = $value === null ? null : trim($value);
        }

        return $parsed;
    }

    /** @param array<string, string|null> $parameters */
    public static function render(array $parameters): string
    {
        $rendered = '';
        foreach ($parameters as $name => $value) {
            $rendered .= $value === null ? ";{$name}" : ";{$name}={$value}";
        }

        return $rendered;
    }
}
