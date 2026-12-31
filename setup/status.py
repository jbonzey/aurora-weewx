# status.py - what  sudo aurora status  shows: everything that helps to find out why something does not work, and what went wrong before
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.6   31-Dec-2026
# Revision history
#   0.8.6  31-Dec-2026  a line for each sensor, also for one that comes and goes; how often a RTLDavis receiver lost the station; a crash is one line, with its cause; a warning that keeps coming is not "all is well"
#   0.8.5  31-Dec-2026  asks GitHub for the newest release; a main reading that is silent for 7 days is no trouble any more, just like on the website; says what common lines in the log mean
#   0.8.4  31-Dec-2026  first version. Before, this was a short list in the program aurora
"""
It only looks. The one thing it writes is the report file, aurora-report.txt.
Every part stands on its own: when one can't be looked at, the others still show. It also works when WeeWX does not start, or when weewx.conf can't be read.

The report is meant to be shown to other people. So passwords, keys, the FTP login, the exact place, email addresses and addresses of the home network are left out.
"""
import datetime
import email.utils
import glob
import hashlib
import json
import os
import platform
import re
import shutil
import sqlite3
import subprocess
import sys
import time
import urllib.parse

HIDDEN = '(left out)'
SETUP = 'sudo aurora setup'
A = None                                      # the program aurora


# ------------------------------------------------------------------ words
def ago(t, now=None):
    s = max(0, (now or time.time()) - t)
    return 'just now' if s < 60 else long(s) + ' ago'


def long(s):
    """how long, in words"""
    n = lambda x, w: '%d %s%s' % (x, w, '' if x == 1 else 's')
    m = int(round(s / 60))
    if m < 1:
        return 'less than a minute'
    if m < 90:
        return n(m, 'minute')
    if m < 48 * 60:
        h, m = divmod(m, 60)
        return n(h, 'hour') + (' ' + n(m, 'minute') if m and h < 6 else '')
    return n(int(round(m / 1440)), 'day')


def each(s):
    return long(s).replace('1 minute', 'minute') if s == 60 else long(s)


def clock(t):
    return time.strftime('%-I:%M %p', time.localtime(t)).replace('AM', 'am').replace('PM', 'pm')


def day(t):
    return time.strftime('%b %-d', time.localtime(t))


def when(t):
    return '%s, %s' % (day(t), clock(t)) if time.localtime(t)[:3] != time.localtime()[:3] else 'today, ' + clock(t)


def size(b):
    return '%.1f GB' % (b / 1e9) if b >= 1e9 else '%d MB' % (b / 1e6)


def run(*a, seconds=15):
    try:
        return subprocess.run(a, capture_output=True, text=True, errors='replace', timeout=seconds, env=dict(os.environ, LC_ALL='C')).stdout.strip()
    except (OSError, subprocess.SubprocessError):
        return ''


def load(path):
    try:
        with open(path, encoding='utf-8') as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


# ------------------------------------------------------------------ what other people must not see
class Private(object):
    def __init__(self, base, conf):
        a = load(os.path.join(base, 'answers.json'))
        self.drop, self.mask, self.place = set(), set(), []
        for k in ('ftp_password', 'snow_password', 'post_code', 'snow_salt'):
            self.drop.add(str(a.get(k) or ''))
        for k in ('ftp_user', 'ftp_host'):
            self.mask.add(str(a.get(k) or '').partition(':')[0])
        try:
            with open(os.path.join(base, 'notes', 'github-key')) as f:
                self.drop.add(f.read().strip())
        except OSError:
            pass
        try:                                                     # read as text, because it may be broken
            with open(conf, encoding='utf-8', errors='replace') as f:
                for l in f:
                    m = re.match(r'\s*([\w-]+)\s*=\s*(.*?)\s*$', l)
                    if m:
                        v = m.group(2).strip('"\'')
                        if re.search(r'passw|passcode|api_?key|token|secret|app_?key|claude_key', m.group(1), re.I):
                            self.drop.add(v)
                        elif m.group(1) in ('station', 'username', 'user', 'user_id', 'station_id', 'site', 'identifier') and len(v) >= 4 and re.search(r'\d', v) and v != 'replace_me':
                            self.mask.add(v)                     # the number of a station at a weather service leads to its place on a map
                        elif m.group(1) in ('latitude', 'longitude'):
                            self.place.append(v)
        except (OSError, TypeError):
            pass
        self.place = [abs(float(x)) for x in self.place + [a.get('latitude'), a.get('longitude')] if re.match(r'-?\d+(\.\d+)?$', str(x or ''))]
        self.drop = {x for x in self.drop if len(x) >= 5 and x not in ('replace_me', 'weewx')}     # those two are what WeeWX comes with
        site = urllib.parse.urlsplit(str(a.get('address') or '')).hostname or ''
        self.mask = sorted((x for x in self.mask if len(x) >= 3 and x not in site), key=len, reverse=True)

    def __call__(self, t):
        """a line from somewhere else (a log, an error) without anything private. '' = it held a password, so nothing of it is shown"""
        t = str(t)
        if any(x in t or urllib.parse.quote(x) in t or urllib.parse.quote_plus(x) in t for x in self.drop):
            return ''
        for x in self.mask:
            t = re.sub(r'(?<![\w.])%s(?!\w)' % re.escape(x), HIDDEN, t)
        t = re.sub(r'<urlopen error (?:\[Errno -?\d+\] )?(.*?)>', r'\1', t)
        t = re.sub(r'//[^\s/@]+@', '//', t)
        t = re.sub(r'[\w.+-]+@[\w-]+(\.[\w-]+)+', HIDDEN, t)
        t = re.sub(r'(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.])', HIDDEN, t)
        t = re.sub(r'(?<![\w:])(?:[0-9a-fA-F]{1,4}:){4,7}[0-9a-fA-F]{1,4}(?![\w:])|(?<![\w:])[0-9a-fA-F:]*[0-9a-fA-F]::[0-9a-fA-F:]*(?![\w:])', HIDDEN, t)
        t = re.sub(r'(?<![\w:])(?:[0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}(?![\w:])', HIDDEN, t)
        t = re.sub(r'/home/[^/\s]+', '/home/' + HIDDEN, t)
        return re.sub(r'\d{1,3}\.\d+', lambda m: HIDDEN if any(abs(float(m.group()) - p) < 0.06 for p in self.place) and len(m.group().partition('.')[2]) >= 2 else m.group(), t)


# ------------------------------------------------------------------ the report
class Report(object):
    def __init__(self, hide):
        self.text, self.troubles, self.hide = [], [], hide
        self.color = sys.stdout.isatty()

    def put(self, t='', only_file=False):
        self.text.append(t)
        if not only_file:
            if self.color:
                t = re.sub(r'^ok  ', '\033[32mok\033[0m  ', t)
                t = re.sub(r'^LOOK', '\033[1;31mLOOK\033[0m', t)
                t = re.sub(r'^([A-Z][A-Z ,\'0-9a-z]*)$', '\033[1m\\1\033[0m', t) if t.isupper() or t.startswith('WHAT HAS') else t
            A.FB.line(t)

    def head(self, t, words=''):
        self.put()
        self.put(t)
        A.FB.now(words or 'Looking')

    def row(self, good, name, value):
        """good: True, False, or None for something that is only told"""
        self.put('%-5s %-22s %s' % ({True: 'ok', False: 'LOOK', None: ''}[good], name, value))
        return good

    def trouble(self, name, words, tip='', first=5, follows=False):
        """first: 1 = most likely the cause of the others. follows: comes by itself when WeeWX does not run, so it is only listed when it does"""
        self.troubles.append((first, name, words, tip, follows))


def part(r, title, words, f, *a):
    r.head(title, words)
    try:
        return f(r, *a)
    except Exception as e:                                       # one part that can't be looked at never takes the others along
        r.row(None, 'Not known', 'this part could not be looked at (%s: %s)' % (type(e).__name__, r.hide(e)[:160]))


# ------------------------------------------------------------------ the log of WeeWX
def log_lines(days, most=400000):
    """[(time, level, words)], the oldest first. From the journal, else from the log files"""
    out, since = [], time.time() - days * 86400
    try:
        p = subprocess.Popen(['journalctl', '-u', 'weewx', '-o', 'short-unix', '-r', '-q', '--no-pager', '--since', '@%d' % since], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, text=True, errors='replace')
        try:
            end = time.time() + 25
            for i, l in enumerate(p.stdout):                     # the newest first, so a very long log only loses the oldest part
                m = re.match(r'(\d+)\.\d+ \S+ (weewx\w*)(?:\[\d+\])?: (.*)', l)
                if m:
                    out.append((int(m.group(1)), m.group(3)))
                if i > most or not i % 500 and time.time() > end:
                    break
        finally:
            p.kill()
            p.wait()
    except OSError:
        pass
    out.reverse()
    if not out:
        for p in ('/var/log/weewx/weewxd.log', '/var/log/weewx/weewx.log', '/var/log/weewx.log', '/var/log/syslog', '/var/log/messages'):
            p = os.environ.get('AURORA_LOG', p)
            if os.path.exists(p):
                out = [x for f in (p + '.1', p) if os.path.exists(f) for x in file_lines(f) if x[0] > since]
            if out:
                break
    L = []
    for t, w in out:
        m = re.match(r'(DEBUG|INFO|WARNING|ERROR|CRITICAL) (?:([\w.]+): )?(.*)', w)
        L.append((t, m.group(1), m.group(3).strip()) if m else (t, 'INFO', w))
    return L


