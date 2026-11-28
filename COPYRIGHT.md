# Copyright and authorship: tlania-extras

This file records who holds the copyright in this repository. It is factual and short; it is not
legal advice and it is not a certification of legal compliance. Rules: `docs/legal/COPYRIGHT-POLICY.md`
in tlania-distro. Original notices are never removed or replaced.

## Holders per component

| Component | Holder | Basis |
|---|---|---|
| Original module code and setup files (`modules/`, `setup/`) | Palosanto Solutions S.A. (Elastix heritage); Issabel Foundation and contributors | Original notices kept verbatim in the file headers: 2006 (Palosanto Solutions S.A.), 2017 and 2019 (Issabel Foundation) |
| Tlania modifications | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | `Modifications Copyright (C) 2026` lines, added only to the 4 files with verified Tlania changes (the Meet module (`modules/meet`)) |
| Debian packaging, CI, tests, documentation (`debian/`, `.github/`, `tests/`, `docs/`) | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Written for Tlania (git history); license pending owner decision |
| UI images and help screenshots | Issabel Foundation and contributors (heritage); per-file origin unverified | `media-inventory.csv` in tlania-distro; NOASSERTION |

## Vendored third-party components

Each keeps its own copyright and license (see `THIRD_PARTY.md`).

| Component | Holder | License | Path |
|---|---|---|---|
| jQuery TE 1.4.0 | Fatih Koca | JS GPL-2.0-or-later (own notice); CSS MIT (own notice) | `modules/meet/themes/default/js/jquery-te-1.4.0.min.js; css/jquery-te-1.4.0.css` |

## Original and modified code

- Files that carry an Elastix/Issabel header keep it verbatim. 18 files carry the notice "subject to the General Public License (GPL) Version 2" (no later-version clause); per decision S19 that text decides the identifier (`GPL-2.0-only`).
- Files that were modified for Tlania additionally carry the Tlania modification block and SPDX tags added by `tools/license-audit`.
- Files without any license statement are mapped in `REUSE.toml` to `LicenseRef-Tlania-Unresolved`; no license is assigned to them by this file.
- `LICENSE` is the text of the GPL version 2 (June 1991).

## Pending (see tlania-distro `reports/license-audit/unresolved-licenses.csv`)

- Files without a header, including Tlania-written files: license to be decided by the owner (a GPL-3.0-or-later choice is not available inside a GPL-2.0-only combined work).
- Non-standard header wording ("subject to the General Public License (GPL) Version 2") needs legal review to confirm it means GPL-2.0-only.
- Images: origin and license per file unverified.
