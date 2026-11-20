```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

Extras
----

Extras para Issabel. Contiene el módulo **Issabel Meet** (menú Extras → Issabel Meet): crea una
sala de videoconferencia, envía las invitaciones por correo y muestra la sala dentro de la
interfaz.

### Dependencia de un servicio externo

Las salas se alojan en **https://issabel.video** (basado en [MiroTalk](https://sfu.mirotalk.com/)),
un servicio de terceros que este paquete no instala ni controla. El navegador del usuario carga
la sala en un `iframe` desde ese dominio y los invitados entran por el enlace del correo. Sin
acceso a Internet, o si el servicio deja de estar disponible, el módulo no puede abrir salas.
El identificador de sala viaja en la URL: cualquiera que lo conozca puede entrar.

Modernización (rama `modernization`)
----

Este fork porta el módulo a **AlmaLinux 10 + PHP 8.5 (Remi)**, junto con los forks `framework`,
`firstboot`, `config_helpers`, `issabelPBX`, `pbx` y `system`.

- **Empaquetado:** sin copias en `/tmp/new_module` ni instalador ejecutado como root (el antiguo
  `setup/installer.php` estaba vacío). El `%post` solo registra el menú; `meet.db` la crea el
  propio módulo. El RPM solo es dueño de `/var/www/html/modules/meet` y de su directorio en
  `module_installer` (antes reclamaba `/var/www/html/*`). Requiere
  `issabel-framework >= 5.0.0-7` y `php-pdo`; recomienda `postfix` y `php-mbstring`.
- **Correo:** sin PHPMailer (no está empaquetado para EL10). Las invitaciones salen por
  `/usr/sbin/sendmail -t -i`, lanzado sin shell, con cabeceras RFC 2047, igual que
  `issabel-agenda`. Cada destinatario se valida; se aceptan como máximo 20 por envío
  (`max_recipients` en `configs/default.conf.php`).
- **PHP 8.5:** sin la excepción inexistente `FailedEventUpdateException`, identificadores de sala
  con `random_int()`, consultas a `meet.db` con sentencias preparadas.
- **Seguridad:** todas las acciones van por POST con un token CSRF de sesión; el identificador de
  sala se valida con `^[A-Za-z0-9_-]{1,64}$` antes de llegar al `iframe` (antes había un XSS
  reflejado); la salida de la plantilla se escapa; solo el grupo administrador puede ver y
  guardar la plantilla del correo; los demás grupos solo crean salas, se unen e invitan dentro
  del límite.

**Pruebas:** `php tests/meet_test.php` (usa el checkout de `framework` vecino) y
`bash tests/packaging_test.sh`.


License
----

GPLv2 or Later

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
- Meet: como máximo 100 destinatarios de invitación por usuario y por hora (contados en la base del módulo); antes cualquier usuario podía enviar correos sin límite a través de la central.

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
