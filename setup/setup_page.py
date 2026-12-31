# setup_page.py - shows the setup questions on a page in the web browser, and starts the installation from there.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.8   31-Dec-2026
# Revision history
#   0.8.8  31-Dec-2026  labels for snow stations that are much lower or higher or that miss days, why the backup is suggested, and the backup shows when the setup is run again
#   0.8.3  31-Dec-2026  the score cards for the snow on the ground
#   0.8.1  30-Dec-2026  a button to check the webcam picture; the question about buoys
#   0.8.0  30-Dec-2026  the backup snow station; the page always shows what is being done right now, and for how long already
#   0.7.2  29-Dec-2026  tells the page how many files are on their way
#   0.6.0  28-Dec-2026  snowfall: the official stations and the towns near the owner
#   0.5.0  28-Dec-2026  checks the older monthly reports
#   0.4.1  27-Dec-2026  the page for the list
#   0.4.0  27-Dec-2026  first version
"""
The page is only there while the setup runs. It can be opened from this computer. When this computer has no screen it can also be opened
from the home network, never from the internet. A code that is only shown in the terminal window is needed. Passwords go from the page to
this program and into weewx.conf. They are never sent back to the page.
"""
import hmac
import http.server
import ipaddress
import json
import os
import secrets
import socket
import sys
import threading
import time

HERE = os.path.dirname(os.path.abspath(__file__))


class Setup(object):
    def __init__(self, main, pc):
        self.m, self.pc, self.code, self.ticket = main, pc, '%06d' % secrets.randbelow(10 ** 6), secrets.token_urlsafe(24)
        self.wrong_codes, self.refused, self.rest = 0, 0, 0
        self.a = main.suggest(pc)
        self.lines, self.state, self.good = [], 'asking', None      # lines: [words, job, step of that job]. state: asking, busy, done, failed
        self.seen, self.lock = time.time(), threading.Lock()

    def questions(self):
        a = {k: v for k, v in self.a.items() if (k in self.m.FIELDS or k == 'snow_kind') and k not in self.m.SECRET}
        h = self.pc.history()
        words = 'Found weather history from %s to today.' % time.strftime('%B %-d, %Y', time.localtime(h[0])) if h[0] else 'There is no weather history yet. It starts now.'
        S = [[t, w, [[x if x != '@history' else words for x in f] for f in L]] for t, w, L in self.m.STEPS]
        return {'steps': S, 'answers': a, 'had': [k for k in self.m.SECRET if self.a.get(k)], 'sensors': self.m.sensors_here(self.pc), 'version': self.m.state(self.pc).get('version'), 'state': self.state, 'home': self.m.HOME, 'nobody': self.m.NOBODY, 'water': self.water(), 'ground': self.ground()}

    def ground(self):
        return bool(self.m.ground_near(self.a)['who']) and not self.m.KNOWN['own_ground']

    def water(self):
        """are there buoys near enough to ask about"""
        return self.m.shown(self.a, self.m.FIELDS['has_buoys'])

    def take(self, new):
        for k, v in new.items():
            if (k in self.m.FIELDS or k == 'snow_kind' and v in ('airport', 'volunteer')) and isinstance(v, (str, bool, dict, list)) and not (k in self.m.SECRET and not v):      # a blank password = keep the one we have
                self.a[k] = v
        return self.m.wrong(self.a)

    def test(self):
        """one login on the web host, each time somebody presses the button"""
        if time.time() < self.rest:
            return [[False, 'The web host said no three times. To keep it from locking you out, the next try is at %s.' % time.strftime('%-I:%M %p', time.localtime(self.rest))]]
        if not self.lock.acquire(False):
            return [[False, 'A test is still busy.']]
        try:
            R = [list(x) for x in self.m.try_login(self.pc, self.a)]
        except Exception as e:
            R = [[False, 'The test was cut off (%s: %s).' % (type(e).__name__, str(e)[:120])]]
        finally:
            self.lock.release()
        if 'does not accept' in R[0][1]:
            self.refused += 1
            if self.refused >= 3:
                self.refused, self.rest = 0, time.time() + 1800
        self.good = self.login() if all(r[0] for r in R) else None
        return R

    def login(self):
        return [self.a.get(k) for k in ('address', 'ftp_host', 'ftp_user', 'ftp_password', 'ftp_path', 'ftp_method')]

    def install(self, rain):
        if self.state == 'busy':
            return 'It is busy already.'
        if self.m.wrong(self.a):
            return 'Some answers are not right yet.'
        if self.good != self.login():
            return 'Please test the Website FTP login first.'
        self.a['rain_ok'] = bool(rain)
        self.state, self.lines = 'busy', []
        threading.Thread(target=self.work).start()
        return ''

    def say(self, text, small=False):
        if small:                                                   # what it is doing right now
            return self.m.FB.now(text)
        print(text, flush=True)
        self.lines.append([text, self.m.FB.jobs, self.m.FB.at])

    def look(self, name, words, f, seconds=60):
        with self.m.FB.look(name, words, seconds, False):
            return f()

    def progress(self):
        F = self.m.FB
        return {'state': self.state, 'lines': self.lines, 'address': self.a.get('address', ''), 'sending': self.m.sending(self.pc) if self.state == 'busy' else None,
                'job': F.jobs, 'at': F.at, 'plan': [[x[1], x[2], None if x[4] is None else round(x[4])] for x in F.plan], 'now': F.view() if 0 <= F.at < len(F.plan) else None}

    def work(self):
        try:
            a = {k: v for k, v in self.a.items() if k != 'rain_ok'}
            self.m.put_in(self.pc, dict(a, **({'rain_ok': True} if self.a.get('rain_ok') else {})), self.say)
            self.m.FB.finish()
            self.state = 'done'
        except self.m.Problem as e:
            self.say('STOPPED: %s' % e)
            self.state = 'failed'
        except Exception as e:
            self.say('STOPPED: something unexpected happened (%s: %s). Nothing on your web host was deleted, and your weather history is safe.' % (type(e).__name__, str(e)[:300]))
            self.state = 'failed'


