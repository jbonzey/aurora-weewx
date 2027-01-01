# aurora_diary.py - remembers what went wrong and when it worked again, for  sudo aurora status
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  same as 0.8.9, the number goes along with the release
#   0.8.9  01-Jan-2027  same as 0.8.8, the number goes along with the release
#   0.8.8  31-Dec-2026  same as 0.8.7, the number goes along with the release
#   0.8.7  31-Dec-2026  own_moment(): every website asks the weather services at its own moment
#   0.8.6  31-Dec-2026  watch(): how each sensor is doing, for the Station page and the report; the restart of the first update is in it also when there was an older gap
#   0.8.5  31-Dec-2026  the restart that comes with the first update is in it too
#   0.8.4  31-Dec-2026  first version
"""
The diary is one small file, notes/diary.json, on this computer. It never goes to the website.

    bad(notes, key, why)     something does not work. The first time this starts a line, after that it only counts the tries
    good(notes, key)         it works. Closes the line, if there is one. Without one nothing is written, so this can be called every time
    note(notes, words)       something that happened at one moment: an update, a restart
    after_round(...)         called after each round of reports: restarts, gaps in the readings, silent sensors, a full disk
    look_site(...)           opens the main page of the website once an hour, and each round while it does not work

It only writes when there is something to say, which spares the memory card of a small computer. Nothing in here ever raises: a diary must not disturb the weather station.

What is in the file:
    began   when the diary was started
    open    {key: [since, last time, tries, why]}       not working now
    past    [[from, to, key, why, tries]]               over. to = null: not known when it ended. key 'note' and 'start' are moments
    seen    the newest record of WeeWX that was looked at for gaps
    run     [process number, when it started] of WeeWX
"""
import contextlib
import fcntl
import json
import logging
import os
import shutil
import threading
import time
import urllib.request
import zlib

log = logging.getLogger(__name__)

VERSION = '0.9.0'
FILE_NAME = 'diary.json'
KEEP = 90 * 86400
MOST = 1500                                   # lines. A connection that comes and goes all day must not make the file big
LOW_DISK = 300e6
SILENT = {'main': 30, 'extra': 90}            # minutes
GOOD = 95                                     # percent of the records of the last 24 hours
MAIN = {'outTemp': 'Outdoor temperature', 'outHumidity': 'Humidity', 'barometer': 'Barometer', 'windSpeed': 'Wind', 'rain': 'Rain'}
NAMES = {'upload': 'Upload', 'live': 'Live readings', 'site': 'Website', 'gap': 'Readings', 'off': 'Readings', 'disk': 'Disk', 'forecast': 'Forecast', 'alerts': 'Weather alerts', 'air': 'Air quality',
         'radio': 'NOAA Radio list', 'normals': "NOAA's normals", 'snow': 'Snowfall numbers', 'release': 'Look for updates'}

_lock = threading.RLock()
_have = {}                                    # {path: (stamp of the file, what was in it)}


def own_moment(lat, lon, most=55):
    """seconds to wait before a question that every website asks after each round of WeeWX, so they don't all ask in the same second. Always the same for one place"""
    return zlib.crc32(('%.4f,%.4f' % (float(lat), float(lon))).encode()) % (most + 1)


def _path(notes):
    return os.path.join(notes, FILE_NAME)


def load(notes):
    """what is in the diary. {} = there is none yet, or it can't be read"""
    p = _path(notes)
    try:
        s = os.stat(p)
        if _have.get(p, (0,))[0] != (s.st_mtime_ns, s.st_size, s.st_ino):
            with open(p, encoding='utf-8') as f:
                d = json.load(f)
            if not (isinstance(d.get('open'), dict) and isinstance(d.get('past'), list)):
                return {}
            _have[p] = ((s.st_mtime_ns, s.st_size, s.st_ino), d)
        return _have[p][1]
    except (OSError, ValueError, AttributeError):
        return {}