def file_lines(path):
    out, now = [], time.time()
    with open(path, 'rb') as f:
        f.seek(max(0, os.path.getsize(path) - 20000000))
        for l in f.read().decode('utf-8', 'replace').splitlines():
            m = re.match(r'(\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d|[A-Z][a-z]{2} [ \d]\d \d\d:\d\d:\d\d)\S* (?:\S+ )?(weewx\w*)(?:\[\d+\])?: (.*)', l)
            if m:
                s = m.group(1).replace('T', ' ')
                try:
                    t = time.mktime(time.strptime(s, '%Y-%m-%d %H:%M:%S')) if s[0].isdigit() else time.mktime(time.strptime('%d %s' % (time.localtime().tm_year, s), '%Y %b %d %H:%M:%S'))
                except ValueError:
                    continue
                if t > now + 86400:                              # those have no year: December, seen in January
                    t = time.mktime(time.strptime('%d %s' % (time.localtime().tm_year - 1, s), '%Y %b %d %H:%M:%S'))
                out.append((int(t), m.group(3)))
    return out


def from_log(L):
    """lines for the diary, made from an older log: uploads that failed, and starts of WeeWX"""
    out, bad = [], None
    for t, _, w in L:
        if 'Starting up weewx version' in w:
            out.append([t, t, 'start', 'WeeWX restarted', 1])
        m = re.match(r'(?:onepush|OnePush): sent (\d+) files? in [\d.]+ s(?: \(second try\))?(?:, (\d+) left: (.*?)\. (?:One second try|The rest goes).*)?$', w)
        if not m:
            continue
        if m.group(3) and 'still being written' not in m.group(3):
            if bad is None:
                bad = [t, t, 'upload', m.group(3)[:200], 0]
            bad[4] += 1
        elif bad:
            bad[1] = t
            out.append(bad)
            bad = None
    if bad:
        out.append(bad[:1] + [None] + bad[2:])
    return out


def folded(L):
    """[(time, level, words)] of the errors and warnings. The many lines of a crash become one, with its cause"""
    out, crash = [], None

    def why(t, level, cause, stars):
        """goes with the line before, which says what was being done. One cause is enough"""
        if out and t - out[-1][0] <= 3 and (stars or re.search('xception|rror', out[-1][2])):
            if 'It stopped with' not in out[-1][2]:
                out[-1] = (t, out[-1][1], '%s. It stopped with: %s' % (out[-1][2].rstrip('.: '), cause))
        else:
            out.append((t, level, 'Something stopped with: ' + cause))
    for t, level, w in L:
        if level not in ('ERROR', 'CRITICAL', 'WARNING'):
            continue
        plain = re.sub(r'^(\*{4}|paramiko\.transport:)\s*', '', w).strip()
        stars = w.startswith('****')
        if crash and (t - crash[0] > 3 or crash[1] > 80):
            crash = None
        if 'Traceback (most recent call last)' in w:
            crash = [t, 0]
            continue
        if crash:
            crash[1] += 1
            if re.match(r'[\w.]*(Error|Exception|Exit|Interrupt|Timeout|EOF|Refused)\w*(:|$)', plain):          # the last line of it, the cause
                crash = None
                why(t, level, plain, stars)
            continue
        if stars:                                                # what WeeWX adds to the line before
            if re.match(r'[\w.]*(Error|Exception)\b', plain):
                why(t, level, plain, True)
            continue
        if plain and not re.match(r'[\w.]+:$', plain):
            out.append((t, level, plain))
    return out


def errors(L):
    """[(newest time, how often, words)]: the same message counts as one, also when the numbers in it differ"""
    G = {}
    for t, level, w in folded(L):
        k = re.sub(r'\d+', '#', w)[:120]
        n = G.get(k, (0, 0, ''))
        G[k] = (t, n[1] + 1, w)
    return sorted(G.values(), reverse=True)


# ------------------------------------------------------------------ the parts
def computer(r, base, data, zone):
    m = ''
    for p in ('/proc/device-tree/model', '/sys/class/dmi/id/product_name'):
        try:
            with open(p) as f:
                m = f.read().strip('\0 \n')
            break
        except OSError:
            pass
    r.row(None, 'Computer', '%s%s, %s processor cores' % (m + ', ' if m else '', platform.machine(), os.cpu_count()))
    try:
        with open('/etc/os-release') as f:
            name = re.search(r'^PRETTY_NAME="?([^"\n]+)', f.read(), re.M).group(1)
    except (OSError, AttributeError):
        name = platform.system()
    r.row(None, 'System', '%s, kernel %s, Python %s' % (name, platform.release(), platform.python_version()))
    with open('/proc/uptime') as f:
        up = float(f.read().split()[0])
    r.row(None, 'On since', '%s (%s)' % (when(time.time() - up), long(up)))
    for p in dict.fromkeys(x for x in (data, base) if x and os.path.isdir(x)):
        s, d = os.statvfs(p), shutil.disk_usage(p)
        what = 'Disk' if p == data or not data else 'Disk of Aurora'
        if p != data and data and os.stat(p).st_dev == os.stat(data).st_dev:
            continue
        ro = bool(s.f_flag & os.ST_RDONLY)
        good = r.row(d.free > 500e6 and not ro, what, '%s free of %s%s' % (size(d.free), size(d.total), ', and NOTHING CAN BE WRITTEN on it' if ro else ''))
        if ro:
            r.trouble(what, 'Nothing can be saved, because the disk is read-only. Linux does that when a disk or memory card is failing.', 'Copy your weather history to another place now. Then restart the computer.', 1)
        elif not good:
            r.trouble(what, 'Only %s free. WeeWX stops saving when it is full.' % size(d.free), 'Delete files you don\'t need. To see what is big:  sudo du -xh / | sort -h | tail -20', 2)
        if s.f_files and s.f_favail < 2000:
            r.trouble(what, 'There is room for only %d more files.' % s.f_favail, '', 2)
    with open('/proc/meminfo') as f:
        M = {l.split(':')[0]: int(l.split()[1]) * 1024 for l in f if ':' in l}
    good = r.row(M.get('MemAvailable', 9e9) > 60e6, 'Memory', '%s free of %s' % (size(M.get('MemAvailable', 0)), size(M['MemTotal'])))
    if not good:
        r.trouble('Memory', 'Only %s of memory is free. Linux may stop WeeWX to make room.' % size(M['MemAvailable']), 'Restart the computer, or stop other programs on it.', 3)
    try:
        with open('/sys/class/thermal/thermal_zone0/temp') as f:
            c = int(f.read()) / 1000
        if 10 < c < 130:
            r.row(c < 80, 'Processor heat', '%d F' % round(c * 1.8 + 32))
            if c >= 80:
                r.trouble('Processor heat', 'The processor is very hot (%d F), so it slows itself down.' % round(c * 1.8 + 32), 'Give it air, or a fan.', 6)
    except (OSError, ValueError):
        pass
    if shutil.which('vcgencmd'):                                 # a Raspberry Pi tells whether its power supply is strong enough
        m = re.search(r'0x([0-9a-f]+)', run('vcgencmd', 'get_throttled'))
        if m:
            v = int(m.group(1), 16)
            r.row(not v & 0x10001, 'Power supply', 'strong enough' if not v & 0x10001 else 'TOO WEAK ' + ('right now' if v & 1 else 'at some moment since the last start'))
            if v & 0x10001:
                r.trouble('Power supply', 'The power supply of this Raspberry Pi is too weak. That causes strange errors, lost USB devices and damaged memory cards.', 'Use the official power supply, and a short cable.', 3)
    s = run('timedatectl', 'show', '-p', 'NTPSynchronized', '--value')
    now = time.localtime()
    r.row(None if s not in ('yes', 'no') else s == 'yes', 'Clock', '%s %s%s' % (time.strftime('%b %-d, %Y', now), clock(time.time()), {'yes': ', set by the internet', 'no': ', NOT set by the internet'}.get(s, '')))
    if s == 'no':
        r.trouble('Clock', 'The clock of this computer is not being set by the internet, so it can slowly get wrong.', 'sudo timedatectl set-ntp true', 6)
    if zone:
        from zoneinfo import ZoneInfo
        there = datetime.datetime.now(ZoneInfo(zone)).utcoffset()
        if there != datetime.datetime.now().astimezone().utcoffset():
            r.row(False, 'Time zone', 'this computer is not in the time zone of your website (%s)' % zone)
            r.trouble('Time zone', 'This computer uses another time zone than your website (%s), so readings look hours old.' % zone, 'sudo timedatectl set-timezone %s   and then restart WeeWX' % zone, 3)