def home(ip):
    a = ipaddress.ip_address(ip.partition('%')[0])
    a = getattr(a, 'ipv4_mapped', None) or a
    return a.is_loopback or a.is_private


def handler(S, names):
    class H(http.server.BaseHTTPRequestHandler):
        timeout = 30

        def log_message(self, *a):
            pass

        def out(self, code, body, kind='application/json'):
            b = body if isinstance(body, bytes) else json.dumps(body).encode()
            self.send_response(code)
            for k, v in (('Content-Type', kind + '; charset=utf-8'), ('Content-Length', str(len(b))), ('Cache-Control', 'no-store'), ('X-Frame-Options', 'DENY'), ('Referrer-Policy', 'no-referrer'),
                         ('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; connect-src 'self'; form-action 'none'; base-uri 'none'")):
                self.send_header(k, v)
            self.end_headers()
            self.wfile.write(b)

        def allowed(self):
            host = self.headers.get('Host', '').rsplit(':', 1)[0].strip('[]').lower()
            return home(self.client_address[0]) and host in names           # another website can not reach in through the visitor's browser

        def do_GET(self):
            if not self.allowed():
                return self.out(403, b'No.', 'text/plain')
            if self.path.split('?')[0] != '/':
                return self.out(404, b'Not here.', 'text/plain')
            with open(os.path.join(HERE, 'page.html'), 'rb') as f:
                self.out(200, f.read(), 'text/html')

        def do_POST(self):
            n = int(self.headers.get('Content-Length') or 0)
            if not self.allowed() or n > 100000 or 'json' not in self.headers.get('Content-Type', ''):
                return self.out(403, {'error': 'No.'})
            try:
                d = json.loads(self.rfile.read(n) or b'{}')
                assert isinstance(d, dict)
            except (ValueError, AssertionError):
                return self.out(400, {'error': 'No.'})
            if self.path == '/code':
                if S.wrong_codes >= 10:
                    return self.out(403, {'error': 'Too many wrong codes. Start the setup again in the terminal window.'})
                if not hmac.compare_digest(str(d.get('code', '')).strip().encode(), S.code.encode()):
                    S.wrong_codes += 1
                    time.sleep(1)
                    return self.out(403, {'error': 'That is not the code. It is in the terminal window.'})
                return self.out(200, {'ticket': S.ticket})
            if not hmac.compare_digest(self.headers.get('X-Ticket', '').encode(), S.ticket.encode()):
                return self.out(403, {'error': 'code'})
            S.seen = time.time()
            try:
                if self.path == '/questions':
                    return self.out(200, S.questions())
                if self.path == '/progress':
                    return self.out(200, S.progress())
                if self.path == '/alive':                                    # while the page waits for a list: what is being done right now
                    return self.out(200, {'now': S.m.FB.view(str(d.get('name')))})
                if S.state == 'busy':
                    return self.out(409, {'error': 'It is busy installing.'})
                if self.path == '/answers':
                    w = S.take(d)
                    return self.out(200, {'wrong': w, 'water': S.water(), 'ground': S.ground()})
                if self.path == '/place':
                    return self.out(200, {'place': S.m.place(d.get('latitude'), d.get('longitude'))})
                if self.path == '/normals':                                  # the closest official stations, to pick one
                    return self.out(200, {'result': S.look('normals', 'Asking the Climate Centers for the closest official stations', lambda: S.m.normals_near(S.a), 20)})
                if self.path == '/stations':                                 # official snow stations that are up to date. None = no answer now
                    return self.out(200, {'result': S.look('stations', 'Looking in our list', lambda: S.m.snow_stations(S.a, S.m.FB.now), 45)})
                if self.path == '/ground':                                   # the score cards, from our own list
                    return self.out(200, {'result': S.m.ground_near(S.a)})
                if self.path == '/towns':
                    return self.out(200, {'result': S.look('towns', 'Looking how high up the towns are', lambda: S.m.towns_near(S.a), 20)})
                if self.path == '/past':                                     # how many years there are, and whether the older reports can be read
                    e = S.take(d).get('old_reports')
                    return self.out(200, {'result': [[False, e]] if e else S.look('past', 'Reading these files', lambda: S.m.past(S.pc, S.a.get('old_reports')), 30)})
                if self.path == '/webcam':                                   # the owner pressed "Check this picture"
                    e = S.take(d).get('webcam')
                    return self.out(200, {'result': [False, e] if e else S.look('webcam', 'Looking at the picture', lambda: S.m.look_webcam(S.a), 15)})
                if self.path == '/replace':                                  # the owner said yes to writing over the website that is there
                    p = str(S.a.get('ftp_path', '')).strip('/')
                    S.a['replace'] = '/' + p + ('/' if p else '')
                    S.good = S.login()
                    return self.out(200, {})
                if self.path == '/test':
                    e = {k: v for k, v in S.take(d).items() if k == 'address' or k.startswith('ftp_')}
                    return self.out(200, {'wrong': e} if e else {'result': S.look('test', 'Logging in to your web host', S.test, 30)})
                if self.path == '/install':
                    return self.out(200, {'error': S.install(d.get('rain'))})
            except Exception as e:
                return self.out(500, {'error': '%s: %s' % (type(e).__name__, str(e)[:200])})
            self.out(404, {'error': 'Not here.'})
    return H


def serve(main, pc):
    S = Setup(main, pc)
    screen = '--network' not in sys.argv and ('--here' in sys.argv or bool(os.environ.get('DISPLAY') or os.environ.get('WAYLAND_DISPLAY')))
    ip = '127.0.0.1'
    if not screen:
        with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
            try:
                s.connect(('192.0.2.1', 9))                                 # sends nothing; only tells which address this computer uses
                ip = s.getsockname()[0]
            except OSError:
                pass
    names = {'127.0.0.1', 'localhost', '::1', ip, socket.gethostname().lower(), socket.gethostname().lower() + '.local'}
    first = int(os.environ.get('AURORA_PORT', 8765))
    for port in range(first, first + 20):
        try:
            web = http.server.ThreadingHTTPServer(('127.0.0.1' if screen else '0.0.0.0', port), handler(S, names))
            break
        except OSError:
            web = None
    if not web:
        raise main.Problem('The setup page could not be opened. Use  sudo aurora setup --text  instead.')
    web.daemon_threads = True
    threading.Thread(target=web.serve_forever, daemon=True).start()
    if screen:
        print('\nOpen this address in the web browser on THIS computer (hold Ctrl and click it):\n\n    http://127.0.0.1:%d/#%s\n' % (port, S.code))
    else:
        print('\nOn any computer in your home, open this address in the web browser:\n\n    http://%s:%d/\n\nIt asks for this code:   %s\n' % (ip, port, S.code))
        print('Only use this on your own home network. What you type goes over it without encryption.')
    print('Leave this window open. To stop, press Ctrl+C.\n', flush=True)
    try:
        while True:
            time.sleep(1)
            if S.state == 'done' and time.time() - S.seen > 20:             # the page was closed
                return 0
            if S.state != 'busy' and time.time() - S.seen > 7200:
                raise main.Problem('Nobody used the setup page for two hours, so it was closed.')
    finally:
        while S.state == 'busy':                                            # Ctrl+C in the middle: let it end properly
            print('It is still installing. Please wait until it is done...', flush=True)
            time.sleep(15)
        web.shutdown()
