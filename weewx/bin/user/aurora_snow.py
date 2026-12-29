# aurora_snow.py - snowfall without a snow gauge: the official station's number of each day, past winters, and what spotters nearby report today.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.7.2   29-Dec-2026
# Revision history
#   0.7.2  29-Dec-2026  an official station that missed fewer days in the last 5 winters is suggested before one that is a little closer
#   0.6.0  28-Dec-2026  first version
"""
A weather station can not measure snow, so the owner picks in the setup where the numbers come from ([WeewxAurora] [[Snow]] in weewx.conf):
    mode      auto = the official station, hand = the owner types them in on the website, none = no snow anywhere; then nothing is ever looked up
    station   the official station's number, for example "USW00094746 6"
    today     closest = the closest spotter report, towns = the towns below, best one first, nothing = no number until the official one is in
    towns     Auburn, Oxford
    otherwise when none of the towns has reported today: nothing, or closest

Official numbers come from the database of the Regional Climate Centers, data.rcc-acis.org: 20 past winters once, then the last 30 days (and every
day of this winter that is still missing) again each day, because numbers are sometimes corrected, and volunteer stations can be late.
Spotter reports are the storm reports and snowfall lists of the National Weather Service. They are only for today and are never kept.
All of it goes to the website as aurora/snow.json. What the owner types in stays in a file of its own on the website, aurora/snow-typed.json. This
program only reads that one, to keep a copy here.

It never touches the weather database or the monthly reports.

To only look, without changing anything:   python3 aurora_snow.py LATITUDE LONGITUDE [TOWN TOWN ...]
"""
import datetime
import json
import logging
import os
import re
import sys
import threading
import time
import urllib.parse
import urllib.request

if __name__.startswith('user.'):
    from user.aurora_normals import ask, miles, neat, number
else:                                         # started by hand, or by the setup of a new release: the file beside this one, never an older one that is in WeeWX
    from aurora_normals import ask, miles, neat, number

log = logging.getLogger(__name__)

NWS = os.environ.get('AURORA_NWS', 'https://api.weather.gov')
IEM = os.environ.get('AURORA_IEM', 'https://mesonet.agron.iastate.edu')
FARTHEST = 40                                 # miles, the official station
NEAR = 15                                     # miles, a spotter
NAMED = 25                                    # miles, a report from a town the owner named (another town of that name is farther away)
FRESH = 4 * 3600                              # seconds, a spotter's report
WINTERS = 20
LEAP = 2024
OFFICE, VOLUNTEER = 1, 2                      # airport or weather office (a day is midnight to midnight), volunteer station (morning to morning)
FILE_NAME = 'snow.json'


# ------------------------------------------------------------------ the official station
def winter(day):
    """the year a winter starts in: July to June, the way the National Weather Service counts snow"""
    return int(day[:4]) - (int(day[5:7]) < 7)


def amount(v):
    """inches, or None. T = a trace counts as 0, M = missing, 0.5A = the snow of several days in one number, S = that number comes later"""
    v = str(v).strip()
    return number(v[:-1] if v.endswith('A') else v)


def days_of(sid, first, last):
    """[(day, inches or None)]"""
    d = ask('StnData', {'sid': sid, 'sdate': str(first), 'edate': str(last), 'elems': 'snow', 'meta': 'name'})
    return [(r[0], amount(r[1])) for r in d['data']]


