#!/bin/bash
# Comprobaciones estáticas de empaquetado y fuentes de issabel-extras (Issabel Meet) en EL10
# (AlmaLinux 10, dnf, PHP 8.5).
# Uso: bash tests/packaging_test.sh   (desde cualquier lugar; termina con 1 ante cualquier FAIL)
#        EXTRAS_REPO=<otra copia> bash tests/packaging_test.sh
set -u

REPO=${EXTRAS_REPO:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}
SPEC=$REPO/issabel-extras.spec
MEET=$REPO/modules/meet

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "description" command...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "description" command...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec sin %changelog (el historial puede mencionar cosas eliminadas).
BODY=$(sed '/^%changelog/,$d' "$SPEC")
# Solo scriptlets (%pre, %post, %preun, ...), hasta %files.
SCRIPTS=$(sed -n '/^%\(pre\|post\|preun\|postun\)\b/,/^%files/p' "$SPEC")
# Solo la sección %files.
FILES=$(sed -n '/^%files/,/^%changelog/p' "$SPEC")

# --- spec: dependencias ---
refute "spec: no php-PHPMailer (not packaged for EL10)" grep -Eiq '^Requires(\([a-z,]+\))?:.*PHPMailer' <<<"$BODY"
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' <<<"$BODY"
check "spec: requires issabel-framework >= 5.0.0-7" \
    grep -Eq '^Requires:[[:space:]]*issabel-framework[[:space:]]*>=[[:space:]]*5\.0\.0-7' <<<"$BODY"
check "spec: %post requires issabel-framework (menumerge)" \
    grep -Eq '^Requires\(post\):[[:space:]]*issabel-framework' <<<"$BODY"
check "spec: %preun requires issabel-framework (menuremove)" \
    grep -Eq '^Requires\(preun\):[[:space:]]*issabel-framework' <<<"$BODY"
check "spec: requires php-pdo (meet.db)" grep -Eq '^Requires:[[:space:]]*php-pdo' <<<"$BODY"
check "spec: a sendmail provider is recommended" grep -Eq '^Recommends:[[:space:]]*postfix' <<<"$BODY"
refute "spec: no BuildRoot tag" grep -Eq '^BuildRoot:' <<<"$BODY"

# --- spec: scriptlets ---
refute "spec: no /tmp/ paths" grep -q '/tmp/' <<<"$BODY"
refute "spec: no /tmp/new_module" grep -q 'new_module' <<<"$BODY"
refute "spec: no installer.php run as root" grep -q 'installer\.php' <<<"$SCRIPTS"
refute "spec: no backtick command substitution in scriptlets" grep -q '`' <<<"$SCRIPTS"
refute "spec: no chown in scriptlets" grep -Eq '(^|[[:space:]])chown[[:space:]]' <<<"$SCRIPTS"
refute "spec: no unescaped rpm query tags in scriptlets" grep -Eq "[^%]%\{(VERSION|RELEASE|NAME)\}" <<<"$SCRIPTS"
check "spec: %post runs issabel-menumerge on menu.xml" grep -Eq 'issabel-menumerge "\$pathModule/menu.xml"' <<<"$SCRIPTS"
check "spec: %preun removes the menus only on erase" grep -Eq 'issabel-menuremove "%\{modname\}"' <<<"$SCRIPTS"
check "spec: Release 5.1 (bridge)" grep -Eq '^Release:[[:space:]]*5\.1$' "$SPEC"
check "spec: changelog entry for 5.0.0-2" grep -Eq '^\* .* - 5\.0\.0-2$' "$SPEC"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: no module_installer/* glob" grep -Eq '^/usr/share/issabel/module_installer/\*' <<<"$FILES"
check "%files: owns the meet module" grep -Eq '^/var/www/html/modules/meet$' <<<"$FILES"
check "%files: owns its module_installer directory only" \
    grep -Eq '^/usr/share/issabel/module_installer/%\{name\}-%\{version\}-%\{release\}$' <<<"$FILES"
refute "setup: no installer.php left" test -e "$REPO/setup/installer.php"

# --- menu.xml ---
check "menu.xml: well-formed" php -r 'exit(simplexml_load_file($argv[1]) === false ? 1 : 0);' "$REPO/menu.xml"

# --- fuentes del módulo ---
refute "module: no PHPMailer" grep -rEiq "phpmailer/|new PHPMailer" "$REPO/modules"
refute "module: no shell execution (exec, system, passthru, shell_exec, popen)" \
    grep -rEq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen)[[:space:]]*\(' --include=*.php "$REPO/modules"
refute "module: no backtick operator" grep -rq '`' --include=*.php "$REPO/modules"
refute "module: no undefined FailedEventUpdateException" grep -rq 'FailedEventUpdateException' "$REPO/modules"
refute "module: no rand() for room ids" grep -rEq '(^|[^_a-z])rand\(' --include=*.php "$REPO/modules"
refute "module: no SQL built by string interpolation" grep -rEq "VALUES \('[^?]*\\\$" --include=*.php "$REPO/modules"
check "template: iframe src escaped" grep -Fq 'src="https://issabel.video/{$roomid|escape:' "$MEET/themes/default/new.tpl"
check "template: CSRF field in every form" \
    test "$(grep -c "name='meet_csrf'" "$MEET/themes/default/new.tpl")" -eq 3
check "template: email content escaped in the textarea" grep -Fq "{\$emailcontent|escape:'html'}" "$MEET/themes/default/new.tpl"

for f in $(find "$REPO/modules" "$REPO/setup" "$REPO/tests" -name '*.php' -o -name '*.lang' 2>/dev/null); do
    check "php -l ${f#"$REPO"/}" php -l "$f"
done
if command -v node >/dev/null 2>&1; then
    check "node --check modules/meet/themes/default/js/javascript.js" node --check "$MEET/themes/default/js/javascript.js"
fi

if [ "$fails" -eq 0 ]; then echo "ALL PASS"; else echo "$fails FAILED"; fi
[ "$fails" -eq 0 ]
