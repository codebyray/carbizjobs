<?php

namespace Tests\Operations;

use RuntimeException;

// A loopback-only sink. No relay, persistence, authentication or real recipients.
final class LocalSmtp
{
    private $server;

    public function __construct()
    {
        $this->server = stream_socket_server('tcp://127.0.0.1:0');
    }

    public function port(): int
    {
        return (int) explode(':', stream_socket_get_name($this->server, false))[1];
    }

    public function receive(): string
    {
        $socket = @stream_socket_accept($this->server, 25);
        if (! $socket) {
            throw new RuntimeException('No SMTP connection from the worker within 25 seconds.');
        }

        stream_set_timeout($socket, 5);
        fwrite($socket, "220 localhost verification\r\n");
        $message = '';
        $data = false;
        $recipient = false;
        while (($line = fgets($socket)) !== false) {
            if ($data) {
                if ($line !== ".\r\n") {
                    $message .= $line;

                    continue;
                }
                fwrite($socket, "250 accepted\r\n");
                fclose($socket);

                return quoted_printable_decode($message);
            }

            if (str_starts_with($line, 'RCPT TO:')) {
                $recipient = str_contains($line, '<candidate@example.invalid>');
            }
            if (trim($line) === 'DATA') {
                if (! $recipient) {
                    throw new RuntimeException('Unexpected verification recipient.');
                }
                $data = true;
                fwrite($socket, "354 send message\r\n");
            } else {
                fwrite($socket, "250 OK\r\n");
            }
        }

        throw new RuntimeException('Incomplete SMTP exchange.');
    }
}