def _own(path, notes):
    """the setup runs as root, and WeeWX has to be able to write here too"""
    if os.getuid() == 0:
        s = os.stat(notes)
        os.chown(path, s.st_uid, s.st_gid)


@contextlib.contextmanager
def change(notes):
    """the diary, to change. Another thread, or the aurora command in a window, waits until it is saved"""
    with _lock:
        p = os.path.join(notes, 'diary.lock')
        new = not os.path.exists(p)
        with open(p, 'a') as k:
            if new:
                _own(p, notes)
            fcntl.flock(k, fcntl.LOCK_EX)
            d = json.loads(json.dumps(load(notes))) or {'v': 1, 'began': int(time.time()), 'open': {}, 'past': []}
            yield d
            old = time.time() - KEEP
            d['past'] = sorted((x for x in d['past'] if (x[1] or x[0]) > old), key=lambda x: x[0])[-MOST:]
            p = _path(notes)
            with open(p + '.tmp', 'w', encoding='utf-8') as f:
                json.dump(d, f, ensure_ascii=False, separators=(',', ':'))
            _own(p + '.tmp', notes)
            os.replace(p + '.tmp', p)


def _safe(f):
    def g(notes, *a, **k):
        if not notes or not os.path.isdir(notes):
            return None
        try:
            return f(notes, *a, **k)
        except Exception as e:
            log.debug('aurora_diary: %s: %s', type(e).__name__, e)
    g.__name__, g.__doc__ = f.__name__, f.__doc__
    return g


@_safe
def bad(notes, key, why='', since=None):
    t, why = int(time.time()), ' '.join(str(why).split())[:200]
    with change(notes) as d:
        o = _begin(d, key, int(since or t), why)
        o[1:] = [t, o[2] + 1, why or o[3]]


def _begin(d, key, since, why):
    if key not in d['open']:
        was = next((x for x in reversed(d['past']) if x[2] == key), None)
        if was and was[1] is None:                               # nobody kept the diary for a while, and it is still the same trouble
            d['past'].remove(was)
            d['open'][key] = [was[0], was[0], was[4], was[3]]
    return d['open'].setdefault(key, [since, since, 0, why])


@_safe
def good(notes, key):
    if key in load(notes).get('open', {}):
        with change(notes) as d:
            _close(d, key, int(time.time()))


def _close(d, key, to):
    o = d['open'].pop(key, None)
    if o:
        d['past'].append([o[0], to, key, o[3], o[2]])


@_safe
def note(notes, words, key='note', at=None):
    with change(notes) as d:
        d['past'].append([int(at or time.time())] * 2 + [key, words, 1])


@_safe
def add(notes, lines, began=None):
    """older lines, found in WeeWX's log"""
    with change(notes) as d:
        have = {(x[0], x[2]) for x in d['past']}
        d['past'] += [x for x in lines if (x[0], x[2]) not in have]
        d['filled'] = 1
        if began:
            d['began'] = min(d['began'], int(began))


@_safe
def leave(notes):
    """for when nobody kept the diary for a while: what was open has an end that is not known"""
    if load(notes).get('open'):
        with change(notes) as d:
            for k in list(d['open']):
                _close(d, k, None)


# ------------------------------------------------------------------ after each round of reports
def started():
    """(when this program started, when the computer started)"""
    with open('/proc/uptime') as f:
        boot = time.time() - float(f.read().split()[0])
    with open('/proc/self/stat') as f:
        ticks = int(f.read().rpartition(')')[2].split()[19])
    return int(boot + ticks / os.sysconf('SC_CLK_TCK')), int(boot)


def gaps(db, since, until):
    """[(last record before, first record after)]: where two or more records are missing"""
    out, last = [], None
    for t, every in db.genSql('SELECT dateTime, `interval` FROM %s WHERE dateTime >= ? AND dateTime <= ? ORDER BY dateTime' % db.table_name, (since, until)):
        if last and t - last > max(1, every or 5) * 60 * 2 + 60:
            out.append((last, t))
        last = t
    return out


