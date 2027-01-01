# aurora_push.py - WeeWX add-on: sends the website files in ONE push after each report run.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  same as 0.8.9, the number goes along with the release
#   0.8.9  01-Jan-2027  same as 0.8.8, the number goes along with the release
#   0.8.8  31-Dec-2026  same as 0.8.7, the number goes along with the release
#   0.8.7  31-Dec-2026  same as 0.8.5, the number goes along with the release
#   0.8.5  31-Dec-2026  same as 0.8.4, the number goes along with the release
#   0.8.4  31-Dec-2026  uploads that fail go in the diary; the website is looked at once an hour
#   0.8.3  31-Dec-2026  same as 0.8.2, the number goes along with the release
#   0.8.2  30-Dec-2026  same as 0.8.1, the number goes along with the release
#   0.8.1  30-Dec-2026  waits longer for the page that checks the warmest and coldest place, once an hour
#   0.8.0  30-Dec-2026  same as 0.7.9, the number goes along with the release
#   0.7.9  30-Dec-2026  same as 0.7.8, the number goes along with the release
#   0.7.8  30-Dec-2026  same as 0.7.7, the number goes along with the release
#   0.7.7  30-Dec-2026  same as 0.7.6, the number goes along with the release
#   0.7.6  30-Dec-2026  same as 0.7.5, the number goes along with the release
#   0.7.5  30-Dec-2026  same as 0.7.4, the number goes along with the release
#   0.7.4  30-Dec-2026  same as 0.7.3, the number goes along with the release
#   0.7.3  29-Dec-2026  same as 0.7.2, the number goes along with the release
#   0.7.2  29-Dec-2026  notes how many files are on their way, so that the setup can show it
#   0.7.1  29-Dec-2026  works as before; it has a version up here now, numbered like the rest of Aurora
#   0.2.2  27-Dec-2026  first version in Aurora
"""
One connection per round, only what changed, every file under a temporary name first and then renamed,
one second try after a dropped connection, and then nothing until the next round. Whatever missed a round goes with the next one.

It runs as the last report in weewx.conf:

[StdReport]
    [[AuroraPush]]
        skin = AuroraPush
        enable = true
        method = ftps          # ftps (FTP with encryption), ftp (no encryption) or sftp (needs the Python part paramiko)
        host = ftp.example.com
        user = me
        password = "secret"
        path = /               # folder on the web host
        # optional:
        # HTML_ROOT = /var/www/html/weewx    the folder to send; default is the one WeeWX uses for all reports
        # port = 21
        # first = WEEWXtags.php, index.html  these go first
        # exclude = clientraw.txt, *.log     these never go
        # also = /some/folder -> photos       another folder to send, and where it goes under path ('/' = path itself);
        #                                    more than one: with commas between them
        # second_try = 90                    seconds to wait before the one second try; 0 = no second try
        # verify = true                      check the web host's certificate (ftps)
        # visit = https://my.site/a.php      pages to open after each push, for helper scripts on the website
        # visit_hourly = https://my.site/b.php   the same, once an hour
        # delay = 0                          seconds to wait after the reports, so two stations do not connect at the same moment

Try it by hand with:  weectl report run AuroraPush
or, one try only:      python3 aurora_push.py /path/to/weewx.conf
"""
import fnmatch
import ftplib
import json
import logging
import os
import re
import socket
import ssl
import threading
import time
import urllib.request

import weewx.reportengine
from weeutil.weeutil import option_as_list, to_bool

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

VERSION = '0.9.0'
log = logging.getLogger(__name__)
NEVER = ('#*', '.*', '*~', '*.bak', '*.bak-*', '*.tmp', '*.new', '*.swp')      # never worth sending
TIMEOUT = 20
_busy = threading.Lock()                                    # one push at a time in this program
_rest = {}                                                  # after a refused password: no new login before this time


class Refused(Exception):
    """The web host does not accept the login. Trying again would only make it worse."""


