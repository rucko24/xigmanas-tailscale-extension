[![release](https://img.shields.io/github/v/release/rucko24/xigmanas-tailscale-extension)](https://github.com/rucko24/xigmanas-tailscale-extension/releases/latest)
[![ci](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml)

---

# Tailscale extension for XigmaNAS

Version 1.2.0, tried on XigmaNAS 15.2.

![Settings tab: state, subnet routes and devices](docs/settings.png)

![Information tab](docs/information.png)

![Maintenance tab: updates and uninstall](docs/maintenance.png)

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
To reach it, use the NAS as a subnet router.

## Subnet router

1. In Extensions > Tailscale, write your LAN in **Subnet routes**, for example `192.168.1.0/24`, and
   press **Save routes**. The field tells while you type whether the subnet is right.
2. In the [admin console](https://login.tailscale.com/admin/machines) of Tailscale, open **Edit route
   settings** of the NAS and approve it.
3. From your other devices, use the usual addresses of the LAN. On Linux also run
   `tailscale set --accept-routes`.

The other devices of the LAN see these connections as coming from the NAS.

## Exit node

To browse from outside through the connection of the NAS: press **Offer as exit node**, approve it
in the admin console (**Edit route settings**) and choose the NAS as exit node on your device.

## Key expiry

Tailscale asks each device to sign in again after some months. The page shows the day, in red when
less than 14 days are left. For a NAS it is usual to choose **Disable key expiry** in the admin console.

## Update and remove

All three are buttons of the **Maintenance** tab. From a shell, in the folder of the extension:

- Newer version of the extension: `./tailscale-ext upgrade`. From 1.0.0, run the install command again.
- Newer Tailscale package: `./tailscale-ext update`.
- Uninstall: `./tailscale-ext remove`. The sign-in is kept in the `state` folder.

Tests: `cd tests && composer install && composer test`

## License

BSD 2-Clause, see [LICENSE](LICENSE). Tailscale itself is not part of this repository, it is
downloaded as a FreeBSD package and has its own license.
