<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
| Mail transport
| ---------------------------------------------------------------------- */

function app_base_url(): string
{
    if (PG_APP_URL !== '') {
        return PG_APP_URL;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? (PG_SERVER_HOST . ':' . PG_SERVER_PORT);

    return ($https ? 'https' : 'http') . '://' . $host . PG_BASE_PATH;
}

function mail_driver(): string
{
    return PG_MAIL_DRIVER === 'smtp' ? 'smtp' : 'log';
}

/**
 * Send an email (plain text) and always write an entry to the administrator email log.
 *
 * @param array<int, string> $recipients
 * @return array{ok:bool,status:string,driver:string,error:string}
 */
function send_mail(array $recipients, string $subject, string $body): array
{
    $cleanRecipients = [];
    foreach ($recipients as $recipient) {
        $email = normalize_email((string) $recipient);
        if (valid_email($email)) {
            $cleanRecipients[$email] = true;
        }
    }
    $recipients = array_keys($cleanRecipients);

    $subject = trim(str_replace(["\r", "\n"], ' ', $subject));
    $subject = mb_substr($subject, 0, 250);
    $driver = mail_driver();
    $status = 'failed';
    $error = '';
    $ok = false;

    if (!$recipients) {
        $error = 'No valid recipient email address.';
    } elseif ($driver === 'smtp') {
        try {
            smtp_send_mail($recipients, $subject, $body);
            $status = 'sent';
            $ok = true;
        } catch (Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
        }
    } else {
        // Local development fallback: email is captured in the administrator email log.
        $status = 'logged';
        $ok = true;
    }

    try {
        $stmt = db()->prepare(
            'INSERT INTO email_log (recipient, subject, body, mail_driver, status, error) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            implode(', ', $recipients),
            $subject,
            $body,
            $driver,
            $status,
            $error !== '' ? $error : null,
        ]);
    } catch (Throwable $e) {
        // Email logging must never break registration or verification.
    }

    return ['ok' => $ok, 'status' => $status, 'driver' => $driver, 'error' => $error];
}

/**
 * Minimal SMTP client with STARTTLS, implicit TLS, AUTH LOGIN and plain fallback.
 *
 * @param array<int, string> $recipients
 */
function smtp_send_mail(array $recipients, string $subject, string $body): void
{
    if (PG_SMTP_HOST === '') {
        throw new RuntimeException('SMTP host is not configured (PG_SMTP_HOST).');
    }
    if (!valid_email(PG_MAIL_FROM)) {
        throw new RuntimeException('The sender address (PG_MAIL_FROM) is not valid.');
    }

    $encryption = PG_SMTP_ENCRYPTION;
    $scheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
    $remote = $scheme . PG_SMTP_HOST . ':' . PG_SMTP_PORT;

    $sslOptions = [
        'verify_peer' => PG_SMTP_VERIFY_PEER,
        'verify_peer_name' => PG_SMTP_VERIFY_PEER,
        'allow_self_signed' => !PG_SMTP_VERIFY_PEER,
        'peer_name' => PG_SMTP_HOST,
    ];
    $context = stream_context_create(['ssl' => $sslOptions]);

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!is_resource($socket)) {
        throw new RuntimeException('SMTP connection failed: ' . ($errstr !== '' ? $errstr : 'unknown error'));
    }
    stream_set_timeout($socket, 15);

    try {
        smtp_expect($socket, [220]);

        $hostname = $_SERVER['SERVER_NAME'] ?? 'powergarage.local';
        smtp_command($socket, 'EHLO ' . $hostname, [250]);

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220]);
            $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (!@stream_socket_enable_crypto($socket, true, $crypto)) {
                throw new RuntimeException('Could not start TLS with the SMTP server.');
            }
            smtp_command($socket, 'EHLO ' . $hostname, [250]);
        }

        if (PG_SMTP_USERNAME !== '') {
            smtp_command($socket, 'AUTH LOGIN', [334]);
            smtp_command($socket, base64_encode(PG_SMTP_USERNAME), [334]);
            smtp_command($socket, base64_encode(PG_SMTP_PASSWORD), [235]);
        }

        smtp_command($socket, 'MAIL FROM:<' . PG_MAIL_FROM . '>', [250]);
        foreach ($recipients as $recipient) {
            smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        }
        smtp_command($socket, 'DATA', [354]);

        $message = smtp_build_message($recipients, $subject, $body);
        $message = preg_replace('/^\./m', '..', $message) ?? $message;
        fwrite($socket, $message . "\r\n.\r\n");
        smtp_expect($socket, [250]);

        @fwrite($socket, "QUIT\r\n");
        @fgets($socket);
    } finally {
        @fclose($socket);
    }
}

