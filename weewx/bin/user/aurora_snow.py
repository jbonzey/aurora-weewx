# aurora_snow.py - snowfall without a snow gauge: the official station's number of each day, past winters, and what spotters nearby report today.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.8   31-Dec-2026
# Revision history
#   0.8.8  31-Dec-2026  stripes on a winter only when a day without a number could have been the deepest; the setup also warns about much lower or higher, and about left out days
#   0.8.7  31-Dec-2026  each snowfall list of the Weather Service is read once, not again every hour
#   0.8.6  31-Dec-2026  the score cards for the older winters say how many of them have many missing days
#   0.8.5  31-Dec-2026  the score cards say who reports on time and who fills in later, and somebody who is late never comes before somebody who is on time
#   0.8.4  31-Dec-2026  a look without an answer goes in the diary
#   0.8.3  31-Dec-2026  the snow on the ground of each winter for every owner who wants it, with a score card for each volunteer in the setup; one winter is always
#   0.8.2  30-Dec-2026  the deepest snow on the ground of each winter, only where the owner's own settings name the stations
#   0.8.0  30-Dec-2026  who reports every day comes before who is close by; CoCoRaHS volunteers; a backup station; a volunteer's number on the same day;
#                       the snow on the ground; spotters who measure once a day are left out; nobody farther away than 25 miles. Who is near comes
#                       from our own list, aurora_snow_people.txt, so it also works when the Climate Centers don't answer
#   0.7.2  29-Dec-2026  an official station that missed fewer days in the last 5 winters is suggested before one that is a little closer
#   0.6.0  28-Dec-2026  first version
"""
A weather station can not measure snow, so the owner picks in the setup where the numbers come from ([WeewxAurora] [[Snow]] in weewx.conf):
    mode      auto = a snow station, hand = the owner types them in on the website, none = no snow anywhere; then nothing is ever looked up
    station   its number at the Regional Climate Centers, for example "USW00094746 6". An airport or weather office, whose day is midnight to
              midnight, or a volunteer of the National Weather Service or of CoCoRaHS, who measures once a day, mostly in the morning
    backup    another volunteer, for the days the first one leaves out. He has to measure within 2 hours of the first one, or snow counts twice
  only for an airport or weather office, because its number for today does not come until tomorrow:
    today     closest = the closest spotter report, towns = the towns below, best one first, nothing = no number until the official one is in
    towns     Auburn, Oxford
    otherwise when none of the towns has reported today: nothing, or closest

Where the numbers come from:
  data.rcc-acis.org            20 past winters once, then the last 30 days (and every day of this winter that is still missing) again each day
  mesonet.agron.iastate.edu    the raw messages of the Weather Service's volunteers, with the time each one was typed in; spotter reports
  data.cocorahs.org            the same for CoCoRaHS (www.cocorahs.org, Creative Commons Attribution: say where it is from)
Spotter reports are the storm reports and snowfall lists of the National Weather Service. They are only for today and are never kept.
The snow on the ground is one line in the Snow table: the closest volunteer within 15 miles who measured it today.
All of it goes to the website as aurora/snow.json. What the owner types in stays in a file of its own on the website, aurora/snow-typed.json. This
program only reads that one, to keep a copy here.

It never touches the weather database or the monthly reports.

To only look, without changing anything:   python3 aurora_snow.py LATITUDE LONGITUDE [FEET]
"""
import csv
import datetime
import json
import logging
import os
import random
import re
import statistics
import sys
import threading
import time
import urllib.parse
import urllib.request

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

if __name__.startswith('user.'):
    from user.aurora_normals import ask, miles, neat, number
else:                                         # started by hand, or by the setup of a new release: the file beside this one, never an older one that is in WeeWX
    from aurora_normals import ask, miles, neat, number

log = logging.getLogger(__name__)

NWS = os.environ.get('AURORA_NWS', 'https://api.weather.gov')
IEM = os.environ.get('AURORA_IEM', 'https://mesonet.agron.iastate.edu')
COCO = os.environ.get('AURORA_COCO', 'https://data.cocorahs.org/export/exportreports.aspx')
FARTHEST = 25                                 # miles, a snow station. Farther away it can snow quite differently
NEAR = 15                                     # miles, a spotter, the snow on the ground, and a station without a word of warning
CLOSE = 120                                   # minutes between the times that a station and its backup measure
NAMED = 25                                    # miles, a report from a town the owner named (another town of that name is farther away)
FRESH = 4 * 3600                              # seconds, a spotter's report
WINTERS = 20
LEAP = 2024
OFFICE, VOLUNTEER = 1, 2                      # airport or weather office (a day is midnight to midnight), volunteer (from one morning to the next)
# the volunteers' messages of a weather office are called RR3 and its letters, but not everywhere
MESSAGES = {'FWD': ['RR3FTW'], 'EPZ': ['RR3ELP'], 'LWX': ['RR3LWX', 'RR4LWX'], 'OHX': ['RR3BNA'], 'OUN': ['RR3OKC'], 'LUB': ['RR3LBB'], 'FFC': ['RR3ATL'], 'TSA': ['RR3TUL'], 'EWX': ['RR3SAT'], 'LZK': ['RR3LIT']}
# offices with a list each morning of who has reported by then. These are kept for years, so they show who was late last winter
LISTS = dict([(o, 'HYD' + o) for o in 'RLX LWX CTP CLE GYX GSP BTV ILN BOX BUF MKX BGM OKX IND AKQ PBZ'.split()] + [(o, 'LCO' + o) for o in 'IWX SGF ARX PAH EWX LOT PUB SHV DVN DMX ILX PHI ICT GID LZK FSD'.split()] + [(o, 'RTP' + o) for o in 'OTX MFR FGZ PDT SEW LKN AFG PSR'.split()])
FILE_NAME = 'snow.json'
TELL = None                                   # the setup puts a function here that shows the owner what is being looked up


def told(words):
    if TELL:
        TELL(words)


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


def season(day):
    """from November to April a volunteer has to send a snow number, also when it is 0. In summer any report shows that he is there"""
    return day.month in (11, 12, 1, 2, 3, 4)


# ------------------------------------------------------------------ the volunteers: what they sent, and when they typed it in
def reports_of(county, first, last, wait=60):
    """CoCoRaHS, one county such as MA-WR: {volunteer: {day: {in, ground, at, typed, same}}}"""
    state, _, c = county.partition('-')
    day = lambda d: '%d/%d/%d' % (d.month, d.day, d.year)
    t = page(COCO + '?' + urllib.parse.urlencode({'ReportType': 'Daily', 'dtf': 1, 'Format': 'CSV', 'State': state, 'County': c, 'ReportDateType': 'reportdate',
                                                  'StartDate': day(first), 'EndDate': day(last), 'TimesInGMT': 'False'}, safe='/'), wait)
    rows = csv.reader(t.lstrip('\ufeff').splitlines(), skipinitialspace=True)
    head = [h.strip() for h in next(rows, [])]
    try:
        k = [head.index(n) for n in ('ObservationDate', 'ObservationTime', 'EntryDateTime', 'StationNumber', 'NewSnowDepth', 'TotalSnowDepth')]
    except ValueError:
        raise ValueError('CoCoRaHS sent something else than a list')
    out = {}
    for r in rows:
        try:
            d, clock, typed, who, new, ground = (r[i].strip() for i in k)
            o, e = datetime.datetime.strptime(d + ' ' + clock, '%Y-%m-%d %I:%M %p'), datetime.datetime.strptime(typed, '%Y-%m-%d %I:%M %p')
        except (IndexError, ValueError):
            continue
        out.setdefault(who, {})[d] = seen(o, e, new, ground)
    return out


