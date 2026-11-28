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
 * Tlania Meet: videoconferencias alojadas por el servicio de terceros
 * https://issabel.video (MiroTalk). El módulo crea un id de sala, envía las
 * invitaciones por correo mediante el MTA local y muestra la sala en un iframe.
 *
 * Toda acción es un POST que lleva el token CSRF de sesión. La plantilla de
 * correo solo pueden editarla los miembros del grupo administrator; los
 * demás grupos pueden iniciar, unirse e invitar hasta max_recipients direcciones
 * por petición.
 */

require_once "libs/paloSantoForm.class.php";

function _moduleContent(&$smarty, $module_name)
{
    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/meetMailer.class.php";
    require_once "modules/$module_name/libs/meetSecurity.lib.php";

    load_language_module($module_name);

    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf, $arrConfModule);

    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir'])) ? $arrConf['templates_dir'] : 'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    $pDB = new paloDB($arrConf['dsn_conn_database']);
    $emailrow = meetLoadTemplate($pDB, $smarty);
    $bAdmin = meetUserIsAdmin();

    $smarty->assign("emailsubject", $emailrow['subject']);
    $smarty->assign("emailcontent", $emailrow['content']);
    $smarty->assign("roomid",       '');
    $smarty->assign("videomode",    "input");
    $smarty->assign("ISADMIN",      $bAdmin);
    $smarty->assign("MEET_CSRF",    meetCsrfToken());

    // Cadenas generales traducidas
    $smarty->assign("SAVE",         _tr("Save"));
    $smarty->assign("CANCEL",       _tr("Cancel"));
    $smarty->assign("STARTCONF",    _tr("Start"));
    $smarty->assign("JOINCONF",     _tr("Join"));
    $smarty->assign("JOINEXISTING", _tr("Join existing Video Conference"));
    $smarty->assign("STARTNEW",     _tr("Start new Video Conference"));
    $smarty->assign("CONFEMAIL",    _tr("Email Template Configuration"));
    $smarty->assign("EDITTEMPLATE", _tr("Edit Email Template"));
    $smarty->assign("SUBJECT",      _tr("Subject"));
    $smarty->assign("CONTENT",      _tr("Content"));

    $arrFormElements = array("invite"  => array( "LABEL"                => _tr("Send invitation emails to"),
                                                 "REQUIRED"               => "no",
                                                 "INPUT_TYPE"             => "TEXTAREA",
                                                 "VALIDATION_TYPE"        => "text",
                                                 "INPUT_EXTRA_PARAM"      => array("class"=>'col-md-6',"id"=>'invite'),
                                                 "VALIDATION_EXTRA_PARAM" => ""),
                             "join"    => array( "LABEL"                => _tr("Conference ID"),
                                                 "REQUIRED"               => "yes",
                                                 "INPUT_TYPE"             => "TEXT",
                                                 "INPUT_EXTRA_PARAM"      => array("class"=>'col-md-6',"id"=>'join'),
                                                 "VALIDATION_TYPE"        => "text",
                                                 "VALIDATION_EXTRA_PARAM" => "")
    );
    $oForm = new paloForm($smarty, $arrFormElements);
    $smarty->assign("LANGUAGE", get_language());

    $action = (isset($_POST['action']) && is_string($_POST['action'])) ? $_POST['action'] : '';
    // El editor reenvía a ?edittemplate=1: solo un GET lo abre, Cancel
    // y un guardado exitoso regresan a la vista de entrada (los errores lo reabren).
    if (isset($_GET['edittemplate']) && $bAdmin && $action === '' && !isset($_POST['cancel'])) {
        $smarty->assign("videomode", "template");
    }

    if ($action !== '' && !isset($_POST['cancel'])) {
        if (!meetPostRequestValid()) {
            meetShowMessage($smarty, _tr('Error'), _tr('The form has expired, please try again'));
        } elseif ($action == 'create') {
            meetActionCreate($smarty, $emailrow,
                isset($_POST['invite']) ? $_POST['invite'] : '',
                isset($arrConf['max_recipients']) ? (int)$arrConf['max_recipients'] : MEET_MAX_RECIPIENTS,
                $pDB, (string)$_SESSION['tlania_user']);
        } elseif ($action == 'join') {
            $roomid = (isset($_POST['join']) && is_string($_POST['join'])) ? trim($_POST['join']) : '';
            if (meetValidRoomId($roomid)) {
                $smarty->assign("roomid", $roomid);
                $smarty->assign("videomode", "video");
            } else {
                meetShowMessage($smarty, _tr('Error'),
                    _tr('Invalid Conference ID: use only letters, digits, - and _ (64 at most)'));
            }
        } elseif ($action == 'savetemplate') {
            if (!$bAdmin) {
                meetShowMessage($smarty, _tr('Error'), _tr('Only administrators can edit the email template'));
            } else {
                meetActionSaveTemplate($smarty, $pDB);
            }
        }
    }

    return $oForm->fetchForm("$local_templates_dir/new.tpl", _tr("New Video Conference"), $_POST);
}

