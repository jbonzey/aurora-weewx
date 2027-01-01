# aurora_extra.py - the few numbers the website needs that aurora_search.py does not have, in aurora-extra.json.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  same as 0.8.9, the number goes along with the release
#   0.8.9  01-Jan-2027  same as 0.8.8, the number goes along with the release
#   0.8.8  31-Dec-2026  tells the website which days are WeeWX's own, so it can count the older reports along with them
#   0.8.7  31-Dec-2026  the air quality is looked up once an hour
#   0.8.6  31-Dec-2026  how each sensor is doing, for the Station page (aurora_diary.py does the counting)
#   0.8.5  31-Dec-2026  same as 0.8.4, the number goes along with the release
#   0.8.4  31-Dec-2026  after each round the diary looks for gaps, restarts and silent sensors (aurora_diary.py)
#   0.8.3  31-Dec-2026  same as 0.8.2, the number goes along with the release
#   0.8.2  30-Dec-2026  same as 0.8.1, the number goes along with the release
#   0.8.1  30-Dec-2026  same as 0.8.0, the number goes along with the release
#   0.8.0  30-Dec-2026  same as 0.7.9, the number goes along with the release
#   0.7.9  30-Dec-2026  same as 0.7.8, the number goes along with the release
#   0.7.8  30-Dec-2026  same as 0.7.7, the number goes along with the release
#   0.7.7  30-Dec-2026  same as 0.7.6, the number goes along with the release
#   0.7.6  30-Dec-2026  same as 0.7.5, the number goes along with the release
#   0.7.5  30-Dec-2026  same as 0.7.4, the number goes along with the release
#   0.7.4  30-Dec-2026  same as 0.7.3, the number goes along with the release
#   0.7.3  29-Dec-2026  same as 0.7.2, the number goes along with the release
#   0.7.2  29-Dec-2026  same as 0.7.1, the number goes along with the release
#   0.7.1  29-Dec-2026  same as 0.7.0, the number goes along with the release
#   0.7.0  29-Dec-2026  same as 0.6.3, the number goes along with the release
#   0.6.3  29-Dec-2026  same as 0.6.2, the number goes along with the release
#   0.6.2  29-Dec-2026  same as 0.6.1, the number goes along with the release
#   0.6.1  28-Dec-2026  since when a sensor is silent, for the Station page
#   0.6.0  28-Dec-2026  snowfall (aurora_snow.py); the main readings that have been silent for 7 days, so the website can leave them out
#   0.5.0  28-Dec-2026  NOAA's normals (aurora_normals.py), and whether today's high, low, gust and rain can be believed, for the record alerts; the newest version of WeeWX and of the RTLDavis driver, and another try an hour after a look without an answer
#   0.4.5  28-Dec-2026  every weather radio station that is playing goes along, for the pull-down and the map
#   0.4.4  28-Dec-2026  the closest official air quality readings, from aurora_air.py
#   0.4.3  28-Dec-2026  the closest NOAA Weather Radio station that is playing, from aurora_radio.py
#   0.4.2  27-Dec-2026  same as 0.4.1, the number goes along with the release
#   0.4.1  27-Dec-2026  tries the station list again when it did not answer during the setup
#   0.4.0  27-Dec-2026  part of the plugin now (it was aurora.py). New: % received for each sensor, station type, driver version, the newest release of Aurora
"""
    storm      rain since the storm began. A storm ends after 24 dry hours (storm_dry_hours in weewx.conf)
    sensors    the extra sensors the owner picked and named in weewx.conf, [WeewxAurora] [[Sensors]]. No others are ever sent
    reception  how much of the radio signal gets through, for stations that report it
    battery    the outdoor sensors' battery, for stations that report it
    software   the WeeWX version
    station    the kind of station, from weewx.conf (station_type), and the version of its driver when the driver tells it
    aurora_latest   the newest release of Aurora for WeeWX, looked up once a day
    newest          the newest release of WeeWX itself, and of the RTLDavis driver when this station uses it, looked up at the same time
    air        the closest official air quality readings, from AirNow, looked up once an hour
    sure       today's high, low, top gust and rain, each only when other readings of today agree with it. The record alerts need that
    silent     main readings (barometer, humidity, wind, gust, rain) without a value for 7 days. The website leaves those out until one comes in
    silent_since    when each of those had its last value; one that never had any is not in it
    watch      how each sensor is doing: working, pieces missing or silent, its last reading, and how much came in in the last 24 hours. For the Station page
    mine       how many days WeeWX itself has measured, so older reports are never mistaken for them
    radio      the closest NOAA Weather Radio station playing on wxradio.org, looked up once a week. All the others go in aurora/radio-stations.json

It only reads the weather database. It never writes to it. After the reports it also starts the headline maker, aurora_forecast.py.
"""
import json
import logging
import os
import sys
import threading
import time
import urllib.parse
import urllib.request

