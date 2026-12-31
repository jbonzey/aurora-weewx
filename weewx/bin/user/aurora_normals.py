# aurora_normals.py - finds the closest official station with NOAA's 1991-2020 normals, so nobody has to look one up.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.8   31-Dec-2026
# Revision history
#   0.8.8  31-Dec-2026  the setup says which stations are usually warmer or colder, and why the first one is suggested
#   0.8.4  31-Dec-2026  a look without an answer goes in the diary
#   0.8.3  31-Dec-2026  the setup gives the real distance, and the height against the owner's own
#   0.6.0  28-Dec-2026  ask() is used by the snowfall too
#   0.5.0  28-Dec-2026  first version
"""
The normal high, low and rain for every day of the year (366 rows), and the normal rain of each month. They come from the database of the Regional
Climate Centers, data.rcc-acis.org, free and without a key. NOAA makes new normals once in ten years, so this is read once and then kept, in
normals.json in Aurora's notes folder. It is only read again when the weather station moves, or when the owner picks another station in the setup. The website gets a copy, aurora/normals.json.
A failed look is tried again after 3 hours. Until then the website leaves the normals out.

These are never mixed with the station's own readings: the website uses them only under NOAA's name.

To only look, without changing anything:   python3 aurora_normals.py LATITUDE LONGITUDE
"""
import datetime
import json
import logging
import math
import os
import re
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

log = logging.getLogger(__name__)

SERVICE = os.environ.get('AURORA_NORMALS', 'https://data.rcc-acis.org/')
FARTHEST = 50                                 # miles
AGAIN = 3 * 3600                              # seconds, after a failed look
FILE_NAME = 'normals.json'
LEAP = 2024                                   # any leap year: a normal belongs to a date, not to a year
SHORT = {'Intl': 'International', 'Ap': 'Airport', 'Airp': 'Airport', 'Arpt': 'Airport', 'Rgnl': 'Regional', 'Muni': 'Municipal', 'Cnty': 'County', 'Univ': 'University', 'Wso': '', 'Wfo': '', 'Asos': ''}


def miles(lat1, lon1, lat2, lon2):
    a, b, c, d = (math.radians(x) for x in (lat1, lon1, lat2, lon2))
    return 7917.5 * math.asin(math.sqrt(math.sin((c - a) / 2) ** 2 + math.cos(a) * math.cos(c) * math.sin((d - b) / 2) ** 2))


def about(far):
    """a round number, so nobody can work out where the station is"""
    return max(5, int(5 * round(far / 5.0)))


def ask(what, params, key='data'):
    """one question to the service. Raises ValueError with its own words when it does not like the question"""
    data = urllib.parse.urlencode({'params': json.dumps(params, separators=(',', ':'))}).encode()
    r = urllib.request.Request(SERVICE + what, data=data, headers={'User-Agent': 'Aurora for WeeWX', 'Accept': 'application/json'})
    try:
        with urllib.request.urlopen(r, timeout=60) as f:
            t = f.read(5000000).decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        if e.code != 400:
            raise
        raise ValueError(e.read(300).decode('utf-8', 'replace').strip() or 'the question was refused')
    d = json.loads(t)
    if not isinstance(d, dict) or d.get('error') or key not in d:
        raise ValueError(str(d.get('error') if isinstance(d, dict) else d)[:200])
    return d


def number(v):
    """a number out of the answer, or None. M = missing, T = a trace of rain"""
    v = str(v).strip()
    if v == 'T':
        return 0.0
    try:
        return float(v)
    except ValueError:
        return None


def elems(*names):
    return [dict({'name': n, 'normal': '91'}, **({} if n == 'pcpn' else {'prec': 1})) for n in names]      # 91 = the normals of 1991-2020


def neat(name):
    """WORCESTER REGIONAL AIRPORT -> Worcester Regional Airport,  SOUTHBRIDGE 3 SW -> Southbridge 3 SW"""
    out = []
    for w in name.split():
        w = w if re.match(r'\d+[NSEW]{1,3}$', w) or w in ('N', 'S', 'E', 'W', 'NE', 'NW', 'SE', 'SW', 'NNE', 'ENE', 'ESE', 'SSE', 'SSW', 'WSW', 'WNW', 'NNW', 'AFB') else w.capitalize()
        out.append(SHORT.get(w, w))
    return ' '.join(x for x in out if x)


