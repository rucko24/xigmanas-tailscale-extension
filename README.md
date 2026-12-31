[![release](https://img.shields.io/github/v/release/rucko24/xigmanas-tailscale-extension)](https://github.com/rucko24/xigmanas-tailscale-extension/releases/latest)
[![ci](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml)

---

# Tailscale extension for XigmaNAS

Version 1.0.0, tried on XigmaNAS 15.2.

## Requirements

- XigmaNAS with internet access.
- A ZFS pool or disk for the extension, it has to survive a reboot.
- A Tailscale account.

## Install

1. Open a shell on the NAS as root, for example over SSH.
2. Look up the name of your pool or disk, it is what is mounted under `/mnt`:

   ```sh
   zpool list
   ```

3. Run this command, writing your name instead of `MYPOOL` in the three places:

   ```sh
   df /mnt/MYPOOL | grep -q ' /mnt/MYPOOL$' && mkdir -p /mnt/MYPOOL/extensions/tailscale && cd /mnt/MYPOOL/extensions/tailscale && fetch -qo - https://github.com/rucko24/xigmanas-tailscale-extension/archive/refs/heads/main.tar.gz | tar -xzf - --strip-components 1 && ./tailscale-ext install || echo "Not installed: check that /mnt/MYPOOL is a pool, and the errors above."
   ```

   Nothing is installed if `/mnt/MYPOOL` is not a mounted pool or disk: a plain folder there would
   be lost after a reboot.

4. In the WebGUI, show the Extensions menu if you do not see it, in System > Advanced.
5. Open Extensions > Tailscale and press **Connect**.
6. Open the sign-in address which appears and add the NAS to your network.
7. Reload the page: it shows the addresses of the NAS and your other devices.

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