import weewx
import weewx.defaults
import weewx.manager
import weewx.reportengine
import weewx.units
import weewx.xtypes
from weeutil.weeutil import archiveDaySpan, startOfDay, to_bool, to_float

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

log = logging.getLogger(__name__)

VERSION = '0.9.0'
FILE_NAME = 'aurora-extra.json'
FRESH = 1800                                  # a reading older than this many seconds is not sent
LOOK_BACK = 90 * 86400                        # no storm is looked for further back than this

# counted since midnight, because a single record only holds the last few minutes
ADD_UP = {'lightning_strike_count', 'lightning_disturber_count', 'lightning_noise_count', 'hail'}
# only there now and then: the newest one of today is sent
LAST_TODAY = {'lightning_distance', 'lightning_energy'}
# the main readings that a station may not have. The temperature always shows
MAIN = {'baro': 'barometer', 'hum': 'outHumidity', 'wind': 'windSpeed', 'gust': 'windGust', 'rain': 'rain'}
QUIET = 7 * 1440                               # minutes
BATTERIES = ('txBatteryStatus', 'outTempBatteryStatus', 'windBatteryStatus', 'rainBatteryStatus')

# columns that are not extra sensors: the pages show them already, or they are about the station and not the weather
NOT_EXTRA = {'dateTime', 'usUnits', 'interval', 'altimeter', 'appTemp', 'barometer', 'cloudbase', 'cooldeg', 'dewpoint', 'ET',
             'growdeg', 'heatdeg', 'heatindex', 'humidex', 'inDewpoint', 'maxSolarRad', 'outHumidity', 'outTemp', 'pressure',
             'pressureRate', 'radiation', 'rain', 'rainRate', 'hourRain', 'dayRain', 'rain24', 'totalRain', 'stormRain',
             'stormStart', 'rxCheckPercent', 'signal1', 'signal2', 'signal3', 'signal4', 'signal5', 'signal6', 'signal7',
             'signal8', 'UV', 'windBatteryStatus', 'windchill', 'windDir', 'windGust', 'windGustDir', 'windrun', 'windSpeed'}


def is_extra(name):
    """Is this database column an extra sensor? Batteries and voltages are not."""
    low = name.lower()
    return name not in NOT_EXTRA and 'battery' not in low and 'voltage' not in low and 'status' not in low


def columns(db):
    return set(db.connection.columnsOf(db.table_name))


def in_us_units(value, name, us_units):
    """The value in US units, how many decimals to show, and the unit's label. Raises KeyError for a name WeeWX has no unit for."""
    unit, group = weewx.units.getStandardUnitType(us_units, name)
    if unit is None:
        return value, 1, ''
    vt = weewx.units.StdUnitConverters[weewx.US].convert((value, unit, group))
    form = weewx.defaults.defaults['Units']['StringFormats'].get(vt[1], '%.1f')
    try:
        digits = int(form.split('.')[1][0])
    except (IndexError, ValueError):
        digits = 0 if form.startswith('%d') else 1
    label = weewx.defaults.defaults['Units']['Labels'].get(vt[1], '')
    if isinstance(label, (list, tuple)):
        label = label[-1]
    return vt[0], digits, label


