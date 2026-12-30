# Tailscale extension for XigmaNAS

First version, tried on XigmaNAS 15.2.

```sh
mkdir -p /mnt/tank/extensions/tailscale   # a folder on a pool
cd /mnt/tank/extensions/tailscale         # copy these files here
./tailscale-ext install
```

The Extensions menu is hidden by default, enable it in System > Advanced.

Then open Extensions > Tailscale, press Connect and open the sign-in address.

`tailscale-ext update` fetches the newest package, `tailscale-ext remove` uninstalls.

Tests: `cd tests && composer install && composer test`

## License

BSD 2-Clause, see [LICENSE](LICENSE). Tailscale itself is not part of this repository, it is
downloaded as a FreeBSD package and has its own license.
