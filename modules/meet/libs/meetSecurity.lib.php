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
 * Request checks of the Issabel Meet module: CSRF token, room id allowlist
 * and the recipient list of the invitation form.
 */

if (!defined('MEET_CSRF_KEY')) define('MEET_CSRF_KEY', 'meet_csrf');
// Recipients accepted in one request when the module configuration sets none.
if (!defined('MEET_MAX_RECIPIENTS')) define('MEET_MAX_RECIPIENTS', 20);
// Recipients a user may invite per hour (the PBX mail server sends them)
if (!defined('MEET_MAX_PER_HOUR')) define('MEET_MAX_PER_HOUR', 100);

/* Per-session token that every POST action must send back. */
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

/* TRUE for a POST request that carries the session token. */
function meetPostRequestValid()
{
    return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
        && isset($_POST[MEET_CSRF_KEY]) && meetCsrfValid($_POST[MEET_CSRF_KEY]);
}

/* Room id usable in the issabel.video URL: letters, digits, _ and -. */
function meetValidRoomId($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $s) === 1;
}

/* New random room id (ISSABEL- + 20 letters and digits). */
function meetNewRoomId()
{
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $id = 'ISSABEL-';
    for ($i = 0; $i < 20; $i++) $id .= $chars[random_int(0, strlen($chars) - 1)];
    return $id;
}

/**
 * Split the invitation textarea (addresses separated by spaces, commas,
 * semicolons or line breaks; <address> accepted) into
 * array('valid' => unique valid addresses, 'invalid' => rejected entries).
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