def seen(o, e, new, ground):
    """one report. Typed in on the day it was measured, or within 6 hours after an evening one, is on time"""
    v, g = number(new), number(ground)
    return {'in': v if v is not None and 0 <= v < 100 else None, 'ground': g if g is not None and 0 <= g < 1000 else None, 'at': o.hour * 60 + o.minute, 'typed': e.hour * 60 + e.minute,
            'same': e.date() == o.date() or datetime.timedelta(0) <= e - o <= datetime.timedelta(hours=6), 'sat': e.strftime('%Y-%m-%d %H')}


HEAD = re.compile(r'^\.A(R?)\s+(\w+)\s+(\d{4,8})\s+(?:[A-Z]{1,2}\s+)?(.*)$')


def messages_of(office, first, last, wait=60):
    """the Weather Service's volunteers of one office, from the raw messages of the last days (they are kept for about a week), the same way"""
    out, recs = {}, []
    for pil in MESSAGES.get(office, ['RR3' + office]):
        cur = None
        for l in page(IEM + '/cgi-bin/afos/retrieve.py?' + urllib.parse.urlencode({'pil': pil, 'fmt': 'text', 'limit': 9999, 'sdate': '%sT00:00Z' % first, 'edate': '%sT00:00Z' % (last + datetime.timedelta(2))}, safe=':'), wait).replace('\r', '').split('\n'):
            m = HEAD.match(l)
            if m:
                cur = [m[2], m[3], m[4]]
                recs.append(cur)
            elif cur and re.match(r'^\.AR?\d', l):
                cur[2] += '/' + l.partition(' ')[2]
            elif l.startswith(('.', '$$')):
                cur = None
    for who, day, body in recs:
        dc, dh = re.search(r'\bDC(?:20)?(\d{10})\b', body), re.search(r'\bDH(\d{2})(\d{2})?', body)
        sf, sd = (re.search(r'\b%s[A-Z]{0,4}\s+(-?[\d.]+|T)' % c, body) for c in ('SF', 'SD'))
        try:
            d = datetime.datetime.strptime(day[-6:], '%y%m%d')
            o = d + datetime.timedelta(minutes=int(dh[1]) * 60 + int(dh[2] or 0) if dh else 420)
            e = datetime.datetime.strptime(dc[1], '%y%m%d%H%M')
        except (TypeError, ValueError):                                       # without the time it was typed in it says nothing about him
            continue
        d = str(d.date())
        had, new = out.setdefault(who, {}).get(d), seen(o, e, sf[1] if sf else 'M', sd[1] if sd else 'M')
        if had:                                                               # sent again with a correction: the newest numbers, but on time is what the first one was
            new['same'], new['typed'], new['sat'] = had['same'] or new['same'], min(had['typed'], new['typed']) if had['same'] else new['typed'], had['sat']
            new = {k: had[k] if v is None else v for k, v in new.items()}
        out[who][d] = new
    return out


def lists_of(office, today, wait=60):
    """last winter, February 8 to 21: {letters of the name: [days on the morning list, days with numbers]}, or {} when this office has no such list"""
    if office not in LISTS:
        return {}
    y = today.year if today.month > 5 else today.year - 1 if today.month < 3 else today.year
    t = page(IEM + '/cgi-bin/afos/retrieve.py?' + urllib.parse.urlencode({'pil': LISTS[office], 'fmt': 'text', 'limit': 9999, 'sdate': '%d-02-08T00:00Z' % y, 'edate': '%d-02-22T00:00Z' % y}, safe=':'), wait)
    D, day = {}, ''
    for l in t.replace('\r', '').split('\n'):
        m = re.search(r'\b(?:SUN|MON|TUE|WED|THU|FRI|SAT) (JAN|FEB|MAR) +(\d{1,2}) (\d{4})\b', l.upper())
        if m:
            day = ''.join(m.groups())
        m = re.match(r"^[ *]{0,3}([A-Za-z][A-Za-z .'/-]{2,24}?)(?:\s{2,}(.*))?$", l.rstrip())
        if day and m:
            n = D.setdefault(letters(m[1]), {})
            n[day] = n.get(day) or len(re.findall(r'(?<!\S)(?:-?\d+(?:\.\d+)?|T)(?!\S)', m[2] or '')) >= 2
    return {k: [len(v), sum(v.values())] for k, v in D.items() if len(k) >= 4}


def letters(name):
    """Highmarket and HIGH MARKET 2 W are the same place"""
    return re.sub('[^a-z]', '', re.sub(r'\b\d+(\.\d+)?\s*[NSEW]{1,3}\b', '', name, flags=re.I).lower())


def office_of(lat, lon):
    return web(NWS + '/points/%.4f,%.4f' % (lat, lon))['properties']['cwa']


def people():
    """our own list, aurora_snow_people.txt: who measures snow, where, and how reliably. It comes with each version, so nobody has to be asked who is near"""
    try:
        with open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'aurora_snow_people.txt'), encoding='utf-8') as f:
            L = [l.rstrip('\n').split('|') for l in f if l[0] != '#']
    except OSError as e:
        log.info('aurora_snow: the list of who measures snow: %s', e)
        return
    for p in L:
        if len(p) == 11:
            yield p


def person(p):
    """one line of that list"""
    kind, coco = VOLUNTEER if p[7] else OFFICE, p[0] if '-' in p[0] else ''
    return {'sid': p[5] + ' 6' if p[5] else p[0] + (' 7' if p[7] else ' 5'), 'name': town_of(neat(p[1])), 'kind': kind, 'feet': float(p[4]) if p[4] else None, 'lat': float(p[2]), 'lon': float(p[3]),
            'coco': coco, 'li': p[0] if kind == VOLUNTEER and not coco else '', 'office': p[6] or None, 'saved': [int(x) for x in p[7:11]] if p[7] else None}


def everybody(lat, lon, far):
    """airports, weather offices and volunteers who measure snow, the closest one first. Somebody who reports to both networks is there once"""
    L = []
    for p in people():
        if abs(float(p[2]) - lat) < 0.7 and abs(float(p[3]) - lon) < 2.5:
            d = miles(lat, lon, float(p[2]), float(p[3]))
            if d <= far:
                L.append(dict(person(p), miles=d))
    L.sort(key=lambda s: s['miles'])
    office = {s['sid'] for s in L if s['kind'] == OFFICE}
    return [s for s in L if not (s['kind'] == VOLUNTEER and s['sid'] in office or s['coco'] and any(w['li'] and miles(s['lat'], s['lon'], w['lat'], w['lon']) <= 1.5 and apart(w['saved'][3], s['saved'][3]) <= 15 and letters(w['name'])[:6] == letters(s['name'])[:6] for w in L))]


