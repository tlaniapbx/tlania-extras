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
# shellcheck disable=SC2016  # check() evalúa el texto de su condición más tarde, con eval
# Tlania Meet se retiró de esta versión (falla EXT-001: abría las salas en servidores públicos de
# terceros). Verifica sobre las fuentes que el módulo ya no existe, que nada lo instala ni registra su
# menú y que ningún archivo apunta a esos servidores. Las excepciones son las pruebas que buscan esos
# nombres (esta y tests/packaging_test.sh), el historial de debian/changelog y tests/no_issabel/keep.txt
# (lo genera tlania-rename y es igual en todos los repositorios).
# Uso: bash tests/no_meet_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
cd "$top" || exit 2
self=tests/no_meet_test.sh
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }

files() {
    if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then git ls-files; else
        find . -path ./.git -prune -o -path ./ci-out -prune -o -type f -printf '%P\n'; fi
}
public_refs() {
    files | grep -vxE "$self|tests/packaging_test\.sh|debian/changelog|tests/no_issabel/keep\.txt" \
        | while IFS= read -r f; do [ -f "$f" ] && grep -HnIiE 'issabel\.video|mirotalk' -- "$f"; done
}

check "no modules/meet directory in the source tree" '[ ! -e modules/meet ]'
check "no tracked file under modules/meet" '! files | grep -q "^modules/meet/"'
check "debian/*.install installs nothing from modules/meet" '! grep -qs "modules/meet" debian/*.install'
check "no menu.xml registers the meet menu" '! grep -qsE "menuid=\"meet\"" menu.xml'
check "module.conf retires meet and extras on every apply (menu_obsolete)" \
    'grep -E "^menu_obsolete=" module.conf | grep -qw meet && grep -E "^menu_obsolete=" module.conf | grep -qw extras'
check "no file references the public servers (issabel.video, MiroTalk)" '[ -z "$(public_refs)" ]'
[ -z "$(public_refs)" ] || public_refs | sed 's/^/  /'
echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