def around(lat, lon, today=None):
    """official stations that measure snow, the most fitting one first: [{sid, name, miles, feet, kind, since, last}]. Only those that count nearly
    every winter day and are up to date. A volunteer who stopped, or who sends the numbers once a month, would leave the website without snow for weeks"""
    import math
    from concurrent.futures import ThreadPoolExecutor
    today = today or datetime.date.today()
    up = FARTHEST / 69.0
    side = up / max(math.cos(math.radians(lat)), 0.2)
    m = ask('StnMeta', {'bbox': ','.join('%.3f' % x for x in (lon - side, lat - up, lon + side, lat + up)), 'elems': 'snow', 'sdate': str(today - datetime.timedelta(400)),
                        'edate': str(today), 'meta': 'name,sids,ll,elev,valid_daterange'}, 'meta')
    found = []
    for s in m['meta']:
        try:
            ids = {x.rsplit(' ', 1)[1]: x for x in s['sids']}
            span = s['valid_daterange'][0]
            kind = OFFICE if '5' in ids or '3' in ids else VOLUNTEER if '2' in ids else 0
            far = miles(lat, lon, float(s['ll'][1]), float(s['ll'][0]))
            if kind and far <= FARTHEST and len(span) == 2:                # 6 = a number that belongs to one station only. Two airports can share their letters
                found.append({'sid': ids.get('6') or ids.get('2') or ids.get('3') or ids['5'], 'name': neat(s['name']), 'miles': far, 'feet': number(s.get('elev')), 'kind': kind, 'since': int(span[0][:4])})
        except (KeyError, IndexError, TypeError, ValueError):
            continue
    found.sort(key=lambda s: s['miles'])
    tries = [s for s in found if s['kind'] == OFFICE][:4] + [s for s in found if s['kind'] == VOLUNTEER][:10]

    def judge(s):
        try:
            D = days_of(s['sid'], today - datetime.timedelta(1826), today - datetime.timedelta(1))
        except Exception as e:
            log.info('aurora_snow: %s: %s', s['name'], e)
            return None
        got = [d for d, v in D if v is not None]

        def share(start):                                        # percent of the winter days with a number. The last days can still come
            W = [v is not None for d, v in D[:-10] if d >= start and d[5:7] in ('11', '12', '01', '02', '03')]
            return 100.0 * sum(W) / len(W) if W else 0
        s['share'] = share(str(today - datetime.timedelta(730)))
        s['kept'] = min(s['share'], share(got[0])) if got and got[0] > str(today - datetime.timedelta(1800)) else share('')      # 5 winters; a younger station: since its first number
        s['last'] = got[-1] if got else ''
        s['late'] = (today - datetime.date.fromisoformat(s['last'])).days if got else 9999
        month = sum(v is not None for _, v in D[-32:-2])
        # in summer some volunteers take a break, so then only the winters count
        s['good'] = s['share'] >= 90 and (s['late'] <= 7 and month >= 21 if today.month in (12, 1, 2, 3, 4) else s['late'] <= 230)
        return s
    with ThreadPoolExecutor(4) as pool:
        L = [s for s in pool.map(judge, tries) if s and s['good']]
    # an airport or weather office is worth a few more miles, and so is a station with many winters. Every percent of missing days counts as one mile more
    return sorted(L, key=lambda s: s['miles'] + 100 - s['kept'] + (0 if s['kind'] == OFFICE else 6) + (0 if s['since'] <= today.year - 10 else 15))


def ago(day, today=None):
    """yesterday, 3 days ago"""
    n = ((today or datetime.date.today()) - datetime.date.fromisoformat(day)).days
    return 'today' if n <= 0 else 'yesterday' if n == 1 else '%d days ago' % n


def choices(lat, lon):
    """[(station number, words)] of the best five, for the setup"""
    return [(s['sid'], '%s, about %d miles away%s. Reported %d%% of winter days. %sNewest number: %s' % (s['name'], max(1, round(s['miles'])), '' if s['feet'] is None else ', %s feet up' % format(int(s['feet']), ','), int(s['kept']),
                                                                            'A volunteer measures once a day, in the morning. ' if s['kind'] == VOLUNTEER else '', ago(s['last']))) for s in around(lat, lon)[:5]]


def about(sid):
    """name, kind and place of one station"""
    s = ask('StnMeta', {'sids': sid, 'meta': 'name,sids,ll,elev'}, 'meta')['meta'][0]
    ids = {x.rsplit(' ', 1)[-1] for x in s['sids']}
    return {'name': neat(s['name']), 'kind': OFFICE if ids & {'5', '3'} else VOLUNTEER, 'lat': float(s['ll'][1]), 'lon': float(s['ll'][0])}


def normals_of(sid):
    """NOAA's 1991-2020 normal snow of each month, or None when this station has none"""
    d = ask('StnData', {'sid': sid, 'sdate': '%d-01' % LEAP, 'edate': '%d-12' % LEAP, 'meta': 'name', 'elems': [{'name': 'snow', 'interval': 'mly', 'duration': 'mly', 'reduce': 'sum', 'normal': '91', 'prec': 1}]})
    v = [number(r[1]) for r in d['data']]
    return [round(x, 1) for x in v] if len(v) == 12 and None not in v and all(0 <= x < 300 for x in v) else None


# ------------------------------------------------------------------ what spotters report today
def web(url):
    r = urllib.request.Request(url, headers={'User-Agent': 'Aurora for WeeWX', 'Accept': 'application/geo+json, application/json, */*'})
    with urllib.request.urlopen(r, timeout=30) as f:
        return json.loads(f.read(8000000).decode('utf-8', 'replace'))