def who(s):
    """what the Climate Centers know about one station. 6 = a number that belongs to one station only: two airports can share their letters"""
    ids = {}
    for x in s['sids']:
        ids.setdefault(x.rsplit(' ', 1)[-1], x)
    coco = re.sub(r'^([A-Z]{2})([A-Z]{2,3}?)0*(\d+)$', r'\1-\2-\3', ids.get('10', '').partition(' ')[0])      # COLR0012 here is CO-LR-12 with CoCoRaHS
    kind = OFFICE if '5' in ids or '3' in ids else VOLUNTEER if '2' in ids or re.match(r'[A-Z]{2}-[A-Z]{2,3}-\d+$', coco) else 0
    name = neat(s['name'])
    return {'sid': ids.get('6') or ids.get('2') or ids.get('3') or ids.get('10') or s['sids'][0], 'name': name if kind != VOLUNTEER else town_of(name), 'kind': kind, 'feet': number(s.get('elev')), 'lat': float(s['ll'][1]), 'lon': float(s['ll'][0]),
            'coco': coco if kind == VOLUNTEER and '2' not in ids else '', 'li': ids.get('7', '').partition(' ')[0] if kind == VOLUNTEER else ''}


def lately(L, today, tell=None, wait=60):
    """what these volunteers sent in the last two weeks (the Weather Service's: one week). Sets s['got'], or None when that service did not answer.
    tell = gets a few words about what it is doing, every second. After wait seconds it goes on without the rest"""
    from concurrent.futures import ThreadPoolExecutor
    y, end = today - datetime.timedelta(1), time.time() + wait
    pool = ThreadPoolExecutor(4)
    jobs = {}
    for s in L:
        if s['li'] and not s.get('office'):
            try:
                s['office'] = office_of(s['lat'], s['lon'])
            except Exception as e:
                log.info('aurora_snow: the office of %s: %s', s['name'], e)
    for c in sorted({s['coco'].rpartition('-')[0] for s in L if s['coco']}):
        jobs['CoCoRaHS', c] = pool.submit(reports_of, c, today - datetime.timedelta(14), today, min(wait, 60))
    for o in sorted({s['office'] for s in L if s['li'] and s['office']}):
        jobs['the Weather Service', o] = pool.submit(messages_of, o, today - datetime.timedelta(7), today, min(wait, 60))
        jobs['last winter\'s lists', o] = pool.submit(lists_of, o, today, min(wait, 60))
    while True:
        left = [k for k, _ in jobs if not jobs[k, _].done()]
        if tell:
            done = [k for k in dict.fromkeys(k for k, _ in jobs) if k not in left]
            tell(' '.join(['%s answered.' % (k[0].upper() + k[1:]) for k in done if k != 'last winter\'s lists'] + (['Asking %s...' % ', '.join(dict.fromkeys(left))] if left else [])))
        if not left or time.time() > end:
            break
        time.sleep(0.5 if tell else 0.2)
    pool.shutdown(wait=False, cancel_futures=True)
    out = {}
    for k, j in jobs.items():
        try:
            out[k] = j.result(0)
        except BaseException as e:                                            # too late, or it could not be read
            out[k] = None
            log.info('aurora_snow: %s %s: %s %s', k[0], k[1], type(e).__name__, e)
    for s in L:
        A = out.get(('CoCoRaHS', s['coco'].rpartition('-')[0])) if s['coco'] else out.get(('the Weather Service', s.get('office')))
        s['got'], s['span'] = None if A is None else A.get(s['coco'] or s['li'], {}), 14 if s['coco'] else 7
        n = letters(s['name'])
        s['listed'] = max((v for k, v in (out.get(('last winter\'s lists', s.get('office'))) or {}).items() if n and (k == n or len(k) >= 5 and n.startswith(k))), default=None)
        D = [(s['got'] or {}).get(str(y - datetime.timedelta(i))) for i in range(s['span'])]
        D = [d for d in D if d]
        s['same'] = sum(d['same'] and (d['in'] is not None or not season(today)) for d in D)
        s['depth'] = sum(d['same'] and d['ground'] is not None for d in D)
        sat = {}
        for d, v in (s['got'] or {}).items():
            sat.setdefault(v['sat'], set()).add(d)
        s['batch'] = max(map(len, sat.values()), default=0)
        for k in ('at', 'typed'):
            s[k] = statistics.median_low([d[k] for d in D]) if D else None
    return L


def around(lat, lon, feet=None, today=None, tell=None, wait=60):
    """Who measures snow within 25 miles, the best one first: [{sid, name, miles, feet, kind, level, why, at, backups}]. level: good, far (more than 15
    miles away) or late. The closest one is often somebody who fills in weeks at once, so being on time comes first, and then how far away he is.
    Whether they still report is looked up now. Without an answer, whoever is good in our list is taken as still good"""
    today = today or datetime.date.today()
    E = everybody(lat, lon, FARTHEST)
    A = [s for s in E if s['kind'] == OFFICE][:5]
    N, C = [s for s in E if s['li']][:12], [s for s in E if s['coco'] and s['saved'][1] >= 0.78 * s['saved'][2]][:14]
    if tell:
        tell('%d near you.' % len(E))
    lately(N + C, today, tell, wait)
    for s in A:
        s['ok'], s['full'], s['why'] = True, True, 'Official, midnight to midnight, every day by itself'
    for s in N + C:
        S, n = s['saved'], s['span']
        winter_ok = S[1] >= 0.78 * S[2] if s['coco'] else None                # of the Weather Service's volunteers our list only has one week
        if s['listed'] and s['listed'][0] >= 5:
            winter_ok = s['listed'][1] / s['listed'][0] >= 0.6
        if s['got'] is None:                                                  # no answer about the last days: go by our list
            s['ok'], s['at'] = S[1] >= 0.78 * S[2] if winter_ok is None else winter_ok, S[3]
        else:
            s['ok'] = s['same'] >= (0.7 if winter_ok else 0.85 if winter_ok is None else 9) * n or bool(winter_ok) and s['same'] >= 0.4 * n and bool(s['listed'])
        s['ok'] = s['ok'] and s['at'] is not None
        s['full'] = s['got'] is None or s['same'] >= 0.85 * n
        if s['ok']:
            s['why'] = 'Reports %s, measures about %s' % ('every day' if s['full'] else 'nearly every day', clock(5 * round(s['at'] / 5)))
        elif s['got'] is None:
            s['why'] = 'Often late, or leaves days out'
        elif s['batch'] >= 4:
            s['why'] = 'Fills in late: %d days at once' % s['batch']
        elif not s['got']:
            s['why'] = 'No reports in the last %s' % ('two weeks' if n == 14 else 'week')
        else:
            s['why'] = 'Often late, or leaves days out'
    L = A + N + C

    def fit(s):
        """miles, and a little more for another height, for a volunteer where there is an airport, and for days that are left out"""
        up = min(8.0, abs(s['feet'] - feet) / 150.0) if feet is not None and s['feet'] is not None else 0
        return s['miles'] + up + (0 if s['kind'] == OFFICE else 6) + (0 if s['full'] else 4)
    good = sorted((s for s in L if s['ok']), key=lambda s: (s['miles'] > NEAR, fit(s)))
    for s in good:
        s['level'] = 'good' if s['miles'] <= NEAR else 'far'
        s['backups'] = [] if s['kind'] == OFFICE else sorted((b for b in good if b is not s and b['kind'] == VOLUNTEER and apart(b['at'], s['at']) <= CLOSE), key=lambda b: (not b['full'], apart(b['at'], s['at']) > 60, fit(b)))[:3]
    late = sorted((s for s in L if not s['ok'] and (s['got'] or s['batch'] or not s['coco'])), key=lambda s: s['miles'])[:3]
    for s in late:
        s['level'], s['backups'] = 'late', []
    return good[:5] + late