def storm_rain(db, now, dry_hours=24.0):
    """Inches of rain since the storm began. 0 = no storm now. None = this station has no rain readings at all."""
    dry = dry_hours * 3600.0
    total = 0.0
    later = now
    found = False
    for ts, rain, us_units in db.genSql('SELECT dateTime, rain, usUnits FROM %s WHERE rain > 0 AND dateTime > ? AND dateTime <= ? '
                                        'ORDER BY dateTime DESC' % db.table_name, (now - LOOK_BACK, now)):
        if later - ts > dry:                  # a dry gap: everything before it was another storm
            break
        total += in_us_units(rain, 'rain', us_units)[0]
        later = ts
        found = True
    if not found:
        row = db.getSql('SELECT dateTime FROM %s WHERE rain IS NOT NULL AND dateTime > ? AND dateTime <= ? LIMIT 1'
                        % db.table_name, (now - 86400, now))
        return 0.0 if row else None
    return round(total, 2)


def believable(db, now, have):
    """{'day': '2026-12-28', 'hi': 65.8, 'lo': 37.5, 'gust': 43.0, 'rain': 3.62}, in US units. One wild reading must never set off a record alert, so
    a number is only here when the saved records of today back it up:
        hi, lo   the average of some record comes within 2 degrees of it
        gust     another record within half an hour had a gust of at least 60 % of it
        rain     it fell in 3 records or more, and no single one holds over two thirds of it"""
    span = archiveDaySpan(now)
    out = {'day': time.strftime('%Y-%m-%d', time.localtime(span.start + 43200))}
    cols = [c for c in ('outTemp', 'windGust', 'windSpeed', 'rain') if c in have]
    rows = [dict(zip(['t', 'u'] + cols, r)) for r in db.genSql('SELECT dateTime, usUnits%s FROM %s WHERE dateTime > ? AND dateTime <= ? ORDER BY dateTime' %
                                                               (''.join(', ' + c for c in cols), db.table_name), (span.start, min(now, span.stop)))]

    def day(name, what):                      # the highest or lowest of the day, from every reading and not only the averages
        v = weewx.xtypes.get_aggregate(name, span, what, db)
        return None if v[0] is None else weewx.units.StdUnitConverters[weewx.US].convert(v)[0]

    def each(name):
        return [(r['t'], in_us_units(r[name], name, r['u'])[0]) for r in rows if r.get(name) is not None]
    if 'outTemp' in have:
        T = [v for _, v in each('outTemp')]
        for k, what, f in (('hi', 'max', max), ('lo', 'min', min)):
            v = day('outTemp', what)
            if v is not None and len(T) > 1 and abs(v - f(T)) <= 2.0:
                out[k] = round(v, 1)
    if 'windGust' in have:
        G = each('windGust')
        v = day('wind', 'max')
        if v and G:
            at = max(G, key=lambda x: x[1])
            if abs(at[1] - v) <= 0.1 * v and any(t != at[0] and abs(t - at[0]) <= 2100 and g >= 0.6 * v for t, g in G):
                out['gust'] = round(v, 1)
    if 'rain' in have:
        R = [v for _, v in each('rain') if v > 0]
        if len(R) >= 3 and max(R) <= sum(R) * 2 / 3:
            out['rain'] = round(sum(R), 2)
    return out


def silent(db, now, have, begun):
    """['baro']: the main readings without any value for 7 days. Only time in which WeeWX saved records counts, so nothing goes away because the
    computer was off, and it never counts from before Aurora was put in (begun). One new value, and the reading is back"""
    out = []
    since = now - 60 * 86400                  # far enough back, and still quick
    for key, name in MAIN.items():
        last = since
        if name in have:
            row = db.getSql('SELECT MAX(dateTime) FROM %s WHERE %s IS NOT NULL AND dateTime > ? AND dateTime <= ?' % (db.table_name, name), (since, now))
            last = row[0] if row and row[0] else since
        row = db.getSql('SELECT SUM(`interval`) FROM %s WHERE dateTime > ? AND dateTime <= ?' % db.table_name, (max(last, begun), now))
        if row and row[0] and row[0] >= QUIET:
            out.append(key)
    return out


