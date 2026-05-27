# ProxyFusion

ProxyFusion is an internal ProxySQL administration GUI for AlmaLinux 9. It provides a focused dashboard, ProxySQL user management, whitelisted LOAD/SAVE config actions, and SQLite-backed support for multiple ProxySQL Admin Interface instances.

## Install

```bash
git clone git@repo1.internal.workshopfusion.com:root/proxyfusion.git /tmp/proxyfusion
cd /tmp/proxyfusion/ProxyFusion
sudo bash install/install.sh --domain proxyfusion.internal --allow-cidr 10.20.30.0/24
```

Read `ProxyFusion/docs/README.md` for setup and `ProxyFusion/docs/OPERATIONS.md` before production rollout.

## Validation

```bash
find ProxyFusion -name '*.php' -print0 | xargs -0 -n1 php -l
bash -n ProxyFusion/install/install.sh
bash ProxyFusion/rpm/build-rpm.sh
```

## License

MIT
