<?php

namespace Reneknox\Sip\Account;

use Closure;
use InvalidArgumentException;
use RuntimeException;

final class AccountList
{
    /** @return list<Account> */
    public static function fromCsv(string $path, ?string $host = null, ?string $password = null, string $separator = ','): array
    {
        $file = is_file($path) && is_readable($path) ? fopen($path, 'r') : false;
        if ($file === false) {
            throw new RuntimeException("Cannot read accounts from {$path}");
        }

        try {
            $columns = null;
            $accounts = [];
            while (($row = fgetcsv($file, separator: $separator, escape: '')) !== false) {
                if ($row === [null] || str_starts_with(trim((string) $row[0]), '#')) {
                    continue;
                }

                $cells = array_map(fn (?string $cell) => trim((string) $cell), $row);
                if ($columns === null) {
                    $columns = array_map(fn (string $name) => str_replace([' ', '-'], '_', strtolower($name)), $cells);
                    if (! in_array('username', $columns, true)) {
                        throw new InvalidArgumentException("{$path} needs a header row with a username column");
                    }

                    continue;
                }

                $accounts[] = self::account(array_combine($columns, array_pad(array_slice($cells, 0, count($columns)), count($columns), '')), $host, $password, $path);
            }

            return $accounts;
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  string|Closure(string): string  $password
     * @return list<Account>
     */
    public static function range(string $host, int $from, int $to, string|Closure $password, int $port = 5060, ?string $domain = null): array
    {
        if ($to < $from) {
            throw new InvalidArgumentException('The range ends before it starts');
        }

        $accounts = [];
        foreach (range($from, $to) as $number) {
            $username = (string) $number;
            $accounts[] = new Account($host, $username, is_string($password) ? $password : $password($username), $port, $domain);
        }

        return $accounts;
    }

    /** @param array<string, string> $fields */
    private static function account(array $fields, ?string $host, ?string $password, string $path): Account
    {
        $value = fn (string $name): ?string => ($fields[$name] ?? '') === '' ? null : $fields[$name];

        return new Account(
            host: $value('host') ?? $host ?? throw new InvalidArgumentException("{$path} has an account without a host; add a host column or pass host:"),
            username: $value('username') ?? throw new InvalidArgumentException("{$path} has an account without a username"),
            password: $value('password') ?? $password ?? '',
            port: (int) ($value('port') ?? 5060),
            domain: $value('domain'),
            displayName: $value('display_name'),
            authUsername: $value('auth_username'),
        );
    }
}
