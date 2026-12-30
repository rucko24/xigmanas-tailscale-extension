# Tailscale extension for XigmaNAS

First version, tried on XigmaNAS 15.2.

Run it as root on the NAS. Change the folder to one on a pool, it has to survive a reboot.

```sh
mkdir -p /mnt/tank/extensions/tailscale && cd /mnt/tank/extensions/tailscale && fetch -qo - https://github.com/rucko24/xigmanas-tailscale/archive/refs/heads/main.tar.gz | tar -xzf - --strip-components 1 && ./tailscale-ext install
```

To get a newer version of the extension, run the same command again.

The Extensions menu is hidden by default, enable it in System > Advanced.

Then open Extensions > Tailscale, press Connect and open the sign-in address.

`tailscale-ext update` fetches the newest Tailscale package, `tailscale-ext remove` uninstalls.

Tests: `cd tests && composer install && composer test`

## License

BSD 2-Clause, see [LICENSE](LICENSE). Tailscale itself is not part of this repository, it is
downloaded as a FreeBSD package and has its own license.
