<?php
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 5.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  +----------------------------------------------------------------------+
*/

/*
 * Minimal mailer for the Issabel Meet invitations (replaces PHPMailer, which
 * is not packaged for EL10). Same design as the issabel-agenda mailer: the
 * message is handed to the local MTA through "/usr/sbin/sendmail -t -i"
 * started with an argument vector (no shell). Header values never contain
 * CR/LF: addresses with them are refused, free text is folded to one line
 * and RFC 2047 encoded.
 */

/**
 * Sender address for the invitations. FILTER_VALIDATE_EMAIL rejects domains
 * without a dot, so a single-label host name gets ".localdomain".
 */
function meetMailSender($sHostname)
{
    if (!is_string($sHostname) || !preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/D', $sHostname))
        $sHostname = 'localhost';
    if (strpos($sHostname, '.') === FALSE) $sHostname .= '.localdomain';
    return 'noreply@'.strtolower($sHostname);
}

class MeetMailer
{
    /** Default command for new instances (tests replace it). */
    public static $defaultSendmail = array('/usr/sbin/sendmail', '-t', '-i');

    /** Command started with proc_open(); the message goes to its stdin. */
    public $sendmail;

    public $errMsg = NULL;

    function __construct()
    {
        $this->sendmail = self::$defaultSendmail;
    }

    /* Plain address usable in a header, or NULL. */
    static function cleanAddress($email)
    {
        if (!is_string($email) || preg_match('/[\x00-\x1F\x7F<>",;\s]/', $email)) return NULL;
        return (filter_var($email, FILTER_VALIDATE_EMAIL) === FALSE) ? NULL : $email;
    }

    /* Free text as one RFC 2047 encoded header line fragment. */
    static function encodeText($text)
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$text));
        if ($text === '' || preg_match('/^[\x20-\x7E]*$/', $text) && strpbrk($text, '=?"\\') === FALSE)
            return $text;
        if (function_exists('mb_encode_mimeheader'))
            return mb_encode_mimeheader($text, 'UTF-8', 'B', "\n");
        return '=?UTF-8?B?'.base64_encode($text).'?=';
    }

    static function formatAddress($email, $name = '')
    {
        $name = self::encodeText($name);
        if ($name === '') return "<$email>";
        // a plain-ASCII name is quoted, an encoded-word is used as is
        if (strpos($name, '=?') !== 0) $name = '"'.$name.'"';
        return "$name <$email>";
    }

    /**
     * Full message (headers and HTML body) with LF line endings, or NULL
     * (errMsg set) when an address is invalid.
     */
    function buildMessage($from, $fromName, $to, $subject, $htmlBody)
    {
        $from = self::cleanAddress($from);
        $to = self::cleanAddress($to);
        if (is_null($from) || is_null($to)) {
            $this->errMsg = 'Invalid email address';
            return NULL;
        }
        $headers = array(
            'From: '.self::formatAddress($from, $fromName),
            'To: '.self::formatAddress($to),
            'Subject: '.self::encodeText($subject),
            'Date: '.date('r'),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        );
        return implode("\n", $headers)."\n\n".chunk_split(base64_encode((string)$htmlBody), 76, "\n");
    }

    /* Build and hand the message to sendmail; TRUE when it exits with 0. */
    function send($from, $fromName, $to, $subject, $htmlBody)
    {
        $msg = $this->buildMessage($from, $fromName, $to, $subject, $htmlBody);
        if (is_null($msg)) return FALSE;

        $pipes = NULL;
        $proc = proc_open($this->sendmail,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes);
        if (!is_resource($proc)) {
            $this->errMsg = 'Unable to start sendmail';
            return FALSE;
        }
        fwrite($pipes[0], $msg);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($proc);
        if ($status != 0) {
            $this->errMsg = "sendmail exited with status $status: ".trim($out);
            return FALSE;
        }
        return TRUE;
    }
}
?>
