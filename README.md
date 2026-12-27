# Aurora for WeeWX

A weather website for WeeWX stations in the United States: live readings, radar, forecast, graphs and records, with a separate version for phones.

**To update later:** `sudo aurora update` &nbsp; **To go back to the version before:** `sudo aurora undo`

## What you need

- A computer that runs WeeWX 5 (Linux)
- A web host with PHP 8.3 or newer, and its FTP login

## Install

On the computer that runs WeeWX:

1. Open the [newest release](https://github.com/jbonzey/aurora-weewx/releases/latest) and click the file `aurora-weewx-...zip`. It lands in your Downloads folder.
2. Open a terminal window (Ctrl+Alt+T on most computers), paste this and press Enter:

       cd ~/Downloads && Z=$(ls -t aurora-weewx-*.zip | head -1) && unzip -qo "$Z" && sudo python3 "$(unzip -Z1 "$Z" | head -1)aurora" setup

3. Open the address it shows in your web browser, and answer the questions.

WeeWX keeps running while everything is made ready, then restarts once. If the website is not right afterwards, everything goes back by itself.

- `sudo aurora setup` changes an answer later. `sudo aurora setup --text` asks the questions in the terminal window.
- `sudo aurora status` shows how it is doing.

## Your things stay yours

- **Weather history:** only read. Aurora keeps its own day and night numbers in a separate small database.
- **Answers and passwords:** stay on your computer, in `/var/lib/aurora-weewx` and in `weewx.conf`.
- **Your own files:** put them in `/var/lib/aurora-weewx/own`. They go to your website too, win over ours, and no update touches them. `aurora-own-settings.php` there holds settings the questions leave out, see `website/aurora-settings.sample.php`.
- **Your web host:** one login for each round of reports, never more. After a refused password, an hour of rest.
- **The list of stations:** only if you say yes. Your site's name, town, state and web address are then shown on auburnweatherlive.com. Change your answer with `sudo aurora setup`, and you are off it.
- **Updates:** never by themselves. The Station page tells when there is a new release. GitHub is asked once a day, by your computer.

## What is in here

- `aurora` is the program behind the commands, `setup/` the page with the questions.
- `weewx/` goes on the WeeWX computer, `website/` on the web host.

## License and thanks

GNU General Public License, version 3 or later. See `LICENSE`, and `CREDITS.md` for everybody whose work this stands on. The plugin was made from weewx-saratoga by Gary Roderick and Ken True. Built with help from Claude.