def last_seen(db, keys):
    """{'baro': 1798300000}: when each of these had its last value, however long ago. One that never had any is not in it. Asked in the small table with one
    line a day, because looking for something that is not there takes long in many years of records"""
    out = {}
    for key in keys:
        try:
            row = db.getSql('SELECT MAX(maxtime) FROM %s_day_%s WHERE count > 0' % (db.table_name, MAIN[key]))
        except Exception:                     # no such table
            row = None
        if row and row[0]:
            out[key] = int(row[0])
    return out


def newest(db, name, now, since):
    """The newest reading of one column after `since`, and its unit system. (None, None) = there is none."""
    row = db.getSql('SELECT %s, usUnits FROM %s WHERE %s IS NOT NULL AND dateTime > ? AND dateTime <= ? '
                    'ORDER BY dateTime DESC LIMIT 1' % (name, db.table_name, name), (since, now))
    return row if row else (None, None)


def sensor(db, name, now, have):
    """One extra sensor's reading, ready for the website. A value of None shows as "--"."""
    if name not in have:
        log.error("Aurora: there is no '%s' in the weather database. Check [WeewxAurora] [[Sensors]] in weewx.conf", name)
        return {'value': None}
    if name in ADD_UP:
        total = None
        for us_units, amount in db.genSql('SELECT usUnits, SUM(%s) FROM %s WHERE %s IS NOT NULL AND dateTime > ? AND dateTime <= ? '
                                          'GROUP BY usUnits' % (name, db.table_name, name), (startOfDay(now), now)):
            value, digits, label = in_us_units(amount, name, us_units)
            total = (total or 0) + value
        if total is None:
            return {'value': None}
    else:
        total, us_units = newest(db, name, now, startOfDay(now) if name in LAST_TODAY else now - FRESH)
        if total is None:
            return {'value': None}
        total, digits, label = in_us_units(total, name, us_units)
    return {'value': round(total, digits), 'digits': digits, 'unit': label}


def received(db, name, now):
    # in how many percent of the records of the last 24 hours this sensor had a reading
    row = db.getSql('SELECT COUNT(*), COUNT(%s) FROM %s WHERE dateTime > ? AND dateTime <= ?' % (name, db.table_name), (now - 86400, now))
    return round(100.0 * row[1] / row[0], 1) if row and row[0] else None


def collect(db, now, options):
    """Everything that goes in the file."""
    have = columns(db)
    out = {'v': 1, 'time': int(now), 'addon': VERSION, 'software': weewx.__version__, 'storm': None, 'reception': None,
           'battery': None, 'sensors': []}
    if 'rain' in have:
        out['storm'] = storm_rain(db, now, to_float(options.get('storm_dry_hours', 24)))
    if 'rxCheckPercent' in have:
        value = newest(db, 'rxCheckPercent', now, now - FRESH)[0]
        out['reception'] = None if value is None else round(value, 1)
    states = [newest(db, b, now, now - FRESH)[0] for b in BATTERIES if b in have]
    states = [s for s in states if s is not None]
    if states:
        out['battery'] = 'Low' if any(states) else 'OK'
    for name, title in options.get('Sensors', {}).items():
        title = ', '.join(title) if isinstance(title, (list, tuple)) else str(title)      # a comma in the name makes a list of it
        if not title.strip():
            continue
        try:
            reading = sensor(db, name, now, have)
            if name in have and name not in ADD_UP and name not in LAST_TODAY:
                reading['received'] = received(db, name, now)
        except Exception as e:                # one odd sensor must not take the others with it
            log.error("Aurora: could not read sensor '%s': %s", name, e)
            reading = {'value': None}
        out['sensors'].append(dict(reading, id=name, name=title.strip()))
    return out