def weewx_part(r, pc, st, wrong, L, D):
    """returns whether it runs"""
    S = dict(l.split('=', 1) for l in run('systemctl', 'show', 'weewx', '-p', 'ActiveState,SubState,Result,NRestarts,UnitFileState,ActiveEnterTimestamp,LoadState').splitlines() if '=' in l)
    on = S.get('ActiveState') == 'active' if S else A.Computer.running(None)
    if on:
        since = run('date', '-d', S.get('ActiveEnterTimestamp', ''), '+%s') if S.get('ActiveEnterTimestamp') else ''
        r.row(True, 'WeeWX', 'running' + (', since %s (%s)' % (when(int(since)), long(time.time() - int(since))) if since.isdigit() else ''))
    else:
        r.row(False, 'WeeWX', 'NOT running' + (' (%s)' % S['Result'] if S.get('Result') not in (None, '', 'success') else ''))
        last = [r.hide(w) for t, l, w in L if l == 'CRITICAL' and time.time() - t < 7 * 86400 and not re.match(r'\*{4}\s+(Waiting|Exiting|retrying|Traceback|File)', w, re.I)]
        last = re.sub(r'^\*{4}\s*', '', last[-1]) if last else ''
        wrong or r.trouble('WeeWX', 'WeeWX is not running, so nothing new is measured or sent.' + (' The last thing it said: %s' % last[:240] if last else ''), 'sudo systemctl restart weewx   Wait a minute, then run  sudo aurora status  again.', 2)
    if S.get('UnitFileState') == 'disabled':
        r.row(False, 'After a restart', 'WeeWX does NOT start by itself')
        r.trouble('After a restart', 'WeeWX does not start by itself when the computer restarts.', 'sudo systemctl enable weewx', 4)
    if wrong:
        r.row(False, 'WeeWX itself', wrong)
    try:
        import weewx
        w = os.path.dirname(os.path.realpath(weewx.__file__))
        new = (load(os.path.join(st['notes'], 'newest-release.json')).get('others') or {}).get('weewx')
        r.row(None, 'Version', '%s, installed %s%s' % (weewx.__version__, 'as a system package' if w.startswith(('/usr/share', '/usr/lib')) else 'with pip',
                                                    '. Newest is %s' % new if new and A.version_key(new) != A.version_key(weewx.__version__) else ''))
    except ImportError:
        pass
    x = load(os.path.join(st['base'], 'made', 'aurora-extra.json'))
    if x.get('station'):
        r.row(None, 'Station', '%s%s' % (x['station'], ', driver ' + x['driver'] if x.get('driver') else ''))
    n = [p for p in D.get('past', []) if p[2] in ('start', 'off') and p[0] > time.time() - 7 * 86400]
    r.row(None, 'Restarts this week', '%d%s' % (len(n), ', the last one %s' % when(n[-1][1] or n[-1][0]) if n else ''))
    if pc:
        ours = {os.path.basename(p) for p in glob.glob(os.path.join(A.HERE, 'weewx/bin/user/*.py'))}
        more = sorted(f[:-3] for f in os.listdir(pc.user) if f.endswith('.py') and f not in ours and f not in ('__init__.py', 'extensions.py')) if os.path.isdir(pc.user) else []
        r.row(None, 'Other add-ons', ', '.join(more[:25]) + (' and %d more' % (len(more) - 25) if len(more) > 25 else '') if more else 'none')
        c = pc.load()
        S, Q = c.get('StdReport', {}), c.get('Engine', {}).get('Services', {})
        gone = [x for x in A.REPORTS if str(S.get(x, {}).get('enable', 'true')).lower() not in ('true', 'yes', '1', 'on') or x not in S] + [s for k, s in A.SERVICES if s not in A.listed(Q.get(k, []))]
        r.row(not gone, 'weewx.conf', 'can be read, and Aurora is in it' if not gone else 'part of Aurora is missing or switched off: ' + ', '.join(gone))
        if gone:
            r.trouble('weewx.conf', 'Part of Aurora is missing in weewx.conf, or switched off (%s). Somebody changed or replaced that file.' % ', '.join(gone), SETUP + '   and go through it once. Your answers are still filled in.', 2)
    return on


NOT_OURS = re.compile(r'user\.(?!aurora_)\w+\.(RealtimeClientraw|WsWXCalculate|WsArchive|StdWSXTypes|WsWXArchive)$')


def numbers(r, pc, L):
    """how much work WeeWX has, how long its reports take, and what it sends to other services"""
    c, now = pc.load(), time.time()
    pid = run('systemctl', 'show', 'weewx', '-p', 'MainPID', '--value')
    try:
        with open('/proc/%d/stat' % int(pid)) as f:
            S = f.read().rpartition(')')[2].split()
        with open('/proc/%d/status' % int(pid)) as f:
            rss = int(re.search(r'VmRSS:\s*(\d+)', f.read()).group(1)) * 1024
        with open('/proc/uptime') as f:
            on = float(f.read().split()[0]) - int(S[19]) / os.sysconf('SC_CLK_TCK')
        r.row(None, 'WeeWX uses', '%s of memory, %.1f%% of one processor core' % (size(rss), 100 * (int(S[11]) + int(S[12])) / os.sysconf('SC_CLK_TCK') / max(on, 1)))
    except (OSError, ValueError, AttributeError, IndexError):
        pass
    A_ = c.get('StdArchive', {})
    r.row(None, 'Saves a record', 'every %s, made by %s' % (each(A.interval(pc)), 'the station' if str(A_.get('record_generation', 'hardware')).lower() == 'hardware' else 'WeeWX'))
    # the reports: when each one ran last and how long it took
    G = {}
    for t, _, w in L:
        m = re.match(r'Generated (\d+) (?:files|images) for (?:report )?(\w+) in ([\d.]+) seconds', w)
        if m:
            g = G.setdefault(m.group(2), {})
            if t - g.get('at', 0) > 60:
                g.update(at=t, sec=0.0, n=0)
            g['at'], g['sec'], g['n'] = t, g['sec'] + float(m.group(3)), g['n'] + int(m.group(1))
            g['most'] = max(g.get('most', 0), g['sec'])
    every, total = A.interval(pc), 0
    R = c.get('StdReport', {})
    for n in [n for n in R if isinstance(R[n], dict) and R[n].get('skin') and n != 'Defaults' and str(R[n].get('enable', 'true')).lower() in ('true', 'yes', '1', 'on')]:
        g = G.get(n)
        total += g['sec'] if g else 0
        r.row(None, n, '%s, took %.1f seconds, at most %.1f' % (ago(g['at']), g['sec'], g['most']) if g else 'on')
    if total:
        r.row(total < every * 0.6, 'All reports', '%.1f seconds of every %s' % (total, each(every)))
        if total >= every * 0.6:
            r.trouble('Reports', 'The reports of WeeWX take %d seconds, and there is a new record every %s. They can fall behind.' % (total, long(every)), 'Switch off reports you don\'t use, in weewx.conf under [StdReport].', 6)
    # sent to other services
    good, bad = {}, {}
    for t, l, w in L:
        m = re.match(r'([\w -]+): (Published record|Failed to publish record|Bad login|SSL error)(.*)', w)
        if m:
            (good if m.group(2) == 'Published record' else bad).setdefault(m.group(1), []).append((t, m.group(2) + m.group(3)))
    if good or bad:
        for n in sorted(set(good) | set(bad)):
            g, b = good.get(n, []), bad.get(n, [])
            r.row(bool(g) and (not b or g[-1][0] >= b[-1][0]), n, ('last sent %s, ' % ago(g[-1][0]) if g else 'nothing sent, ') + ('no failures in 7 days' if not b else '%d failed in 7 days, the last one %s' % (len(b), when(b[-1][0]))))
            if b and (not g or g[-1][0] < b[-1][0]):
                r.trouble(n, 'WeeWX can\'t send your readings to %s now: %s' % (n, r.hide(b[-1][1])[:140]), 'Aurora has nothing to do with this one. Check that service in weewx.conf, under [StdRESTful].', 8)
    else:
        on = [k for k, v in c.get('StdRESTful', {}).items() if isinstance(v, dict) and str(v.get('enable', 'false')).lower() in ('true', 'yes', '1', 'on')]
        r.row(None, 'Also sends to', ', '.join(on) or 'no other services')
    Q = {}
    for t, _, w in L:
        m = re.search(r"value '(\w+)' \S+ outside limits", w)
        if m:
            Q[m.group(1)] = Q.get(m.group(1), 0) + 1
    r.row(None, 'Thrown out', ', '.join('%s %d' % x for x in sorted(Q.items(), key=lambda x: -x[1])[:8]) + ' (impossible values, in 7 days)' if Q else 'no impossible values in 7 days')
    more = [s for v in c.get('Engine', {}).get('Services', {}).values() for s in A.listed(v) if s.startswith('user.') and not s.startswith('user.aurora_')]
    r.row(None, 'Other services', ', '.join(more) or 'none')