def around(lat, lon):
    """the official stations with normals within reach, the closest one first: [(miles, name, station number, feet above sea level)]"""
    up = FARTHEST / 69.0
    side = up / max(math.cos(math.radians(lat)), 0.2)
    box = ','.join('%.3f' % x for x in (lon - side, lat - up, lon + side, lat + up))
    d = ask('MultiStnData', {'bbox': box, 'date': '%d-07-01' % LEAP, 'meta': 'name,ll,elev,sids', 'elems': elems('maxt', 'mint', 'pcpn')})
    out = []
    for s in d['data']:
        try:
            m = s['meta']
            v = s['data'][0] if s['data'] and isinstance(s['data'][0], list) else s['data']
            if len(v) < 3 or None in [number(x) for x in v[-3:]]:
                continue
            far = miles(lat, lon, float(m['ll'][1]), float(m['ll'][0]))
            sid = next((x for x in m['sids'] if x.endswith(' 6')), m['sids'][0])
            if far <= FARTHEST:
                out.append((far, neat(m['name']), sid, number(m.get('elev'))))
        except (KeyError, IndexError, TypeError, ValueError):
            continue
    return sorted(out, key=lambda x: x[0])


def year_of(sid):
    """({'01-01': [high, low, rain], ...} with 366 days, [normal rain of each month])"""
    q = {'sid': sid, 'sdate': '%d-01-01' % LEAP, 'edate': '%d-12-31' % LEAP, 'meta': 'name', 'elems': elems('maxt', 'mint', 'pcpn')}
    try:
        rows = ask('StnData', q)['data']
    except ValueError:                        # without the decimal, then
        rows = ask('StnData', dict(q, elems=[{'name': e['name'], 'normal': '91'} for e in q['elems']]))['data']
    raw = {r[0][5:10].replace('/', '-'): [number(x) for x in r[1:4]] for r in rows}
    near = [raw.get(k) for k in ('02-28', '03-01')]
    if '02-29' in raw and None not in near and all(len(v) == 3 and None not in v for v in near):       # NOAA has no normal rain for February 29: halfway between its neighbors
        raw['02-29'] = [(near[0][i] + near[1][i]) / 2 if v is None else v for i, v in enumerate(raw['02-29'])]
    days = {}
    for k, v in raw.items():
        if len(v) == 3 and None not in v and -60 < v[1] < v[0] < 125 and 0 <= v[2] < 3:
            days[k] = [round(v[0], 1), round(v[1], 1), round(v[2], 2)]
    want = {(datetime.date(LEAP, 1, 1) + datetime.timedelta(i)).strftime('%m-%d') for i in range(366)}
    if set(days) != want:
        raise ValueError('only %d of the 366 days are there' % len(set(days) & want))
    rain = [round(sum(v[2] for k, v in days.items() if k[:2] == '%02d' % m), 2) for m in range(1, 13)]
    try:                                      # NOAA's own number for the month is a little better than adding up rounded days
        q = {'sid': sid, 'sdate': '%d-01' % LEAP, 'edate': '%d-12' % LEAP, 'meta': 'name', 'elems': [{'name': 'pcpn', 'interval': 'mly', 'duration': 'mly', 'reduce': 'sum', 'normal': '91'}]}
        got = [number(r[1]) for r in ask('StnData', q)['data']]
        if len(got) == 12 and all(g is not None and abs(g - r) <= max(0.4, 0.2 * r) for g, r in zip(got, rain)):
            rain = [round(g, 2) for g in got]
    except (ValueError, IndexError, TypeError) as e:
        log.info('aurora_normals: the rain of each month is added up from the days: %s', e)
    return days, rain


def choices(lat, lon, feet_here=None):
    """for the setup, the closest first: [(station number, words, why)]. why is only with the first one, the one we suggest. Lower places are usually warmer, and
    higher ones colder, so the height counts as much as the miles"""
    L = [(far, name, sid, feet, None if feet is None or feet_here is None else feet - feet_here) for far, name, sid, feet in around(lat, lon)[:5]]
    away = lambda d: '%s feet %s than you' % (format(int(abs(d)), ','), 'higher' if d > 0 else 'lower')
    than = lambda d: 'colder' if d > 0 else 'warmer'

    def words(far, name, sid, feet, d):
        up = '' if feet is None else ', %s feet up' % format(int(feet), ',') if d is None else ', about as high up as you are' if abs(d) < 75 else ', ' + away(d) + (', usually %s' % than(d) if abs(d) > 250 else '')
        return '%s, about %d miles away%s' % (name, max(1, round(far)), up)

    def why():
        name, d = L[0][1], L[0][4]
        if d is None or abs(d) <= 250:
            return 'Suggested because %s is the closest%s.' % (name, '' if d is None else ' and about as high up as you are' if abs(d) < 75 else ' and close to your own height')
        better = next((x for x in L[1:] if x[4] is not None and abs(x[4]) <= 250), None)
        return '%s is the closest, but it is %s, so it is usually %s there. %s' % (name, away(d), than(d), '%s is farther away, but close to your own height, so it may fit better.' % better[1] if better else 'None of the others is close to your own height.' if len(L) > 1 else '')
    return [(x[2], words(*x), '' if i else why().strip()) for i, x in enumerate(L)]