def apart(a, b):
    """minutes between two times of the day"""
    d = abs(a - b)
    return min(d, 1440 - d)


def clock(m):
    """390 -> 6:30 am, 420 -> 7 am"""
    h, m = divmod(int(m), 60)
    return '%d%s %s' % ((h + 11) % 12 + 1, ':%02d' % m if m else '', 'am' if h < 12 else 'pm')


def ago(day, today=None):
    """yesterday, 3 days ago"""
    n = ((today or datetime.date.today()) - datetime.date.fromisoformat(day)).days
    return 'today' if n <= 0 else 'yesterday' if n == 1 else '%d days ago' % n


def title(s):
    return '%s%s, about %d mile%s away' % ('CoCoRaHS volunteer in ' if s['coco'] else '', s['name'], max(1, round(s['miles'])), 's' if round(s['miles']) > 1 else '')


def marks(s, feet):
    """the yellow labels: everything that somebody should see before picking this one, not only that he is far away"""
    d = s['feet'] - feet if s['feet'] is not None and feet is not None else 0
    return (['Far away'] if s['miles'] > NEAR else []) + (['Much lower' if d < 0 else 'Much higher'] if abs(d) > 500 else []) + ([] if s.get('full', True) else ['Misses some days'])


def because(b, s, feet):
    """why b is the suggested backup for s, in words. Only what is true for him"""
    w = ['reports every day'] if b['full'] else []
    w += ['measures at %s time' % ('the same' if apart(b['at'], s['at']) <= 15 else 'almost the same')] if apart(b['at'], s['at']) <= 60 else []
    w += ['is close to your own height'] if feet is not None and b['feet'] is not None and abs(b['feet'] - feet) <= 250 else []
    return 'Suggested because it %s.' % re.sub(', (?=[^,]*$)', ' and ', ', '.join(w)) if w else ''


def choices(lat, lon, feet=None, tell=None, wait=45):
    """for the setup: [{id, title, words, level, marks, kind, backups: [[id, title, words, why]]}]"""
    def words(s):
        w = [s['why']] + ([updown(s['feet'], feet)[:1].upper() + updown(s['feet'], feet)[1:]] if s['feet'] is not None else [])
        if s['level'] == 'far':
            w.append('More than %d miles away, so it can snow quite differently at your house' % NEAR)
        return '. '.join(w) + '.'
    return [{'id': s['sid'], 'title': title(s), 'words': words(s), 'level': s['level'], 'marks': [] if s['level'] == 'late' else marks(s, feet), 'kind': 'airport' if s['kind'] == OFFICE else 'volunteer',
             'backups': [[b['sid'], title(b), 'Measures about %s.' % clock(b['at']), because(b, s, feet)] for b in s['backups']]} for s in around(lat, lon, feet, None, tell, wait)]


def about(sid):
    """name, kind and place of one station. Our own list first, so this works when the Climate Centers don't answer"""
    for p in people():
        if p[5] and sid.startswith(p[5] + ' ') or sid.partition(' ')[0] == p[0]:
            return {k: v for k, v in person(p).items() if k not in ('sid', 'saved')}
    return {k: v for k, v in who(ask('StnMeta', {'sids': sid, 'meta': 'name,sids,ll,elev'}, 'meta')['meta'][0]).items() if k != 'sid'}


def normals_of(sid):
    """NOAA's 1991-2020 normal snow of each month, or None when this station has none"""
    d = ask('StnData', {'sid': sid, 'sdate': '%d-01' % LEAP, 'edate': '%d-12' % LEAP, 'meta': 'name', 'elems': [{'name': 'snow', 'interval': 'mly', 'duration': 'mly', 'reduce': 'sum', 'normal': '91', 'prec': 1}]})
    v = [number(r[1]) for r in d['data']]
    return [round(x, 1) for x in v] if len(v) == 12 and None not in v and all(0 <= x < 300 for x in v) else None


# ------------------------------------------------------------------ what spotters report today
def page(url, wait=60):
    r = urllib.request.Request(url, headers={'User-Agent': 'Aurora for WeeWX', 'Accept': 'application/geo+json, application/json, */*'})
    with urllib.request.urlopen(r, timeout=wait) as f:
        return f.read(20000000).decode('utf-8', 'replace')


def web(url):
    return json.loads(page(url, 30))


WAY = r'(?:\d+(?:\.\d+)?\s+[NSEW]{1,3})'


def town_of(text):
    """'1 N Rutland' -> Rutland, 'Buckland 1.8 ESE' -> Buckland, 'Worcester AP' -> Worcester Airport"""
    t = re.sub(r'\s+', ' ', str(text)).strip(' ,.')
    t = re.sub(r'^%s\s+' % WAY, '', t)
    t = re.sub(r'(?<=\w)\s+\d+\.\d+\s*[NSEW]{1,3}(\s.*)?$', '', t, flags=re.I)                # 'Denver 0.2 NNW (somebody's garden)': only the town, never the exact place
    t = re.sub(r'\bAirpor$', 'Airport', t, flags=re.I)
    t = re.sub(r'\s+%s$' % WAY.replace(r'\s+', r'\s*'), '', t)
    t = re.sub(r'\bW(SFO|SO|FO)\b\.?|\bNWS\b|\bNWFO\b', 'Weather Office', t, flags=re.I)
    t = re.sub(r'\b(AP|Ap|Arpt|Airp)\b\.?', 'Airport', t)
    t = re.sub(r'(?<=-)[a-z](?=[a-z.]{2})', lambda m: m[0].upper(), t)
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


_lists = {}                                                                   # the snowfall lists of today that were read already. A correction comes out as a new one


def spotter_lists(office, since):
    out, still = [], {}
    for p in web(NWS + '/products/types/PNS/locations/' + office).get('@graph', [])[:25]:
        try:
            if datetime.datetime.fromisoformat(p['issuanceTime']).timestamp() >= since:
                k = p['id']
                if k not in _lists:
                    text = web(p['@id'] if NWS == 'https://api.weather.gov' else NWS + '/products/' + k).get('productText')
                    if not text:                                              # not ready yet: the next look tries again
                        continue
                    _lists[k] = list_reports(text)
                still[k] = _lists[k]
                out += [dict(r) for r in still[k]]
        except (KeyError, TypeError, ValueError):
            continue
    _lists.clear()                                                            # yesterday's are not needed any more
    _lists.update(still)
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
    """{date, t, in, town} for the website, or None"""
    now = now or time.time()
    start = datetime.datetime.fromtimestamp(now).replace(hour=0, minute=0, second=0, microsecond=0)
    office = office or office_of(lat, lon)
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
    # somebody who measures once a day covers parts of two days, so only who measured during the storm
    R = [r for r in together(storm, lists, lat, lon) if start.timestamp() <= r['t'] <= now + 600 and not r['day']]
    r = choose(R, S.get('today', 'closest'), S.get('towns', []), S.get('otherwise', 'nothing'), now)
    if not r:
        return None
    return {'date': start.strftime('%Y-%m-%d'), 't': int(r['t']), 'in': round(r['in'], 1), 'town': r['town'] or (r.get('county') or 'Your') + ' County'}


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


