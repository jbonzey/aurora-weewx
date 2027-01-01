# The part of Aurora that came from weewx-saratoga

Gary Roderick wrote weewx-saratoga, and Ken True keeps it going at https://github.com/ktrue/weewx-saratoga. Aurora includes a changed copy, made from version 0.1.11, so that owners install one thing. Neither of them has to answer for this copy. Please report problems with it to Aurora, not to them.

Their names, copyright lines and notes are still at the top of every file. All of these files are free software under the GNU General Public License, version 3 or later.

## Which files

| In Aurora | In weewx-saratoga |
| --- | --- |
| `bin/user/aurora_rtcr.py` | `rtcr.py` |
| `bin/user/aurora_search.py` | `wssearchlist.py` |
| `bin/user/aurora_stats.py` | `wstaggedstats.py` |
| `bin/user/aurora_windrose.py` | `stackedwindrose.py` |
| `bin/user/aurora_ws.py` | `ws.py` |
| `bin/user/aurora_astro.py` | `wsastro.py` |
| `bin/user/aurora_schema.py` | `wsschema.py` |
| `bin/user/aurora_xtypes.py` | `wsxtypes.py` |
| `skins/AuroraTags/` | `skins/WEEWXtags/` |
| `skins/AuroraClientraw/` | `skins/Clientraw/` |
| `website/post_clientraw.php` | the same name |

The other files in `bin/user/` (`aurora_air.py`, `aurora_extra.py`, `aurora_forecast.py`, `aurora_normals.py`, `aurora_push.py`, `aurora_radio.py`, `aurora_snow.py`) and the skins `AuroraExtra` and `AuroraPush` are Aurora's own.

## What was changed, December 2026

Fixes, also offered to weewx-saratoga (https://github.com/ktrue/weewx-saratoga/pull/2):

- The Python package `six` is no longer needed.
- The wind rose works with WeeWX 5.5 and later.
- The tags file is made even when there was no wind direction for ten minutes.
- `$avgspeedsincereset` is made from the wind, not from the temperature.
- The battery tags show for every station that reports a battery, not only for Davis Vantage.
- Free memory counts what Linux can give back.
- The rain rate in `clientraw.txt` has three decimals, so light rain is not sent as 0.
- Dew point, heat index, humidex and apparent temperature are worked out for stations that send temperature and humidity separately.
- A report that runs before the first record is saved no longer fails.
- `post_clientraw.php` writes a temporary file first, then renames it.

Only in Aurora:

- The live readings (`aurora_rtcr.py`, `post_clientraw.php`) carry a secret code, so a website only takes them from its own WeeWX computer.
- Every file, setting and database has its own name, so Aurora can live beside weewx-saratoga.
- A new installation fills its day and night history from the records WeeWX already has.
- The storm total is worked out from WeeWX's own records.
- Optional tags for extra sensors, status counts, disk space and snowfall.
- The place of the station is rounded to within about half a mile in `clientraw.txt`, `WEEWXtags.php` and the monthly and yearly reports, because anybody can read those files. `WEEWXtags.php?sce=view` is gone.
- US dates, and one decimal for the average gust.
- A station name or forecast with an apostrophe, such as Mike's Weather, no longer breaks `WEEWXtags.php`.
- Two graphs of the reception, for stations that count it. They begin at 95%, or lower when the reception is weaker. One short bad moment gets a red mark with its number (`aurora_images.py`).
- Counts how often a RTLDavis receiver loses the station (`aurora_reception.py`; `aurora_rtcr.py` hands it each packet).
- The clientraw files are made again sooner, and end with a line end.

The Open Sans fonts in `skins/AuroraTags/font/` are under the license in that folder.
