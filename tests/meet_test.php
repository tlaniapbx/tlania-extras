<?php
/*
 * Regression test for the Issabel Meet module (issabel-extras) on PHP 8.5
 * and EL10.
 *
 * Covered:
 *  - Room id: a joined id outside ^[A-Za-z0-9_-]{1,64}$ never reaches the
 *    issabel.video iframe (reflected XSS), generated ids match it.
 *  - CSRF: every action needs POST and the session token (no mail, no join,
 *    no template change without it).
 *  - Invitations: sent through the sendmail argv (no PHPMailer), recipients
 *    validated, deduplicated and capped per request, no header injection
 *    from the subject, the sender name or the recipient list.
 *  - Template: only the administrator group can open or save it; saved with
 *    prepared statements; escaped in the textarea.
 *  - A user missing from the ACL does not raise the undefined
 *    FailedEventUpdateException.
 *  - E_ALL: no warnings, notices or deprecations from the module.
 *
 * The module runs through its real _moduleContent() with the framework's
 * paloDB, paloForm, misc.lib and IssabelSmarty (Smarty 5) from the framework
 * checkout next to this repository; paloACL is a fake and sendmail is a
 * shell command writing to a scratch file.
 *
 * Usage: php tests/meet_test.php
 *        EXTRAS_REPO=<other checkout> php tests/meet_test.php   (test another tree)
 *        EXTRAS_FRAMEWORK=<framework html dir> php tests/meet_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Scratch files live in a fresh directory under the system temp dir and are
 * removed at exit.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('EXTRAS_REPO') ? rtrim(getenv('EXTRAS_REPO'), '/') : dirname(__DIR__);
$framework = getenv('EXTRAS_FRAMEWORK')
    ? rtrim(getenv('EXTRAS_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/framework/framework/html';
$modules = "$repo/modules";

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Run one group of checks; an uncaught error fails the group, not the run. */
function section($name, callable $fn)
{
    $GLOBALS['php_messages'] = array();
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
    check("$name: no PHP warnings, notices or deprecations", count($GLOBALS['php_messages']) == 0,
        implode("\n  ", $GLOBALS['php_messages']));
}

/* ----------------------------------------------------------------- fakes */

$acl_users = array('alice' => array(2, 'alice', 'Alice Liddell', '101'),
                   'admin' => array(1, 'admin', "Boss\r\nBcc: evil@example.com", ''));
$acl_admins = array('admin');

// Stands in for the framework paloACL (acl.db)
class paloACL
{
    function __construct(&$pDB) {}
    function getIdUser($name)
    {
        return isset($GLOBALS['acl_users'][$name]) ? $GLOBALS['acl_users'][$name][0] : FALSE;
    }
    function getUsers($id = NULL)
    {
        foreach ($GLOBALS['acl_users'] as $u) if ($u[0] == $id) return array($u);
        return array();
    }
    function isUserAdministratorGroup($name)
    {
        return in_array($name, $GLOBALS['acl_admins'], TRUE) ? 'administrator' : FALSE;
    }
}

/* ------------------------------------------------------------ environment */

if (!is_file("$framework/libs/IssabelSmarty.class.php")) {
    check("framework checkout (modernization) found at $framework", FALSE, 'set EXTRAS_FRAMEWORK');
    exit(1);
}

$scratch = sys_get_temp_dir().'/meet-test-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});

// Document root: framework libs + this module; stub configuration
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['issabel_dbdir'] = '$scratch';\n\$arrConf['theme'] = 'default';\n".
    "\$arrConf['issabel_dsn']['acl'] = 'sqlite3:///$scratch/acl.db';\n".
    "\$arrConf['issabel_dsn']['settings'] = 'sqlite3:///$scratch/settings.db';\n\$arrConf['basePath'] = '$docroot';\n");
$pdo = new PDO("sqlite:$scratch/settings.db");
$pdo->exec("CREATE TABLE settings (key VARCHAR(32), value VARCHAR(32))");
$pdo->exec("INSERT INTO settings (key, value) VALUES ('language', 'en')");
$pdo = NULL;
file_put_contents("$docroot/configs/languages.conf.php", "<?php\n\$languages = array('en' => 'English', 'es' => 'Español');\n");
mkdir("$docroot/lang");
file_put_contents("$docroot/lang/en.lang", "<?php\nglobal \$arrLang;\n\$arrLang = array();\n");
mkdir("$docroot/modules");
symlink("$modules/meet", "$docroot/modules/meet");
mkdir("$scratch/compile");