def files_part(r, pc, L):
    """the files of the plugin: clientraw, WEEWXtags and the NOAA reports"""
    c, now, every, gone = pc.load(), time.time(), A.interval(pc), []
    V = []
    for f, n in (('aurora_rtcr', 'live readings'), ('aurora_search', 'tags'), ('aurora_ws', 'day and night'), ('aurora_push', 'upload')):
        try:
            V.append('%s %s' % (n, re.search(r"^(?:\w+_)?VERSION = '([\d.]+)", A.read(os.path.join(pc.user, f + '.py')), re.M).group(1)))
        except (OSError, AttributeError):
            V.append(n + ' MISSING')
    r.row('MISSING' not in ' '.join(V), 'Plugin', ', '.join(V))
    if 'MISSING' in ' '.join(V):
        r.trouble('Plugin', 'A part of the plugin is not in WeeWX.', SETUP + '   and go through it once. Your answers are still filled in.', 2)
    old = [s for v in c.get('Engine', {}).get('Services', {}).values() for s in A.listed(v) if NOT_OURS.match(s)]
    old += [n for n, v in c.get('StdReport', {}).items() if isinstance(v, dict) and v.get('skin') in ('WEEWXtags', 'Clientraw', 'Saratoga') and str(v.get('enable', 'true')).lower() in ('true', 'yes', '1', 'on')]
    if old:
        r.row(None, 'weewx-saratoga', 'also on, beside Aurora: ' + ', '.join(old))
        mine, his = c.get('WeewxAurora', {}).get('RealtimeClientraw', {}), c.get('WeewxSaratoga', {}).get('RealtimeClientraw', {})
        if his.get('remote_server_url') and str(his['remote_server_url']).lower() == str(mine.get('remote_server_url')).lower():
            r.trouble('weewx-saratoga', 'The original weewx-saratoga plugin sends live readings to the same website as Aurora.', 'Only one is needed. Take the address out of [WeewxSaratoga] [[RealtimeClientraw]] in weewx.conf.', 5)
    for n, what, most in (('clientraw.txt', 'live', 120), ('WEEWXtags.php', 'tags', 2 * every + 600), ('clientrawextra.txt', 'raw', 2 * every + 900), ('clientrawdaily.txt', 'raw', 2 * every + 900), ('clientrawhour.txt', 'raw', 2 * every + 900),
                          ('aurora-extra.json', 'json', 2 * every + 600), (time.strftime('NOAA/NOAA-%Y-%m.txt'), 'noaa', 90000), (time.strftime('NOAA/NOAA-%Y.txt'), 'noaa', 90000)):
        p = os.path.join(pc.made, n)
        if not os.path.exists(p):
            if what == 'noaa' and time.localtime().tm_mday == 1:       # the first one of a new month is made with the first reports
                continue
            r.row(False, n, 'is not there')
            gone.append(n)
            continue
        s, t = os.stat(p), A.read(p, 'rb').decode('utf-8', 'replace').strip()
        F = t.split()
        whole = {'live': t.startswith('12345 ') and re.search(r'!!\S+!!$', t), 'raw': t.startswith('12345 ') and re.search(r'!!\S+!!$', t), 'tags': 'end of WEEWXtags.php' in t[-400:], 'json': t.startswith('{') and t.endswith('}'), 'noaa': len(t) > 300}[what]
        fresh = now - s.st_mtime < most
        r.row(bool(whole) and fresh, n.replace('NOAA/', ''), 'made %s, %s bytes%s%s' % (ago(s.st_mtime), format(s.st_size, ','), ', %d numbers' % (len(F) - 1) if what in ('live', 'raw') else '', '' if whole else ', NOT WHOLE'))
        if not whole or not fresh:
            gone.append(n)
    if gone:
        r.trouble('Weather files', 'Not made in time, or not whole: %s.' % ', '.join(gone), 'The reason is often in the log, see LOG. Then:  sudo systemctl restart weewx', 4, True)
    P = [os.path.getmtime(p) for p in glob.glob(os.path.join(glob.escape(pc.made), '*.png'))]
    r.row(None, 'Graphs', '%d, the newest made %s' % (len(P), ago(max(P))) if P else 'none')
    n = len(glob.glob(os.path.join(glob.escape(pc.made), 'NOAA', 'NOAA-????-??.txt')))
    r.row(None, 'Monthly reports', str(n))
    f = [(t, w) for t, _, w in L if w.startswith('Failed to post data') and t > now - 86400]
    ok = sum(w.startswith('Data successfully posted') for t, _, w in L if t > now - 86400)
    r.row(None, 'Live, last 24 hours', '%s%d did not get through%s' % ('%s sent, ' % format(ok, ',') if ok else '', len(f), '. The last one %s: %s' % (when(f[-1][0]), r.hide(f[-1][1])[:140]) if f else ''))
    d = c.get('Databases', {}).get('aurora_sqlite', {}).get('database_name', 'aurora.sdb')
    p = os.path.join(pc.data, d)
    if os.path.exists(p) and pc.sqlite and pc.db:
        one = lambda f: sqlite3.connect('file:%s?mode=ro' % f, uri=True, timeout=30).execute('SELECT max(dateTime) FROM archive').fetchone()[0] or 0
        late = one(pc.db) - one(p)
        r.row(late < 3 * every + 600, 'Day/night history', '%s, %s' % (size(os.path.getsize(p)), 'up to date' if late < 3 * every + 600 else long(late) + ' behind'))
        if late >= 3 * every + 600:
            r.trouble('Day/night history', 'The day and night numbers of the plugin are %s behind.' % long(late), 'sudo systemctl restart weewx   It then catches up by itself.', 6, True)
    elif pc.sqlite:
        r.row(False, 'Day/night history', 'is not there')
        r.trouble('Day/night history', 'The plugin\'s history of day and night is not there.', 'sudo systemctl restart weewx   It is made again by itself.', 5, True)