def about_station(config):
    """The kind of station, from weewx.conf, and its driver's version when the driver tells it."""
    kind = config.get('Station', {}).get('station_type')
    if not kind:
        return {}
    out = {'station': str(kind)}
    name = config.get(kind, {}).get('driver')
    version = getattr(sys.modules.get(name), 'DRIVER_VERSION', None)
    if version is None and name:
        try:
            __import__(name)
            version = getattr(sys.modules[name], 'DRIVER_VERSION', None)
        except Exception:                     # the station runs without this, so it is not worth a word
            pass
    if version:
        out['driver'] = str(version)
    return out


_asking = threading.Lock()


def _tell_list(notes):
    """the owner said yes to being listed (or changed it to no), and the list did not answer then"""
    p = os.path.join(notes, 'list-waiting.json')
    try:
        with open(p) as f:
            w = json.load(f)
        r = urllib.request.Request(w['to'], data=urllib.parse.urlencode({'address': w['address']}).encode(), headers={'User-Agent': 'Aurora for WeeWX'})
        with urllib.request.urlopen(r, timeout=60) as f:
            if json.load(f).get('state') == w['state']:
                os.remove(p)
    except FileNotFoundError:
        pass
    except Exception as e:
        log.info('aurora_extra: the station list: %s', e)


OTHERS = {'weewx': 'weewx/weewx', 'rtldavis': 'weewx-packages/weewx-rtldavis'}


def newest_release(site, station=''):
    """The newest release of Aurora, WeeWX and the driver, from a small file. When that is a day old, GitHub is asked again, on its own thread.
    After a look without an answer, again an hour later."""
    project, notes = site.get('project', ''), site.get('notes', '')
    if not project or not notes:
        return None
    path = os.path.join(notes, 'newest-release.json')
    try:
        with open(path) as f:
            had = json.load(f)
    except (OSError, ValueError):
        had = {}

    def ask():
        failed = False
        others = dict(had.get('others', {}))
        for name, where in OTHERS.items():                                  # public projects: asked without the key
            if name == 'rtldavis' and station.lower() != 'rtldavis':
                continue
            try:
                r = urllib.request.Request('https://api.github.com/repos/%s/releases/latest' % where, headers={'User-Agent': 'Aurora for WeeWX', 'Accept': 'application/vnd.github+json'})
                with urllib.request.urlopen(r, timeout=20) as f:
                    others[name] = json.load(f)['tag_name'].lstrip('vV')
            except Exception as e:
                failed = True
                log.info('aurora_extra: could not ask for the newest version of %s: %s', name, e)
        had['others'] = others
        try:
            head = {'User-Agent': 'Aurora for WeeWX', 'Accept': 'application/vnd.github+json'}
            if os.path.exists(os.path.join(notes, 'github-key')):          # only needed while the project is private
                with open(os.path.join(notes, 'github-key')) as f:
                    head['Authorization'] = 'Bearer ' + f.read().strip()
            r = urllib.request.Request('https://api.github.com/repos/%s/releases/latest' % project, headers=head)
            with urllib.request.urlopen(r, timeout=20) as f:
                d = json.load(f)
            had['version'] = d['tag_name'].lstrip('vV')
            words = [w.strip(' *-#	') for w in (d.get('body') or '').splitlines()]
            had['news'] = [w[:200] for w in words if w][:8]                 # what is new, as plain lines
        except Exception as e:
            failed = True
            log.info('aurora_extra: could not ask for the newest release: %s', e)
            aurora_diary.bad(notes, 'release', e)
        else:
            aurora_diary.good(notes, 'release')
        _tell_list(notes)
        had['asked'] = time.time() - (82800 if failed else 0)               # asked once a day; an hour later when there was no answer
        try:
            with open(path + '.tmp', 'w') as f:
                json.dump(had, f)
            os.replace(path + '.tmp', path)
        except OSError as e:
            log.info('aurora_extra: %s', e)
        finally:
            _asking.release()

    if (time.time() - had.get('asked', 0) > 86000 or 'others' not in had) and _asking.acquire(False):
        threading.Thread(target=ask, name='AuroraRelease', daemon=True).start()
    return had