def why_gap(a, b, run, boot):
    """(key, words)"""
    if a < run <= b + 60:
        return 'off', 'The computer had restarted' if a < boot <= b + 60 else 'WeeWX had restarted'
    return 'gap', 'WeeWX was on, but nothing came in from the station' if run <= a else ''


def silent_for(db, name, now):
    """(minutes of records without this one, when it had its last value). None = it had no value in the last week"""
    row = db.getSql('SELECT dateTime FROM %s WHERE %s IS NOT NULL AND dateTime > ? AND dateTime <= ? ORDER BY dateTime DESC LIMIT 1' % (db.table_name, name), (now - 7 * 86400, now))
    if not row:
        return None
    m = db.getSql('SELECT SUM(`interval`) FROM %s WHERE dateTime > ? AND dateTime <= ?' % db.table_name, (row[0], now))
    return (m and m[0]) or 0, row[0]


def odd_rain(ask, table, now):
    """True for a station that only says something about rain while it rains. Then no news is good news"""
    row = next(iter(ask('SELECT COUNT(rain), SUM(rain > 0), COUNT(*) FROM %s WHERE dateTime > ? AND dateTime <= ?' % table, (now - 7 * 86400, now))), None)
    return bool(row and row[2] and row[0] < row[2] * 0.5 and row[0] == (row[1] or 0))


def watch(ask, table, now, have, sensors, last_of):
    """how each sensor is doing. ask: runs a question to the weather history and gives the lines. sensors: {column: name}, the extra ones the owner picked. last_of(column): when an
    older value came in, or None. Reads the records of the last 24 hours, and only those: WeeWX being off is not the fault of a sensor

        [{'name', 'kind': 'main' or 'extra', 'state', 'last': when, 'got': percent, 'out': how often it dropped out}]
        state   ok = working, some = pieces are missing, off = silent for 30 minutes (90 for an extra one), gone = a main one that is silent for more than 7 days, so the website leaves it out
    """
    names = [(k, v, 'main') for k, v in MAIN.items() if k in have] + [(k, v, 'extra') for k, v in sensors.items() if k in have and v]
    if not names:
        return []
    rows = list(ask('SELECT dateTime, `interval`, %s FROM %s WHERE dateTime > ? AND dateTime <= ? ORDER BY dateTime' % (', '.join(k for k, _, _ in names), table), (now - 86400, now)))
    if not rows:
        return []
    out, odd = [], odd_rain(ask, table, now) if 'rain' in have else False
    for i, (k, title, kind) in enumerate(names, 2):
        if k == 'rain' and odd:
            continue
        got = [r for r in rows if r[i] is not None]
        last = got[-1][0] if got else last_of(k)
        if not last and kind == 'main':                          # this station does not have one
            continue
        quiet = sum(r[1] or 5 for r in rows if r[0] > (last or 0)) if got else 1440
        every = rows[-1][1] or 5
        n = 100.0 * len(got) / len(rows)
        state = 'ok' if n >= GOOD else 'some'
        if quiet >= max(SILENT[kind], every * 2 + 1 if every > 5 else 0) or not got:
            state = 'gone' if kind == 'main' and k != 'outTemp' and last and now - last > 7 * 86400 else 'off'
        drops = sum(1 for a, b in zip(rows, rows[1:]) if a[i] is not None and b[i] is None) + (rows[0][i] is None and bool(got))
        out.append({'name': title, 'kind': kind, 'state': state, 'last': int(last) if last else None, 'got': int(n) if n < 100 else 100, 'out': drops})
    return out