def readings(r, pc, sensors):
    x = load(os.path.join(pc.made, 'aurora-extra.json'))
    if not pc.sqlite:
        r.row(None, 'History', 'in MySQL, so it is not looked at here')
    else:
        try:
            db = sqlite3.connect('file:%s?mode=ro' % pc.db, uri=True, timeout=30)
            one = lambda q, *a: db.execute(q, a).fetchone()
            now, every = time.time(), A.interval(pc)
            first, last = one('SELECT min(dateTime) FROM archive')[0], one('SELECT max(dateTime) FROM archive')[0]
            if not last:
                r.row(False, 'History', 'there is not a single reading yet')
                return
            r.row(None, 'History', 'since %s, %s' % (time.strftime('%b %-d, %Y', time.localtime(first)), size(os.path.getsize(pc.db))))
            good = r.row(now - last < 3 * every + 300, 'Last record', '%s. There should be one every %s' % (ago(last), each(every)))
            if not good:
                r.trouble('Readings', 'WeeWX runs, but it saved its last record %s.' % ago(last), 'Look whether the weather station has power, and whether its receiver or cable is plugged in. Then:  sudo systemctl restart weewx', 2, True)
            if last > now + 600:
                r.trouble('Readings', 'The newest record is from the future (%s). The clock was wrong at some time.' % when(last), '', 3)
            n, m = one('SELECT count(*), sum(`interval`) FROM archive WHERE dateTime > ? AND dateTime <= ?', now - 86400, now)
            r.row((m or 0) >= 1440 * 0.95, 'Last 24 hours', '%d records, %d%% of the day' % (n, min(100, round((m or 0) / 14.4))))
            have = {c[1] for c in db.execute('PRAGMA table_info(archive)')}
            dia, words = A.module('aurora_diary'), {w['name']: w for w in x.get('watch') or [] if w.get('words')}

            def older(k):
                try:
                    return one('SELECT MAX(maxtime) FROM archive_day_%s WHERE count > 0' % k)[0]
                except sqlite3.DatabaseError:
                    return None
            now_and_then = ('lightning_strike_count', 'lightning_disturber_count', 'lightning_noise_count', 'hail', 'lightning_distance', 'lightning_energy')
            W = dia.watch(lambda q, a: db.execute(q, a), 'archive', last, have, {k: v for k, v in sensors.items() if k not in now_and_then}, older)
            for w in W:
                w.update(words.get(w['name'], {}))
                n, state = w['name'], w['state']
                drops = ', dropped out %d time%s' % (w['out'], '' if w['out'] == 1 else 's') if w['out'] else ''
                if w.get('words'):
                    r.row(state == 'ok', n, r.hide(w['words']))
                    if state != 'ok':
                        r.trouble(n, r.hide(w['words'][:1].upper() + w['words'][1:]) + '.', 'Look at its cable, its power and its distance to the receiver.', 5)
                elif state == 'ok':
                    r.row(True, n, 'working, %d%% of the last 24 hours%s' % (w['got'], drops))
                elif state == 'some':
                    r.row(False, n, '%s: only %d%% of the last 24 hours%s' % ('comes and goes' if w['out'] > 1 else 'pieces are missing', w['got'], drops))
                    r.trouble(n, 'Only %d%% of its readings of the last 24 hours came in%s.' % (w['got'], drops), 'Often a weak battery, a loose cable, or too far from the receiver.', 6)
                elif state == 'gone':                            # the website leaves it out by now
                    r.row(None, n, 'no readings since %s, so your website does not show it' % when(w['last']))
                else:
                    r.row(False, n, 'SILENT, no readings since %s' % when(w['last']) if w['last'] else 'SILENT, there never was a reading')
                    r.trouble(n, 'No readings since %s.' % when(w['last']) if w['last'] else 'There never was a reading.', 'If your station doesn\'t have one, there is nothing to do. It goes off this list by itself after 7 days.' if n == 'Barometer' else
                              'Look at its battery, its cable, and its distance to the receiver.', 5)
            never = [v for k, v in dia.MAIN.items() if v not in [w['name'] for w in W] and not (k == 'rain' and k in have and dia.odd_rain(lambda q, a: db.execute(q, a), 'archive', last))]
            db.close()
            if never:
                r.row(None, 'Not there', ', '.join(never))
        except sqlite3.DatabaseError as e:
            r.row(False, 'History', 'the file can\'t be read (%s)' % r.hide(e))
            r.trouble('Weather history', 'The file with your weather history can\'t be read (%s).' % r.hide(e), 'If this stays: don\'t delete anything. Ask for help with this report, and make a copy of  %s' % r.hide(pc.db), 1)
    if x.get('reception') is not None:
        r.row(x['reception'] >= 80, 'Reception', '%s%% now' % x['reception'])
        if x['reception'] < 80:
            r.trouble('Reception', 'Only %s%% of the radio signal of your station gets through.' % x['reception'], 'Move the receiver or its antenna, away from other electronics.', 6)
    n = A.module('aurora_reception').counts(pc.notes) if str(x.get('station')).lower() == 'rtldavis' else {}
    for k, t in (('lost', 'Lost transmitter'), ('resync', 'Receiver re-sync')):
        if n:
            say = ['%s %s' % (p, n[k][q]) for p, q in (('24 hours', '24h'), ('72 hours', '72h'), ('week', 'Week'), ('month', 'Month')) if n[k][q] is not None]
            r.row(None, t, ', '.join(say) if say else 'being counted since less than a day')
            try:                                                 # an owner who counts it with a program of his own: the website shows that one
                f = os.path.join(str(pc.load()['WeewxAurora']['status_folder']), {'lost': 'stall-period-counts.txt', 'resync': 'resync-counts.txt'}[k])
                r.row(None, '', 'your own count, on the website: 24 hours %s, 72 hours %s, week %s, month %s' % tuple(A.read(f).split()[:4]))
            except (OSError, KeyError, TypeError, ValueError):
                pass
    if x.get('battery'):
        r.row(x['battery'] == 'OK', 'Sensor battery', x['battery'])
        if x['battery'] != 'OK':
            r.trouble('Sensor battery', 'The battery of an outdoor sensor is low.', 'Put a new one in soon.', 6)


TIPS = [
    ('does not accept the login', 'the web host does not accept your user name and password', SETUP + '   On the page "Website FTP login", type them again and press the test button.'),
    ('not the same web host', 'the web host is another computer than before', 'If your web host moved you to a new server, that is right. ' + SETUP + '  tests the login again.'),
    ('certificate', 'the certificate of the web host is not for this name', 'Ask your web host for the exact FTP server name to use with encryption, and type it in  ' + SETUP),
    ('was not found', 'the FTP server name was not found', 'Does the internet work on this computer? If it does, check the FTP server name with  ' + SETUP),
    ('web host says no', 'the web host refused a file', 'Look at your web host whether the disk is full, and whether the folder is still there.'),
    ('paramiko', 'a Python part for SFTP is missing', 'sudo apt install python3-paramiko   or choose FTP with encryption in  ' + SETUP),
    ('dropped', 'the connection was dropped', 'This often passes by itself. If it goes on for hours, ask your web host whether something is wrong there.')]


def upload(r, pc, a, D):
    st, now = os.path.join(pc.made, '#onepush-AuroraPush.json'), load(os.path.join(pc.made, '#onepush-AuroraPush-now.json'))
    t = os.path.getmtime(st) if os.path.exists(st) else 0
    failed = now.get('state') in ('no', 'dropped') and now.get('time', 0) > time.time() - 7200
    o = D.get('open', {}).get('upload')
    good = r.row(time.time() - t < 2400 and not failed, 'Last good upload', ago(t) if t else 'none yet')
    r.row(None, 'How', {'ftps': 'FTP with encryption', 'sftp': 'SFTP', 'ftp': 'FTP without encryption'}.get(a.get('ftp_method'), '?'))
    if now.get('time'):
        r.row(not failed, 'Last round', '%s: %d of %d files%s' % (ago(now['time']), now.get('sent', 0), now.get('all', 0), {'ok': ', all sent', 'busy': ', the rest goes next time', 'sending': ', sending now'}.get(now.get('state'), '')))
    if failed:
        r.row(False, 'Reason', r.hide(now.get('why')) or HIDDEN)
    if not good:
        words, tip = next(((w, x) for k, w, x in TIPS if k in str(now.get('why'))), ('', '')) if failed else ('', '')
        n = o and '%d time%s since %s' % (o[2], '' if o[2] == 1 else 's', when(o[0]))
        r.trouble('Upload', ('It failed %s: %s.' % (n or ago(now['time']), words or r.hide(now.get('why')) or 'no reason given')) if failed else 'Nothing arrived at your web host since %s.' % (when(t) if t else 'the setup'),
                  tip or 'sudo systemctl restart weewx   Wait 10 minutes and look again.', 3, not failed)
    n = [p for p in D.get('past', []) if p[2] == 'upload' and p[0] > time.time() - 7 * 86400]
    r.row(None, 'Failed this week', '%d time%s%s' % (len(n) + bool(o), '' if len(n) + bool(o) == 1 else 's', ', see WHAT HAS HAPPENED' if n or o else ''))
    return good


def site_files(pc):
    """[(name, size)] of the pages that were sent, so the website can be asked whether they are all there and whole"""
    had, out = load(os.path.join(pc.made, '#onepush-AuroraPush.json')).get('files') or {}, {}
    for root in (pc.own, pc.site):
        for n, p in A.tree(root).items():
            n = n.replace(os.sep, '/')
            if n not in out and not n.startswith('NOAA/') and re.match(r'[\w./-]+$', n):
                s = os.path.getsize(p)
                if s and (had.get(n) or [0, 0])[1] == s:
                    out[n] = s
    L, room = [], 15000                                          # the website takes 20,000 bytes at most
    for n, z in sorted(out.items()):
        room -= len(urllib.parse.quote(n, '')) + 3
        if room > 0:
            L.append((n, z))
    return L


