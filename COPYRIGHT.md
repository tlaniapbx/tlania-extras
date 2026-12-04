# Copyright and authorship: tlania-extras

Este documento no constituye asesoría legal ni una certificación de cumplimiento legal. Los datos
provienen de las cabeceras de los archivos, de `NOTICE`, de `THIRD_PARTY.md` y del historial de git;
los valores desconocidos se escriben `NOASSERTION`.

Tlania PBX es un proyecto independiente de código abierto basado en Issabel 5. Los avisos de
copyright originales se conservan sin cambios en cada archivo (el origen de este repositorio está
descrito en `docs/legal/PROVENANCE.md`). El titular del crédito de Tlania es Evert Daniel Romero
Garrido <tlaniapbx@gmail.com>; se registra solo para modificaciones propias verificadas o para
archivos originales, nunca para código de origen externo (*upstream*).

## Titulares por componente

| Componente | Titular | Base |
|---|---|---|
| Empaquetado de Debian, CI, pruebas y documentación (`debian/`, `.github/`, `tests/`, `docs/`, `module.conf`) | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Escritos para Tlania (historial de git); los que llevan etiqueta SPDX son GPL-2.0-or-later y el resto queda pendiente de decisión del propietario |

El código heredado de Issabel (el módulo Meet, `modules/meet`, con sus avisos de Palosanto Solutions
S.A. e Issabel Foundation) se eliminó del repositorio al retirar Tlania Meet de esta versión (falla
EXT-001); su historial conserva esos avisos sin cambios. `tlania-extras` es ahora un paquete de
transición que solo retira el menú y los datos de ese módulo.

## Original y trabajo de Tlania

- El repositorio ya no incluye archivos con encabezado de Elastix/Issabel: todos eran parte del módulo Meet, que se eliminó (EXT-001).
- Los archivos escritos para Tlania llevan su etiqueta SPDX en la cabecera o en un archivo `.license`; los demás se anotan en `REUSE.toml`.
- `LICENSE` es el texto de la GPL versión 2 (junio de 1991).
- Los avisos de copyright, los autores, los titulares y los avisos de licencia originales se conservan sin cambios; no se quitó ni se reemplazó ninguno.
- El crédito de Tlania se añade solo para modificaciones verificadas o archivos originales, nunca para código heredado.
- El texto de la cabecera de cada archivo determina su licencia; las etiquetas de `LICENSE`, `NOTICE`, `README.md` y `debian/copyright` no la sustituyen.
- Los componentes de terceros conservan sus propios titulares y licencias (ver `THIRD_PARTY.md`).

## Componentes de terceros incluidos

Ninguno. La única copia de terceros, jQuery TE 1.4.0, era parte del módulo Meet y se eliminó con él
(ver `THIRD_PARTY.md`); por eso el repositorio ya no incluye el texto de la licencia MIT.

## Archivos sin licencia determinada

Los archivos sin cabecera de licencia se asignan en `REUSE.toml` a `LicenseRef-Tlania-Unresolved`:
la licencia no está determinada y ese marcador no concede ninguna licencia. El registro de casos
pendientes está en `reports/license-audit/unresolved-licenses.csv`, en el repositorio
[tlania-distro](https://github.com/tlaniapbx/tlania-distro).

El logotipo y el arte de `docs/images/` no tienen licencia ni autor documentados: el titular
declarado es Evert Daniel Romero Garrido y la licencia no está determinada.

- Archivos sin cabecera, incluidos los escritos por Tlania: la licencia la decidirá el propietario (no es posible elegir GPL-3.0-or-later dentro de una obra combinada GPL-2.0-only).
- El texto no estándar del encabezado («subject to the General Public License (GPL) Version 2») necesita revisión legal para confirmar que significa GPL-2.0-only.
- Imágenes: el origen y la licencia por archivo no están verificados.

La distribución Tlania deriva de Issabel (Issabel Foundation and contributors), que a su vez deriva
de Elastix (PaloSanto Solutions S.A.); issabelPBX deriva de FreePBX 2.x. El linaje se conserva en
`NOTICE`. El nombre y el logotipo de Tlania, como marca, no están licenciados por la concesión de
derechos de autor.
