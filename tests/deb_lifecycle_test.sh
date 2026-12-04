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
# Ciclo de vida de dpkg del paquete de transición tlania-extras (Tlania Meet se retiró, EXT-001) sobre el
# tlania-framework que .github/ci/deb13.sh instaló. Primero simula una central con la versión anterior:
# un .deb 5.0.0.10 hecho aquí con dpkg-deb, con el módulo en /var/www/html/modules/meet y el menú
# Extras → Tlania Meet; la actualización al paquete construido debe borrar los archivos y las filas de menú
# y conservar meet.db. Después: remove, reinstalación ("update", nunca "install") y purge, que elimina meet.db
# y el registro del módulo. Se ejecuta como root (.github/ci/asroot) con el paquete construido en
# $TLANIA_DEB_DIR y lo deja instalado de nuevo.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/deb_lifecycle_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-extras
STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log; MEETDB=/var/www/db/meet.db
MODDIR=/var/www/html/modules/meet; INST=/usr/share/tlania/module_installer/$P
[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version)
deb=${TLANIA_DEB_DIR:-}/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $deb (TLANIA_DEB_DIR)"; finish; }
T=$(mktemp -d)
status() { dpkg-query -W -f='${db:Status-Status}' "$P" 2>/dev/null; }
cleanup() { [ "$(status)" = installed ] && [ "$(dpkg-query -W -f='${Version}' $P)" = "$ver" ] || dpkg -i "$deb" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

# tlania-menuremove necesita las tablas de perfiles de tlania-system (no instalado aquí)
if [ -z "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
menu() { sqlite3 /var/www/db/menu.db "select count(*) from menu where id='$1'"; }
nomenu() { [ "$(menu extras)" = 0 ] && [ "$(menu meet)" = 0 ]; }
lastlog() { grep " $P " "$LOG" | tail -1; }
seeded() { [ "$(runuser -u asterisk -- sqlite3 "$MEETDB" "select v from lifecycle_probe where id=1" 2>/dev/null)" = "user data" ]; }

# --- versión anterior con Meet (5.0.0.10): módulo y menú, como la publicada -------------------------
O=$T/old; mkdir -p "$O/DEBIAN" "$O$MODDIR" "$O$INST"
printf 'Package: %s\nVersion: 5.0.0.10\nArchitecture: all\nMaintainer: CI <ci@localhost>\nDepends: tlania-framework\nDescription: CI stand-in of the last version with Tlania Meet\n' "$P" > "$O/DEBIAN/control"
printf '<?php\n' > "$O$MODDIR/index.php"
cat > "$O$INST/menu.xml" <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<module>
  <menulist>
    <menuitem menuid="extras" desc="Extras" parent="" module="no" link="" order="9"></menuitem>
    <menuitem menuid="meet" desc="Tlania Meet" parent="extras" module="yes" link="" order="1">
      <permissions><group id="1" name="administrator" desc="total access"></group></permissions>
    </menuitem>
  </menulist>
</module>
XML
printf 'menu_remove=extras\nmenu_obsolete=\ninstaller=none\ndb=\n' > "$O$INST/module.conf"
dpkg-deb --root-owner-group --build "$O" "$T/old.deb" >/dev/null 2>&1
dpkg --purge $P >/dev/null 2>&1
dpkg -i "$T/old.deb" > "$T/out" 2>&1; rc=$?
check "old version 5.0.0.10 installed with its Meet menu and files" \
    '[ "$rc" = 0 ] && [ "$(menu extras)" = 1 ] && [ "$(menu meet)" = 1 ] && [ -f "$MODDIR/index.php" ]' || cat "$T/out"
runuser -u asterisk -- sqlite3 "$MEETDB" "CREATE TABLE IF NOT EXISTS lifecycle_probe (id INTEGER PRIMARY KEY, v TEXT); INSERT OR REPLACE INTO lifecycle_probe VALUES (1, 'user data');"
check "seeded a row in meet.db" 'seeded'

# --- actualización al paquete construido (EXT-001) -----------------------------------------------
dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "upgrade: dpkg succeeds" '[ "$rc" = 0 ]'
check "upgrade: the pass logged update" 'lastlog | grep -q "$P update ok"'
check "upgrade: menu rows extras and meet gone" 'nomenu'
check "upgrade: module files under $MODDIR gone" '[ ! -e "$MODDIR" ]'
check "upgrade: no menu.xml left in the installer directory" '[ ! -e "$INST/menu.xml" ] && [ -f "$INST/module.conf" ]'
check "upgrade: meet.db and its data kept" 'seeded'
check "module record = installed version" '[ "$(cat "$STATE/$P.version")" = "$ver" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check >/dev/null'

dpkg -r $P > "$T/out" 2>&1; rc=$?
check "remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "remove: the pass logged removed" 'lastlog | grep -q "$P removed ok"'
check "remove: no menu rows" 'nomenu'
check "remove: meet.db and its data kept" 'seeded'
check "remove: record kept with state removed" '[ -e "$STATE/$P.version" ] && [ -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "reinstall after remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "reinstall after remove: update, never install" 'lastlog | grep -q "$P update ok"'
check "reinstall after remove: no menu rows, data intact" 'nomenu && seeded && [ ! -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1
n=$(grep -c " $P " "$LOG")
dpkg -i "$deb" > "$T/out" 2>&1
check "reinstall of the same version runs no tool" '[ "$(grep -c " $P " "$LOG")" = "$n" ] || lastlog | grep -q "$P current"'

dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge: dpkg succeeds" '[ "$rc" = 0 ]'
check "purge: meet.db deleted" '[ ! -e "$MEETDB" ]'
check "purge: record and request gone" '[ -z "$(ls "$STATE" | grep "^$P\.")" ]'
check "purge: no menu rows" 'nomenu'
check "purge: nothing of the package left on disk" '[ ! -e "$MODDIR" ] && [ ! -e "$INST" ]'

# seguridad de root: meet.db reside en un directorio propiedad del usuario web; un enlace plantado con el nombre
# meet.db debe eliminarse como nombre, nunca seguirse como root al purgar
dpkg -i "$deb" > "$T/out" 2>&1
install -m 0600 /dev/null "$T/victim"; echo keep > "$T/victim"
runuser -u asterisk -- rm -f "$MEETDB"; ln -s "$T/victim" "$MEETDB"; chown -h asterisk:asterisk "$MEETDB"
dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge with a planted meet.db link: dpkg succeeds, link gone, target untouched" \
    '[ "$rc" = 0 ] && [ ! -L "$MEETDB" ] && [ "$(cat "$T/victim")" = keep ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "fresh install: install action, no menu rows, no module files" \
    '[ "$rc" = 0 ] && lastlog | grep -q "$P install ok" && nomenu && [ ! -e "$MODDIR" ]'
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