def website(r, pc, a, version, up, D):
    u = a['address']
    r.row(None, 'Address', u)
    times, web = [], A.web

    def timed(url, *k, **kw):
        t = time.time()
        x = web(url, *k, **kw)
        times.append((time.time() - t, url, x[0]))
        return x
    code, b = web(u + '/aurora/VERSION?t=%d' % time.time())
    if not code:
        r.row(False, 'Website', 'does not answer (%s)' % r.hide(b.decode('utf-8', 'replace'))[:160])
        net = any(web(x, 10)[0] for x in ('https://www.weather.gov/robots.txt', 'https://api.github.com/'))
        r.row(bool(net), 'Internet here', 'works' if net else 'does NOT work on this computer')
        r.trouble('Website' if net else 'Internet', 'Your website does not answer.' if net else 'This computer has no internet, so nothing can be sent or looked up.',
                  'Try it on your phone, with Wi-Fi off. If it does not open there either, ask your web host.' if net else 'Look at the network cable or the Wi-Fi of this computer, and at your router.', 3 if net else 1)
        return {}
    A.web = timed
    try:
        bad = A.check(a, version, A.FB.now)
    finally:
        A.web = web
    pages = [t for t in times if '.php' in t[1] and 'post_clientraw' not in t[1]]
    slow = max(pages, default=(0, '', 0))
    r.row(not bad, 'Pages', 'all %d came through whole' % len(pages) if not bad else '%d thing%s not right' % (len(bad), ' is' if len(bad) == 1 else 's are'))
    for x in bad:
        r.row(False, '', r.hide(x))
        r.trouble('Website', r.hide(x[:1].upper() + x[1:]) + '.', 'If the upload works, wait 10 minutes and look again. Still there? Ask for help with this report.', 5, 'numbers of' in x)
    if pages:
        r.row(slow[0] < 8, 'Speed', 'a page takes %.1f seconds, the slowest %.1f (%s)' % (sum(t[0] for t in pages) / len(pages), slow[0], os.path.basename(slow[1].partition('?t=')[0].partition('&t=')[0])))
        if slow[0] >= 8:
            r.trouble('Speed', 'Your web host is very slow. A page took %d seconds.' % slow[0], 'If it stays like that, ask your web host.', 7)
    h = {}
    if a.get('post_code'):
        A.FB.now('Asking the website how it is doing')
        F = site_files(pc)
        t = time.time()
        code, b = web(u + '/post_clientraw.php', 30, 200000, urllib.parse.urlencode({'token': a['post_code'], 'look': '|'.join(n for n, _ in F)}).encode())
        try:
            h = json.loads(b) if code == 200 else {}
        except ValueError:
            pass
        if h.get('php'):
            v = A.version_key(h['php'])
            r.row(v >= (8, 3), 'PHP', h['php'] + ('' if v >= (8, 3) else '. Aurora needs 8.3 or newer'))
            if v < (8, 3):
                r.trouble('PHP', 'Your web host runs PHP %s. Aurora needs 8.3 or newer.' % h['php'], 'Choose a newer one in the control panel of your web host.', 3)
            off = h['time'] - (t + time.time()) / 2
            if abs(off) > 120:
                r.row(False, 'Clocks', 'this computer and the web host differ by %s' % long(abs(off)))
                r.trouble('Clocks', 'The clock of this computer and the one of your web host differ by %s, so readings look too old or too new.' % long(abs(off)), 'timedatectl   shows whether the clock of this computer is right.', 3)
            live = h.get('live')
            good = r.row(live is not None and live < 300, 'Live readings', 'the last one came in %s' % ago(time.time() - live) if live is not None else 'none came in yet')
            if not good:
                r.trouble('Live readings', 'No live readings arrive at your website%s.' % (' since %s' % when(time.time() - live) if live is not None else ''), 'sudo systemctl restart weewx   Wait 5 minutes and look again.', 5, True)
            r.row(bool(h.get('write')), 'Folder for the cache', 'can be written to' if h.get('write') else 'can NOT be written to')
            if not h.get('write'):
                r.trouble('Folder for the cache', 'The website can\'t save anything in its folder  cache.', 'In the file manager of your web host, let PHP write to the folder  cache  (755).', 4)
            if not h.get('ask'):
                r.row(False, 'Looking things up', 'the web host does not let PHP open other websites')
                r.trouble('Looking things up', 'Your web host does not let the website open other websites, so some boxes stay empty.', 'Ask your web host to switch on  allow_url_fopen  or  curl  for PHP.', 5)
            if h.get('free') is not None:
                r.row(h['free'] > 50e6, 'Room there', size(h['free']) + ' free on the disk of the web host')
            S = dict(zip([n for n, _ in F], h.get('sizes') or []))
            gone, odd = [n for n, s in F if n in S and S[n] is None], [n for n, s in F if S.get(n) not in (None, s)]
            r.row(not gone and not odd, 'Files there', 'all %d are there and whole' % len(S) if not gone and not odd else '; '.join(
                w + ': ' + ', '.join(L[:6]) + (' and %d more' % (len(L) - 6) if len(L) > 6 else '') for w, L in (('missing', gone), ('another size than here', odd)) if L))
            if (gone or odd) and up:
                r.trouble('Files there', '%d of the files on your website %s missing, or not whole.' % (len(gone + odd), 'is' if len(gone + odd) == 1 else 'are'),
                          'To send everything once more:  sudo rm "%s"   It goes along with the next upload.' % r.hide(os.path.join(pc.made, '#onepush-AuroraPush.json')), 4)
    code, b = web(u + '/aurora/aurora-data.php?p=station&t=%d' % time.time())
    try:
        old = [f for f in json.loads(b).get('files', []) if not f[1]]
    except (ValueError, AttributeError, TypeError):
        old = []
    if code == 200:
        r.row(not old, 'Parts', 'all are current' if not old else '; '.join('%s, last update %s' % (f[0], f[3] or 'never') for f in old))
        if 'forecast' in D.get('open', {}):                      # then there is no headline either, and that is told below
            old = [f for f in old if 'Headline' not in f[0]]
        if old and up and not bad:
            r.trouble('Parts', 'Not current on your website: %s.' % ', '.join(f[0] for f in old), 'If there is nothing else in this list, wait 30 minutes and look again.', 6, True)
    return h


def services(r, pc, a, D, h):
    N, now, O = pc.notes, time.time(), D.get('open', {})
    names, st_at = A.module('aurora_diary').NAMES, A.state(pc).get('at', 0)

    def one(key, last, most, next_=None, none='no answer yet'):
        """last: when it answered last. most: seconds after which that is too long ago"""
        o = O.get(key)
        good = bool(last) and now - last < most and not (o and now - o[0] > 6 * 3600)
        r.row(good, names[key], ('last answer %s' % ago(last) if last else none) + ('. Not working since %s: %s' % (when(o[0]), r.hide(o[3])) if o else '') + (', next try %s' % (when(next_) if next_ > now else 'soon') if o and next_ else ''))
        if not good and now - (o[0] if o else st_at) > 3 * 3600:         # a short time is nothing to worry about
            r.trouble(names[key], 'No answer%s.' % (' since %s' % when(o[0] if o else last) if o or last else ' yet'), 'That is most likely not your computer. Aurora tries again by itself.', 8, True)
    if os.path.exists(os.path.join(pc.own, 'aurora', 'headline.json')):
        r.row(None, 'Forecast', 'you make your own headline')
    else:
        n = load(os.path.join(N, 'headline-notes.json'))
        one('forecast', n.get('forecast_ts'), 3 * 3600)
        try:
            one('alerts', datetime.datetime.fromisoformat(n['alerts_at']).timestamp(), 3 * 3600)
        except (KeyError, TypeError, ValueError):
            one('alerts', None, 1)
    n = load(os.path.join(N, 'air.json'))
    if n:
        p = os.path.join(N, 'air.json')
        if 'air' in O:
            one('air', (n.get('air') or {}).get('time'), 6 * 3600, n.get('next'))
        else:
            r.row(True, names['air'], '%s, looked up %s' % (n['air']['area'], ago(os.path.getmtime(p))) if n.get('air') else 'works, but no place within 50 miles measures it')
    n = load(os.path.join(N, 'radio.json'))
    if n and ('radio' in O or not n.get('looked')):
        r.row(False, names['radio'], 'no answer%s%s' % (': ' + r.hide(O['radio'][3]) if 'radio' in O else '', ', next try ' + when(n['next']) if n.get('next', 0) > now else ''))
    elif n:
        r.row(True, names['radio'], 'looked up %s. %s' % (n['looked'], '%s, about %d miles' % (n['station']['name'], n['station']['miles']) if n.get('station') else 'None within 75 miles'))
    n = load(os.path.join(N, 'normals.json'))
    if n.get('normals'):
        r.row(True, names['normals'], '%s, about %d miles' % (n['normals']['name'], n['normals']['miles']))
    elif n:
        r.row(None if 'next' not in n else False, names['normals'], 'there is no station near you' if 'next' not in n else 'no answer yet, next try %s' % when(n['next']))
    if a.get('snow_mode') == 'auto':
        w = load(os.path.join(pc.made, 'aurora/snow.json'))
        if w.get('silent'):
            d = datetime.date.fromisoformat(w['silent'][0])
            back = ' The backup, %s, stands in.' % w['backup']['name'] if w.get('backup') else ''
            r.row(False, 'Snowfall', 'no snow numbers from %s since %s %d.%s' % (w['name'], d.strftime('%B'), d.day, back))
            r.trouble('Snowfall', 'No snow numbers from %s since %s %d.%s' % (w['name'], d.strftime('%B'), d.day, back), 'To pick another station:  ' + SETUP, 6)
        elif 'snow' in O:
            one('snow', None, 1, load(os.path.join(N, 'snow-plan.json')).get('official'), 'no answer')
        else:
            r.row(bool(w) or None, 'Snowfall', w['name'] if w.get('name') else 'the numbers are not there yet')
    elif a.get('snow_mode') == 'hand':
        r.row(None, 'Snowfall', 'you measure it yourself')
    w = load(os.path.join(pc.made, 'aurora/snow-depth.json'))         # who measures the snow on the ground, for the graph of the past winters
    if w.get('who') and w.get('last'):
        d, t = datetime.date.fromisoformat(w['last']), datetime.date.today()
        winter = (11, 12, 1, 2, 3)
        quiet = t.month in winter and (t - d).days > 7 and (t - datetime.timedelta(7)).month in winter
        r.row(not quiet, 'Snow on the ground', '%s, last number %s %d' % (w['who'][0], d.strftime('%B'), d.day))
        if quiet:
            r.trouble('Snow on the ground', 'No number from %s since %s %d.' % (w['who'][0], d.strftime('%B'), d.day), 'To pick somebody else:  ' + SETUP, 6)
    C = h.get('cache') or {}
    for f, n, most in (('usa-extremes.json', 'USA extremes', 3 * 3600), ('uv-forecast.txt', 'UV forecast', 3 * 86400)):
        if f in C:
            r.row(C[f] < most, n, 'saved by the website %s' % ago(now - C[f]))
    if a.get('has_buoys') and not A.KNOWN['own_buoys']:
        r.row(None, 'Buoys', 'on. The website looks them up when somebody opens the page')


