<?php

// One-connection SMTP server for MailTest: prints its port, records what it receives.

declare(strict_types=1);

$server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === false) {
    exit(1);
}

$name = (string) stream_socket_get_name($server, false);
echo substr($name, (int) strrpos($name, ':') + 1), "\n";
$client = stream_socket_accept($server, 10);

if ($client === false) {
    exit(1);
}

stream_set_timeout($client, 5);
fwrite($client, "220 fake\r\n");
$log = '';
$data = false;

while (($line = fgets($client)) !== false) {
    $line = rtrim($line, "\r\n");
    $log .= $line . "\n";

    // A server that drops the line after it took the message.
    if ($line === 'QUIT' && str_contains($log, 'MAIL FROM:<hangup')) {
        break;
    }

    if ($data) {
        if ($line === '.') {
            $data = false;
            fwrite($client, "250 queued\r\n");
        }

        continue;
    }

    if (str_starts_with($line, 'EHLO')) {
        fwrite($client, "250-fake\r\n250 AUTH PLAIN LOGIN\r\n");
    } elseif (str_starts_with($line, 'AUTH')) {
        fwrite($client, "235 ok\r\n");
    } elseif (str_starts_with($line, 'RCPT TO:<reject')) {
        fwrite($client, "550 no such user\r\n");
    } elseif ($line === 'DATA') {
        $data = true;
        fwrite($client, "354 go\r\n");
    } elseif ($line === 'QUIT') {
        fwrite($client, "221 bye\r\n");
        break;
    } else {
        fwrite($client, "250 ok\r\n");
    }
}

file_put_contents((string) $argv[1], $log);
