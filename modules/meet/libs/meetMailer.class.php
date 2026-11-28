<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-16, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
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
 * Mailer mínimo para las invitaciones de Tlania Meet (reemplaza a PHPMailer, que
 * no está empaquetado para EL10). Mismo diseño que el mailer de tlania-agenda: el
 * mensaje se entrega al MTA local mediante "/usr/sbin/sendmail -t -i"
 * iniciado con un vector de argumentos (sin shell). Los valores de las cabeceras nunca contienen
 * CR/LF: se rechazan las direcciones que los tengan, el texto libre se pliega en una sola línea
 * y se codifica según RFC 2047.
 */

/**
 * Dirección del remitente de las invitaciones. FILTER_VALIDATE_EMAIL rechaza dominios
 * sin punto, por lo que un nombre de host de una sola etiqueta recibe ".localdomain".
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
    /** Comando por defecto para instancias nuevas (las pruebas lo reemplazan). */
    public static $defaultSendmail = array('/usr/sbin/sendmail', '-t', '-i');

    /** Comando iniciado con proc_open(); el mensaje va a su stdin. */
    public $sendmail;

    public $errMsg = NULL;

    function __construct()
    {
        $this->sendmail = self::$defaultSendmail;
    }

    /* Dirección simple utilizable en una cabecera, o NULL. */
    static function cleanAddress($email)
    {
        if (!is_string($email) || preg_match('/[\x00-\x1F\x7F<>",;\s]/', $email)) return NULL;
        return (filter_var($email, FILTER_VALIDATE_EMAIL) === FALSE) ? NULL : $email;
    }

    /* Texto libre como un fragmento de línea de cabecera codificado según RFC 2047. */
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
        // un nombre ASCII simple se pone entre comillas; un encoded-word se usa tal cual
        if (strpos($name, '=?') !== 0) $name = '"'.$name.'"';
        return "$name <$email>";
    }

    /**
     * Mensaje completo (cabeceras y cuerpo HTML) con fines de línea LF, o NULL
     * (errMsg establecido) cuando una dirección no es válida.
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

    /* Construye y entrega el mensaje a sendmail; TRUE cuando termina con 0. */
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
