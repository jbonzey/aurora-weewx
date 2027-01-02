# Aurora for WeeWX

**A modern weather website for your own weather station. Free, easy to set up, and easy to undo.**

You have a weather station and [WeeWX](https://weewx.com). Aurora turns it into a website you will want to show people: live readings that change while you watch, a moving radar with weather alerts, a headline that says what is coming, graphs, records, and a version made just for phones.

You answer a few questions in your web browser. Aurora does the rest.

**See it live:** [auburnweatherlive.com](https://www.auburnweatherlive.com), the station it was made for.

[![The main page of auburnweatherlive.com: live readings, a headline and the next five days](docs/main-page.jpg)](https://www.auburnweatherlive.com)

*The real thing, on auburnweatherlive.com. Click the picture to visit it.*

## What your visitors get

- **Live readings.** New numbers every 10 seconds or so. A tile lights up when its number changes.
- **The forecast in plain words.** A headline and five days, from the National Weather Service, over a sky that shows the weather that is coming.
- **Weather alerts.** Watches, warnings and advisories for your place, right at the top.
- **Radar.** A moving map from NOAA that shows rain and snow in different colors, with the alerts drawn on it. No account and no key needed. Satellite pictures, weather fronts and hurricanes are on the same page.
- **Graphs.** The last day, month, year and two hours. Slide along any graph to read it.
- **Record alerts.** "New station high", "New station record: wettest December day". On your front page the moment it happens, until midnight. For stations with 10 years of readings.
- **History.** Every day since your station began, highs and lows, this date in other years, monthly reports, sun and moon.
- **Snowfall, without a snow gauge.** Today, this winter and the last 20 winters, from a snow station near you that reports on time, with what spotters report while it is snowing, and how much is on the ground. A graph shows the deepest snow on the ground of each of those winters. In winter a snowman grows until you reach an average winter. Or measure it yourself, or leave snow out.
- **A real phone version.** Not a shrunken page: big numbers, big buttons, and it opens by itself on a phone.
- **NOAA Weather Radio.** The station closest to you, one tap away, and every other one that is playing.
- **Buoys, if you live near the water.** Water temperature, wind and waves around you, on a map of the coast or the lakes around you, with as many buoys as fit. For the oceans, the Gulf and the Great Lakes. Aurora finds the buoys and draws the map on your own computer. You can say no to it in the setup.
- **Your webcam**, if you have one, on the front page and on a page of its own.
- **More on the front page.** Air quality or how fast you would sunburn, how high the fire risk is, and the warmest, coldest and wettest places in the USA yesterday.
- **A More menu.** Airport weather, earthquakes, sun and moon, buoys, a page about your station, and a way to contact you.
- **A Station page.** Shows at a glance whether everything is working, from the battery to the last upload. Every sensor has a line of its own: working, comes and goes, or silent. With an RTLDavis receiver it also counts how often the station was lost.

### The week ahead and hour by hour
![The forecast page, with weather alerts and the week ahead](docs/forecast.jpg)

### Graphs you can read with your finger
![The graphs page](docs/graphs.jpg)

### Every day your station has seen
![The records page, a table with the high and low of every day in color](docs/records.jpg)

### On a phone
<img src="docs/phones.webp" width="880" alt="Three screens of the phone version: the first page with the temperature in big numbers and a line for each of the next five days, the moving radar with a flood warning, and the satellite picture">

*All of these pictures are auburnweatherlive.com on December 29 and 30, 2026, just after a storm. The headline there and the photo in the header are John's own. Yours shows your station's name, and a headline made from the National Weather Service forecast.*

## Why owners like it

- **It fits your station.** What you don't have is simply not shown. No webcam, no extra sensors? No empty boxes.
- **It uses the weather history you already have.** It is only read, never changed.
- **It is kind to your web host.** Everything goes in one login for each round, never more.
- **Updates are one command, and so is going back.** A copy is saved first. If your website is not right after an update, it goes back by itself.
- **Your things stay yours.** Passwords never leave your computer, and no update touches your own files.
- **Your WeeWX pages stay.** Aurora works next to the skin you use now.

**Do you already have a website?** Give Aurora its own folder, so your old site stays as it is. If you put Aurora in the same folder, undo does not bring your old website back. Make your own backup first.

## What you need

- A weather station in the **United States**, because the forecast, radar and alerts come from the National Weather Service
- A Linux computer that runs **WeeWX 5**, installed as a package or with pip. Tested with 5.5.2 and 5.6.0
- A **web host** with PHP 8.3 or newer, an address that starts with https, and an FTP or SFTP login. A cheap paid plan is the easy way. Your own web server should work too, but it hasn't been tested. Free web hosts often block something Aurora needs, so they are not supported.

  *I use [Hetzner](https://www.hetzner.com/webhosting/) for auburnweatherlive.com and pay about $2 a month (December 2026). A web address of your own costs extra, from Hetzner or anywhere else. They don't pay me to say this.*

Aurora gets its numbers from WeeWX, so it is not tied to one brand of station.

## Will it slow my computer down?

Hardly. We measured WeeWX for an hour by itself, and then for an hour with Aurora, on the same computer with the same station:

| | WeeWX alone | With Aurora | Difference |
| --- | --- | --- | --- |
| Processor, average (of one core) | 12.9 % | 13.2 % | about a third of 1 % |
| Processor, busiest 10 seconds | 26 % | 32 % | 6 % |
| Memory | 58 MB | 109 MB | about 50 MB |
| Written to disk in a day | 326 MB | 442 MB | 116 MB |

This was a small desktop computer (Intel Core i5-8259U). WeeWX receives this station with a USB radio stick (rtldavis), and that work is in both columns. A Raspberry Pi is slower, so the processor numbers will be higher there; we have not measured one yet. If you run Aurora on a Pi, tell us how it does.

## Set it up, step by step

Answering the questions takes about 10 minutes. Installing takes another 10 to 25 minutes, and you can watch how far it is. Do this on the computer that runs WeeWX.

**1. Download it.** Open the [newest release](https://github.com/jbonzey/weewx-aurora-website/releases/latest). Scroll down to **Assets** and click the file **weewx-aurora-website-...zip**. It goes to your Downloads folder.

**2. Start the setup.** Open a terminal window (Ctrl+Alt+T on most computers), paste this and press Enter:

```
cd ~/Downloads && Z=$(ls -t weewx-aurora-website-*.zip | head -1) && unzip -qo "$Z" && sudo python3 "$(unzip -Z1 "$Z" | head -1)aurora" setup
```

Type your password if it asks. Nothing shows while you type, and that is normal.

**3. Open the address it shows** in your web browser. If the page asks for a code, it is the 6 numbers in the terminal window. Leave that window open.

**4. Answer the questions.** Much is filled in already from WeeWX.

![The setup page for the snow station: one is suggested, and yellow labels show which ones are far away, much lower or miss some days](docs/setup.jpg)

*Picking a snow station. Aurora suggests one and says what is wrong with the others.*

| Page | What it asks | Good to know |
| --- | --- | --- |
| Your station | Name, town, place on the map, time zone | Check the town. It can show a bigger town nearby. Visitors only ever get a rounded place, within about a mile |
| Website FTP login | Your web address and the login from your web host | Type the FTP server name exactly as your web host gives it, dot for dot. Then click **Test this login**. The folder is often `/public_html`. If your login opens right in the folder of the website, it is just `/` |
| Weather history | A folder with older monthly reports, if you used another weather program before WeeWX. Then which official station to use for NOAA's normal highs and lows | The WeeWX history is found by itself. See [Older reports](#older-reports). For the normals one is suggested, with the reason. Not sure? Leave it as it is |
| Snowfall | Where the snow numbers come from: automatic, measured by you, or no snow at all. Then which station, a backup, and who measures the snow on the ground near you | You see a card for each volunteer, and you pick. See [Snowfall](#snowfall) |
| Webcam | Do you have a webcam picture online? | It has to be one picture with a file name that never changes, for example `latest.jpg`. The setup looks whether it is there. No is fine. The rest fills the space |
| Extra sensors | Which ones to show, and a name for each | For example Greenhouse or Garage |
| Extras | A page with the buoys near you (on by itself within about 100 miles of one, and you can say no), CWOP number, contact, a few words about your station | Everything can stay blank |
| One last thing | May we show off your station? | Your choice, yes or no |
| Look over and install | Everything on one page | Nothing has changed until you click **Install** |

**5. Click Install.** WeeWX keeps running while everything is made ready, then restarts once. Sending the website the first time takes 5 to 20 minutes, and the page shows how many files are on their way. When you see **Your website is ready**, it is online.

No screen on that computer? It gives you an address to open on another computer at home. Or use `sudo python3 aurora setup --text` to answer in the terminal window.

## Older reports

Did your station run with another weather program before WeeWX? Give the setup those monthly reports, and Aurora counts them with your own history. **With 10 years of readings you get your own records, record alerts and your own averages.** With less, averages are NOAA's 1991-2020 normals from the closest official station, labeled that way, and nothing is called a record yet. Records always come from your own station, never from NOAA. When you reach 10 years, it changes over by itself.

The files have to be the **standard NOAA monthly report, laid out the way WeeWX makes it**:

- One text file for each month, named with the year and the month: `NOAA-2015-03.txt` is March 2015
- All of them together in one folder on the WeeWX computer
- One line for each day, with these columns in this order: day, average temperature, high, time, low, time, heating degree days, cooling degree days, rain, average wind, top gust, time, wind direction
- Two numbers for the day (`01`, `02`) and 24-hour times (`14:27`, not `2:27 PM`)
- °F, inches and mph

A line looks like this:

```
 02   34.3   43.3  14:27   28.8  03:21   30.7    0.0   0.00   0.8   11.0  12:42   258
```

[Here is a whole file](setup/sample-report/NOAA-2015-03.txt) to compare with. The setup checks every file and tells you which ones it cannot use, and why. Your files are only read. For a month that WeeWX has itself, WeeWX's own report is used, and the days before WeeWX started are filled in from yours. The averages, rain, high and low temperatures and gusts then count from your first report. The reports don't have the records of humidity, dew point, barometer, wind chill and heat index, so those start with WeeWX, and the Records page says since when. You can add reports later too: run `sudo aurora setup` again.

## Snowfall

A weather station can't measure snow. Aurora can still show it, and you choose how:

- **Automatic.** You pick a snow station from a list. Your computer loads its last 20 winters once, and then its number for each new day. The last 30 days are looked at again every day, because numbers are sometimes corrected.
- **I'll measure it myself.** You type it in on a private page of your website, `/snow-input.php`, with a snow password you make up. Your snow history starts then, and you can type in a day you forgot.
- **No snow on my website.** Then nothing about snow is shown or looked up.

### How the automatic snowfall works

A weather station has no idea that it is snowing. So Aurora finds the people near you who go outside with a ruler, checks which of them you can rely on, and puts their numbers together. You pick a station once. After that it runs by itself.

**1. It finds the right station for you**

Aurora comes with its own list of more than 14,000 volunteers and 256 airports and weather offices in 47 states: where they are, how high up, what time they measure, and whether they report on time. We made it by checking all of them.

That last part matters most. In 24 snowy states we looked at more than 2,600 places, and for half of them the closest National Weather Service volunteer was not reliable. Some fill in weeks at once, so your website would show no snow for days after a storm. That is why the setup does not simply take the closest one:

- It checks live who has reported in the last days, and who fills in late.
- On time comes first. Then how far away he is, and whether he is about as high up as you are. Snow can be very different a few hundred feet higher.
- Yellow labels show what to watch out for: far away, much lower or higher than you, or misses some days. Red means not on time. Under the backup it says why that one is suggested.
- Up to 15 miles is best, up to 25 comes with a warning, and farther is not offered. When nobody near you is reliable, it says so and recommends measuring it yourself.
- When a service is down, it goes by its own list, so the setup always works.

**2. It knows that not everybody measures the same way**

| Your station | How it counts | What your website shows |
| --- | --- | --- |
| An airport or weather office | Midnight to midnight. The official number comes the next day | During the storm, what spotters near you have measured: `Snow today: 1.5 in as of 2:15 pm`. After midnight `TBD`, then the official number: `Snow yesterday: 1.8 in` |
| A volunteer | Once a day, mostly in the morning | His number the same day, with the time: `Snow: 5.0 in as of 6:00 am today` |

Spotter reports are only for today. Your records get official numbers only.

**3. It fills the gaps**

- Volunteers have days off. A backup station steps in, shown with the name of its town. It has to measure within two hours of your station, or the same snow could count twice. When your own station sends its number late, that one takes over.
- Your computer loads the last 20 winters once. After that it looks at the last 30 days again every day, because numbers are sometimes corrected. A day that is missing is asked for again until it is there.
- If your station goes quiet for a week in winter, `sudo aurora status` and your private snow page tell you, and so does the Station page.

**4. It shows how much is on the ground**

One line in the snow table is how deep the snow is right now, from the closest reliable volunteer within 15 miles.

If you like, the Snowfall page also shows the deepest snow of each of the last 20 winters. The setup shows you a score card for each volunteer near you: how far away, how much higher or lower than you, whether he reports on time or fills in later, and how deep the snow usually gets there. You pick, because you know your hills and valleys. When he does not go back 20 winters, an older station can fill in the winters before him. One winter is always one person, never a mix.

All of this happens on your own computer, a few small questions a day. We never get your location for this. The numbers come from the National Weather Service and its volunteers, the Regional Climate Centers, the Iowa Environmental Mesonet and [CoCoRaHS](https://www.cocorahs.org/), a network of volunteers all over the country. If you own a ruler, they would love to have you.

**Your own number.** With automatic numbers you can still type in snow on that private page. It shows until the official number is in. Tick **Keep my number instead of NOAA's** to keep yours, also for a storm of a few days. The page locks for 15 minutes after 5 wrong passwords.

A winter is July to June. Snow is kept apart: it never touches your weather history or your monthly reports.

## Later

| To do this | Type this |
| --- | --- |
| Change an answer | `sudo aurora setup` |
| See how it is doing, and what went wrong before | `sudo aurora status` |
| Get the newest version | `sudo aurora update` |
| Go back to the version before | `sudo aurora undo` |

Your Station page tells you when there is a new version. Aurora never updates by itself. When a new version has something for you to choose, the update asks you in the terminal window, with an answer already filled in.

Is NOAA or another weather service down for a while? Aurora tries again by itself and fills in what is missing when it is back. There is nothing for you to do.

## Your things stay yours

- **Weather history:** only read. Aurora keeps its own day and night numbers in a separate small database.
- **Answers and passwords:** stay on your computer, in `/var/lib/aurora-weewx` and in `weewx.conf`.
- **Your own files:** put them in `/var/lib/aurora-weewx/own`. They go to your website too, win over ours, and no update touches them. Your own headline goes there as `aurora/headline.json`; ours then stays off. `aurora-own-settings.php` there holds settings the questions leave out, see `website/aurora-settings.sample.php`.
- **Your web host:** one login for each round of reports, never more. After a refused password, an hour of rest.
- **The list of stations:** only if you say yes. Your site's name, town, state and web address are then shown on auburnweatherlive.com. Change your answer with `sudo aurora setup`, and you are off it.
- **Updates:** never by themselves. The Station page tells when there is a new release. GitHub is asked once a day, by your computer.
- **Easy on the weather services:** Aurora asks for something new only as often as it's needed. Alerts at most every 5 minutes, the forecast and air quality once an hour, NOAA's list for the USA once a day. Each station asks for alerts and air quality at its own moment, so they don't all come at once.
- **Normals:** the closest official station is suggested, up to 50 miles away, and you can pick another one in the setup, for example one at about your own height. Your computer gets its 1991-2020 normal high, low and rain from NOAA once. Your Station page names it under About. They are never mixed with your own readings.
- **Air quality:** found by itself. Once an hour your computer reads the EPA's AirNow list and uses the closest place with official readings, up to 50 miles away. Nothing that close? Then the sunburn forecast is shown in its place.
- **Snowfall:** only if you chose it in the setup. A few short looks a day for the official number, and once an hour from October to May for spotter reports. What you type in yourself is in a file of its own on your web host. No update touches it, and your computer keeps a copy.
- **A sensor that is silent:** shows as `--`, and after 7 days without any value it is left out. It comes back by itself with the first new value.
- **NOAA Weather Radio:** found by itself. Once a week, and after an update, your computer looks which stations are playing on wxradio.org, and the closest one that is meant for your county starts by itself on the radio page, up to 75 miles away. When none is that close, nothing plays until a visitor picks one. Visitors can pick any other station from a list or a map. Want another one to open first, or none? See `radio_link` and `radio_auto` in `website/aurora-settings.sample.php`.

## Questions and problems

Run `sudo aurora status` first. It looks at everything: the computer, WeeWX, your sensors, the clientraw files, the upload, the website and the outside services. At the end it says what to look at and what you can try. It also shows what went wrong in the last 30 days and when it worked again, so it helps with trouble that comes and goes.

Still stuck? Open an [issue](https://github.com/jbonzey/weewx-aurora-website/issues), say what you did and what you saw, and attach the file `aurora-report.txt` that the command saved. It is in your Downloads folder, or in your home folder when there is no Downloads. Passwords, your FTP login, your exact location and the addresses of your home network are left out of it. The address of your website is in it. Have a look at the file before you post it, and never post your password.

## What is in here

- `aurora` is the program behind the commands, `setup/` the page with the questions.
- `weewx/` goes on the WeeWX computer, `website/` on the web host.

## License and thanks

GNU General Public License, version 3 or later. See `LICENSE`, and `CREDITS.md` for everybody whose work this stands on. The plugin was made from weewx-saratoga by Gary Roderick and Ken True. Designed by John Bonzey, created by Claude.

Aurora is free and comes with no warranty. Please don't rely on it for safety decisions; follow the National Weather Service for warnings.
