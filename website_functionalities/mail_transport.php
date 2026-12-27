<?php
if (!function_exists('send_contact_message')) {
    /**
     * Versendet eine Kontakt-Nachricht über den konfigurierten Transport.
     * @return array [success => bool, error => string|null]
     */
    function send_contact_message(array $payload): array
    {
        $cfg = include __DIR__ . '/mail_config.php';
        $transport = strtolower(trim($cfg['transport'] ?? ''));

        if (!$transport) {
            return ['success' => false, 'error' => 'Kein Mail-Transport konfiguriert.'];
        }

        switch ($transport) {
            case 'sendgrid':
                return send_via_sendgrid($cfg, $payload);
            case 'mailgun':
                return send_via_mailgun($cfg, $payload);
            case 'smtp':
                return send_via_smtp($cfg, $payload);
            case 'mail':
            default:
                return send_via_mail_fallback($cfg, $payload);
        }
    }

    function send_via_sendgrid(array $cfg, array $payload): array
    {
        $apiKey = $cfg['sendgrid_api_key'] ?? '';
        if (!$apiKey) {
            return ['success' => false, 'error' => 'SendGrid API-Key fehlt.'];
        }

        $body = [
            'personalizations' => [[
                'to' => [['email' => $cfg['to_email']]],
                'subject' => $payload['subject'],
            ]],
            'from' => ['email' => $cfg['from_email'], 'name' => $cfg['from_name']],
            'reply_to' => ['email' => $payload['reply_to'], 'name' => $payload['reply_name']],
            'content' => [[
                'type' => 'text/plain',
                'value' => $payload['body_text'],
            ]],
        ];

        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => 'SendGrid CURL-Error: ' . $curlErr];
        }
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'error' => null];
        }
        return ['success' => false, 'error' => 'SendGrid HTTP ' . $httpCode . ' Antwort: ' . $response];
    }

    function send_via_mailgun(array $cfg, array $payload): array
    {
        $apiKey = $cfg['mailgun_api_key'] ?? '';
        $domain = $cfg['mailgun_domain'] ?? '';
        if (!$apiKey || !$domain) {
            return ['success' => false, 'error' => 'Mailgun Domain oder API-Key fehlt.'];
        }

        $url = "https://api.mailgun.net/v3/{$domain}/messages";
        $postData = [
            'from' => "{$cfg['from_name']} <{$cfg['from_email']}>",
            'to' => $cfg['to_email'],
            'subject' => $payload['subject'],
            'text' => $payload['body_text'],
            'h:Reply-To' => "{$payload['reply_name']} <{$payload['reply_to']}>",
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, 'api:' . $apiKey);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => 'Mailgun CURL-Error: ' . $curlErr];
        }
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'error' => null];
        }
        return ['success' => false, 'error' => 'Mailgun HTTP ' . $httpCode . ' Antwort: ' . $response];
    }

    function send_via_smtp(array $cfg, array $payload): array
    {
        return smtp_send_mail($cfg, $cfg['to_email'], $payload['subject'], $payload['body_text'], $payload['reply_to'] ?? null, $payload['reply_name'] ?? null);
    }

    /** Zeilenumbrüche raus, damit niemand eigene Header einschleusen kann */
    function mail_header_clean(?string $v): string
    {
        return trim(str_replace(["\r", "\n"], ' ', (string) $v));
    }

    function mail_header_encode(string $v): string
    {
        return preg_match('/[^\x20-\x7E]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
    }

    /**
     * Schickt eine Text-Mail per SMTP (STARTTLS auf 587 oder SSL auf 465), ohne externe Bibliothek.
     * @return array [success => bool, error => string|null]
     */
    function smtp_send_mail(array $cfg, string $to, string $subject, string $body, ?string $replyTo = null, ?string $replyName = null): array
    {
        $host = $cfg['smtp_host'] ?? '';
        $port = (int) ($cfg['smtp_port'] ?? 587);
        $user = $cfg['smtp_username'] ?? '';
        $pass = $cfg['smtp_password'] ?? '';
        $enc  = strtolower($cfg['smtp_encryption'] ?? 'tls');
        $from = $cfg['from_email'] ?? $user;
        if (!$host || !$user || !$pass || !$from) {
            return ['success' => false, 'error' => 'SMTP Zugangsdaten unvollständig.'];
        }

        $fp = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15);
        if (!$fp) {
            return ['success' => false, 'error' => "SMTP-Verbindung fehlgeschlagen: $errstr"];
        }
        stream_set_timeout($fp, 20);

        // Antwort lesen (mehrzeilig bis "250 " statt "250-") und Code prüfen
        $step = function (?string $line, array $expect, string $label) use ($fp) {
            if ($line !== null) {
                fwrite($fp, $line . "\r\n");
            }
            $resp = '';
            while (($l = fgets($fp, 515)) !== false) {
                $resp .= $l;
                if (strlen($l) < 4 || $l[3] === ' ') {
                    break;
                }
            }
            if (!in_array((int) substr($resp, 0, 3), $expect, true)) {
                throw new RuntimeException("SMTP $label: " . trim($resp));
            }
        };

        try {
            $fromDomain = substr(strrchr($from, '@'), 1) ?: 'localhost';
            $step(null, [220], 'Begrüßung');
            $step('EHLO ' . $fromDomain, [250], 'EHLO');
            if ($enc === 'tls') {
                $step('STARTTLS', [220], 'STARTTLS');
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('SMTP TLS-Aufbau fehlgeschlagen');
                }
                $step('EHLO ' . $fromDomain, [250], 'EHLO');
            }
            $step('AUTH LOGIN', [334], 'AUTH');
            $step(base64_encode($user), [334], 'Benutzername');
            $step(base64_encode($pass), [235], 'Anmeldung');
            $step('MAIL FROM:<' . $from . '>', [250], 'Absender');
            $step('RCPT TO:<' . mail_header_clean($to) . '>', [250, 251], 'Empfänger');
            $step('DATA', [354], 'DATA');

            $fromName = mail_header_clean($cfg['from_name'] ?? '');
            $headers = [
                'Date: ' . date('r'),
                'From: ' . ($fromName !== '' ? mail_header_encode($fromName) . " <$from>" : $from),
                'To: <' . mail_header_clean($to) . '>',
                'Subject: ' . mail_header_encode(mail_header_clean($subject)),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $fromDomain . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $replyTo = mail_header_clean($replyTo);
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $rn = mail_header_clean($replyName);
                $headers[] = 'Reply-To: ' . ($rn !== '' ? mail_header_encode($rn) . " <$replyTo>" : $replyTo);
            }
            $data = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n.";
            $step($data, [250], 'Senden');
            @fwrite($fp, "QUIT\r\n");
            fclose($fp);
            return ['success' => true, 'error' => null];
        } catch (Throwable $e) {
            @fclose($fp);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Benachrichtigung an den Kummerkasten, wenn sich ein Team anmeldet.
     * Darf die Anmeldung nie kaputtmachen, Fehler landen nur im Log.
     */
    function notify_team_registration(array $p, int $turnierId, string $turnierName, bool $warteliste): array
    {
        try {
            $cfg = include __DIR__ . '/mail_config.php';
            if (strtolower($cfg['transport'] ?? '') !== 'smtp') {
                return ['success' => false, 'error' => 'Kein SMTP konfiguriert.'];
            }
            $v = function ($k) use ($p) {
                return trim((string) ($p[$k] ?? ''));
            };
            $team = $v('Teamname');
            $subject = ($warteliste ? 'Warteliste: ' : 'Neue Anmeldung: ') . $team . ($turnierName !== '' ? " ($turnierName)" : '');
            $body  = ($warteliste ? "Ein Team hat sich auf die Warteliste gesetzt.\n\n" : "Ein neues Team hat sich angemeldet.\n\n");
            $body .= 'Turnier: ' . ($turnierName !== '' ? $turnierName : '?') . " (ID $turnierId)\n";
            $body .= "Team: $team\n";
            $body .= 'Kürzel: ' . $v('Kuerzel') . "\n";
            $body .= 'Mail: ' . $v('Mail') . "\n";
            $body .= 'Woher erfahren: ' . $v('woher_erfahren') . "\n\n";
            for ($i = 1; $i <= 3; $i++) {
                if ($v("Spieler$i") !== '') {
                    $body .= "Spieler*in $i: " . $v("Spieler$i") . ($v("tel$i") !== '' ? ' (Tel. ' . $v("tel$i") . ')' : '') . "\n";
                }
            }
            $body .= "\nAngemeldet am " . date('d.m.Y \u\m H:i') . " Uhr\n";
            $to = $cfg['notify_email'] ?? $cfg['to_email'];
            $res = smtp_send_mail($cfg, $to, $subject, $body, $v('Mail'), $team);
            if (!$res['success']) {
                error_log('Anmelde-Mail fehlgeschlagen: ' . $res['error']);
            }
            return $res;
        } catch (Throwable $e) {
            error_log('Anmelde-Mail fehlgeschlagen: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    function send_via_mail_fallback(array $cfg, array $payload, string $note = ''): array
    {
        $headers = [];
        $headers[] = 'From: ' . (!empty($cfg['from_name']) ? "{$cfg['from_name']} <{$cfg['from_email']}>" : $cfg['from_email']);
        $headers[] = 'Reply-To: ' . "{$payload['reply_name']} <{$payload['reply_to']}>";
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'X-Mailer: PHP/' . phpversion();
        if ($note) {
            $headers[] = 'X-Debug-Note: ' . $note;
        }

        $ok = mail($cfg['to_email'], $payload['subject'], $payload['body_text'], implode("\r\n", $headers));
        if ($ok) {
            return ['success' => true, 'error' => null];
        }
        return ['success' => false, 'error' => 'mail()-Send fehlgeschlagen. Prüfe lokales Mail-Setup oder konfiguriere SendGrid/Mailgun.'];
    }
}