// A PHPMailer that records instead of sending, so that the pre-port module
// can run here (the port must not use it at all).
$phpmailer_sent = array();
mkdir("$scratch/inc/PHPMailer", 0700, TRUE);
file_put_contents("$scratch/inc/PHPMailer/class.phpmailer.php", '<?php
class PHPMailer {
    public $CharSet; public $Host; public $Body; public $WordWrap; public $From; public $FromName; public $Subject;
    private $to = array();
    function IsHTML($b) {}
    function ValidateAddress($a) { return filter_var($a, FILTER_VALIDATE_EMAIL) !== FALSE; }
    function ClearAddresses() { $this->to = array(); }
    function AddAddress($a, $n = "") { $this->to[] = $a; }
    function Send() { $GLOBALS["phpmailer_sent"][] = array("to" => $this->to, "subject" => $this->Subject); return TRUE; }
}
');
set_include_path("$scratch/inc".PATH_SEPARATOR.get_include_path());

$_SERVER['DOCUMENT_ROOT'] = $docroot;
$_SERVER['SCRIPT_FILENAME'] = "$docroot/index.php";
chdir($docroot);

require_once "$framework/libs/misc.lib.php";
require_once "$framework/libs/paloSantoDB.class.php";
require_once "$framework/libs/IssabelSmarty.class.php";
$_SESSION = array();

$mailbox = "$scratch/sendmail.out";
section('load', function () use ($modules, $scratch, $mailbox) {
    global $arrConfModule;
    require_once "modules/meet/configs/default.conf.php";
    $arrConfModule['dsn_conn_database'] = "sqlite3:///$scratch/meet.db";
    require_once "modules/meet/index.php";
    check('index.php defines _moduleContent()', function_exists('_moduleContent'));
    $lib = "modules/meet/libs/meetMailer.class.php";
    check('mailer library exists (no PHPMailer)', is_file($lib));
    if (is_file($lib)) {
        require_once $lib;
        // each message is appended to the scratch file, followed by a separator
        MeetMailer::$defaultSendmail = array('/bin/sh', '-c',
            'cat >> "$0"; printf "\n=====END=====\n" >> "$0"', $mailbox);
    }
});

/* Messages handed to the fake sendmail since the last reset. */
function sent_messages()
{
    $f = $GLOBALS['mailbox'];
    if (!is_file($f)) return array();
    return array_values(array_filter(array_map('trim', explode('=====END=====', file_get_contents($f)))));
}

function mail_reset()
{
    if (is_file($GLOBALS['mailbox'])) unlink($GLOBALS['mailbox']);
    $GLOBALS['phpmailer_sent'] = array();
}

/* Decoded parts of a message: headers (unfolded lines) and body. */
function parse_message($msg)
{
    list($head, $body) = array_pad(explode("\n\n", $msg, 2), 2, '');
    $head = preg_replace("/\n[ \t]+/", ' ', $head);
    return array('headers' => explode("\n", $head), 'body' => base64_decode(str_replace("\n", '', $body)));
}

/* Token the module stores in the session (the session is kept between requests). */
function token()
{
    return isset($_SESSION['meet_csrf']) ? $_SESSION['meet_csrf'] : 'missing-token';
}

/**
 * One request through _moduleContent(): returns array(html, smarty).
 * $post gets the session token unless it already has meet_csrf or $withToken is FALSE.
 */
function request($user, $method, array $get = array(), array $post = array(), $withToken = TRUE)
{
    $_SESSION['issabel_user'] = $user;
    if (!isset($_SESSION['meet_csrf'])) $_SESSION['meet_csrf'] = str_repeat('a1', 32);
    if ($withToken && count($post) > 0 && !isset($post['meet_csrf'])) $post['meet_csrf'] = token();
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $get;
    $_POST = $post;
    $smarty = new IssabelSmarty();
    $smarty->setCompileDir($GLOBALS['scratch'].'/compile');
    $html = _moduleContent($smarty, 'meet');
    return array($html, $smarty);
}

function iframe_src($html)
{
    return preg_match('/<iframe[^>]*\ssrc="([^"]*)"/', $html, $m) ? $m[1] : NULL;
}

function message_of($smarty)
{
    $m = $smarty->getTemplateVars('mb_message');
    return is_null($m) ? '' : (string)$m;
}

function db_template()
{
    $pdo = new PDO('sqlite:'.$GLOBALS['scratch'].'/meet.db');
    $r = $pdo->query('SELECT subject, content FROM emailconfig WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return $r;
}

/* ------------------------------------------------------------- source */

section('source', function () use ($modules) {
    $src = file_get_contents("$modules/meet/index.php");
    check('index.php does not require PHPMailer', stripos($src, 'phpmailer') === FALSE);
    check('index.php does not use the undefined FailedEventUpdateException',
        strpos($src, 'FailedEventUpdateException') === FALSE);
});

/* ------------------------------------------------------------- room id */

section('join', function () {
    $evil = 'x"><script>alert(1)</script>';
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'join', 'join' => $evil));
    check('join: hostile room id never reaches the page unescaped', strpos($html, '<script>alert(1)') === FALSE);
    check('join: hostile room id opens no iframe', iframe_src($html) === NULL, (string)iframe_src($html));
    check('join: hostile room id reports an error', message_of($s) !== '');

    list($html) = request('alice', 'POST', array(), array('action' => 'join', 'join' => str_repeat('a', 65)));
    check('join: room id longer than 64 characters refused', iframe_src($html) === NULL);

    list($html) = request('alice', 'POST', array(), array('action' => 'join', 'join' => 'ISSABEL-abc_DEF-123'));
    check('join: valid room id opens the issabel.video iframe',
        iframe_src($html) === 'https://issabel.video/ISSABEL-abc_DEF-123', (string)iframe_src($html));

    list($html, $s) = request('alice', 'POST', array(), array('action' => 'join', 'join' => 'ISSABEL-abc'), FALSE);
    check('join: without the CSRF token no iframe', iframe_src($html) === NULL);
    check('join: without the CSRF token an error is shown', message_of($s) !== '');

    list($html) = request('alice', 'POST', array(), array('action' => 'join', 'join' => 'ISSABEL-abc', 'meet_csrf' => 'forged'));
    check('join: with a wrong CSRF token no iframe', iframe_src($html) === NULL);

    list($html) = request('alice', 'GET', array(), array());
    check('input page: every form carries the session token',
        substr_count($html, "name='meet_csrf' value='".token()."'") == 2);
    check('input page: no template link for the extension group', strpos($html, 'edittemplate') === FALSE);
});