/* El tema del framework imprime mb_title y mb_message sin escapar. */
function meetShowMessage($smarty, $title, $message)
{
    $smarty->assign("mb_title",   htmlspecialchars($title.":", ENT_QUOTES, 'UTF-8'));
    $smarty->assign("mb_message", htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8'));
}

/* Inicia una nueva sala y envía las invitaciones por correo (como máximo $maxRecipients). */
function meetActionCreate($smarty, $emailrow, $inviteText, $maxRecipients, $pDB, $user)
{
    if ($maxRecipients < 1) $maxRecipients = MEET_MAX_RECIPIENTS;
    $recipients = meetParseRecipients(is_string($inviteText) ? $inviteText : '');
    if (count($recipients['valid']) > $maxRecipients) {
        meetShowMessage($smarty, _tr('Error'),
            sprintf(_tr('Too many recipients: at most %d per invitation'), $maxRecipients));
        return;
    }
    if (count($recipients['valid']) > 0 && !meetRateAllowed($pDB, $user, count($recipients['valid']))) {
        meetShowMessage($smarty, _tr('Error'),
            sprintf(_tr('Too many invitations: at most %d recipients per hour'), MEET_MAX_PER_HOUR));
        return;
    }

    $roomid = meetNewRoomId();
    $smarty->assign("roomid", $roomid);
    $smarty->assign("videomode", "video");

    $failed = meetInviteViaEmail($recipients['valid'], $emailrow, $roomid);
    $problems = array_merge($recipients['invalid'], $failed);
    if (count($problems) > 0) {
        meetShowMessage($smarty, _tr('Error'),
            _tr('The invitation could not be sent to').' '.implode(', ', $problems));
    }
}

/* Registra $n destinatarios para $user a menos que eso exceda MEET_MAX_PER_HOUR
 * en la última hora (se guarda en la base de datos del módulo, por lo que una nueva sesión no
 * lo reinicia). FALSE cuando se rechaza o ante un error de base de datos. */
function meetRateAllowed($pDB, $user, $n)
{
    if (!$pDB->genQuery('CREATE TABLE IF NOT EXISTS meet_invitations '.
            '(user varchar(100) not null, sent_at integer not null, recipients integer not null)', array()))
        return FALSE;
    $now = time();
    $pDB->genQuery('DELETE FROM meet_invitations WHERE sent_at < ?', array($now - 3600));
    $row = $pDB->getFirstRowQuery('SELECT COALESCE(SUM(recipients), 0) AS n FROM meet_invitations '.
        'WHERE user = ? AND sent_at >= ?', TRUE, array($user, $now - 3600));
    if (!is_array($row) || !isset($row['n'])) return FALSE;
    if ((int)$row['n'] + $n > MEET_MAX_PER_HOUR) return FALSE;
    return (bool)$pDB->genQuery('INSERT INTO meet_invitations (user, sent_at, recipients) VALUES (?, ?, ?)',
        array($user, $now, $n));
}

/* Actualiza la plantilla (solo administradores, verificado por el llamador). */
function meetActionSaveTemplate($smarty, $pDB)
{
    $subject = (isset($_POST['emailsubject']) && is_string($_POST['emailsubject'])) ? trim($_POST['emailsubject']) : '';
    $content = (isset($_POST['emailcontent']) && is_string($_POST['emailcontent'])) ? $_POST['emailcontent'] : '';
    if ($subject === '' || strlen($subject) > 255) {
        meetShowMessage($smarty, _tr('Error'), _tr('The subject must have between 1 and 255 characters'));
        $smarty->assign("videomode", "template");
        return;
    }
    $result = $pDB->genQuery("UPDATE emailconfig SET subject = ?, content = ? WHERE id = 1",
        array($subject, $content));
    if ($result == FALSE) {
        meetShowMessage($smarty, _tr('Error'), $pDB->errMsg);
        $smarty->assign("videomode", "template");
        return;
    }
    $smarty->assign("emailsubject", $subject);
    $smarty->assign("emailcontent", $content);
    meetShowMessage($smarty, _tr('MESSAGE'), _tr("Successfuly updated!"));
}

/* TRUE cuando el usuario autenticado pertenece al grupo administrator. */
function meetUserIsAdmin()
{
    global $arrConf;
    if (!isset($_SESSION['tlania_user']) || !is_string($_SESSION['tlania_user'])) return FALSE;
    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDBACL);
    $r = $pACL->isUserAdministratorGroup($_SESSION['tlania_user']);
    return !($r === FALSE || is_null($r));
}