def official(notes, sid, today=None, whole=True):
    """the numbers of the official station, brought up to date. {name, kind, days: {day: inches or None}, normals}"""
    today = today or datetime.date.today()
    path = history_file(notes, sid)
    H = _read(path)
    if whole and H.get('part'):                                               # it was only a backup until now
        H = {}
    last = today - datetime.timedelta(1)
    if H.get('days') and 'coco' not in H:                                     # kept by an older version
        H.update(about(sid))
    if not H.get('days'):
        H = dict(about(sid), sid=sid)
        first = datetime.date(winter(str(today)) - WINTERS, 1, 1)             # that January too, so its year is whole in the daily tables
        told('Loading the last %d winters at %s from the Climate Centers' % (WINTERS, H['name']))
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
        told('Asking the Climate Centers for the last days at %s' % H.get('name', 'your snow station'))
        for d, v in days_of(sid, first, last):
            if v is not None or d not in H['days']:                           # a number is corrected by a number, never by a gap
                H['days'][d] = v
    if 'normals' not in H:
        told('Asking the Climate Centers for the normal snow at %s' % H['name'])
        try:
            H['normals'] = normals_of(sid)
        except OSError as e:                                                  # no answer now. The numbers are more important: these come next time
            log.info('aurora_snow: normal snow: %s', e)
        except ValueError as e:                                               # the service says it has none
            H['normals'] = None
            log.info('aurora_snow: normal snow: %s', e)
    _write(path, H)
    return H


def fresh(notes, sid, today):
    """what a volunteer sent himself: his number is there the same morning, a day or more before the Climate Centers have it. True = today's is in"""
    path = history_file(notes, sid)
    H = _read(path)
    if not H.get('days') or H.get('kind') != VOLUNTEER:
        return False
    first = today - datetime.timedelta(7)
    if H.get('coco'):
        G = reports_of(H['coco'].rpartition('-')[0], first, today).get(H['coco'], {})
    elif H.get('li'):
        if not H.get('office'):
            H['office'] = office_of(H['lat'], H['lon'])
        G = messages_of(H['office'], first, today).get(H['li'], {})
    else:
        return False
    raw = H.setdefault('raw', {})
    for d, v in G.items():
        if str(first) <= d <= str(today):
            H['seen'] = max(H.get('seen', ''), d)
            if v['in'] is not None:
                raw[d] = [v['in'], v['at'], v['typed']]
                if H['days'].get(d) is None:                                  # the Climate Centers' own number, once it is there, wins
                    H['days'][d] = v['in']
    H['raw'] = {d: v for d, v in raw.items() if d >= str(today - datetime.timedelta(30))}
    _write(path, H)
    return str(today) in H['raw'] or H['days'].get(str(today)) is not None


def usual(H, k):
    """the minute of the day he usually measures (1) or types it in (2), or None"""
    L = [v[k] for v in H.get('raw', {}).values()]
    return statistics.median_low(L) if L else None


def silent_since(H, today):
    """(the last day with a number, was there any other report after it), when nothing came in for a week from November to April. Else None"""
    got = [d for d, v in H['days'].items() if v is not None]
    if not got or not season(today) or not season(today - datetime.timedelta(7)) or max(got) >= str(today - datetime.timedelta(7)):
        return None
    return max(got), H.get('seen', '') > max(got)


def for_website(H, S, report, now=None, B=None, ground=None):
    """the small file: only days with snow, and the days without a number. The backup's numbers stand apart, so the website can say where they are from"""
    now = now or time.time()
    today = datetime.date.fromtimestamp(now)
    D = H['days']
    out = {'v': 2, 'mode': 'auto', 'today': S.get('today', 'closest') if H['kind'] == OFFICE else 'nothing', 'name': H['name'], 'morning': H['kind'] == VOLUNTEER, 'coco': bool(H.get('coco')), 'from': min(D), 'to': max(D), 'normals': H.get('normals'),
           'snow': {d: v for d, v in D.items() if v}, 'none': sorted(d for d, v in D.items() if v is None), 'report': report, 'ground': ground,
           'at': {d: v[1] for d, v in H.get('raw', {}).items() if d >= str(today - datetime.timedelta(1))}}
    out['silent'] = silent_since(H, today)
    if B and B.get('days'):
        start = '%d-07-01' % winter(str(today))
        end = str(today if now_or_never(H, now) else today - datetime.timedelta(1))
        gaps = {d: v for d, v in B['days'].items() if v is not None and start <= d <= end and D.get(d) is None}
        out['backup'] = {'name': B['name'], 'coco': bool(B.get('coco')), 'days': gaps, 'at': {d: v[1] for d, v in B.get('raw', {}).items() if d >= str(today - datetime.timedelta(1))}}
    return out


def now_or_never(H, now):
    """is it 3 hours after the time he usually types it in? Then his backup's number for today may stand in"""
    t, u = datetime.datetime.fromtimestamp(now), usual(H, 2)
    return t.hour * 60 + t.minute >= min((480 if u is None else u) + 180, 1380)


# ------------------------------------------------------------------ the snow on the ground
def on_the_ground(lat, lon, today, mine=''):
    """who measures it every day within 15 miles, the closest one first, at most four. mine = the owner's own snow station, that one comes before all"""
    L = [s for s in everybody(lat, lon, NEAR) if s['kind'] == VOLUNTEER][:25]
    lately(L, today)
    if L and all(s['got'] is None for s in L):
        raise OSError('no answer about who measures the snow on the ground')
    L.sort(key=lambda s: s['sid'] != mine)                                    # the others stay in their order
    return [{k: s.get(k) for k in ('name', 'coco', 'li', 'office', 'typed')} for s in L if s['got'] and s['depth'] >= 0.7 * s['span']][:4]


def look_ground(P, lat, lon, now, off, mine=''):
    """once a day, a little after the closest one usually has it typed in, and at most three times again while he does not. P = the plan, kept between rounds"""
    today = datetime.date.fromtimestamp(now)
    if today.month in (6, 7, 8, 9) or now < P.get('ground_next', 0):
        return
    P['ground_next'] = now + 5400
    G = P.get('ground_who')
    if G is None or now >= P.get('ground_new', 0):
        told('Looking who measures the snow on the ground near you')
        try:
            G = P['ground_who'] = on_the_ground(lat, lon, today, mine)
            P['ground_new'] = now + (30 if G else 7) * 86400                  # people start and stop: look again once a month
        except OSError:
            if not G:
                raise
            P['ground_new'] = now + 86400                                     # no answer today: the ones we have stay
    if not G:
        P['ground_next'] = now + 86400
        return
    if P.get('ground_day') != str(today):
        P['ground_day'], P['ground_try'] = str(today), 0
        due = datetime.datetime.combine(today, datetime.time()).timestamp() + 60 * min((G[0]['typed'] or 480) + 20 + off, 1320)
        if now < due:
            P['ground_next'] = due
            return
    P['ground_try'] += 1
    C, found = {}, []
    for i, g in enumerate(G):
        k = g['coco'].rpartition('-')[0] if g['coco'] else g['office']
        if k not in C:
            try:
                C[k] = reports_of(k, today - datetime.timedelta(1), today) if g['coco'] else messages_of(k, today - datetime.timedelta(1), today)
            except Exception as e:
                log.info('aurora_snow: the snow on the ground, %s: %s', k, e)
                C[k] = {}
        for back in (0, 1):
            d = str(today - datetime.timedelta(back))
            v = C[k].get(g['coco'] or g['li'], {}).get(d)
            if v and v['ground'] is not None:
                found.append((back, i, {'date': d, 'in': round(v['ground'], 1), 'at': v['at'], 'town': g['name'], 'coco': bool(g['coco'])}))
                break
        if found and found[0][:2] == (0, 0):
            break                                                             # the closest one has reported today
    mine, now_in = next((f for f in found if f[1] == 0), None), [f for f in found if f[0] == 0]
    if mine and (mine[0] == 0 or P['ground_try'] < 3):                        # he can still report: his number of yesterday stays until then
        best = mine
    else:
        best = (now_in or found or [None])[0]
    if best:
        P['ground'] = best[2]
    if best and best[:2] == (0, 0) or P['ground_try'] >= 4:
        P['ground_next'] = datetime.datetime.combine(today + datetime.timedelta(1), datetime.time(0, 5)).timestamp()