/* --------------------------------------------------------- invitations */

section('create', function () {
    mail_reset();
    list($html, $s) = request('alice', 'POST', array(),
        array('action' => 'create', 'invite' => 'bob@example.com'), FALSE);
    check('create: without the CSRF token no mail is sent',
        count(sent_messages()) == 0 && count($GLOBALS['phpmailer_sent']) == 0);
    check('create: without the CSRF token no conference starts', iframe_src($html) === NULL);

    mail_reset();
    list($html) = request('alice', 'GET', array(),
        array('action' => 'create', 'invite' => 'bob@example.com', 'meet_csrf' => token()));
    check('create: not a POST request → no mail', count(sent_messages()) == 0 && count($GLOBALS['phpmailer_sent']) == 0);

    mail_reset();
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'create',
        'invite' => "bob@example.com, carol@example.org\nBOB@example.com; <dave@example.net> not-an-address"));
    $roomid = $s->getTemplateVars('roomid');
    check('create: generated room id matches the allowlist',
        is_string($roomid) && preg_match('/^ISSABEL-[A-Za-z0-9]{20}$/D', $roomid) === 1, (string)$roomid);
    check('create: iframe opens the generated room', iframe_src($html) === "https://issabel.video/$roomid");
    $msgs = sent_messages();
    check('create: one message per unique valid recipient through sendmail', count($msgs) == 3, count($msgs).' messages');
    $to = array();
    foreach ($msgs as $m) {
        foreach (parse_message($m)['headers'] as $h) if (strpos($h, 'To: ') === 0) $to[] = $h;
    }
    sort($to);
    check('create: To headers', $to === array('To: <bob@example.com>', 'To: <carol@example.org>', 'To: <dave@example.net>'),
        implode(' | ', $to));
    $p = parse_message($msgs[0]);
    check('create: body has the room link', strpos($p['body'], "https://issabel.video/$roomid") !== FALSE
        && strpos($p['body'], $roomid) !== FALSE);
    check('create: invalid entry reported (escaped)', strpos(message_of($s), 'not-an-address') !== FALSE);

    mail_reset();
    $many = array();
    for ($i = 0; $i < 21; $i++) $many[] = "user$i@example.com";
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'create', 'invite' => implode(',', $many)));
    check('create: more than 20 recipients → nothing sent',
        count(sent_messages()) == 0 && count($GLOBALS['phpmailer_sent']) == 0);
    check('create: more than 20 recipients → error shown', message_of($s) !== '');

    mail_reset();
    $hostile = 'x"><img src=x onerror=alert(1)>@example.com';
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'create', 'invite' => $hostile));
    check('create: reported entries are escaped in the message box', strpos(message_of($s), '<img') === FALSE, message_of($s));
});