def aurora_part(r, pc, st, a, new):
    r.row(None, 'Version', '%s, since %s' % (st['version'], '%s, %s' % (time.strftime('%b %-d, %Y', time.localtime(st['at'])), clock(st['at']))))
    A.FB.now('Asking GitHub for the newest release')
    code, b = A.web('https://api.github.com/repos/%s/releases/latest' % A.PROJECT, 10)
    try:
        new = str(json.loads(b)['tag_name']).lstrip('vV') if code == 200 else new
    except (ValueError, KeyError, TypeError):
        pass
    if new and A.version_key(new) < A.version_key(st['version']):  # an older look, from before the last update
        r.row(None, 'Newest release', 'GitHub does not answer now')
    elif new:
        old = A.version_key(new) > A.version_key(st['version'])
        r.row(None if old else True, 'Newest release', new + (' - to get it:  sudo aurora update' if old else ', and you have it'))
    B = st.get('before')
    v = load(os.path.join(B, 'what.json')).get('version', False) if B else False
    r.row(None, 'Going back gives', {None: 'WeeWX without Aurora', False: 'nothing older is kept'}.get(v, 'version %s' % v))
    mine = [os.path.basename(p) + ('' if os.path.exists(p) else ' (gone)') for p, s in st.get('sums', {}).items() if not os.path.exists(p) or hashlib.sha256(A.read(p, 'rb')).hexdigest() != s]
    r.row(not mine, 'Files of Aurora', 'all as they were put in' if not mine else 'changed by hand: ' + ', '.join(sorted(mine)[:10]) + (' and %d more' % (len(mine) - 10) if len(mine) > 10 else ''))
    if mine:
        r.trouble('Files of Aurora', '%d of the files of Aurora %s changed by hand, or gone.' % (len(mine), 'was' if len(mine) == 1 else 'were'), 'If that was not you:  sudo aurora update  or  ' + SETUP + '  with --anyway behind it puts them back.', 7)
    F = sorted(n for n in A.tree(pc.own) if not n.startswith('NOAA/')) if os.path.isdir(pc.own) else []
    r.row(None, 'Your own files', ', '.join(F[:15]) + (' and %d more' % (len(F) - 15) if len(F) > 15 else '') if F else 'none')
    on = [w for w, x in (('webcam', a.get('has_webcam')), ('snow ' + {'auto': 'automatic', 'hand': 'by hand'}.get(a.get('snow_mode'), ''), a.get('snow_mode') in ('auto', 'hand')), ('buoys', a.get('has_buoys')),
                         ('%d extra sensors' % len(a.get('sensors') or {}), a.get('sensors')), ('older reports', a.get('old_reports')), ('on the station list', a.get('show_off'))) if x]
    r.row(None, 'Switched on', ', '.join(on) or 'nothing extra')


MEANS = [                                       # lines that look worse than they are
    ('failed to tune', 'The radio receiver was slow to change its frequency. A few an hour are normal.'),
    ('outside limits', 'An impossible reading. WeeWX threw it away, as it should.'),
    ('connection was dropped', 'Your web host hung up. Aurora sends the rest by itself.'),
    ('Failed to publish record', 'Another weather service did not answer. That is not Aurora.')]


def log_part(r, L):
    E = errors(L)
    if not L:
        r.row(None, 'Log', 'no log of WeeWX was found')
        return
    told = set()
    n, hours = sum('failed to tune' in w for _, _, w in L), max(1, (L[-1][0] - L[0][0]) / 3600)
    if n > 30 * hours and n > 100:
        r.trouble('Radio receiver', 'It failed to change its frequency %d times an hour. A few are normal, this many lose readings.' % (n / hours), 'Plug it into another USB port, straight into the computer and not into a hub.', 6)
    r.row(None, 'Looked at', '%s lines, since %s' % (format(len(L), ','), when(L[0][0])))
    if not E:
        r.row(True, 'Errors', 'none')
    for i, (t, n, w) in enumerate(E[:40]):
        w = r.hide(w)
        r.put('      %-20s %s%s' % (when(t), '%d times, last: ' % n if n > 1 else '', w[:220] if w else HIDDEN), i >= 8)
        x = next((x for k, x in MEANS if k in w), '')
        if x and x not in told:
            told.add(x)
            r.put('%27s%s' % ('', x), i >= 8)
    if len(E) > 8:
        r.put('      ...and %d other kinds. They are in the report file.' % (len(E) - 8))


def keeps_on(L):
    """a warning that has been coming for hours and still does. Something that did not answer for a moment is not one, and what the other parts look at is not here either"""
    now, G = time.time(), {}
    for t, _, w in folded(L):
        if now - t < 2 * 86400 and not re.search(r'timed out|HTTP Error|Failed to p|failed to tune|outside limits|connection was dropped|Temporary failure|onepush|OnePush|aurora_|Aurora', w):
            G.setdefault(re.sub(r'\d+', '#', w)[:120], []).append((t, w))
    return [g[-1][1] for g in G.values() if len(g) >= 3 and now - g[-1][0] < 86400 and g[-1][0] - g[0][0] > 7200]


# ------------------------------------------------------------------ what has happened
def title(key):
    return key[7:] if key.startswith('sensor:') else A.module('aurora_diary').NAMES.get(key, key)


def story(x, hide):
    """(first line, second line or '')"""
    a, b, k, why, n = x
    why = hide(why)[:170] if why else ''
    if k in ('note', 'start', 'lost'):
        return why, ''
    if k in ('gap', 'off'):
        return 'No readings for %s%s' % (long(b - a), '. ' + why if why else ''), ''
    t = title(k) + (' went silent' if k.startswith('sensor:') else ' failed' if k == 'upload' else ' did not work') + (': ' + why if why and not k.startswith('sensor:') else '')
    if b is None:
        return t, 'When it worked again is not known'
    if b == 0:
        return t, 'STILL NOT WORKING, %s now%s' % (long(time.time() - a), ' (%d tries)' % n if n > 1 else '')
    return t, 'Working again %s, after %s%s' % (clock(b) if time.localtime(a)[:3] == time.localtime(b)[:3] else when(b), long(b - a), ' (%d tries)' % n if n > 1 and not k.startswith('sensor:') else '')


def squeeze(P):
    """the same trouble that came back within a few hours is told once, or a bad evening would fill the screen"""
    out = []
    for x in P:
        y = next((y for y in reversed(out) if y[0][2] == x[2]), None)
        if y and x[2] not in ('note', 'gap', 'off') and y[-1][3] == x[3] and x[0] - (y[-1][1] or y[-1][0]) < 6 * 3600:
            y.append(x)
        else:
            out.append([x])
    return out


def history(r, D, days, only_file=False):
    now = time.time()
    P = [x for x in D.get('past', []) if (x[1] or x[0]) > now - days * 86400] + [[o[0], 0, k, o[3], o[2]] for k, o in D.get('open', {}).items()]
    try:
        P += [[t, t, 'lost', 'The receiver lost the weather station', 1] for t in (A.module('aurora_reception').load(r.notes) or {}).get('lost', []) if t > now - days * 86400]
    except Exception:
        pass
    P.sort(key=lambda x: x[0])
    if not P:
        r.put('      Nothing went wrong.', only_file)
    before, G = '', squeeze(P)
    G, more = (G, 0) if only_file else (G[-40:], max(0, len(G) - 40))
    if more:
        r.put('      %d older ones are in the report file' % more)
    for g in reversed(G):                                        # the newest on top
        one, two = story(g[0], r.hide)
        d = day(g[0][0])
        r.put('%-8s%-10s%s' % (d if d != before else '', clock(g[0][0]), one), only_file)
        before = d
        if len(g) > 1:
            ends = [x[1] - x[0] for x in g if x[1]]
            two = '%d times until %s, %s in all' % (len(g), when(g[-1][1] or g[-1][0]), long(sum(ends))) if g[0][2] not in ('start', 'lost') else '%d times until %s' % (len(g), when(g[-1][0]))
            if g[-1][1] == 0:
                two += '. STILL NOT WORKING'
        if two:
            r.put('%18s%s' % ('', two), only_file)
    return P


