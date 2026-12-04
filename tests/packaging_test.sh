#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2016,SC2317,SC2034  # check() evalúa el texto de su condición más tarde, con eval (ahí se leen las variables)
# .deb construido de tlania-extras, paquete de transición: Tlania Meet se retiró (EXT-001) y el paquete
# solo instala module.conf, que retira los menús anteriores al actualizar. Las verificaciones leen el
# propio paquete con dpkg-deb. Paquetes: $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh).
# Falla, nunca omite, cuando no está definido.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/packaging_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

check "no setup/installer.php (installer=none)" '[ ! -e "$top/setup/installer.php" ]'
while IFS= read -r f; do
    check "php -l ${f#"$top"/}" 'php -l "$f"'
done < <(find "$top/tests" -name '*.php' | sort)

# --- el paquete construido -------------------------------------------------------------------------
P=tlania-extras
[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
deb=$TLANIA_DEB_DIR/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $(basename "$deb") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$deb" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$deb" "$T/ctl"
has()   { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
field() { dpkg-deb -f "$deb" "$1"; }
inst=/usr/share/tlania/module_installer/$P

# campos de control
check "version continues the RPM line (5.0.0-6 -> 5.0.0.7 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.7'
check "version newer than the last one with Meet (5.0.0.10), so upgrades receive it" 'dpkg --compare-versions "$ver" gt 5.0.0.10'
check "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "Architecture: all" '[ "$(field Architecture)" = all ]'
check "Section: oldlibs (transitional package)" '[ "$(field Section)" = oldlibs ]'
check "Description: transitional package" 'field Description | head -1 | grep -q "^transitional package"'
dep=$(field Depends)
check "Depends: tlania-framework (>= 5.0.0.31) (module trigger that applies menu_obsolete)" 'grep -q "tlania-framework (>= 5.0.0.31)" <<< "$dep"'
check "Depends names only tlania-framework" '[ "$(tr "," "\n" <<< "$dep" | grep -c .)" = 1 ]'
check "no Recommends (no module that sends mail)" '[ -z "$(field Recommends)" ]'

# contenido: solo module.conf
check "installer directory holds module.conf" 'has "$inst/module.conf"'
check "no menu.xml (no menu is registered)" '! has "$inst/menu.xml"'
check "nothing under /var/www (no modules/meet)" '! awk "{print \$3}" "$T/list" | grep -qE "^/var/www(/|\$)"'
check "every file is module.conf or documentation" \
    '! awk "\$1 ~ /^-/ {print \$3}" "$T/list" | grep -vxE "$inst/module.conf|/usr/share/doc/$P/.*" | grep -q .'
check "no file references the public servers (issabel.video, MiroTalk)" \
    '! dpkg-deb --fsys-tarfile "$deb" | tar -xO | grep -aqiE "issabel\.video|mirotalk"'
modconf=$(dpkg-deb --fsys-tarfile "$deb" | tar -xO ".$inst/module.conf")
check "module.conf: menu_obsolete=meet extras (removes the menu on upgrade)" 'grep -qx "menu_obsolete=meet extras" <<< "$modconf"'
check "module.conf: menu_remove=meet extras" 'grep -qx "menu_remove=meet extras" <<< "$modconf"'
check "module.conf: installer=none" 'grep -qx "installer=none" <<< "$modconf"'
check "module.conf: no database" 'grep -qx "db=" <<< "$modconf"'
check "R7: every file root:root in the archive" '! awk "\$2 != \"root/root\"" "$T/list" | grep -q .'
check "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$T/list" | grep -q .'
check "no executable file (module.conf is data)" '! awk "\$1 ~ /^-..x/" "$T/list" | grep -q .'
check "no conffiles" '[ ! -s "$T/ctl/conffiles" ]'
check "no triggers file (a module never declares interest, R5)" '[ ! -e "$T/ctl/triggers" ]'

# scripts de mantenedor: solo la solicitud de purga de postrm
check "no postinst/prerm of its own (debhelper adds none either)" '[ ! -e "$T/ctl/postinst" ] && [ ! -e "$T/ctl/prerm" ]'
for s in preinst postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    check "$s: shellcheck -s sh clean" 'shellcheck -s sh "$T/ctl/$s"'
    check "$s: set -e" 'grep -qx "set -e" "$T/ctl/$s"'
    check "$s: never runs the menu/DB tools (R5)" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)|installer\.php" "$T/ctl/$s"'
done
check "postrm purge files the purge request and activates the trigger" \
    'grep -q "$P.purge" "$T/ctl/postrm" && grep -q "dpkg-trigger --no-await /usr/share/tlania/module_installer" "$T/ctl/postrm"'
check "postrm purge deletes meet.db (left by the retired Meet module)" 'grep -q "rm -f /var/www/db/meet.db" "$T/ctl/postrm"'
check "postrm handles every case of \$1 (R4)" 'grep -qE "remove\|upgrade\|failed-upgrade\|abort-install\|abort-upgrade\|disappear\)" "$T/ctl/postrm"'
finish