# ------------------------------------------------------------------ the deepest snow on the ground of each winter, for the Records page. Off, unless the owner names the stations
def depth_stations(notes, S=None):
    """[(station number of the Climate Centers, name)], at most two: the one of now, and the one for the winters before that one started. The owner's own settings
    go first, 'snow_depth' => ['number' => 'name', ...], then the answers of the setup"""
    try:
        with open(os.path.join(os.path.dirname(os.path.abspath(notes)), 'own', 'aurora-own-settings.php'), encoding='utf-8') as f:
            m = re.search(r"^\s*'snow_depth'\s*=>\s*\[(.*?)\]", f.read(), re.M | re.S)
        if m:
            return re.findall(r"'([\w ]+)'\s*=>\s*'([^']+)'", m[1])[:2]
    except (OSError, UnicodeDecodeError):
        pass
    g = (S or {}).get('ground') or []
    return [tuple(x.split('|', 1)) for x in (g if isinstance(g, (list, tuple)) else [g]) if '|' in x][:2]


def one_list(R, first, today):
    """{day: inches} of one station, without slips of the pen, and with 0 on the blank days between two days without snow: many people don't write those down"""
    days = [str(first + datetime.timedelta(i)) for i in range((today - first).days + 1)]
    L = [d for d in days if d in R]
    slips = {b for a, b, c in zip(L, L[1:], L[2:]) if R[b] > max(R[a], R[c]) + 36}      # far deeper than both the number before it and the one after it
    out, gap, last = {}, [], None
    for d in days:
        if d not in R or d in slips:
            gap.append(d)
            continue
        if gap and last == 0 == R[d]:
            out.update(dict.fromkeys(gap, 0))
        out[d], last, gap = R[d], R[d], []
    return out


def hides(L, new, other, y, deepest, until):
    """could a day without a number have been deeper than the deepest one of that winter? The last number before the gap and all the new snow that fell in it is the
    most there can have been, since snow only settles and melts. new = the new snow of the same person, other = of the snow station of the website"""
    d, end = datetime.date(y, 7, 1), min(datetime.date(y + 1, 6, 30), until)
    most, blind = 0, 0
    while d <= end:
        k = str(d)
        v = L.get(k)
        if v is not None:
            most = v
        else:
            n = new.get(k, other.get(k))
            blind += n is None and k[5:7] in COLD                             # nobody can tell what fell on this day
            most += n or 0
            if most > deepest or blind > 15:
                return True
        d += datetime.timedelta(1)
    return False


COLD = ('11', '12', '01', '02', '03')                                         # the months in which a day without a number counts as missing


def depth(notes, folder, now, P, S=None):
    """keeps the numbers in notes/snow-depth.json, and makes the small file for the website: the deepest day of each winter.
    One winter is always one person. The second one is only there for the winters before the first one started"""
    D, path, mine = depth_stations(notes, S), os.path.join(folder, 'snow-depth.json'), os.path.join(notes, 'snow-depth.json')
    if not D:                                                                 # the numbers themselves stay, in case it is switched on again
        if os.path.exists(path):
            os.remove(path)
        for k in ('depth_who', 'depth_made', 'depth_bad'):
            P.pop(k, None)
        return
    if P.get('depth_who') != [list(x) for x in D] or P.get('depth_made') and not os.path.exists(path):
        P['depth_who'], P['depth_next'] = [list(x) for x in D], 0
        P.pop('depth_bad', None)
    if now < P['depth_next']:
        return
    bad = P.setdefault('depth_bad', now)                                      # when it went wrong for the first time
    P['depth_made'] = False                                                   # no answer: once more after 15 minutes, then every 2 hours, after a day once a day
    P['depth_next'] = now + (900 if now - bad < 60 else 7200 + 20 * P['off'] if now - bad < 86400 else 86400)
    today = datetime.date.fromtimestamp(now)
    first = datetime.date(winter(str(today)) - WINTERS, 7, 1)
    K = _read(mine)
    raw, new = K.get('raw', {}), K.get('new', {})
    for i, (sid, name) in enumerate(D):
        R = raw.get(sid)
        if i and R and sid in new:                                                           # past winters don't change
            continue
        start = first if not R or sid not in new else max(first, min(today, datetime.date.fromisoformat(K['to'])) - datetime.timedelta(30))
        told('Loading the snow on the ground: %s' % name)
        d = ask('StnData', {'sid': sid, 'sdate': str(start), 'edate': str(today), 'elems': 'snwd,snow', 'meta': 'name'})
        R, N = raw.setdefault(sid, {}), new.setdefault(sid, {})
        for r in d['data']:
            v = amount(r[1])
            if v is not None and 0 <= v < 300:                                # a number is corrected by a number, never by a gap
                R[r[0]] = v
            v = amount(r[2])
            if v is not None and 0 <= v < 100:
                N[r[0]] = v
        if not i:
            K['to'] = str(today)
        _write(mine, dict(K, raw=raw, new=new))
    P.pop('depth_bad', None)
    W, L = {}, [one_list(raw[sid], first, today) for sid, _ in D]
    this, yesterday = winter(str(today)), str(today - datetime.timedelta(1))
    cold = {}
    for d in raw[D[0][0]]:
        if d[5:7] in COLD:
            cold[winter(d)] = cold.get(winter(d), 0) + 1
    began = min((y for y, n in cold.items() if n >= 30), default=this)       # the first winter that is his: at least 30 of its days
    for i in range((today - first).days + 1):
        d = str(first + datetime.timedelta(i))
        y = winter(d)
        who = 0 if y >= began or len(D) < 2 else 1
        w = W.setdefault(y, [None, '', who, 0])                               # inches, day, station, days from November to March without a number (0 when none of them can have been deeper)
        v = L[who].get(d)
        if v is None:
            w[3] += d[5:7] in COLD and d <= yesterday
        elif w[0] is None or v > w[0] or v == w[0] > 0:                       # twice just as deep: the last time
            w[:2] = [v, d]
    other = {d: v for d, v in (_read(history_file(notes, S['station'])).get('days', {}) if (S or {}).get('station') else {}).items() if v is not None}
    for y, w in W.items():                                                    # a blank day that can't have been the deepest one is nothing to warn about
        if w[0] is not None and w[3] and not hides(L[w[2]], new[D[w[2]][0]], other, y, w[0], today - datetime.timedelta(1)):
            w[3] = 0
    _write(path, {'v': 2, 'who': [n for _, n in D], 'coco': [bool(re.match(r'(US1)?[A-Z]{4}\d{4} (6|10)$', sid)) for sid, _ in D], 'asked': str(today),
                  'last': max(raw[D[0][0]], default=''), 'winters': {str(y): w for y, w in W.items() if w[0] is not None}})
    P['depth_made'] = True
    at = lambda day, h: datetime.datetime.combine(day, datetime.time(h)).timestamp() + 60 * P['off']
    P['depth_next'] = now + 7 * 86400 if not spotting(now) else at(today + datetime.timedelta(1), 9) if str(today) in raw[D[0][0]] else max(now + 7200, at(today, 9))