# ------------------------------------------------------------------ the three ways to send
class _TLS(ftplib.FTP_TLS):
    """FTP with encryption that carries the session over to the data connection, which many web hosts ask for"""

    def ntransfercmd(self, cmd, rest=None):
        conn, size = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, size

    def storbinary(self, cmd, fp, blocksize=65536, callback=None, rest=None):
        self.voidcmd('TYPE I')
        with self.transfercmd(cmd, rest) as conn:
            while True:
                buf = fp.read(blocksize)
                if not buf:
                    break
                conn.sendall(buf)
            if isinstance(conn, ssl.SSLSocket):
                try:
                    conn.unwrap()
                except (OSError, ValueError):               # some hosts just hang up here; their answer below decides
                    pass
        return self.voidresp()


class Ftp(object):
    def __init__(self, o):
        self.o, self.c, self.direct = o, None, True

    def open(self):
        o = self.o
        if o['method'] == 'ftps':
            ctx = ssl.create_default_context()
            if not o['verify']:
                ctx.check_hostname, ctx.verify_mode = False, ssl.CERT_NONE
            self.c = _TLS(context=ctx, timeout=TIMEOUT)
        else:
            self.c = ftplib.FTP(timeout=TIMEOUT)
        self.c.connect(o['host'], o['port'] or 21)
        try:
            self.c.login(o['user'], o['password'])
        except ftplib.error_perm as e:
            if str(e)[:3] in ('530', '532'):
                raise Refused('the web host does not accept the login (%s)' % e)
            raise
        if o['method'] == 'ftps':
            self.c.prot_p()

    def mkdir(self, path):
        try:
            self.c.mkd(path)
        except ftplib.error_perm:
            pass                                            # it is there already; if not, the upload will say so

    def put(self, f, path, whole):
        tmp = path + '.new'
        self.c.storbinary('STOR ' + tmp, f)
        try:
            there = self.c.size(tmp)
        except ftplib.error_perm:
            there = None                                    # this host does not tell sizes
        if there is not None and there != f.tell():
            raise IOError('only %s of %s bytes arrived' % (there, f.tell()))
        if not whole():                                     # it changed while it was being sent: the visitors keep the old one
            self.c.delete(tmp)
            return False
        if self.direct:
            try:
                self.c.rename(tmp, path)
                return True
            except ftplib.error_perm:
                self.direct = False                         # this host does not rename over an existing file
        try:
            self.c.delete(path)
        except ftplib.error_perm:
            pass
        self.c.rename(tmp, path)
        return True

    def close(self, gently=True):
        if self.c is not None:
            try:
                self.c.quit() if gently else self.c.close()
            except Exception:
                self.c.close()


class Sftp(object):
    def __init__(self, o):
        self.o, self.c, self.f = o, None, None

    def open(self):
        import paramiko
        o = self.o
        self.c = paramiko.SSHClient()
        if os.path.exists(o['hostkeys']):
            self.c.load_host_keys(o['hostkeys'])
        else:
            open(o['hostkeys'], 'a').close()
            self.c.load_host_keys(o['hostkeys'])
        self.c.set_missing_host_key_policy(paramiko.AutoAddPolicy())        # remembered the first time, checked ever after
        try:
            self.c.connect(o['host'], o['port'] or 22, o['user'], o['password'], timeout=TIMEOUT, banner_timeout=TIMEOUT,
                           auth_timeout=TIMEOUT, allow_agent=False, look_for_keys=False)
        except paramiko.AuthenticationException as e:
            raise Refused('the web host does not accept the login (%s)' % e)
        except paramiko.BadHostKeyException:
            raise Refused('this is not the same web host as before. If your host moved to a new server, delete %s' % o['hostkeys'])
        self.f = self.c.open_sftp()
        self.f.get_channel().settimeout(TIMEOUT)

    def mkdir(self, path):
        try:
            self.f.mkdir(path)
        except IOError:
            pass

    def put(self, f, path, whole):
        tmp = path + '.new'
        self.f.putfo(f, tmp)
        if not whole():
            self.f.remove(tmp)
            return False
        try:
            self.f.posix_rename(tmp, path)
        except IOError:
            try:
                self.f.remove(path)
            except IOError:
                pass
            self.f.rename(tmp, path)
        return True

    def close(self, gently=True):
        if self.c is not None:
            self.c.close()


