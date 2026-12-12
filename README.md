<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-horizontal-fondo-oscuro-640.png">
    <img src="docs/images/logo-horizontal-640.png" alt="Logotipo de Tlania PBX: emblema de la T con greca y el nombre TLANIA PBX" width="420">
  </picture>
</p>

<h1 align="center">Extras de Tlania</h1>

<p align="center">
  <strong>Paquete de transición: retira Tlania Meet de la consola web.</strong><br>
  Parte de <strong>Tlania</strong> · Basado en <strong>Issabel 5</strong> · Software libre<br>
  <strong>Versión 0.1.0-beta.2 (beta)</strong>
</p>

> **Versión beta.** Tlania funciona de punta a punta y las funciones de la versión 0.1.0 ya están
> definidas, pero sigue en pruebas y corrección de errores: todavía puede cambiar y tener errores.
> Recomendamos probarla en equipos de prueba y no en una central que esté dando servicio. Los
> comentarios y reportes de errores son bienvenidos.

<p align="center">
  <img src="docs/images/greca_escalonada_piramide.png" alt="" width="820">
</p>

## ¿Qué es?

**Extras** agregaba funciones complementarias a la consola web; su único módulo era
**Tlania Meet** (videoconferencias). Tlania Meet se retiró de esta versión: abría las salas en
servidores públicos de terceros, fuera del control de la central (falla EXT-001).

## ¿Qué hace ahora?

Este paquete ya no instala ningún módulo. Al actualizar una central que tenía Tlania Meet:

- **Quita el menú** Extras → Tlania Meet de la consola web.
- **Borra los archivos** del módulo (`/var/www/html/modules/meet`).
- **Conserva los datos** (`/var/www/db/meet.db`) hasta que se purga el paquete.

Una instalación nueva de Tlania no lo instala. Se puede quitar sin riesgo
(`apt purge tlania-extras`).

## Cómo obtenerlo

Las centrales que ya lo tenían reciben esta versión con las actualizaciones del sistema; no hace
falta hacer nada más. Las instrucciones, descargas y el manual del usuario de Tlania están en
[tlania-distro](https://github.com/tlaniapbx/tlania-distro).

## Sobre qué funciona

Tlania usa una base moderna y con soporte a largo plazo: **Debian 13**, **Asterisk 24 LTS**,
**PHP 8.4** y **MariaDB**.

Tlania sigue [Versionado Semántico](https://semver.org/lang/es/): la versión actual es una
versión beta y **1.0.0** será la primera versión estable. Los detalles están en el README de
[tlania-distro](https://github.com/tlaniapbx/tlania-distro#versiones).

## Basado en Issabel 5

Este componente continúa el trabajo de **Issabel 5**. Se conservan las licencias y los avisos
de autoría del software original; el proyecto se renovó para una plataforma actual y lleva
ahora el nombre de Tlania.

## El proyecto Tlania

Extras de Tlania es una de las piezas del proyecto, que vive en
[github.com/tlaniapbx](https://github.com/tlaniapbx): la consola web
([tlaniaPBX](https://github.com/tlaniapbx/tlaniaPBX)), los módulos (reportes, seguridad, correo,
sistema y más), el motor de telefonía, las voces de Tania y la distribución completa con su
instalador y su manual ([tlania-distro](https://github.com/tlaniapbx/tlania-distro)).

**Para desarrolladores:** la guía para contribuir está en [CONTRIBUTING.md](CONTRIBUTING.md).

## Sobre este repositorio

Este repositorio solo empaqueta la transición: contiene `debian/` (control, scripts de instalación y
de purga), `module.conf`, `tests/` y la documentación legal en `docs/legal/`. Ya no incluye ningún módulo de la consola web.

Produce un único paquete Debian, `tlania-extras` (`Architecture: all`), que al actualizarse retira Tlania Meet.

Las pruebas están en `tests/` (`bash tests/<nombre>_test.sh`); la integración continua
(`.github/ci/deb13.sh`) construye el paquete en Debian 13 y las ejecuta todas.

Si encuentra un problema, repórtelo en los Issues de [github.com/tlaniapbx/tlania-extras](https://github.com/tlaniapbx/tlania-extras/issues).

## Licencia

GPL Versión 2 (GPL-2.0-only): es lo que dicen las cabeceras de los archivos ("subject to the General Public License (GPL) Version 2"); ver `NOTICE` y `COPYRIGHT.md`. El texto siguiente es el aviso estándar del apéndice de la GPL, no la cabecera de los archivos de este repositorio:

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

Ver también `LICENSE`, `NOTICE` y las cabeceras de cada archivo.

Los componentes de terceros incluidos conservan su propia licencia; la lista completa, con
sus versiones y licencias, está en `THIRD_PARTY.md`.

Tlania se distribuye con paquetes de Debian 13; Tlania no es Debian ni está respaldada por el
proyecto Debian.

## Aviso sobre terceros

Todos los nombres de productos y empresas son marcas comerciales™ o marcas registradas® de sus
respectivos titulares; su uso no implica afiliación ni respaldo. ASTERISK y DAHDI son marcas
registradas de Digium, Inc.

## Créditos

Tlania está basada en [Issabel 5](https://www.issabel.org/) y es software de código abierto.
Este repositorio conserva las licencias y los avisos de copyright del software original.

Tlania es desarrollada por **Evert Daniel Romero Garrido**
([tlaniapbx@gmail.com](mailto:tlaniapbx@gmail.com)).