/* Nombre visible del usuario autenticado para la cabecera From. */
function meetUserName()
{
    global $arrConf;
    $sUser = (isset($_SESSION['tlania_user']) && is_string($_SESSION['tlania_user'])) ? $_SESSION['tlania_user'] : '';
    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDBACL);
    $userid = $pACL->getIdUser($sUser);
    $tuplaUser = ($userid !== FALSE && !is_null($userid)) ? $pACL->getUsers($userid) : NULL;
    if (is_array($tuplaUser) && count($tuplaUser) > 0) {
        if (isset($tuplaUser[0][2]) && trim((string)$tuplaUser[0][2]) !== '') return (string)$tuplaUser[0][2];
        if (isset($tuplaUser[0][1])) return (string)$tuplaUser[0][1];
    }
    return $sUser;
}

/**
 * Envía la invitación por correo a cada dirección de $to. Devuelve las direcciones cuyo
 * mensaje no fue aceptado por sendmail.
 */
function meetInviteViaEmail(array $to, $emailrow, $roomid)
{
    if (count($to) == 0 || !meetValidRoomId($roomid)) return $to;

    $link = "https://issabel.video/".rawurlencode($roomid);
    $vars = array('{LINK}' => $link, '{ROOMID}' => $roomid);
    // el cuerpo es HTML escrito por un administrador; los valores se escapan
    $msg = strtr((string)$emailrow['content'],
        array_map(function ($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }, $vars));
    $subject = strtr((string)$emailrow['subject'], $vars);

    $hostname = gethostname();
    $from = meetMailSender(is_string($hostname) ? $hostname : 'localhost');
    $fromName = meetUserName();

    $failed = array();
    foreach ($to as $email) {
        $oMail = new MeetMailer();
        if (!$oMail->send($from, $fromName, $email, $subject, $msg)) $failed[] = $email;
    }
    return $failed;
}

/* Fila de la plantilla (crea la tabla y la fila por defecto cuando faltan). */
function meetLoadTemplate($pDB, $smarty)
{
    $default = array(
        'subject' => 'Tlania Meet Invitation',
        'content' => "Howdy!<br/><br/>You have been invited to a Video Conference, please ".
            "<a href='{LINK}'>click here</a> to join or go to https://issabel.video and enter the Room ID {ROOMID}",
    );
    $r = $pDB->genQuery("CREATE TABLE IF NOT EXISTS emailconfig ".
        "(id integer primary key, subject varchar(255) not null, content text)", array());
    if ($r == FALSE) {
        meetShowMessage($smarty, _tr('Error'), $pDB->errMsg);
        return $default;
    }
    $row = $pDB->getFirstRowQuery("SELECT subject, content FROM emailconfig WHERE id = ?", TRUE, array(1));
    if (is_array($row) && isset($row['subject'])) {
        return array('subject' => (string)$row['subject'], 'content' => (string)$row['content']);
    }
    $pDB->genQuery("INSERT INTO emailconfig (id, subject, content) VALUES (?, ?, ?)",
        array(1, $default['subject'], $default['content']));
    return $default;
}
?>