/**
 * @param resource $socket
 * @param array<int, int> $expected
 */
function smtp_command($socket, string $command, array $expected): string
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expected);
}

/**
 * @param resource $socket
 * @param array<int, int> $expected
 */
function smtp_expect($socket, array $expected): string
{
    $response = '';
    $lines = 0;

    while ($lines < 100) {
        $line = fgets($socket, 4096);
        if ($line === false) {
            $meta = stream_get_meta_data($socket);
            $reason = !empty($meta['timed_out']) ? 'timed out' : 'connection closed';
            throw new RuntimeException('SMTP server response failed: ' . $reason . '.');
        }

        $response .= $line;
        $lines++;

        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }

    if (!preg_match('/^(\d{3})/', $response, $matches)) {
        throw new RuntimeException('Unexpected SMTP response.');
    }

    $code = (int) $matches[1];
    if (!in_array($code, $expected, true)) {
        $trimmed = trim(preg_replace('/\s+/', ' ', $response) ?? $response);
        throw new RuntimeException('SMTP error ' . $code . ': ' . mb_substr($trimmed, 0, 240));
    }

    return $response;
}

/**
 * @param array<int, string> $recipients
 */
function smtp_build_message(array $recipients, string $subject, string $body): string
{
    $fromName = mb_encode_mimeheader(PG_MAIL_FROM_NAME, 'UTF-8', 'B');
    $subjectEncoded = mb_encode_mimeheader($subject, 'UTF-8', 'B');
    $domain = substr(strrchr(PG_MAIL_FROM, '@') ?: '@localhost', 1);
    $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>';

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . PG_MAIL_FROM . '>',
        'To: ' . implode(', ', $recipients),
        'Subject: ' . $subjectEncoded,
        'Message-ID: ' . $messageId,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'X-Mailer: PowerGarage',
    ];

    return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n";
}

/* -------------------------------------------------------------------------
| Application emails
| ---------------------------------------------------------------------- */

/**
 * @return array{ok:bool,status:string,driver:string,error:string}
 */
function send_verification_email(array $user, array $garage, string $code): array
{
    $url = app_base_url() . '/verify.php?email=' . rawurlencode((string) $user['email']);
    $garageName = (string) $garage['name'];

    if (current_language() === 'th') {
        $greeting = 'สวัสดี ';
        $thanks = 'ขอบคุณที่ลงทะเบียน ';
        $withBrand = ' กับ PowerGarage.';
        $codeIntro = 'รหัสยืนยันอีเมลของคุณคือ:';
        $enterCode = 'กรอกรหัสที่นี่เพื่อยืนยันอีเมลของคุณ:';
        $expiryNote = 'รหัสนี้จะหมดอายุใน 30 นาที หากคุณไม่ได้สร้างบัญชีนี้ คุณสามารถเพิกเฉยต่อข้อความนี้ได้';
        $subject = 'ยืนยันอีเมลสำหรับ ' . $garageName;
    } else {
        $greeting = 'Hello ';
        $thanks = 'Thank you for registering ';
        $withBrand = ' with PowerGarage.';
        $codeIntro = 'Your email verification code is:';
        $enterCode = 'Enter the code here to confirm your email:';
        $expiryNote = 'This code expires in 30 minutes. If you did not create this account, you can ignore this message.';
        $subject = 'Verify your email for ' . $garageName;
    }

    $body = $greeting . $user['name'] . ",\n\n"
        . $thanks . $garageName . $withBrand . "\n\n"
        . $codeIntro . "\n\n"
        . "    " . $code . "\n\n"
        . $enterCode . "\n"
        . $url . "\n\n"
        . $expiryNote . "\n\n"
        . "PowerGarage\n";

    return send_mail(
        [(string) $user['email']],
        $subject,
        $body
    );
}

/**
 * @return array{ok:bool,status:string,driver:string,error:string}
 */
