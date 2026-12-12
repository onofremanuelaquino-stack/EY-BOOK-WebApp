<?php
// Minimal SMTP sender (SSL + AUTH LOGIN), enough for Gmail. No libraries needed.
// Returns true when the server accepted the message; logs the reason and returns false otherwise.
function mail_configured() {
    $cfg = __DIR__ . '/../config/mail.php';
    if (!file_exists($cfg)) return false;
    require_once $cfg;
    return defined('MAIL_USER') && MAIL_USER !== 'yourname@gmail.com';
}

function send_mail($to, $subject, $html, $text) {
    if (!mail_configured()) return false;
    $fp = @stream_socket_client('ssl://' . MAIL_HOST . ':' . MAIL_PORT, $errno, $errstr, 15);
    if (!$fp) { error_log("send_mail: connect failed: $errstr"); return false; }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) {           // read a (possibly multi-line) SMTP reply
        $data = '';
        while (($line = fgets($fp, 515)) !== false) { $data .= $line; if (isset($line[3]) && $line[3] === ' ') break; }
        return $data;
    };
    $cmd = function ($line, $expect) use ($fp, $read) {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $reply = $read();
        if ((int)substr($reply, 0, 3) !== $expect) throw new RuntimeException(trim($reply));
    };

    $boundary = 'b' . bin2hex(random_bytes(8));
    $from = MAIL_USER;
    $headers = [
        'From: ' . mb_encode_mimeheader(MAIL_FROM_NAME) . " <$from>",
        "To: <$to>",
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8'),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"$boundary\"",
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($text))
          . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($html))
          . "--$boundary--";
    $msg = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    $msg = preg_replace('/^\./m', '..', $msg);  // dot-stuffing

    try {
        $cmd(null, 220);
        $cmd('EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), 250);
        $cmd('AUTH LOGIN', 334);
        $cmd(base64_encode(MAIL_USER), 334);
        $cmd(base64_encode(str_replace(' ', '', MAIL_PASS)), 235);
        $cmd("MAIL FROM:<$from>", 250);
        $cmd("RCPT TO:<$to>", 250);
        $cmd('DATA', 354);
        $cmd($msg . "\r\n.", 250);
        $cmd('QUIT', 221);
        fclose($fp);
        return true;
    } catch (RuntimeException $ex) {
        error_log('send_mail: ' . $ex->getMessage());
        fclose($fp);
        return false;
    }
}