/* Any user may send invitations through the PBX mail server: at most
 * MEET_MAX_PER_HOUR recipients per user and hour, counted in the module
 * database (a new session does not reset it). */
section('rate limit', function () {
    $pdo = new PDO('sqlite:'.$GLOBALS['scratch'].'/meet.db');
    $pdo->exec('CREATE TABLE IF NOT EXISTS meet_invitations (user varchar(100), sent_at integer, recipients integer)');
    $pdo->exec('DELETE FROM meet_invitations');
    $batch = array();
    for ($i = 0; $i < 20; $i++) $batch[] = "rl$i@example.com";
    $sent = 0;
    for ($k = 0; $k < 5; $k++) {
        mail_reset();
        request('alice', 'POST', array(), array('action' => 'create', 'invite' => implode(',', $batch)));
        $sent += count(sent_messages());
    }
    check('rate limit: 5 batches of 20 (100 recipients) in one hour are sent', $sent == 100, "sent $sent");
    mail_reset();
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'create', 'invite' => 'one-more@example.com'));
    check('rate limit: the 101st recipient in the hour is refused', count(sent_messages()) == 0
        && strpos(message_of($s), 'invitation') !== FALSE, message_of($s));
    $GLOBALS['acl_users']['dave'] = array(3, 'dave', 'Dave', '103');
    mail_reset();
    request('dave', 'POST', array(), array('action' => 'create', 'invite' => 'other@example.com'));
    check('rate limit: counted per user (another user still sends)', count(sent_messages()) == 1);
    $pdo->exec("UPDATE meet_invitations SET sent_at = sent_at - 3700 WHERE user = 'alice'");
    mail_reset();
    request('alice', 'POST', array(), array('action' => 'create', 'invite' => 'later@example.com'));
    check('rate limit: an hour later the user sends again', count(sent_messages()) == 1);
});

section('header injection', function () {
    // admin's display name carries CR/LF; the subject too
    $pdo = new PDO('sqlite:'.$GLOBALS['scratch'].'/meet.db');
    $st = $pdo->prepare('UPDATE emailconfig SET subject = ? WHERE id = 1');
    $st->execute(array("Meet {ROOMID}\r\nBcc: evil@example.com"));
    $pdo = NULL;

    mail_reset();
    list($html, $s) = request('admin', 'POST', array(), array('action' => 'create',
        'invite' => "bob@example.com\r\nBcc: evil@example.com"));
    $msgs = sent_messages();
    $bad = array();
    $to = array();
    foreach ($msgs as $m) {
        foreach (parse_message($m)['headers'] as $h) {
            if (!preg_match('/^(From|To|Subject|Date|MIME-Version|Content-Type|Content-Transfer-Encoding): /', $h)) $bad[] = $h;
            if (strpos($h, 'To: ') === 0) $to[] = $h;
        }
    }
    sort($to);
    // "Bcc:" is just an invalid entry of the list; evil@ is a separate, visible recipient
    check('header injection: each recipient gets its own message with one To',
        $to === array('To: <bob@example.com>', 'To: <evil@example.com>'), implode(' | ', $to));
    check('header injection: no injected header line', count($msgs) == 2 && count($bad) == 0, implode(' | ', $bad));
    $subject = '';
    foreach ($msgs ? parse_message($msgs[0])['headers'] : array() as $h) if (strpos($h, 'Subject: ') === 0) $subject = $h;
    check('header injection: subject on one line with the room id',
        $subject !== '' && strpos($subject, (string)$s->getTemplateVars('roomid')) !== FALSE, $subject);

    if (!class_exists('MeetMailer')) { check('MeetMailer class exists', FALSE); return; }
    $m = new MeetMailer();
    check('mailer: CR/LF in a recipient refused',
        is_null($m->buildMessage('a@example.com', '', "b@example.com\r\nBcc: c@example.com", 's', 'b')));
    check('mailer: name with quotes and <> refused as address', is_null(MeetMailer::cleanAddress('"x" <b@example.com>')));
    $msg = $m->buildMessage('a@example.com', 'Ñandú', 'b@example.com', 'Reunión', '<p>x</p>');
    check('mailer: non-ASCII sender name and subject RFC 2047 encoded',
        is_string($msg) && strpos($msg, '=?UTF-8?') !== FALSE && strpos($msg, 'Reunión') === FALSE);
    $m->sendmail = array('/bin/sh', '-c', 'cat >/dev/null; exit 75');
    check('mailer: a failing sendmail returns false', $m->send('a@example.com', '', 'b@example.com', 's', 'b') === FALSE);
    check('mailer: sender of a single-label host gets .localdomain', meetMailSender('issabel') === 'noreply@issabel.localdomain');
    check('mailer: bad host name falls back to localhost', meetMailSender("a b\n") === 'noreply@localhost.localdomain');
});