def look(lat, lon, wish=''):
    """the normals of the station the owner picked in the setup (wish, its number), else of the closest one. None = there is none within reach"""
    trouble = None
    L = around(lat, lon)
    for far, name, sid, _ in [x for x in L if x[2] == wish] + L[:3]:
        try:
            days, rain = year_of(sid)
            return {'v': 1, 'name': name, 'miles': about(far), 'years': '1991-2020', 'days': days, 'rain': rain}
        except ValueError as e:
            trouble = e
            log.info('aurora_normals: %s: %s', name, e)
    if trouble:
        raise trouble
    return None


_asking = threading.Lock()


def _read(path):
    try:
        with open(path, encoding='utf-8') as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def _write(path, data):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path + '.tmp', 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, separators=(',', ':'))
    os.replace(path + '.tmp', path)           # in one step, so an upload never catches half a file


def keep(site, folder, wait=False):
    """Sees to it that the website has the normals. Only when there are none for this place yet, they are looked up: on their own thread, or here and now
    (wait, used by the setup). Returns the normals, or None."""
    try:
        notes, lat, lon = site['notes'], float(site['latitude']), float(site['longitude'])
    except (KeyError, TypeError, ValueError):
        return None
    wish = str(site.get('normals') or '')
    path, here = os.path.join(notes, FILE_NAME), '%.4f,%.4f %s' % (lat, lon, wish)
    had = _read(path)

    def find():
        try:
            new = {'here': here, 'normals': None}
            try:
                new['normals'] = look(lat, lon, wish)
                if new['normals']:
                    _write(os.path.join(folder, FILE_NAME), new['normals'])
                log.info('aurora_normals: %s', '%(name)s, about %(miles)d miles' % new['normals'] if new['normals'] else 'no station with normals within %d miles' % FARTHEST)
                aurora_diary.good(notes, 'normals')
            except Exception as e:
                new['next'] = time.time() + AGAIN
                log.info('aurora_normals: could not look for the normals: %s', e)
                aurora_diary.bad(notes, 'normals', e)
            _write(path, new)
            return new['normals']
        except OSError as e:
            log.info('aurora_normals: %s', e)
        finally:
            _asking.release()

    if had.get('here') == here and (had.get('normals') or 'next' not in had):          # found, or there is none near this place
        if had.get('normals') and _read(os.path.join(folder, FILE_NAME)) != had['normals']:
            _write(os.path.join(folder, FILE_NAME), had['normals'])
        return had.get('normals')
    if had.get('here') != here or wait or not 0 < had.get('next', 0) - time.time() <= AGAIN:
        if _asking.acquire(False):
            if wait:
                return find()
            threading.Thread(target=find, name='AuroraNormals', daemon=True).start()
    return None


def main():
    try:
        lat, lon = float(sys.argv[1]), float(sys.argv[2])
    except (IndexError, ValueError):
        sys.exit('Usage: python3 aurora_normals.py LATITUDE LONGITUDE     for example 43.73 -75.71')
    try:
        L = around(lat, lon)
        for i, (far, name, sid, feet) in enumerate(L[:5]):
            print('%s %-36s about %2d miles, %5s feet up   %s' % ('->' if not i else '  ', name, far, '--' if feet is None else format(int(feet), ','), sid))
        if not L:
            print('GOOD: the list was read. There is no station with normals within %d miles, so the website would leave them out.' % FARTHEST)
            return
        n = look(lat, lon)
    except Exception as e:
        sys.exit('PROBLEM: the normals could not be read from this computer: %s' % e)
    print('Used: %s, %s. Days: %d' % (n['name'], n['years'], len(n['days'])))
    for k in ('01-15', '02-29', '07-15', time.strftime('%m-%d')):
        print('  %s   normal high %5.1f   normal low %5.1f   rain %.2f' % ((k,) + tuple(n['days'][k])))
    print('  rain of each month: ' + ', '.join('%.2f' % r for r in n['rain']))
    print('GOOD: these would be on the website.')


if __name__ == '__main__':
    main()
