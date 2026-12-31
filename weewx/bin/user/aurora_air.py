# aurora_air.py - finds the closest place with official air quality readings, so nobody has to look one up.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.7   31-Dec-2026
# Revision history
#   0.8.7  31-Dec-2026  once an hour instead of every half hour, and each website at its own moment
#   0.8.4  31-Dec-2026  a look without an answer goes in the diary
#   0.4.4  28-Dec-2026  first version
"""
Once an hour, on its own thread, one file is read: the newest readings of all reporting areas of AirNow, the air quality program of the EPA
(docs.airnowapi.org/docs/ReportingAreaFactSheet.pdf). The closest area with a fresh reading is used, at most 50 miles away.
The agency that measures there is named in the same file, so each website credits its own agency.
AirNow asks that its readings are shown as they are, with credit, and are called preliminary. Please keep it that way.
The answer is kept in air.json in Aurora's notes folder and goes along in aurora-extra.json. Without an answer the last one stays, for 6 hours.

To only look, without changing anything:   python3 aurora_air.py LATITUDE LONGITUDE
"""
import calendar
import json
import logging
import os
import sys
import threading
import time

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

try:
    from user.aurora_radio import about, fetch, miles
except ImportError:                           # started by hand, from its own folder
    from aurora_radio import about, fetch, miles

log = logging.getLogger(__name__)

READINGS = 'https://files.airnowtech.org/airnow/today/reportingarea.dat'
FARTHEST = 50                                 # miles
OLDEST = 6 * 3600                             # an older reading is not "now"
EVERY = 3600                                  # seconds
FEWEST = 50                                   # there are hundreds of areas. Fewer: the file has changed, and a guess would be worse than the last answer
KINDS = {'PM2.5': 'pm25', 'PM10': 'pm10', 'OZONE': 'o3'}
ZONES = {'AST': -4, 'ADT': -3, 'EST': -5, 'EDT': -4, 'CST': -6, 'CDT': -5, 'MST': -7, 'MDT': -6, 'PST': -8, 'PDT': -7, 'HST': -10}


def areas(text, now):
    """[{area, state, lat, lon, source, time, pm25, pm10, o3}] with the fresh hourly readings of every reporting area"""
    out, agency = {}, {}
    for line in text.splitlines():
        c = [x.strip() for x in line.split('|')]
        if len(c) < 17:
            continue
        key = c[7], c[8]
        if c[16]:
            agency.setdefault(key, c[16])     # the forecast lines of an area name its agency too
        if c[5] != 'O' or c[11].upper() not in KINDS:
            continue
        try:
            lat, lon, value = float(c[9]), float(c[10]), int(c[12])
            local = calendar.timegm(time.strptime(c[1] + ' ' + c[2], '%m/%d/%y %H:%M'))
        except ValueError:
            continue
        when = local - 3600 * ZONES.get(c[3].upper(), round(lon / 15.0))
        if not 0 <= value <= 500 or not -7200 <= now - when <= OLDEST:
            continue
        a = out.setdefault(key, {'area': c[7], 'state': c[8], 'lat': lat, 'lon': lon, 'time': 0})
        a[KINDS[c[11].upper()]] = value
        a['time'] = max(a['time'], when)
    for key, a in out.items():
        a['source'] = agency.get(key, '')
    return list(out.values())


def nearby(found, lat, lon):
    """the areas within reach, the closest one first, ready for the website"""
    out = sorted(((miles(lat, lon, a['lat'], a['lon']), a) for a in found), key=lambda x: x[0])
    return [dict({k: v for k, v in a.items() if k not in ('lat', 'lon')}, miles=about(d)) for d, a in out if d <= FARTHEST]


def look(lat, lon):
    found = areas(fetch(READINGS), time.time())
    if len(found) < FEWEST:
        raise ValueError('the list could not be understood (%d places)' % len(found))
    return nearby(found, lat, lon)


_asking = threading.Lock()


def station(site):
    """The air quality for the website, from a small file, or None. When that is an hour old, it is looked up again on its own thread."""
    try:
        notes, lat, lon = site['notes'], float(site['latitude']), float(site['longitude'])
    except (KeyError, TypeError, ValueError):
        return None
    path, here = os.path.join(notes, 'air.json'), '%.4f,%.4f' % (lat, lon)
    try:
        with open(path) as f:
            had = json.load(f)
        if had['here'] != here:               # the weather station has moved
            had = {}
    except (OSError, ValueError, KeyError, TypeError):
        had = {}

    wait = aurora_diary.own_moment(lat, lon) if had and threading.current_thread() is not threading.main_thread() else 0      # the first look, and one by hand, right away

    def ask():
        try:
            time.sleep(wait)
            new = {'here': here, 'air': had.get('air'), 'next': time.time() + EVERY - 60}
            try:
                found = look(lat, lon)
                if found or time.time() - (new['air'] or {}).get('time', 0) > OLDEST:
                    new['air'] = found[0] if found else None
                log.info('aurora_air: %s', '%(area)s %(state)s, about %(miles)d miles' % found[0] if found else 'no fresh readings within %d miles' % FARTHEST)
                aurora_diary.good(notes, 'air')
            except Exception as e:
                log.info('aurora_air: could not look for the air quality: %s', e)
                aurora_diary.bad(notes, 'air', e)
            with open(path + '.tmp', 'w') as f:
                json.dump(new, f)
            os.replace(path + '.tmp', path)
        except OSError as e:
            log.info('aurora_air: %s', e)
        finally:
            _asking.release()

    if not 0 < had.get('next', 0) - time.time() <= EVERY and _asking.acquire(False):
        threading.Thread(target=ask, name='AuroraAir', daemon=True).start()
    return had.get('air')


def main():
    try:
        lat, lon = float(sys.argv[1]), float(sys.argv[2])
    except (IndexError, ValueError):
        sys.exit('Usage: python3 aurora_air.py LATITUDE LONGITUDE     for example 43.73 -75.71')
    try:
        found = look(lat, lon)
    except Exception as e:
        sys.exit('PROBLEM: the list could not be read from this computer: %s' % e)
    for i, a in enumerate(found[:5]):
        print('%s %-32s about %2d miles   smoke %s  dust %s  ozone %s   %s' % ('->' if not i else '  ', a['area'] + ' ' + a['state'], a['miles'], *(a.get(k, '--') for k in ('pm25', 'pm10', 'o3')), a['source'] or 'agency not named'))
    print('GOOD: the list was read. The place with the arrow would be on the website.' if found else 'GOOD: the list was read. There are no fresh readings within %d miles, so there would be no air quality.' % FARTHEST)


if __name__ == '__main__':
    main()
