%global app_name proxyfusion
%global install_root /opt/proxyfusion
%global web_user nginx
%global app_user proxyfusion

Name:           %{app_name}
Version:        1.0.0
Release:        1%{?dist}
Summary:        Lightweight ProxySQL administration GUI

License:        MIT
URL:            https://github.com/example/proxyfusion
Source0:        %{name}-%{version}.tar.gz
BuildArch:      noarch

Requires:       nginx
Requires:       php >= 8.3
Requires:       php-fpm >= 8.3
Requires:       php-pdo
Requires:       php-mysqlnd
Requires:       php-json
Requires:       php-mbstring
Requires:       php-xml
Requires:       php-sqlite3
Requires:       php-ldap
Requires:       logrotate
Requires:       policycoreutils-python-utils
Requires(pre):  shadow-utils
Requires(post): systemd
Requires(preun): systemd
Requires(postun): systemd

%description
ProxyFusion is a lightweight web-based administration interface for ProxySQL.
It provides dashboard metrics, mysql_users management, and runtime/disk
configuration actions via the ProxySQL Admin Interface (port 6032).

%prep
%setup -q

%build
# No build step — plain PHP application

%install
rm -rf %{buildroot}
mkdir -p %{buildroot}%{install_root}
cp -a app assets composer.json config docs install public rpm scripts storage systemd LICENSE \
    %{buildroot}%{install_root}/

mkdir -p %{buildroot}%{install_root}/storage/sessions
touch %{buildroot}%{install_root}/storage/sessions/.gitkeep

install -d %{buildroot}/etc/nginx/conf.d
install -m 0644 rpm/proxyfusion.nginx.conf %{buildroot}/etc/nginx/conf.d/proxyfusion.conf

install -d %{buildroot}/etc/php-fpm.d
install -m 0644 rpm/proxyfusion.php-fpm.conf %{buildroot}/etc/php-fpm.d/proxyfusion.conf

install -d %{buildroot}/etc/systemd/system
install -m 0644 systemd/proxyfusion-perms.service %{buildroot}/etc/systemd/system/

install -d %{buildroot}/usr/lib/systemd/system
install -m 0644 rpm/proxyfusion.service %{buildroot}/usr/lib/systemd/system/proxyfusion.service

install -d %{buildroot}/etc/logrotate.d
install -m 0644 rpm/proxyfusion.logrotate %{buildroot}/etc/logrotate.d/proxyfusion

%pre
getent group %{web_user} >/dev/null || groupadd -r %{web_user}
getent group %{app_user} >/dev/null || groupadd -r %{app_user}
getent passwd %{app_user} >/dev/null || \
    useradd -r -d %{install_root} -s /sbin/nologin -g %{app_user} %{app_user}

%post
mkdir -p %{install_root}/storage/sessions %{install_root}/config
mkdir -p /var/log/proxyfusion
mkdir -p /var/backups/proxyfusion/config
for log_name in error access change install; do
    touch /var/log/proxyfusion/${log_name}.log
done
chown -R %{app_user}:%{web_user} %{install_root}/storage
chown -R %{app_user}:%{app_user} %{install_root}/config
chown -R %{app_user}:%{web_user} /var/log/proxyfusion
chown -R %{app_user}:%{web_user} /var/backups/proxyfusion
chmod 0750 %{install_root}/storage %{install_root}/storage/sessions
chmod 0750 /var/log/proxyfusion
chmod 0750 /var/backups/proxyfusion /var/backups/proxyfusion/config
chmod 0640 /var/log/proxyfusion/*.log
chown root:%{web_user} %{install_root}
chmod 0750 %{install_root}
chown -R root:%{web_user} %{install_root}/app %{install_root}/assets %{install_root}/public
chmod -R u=rwX,g=rX,o= %{install_root}/app %{install_root}/assets %{install_root}/public
chmod 0750 %{install_root}/config
chown -R root:%{web_user} %{install_root}/install %{install_root}/scripts
chmod 0750 %{install_root}/install %{install_root}/scripts
chmod 0750 %{install_root}/install/*.sh %{install_root}/scripts/*.sh 2>/dev/null || true

if [ ! -f %{install_root}/config/config.php ]; then
    cp %{install_root}/config/config.php.example %{install_root}/config/config.php
    chmod 0640 %{install_root}/config/config.php
    chown %{app_user}:%{app_user} %{install_root}/config/config.php
fi
chmod 0640 %{install_root}/storage/*.sqlite 2>/dev/null || true

if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce)" != "Disabled" ]; then
    semanage fcontext -a -t httpd_sys_content_t "%{install_root}(/.*)?" 2>/dev/null || true
    semanage fcontext -a -t httpd_sys_rw_content_t "%{install_root}/storage(/.*)?" 2>/dev/null || true
    semanage fcontext -a -t httpd_sys_rw_content_t "%{install_root}/config(/.*)?" 2>/dev/null || true
    semanage fcontext -a -t httpd_log_t "/var/log/proxyfusion(/.*)?" 2>/dev/null || true
    semanage port -a -t mysqld_port_t -p tcp 6032 2>/dev/null || semanage port -m -t mysqld_port_t -p tcp 6032 >/dev/null 2>&1 || true
    restorecon -Rv %{install_root} >/dev/null 2>&1 || true
    restorecon -Rv /var/log/proxyfusion >/dev/null 2>&1 || true
    setsebool -P httpd_can_network_connect_db 1 >/dev/null 2>&1 || true
    setsebool -P httpd_can_network_connect 1 >/dev/null 2>&1 || true
fi

if command -v runuser >/dev/null 2>&1; then
    runuser -u %{app_user} -g %{web_user} -- test -r %{install_root}/app/bootstrap.php
fi

if systemctl is-active firewalld >/dev/null 2>&1; then
    firewall-cmd --permanent --add-rich-rule="rule family=ipv4 source address=10.0.0.0/8 port protocol=tcp port=80 accept" >/dev/null 2>&1 || true
    firewall-cmd --permanent --add-rich-rule="rule family=ipv4 source address=172.16.0.0/12 port protocol=tcp port=80 accept" >/dev/null 2>&1 || true
    firewall-cmd --permanent --add-rich-rule="rule family=ipv4 source address=192.168.0.0/16 port protocol=tcp port=80 accept" >/dev/null 2>&1 || true
    firewall-cmd --reload >/dev/null 2>&1 || true
fi

%systemd_post proxyfusion.service proxyfusion-perms.service
systemctl restart php-fpm nginx >/dev/null 2>&1 || true

%preun
%systemd_preun proxyfusion.service proxyfusion-perms.service

%postun
%systemd_postun_with_restart proxyfusion.service proxyfusion-perms.service

%files
%defattr(-,root,root,-)
%doc docs/README.md
%{install_root}/LICENSE
%{install_root}/app
%{install_root}/assets
%{install_root}/composer.json
%{install_root}/config
%{install_root}/docs
%{install_root}/install
%{install_root}/public
%{install_root}/rpm
%{install_root}/scripts
%{install_root}/storage
%{install_root}/systemd
%config(noreplace) /etc/nginx/conf.d/proxyfusion.conf
%config(noreplace) /etc/php-fpm.d/proxyfusion.conf
%config(noreplace) /etc/logrotate.d/proxyfusion
/etc/systemd/system/proxyfusion-perms.service
/usr/lib/systemd/system/proxyfusion.service

%changelog
* Wed May 27 2026 ProxyFusion Team <admin@example.com> - 1.0.0-1
- Initial release
