<?php

function sendOtpEmail(string $toEmail, string $otpCode): bool {
    $socket = null;
    $stage = 'input';
    $reply = null;
    try {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $toEmail)
            || !preg_match('/^[0-9]{6}$/D', $otpCode)) {
            throw new RuntimeException();
        }

        $stage = 'configuration';
        $path = APPROOT . '/../config/mail.php';
        if (!is_readable($path)) throw new RuntimeException();
        $config = require $path;
        $host = $config['smtp_host'] ?? '';
        $port = $config['smtp_port'] ?? 0;
        $sender = trim($config['username'] ?? '');
        $password = $config['password'] ?? '';
        $name = trim($config['from_name'] ?? 'BudgetPilot');
        // Only permit implicit TLS before transmitting AUTH LOGIN credentials.
        if (!preg_match('~^ssl://[a-z0-9.-]+$~iD', $host) || !is_int($port) || $port < 1 || $port > 65535
            || !filter_var($sender, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $sender)
            || !preg_match('/^\S{16}$/D', $password)) {
            throw new RuntimeException();
        }

        $stage = 'connect';
        $socket = @fsockopen($host, $port, $errno, $errstr, 10);
        if (!$socket || !stream_set_timeout($socket, 10)) throw new RuntimeException();

        // Read the complete reply, including every continuation line of EHLO.
        $exchange = static function (string $step, ?string $command, array $expected)
            use ($socket, &$stage, &$reply): void {
            $stage = $step;
            $reply = null;
            if ($command !== null) {
                $wire = $command . "\r\n";
                for ($offset = 0; $offset < strlen($wire); $offset += $written) {
                    $written = @fwrite($socket, substr($wire, $offset));
                    if (!$written) throw new RuntimeException();
                }
            }

            for ($i = 0; $i < 100; $i++) {
                $line = @fgets($socket, 1025);
                if ($line === false || substr($line, -1) !== "\n"
                    || !preg_match('/^([0-9]{3})[ -]/', $line, $match)) {
                    throw new RuntimeException();
                }
                $reply = (int)$match[1];
                if (!in_array($reply, $expected, true)) throw new RuntimeException();
                if ($line[3] === ' ') return;
            }
            throw new RuntimeException();
        };

        $exchange('greeting', null, [220]);
        $exchange('hello', 'EHLO localhost', [250]);
        $exchange('auth_login', 'AUTH LOGIN', [334]);
        $exchange('auth_username', base64_encode($sender), [334]);
        $exchange('auth_password', base64_encode($password), [235]);
        $exchange('sender', "MAIL FROM:<{$sender}>", [250]);
        $exchange('recipient', "RCPT TO:<{$toEmail}>", [250, 251, 252]);
        $exchange('data', 'DATA', [354]);

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: =?UTF-8?B?' . base64_encode($name) . "?= <{$sender}>",
            "To: <{$toEmail}>",
            'Subject: Your BudgetPilot verification code',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 7bit',
        ];
        $body = "Your BudgetPilot verification code is {$otpCode}.\r\n\r\n"
            . "It expires in 5 minutes. Do not share this code.\r\n"
            . "If you did not request this code, ignore this email.";
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $exchange('acceptance', preg_replace('/^\./m', '..', $message) . "\r\n.", [250]);

        // The server accepted DATA. A disconnect during QUIT must not invalidate this code.
        @fwrite($socket, "QUIT\r\n");
        return true;
    } catch (Throwable $e) {
        $status = $reply === null ? '' : " SMTP {$reply}";
        error_log("BudgetPilot OTP mail failure [{$stage}]{$status}");
        return false;
    } finally {
        if (is_resource($socket)) fclose($socket);
    }
}
