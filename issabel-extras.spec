%define modname extras

Summary: Issabel Extras
Name: issabel-extras
Version: 5.0.0
Release: 4
License: GPL
Group:   Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
BuildArch: noarch

# %%post: issabel-menumerge; %%preun: issabel-menuremove
Requires(post): issabel-framework >= 5.0.0-7
Requires(preun): issabel-framework >= 5.0.0-7
# Smarty 5 (escape modifier), paloDB over PDO, PHP 8.5 framework
Requires: issabel-framework >= 5.0.0-7
# meet.db in SQLite (paloDB over PDO)
Requires: php-pdo
# RFC 2047 headers in the invitation mails (a base64 fallback exists)
Recommends: php-mbstring
# invitation mails go through /usr/sbin/sendmail -t -i (no PHPMailer)
Recommends: postfix

%description
Issabel Extras: Issabel Meet, video conferences on the hosted
https://issabel.video service (third party) with email invitations.

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Web module
mkdir -p %{buildroot}/var/www/html/modules/
mv modules/meet %{buildroot}/var/www/html/modules/

# Data the %%post scriptlet needs (menu.xml)
mkdir -p    %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv menu.xml %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

%post
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"

# Add the module to Issabel menus (meet.db is created by the module itself).
issabel-menumerge "$pathModule/menu.xml"

%clean
rm -rf %{buildroot}

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete Extras menus"
  issabel-menuremove "%{modname}"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/meet
/usr/share/issabel/module_installer/%{name}-%{version}-%{release}

%changelog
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