def how_often(r, P, only_file=False):
    K, now = {}, time.time()
    for a, b, k, _, _ in P:
        if k == 'note':
            continue
        K.setdefault('restart' if k == 'start' else k, []).append((a, (b or now if b == 0 else b) - a if b is not None else 0))
        if k == 'off':
            K.setdefault('restart', []).append((a, 0))
    if not K:
        return
    r.put('', only_file)
    r.put('HOW OFTEN', only_file)
    for k, L in sorted(K.items(), key=lambda x: -len(x[1])):
        n = 'WeeWX restarted' if k == 'restart' else 'Receiver lost the station' if k == 'lost' else 'Readings missing' if k in ('gap', 'off') else title(k)
        if k == 'off':
            n += ' (restart)'
        t = '%d time%s' % (len(L), '' if len(L) == 1 else 's')
        if sum(x[1] for x in L) >= 60:
            t += ', %s in all' % long(sum(x[1] for x in L)) + (', the longest %s' % long(max(x[1] for x in L)) if len(L) > 1 else '')
        if len(L) >= 4:                                          # mostly at the same time of the day? Three hours that hold more than two thirds of them
            H = [time.localtime(x[0]).tm_hour for x in L]
            n3, h, wide = next(((n, h, w) for w in (1, 2, 3) for n, h in [max((sum((x - h) % 24 < w for x in H), -h) for h in range(24))] if n >= len(L) * 0.67), (0, 0, 3))
            h = -h
            days = len({time.localtime(x[0])[:3] for x in L if (time.localtime(x[0]).tm_hour - h) % 24 < wide})
            if n3 >= len(L) * 0.67 and days >= 3:
                hour = lambda x: '%d %s' % ((x % 24) % 12 or 12, 'am' if x % 24 < 12 else 'pm')
                t += ', mostly between %s and %s' % (hour(h), hour(h + wide))
        r.put('      %-30s %s' % (n, t), only_file)


# ------------------------------------------------------------------ all of it
def save(r):
    """in Downloads when there is one, else in the home folder. It belongs to the owner, and not to root"""
    d = os.path.join(A.HOME, 'Downloads')
    p = os.path.join(d if os.path.isdir(d) else A.HOME, 'aurora-report.txt')
    try:
        s = os.stat(os.path.dirname(p))
        if os.path.lexists(p):
            os.remove(p)
        fd = os.open(p, os.O_WRONLY | os.O_CREAT | os.O_EXCL | getattr(os, 'O_NOFOLLOW', 0), 0o644)
        with os.fdopen(fd, 'w', encoding='utf-8') as f:
            f.write('\n'.join(r.text) + '\n')
            if os.getuid() == 0:
                os.fchown(f.fileno(), s.st_uid, s.st_gid)
        return p
    except OSError as e:
        A.FB.line('The report file could not be saved (%s).' % e)


def show(program):
    """returns 0 when all is well"""
    global A
    A = program
    wrong = conf_wrong = ''
    pc = None
    try:
        A.weewx_python()
        import logging
        logging.disable(logging.CRITICAL)
    except A.Problem as e:
        wrong = str(e)
    except Exception as e:
        wrong = 'the program can\'t be loaded (%s: %s)' % (type(e).__name__, e)
    base = os.environ.get('AURORA_BASE') or '/var/lib/aurora-weewx'
    conf = next((t for t in (os.environ.get('AURORA_CONF'), '/etc/weewx/weewx.conf', os.path.join(A.HOME, 'weewx-data/weewx.conf')) if t and os.path.isfile(t)), '')
    st, a = load(os.path.join(base, 'state.json')), load(os.path.join(base, 'answers.json'))
    if not st.get('version'):
        print('Aurora is not set up on this computer. Start with:  ' + SETUP)
        return 1
    st.update(base=base, notes=os.path.join(base, 'notes'))
    if not wrong:
        try:
            pc = A.Computer()
        except A.Problem as e:
            conf_wrong = str(e)
        except Exception as e:                                   # a typing mistake in weewx.conf. Only the number of the line: the line itself may hold a password
            m = re.search(r'line "?(\d+)', str(e))
            conf_wrong = 'weewx.conf can\'t be read%s (%s)' % (', because of line %s' % m.group(1) if m else '', type(e).__name__)
    p = os.path.join(base, 'own', 'aurora-own-settings.php')
    try:
        A.KNOWN['own_buoys'] = bool(re.search(r"^\s*'buoys'\s*=>\s*\[\s*'", A.read(p), re.M))
    except (OSError, ValueError):
        pass
    r = Report(Private(base, conf))
    r.notes = st['notes']
    try:
        with A.FB.look('status', 'Looking', 180):
            return everything(r, pc, st, a, base, conf, wrong, conf_wrong)
    finally:
        A.FB.stop()


def everything(r, pc, st, a, base, conf, wrong, conf_wrong):
    now = time.time()
    try:
        D = A.module('aurora_diary').load(st['notes'])
    except Exception:
        D = {}
    r.put('Aurora %s status, %s %s' % (st['version'], time.strftime('%A, %B %-d, %Y,', time.localtime(now)), clock(now)))
    r.put('It only looks and changes nothing. This takes about a minute.')
    part(r, 'COMPUTER', 'Looking at this computer', computer, base, pc.data if pc else None, a.get('timezone'))
    A.FB.now('Reading the log of WeeWX')
    try:
        L = log_lines(7)
    except Exception:
        L = []
    if conf_wrong:
        r.trouble('weewx.conf', conf_wrong + '. WeeWX can\'t start like this.', 'Look at that line in the file:  %s   Aurora keeps older copies in  %s/before .  Then:  sudo systemctl restart weewx' % (r.hide(conf) or 'weewx.conf', base), 1)
    if wrong:
        r.trouble('WeeWX', wrong, 'Install WeeWX again, or ask for help with this report. Your weather history is a file of its own and stays.', 1)
    on = part(r, 'WEEWX', 'Looking at WeeWX', weewx_part, pc, st, wrong or conf_wrong, L, D)
    if not pc:                                                   # enough to look at the rest
        class Bare(object):
            pass
        pc = Bare()
        pc.base, pc.notes, pc.sqlite, pc.db = base, st['notes'], True, ''
        pc.made, pc.site, pc.own = (os.path.join(base, x) for x in ('made', 'site', 'own'))
        pc.load = lambda: {}
    else:
        part(r, 'READINGS', 'Looking at your readings', readings, pc, a.get('sensors') or {})
        part(r, 'WEEWX AT WORK', 'Counting what WeeWX did', numbers, pc, L)
        part(r, 'WEATHER FILES', 'Looking at the clientraw files and the reports', files_part, pc, L)
    up = part(r, 'UPLOAD', 'Looking at the upload', upload, pc, a, D)
    h = part(r, 'WEBSITE', 'Opening your website', website, pc, a, st['version'], up, D) or {}
    part(r, 'OUTSIDE SERVICES', 'Looking at the outside services', services, pc, a, D, h)
    new = load(os.path.join(st['notes'], 'newest-release.json')).get('version')
    part(r, 'AURORA', 'Looking at the files of Aurora', aurora_part, pc, st, a, new)
    part(r, 'LOG, LAST 7 DAYS', 'Reading the log of WeeWX', log_part, L)
    if D:
        n = max(1, min(30, int((now - D.get('began', now)) / 86400) + 1))
        P = part(r, 'WHAT HAS HAPPENED, LAST %s' % ('%d DAYS' % n if n > 1 else 'DAY'), '', history, D, 30)
        if P:
            how_often(r, P)
    else:
        r.head('WHAT HAS HAPPENED')
        r.put('      Aurora has just begun to write this down.')
    T = sorted((t for t in r.troubles if on or not t[4]), key=lambda t: t[0])
    r.put()
    if T:
        r.put('%d THING%s TO LOOK AT' % (len(T), '' if len(T) == 1 else 'S'))
        for _, n, w, tip, _ in T:
            r.put('LOOK  %-22s %s' % (n, w))
            if tip:
                r.put('%29s%s%s' % ('', 'Try:  ' if tip.startswith('sudo ') else '', tip))
        if len(T) > 1:
            r.put('      Begin with the first one. It can be the cause of the others.')
    more = keeps_on(L)
    if not T:
        r.put('GOOD: all is well.' if not more else 'GOOD, but WeeWX keeps warning about this:')
    elif more:
        r.put('WeeWX also keeps warning about this:')
    for w in more[:3]:
        r.put('      ' + (r.hide(w)[:240] or HIDDEN))
    if more:
        r.put('      It is not from Aurora. If everything on your website looks right, it may be harmless.')
    if D:
        r.put('', True)
        r.put('EVERYTHING THAT HAS HAPPENED, LAST 90 DAYS', True)
        how_often(r, history(r, D, 90, True) or [], True)
    r.put('', True)
    r.put('THE LAST 60 LINES OF THE LOG', True)
    for t, l, w in L[-60:]:
        r.put('%s  %s %s' % (time.strftime('%b %d %H:%M:%S', time.localtime(t)), l, r.hide(w)[:300] or HIDDEN), True)
    p = save(r)
    if p:
        A.FB.line('\nThe full report is in  %s\nYou can attach that file when you ask for help. Passwords, your login and your exact location are not in it.' % p)
    return 1 if T else 0
