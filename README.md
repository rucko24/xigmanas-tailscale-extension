# Tailscale extension for XigmaNAS

First version, tried on XigmaNAS 15.2.

## Requirements

- XigmaNAS with internet access.
- A ZFS pool or disk for the extension, it has to survive a reboot.
- A Tailscale account.

## Install

1. Open a shell on the NAS as root, for example over SSH.
2. Run this command, with your pool instead of `tank`:

   ```sh
   mkdir -p /mnt/tank/extensions/tailscale && cd /mnt/tank/extensions/tailscale && fetch -qo - https://github.com/rucko24/xigmanas-tailscale/archive/refs/heads/main.tar.gz | tar -xzf - --strip-components 1 && ./tailscale-ext install
   ```

3. In the WebGUI, show the Extensions menu if you do not see it, in System > Advanced.
4. Open Extensions > Tailscale and press **Connect**.
5. Open the sign-in address which appears and add the NAS to your network.
6. Reload the page: it shows the addresses of the NAS and your other devices.

The extension starts by itself after a reboot.

The WebGUI itself listens only on the LAN address, it does not answer on the Tailscale address.

## Update and remove

- Newer version of the extension: run the install command again.
- Newer Tailscale package: `./tailscale-ext update`, in the folder of the extension.
- Uninstall: `./tailscale-ext remove`. The sign-in is kept in the `state` folder.

Tests: `cd tests && composer install && composer test`

## License

BSD 2-Clause, see [LICENSE](LICENSE). Tailscale itself is not part of this repository, it is
downloaded as a FreeBSD package and has its own license.
