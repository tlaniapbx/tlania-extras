%define modname extras

Summary: Tlania Extras
Name: tlania-extras
Version: 5.0.0
Release: 6
License: GPL-2.0-only
Group:   Applications/System
Source0: tlania-%{modname}-%{version}.tar.gz
BuildArch: noarch

# %%post: tlania-menumerge; %%preun: tlania-menuremove
Requires(post): tlania-framework >= 5.0.0-7
Requires(preun): tlania-framework >= 5.0.0-7
# Smarty 5 (modificador escape), paloDB sobre PDO, framework PHP 8.5
Requires: tlania-framework >= 5.0.0-7
# meet.db en SQLite (paloDB sobre PDO)
Requires: php-pdo
# cabeceras RFC 2047 en los correos de invitación (existe un respaldo base64)
Recommends: php-mbstring
# los correos de invitación pasan por /usr/sbin/sendmail -t -i (sin PHPMailer)
Recommends: postfix

# D5: upgrade path from the package of the old name (same version line)
Obsoletes: issabel-extras < %{version}-%{release}
Provides: issabel-extras = %{version}-%{release}

%description
Tlania Extras: Tlania Meet, video conferences on the hosted
https://issabel.video service (third party) with email invitations.

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Módulo web
mkdir -p %{buildroot}/var/www/html/modules/
mv modules/meet %{buildroot}/var/www/html/modules/

# Datos que necesita el scriptlet %%post (menu.xml)
mkdir -p    %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/
mv menu.xml %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/

%post
pathModule="/usr/share/tlania/module_installer/%{name}-%{version}-%{release}"

# Agregar el módulo a los menús de Tlania (meet.db la crea el propio módulo).
tlania-menumerge "$pathModule/menu.xml"

%clean
rm -rf %{buildroot}

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete Extras menus"
  tlania-menuremove "%{modname}"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/meet
/usr/share/tlania/module_installer/%{name}-%{version}-%{release}

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- Renamed from issabel-extras; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-5
- License tag in SPDX form (GPL-2.0-only), matching the license texts and source headers (license text file added).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-4
- Meet: at most 100 invitation recipients per user and hour (counted in the
  module database); any user could mail without limit through the PBX.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-3
- jQuery 3: meet jQuery-TE binds with .on() instead of .click()/.hover()
  (no jquery-migrate warning).

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-2
- Port to AlmaLinux 10 and PHP 8.5: no php-PHPMailer (invitations through
  sendmail -t -i with RFC 2047 headers), no /tmp/new_module copy nor
  root-run installer, %files owns only the meet module and its
  module_installer directory (not /var/www/html/*).
- Security: CSRF token and POST on every action, room id allowlisted
  before it reaches the issabel.video iframe, escaped template output,
  email template editable by administrators only, at most 20 invitation
  recipients per request, recipients validated (no header injection),
  meet.db accessed with prepared statements, undefined
  FailedEventUpdateException removed.