def older(db, name):
    """when this one had its last value, however long ago, from the small table with one line a day"""
    try:
        row = db.getSql('SELECT MAX(maxtime) FROM %s_day_%s WHERE count > 0' % (db.table_name, name))
        return row[0] if row else None
    except Exception:                         # no such table
        return None


def own_history(db, now):
    """what WeeWX itself has measured, without the older reports an owner added: the first day, how many days in all, and how many of this year before today.
    From the small table with one line a day, so it takes no time"""
    days = [time.strftime('%Y-%m-%d', time.localtime(t + 43200)) for (t,) in db.genSql('SELECT dateTime FROM %s_day_outTemp WHERE count > 0 ORDER BY dateTime' % db.table_name)]
    today = time.strftime('%Y-%m-%d', time.localtime(now))
    days = [d for d in days if d < today]
    return {'first': days[0], 'days': len(days), 'year': int(today[:4]), 'this_year': sum(d[:4] == today[:4] for d in days)} if days else None


def own_words(notes):
    """{name of a sensor: [state, words]}: for an owner whose sensor has a stand-in, so that nothing ever is missing in the history. notes/own_sensors.py is a small
    program of the owner's own with  words()  in it. Nobody else has such a file"""
    p = os.path.join(notes or '', 'own_sensors.py')
    if not notes or not os.path.isfile(p):
        return {}
    import importlib.util
    s = importlib.util.spec_from_file_location('aurora_own_sensors', p)
    m = importlib.util.module_from_spec(s)
    s.loader.exec_module(m)
    return {str(k): [str(v[0]), str(v[1])[:120]] for k, v in (m.words() or {}).items()}