# ------------------------------------------------------------------ one round
class OnePush(object):
    def __init__(self, options):
        self.o = options
        self.state = os.path.join(options['root'], '#onepush-%s.json' % re.sub(r'\W', '_', options['name']))
        self.where = '%(method)s %(user)s@%(host)s:%(port)s%(path)s' % options
        self.noted = 0
        self.notes = None                                   # where the diary is

    def had(self):
        """what the web host already has: {name: [time, size]}. Another host or folder starts from nothing"""
        try:
            with open(self.state) as f:
                d = json.load(f)
            return d['files'] if d.get('where') == self.where else {}
        except (OSError, ValueError, KeyError, AttributeError):
            return {}

    def save(self, had):
        with open(self.state + '.t', 'w') as f:
            json.dump({'where': self.where, 'files': had}, f)
        os.replace(self.state + '.t', self.state)

    def note(self, state, sent, all_, why=''):
        """how far it is, for the setup to show: sending, ok, busy, dropped or no. Only a help for people, so trouble with it never stops an upload"""
        if state == 'sending' and sent and time.time() - self.noted < 1:
            return
        self.noted = time.time()
        try:
            p = self.state[:-5] + '-now.json'
            with open(p + '.t', 'w') as f:
                json.dump({'state': state, 'sent': sent, 'all': all_, 'why': why, 'time': self.noted}, f)
            os.replace(p + '.t', p)
        except OSError:
            pass

    def due(self, had):
        """the files that are new or changed since they last arrived: [(name on the website, file here)]"""
        L = {}
        for root, place in [(self.o['root'], '')] + self.o['also']:
            for folder, dirs, names in os.walk(root):
                dirs[:] = sorted(d for d in dirs if not d.startswith('.'))
                for n in names:
                    full = os.path.join(folder, n)
                    rel = place + os.path.relpath(full, root).replace(os.sep, '/')
                    if (n != '.htaccess' and any(fnmatch.fnmatch(n, p) for p in NEVER)) or any(fnmatch.fnmatch(n, p) or fnmatch.fnmatch(rel, p) for p in self.o['exclude']):
                        continue
                    try:
                        s = os.stat(full)
                    except OSError:
                        continue
                    if s.st_size and rel not in L and had.get(rel) != [s.st_mtime_ns, s.st_size]:
                        L[rel] = full
        first = self.o['first']
        return sorted(L.items(), key=lambda x: (first.index(x[0]) if x[0] in first else len(first), x[0]))

    def send(self, con, rel, full):
        """send one file. Returns its time and size, or None if somebody was writing it meanwhile"""
        look = lambda: (lambda s: [s.st_mtime_ns, s.st_size])(os.stat(full))
        try:
            stamp, f = look(), open(full, 'rb')
        except OSError:
            return None
        with f:
            return stamp if con.put(f, self.o['path'] + rel, lambda: os.path.exists(full) and look() == stamp and f.tell() == stamp[1]) else None

    def push(self):
        """one connection. Returns (files sent, files left, reason, how it ended: ok, busy, dropped or no)"""
        had = self.had()
        todo = self.due(had)
        if not todo:
            return 0, 0, '', 'ok'
        sent, busy, why, end, done, made, lost = 0, 0, '', 'no', False, set(), False
        con = (Sftp if self.o['method'] == 'sftp' else Ftp)(self.o)
        try:
            con.open()
            self.note('sending', 0, len(todo))
            for rel, full in todo:
                parts = rel.split('/')[:-1]
                for i in range(len(parts)):
                    d = '/'.join(parts[:i + 1])
                    if d not in made:
                        made.add(d)
                        if not any(h.startswith(d + '/') for h in had):
                            con.mkdir(self.o['path'] + d)
                stamp = self.send(con, rel, full)
                if stamp is None:
                    busy += 1                               # next round
                    continue
                had[rel] = stamp
                sent += 1
                self.note('sending', sent, len(todo))
            done, end = True, 'ok'
            if busy:
                why, end = '%d still being written' % busy, 'busy'
        except Refused as e:
            why = '%s. No new login for an hour' % e
            _rest[self.where] = time.time() + 3600
        except ftplib.error_perm as e:
            why = 'the web host says no: %s' % e
            lost = True
        except FileNotFoundError as e:                      # sftp: the folder is not there
            why, lost = 'the web host says no: %s' % e, True
        except ssl.SSLCertVerificationError as e:
            why = "the web host's certificate is not right for %s (%s)" % (self.o['host'], e.verify_message)
        except socket.gaierror as e:
            why, end = 'the address %s was not found (%s)' % (self.o['host'], e.strerror), 'dropped'
        except ImportError:
            why = 'method sftp needs the Python part paramiko, and it is not on this computer'
        except Exception as e:                              # dropped, timed out, "too many connections", ...
            why, end = 'the connection was dropped (%s)' % (str(e) or type(e).__name__), 'dropped'
        finally:
            con.close(done)
            if sent or lost:                                # lost: somebody emptied the website? The next round makes the folders again and sends all
                self.save({} if lost else had)
            self.note(end, sent, len(todo), why)
        return sent, len(todo) - sent, why, end

    def round(self, say):
        if _rest.get(self.where, 0) > time.time():
            return False
        for second in (False, True):
            t = time.time()
            sent, left, why, end = self.push()
            (aurora_diary.good(self.notes, 'upload') if end in ('ok', 'busy') else aurora_diary.bad(self.notes, 'upload', '%s, after %d of %d files' % (why, sent, sent + left) if sent else why))
            what = 'sent %d file%s in %.1f s%s' % (sent, '' if sent == 1 else 's', time.time() - t, ' (second try)' if second else '')
            if end == 'ok':
                if sent or self.o['log_success']:
                    say(logging.INFO, what)
                return True
            more = end == 'dropped' and not second and self.o['second_try'] > 0
            say({'busy': logging.INFO, 'dropped': logging.WARNING}.get(end, logging.ERROR), '%s, %d left: %s. %s' % (
                what, left, why, 'One second try in %d seconds' % self.o['second_try'] if more else 'The rest goes with the next round'))
            if not more:
                return end == 'busy'
            time.sleep(self.o['second_try'])