@_safe
def after_round(notes, db, now, have, sensors):
    """db: the weather history, only read. have: its columns. sensors: {column: name} the owner picked"""
    d, (run, boot) = load(notes), started()
    lines, opened, closed = [], [], []
    new = d.get('run') is None or d['run'][0] != os.getpid() or abs(d['run'][1] - run) > 600       # the clock may still be set right after a start
    seen = d.get('seen') or now - 30 * 86400
    G = gaps(db, seen, now)
    starts = [x for x in d.get('past', []) if x[2] == 'start']
    for a, b in G:
        k, w = why_gap(a, b, run, boot)
        if k == 'gap' and not w and any(a < x[0] <= b + 60 for x in starts):                         # an older one, and the log knows of a start in it
            k, w = 'off', 'WeeWX had restarted'
        lines.append([int(a), int(b), k, w, 1])
    if new and d and not any(x[2] == 'off' and x[0] < run <= x[1] + 60 for x in lines):      # nothing is missing around this start: a short restart, or the station kept the readings itself
        lines.append([run, run, 'start', 'The computer had restarted, and WeeWX with it' if boot > (d.get('run') or [0, run - 600])[1] + 60 else 'WeeWX restarted', 1])
    odd = odd_rain(db.genSql, db.table_name, now) if 'rain' in have else False
    for name, title, most in [(k, v, SILENT['main']) for k, v in MAIN.items()] + [(k, v, SILENT['extra']) for k, v in sensors.items()]:
        if name not in have or not title or name == 'rain' and odd:
            continue
        key, s = 'sensor:' + title, silent_for(db, name, now)
        if s and s[0] >= most and key not in d.get('open', {}):
            opened.append((key, s[1]))
        elif s and s[0] < most and key in d.get('open', {}):
            closed.append(key)
    free = shutil.disk_usage(notes).free
    if free < LOW_DISK and 'disk' not in d.get('open', {}):
        opened.append(('disk', None))
    elif free > LOW_DISK * 1.3 and 'disk' in d.get('open', {}):
        closed.append('disk')
    if not d or new or lines or opened or closed:                                                    # else nothing is written at all
        with change(notes) as d:
            off = [x for x in lines if x[2] == 'off']                                                # told once, as the gap and not as a restart too
            d['past'] = [x for x in d['past'] if x[2] != 'start' or not any(o[0] < x[0] <= o[1] + 60 for o in off)] + lines
            d['run'], d['seen'] = [os.getpid(), run], int(now)
            for k, since in opened:
                why = 'only %d MB free' % (free / 1e6) if k == 'disk' else 'no readings'
                _begin(d, k, int(since or time.time()), why)[1:] = [int(time.time()), 1, why]
            for k in closed:
                _close(d, k, int(time.time()))


# ------------------------------------------------------------------ the website, once an hour
_site = {'next': 0, 'since': None}


@_safe
def look_site(notes, address):
    """two bad looks in a row count, a single one does not"""
    if not address or time.time() < _site['next']:
        return
    why = ''
    try:
        r = urllib.request.Request(address.rstrip('/') + '/index.php', headers={'User-Agent': 'Aurora for WeeWX (looks whether its website works)'})
        with urllib.request.urlopen(r, timeout=30) as f:
            if b'PAGE-RENDER-COMPLETE' not in f.read(3000000):
                why = 'the main page did not come through whole'
    except Exception as e:
        why = 'the main page did not open (%s)' % (getattr(e, 'reason', None) or e or type(e).__name__)
    if not why:
        _site.update(next=time.time() + 3500, since=None)
        good(notes, 'site')
    elif _site['since'] is None and 'site' not in load(notes).get('open', {}):
        _site['since'] = time.time()
    else:
        bad(notes, 'site', why, _site['since'])


# ------------------------------------------------------------------ the live readings, every 10 seconds or so
_live = {'since': None, 'told': 0}


def live(notes, why=''):
    """'' = that one arrived. A few that get lost are normal: it counts when nothing arrived for 5 minutes, and is written at most every 5 minutes"""
    if not why:
        if _live['since'] is not None or not _live['told']:
            _live.update(since=None, told=1)
            good(notes, 'live')
        return
    t = time.time()
    if _live['since'] is None:
        _live['since'] = t
    elif t - _live['since'] > 300 and t - _live['told'] > 300:
        _live['told'] = t
        bad(notes, 'live', why, _live['since'])