class AuroraGenerator(weewx.reportengine.ReportGenerator):
    """Writes aurora-extra.json every time WeeWX makes its reports."""

    def run(self):
        db = self.db_binder.get_manager(self.config_dict.get('StdReport', {}).get('data_binding', 'wx_binding'))
        now = self.gen_ts or db.lastGoodStamp()
        if not now:
            log.info('Aurora: the weather database is empty, so there is nothing to send yet')
            return
        out = collect(db, now, self.config_dict.get('WeewxAurora', {}))
        out.update(about_station(self.config_dict))
        site = self.config_dict.get('WeewxAurora', {}).get('Website', {})
        latest = newest_release(site, str(out.get('station') or ''))
        if latest and latest.get('others'):
            out['newest'] = latest['others']
        if latest and latest.get('version'):
            out['aurora_latest'], out['aurora_news'] = latest['version'], latest.get('news', [])
        try:
            from user import aurora_radio
            radio = aurora_radio.station(site, os.path.join(self.config_dict['WEEWX_ROOT'], self.skin_dict['HTML_ROOT'], 'aurora'))
            if radio:
                out['radio'] = radio
        except Exception as e:                # the numbers go out without it
            log.error('aurora_extra: the weather radio: %s', e)
        try:
            from user import aurora_air
            air = aurora_air.station(site)
            if air:
                out['air'] = air
        except Exception as e:                # the numbers go out without it
            log.error('aurora_extra: the air quality: %s', e)
        folder = os.path.join(self.config_dict['WEEWX_ROOT'], self.skin_dict['HTML_ROOT'])
        try:
            out['sure'] = believable(db, now, columns(db))
        except Exception as e:                # then there are no record alerts, and the numbers go out without it
            log.error('aurora_extra: the check for the record alerts: %s', e)
        try:
            out['mine'] = own_history(db, now)
        except Exception as e:                # the website then goes by its reports alone
            log.error('aurora_extra: how long WeeWX has measured: %s', e)
        try:
            with open(os.path.join(site['notes'], 'begun')) as f:              # when Aurora was first put in, written by the setup
                begun = float(f.read())
            out['silent'] = silent(db, now, columns(db), begun)
            if out['silent']:
                out['silent_since'] = last_seen(db, out['silent'])
        except (OSError, KeyError, ValueError):                                # not known: nothing is left out
            pass
        except Exception as e:
            log.error('aurora_extra: the silent sensors: %s', e)
        try:
            out['watch'] = aurora_diary.watch(db.genSql, db.table_name, now, columns(db), {s['id']: s['name'] for s in out['sensors'] if s['id'] not in ADD_UP | LAST_TODAY}, lambda k: older(db, k))
            words = own_words(site.get('notes'))
            for w in out['watch']:
                if w['name'] in words:
                    w['state'], w['words'] = words[w['name']]
        except Exception as e:                # the Station page then goes without that box
            log.error('aurora_extra: how the sensors are doing: %s', e)
        try:
            from user import aurora_snow
            aurora_snow.keep(site, aurora_snow.options(self.config_dict), os.path.join(folder, 'aurora'))
        except Exception as e:                # the numbers go out without it
            log.error('aurora_extra: the snowfall: %s', e)
        try:
            from user import aurora_normals
            aurora_normals.keep(site, os.path.join(folder, 'aurora'))
        except Exception as e:                # the numbers go out without it
            log.error("aurora_extra: NOAA's normals: %s", e)
        os.makedirs(folder, exist_ok=True)
        path = os.path.join(folder, FILE_NAME)
        with open(path + '.tmp', 'w', encoding='utf-8') as f:
            json.dump(out, f, ensure_ascii=False)
        os.replace(path + '.tmp', path)       # in one step, so an upload never catches half a file
        log.info('aurora_extra: wrote %s with %d extra sensors', FILE_NAME, len(out['sensors']))
        if threading.current_thread() is not threading.main_thread():          # WeeWX itself, and not a report that somebody makes by hand
            aurora_diary.after_round(site.get('notes'), db, now, columns(db), {s['id']: s['name'] for s in out['sensors']})
        headline = self.config_dict.get('WeewxAurora', {}).get('Headline', {})
        if to_bool(headline.get('enable', False)):
            try:
                from user import aurora_forecast as f
                f.configure(site['latitude'], site['longitude'], site['town'], site.get('place', ''), site['timezone'], site.get('address', ''),
                            os.path.join(folder, 'aurora'), site['notes'], headline.get('claude_key', ''))
                f.start()
            except Exception as e:
                log.error('aurora_extra: the headline maker did not start: %s', e)


def found(db, now, days=7):
    """The extra sensors with a reading in the last few days: [(name, newest reading, unit label)]."""
    out = []
    for name in sorted(columns(db)):
        if not is_extra(name):
            continue
        value, us_units = newest(db, name, now, now - days * 86400)
        if value is None:
            continue
        try:
            value, digits, label = in_us_units(value, name, us_units)
            out.append((name, '%.*f' % (digits, value), label))
        except (KeyError, TypeError, ValueError):
            continue                          # text, or something WeeWX has no unit for
    return out


def main():
    import weecfg
    if len(sys.argv) != 2 or sys.argv[1].startswith('-'):
        sys.exit('Usage: python3 -m user.aurora_extra /path/to/weewx.conf')
    _, config_dict = weecfg.read_config(sys.argv[1])
    with weewx.manager.open_manager_with_config(config_dict, 'wx_binding') as db:
        now = db.lastGoodStamp()
        if not now:
            sys.exit('The weather database is empty.')
        rows = found(db, now)
        print('Newest record: %s' % time.strftime('%b %d, %Y %H:%M', time.localtime(now)))
        if not rows:
            print('No extra sensors have reported in the last 7 days.')
        for name, value, label in rows:
            print('%-28s %s%s' % (name, value, label))


if __name__ == '__main__':
    main()