_seen = {}                                                  # when each hourly page was opened last


def visit(o, say):
    """open the pages that keep the website's own saved copies fresh; what they answer does not matter here"""
    for url in o['visit'] + [u for u in o['visit_hourly'] if time.time() - _seen.get(u, 0) > 3300]:
        if url in o['visit_hourly']:
            _seen[url] = time.time()
        try:
            urllib.request.urlopen(urllib.request.Request(url, headers={'User-Agent': 'weewx-aurora-website'}), timeout=150 if url in o['visit_hourly'] else 45).read(20000)
        except Exception as e:
            say(logging.WARNING, 'could not open %s (%s)' % (url, e))


class OnePushGenerator(weewx.reportengine.ReportGenerator):
    """WeeWX starts this after the other reports"""

    def options(self):
        s = self.skin_dict
        method = str(s.get('method', 'ftps')).lower()
        if method not in ('ftps', 'ftp', 'sftp'):
            raise ValueError('method must be ftps, ftp or sftp, not %s' % method)
        for k in ('host', 'user', 'password'):
            if not s.get(k):
                raise ValueError('%s is missing in weewx.conf' % k)
        base = s.get('HTML_ROOT') or self.config_dict['StdReport'].get('HTML_ROOT', 'public_html')
        root = os.path.normpath(os.path.join(self.config_dict['WEEWX_ROOT'], base))
        also = []
        for a in option_as_list(s.get('also') or []) or []:
            here, arrow, there = (x.strip() for x in a.partition('->'))
            if not arrow or not os.path.isabs(here):
                raise ValueError('also must look like: /folder/on/this/computer -> folder/on/the/website')
            there = there.strip('/')
            also.append((os.path.normpath(here), there + '/' if there else ''))
        password = s['password']
        if isinstance(password, list):                      # a comma without quotes makes a list of it
            raise ValueError('put the password in weewx.conf between "quotes", because it holds a comma')
        return {'name': s.get('REPORT_NAME', 'OnePush'), 'method': method, 'host': s['host'], 'user': s['user'], 'password': password,
                'port': int(s.get('port') or 0), 'path': '/' + str(s.get('path', '/')).strip('/') + ('/' if str(s.get('path', '/')).strip('/') else ''),
                'root': root, 'also': also, 'first': option_as_list(s.get('first', 'WEEWXtags.php')) or [], 'exclude': option_as_list(s.get('exclude', [])) or [],
                'second_try': int(s.get('second_try', 90)), 'delay': min(240, max(0, int(s.get('delay', 0)))), 'verify': to_bool(s.get('verify', True)), 'log_success': to_bool(s.get('log_success', True)),
                'visit': option_as_list(s.get('visit') or []) or [], 'visit_hourly': option_as_list(s.get('visit_hourly') or []) or [],
                'hostkeys': os.path.join(root, '#onepush-hostkeys')}

    def run(self):
        byhand = threading.current_thread() is threading.main_thread()       # weectl report run; WeeWX itself uses a thread

        def say(level, text):
            log.log(level, 'onepush: %s', text)
            if byhand:
                print('OnePush: ' + text)

        try:
            job = OnePush(self.options())
        except (KeyError, ValueError) as e:
            say(logging.ERROR, 'not started: %s' % e)
            return
        if not os.path.isdir(job.o['root']):
            say(logging.ERROR, 'not started: there is no folder %s' % job.o['root'])
            return

        site = self.config_dict.get('WeewxAurora', {}).get('Website', {})
        notes = job.notes = None if byhand else site.get('notes')

        def work():
            if not _busy.acquire(False):
                say(logging.INFO, 'the last push is still busy, so this round waits for the next one')
                return
            try:
                time.sleep(0 if byhand else job.o['delay'])
                if job.round(say):
                    visit(job.o, say)
                if notes:
                    aurora_diary.look_site(notes, site.get('address'))
            except Exception as e:                          # never let an upload disturb the weather station
                log.exception('onepush: %s', e)
            finally:
                _busy.release()

        if byhand:
            work()
        else:                                               # on its own, so a slow web host never holds up WeeWX
            threading.Thread(target=work, name='OnePush', daemon=True).start()


def one_try(conf, name='AuroraPush'):
    """one push, one connection, no second try. Returns 0 when everything arrived"""
    import configobj
    c = configobj.ConfigObj(conf, file_error=True, encoding='utf-8')
    c.setdefault('WEEWX_ROOT', os.path.dirname(os.path.abspath(conf)))
    g = OnePushGenerator.__new__(OnePushGenerator)          # only the settings are needed, no database
    g.config_dict, g.skin_dict = c, weewx.reportengine.build_skin_dict(c, name)
    t = time.time()
    try:
        sent, left, why, end = OnePush(g.options()).push()
    except ValueError as e:
        print('OnePush: %s' % e)
        return 2
    print('OnePush %s: sent %d files in %.1f s%s' % (VERSION, sent, time.time() - t, ', %d left: %s' % (left, why) if why else ''))
    return 0 if end in ('ok', 'busy') else 1


if __name__ == '__main__':
    import sys
    sys.exit(one_try(*sys.argv[1:3]) if len(sys.argv) > 1 else 'use: python3 aurora_push.py /path/to/weewx.conf [name of the report]')