function send_new_garage_admin_email(array $garage, array $manager): array
{
    $recipients = admin_notification_recipients();
    if (!$recipients) {
        return ['ok' => false, 'status' => 'failed', 'driver' => mail_driver(), 'error' => 'No administrator email address is available for notification.'];
    }

    $createdAt = $garage['created_at'] ? (string) $garage['created_at'] : date('Y-m-d H:i:s');
    $created = format_datetime($createdAt, 'd M Y H:i');
    $url = app_base_url() . '/admin/garage.php?id=' . (int) $garage['id'];
    $address = trim((string) ($garage['address'] ?? '')) !== '' ? str_replace("\n", ', ', (string) $garage['address']) : '';
    $phone = $garage['phone'] !== '' ? $garage['phone'] : '';

    if (current_language() === 'th') {
        $expiry = $garage['expires_at'] ? format_date((string) $garage['expires_at'], 'd M Y') : 'ยังไม่กำหนด';
        $body = "สวัสดีผู้ดูแลระบบ,\n\n"
            . "อู่ซ่อมรถใหม่ได้ยืนยันอีเมลบน PowerGarage แล้ว\n\n"
            . "อู่ซ่อมรถ:       " . $garage['name'] . "\n"
            . "ผู้จัดการ:      " . $manager['name'] . " <" . $manager['email'] . ">\n"
            . "โทรศัพท์:        " . ($phone !== '' ? $phone : 'ไม่ได้ระบุ') . "\n"
            . "ที่อยู่:      " . ($address !== '' ? $address : 'ไม่ได้ระบุ') . "\n"
            . "ลงทะเบียน:   " . $created . "\n"
            . "ทดลองใช้ถึง: " . $expiry . "\n\n"
            . "ตรวจสอบอู่ซ่อมรถและแนบบิลการสมัครใช้งาน / เอกสารยืนยันวันหมดอายุ:\n"
            . $url . "\n\n"
            . "PowerGarage\n";
        $subject = 'อู่ซ่อมรถที่ยืนยันแล้วใหม่: ' . $garage['name'];
    } else {
        $expiry = $garage['expires_at'] ? format_date((string) $garage['expires_at'], 'd M Y') : 'not set';
        $body = "Hello Administrator,\n\n"
            . "A new garage has completed email verification on PowerGarage.\n\n"
            . "Garage:       " . $garage['name'] . "\n"
            . "Manager:      " . $manager['name'] . " <" . $manager['email'] . ">\n"
            . "Phone:        " . ($phone !== '' ? $phone : 'not provided') . "\n"
            . "Address:      " . ($address !== '' ? $address : 'not provided') . "\n"
            . "Registered:   " . $created . "\n"
            . "Trial expiry: " . $expiry . "\n\n"
            . "Review the garage and attach the subscription bill / expiry confirmation:\n"
            . $url . "\n\n"
            . "PowerGarage\n";
        $subject = 'New verified garage: ' . $garage['name'];
    }

    return send_mail(
        $recipients,
        $subject,
        $body
    );
}

/* -------------------------------------------------------------------------
| Bill upload storage helpers
| ---------------------------------------------------------------------- */

/**
 * Validate and store an uploaded subscription bill for a garage.
 *
 * @param array<string, mixed> $file
 * @return array{ok:bool,error:string,file_path:string,original_name:string,mime_type:string,file_size:int,file_sha256:string}
 */
function store_garage_bill_upload(array $file, int $garageId): array
{
    $result = [
        'ok' => false,
        'error' => '',
        'file_path' => '',
        'original_name' => '',
        'mime_type' => '',
        'file_size' => 0,
        'file_sha256' => '',
    ];

    if (empty($file['name']) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        $result['error'] = 'Choose a bill file to attach.';
        return $result;
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'The bill file is larger than the server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'The bill file is too large.',
            UPLOAD_ERR_PARTIAL => 'The bill file was only partly uploaded.',
            UPLOAD_ERR_NO_FILE => 'No bill file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded bill.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
        ];
        $result['error'] = $messages[(int) $file['error']] ?? 'The bill upload failed.';
        return $result;
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        $result['error'] = 'The bill file is empty.';
        return $result;
    }
    if ($size > PG_BILL_MAX_BYTES) {
        $result['error'] = 'The bill file must be 5 MB or smaller.';
        return $result;
    }

    $tmpName = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpName)) {
        $result['error'] = 'The uploaded file could not be verified.';
        return $result;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpName);
    $allowed = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        $result['error'] = 'The bill must be a PDF, JPG, PNG or WebP file.';
        return $result;
    }

    $originalName = trim(basename((string) $file['name']));
    if ($originalName === '') {
        $originalName = 'bill.' . $allowed[$mime];
    }
    $originalName = mb_substr($originalName, 0, 200);

    $directory = PG_STORAGE_DIR . '/bills/' . $garageId;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        $result['error'] = 'The server could not create the bill storage folder.';
        return $result;
    }
    if (!is_writable($directory)) {
        $result['error'] = 'The bill storage folder is not writable by the web server.';
        return $result;
    }

    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $target = $directory . '/' . $filename;

    if (!move_uploaded_file($tmpName, $target)) {
        $result['error'] = 'The bill file could not be saved.';
        return $result;
    }

    $result['ok'] = true;
    $result['file_path'] = 'bills/' . $garageId . '/' . $filename;
    $result['original_name'] = $originalName;
    $result['mime_type'] = $mime;
    $result['file_size'] = $size;
    $result['file_sha256'] = hash_file('sha256', $target) ?: '';
    return $result;
}
