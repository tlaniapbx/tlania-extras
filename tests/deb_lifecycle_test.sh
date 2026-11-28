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
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# Installed tlania-extras and its dpkg lifecycle (T15.4c Verify, D25, D40) on the package that
# .github/ci/deb13.sh installed: the tlania-framework pass created the menu rows; remove takes
# the rows out and keeps meet.db; a reinstall runs "update", never "install"; purge deletes
# meet.db and the module record. Runs as root (.github/ci/asroot) with the built package in
# $TLANIA_DEB_DIR and leaves it installed again.
# Usage: TLANIA_DEB_DIR=<dir with the .deb> bash tests/deb_lifecycle_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-extras
STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log; MEETDB=/var/www/db/meet.db
[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version)
deb=${TLANIA_DEB_DIR:-}/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $deb (TLANIA_DEB_DIR)"; finish; }
[ "$(dpkg-query -W -f='${db:Status-Status}' $P 2>/dev/null)" = installed ] \
    || dpkg -i "$deb" >/dev/null 2>&1
T=$(mktemp -d)
status() { dpkg-query -W -f='${db:Status-Status}' "$P" 2>/dev/null; }
cleanup() { [ "$(status)" = installed ] || dpkg -i "$deb" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

# tlania-menuremove needs the profile tables of tlania-system (not installed here; guide 6.4)
if [ -z "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
menu() { sqlite3 /var/www/db/menu.db "select count(*) from menu where id='$1'"; }
lastlog() { grep " $P " "$LOG" | tail -1; }
seeded() { [ "$(runuser -u asterisk -- sqlite3 "$MEETDB" "select v from lifecycle_probe where id=1" 2>/dev/null)" = "user data" ]; }

# installed state
check "installed" '[ "$(status)" = installed ]'
check "menu rows extras and meet present after the framework pass" '[ "$(menu extras)" = 1 ] && [ "$(menu meet)" = 1 ]'
check "module record = installed version" '[ "$(cat "$STATE/$P.version")" = "$ver" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check >/dev/null'
check "module files root-owned and not writable by the web user" '[ "$(stat -c "%U:%G %a" /var/www/html/modules/meet/index.php)" = "root:root 644" ]'

# user data in meet.db (the module creates it as the web user)
runuser -u asterisk -- sqlite3 "$MEETDB" "CREATE TABLE IF NOT EXISTS lifecycle_probe (id INTEGER PRIMARY KEY, v TEXT); INSERT OR REPLACE INTO lifecycle_probe VALUES (1, 'user data');"
check "seeded a row in meet.db" 'seeded'

dpkg -r $P > "$T/out" 2>&1; rc=$?
check "remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "remove: the pass logged removed" 'lastlog | grep -q "$P removed ok"'
check "remove: menu rows gone" '[ "$(menu extras)" = 0 ] && [ "$(menu meet)" = 0 ]'
check "remove: meet.db and its data kept (D40)" 'seeded'
check "remove: record kept with state removed" '[ -e "$STATE/$P.version" ] && [ -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "reinstall after remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "reinstall after remove: update, never install" 'lastlog | grep -q "$P update ok"'
check "reinstall after remove: menu rows back, data intact" '[ "$(menu meet)" = 1 ] && seeded && [ ! -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1
n=$(grep -c " $P " "$LOG")
dpkg -i "$deb" > "$T/out" 2>&1
check "reinstall of the same version runs no tool" '[ "$(grep -c " $P " "$LOG")" = "$n" ] || lastlog | grep -q "$P current"'

dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge: dpkg succeeds" '[ "$rc" = 0 ]'
check "purge: meet.db deleted" '[ ! -e "$MEETDB" ]'
check "purge: record and request gone" '[ -z "$(ls "$STATE" | grep "^$P\.")" ]'
check "purge: menu rows gone" '[ "$(menu extras)" = 0 ] && [ "$(menu meet)" = 0 ]'
check "purge: nothing of the package left on disk" '[ ! -e /var/www/html/modules/meet ] && [ ! -e /usr/share/tlania/module_installer/$P ]'

# root-safety (1): meet.db lives in a directory the web user owns; a planted link named
# meet.db must be removed as a name, never followed by root on purge
dpkg -i "$deb" > "$T/out" 2>&1
install -m 0600 /dev/null "$T/victim"; echo keep > "$T/victim"
runuser -u asterisk -- rm -f "$MEETDB"; ln -s "$T/victim" "$MEETDB"; chown -h asterisk:asterisk "$MEETDB"
dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge with a planted meet.db link: dpkg succeeds, link gone, target untouched" \
    '[ "$rc" = 0 ] && [ ! -L "$MEETDB" ] && [ "$(cat "$T/victim")" = keep ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "install after purge: install action, menu rows present" '[ "$rc" = 0 ] && lastlog | grep -q "$P install ok" && [ "$(menu meet)" = 1 ]'
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
