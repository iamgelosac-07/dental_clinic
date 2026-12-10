<?php
/**
 * Lightweight SMTP Mailer Helper (Zero-Dependency for MAMP & Vercel)
 * Location: dental_clinic/backend/config/mailer.php
 */

if (!function_exists('load_env_for_mailer')) {
    function load_env_for_mailer() {
        $envFile = __DIR__ . '/../../.env';
        if (!file_exists($envFile)) {
            return;
        }
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val, " \t\n\r\0\x0B\"'");
                if (!getenv($key)) {
                    putenv("{$key}={$val}");
                    $_ENV[$key] = $val;
                }
            }
        }
    }
}

if (!function_exists('smtp_read_response')) {
    function smtp_read_response($socket) {
        $data = '';
        while ($str = fgets($socket, 515)) {
            $data .= $str;
            if (substr($str, 3, 1) === ' ') {
                break;
            }
        }
        return $data;
    }
}

if (!function_exists('smtp_send_cmd')) {
    function smtp_send_cmd($socket, $cmd, $expectedCodePrefix) {
        fwrite($socket, $cmd . "\r\n");
        $resp = smtp_read_response($socket);
        if (strpos($resp, (string)$expectedCodePrefix) !== 0) {
            throw new Exception("SMTP error after command: " . trim($resp));
        }
        return $resp;
    }
}

if (!function_exists('send_verification_code_email')) {
    function send_verification_code_email($toEmail, $toName, $code, $subjectPrefix = 'D.O.C Clinic Verification Code', $heading = 'D.O.C Clinic Sign-In Verification', $introText = 'use the 6-digit verification code below to finish signing in with your Google account:') {
        load_env_for_mailer();

        $smtpHost     = trim(getenv('SMTP_HOST') ?: 'smtp.gmail.com');
        $smtpPort     = (int)(getenv('SMTP_PORT') ?: 465);
        $smtpUser     = trim(getenv('SMTP_USER') ?: '');
        $smtpPass     = str_replace(' ', '', trim(getenv('SMTP_PASS') ?: ''));
        $fromEmail    = trim(getenv('SMTP_FROM') ?: $smtpUser);
        $fromName     = trim(getenv('SMTP_FROM_NAME') ?: 'D.O.C Clinic');

        if ($smtpUser === '' || $smtpPass === '') {
            return [
                'sent'  => false,
                'error' => 'Email delivery is not configured yet (SMTP_USER and SMTP_PASS are required).'
            ];
        }

        $safeName = trim((string)$toName) !== '' ? trim((string)$toName) : 'User';
        $subject  = "{$subjectPrefix}: {$code}";
        $htmlBody = "
            <div style=\"font-family: 'Plus Jakarta Sans', Arial, sans-serif; max-width: 520px; margin: 0 auto; padding: 24px; background: #f8fafc; border-radius: 14px;\">
                <div style=\"background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 28px;\">
                    <h2 style=\"margin: 0 0 8px; color: #1e1b4b; font-size: 20px;\">" . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . "</h2>
                    <p style=\"margin: 0 0 18px; color: #475569; font-size: 14px; line-height: 1.5;\">
                        Hi " . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . ", " . htmlspecialchars($introText, ENT_QUOTES, 'UTF-8') . "
                    </p>
                    <div style=\"background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 10px; padding: 16px; text-align: center; margin-bottom: 18px;\">
                        <span style=\"font-size: 30px; font-weight: 800; letter-spacing: 8px; color: #6d28d9; font-family: monospace;\">{$code}</span>
                    </div>
                    <p style=\"margin: 0 0 8px; color: #64748b; font-size: 12px;\">
                        This code expires in <strong>10 minutes</strong>. If you did not request this, you can safely ignore this email.
                    </p>
                </div>
            </div>
        ";

        try {
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ]
            ]);

            $remote = ($smtpPort === 465) ? "ssl://{$smtpHost}:{$smtpPort}" : "tcp://{$smtpHost}:{$smtpPort}";
            $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                throw new Exception("Could not connect to SMTP server ({$errstr})");
            }
            stream_set_timeout($socket, 15);

            $greeting = smtp_read_response($socket);
            if (strpos($greeting, '220') !== 0) {
                throw new Exception("Unexpected SMTP greeting: " . trim($greeting));
            }

            $ehloHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
            smtp_send_cmd($socket, "EHLO {$ehloHost}", '250');

            if ($smtpPort === 587) {
                smtp_send_cmd($socket, "STARTTLS", '220');
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new Exception("Failed to enable STARTTLS encryption.");
                }
                smtp_send_cmd($socket, "EHLO {$ehloHost}", '250');
            }

            smtp_send_cmd($socket, "AUTH LOGIN", '334');
            smtp_send_cmd($socket, base64_encode($smtpUser), '334');
            smtp_send_cmd($socket, base64_encode($smtpPass), '235');

            smtp_send_cmd($socket, "MAIL FROM:<{$fromEmail}>", '250');
            smtp_send_cmd($socket, "RCPT TO:<{$toEmail}>", '250');
            smtp_send_cmd($socket, "DATA", '354');

            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $headers  = "From: \"{$fromName}\" <{$fromEmail}>\r\n";
            $headers .= "To: <{$toEmail}>\r\n";
            $headers .= "Subject: {$encodedSubject}\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $headers .= "Content-Transfer-Encoding: base64\r\n";

            $message = $headers . "\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
            smtp_send_cmd($socket, $message, '250');

            @fwrite($socket, "QUIT\r\n");
            @fclose($socket);

            return ['sent' => true];
        } catch (Exception $e) {
            error_log("Verification email send failure: " . $e->getMessage());
            return ['sent' => false, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('send_google_login_code_email')) {
    function send_google_login_code_email($toEmail, $toName, $code) {
        return send_verification_code_email(
            $toEmail,
            $toName,
            $code,
            'D.O.C Clinic Verification Code',
            'D.O.C Clinic Sign-In Verification',
            'use the 6-digit verification code below to finish signing in with your Google account:'
        );
    }
}

if (!function_exists('send_password_reset_code_email')) {
    function send_password_reset_code_email($toEmail, $toName, $code) {
        return send_verification_code_email(
            $toEmail,
            $toName,
            $code,
            'D.O.C Clinic Password Reset Code',
            'Reset Your D.O.C Clinic Password',
            'use the 6-digit verification code below to verify your identity and set a new password:'
        );
    }
}

if (!function_exists('send_registration_code_email')) {
    function send_registration_code_email($toEmail, $toName, $code) {
        return send_verification_code_email(
            $toEmail,
            $toName,
            $code,
            'D.O.C Clinic Registration Code',
            'Verify Your Gmail for D.O.C Clinic',
            'use the 6-digit verification code below to complete your patient account registration:'
        );
    }
}