# ------------------------------------------------------------------ the score cards for the setup: who could it be? From our own list, so nobody is asked
def updown(feet, mine):
    """how high up somebody is, against the owner"""
    if feet is None:
        return ''
    if mine is None:
        return '%s feet up' % format(int(feet), ',')
    d = int(round(feet - mine))
    return 'about as high up as you are' if abs(d) < 75 else '%s feet %s than you' % (format(abs(d), ','), 'higher' if d > 0 else 'lower')


def speed(k):
    """(0 on time, 1 mostly, 2 not known, 3 late; words): does somebody type his number in on the day he measures it? A number that is there now can have come weeks later"""
    if k is None:
        return 2, 'we don\'t know how quickly this person reports'
    if not k[0]:
        return 0, 'official station, reports by itself'
    same, of = int(k[1]), int(k[2])
    n = '. Typed in the same day on %d of %d days' % (same, of)
    return (0, 'reports on time' + n) if same >= 0.78 * of else (1, 'mostly on time' + n) if same >= 0.5 * of else (3, 'often fills in later, not on the day itself' + n)


def ground_cards(lat, lon, feet=None, station='', far=None):
    """{who: [{id, name, title, words, tag}], old: {id: [{the same}]}}: who measures the snow on the ground now, the best one first, and for each of them
    who could give the winters before that. The list: aurora_snow_depth.txt, the deepest snow of each of the last winters, * = many days without a number"""
    L = []
    try:
        with open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'aurora_snow_depth.txt'), encoding='utf-8') as f:
            rows = [l.rstrip('\n').split('|') for l in f]
    except OSError as e:
        log.info('aurora_snow: the list of who measures the snow on the ground: %s', e)
        return {'who': [], 'old': {}}
    end = next((int(r[1]) for r in rows if r[0] == '# last winter'), 2025)
    K = {p[5]: p[7:10] for p in people() if p[5]}                             # who types it in on the day itself, from the other list. Three blanks = an airport or a weather office
    for r in rows:
        if r[0][:1] == '#' or len(r) != 8 or abs(float(r[2]) - lat) > 0.7 or abs(float(r[3]) - lon) > 2.5:
            continue
        d = miles(lat, lon, float(r[2]), float(r[3]))
        if d > (far or FARTHEST) or (feet is not None and r[4] and abs(float(r[4]) - feet) > 1500):     # a mountain top says nothing about the valley
            continue
        v = r[7].split(',')
        w = {end - len(v) + 1 + i: (float(x.rstrip('*')), x[-1] == '*') for i, x in enumerate(v) if x}
        if w:
            L.append({'id': r[0], 'name': town_of(neat(r[1])), 'miles': d, 'feet': float(r[4]) if r[4] else None, 'now': r[5] == '1', 'days': int(r[6]), 'w': w,
                      'coco': bool(re.match(r'US1', r[0])), 'full': {y: x for y, (x, star) in w.items() if not star}, 'speed': speed(K.get(r[0].partition(' ')[0]))})
    hill = lambda s: min(20.0, abs(s['feet'] - feet) / 150.0) if s['feet'] is not None and feet is not None else 0
    spell = lambda y: '%d' % y if y > end - WINTERS + 1 else ''
    top = lambda s: sorted(s['full'].values() or [x for x, _ in s['w'].values()])

    def card(s, words, flags, tag=''):
        return {'id': s['id'], 'name': s['name'], 'title': title(s), 'words': '. '.join(x[:1].upper() + x[1:] for x in words if x) + '.', 'marks': flags, 'tag': tag}
    way = lambda s: s['miles'] + (6 if s['miles'] > NEAR else 0)              # over 15 miles it can be quite different

    def older(s):
        """who could give the winters before s started, the best one first"""
        a, O = min(s['w']), []
        if a <= end - WINTERS + 1:
            return []
        for o in L:
            add = [y for y in o['w'] if y < a]
            both = [y for y in s['full'] if y in o['full']]
            if o is s or len(add) < 3 or len(both) < 3:                       # without winters of both nobody can say how far apart they are
                continue
            x, z = (sum(q['full'][y] for y in both) / len(both) for q in (s, o))
            if abs(x - z) <= max(6, 0.5 * x):
                O.append((abs(x - z) + 0.6 * way(o) + hill(o) - 0.7 * len([y for y in add if not o['w'][y][1]]) - 0.2 * len(add), o, add, round(z - x)))
        return sorted(O, key=lambda x: x[0])[:4]
    W = sorted((s for s in L if s['now']), key=lambda s: way(s) + hill(s))[:25]
    O = {s['id']: older(s) for s in W}
    few = lambda s: 6 if len(s['w']) + max([len(o[2]) for o in O[s['id']]] or [0]) < 8 else 0     # a page with hardly any winters
    # somebody who fills in late never comes before somebody who is on time, also when he is closer by. For the older winters that makes no difference
    W = sorted(W, key=lambda s: (s['miles'] > NEAR and s['id'] != station, s['speed'][0] == 3, 3 * s['speed'][0] + way(s) + hill(s) + (100 - s['days']) / 3.0 - (4 if s['id'] == station else 0) + few(s)))[:5]
    far_off = 'more than %d miles away, so it can be quite different at your house' % NEAR
    who, old = [], {}
    for s in W:
        a, t = min(s['w']), top(s)
        deep = round(sum(t) / len(t))
        who.append(card(s, [updown(s['feet'], feet), s['speed'][1], 'has numbers for %d%% of the past winter days%s' % (s['days'], ', since ' + spell(a) if spell(a) else ''),
                            'hardly ever any snow on the ground' if deep < 1 else '%s %d inch%s at the deepest' % ('usually' if len(t) > 2 else 'so far', deep, '' if deep == 1 else 'es'),
                            far_off if s['miles'] > NEAR else ''], [] if s['speed'][0] == 3 else marks(s, feet), 'late' if s['speed'][0] == 3 else 'far' if s['miles'] > NEAR else ''))
        holes = lambda o, add: sum(o['w'][y][1] for y in add)
        if O[s['id']] or a > end - WINTERS + 1:
            old[s['id']] = [card(o, ['gives you %d older winters, from %d-%02d to %d-%02d' % (len(add), min(add), (min(add) + 1) % 100, max(add), (max(add) + 1) % 100),
                                     'hardly any days are missing' if not holes(o, add) else '%s of these winters %s many missing days' % ('all' if holes(o, add) == len(add) else holes(o, add), 'has' if holes(o, add) == 1 else 'have'),
                                     'in the same winters it %s' % ('had about as much snow on the ground' if abs(d) < 2 else 'was usually %d inches %s' % (abs(d), 'deeper' if d > 0 else 'less')),
                                     updown(o['feet'], feet), far_off if o['miles'] > NEAR else ''], marks(o, feet)) for _, o, add, d in O[s['id']]]
    return {'who': who, 'old': old}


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
    here = json.dumps([S.get(k) for k in ('mode', 'station', 'backup', 'today', 'towns', 'otherwise')] + ['%.4f,%.4f' % (lat, lon)])
    if P.get('here') != here:                                                 # another choice in the setup
        P = {'here': here, 'off': P.get('off')}
    if P.get('off') is None:
        P['off'] = random.randint(0, 60)                                      # minutes. Every website has its own, so they don't all ask at the same moment
    if now >= P.get('copy', 0):
        P['copy'] = now + 86400
        copy_typed(site.get('address', ''), notes)
    try:
        look_ground(P, lat, lon, now, P['off'], S.get('station', '') if S['mode'] == 'auto' else '')
    except Exception as e:
        log.info('aurora_snow: the snow on the ground: %s', e)
    try:
        depth(notes, folder, now, P, S)
    except Exception as e:
        log.info('aurora_snow: the deepest snow on the ground: %s', e)
    yesterday = str(today - datetime.timedelta(1))
    ground = P.get('ground')
    if ground and ground['date'] < yesterday:
        ground = P['ground'] = None
    if S['mode'] == 'hand':
        out = {'v': 2, 'mode': 'hand', 'ground': ground}
        _write(path, out)
        _write(plan, P)
        return out
    H, B = _read(history_file(notes, S['station'])), {}
    if P.get('day') != str(today) or now >= P.get('official', 0):
        P['day'] = str(today)
        try:
            H = official(notes, S['station'], today)
            aurora_diary.good(notes, 'snow')
            P['official'] = now + 7200                                        # every 2 hours until yesterday is in, then once for each new day
            if H['days'].get(yesterday) is not None:
                P['official'] = now + 90000
            elif H['kind'] == VOLUNTEER and not spotting(now):
                P['official'] = now + 43200
        except Exception as e:
            P['official'] = now + 3600
            log.info('aurora_snow: the official numbers: %s', e)
            aurora_diary.bad(notes, 'snow', e)
    if H.get('kind') == VOLUNTEER and spotting(now):
        if P.get('mine_day') != str(today):                                   # today's, a little after he usually has it typed in
            P['mine_day'], P['mine'] = str(today), 0
            P['mine_next'] = datetime.datetime.combine(today, datetime.time()).timestamp() + 60 * min((usual(H, 2) or 420) + 20 + P['off'], 1320)
            if not H.get('raw'):
                P['mine_next'] = now
        if not P['mine'] and now >= P['mine_next']:
            P['mine_next'] = now + 5400
            told('Looking what %s sent this week' % H.get('name', 'your snow station'))
            try:
                P['mine'] = int(fresh(notes, S['station'], today))
                H = _read(history_file(notes, S['station']))
            except Exception as e:
                log.info('aurora_snow: what he sent today: %s', e)
        if S.get('backup'):
            B = _read(history_file(notes, S['backup']))
            gap = H['days'].get(yesterday) is None or not P['mine'] and now_or_never(H, now)
            if P.get('back_day') != str(today) or gap and now >= P.get('back_next', 0):
                P['back_day'], P['back_next'] = str(today), now + 7200
                told('Looking at your backup station')
                try:
                    if not B.get('days'):
                        B = about(S['backup'])
                        first = datetime.date(winter(str(today)), 7, 1)       # only this winter: he stands in for days that are missing now
                        B.update(sid=S['backup'], part=True, days=dict(days_of(S['backup'], first, today - datetime.timedelta(1))), normals=None)
                        _write(history_file(notes, S['backup']), B)
                    else:
                        official(notes, S['backup'], today, False)
                    fresh(notes, S['backup'], today)
                except Exception as e:
                    log.info('aurora_snow: the backup: %s', e)
                B = _read(history_file(notes, S['backup']))
    report = P.get('report')
    if S.get('today', 'closest') == 'nothing' or H.get('kind') == VOLUNTEER:
        report = None
    elif now >= P.get('spotters', 0) and spotting(now):
        P['spotters'] = now + 3500                                            # once an hour
        told('Looking for spotters near you who measured snow today')
        try:
            report = today_report(lat, lon, S, now, P.get('office')) or (report if report and report['date'] == yesterday else None)
        except Exception as e:
            log.info('aurora_snow: %s', e)
        if not P.get('office'):
            try:
                P['office'] = office_of(lat, lon)
            except Exception:
                pass
    had = P.get('report')
    if had and report and had['date'] == yesterday and report['date'] > yesterday:
        P['before'] = had                                                     # so the website can tell new snow from the storm so far
    if report and report['date'] < yesterday:
        report = None
    P['report'] = report
    _write(plan, P)
    if not H.get('days'):
        return None
    out = for_website(H, S, report, now, B, ground)
    if report and P.get('before', {}).get('date') == yesterday and report['date'] > yesterday:
        out['before'] = P['before']['in']
    _write(path, out)
    return out


