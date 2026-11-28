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
 * Verificaciones de petición del módulo Tlania Meet: token CSRF, lista de permitidos de ids de sala
 * y la lista de destinatarios del formulario de invitación.
 */

if (!defined('MEET_CSRF_KEY')) define('MEET_CSRF_KEY', 'meet_csrf');
// Destinatarios aceptados en una petición cuando la configuración del módulo no define ninguno.
if (!defined('MEET_MAX_RECIPIENTS')) define('MEET_MAX_RECIPIENTS', 20);
// Destinatarios que un usuario puede invitar por hora (los envía el servidor de correo de la PBX)
if (!defined('MEET_MAX_PER_HOUR')) define('MEET_MAX_PER_HOUR', 100);

/* Token por sesión que toda acción POST debe devolver. */
function meetCsrfToken()
{
    if (!isset($_SESSION[MEET_CSRF_KEY]) || !is_string($_SESSION[MEET_CSRF_KEY])
        || strlen($_SESSION[MEET_CSRF_KEY]) < 32) {
        $_SESSION[MEET_CSRF_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[MEET_CSRF_KEY];
}

function meetCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION[MEET_CSRF_KEY]) && is_string($_SESSION[MEET_CSRF_KEY])
        && $_SESSION[MEET_CSRF_KEY] !== ''
        && hash_equals($_SESSION[MEET_CSRF_KEY], $token);
}

/* TRUE para una petición POST que lleva el token de sesión. */
function meetPostRequestValid()
{
    return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
        && isset($_POST[MEET_CSRF_KEY]) && meetCsrfValid($_POST[MEET_CSRF_KEY]);
}

/* Id de sala utilizable en la URL de issabel.video: letras, dígitos, _ y -. */
function meetValidRoomId($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $s) === 1;
}

/* Nuevo id de sala aleatorio (TLANIA- + 20 letras y dígitos). */
function meetNewRoomId()
{
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $id = 'TLANIA-';
    for ($i = 0; $i < 20; $i++) $id .= $chars[random_int(0, strlen($chars) - 1)];
    return $id;
}

/**
 * Divide el textarea de invitaciones (direcciones separadas por espacios, comas,
 * punto y coma o saltos de línea; se acepta <dirección>) en
 * array('valid' => direcciones válidas únicas, 'invalid' => entradas rechazadas).
 */
function meetParseRecipients($text)
{
    $r = array('valid' => array(), 'invalid' => array());
    if (!is_string($text)) return $r;
    foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
        $email = $entry;
        if (preg_match('/^<([^<>]*)>$/D', $entry, $m)) $email = $m[1];
        $email = MeetMailer::cleanAddress($email);
        if (is_null($email)) {
            $r['invalid'][] = $entry;
        } elseif (!in_array(strtolower($email), array_map('strtolower', $r['valid']), TRUE)) {
            $r['valid'][] = $email;
        }
    }
    return $r;
}
?>
