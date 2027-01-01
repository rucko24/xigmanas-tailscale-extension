[![release](https://img.shields.io/github/v/release/rucko24/xigmanas-tailscale-extension)](https://github.com/rucko24/xigmanas-tailscale-extension/releases/latest)
[![ci](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/rucko24/xigmanas-tailscale-extension/actions/workflows/ci.yml)

---

# Tailscale extension for XigmaNAS

Version 1.3.2, tried on XigmaNAS 15.2.

## What is it?

[Tailscale](https://tailscale.com) puts your devices (NAS, laptop, phone) in a private network of
your own, wherever they are. You can reach your NAS from outside home **without opening ports in
your router**. Only the devices signed in to your account can get in.

This extension installs Tailscale on XigmaNAS and gives it a page in the WebGUI.

### The words you will see

| Word | What it means |
|---|---|
| **Tailnet** | Your private network: all the devices of your Tailscale account. |
| **Address `100.x.y.z`** | The address of a device inside the tailnet. It does not change and works from anywhere. |
| **Admin console** | The [web page of Tailscale](https://login.tailscale.com/admin/machines) with your devices. Some things have to be approved there. |
| **Subnet routes** | Lets your other devices reach your **home network** through the NAS: the WebGUI, a printer, the router. |
| **Exit node** | Lets your other devices **browse the internet** through your home connection, for example from a public Wi-Fi. |
| **Taildrop** | The way Tailscale sends a file from one of your devices to another. |
| **Key expiry** | The day the NAS has to sign in again. Until it does, you cannot reach it through Tailscale. |

Subnet routes and exit node are optional: without them you still reach the NAS itself, for example
with SSH or shared folders on its `100.x.y.z` address.

## The page

![Settings tab: state, subnet routes and devices](docs/settings.png)

**Settings** shows the state and the other devices of your tailnet. It updates by itself every few
seconds, and **Refresh** does it at once. The other buttons:

| Button | What it does |
|---|---|
| **Start service** / **Stop service** | Runs or stops the Tailscale program. Stopped stays stopped after a reboot. |
| **Connect** | Joins the NAS to your tailnet. The first time it shows the address to sign in. |
| **Disconnect** | Leaves the tailnet for a while, the NAS stays signed in. |
| **Log out** | Forgets your account: you have to sign in again. |

The other options of the page:

| Option | What it does |
|---|---|
| **Name** | How the NAS appears in your tailnet. |
| **WebGUI with HTTPS** | Opens the WebGUI from your other devices with a valid certificate. |
| **Receive files** | The folder where the files sent to the NAS with Taildrop are stored. |
| **Ping** (in Devices) | Tells whether a device answers, and whether the way to it is direct or through a relay of Tailscale. |

Careful: if you reach the NAS through Tailscale, **Disconnect**, **Log out** and **Stop service**
cut your own connection.

**Information** shows the version of Tailscale and the state of each device, and **Log** the messages
of the program, to find out why something fails.

![Information tab](docs/information.png)

**Maintenance** shows the version of the extension and of Tailscale, in red when there is a newer one.
**Update** gets the newest version of this extension, **Update Tailscale** the
newest Tailscale program, **Refresh** asks again whether there are newer versions and **Uninstall**
removes it.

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

## Expose a jail

**Settings > Jails** offers the running jails with an address of their own: choose one and **Expose** adds that one address
(`/32`) to the subnet routes, so your other devices reach the jail without reaching the rest of the LAN.
Approve it in the admin console, as any route. All the ports of the jail are reachable. A stopped jail is not
listed; its route stays in **Subnet routes**, where it can be removed.

## Exit node

To browse from outside through the connection of the NAS: press **Offer as exit node**, approve it
in the admin console (**Edit route settings**) and choose the NAS as exit node on your device.

## Key expiry

Tailscale asks each device to sign in again after some months. The page shows the day, in red when
less than 14 days are left. For a NAS it is usual to choose **Disable key expiry** in the admin console.

## WebGUI with HTTPS

1. In the [DNS page of the admin console](https://login.tailscale.com/admin/dns) enable **HTTPS
   Certificates**.
2. In the page of the extension press **Turn on** and open the `https://....ts.net` address it shows. The first time, the
   certificate takes about a minute.

Only your tailnet reaches that address, but the name of the NAS and of your tailnet are written in
the public list of certificates: choose a name you do not mind showing.

## Receive files with Taildrop

1. Make a folder on a disk or dataset, for example `/mnt/pool/incoming`.
2. Write it in **Receive files** and press **Save folder**.
3. From another device send a file to the NAS: on a phone with the share menu and Tailscale, on
   Linux with `sudo tailscale file cp photo.jpg nas:`.

A file with the name of one which is there gets a number, nothing is overwritten.

## Send files with Taildrop

**Settings > Send a file**: choose a file of the NAS (under `/mnt`), one of your online devices and press
**Send**. The file goes through Tailscale, no shared folder or open port is needed. One file at a time; a big
one goes on also when the page is closed.

## Update and remove

All three are buttons of the **Maintenance** tab. From a shell, in the folder of the extension:

- Newer version of the extension: `./tailscale-ext upgrade`. From 1.0.0, run the install command again.
- Newer Tailscale package: `./tailscale-ext update`.
- Uninstall: `./tailscale-ext remove`. The sign-in is kept in the `state` folder.

Tests: `cd tests && composer install && composer test`. The tests of the page open it in Chrome without
window, against a false XigmaNAS and a false tailscale: set `XIGMANAS_SRC` to the sources of XigmaNAS,
without it they are skipped.

## License

BSD 2-Clause, see [LICENSE](LICENSE). Tailscale itself is not part of this repository, it is
downloaded as a FreeBSD package and has its own license.
