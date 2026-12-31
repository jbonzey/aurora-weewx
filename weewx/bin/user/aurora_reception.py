# aurora_reception.py - counts how often a RTLDavis receiver loses the weather station, for the Station page and  sudo aurora status
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.6   31-Dec-2026
# Revision history
#   0.8.6  31-Dec-2026  first version
"""
Two things are counted, and only for stations of the type Rtldavis:

    lost      the driver says that it lost the transmitter, that the receiver stopped or has an error, or nothing came in for more than two and a half minutes
    resync    nothing came in for more than 30 seconds, and then the receiver found the station again by itself

A restart of WeeWX is neither. The live readings (aurora_rtcr.py) call packet() for each packet, and the messages of the driver are heard as it writes them, so no log
is read and nothing has to run on a timer. The times of the last 31 days are in notes/reception.json, which is only written when something happens.

    began     {'lost': time, 'resync': time}: since when each is counted. A period that began before that has no number, unless something was counted in it
"""
import json
import logging
import os
import re
import threading
import time

log = logging.getLogger(__name__)

VERSION = '0.8.6'
FILE_NAME = 'reception.json'
KEEP = 31 * 86400
GAP, LONG = 30, 150                           # seconds
WORDS = re.compile(r'Lost transmitter on channel|RTL-SDR error|stopped delivering samples|process stalled')
PERIODS = (('24h', 86400), ('72h', 259200), ('Week', 604800), ('Month', 2592000))

_lock = threading.RLock()


def load(notes):
    try:
        with open(os.path.join(notes, FILE_NAME), encoding='utf-8') as f:
            d = json.load(f)
        return {'began': {k: float(d['began'][k]) for k in ('lost', 'resync')}, 'lost': [int(t) for t in d['lost']], 'resync': [int(t) for t in d['resync']]}
    except (OSError, ValueError, KeyError, TypeError):
        return None


def save(notes, d):
    old = time.time() - KEEP
    p = os.path.join(notes, FILE_NAME)
    with open(p + '.tmp', 'w', encoding='utf-8') as f:
        json.dump(dict(d, lost=sorted(t for t in d['lost'] if t > old), resync=sorted(t for t in d['resync'] if t > old)), f)
    if os.getuid() == 0:                      # the setup runs as root, and WeeWX has to be able to write here too
        s = os.stat(notes)
        os.chown(p + '.tmp', s.st_uid, s.st_gid)
    os.replace(p + '.tmp', p)


def counts(notes, now=None):
    """{'lost': {'24h': 0, ...}, 'resync': {...}}: how often in the last 24 hours, 72 hours, 7 and 30 days. None = not known yet. {} = not counted on this computer"""
    d, now = load(notes) if notes else None, now or time.time()
    if not d:
        return {}
    out = {}
    for k in ('lost', 'resync'):
        n = {p: sum(now - s < t <= now for t in d[k]) for p, s in PERIODS}
        out[k] = {p: n[p] if n[p] or d['began'][k] <= now - s + 3600 else None for p, s in PERIODS}
    return out


def seed(notes, lines):
    """once, from the log of WeeWX: [(time, level, words)]. Only the lost ones are in it"""
    if load(notes) or not lines:
        return
    lost = []
    for t, _, w in lines:
        if WORDS.search(w) and (not lost or t - lost[-1] > LONG):
            lost.append(int(t))
    save(notes, {'began': {'lost': max(lines[0][0], time.time() - KEEP), 'resync': time.time()}, 'lost': lost, 'resync': []})


class Counter(logging.Handler):
    """hears what the driver writes in the log, and sees each packet"""

    def __init__(self, notes):
        super().__init__(logging.INFO)
        self.notes, self.last, self.heard = notes, None, []
        for name in ('user.rtldavis', 'user.rtldavis_receiver', 'user.rtldavis_go'):
            L = logging.getLogger(name)
            L.handlers = [h for h in L.handlers if type(h).__name__ != 'Counter']      # WeeWX starts its engine again after some errors
            L.addHandler(self)

    def emit(self, record):
        try:
            if WORDS.search(record.getMessage()):
                with _lock:                   # an error that comes every few seconds is one event
                    if not self.heard or record.created - self.heard[-1] > LONG:
                        self.add('lost', record.created)
                    self.heard = [t for t in self.heard if record.created - t < 86400][-500:] + [record.created]
        except Exception:                     # it must never disturb the driver
            pass

    def add(self, key, t):
        d = load(self.notes) or {'began': {'lost': time.time(), 'resync': time.time()}, 'lost': [], 'resync': []}
        d[key].append(int(t))
        save(self.notes, d)

    def packet(self, t):
        """t: the time in the packet. The clock of the computer can jump, and WeeWX can be busy for a moment, so both the time in the packets and the time that passed have to agree"""
        now = time.monotonic()
        was, self.last = self.last, (t, now)
        if not was:                           # the first one after a start. Only now it is sure that this is the real WeeWX, and not a report that is made by hand
            with _lock:
                if not load(self.notes):
                    save(self.notes, {'began': {'lost': time.time(), 'resync': time.time()}, 'lost': [], 'resync': []})
            return
        if t - was[0] <= GAP or now - was[1] <= GAP * 0.7:
            return
        with _lock:
            if any(was[0] - 2 <= h <= t + 2 for h in self.heard):                      # the driver said so itself
                return
            self.add('lost' if t - was[0] > LONG else 'resync', t)
        log.info('aurora_reception: nothing came in from the weather station for %d seconds', t - was[0])


def start(config):
    """a Counter, or None when this is not a RTLDavis station"""
    try:
        notes = config.get('WeewxAurora', {}).get('Website', {}).get('notes')
        if str(config.get('Station', {}).get('station_type', '')).lower() == 'rtldavis' and notes and os.path.isdir(notes):
            return Counter(notes)
    except Exception as e:
        log.error('aurora_reception: %s: %s', type(e).__name__, e)
    return None


def seen(counter, packet):
    if counter:
        try:
            counter.packet(packet['dateTime'])
        except Exception as e:
            log.debug('aurora_reception: %s: %s', type(e).__name__, e)