def keep(site, S, folder, wait=False):
    """called after each round of reports. The looking up happens on its own thread, or here and now (wait, used by the setup)"""
    if S is None:
        for n in (FILE_NAME, 'snow-depth.json'):                              # snow was switched off
            if os.path.exists(os.path.join(folder, n)):
                os.remove(os.path.join(folder, n))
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
        feet = float(sys.argv[3]) if sys.argv[3:] else None
    except (IndexError, ValueError):
        sys.exit('Usage: python3 aurora_snow.py LATITUDE LONGITUDE [FEET]     for example 43.73 -75.71 1804')
    try:
        L = around(lat, lon, feet)
        for s in L:
            print('%-5s %-46s %s.  %s' % ({'good': 'GOOD', 'far': 'FAR', 'late': 'LATE'}[s['level']], title(s), s['why'], s['sid']))
            for b in s['backups'][:1]:
                print('        backup: %s, measures about %s' % (title(b), clock(b['at'])))
        if not any(s['level'] != 'late' for s in L):
            print('Nobody within %d miles reports every day. The owner would have to measure it himself.' % FARTHEST)
        try:
            G = on_the_ground(lat, lon, datetime.date.today())
        except OSError as e:
            G = [{'name': str(e)}]
        print('Snow on the ground from: %s' % (', '.join(g['name'] for g in G) or 'nobody within %d miles' % NEAR))
        r = today_report(lat, lon, {'today': 'closest', 'otherwise': 'nothing'})
        print('Spotters today: %s' % ('%.1f inches, %s, %s' % (r['in'], r['town'], time.strftime('%-I:%M %p', time.localtime(r['t']))) if r else 'no report'))
    except Exception as e:
        sys.exit('PROBLEM: %s: %s' % (type(e).__name__, e))
    print('GOOD: everything answered. Nothing was changed.')


if __name__ == '__main__':
    main()