section('unknown ACL user', function () {
    mail_reset();
    list($html, $s) = request('ghost', 'POST', array(), array('action' => 'create', 'invite' => 'bob@example.com'));
    check('unknown ACL user: invitation still sent (no undefined exception)', count(sent_messages()) == 1);
});

/* ------------------------------------------------------------ template */

section('template', function () {
    $before = db_template();
    list($html, $s) = request('alice', 'POST', array(), array('action' => 'savetemplate',
        'emailsubject' => 'Hacked', 'emailcontent' => '<a href="http://evil.example">x</a>'));
    check('template: extension group cannot save', db_template() === $before, json_encode(db_template()));
    check('template: extension group gets an error', message_of($s) !== '');

    list($html) = request('alice', 'GET', array('edittemplate' => '1'));
    check('template: extension group cannot open the editor', strpos($html, "name='emailcontent'") === FALSE);

    list($html) = request('admin', 'POST', array(), array('action' => 'savetemplate',
        'emailsubject' => "O'Brien \"meet\"", 'emailcontent' => "</textarea><script>alert(1)</script>{LINK}"), FALSE);
    check('template: admin without the CSRF token cannot save', db_template() === $before);

    list($html) = request('admin', 'POST', array(), array('action' => 'savetemplate',
        'emailsubject' => "O'Brien \"meet\"", 'emailcontent' => "</textarea><script>alert(1)</script>{LINK}"));
    $t = db_template();
    check('template: admin saves quotes verbatim (prepared statement)',
        $t['subject'] === "O'Brien \"meet\"" && $t['content'] === "</textarea><script>alert(1)</script>{LINK}", json_encode($t));

    list($html) = request('admin', 'GET', array('edittemplate' => '1'));
    check('template: admin opens the editor', strpos($html, "name='emailcontent'") !== FALSE);
    check('template: content escaped inside the textarea',
        strpos($html, '<script>alert(1)') === FALSE && strpos($html, '&lt;/textarea&gt;') !== FALSE);
    check('template: subject escaped in the value attribute', strpos($html, "value='O'Brien") === FALSE);

    // the editor form posts back to ?edittemplate=1: Cancel and a successful
    // save return to the input view (baseline behaviour)
    list($html) = request('admin', 'POST', array('edittemplate' => '1'),
        array('action' => 'savetemplate', 'cancel' => 'Cancel'));
    check('template: Cancel returns to the input view', strpos($html, "name='emailcontent'") === FALSE
        && substr_count($html, "name='meet_csrf'") == 2);
    list($html) = request('admin', 'POST', array('edittemplate' => '1'),
        array('action' => 'savetemplate', 'emailsubject' => 'Meet', 'emailcontent' => 'Join {LINK}'));
    check('template: successful save returns to the input view', strpos($html, "name='emailcontent'") === FALSE
        && substr_count($html, "name='meet_csrf'") == 2);
});

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