WAY = r'(?:\d+(?:\.\d+)?\s+[NSEW]{1,3})'


def town_of(text):
    """'1 N Rutland' -> Rutland, 'Buckland 1.8 ESE' -> Buckland, 'Worcester AP' -> Worcester Airport"""
    t = re.sub(r'\s+', ' ', str(text)).strip(' ,.')
    t = re.sub(r'^%s\s+' % WAY, '', t)
    t = re.sub(r'\s+%s$' % WAY, '', t)
    t = re.sub(r'\b(AP|Arpt|Airp)\b\.?', 'Airport', t)
    return t if re.search('[a-z]', t) else t.title()


def daily(source, words):
    """once a day, in the morning, over the 24 hours before? Else it is the snow of this storm so far"""
    return bool(re.search(r'co-?op|cocorahs', source, re.I) or re.search(r'SNOW_?24|24[ -]?hour', words, re.I))


def storm_reports(office, start, end, lat, lon):
    """the local storm reports, from the archive of Iowa State University. They have the name of the town"""
    out = []
    q = urllib.parse.urlencode({'wfos': office, 'sts': start.strftime('%Y-%m-%dT%H:%MZ'), 'ets': end.strftime('%Y-%m-%dT%H:%MZ')}, safe=':')
    for f in web(IEM + '/geojson/lsr.geojson?' + q).get('features', []):
        p = f.get('properties') or {}
        kind = str(p.get('typetext', '')).upper()
        if 'SNOW' not in kind or 'DRIFT' in kind or 'SQUALL' in kind:
            continue
        try:
            y, x, v = float(p['lat']), float(p['lon']), float(p['magf'])
            t = datetime.datetime.strptime(p['valid'][:16], '%Y-%m-%dT%H:%M').replace(tzinfo=datetime.timezone.utc).timestamp()
        except (KeyError, TypeError, ValueError):
            continue
        src, note = str(p.get('source') or ''), str(p.get('remark') or '')
        out.append({'t': t, 'in': v, 'town': town_of(p.get('city') or ''), 'lat': y, 'lon': x, 'day': daily(src, note)})
    return out


LINE = re.compile(r'(\d{1,2}/\d{1,2}/\d{4}),\s*(\d{3,4})\s*([AP]M),([^\n]*?),\s*(-?\d+\.\d+),\s*(-?\d+\.\d+),\s*(SNOW\w*),\s*([\d.]+|T),\s*Inch[^,]*,\s*([^,\n]*),?\s*([^,\n]*)', re.I)


def list_reports(text):
    """the machine lines at the end of a snowfall list. Their town is often blank, and what stands before it is the COUNTY, which can have the name of a town"""
    out = []
    for day, clock, half, place, y, x, kind, v, source, words in LINE.findall(text):
        if 'DEPTH' in kind.upper():
            continue
        try:
            t = datetime.datetime.strptime('%s %s%s' % (day, clock.zfill(4), half.upper()), '%m/%d/%Y %I%M%p').timestamp()
            v = 0.0 if v.upper() == 'T' else float(v)
        except ValueError:
            continue
        p = [w.strip() for w in place.split(',')] + ['', '', '']
        out.append({'t': t, 'in': v, 'town': town_of(p[2]), 'county': p[1], 'lat': float(y), 'lon': float(x), 'day': daily(source, kind + ' ' + words)})
    return out


def spotter_lists(office, since):
    out = []
    for p in web(NWS + '/products/types/PNS/locations/' + office).get('@graph', [])[:25]:
        try:
            if datetime.datetime.fromisoformat(p['issuanceTime']).timestamp() >= since:
                out += list_reports(web(p['@id'] if NWS == 'https://api.weather.gov' else NWS + '/products/' + p['id']).get('productText') or '')
        except (KeyError, TypeError, ValueError):
            continue
    return out


def together(storm, lists, lat, lon):
    """Most measurements come in twice: as a storm report with the town, and in a list with the finer position. Each counts once, with the best of both"""
    out = [dict(r) for r in storm]
    for r in lists:
        twin = next((s for s in out if abs(s['t'] - r['t']) <= 90 and abs(s['in'] - r['in']) < 0.051 and miles(s['lat'], s['lon'], r['lat'], r['lon']) <= 1.5), None)
        if twin:
            twin.update(lat=r['lat'], lon=r['lon'], town=twin['town'] or r['town'], day=twin['day'] or r['day'])
        else:
            out.append(dict(r))
    seen, L = set(), []
    for r in out:
        key = (round(r['t'] / 60), r['in'], round(r['lat'], 2), round(r['lon'], 2))
        if key not in seen:
            seen.add(key)
            r['miles'] = miles(lat, lon, r['lat'], r['lon'])
            L.append(r)
    return L


