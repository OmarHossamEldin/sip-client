<?php

namespace Reneknox\Sip\Transport;

use RuntimeException;

final class MessageFramer
{
    public const MAX_HEADER_BYTES = 65536;

    public const MAX_BODY_BYTES = 1048576;

    private string $buffer = '';

    /** @return list<string> */
    public function push(string $bytes): array
    {
        $this->buffer .= $bytes;
        $messages = [];

        while (true) {
            $this->buffer = ltrim($this->buffer, "\r\n");
            $headerEnd = strpos($this->buffer, "\r\n\r\n");

            if ($headerEnd === false) {
                if (strlen($this->buffer) > self::MAX_HEADER_BYTES) {
                    throw new RuntimeException('SIP header block is too large');
                }

                return $messages;
            }

            $length = self::contentLength(substr($this->buffer, 0, $headerEnd));
            if ($length > self::MAX_BODY_BYTES) {
                throw new RuntimeException("SIP body of {$length} bytes is too large");
            }

            $total = $headerEnd + 4 + $length;
            if (strlen($this->buffer) < $total) {
                return $messages;
            }

            $messages[] = substr($this->buffer, 0, $total);
            $this->buffer = substr($this->buffer, $total);
        }
    }

    public function pendingBytes(): int
    {
        return strlen($this->buffer);
    }

    private static function contentLength(string $head): int
    {
        return preg_match('/^(?:content-length|l)[ \t]*:[ \t]*(\d+)[ \t]*$/im', $head, $matches) ? (int) $matches[1] : 0;
    }
}