def is_town(name, town):
    """a report from Worcester Airport or Oxford Center is from that town. One from West Boylston is not from Boylston: those are often two towns"""
    a, b = name.lower().split(), town.lower().split()
    return a[:len(b)] == b and all(w in ('center', 'airport', 'regional', 'municipal', 'international', 'village', 'coop', 'asos') for w in a[len(b):])


def typing_mistake(r, others):
    """60 inches where everybody around has 6. Real storms differ a lot from town to town, so only the impossible is left out"""
    near = {}
    for o in others:
        if o is not r and o['miles'] <= NEAR and miles(o['lat'], o['lon'], r['lat'], r['lon']) > 0.7:
            near[(round(o['lat'], 2), round(o['lon'], 2))] = o['in']
    if len(near) < 2:
        return False
    v = sorted(near.values())
    mid = (v[(len(v) - 1) // 2] + v[len(v) // 2]) / 2
    return r['in'] >= 3 * mid and r['in'] - mid >= 6


def choose(reports, today, towns, otherwise, now):
    """The report for today, or None.
      closest  the closest fresh one. About the same distance (a mile): the newer one
      towns    the first town on the list with a fresh one; the order is the owner's, miles do not count
    Nobody fresh: the best place that reported at all today. An older report from a better place stays up when the newer one shows less snow."""
    R = [r for r in reports if r['miles'] <= NAMED and not typing_mistake(r, reports)]
    ranks = []
    if today == 'towns':
        for r in R:
            i = next((i for i, t in enumerate(towns) if r['town'] and is_town(r['town'], t)), None)
            if i is not None:
                ranks.append((i, r))
    if today == 'closest' or (today == 'towns' and not ranks and otherwise == 'closest'):
        ranks = [(r['miles'], r) for r in R if r['miles'] <= NEAR]
    if not ranks:
        return None

    def best(L):
        top = min(k for k, _ in L) + (1.0 if isinstance(L[0][0], float) else 0)
        return max((x for x in L if x[0] <= top), key=lambda x: (x[1]['t'], x[1]['in']))
    fresh = [x for x in ranks if now - x[1]['t'] <= FRESH]
    if not fresh:
        return best(ranks)[1]
    pick = best(fresh)
    better = [x for x in ranks if x[0] < pick[0] and x[1]['in'] > pick[1]['in']]
    return best(better)[1] if better else pick[1]


def today_report(lat, lon, S, now=None, office=None):
    """{date, t, in, town, miles, day} for the website, or None"""
    now = now or time.time()
    start = datetime.datetime.fromtimestamp(now).replace(hour=0, minute=0, second=0, microsecond=0)
    office = office or web(NWS + '/points/%.4f,%.4f' % (lat, lon))['properties']['cwa']
    bad = 0
    storm = lists = []
    try:
        storm = storm_reports(office, start.astimezone(datetime.timezone.utc), datetime.datetime.fromtimestamp(now + 60, datetime.timezone.utc), lat, lon)
    except Exception as e:
        bad += 1
        log.info('aurora_snow: the storm reports: %s', e)
    try:
        lists = spotter_lists(office, start.timestamp())
    except Exception as e:
        bad += 1
        log.info('aurora_snow: the snowfall lists: %s', e)
    if bad == 2:
        raise OSError('no answer about the spotter reports')
    R = [r for r in together(storm, lists, lat, lon) if start.timestamp() <= r['t'] <= now + 600]
    r = choose(R, S.get('today', 'closest'), S.get('towns', []), S.get('otherwise', 'nothing'), now)
    if not r:
        return None
    return {'date': start.strftime('%Y-%m-%d'), 't': int(r['t']), 'in': round(r['in'], 1), 'town': r['town'] or (r.get('county') or 'Your') + ' County', 'day': bool(r['day'])}


# ------------------------------------------------------------------ keeping it, and sending it to the website
_busy = threading.Lock()


def _read(path):
    try:
        with open(path, encoding='utf-8') as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def _write(path, data):
    """in one step, so an upload never catches half a file, and only when something is different, so nothing is sent for nothing"""
    t = json.dumps(data, ensure_ascii=False, separators=(',', ':'), sort_keys=True)
    try:
        with open(path, encoding='utf-8') as f:
            if f.read() == t:
                return
    except OSError:
        pass
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path + '.tmp', 'w', encoding='utf-8') as f:
        f.write(t)
    os.replace(path + '.tmp', path)


def options(config):
    """[WeewxAurora] [[Snow]] of weewx.conf, or None when this website has no snow"""
    S = dict(config.get('WeewxAurora', {}).get('Snow', {}))
    if S.get('mode') not in ('auto', 'hand'):
        return None
    t = S.get('towns', [])
    S['towns'] = [x.strip() for x in (t if isinstance(t, (list, tuple)) else [t]) if x and x.strip()]
    return S


def history_file(notes, sid):
    """one for each station, so going back to an earlier choice loses nothing"""
    return os.path.join(notes, 'snow-%s.json' % re.sub(r'\W+', '-', sid))


def official(notes, sid, today=None):
    """the numbers of the official station, brought up to date. {name, kind, days: {day: inches or None}, normals}"""
    today = today or datetime.date.today()
    path = history_file(notes, sid)
    H = _read(path)
    last = today - datetime.timedelta(1)
    if not H.get('days'):
        H = dict(about(sid), sid=sid)
        first = datetime.date(winter(str(today)) - WINTERS, 1, 1)             # that January too, so its year is whole in the daily tables
        H['days'] = dict(days_of(sid, first, last))
        got = [d for d, v in H['days'].items() if v is not None]
        if not got:
            raise ValueError('%s has no snow numbers' % sid)
        H['days'] = {d: v for d, v in H['days'].items() if d >= min(got)}      # a younger station starts at its own first day
    else:
        first = last - datetime.timedelta(29)
        start = datetime.date(winter(str(last)), 7, 1)
        gone = [d for d in ((start + datetime.timedelta(i)).isoformat() for i in range((first - start).days)) if H['days'].get(d) is None and d >= min(H['days'])]
        end = max(H['days'])
        if gone or end < str(first):                                          # days of this winter that never came in, or this computer was off
            first = min([first] + [datetime.date.fromisoformat(d) for d in gone[:1] + [end]])
        for d, v in days_of(sid, first, last):
            if v is not None or d not in H['days']:                           # a number is corrected by a number, never by a gap
                H['days'][d] = v
    if 'normals' not in H:
        try:
            H['normals'] = normals_of(sid)
        except ValueError as e:                                               # the service says it has none
            H['normals'] = None
            log.info('aurora_snow: normal snow: %s', e)
    _write(path, H)
    return H


def for_website(H, S, report, today=None):
    """the small file: only days with snow, and the days without a number"""
    today = today or datetime.date.today()
    D = H['days']
    return {'v': 1, 'mode': 'auto', 'today': S.get('today', 'closest'), 'name': H['name'], 'morning': H['kind'] == VOLUNTEER, 'from': min(D), 'to': max(D), 'normals': H.get('normals'),
            'snow': {d: v for d, v in D.items() if v}, 'none': sorted(d for d, v in D.items() if v is None), 'report': report}


def copy_typed(address, notes):
    """what the owner typed in is only on the web host. Keep a copy here, in case that one is ever lost"""
    try:
        d = web(address.rstrip('/') + '/aurora/snow-typed.json?t=%d' % time.time())
        if isinstance(d.get('days'), dict) and d['days']:
            _write(os.path.join(notes, 'snow-typed-copy.json'), d)
    except Exception as e:                                                    # there is none, or the website is busy
        log.debug('aurora_snow: %s', e)


def spotting(now):
    """from October to May"""
    return time.localtime(now).tm_mon in (10, 11, 12, 1, 2, 3, 4, 5)


def refresh(site, S, folder, now=None):
    """one round: looks up what is due, and writes the file for the website. Returns what is in it"""
    now = now or time.time()
    notes, lat, lon = site['notes'], float(site['latitude']), float(site['longitude'])
    today = datetime.date.fromtimestamp(now)
    path, plan = os.path.join(folder, FILE_NAME), os.path.join(notes, 'snow-plan.json')
    P = _read(plan)
    here = json.dumps([S.get(k) for k in ('mode', 'station', 'today', 'towns', 'otherwise')] + ['%.4f,%.4f' % (lat, lon)])
    if P.get('here') != here:                                                 # another choice in the setup
        P = {'here': here}
    if now >= P.get('copy', 0):
        P['copy'] = now + 86400
        copy_typed(site.get('address', ''), notes)
    if S['mode'] == 'hand':
        out = {'v': 1, 'mode': 'hand'}
        _write(path, out)
        _write(plan, P)
        return out
    H = _read(history_file(notes, S['station']))
    yesterday = str(today - datetime.timedelta(1))
    if P.get('day') != str(today) or now >= P.get('official', 0):
        P['day'] = str(today)
        try:
            H = official(notes, S['station'], today)
            P['official'] = now + 7200                                        # every 2 hours until yesterday is in, then once for each new day
            if H['days'].get(yesterday) is not None:
                P['official'] = now + 90000
            elif H['kind'] == VOLUNTEER and not spotting(now):
                P['official'] = now + 43200
        except Exception as e:
            P['official'] = now + 3600
            log.info('aurora_snow: the official numbers: %s', e)
    report = P.get('report')
    if S.get('today', 'closest') == 'nothing':
        report = None
    elif now >= P.get('spotters', 0) and spotting(now):
        P['spotters'] = now + 3500                                            # once an hour
        try:
            report = today_report(lat, lon, S, now, P.get('office')) or (report if report and report['date'] == yesterday else None)
        except Exception as e:
            log.info('aurora_snow: %s', e)
        if not P.get('office'):
            try:
                P['office'] = web(NWS + '/points/%.4f,%.4f' % (lat, lon))['properties']['cwa']
            except Exception:
                pass
    if report and report['date'] < yesterday:
        report = None
    P['report'] = report
    _write(plan, P)
    if not H.get('days'):
        return None
    out = for_website(H, S, report, today)
    _write(path, out)
    return out


def keep(site, S, folder, wait=False):
    """called after each round of reports. The looking up happens on its own thread, or here and now (wait, used by the setup)"""
    if S is None:
        if os.path.exists(os.path.join(folder, FILE_NAME)):                   # snow was switched off
            os.remove(os.path.join(folder, FILE_NAME))
        return None
    if not _busy.acquire(False):
        return None

    def work():
        try:
            return refresh(site, S, folder)
        except Exception as e:
            log.error('aurora_snow: %s: %s', type(e).__name__, e)
        finally:
            _busy.release()
    if wait:
        return work()
    threading.Thread(target=work, name='AuroraSnow', daemon=True).start()


def main():
    try:
        lat, lon = float(sys.argv[1]), float(sys.argv[2])
    except (IndexError, ValueError):
        sys.exit('Usage: python3 aurora_snow.py LATITUDE LONGITUDE [TOWN TOWN ...]     for example 43.73 -75.71')
    try:
        L = around(lat, lon)
        for i, s in enumerate(L[:5]):
            print('%s %-36s %4.1f miles, %5s feet up, since %d, newest number %-12s %s' % ('->' if not i else '  ', s['name'], s['miles'], '--' if s['feet'] is None else format(int(s['feet']), ','), s['since'], ago(s['last']), s['sid']))
        if not L:
            print('There is no official snow station within %d miles that is up to date. The owner would have to measure.' % FARTHEST)
        else:
            sid, y = L[0]['sid'], datetime.date.today() - datetime.timedelta(1)
            D = days_of(sid, datetime.date(winter(str(y)) - WINTERS, 1, 1), y)
            T = {}
            for d, v in D:
                T[winter(d)] = T.get(winter(d), 0) + (v or 0)
            F = [T[k] for k in sorted(T)[1:-1]]
            print('   %d days read. Last %d winters: %.1f inches on average. This winter so far: %.1f' % (len(D), len(F), sum(F) / max(1, len(F)), T[max(T)]))
            n = normals_of(sid)
            print('   NOAA normal winter: %s' % ('%.1f inches (%s)' % (sum(n), ', '.join('%.1f' % x for x in n)) if n else 'none for this station'))
        r = today_report(lat, lon, {'today': 'towns' if sys.argv[3:] else 'closest', 'towns': sys.argv[3:], 'otherwise': 'nothing'})
        print('Today: %s' % ('%.1f inches%s, %s, %s' % (r['in'], ' in the 24 hours before' if r['day'] else ' so far', r['town'], time.strftime('%-I:%M %p', time.localtime(r['t']))) if r else 'no spotter report'))
    except Exception as e:
        sys.exit('PROBLEM: %s: %s' % (type(e).__name__, e))
    print('GOOD: everything answered. Nothing was changed.')


if __name__ == '__main__':
    main()
