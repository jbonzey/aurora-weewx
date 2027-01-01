# aurora_radio.py - finds the closest NOAA Weather Radio station that is playing on wxradio.org, so nobody has to look one up.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  same as 0.8.9, the number goes along with the release
#   0.8.9  01-Jan-2027  same as 0.8.8, the number goes along with the release
#   0.8.8  31-Dec-2026  same as 0.8.7, the number goes along with the release
#   0.8.7  31-Dec-2026  same as 0.8.5, the number goes along with the release
#   0.8.5  31-Dec-2026  same as 0.8.4, the number goes along with the release
#   0.8.4  31-Dec-2026  a look without an answer goes in the diary
#   0.8.3  31-Dec-2026  same as 0.8.2, the number goes along with the release
#   0.8.2  30-Dec-2026  same as 0.8.1, the number goes along with the release
#   0.8.1  30-Dec-2026  same as 0.8.0, the number goes along with the release
#   0.8.0  30-Dec-2026  same as 0.7.9, the number goes along with the release
#   0.7.9  30-Dec-2026  same as 0.7.8, the number goes along with the release
#   0.7.8  30-Dec-2026  same as 0.7.7, the number goes along with the release
#   0.7.7  30-Dec-2026  same as 0.7.6, the number goes along with the release
#   0.7.6  30-Dec-2026  same as 0.7.5, the number goes along with the release
#   0.7.5  30-Dec-2026  same as 0.7.4, the number goes along with the release
#   0.7.4  30-Dec-2026  the project is called weewx-aurora-website on GitHub now
#   0.7.3  29-Dec-2026  same as 0.7.2, the number goes along with the release
#   0.7.2  29-Dec-2026  same as 0.7.1, the number goes along with the release
#   0.7.1  29-Dec-2026  the number up here is the same as VERSION below, which starts a new look after an update
#   0.4.5  28-Dec-2026  sends the whole list of stations that are playing, for the pull-down and the map; looks once a week, and after an update
#   0.4.3  28-Dec-2026  first version
"""
Once a week, and right after an install or an update, three things are looked up on their own thread. Not more often: volunteers run wxradio.org.
    wxradio.org       which stations are playing right now. The streams are run by volunteers, so they come and go
    weather.gov       where each transmitter stands, and which counties it is meant for
    api.weather.gov   the county of this weather station
A station meant for this county goes first, then the closest one. Farther than 75 miles is never picked: then nothing plays by itself, and visitors pick a station from the list.
The answer is kept in radio.json in Aurora's notes folder and goes along in aurora-extra.json. Without an answer the last one stays.
Every station that is playing goes in aurora/radio-stations.json on the website, for visitors who want to hear another place.

To only look, without changing anything:   python3 aurora_radio.py LATITUDE LONGITUDE
"""
import json
import logging
import math
import os
import re
import sys
import threading
import time
import urllib.parse
import urllib.request

try:
    from user import aurora_diary
except ImportError:                           # run by itself, or by the setup before it is put in
    import aurora_diary

log = logging.getLogger(__name__)

PLAYING = 'https://wxradio.org/status-json.xsl'
TRANSMITTERS = 'https://www.weather.gov/source/nwr/JS/CCL.js'
POINT = 'https://api.weather.gov/points/%.4f,%.4f'
SOUND = 'https://wxradio.org/'
FARTHEST = 75                                 # miles
EVERY = 7 * 86400                             # seconds, a week
AGAIN = 86400                                 # after a look that failed
VERSION = '0.9.0'                             # another one than last time: look again
LIST = 'radio-stations.json'
CALL = re.compile(r'(?<![A-Z0-9])([KW][A-Z]{1,2}\d{2,4})(?![0-9])')
LINE = re.compile(r'\b(ST|COUNTY|SAME|SITENAME|SITESTATE|FREQ|CALLSIGN|LAT|LON|STATUS)\[(\d+)\]\s*=\s*(?:"([^"\n]*)"|\'([^\'\n]*)\'|([-\d.]+))')


def fetch(url):
    r = urllib.request.Request(url, headers={'User-Agent': 'Aurora for WeeWX (github.com/jbonzey/weewx-aurora-website)'})
    with urllib.request.urlopen(r, timeout=60) as f:
        return f.read(20000000).decode('utf-8', 'replace')


def playing(text):
    """{call sign: the part of the address after wxradio.org/}. Of several streams of one station, the main one"""
    source = json.loads(text)['icestats'].get('source', [])
    out = {}
    for s in source if isinstance(source, list) else [source]:
        mount = urllib.parse.urlsplit(str(s.get('listenurl', ''))).path.strip('/')
        call = CALL.findall(mount)
        if not call or not re.match(r'[\w./-]+$', mount) or '..' in mount or not str(s.get('server_type', 'audio/')).startswith('audio/'):
            continue
        rest = mount[mount.rfind(call[-1]) + len(call[-1]):]            # nothing, or -alt1 and so on
        if call[-1] not in out or (len(rest), rest) < out[call[-1]][0]:
            out[call[-1]] = ((len(rest), rest), mount)
    return {k: v[1] for k, v in out.items()}


def transmitters(text):
    """{call sign: {name, freq, lat, lon, works, counties: {NY049: [Lewis NY, 036049]}}}. The file has one numbered entry for each county of each transmitter"""
    rows = {}
    for key, n, a, b, c in LINE.findall(text):
        rows.setdefault(n, {})[key] = (a or b or c).strip()
    out = {}
    for r in rows.values():
        try:
            lat, lon = float(r['LAT']), float(r['LON'])
        except (KeyError, ValueError):
            continue
        call = r.get('CALLSIGN', '').upper().replace('-', '')
        if not CALL.fullmatch(call) or not 10 < lat < 75:
            continue
        t = out.setdefault(call, {'name': ' '.join(x for x in (r.get('SITENAME', ''), r.get('SITESTATE', '')) if x), 'freq': r.get('FREQ', ''),
                                  'lat': lat, 'lon': lon, 'works': 'OUT' not in r.get('STATUS', '').upper(), 'counties': {}})
        t['counties'][r.get('ST', '').upper() + r.get('SAME', '')[-3:]] = [' '.join(x for x in (r.get('COUNTY', ''), r.get('ST', '')) if x), r.get('SAME', '')]
    return out


def miles(lat, lon, lat2, lon2):
    a, b, c, d = map(math.radians, (lat, lon, lat2, lon2))
    return 7917.5 * math.asin(math.sqrt(math.sin((c - a) / 2) ** 2 + math.cos(a) * math.cos(c) * math.sin((d - b) / 2) ** 2))


def county_of(text):
    """NYC049 becomes NY049. None = not known"""
    m = re.search(r'/([A-Z]{2})C(\d{3})$', str((json.loads(text).get('properties') or {}).get('county') or ''))
    return m.group(1) + m.group(2) if m else None


def about(d):
    """visitors get a round number, so nobody can work out where the station is"""
    return max(5, int(5 * round(d / 5.0)))


def nearby(streams, sites, lat, lon, county):
    """every station that is playing within reach, the best one first"""
    out = []
    for call, mount in streams.items():
        t = sites.get(call)
        if not t or not t['works']:
            continue
        d = miles(lat, lon, t['lat'], t['lon'])
        if d <= FARTHEST:
            out.append((county not in t['counties'], d, {'link': SOUND + urllib.parse.quote(mount), 'call': call, 'name': t['name'], 'freq': t['freq'],
                                                         'miles': about(d), 'local': county in t['counties']}))
    return [x[2] for x in sorted(out, key=lambda x: x[:2])]


def everybody(streams, sites):
    """the list for the website: [call sign, place, MHz, latitude, longitude, address of the sound, [[county, code]]]"""
    out = []
    for call, mount in streams.items():
        t = sites.get(call)
        if t and t['works'] and t['name']:
            out.append([call, t['name'], t['freq'], round(t['lat'], 2), round(t['lon'], 2), SOUND + urllib.parse.quote(mount), sorted(t['counties'].values())])
    return sorted(out, key=lambda x: (x[1][-2:], x[1], x[0]))


def look(lat, lon):
    """(stations within reach, county, every station that is playing)"""
    streams, sites = playing(fetch(PLAYING)), transmitters(fetch(TRANSMITTERS))
    if not streams or len(sites) < 100:       # there are about a thousand. Fewer: the file has changed, and a guess would be worse than the last answer
        raise ValueError('the lists could not be understood (%d playing, %d transmitters)' % (len(streams), len(sites)))
    try:
        county = county_of(fetch(POINT % (lat, lon)))
    except Exception as e:                    # the closest one can be found without it
        log.info('aurora_radio: the county is not known: %s', e)
        county = None
    return nearby(streams, sites, lat, lon, county), county, everybody(streams, sites)


_asking = threading.Lock()


def _read(path):
    try:
        with open(path, encoding='utf-8') as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def _write(path, data):
    with open(path + '.tmp', 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, separators=(',', ':'))
    os.replace(path + '.tmp', path)           # in one step, so an upload never catches half a file


def station(site, folder=None):
    """The radio station for the website, from a small file, or None. When that is a week old, it is looked up again on its own thread.
    folder: where the list of all stations goes for the upload. It is only written when it has changed, so it is only sent then."""
    try:
        notes, lat, lon = site['notes'], float(site['latitude']), float(site['longitude'])
    except (KeyError, TypeError, ValueError):
        return None
    path, here = os.path.join(notes, 'radio.json'), '%.4f,%.4f' % (lat, lon)
    had = _read(path)
    if had.get('here') != here:               # new, or the weather station has moved
        had = {'all': had.get('all')}

    def ask():
        try:
            new = dict(had, here=here, version=VERSION)
            try:
                found, new['county'], new['all'] = look(lat, lon)
                new['station'], new['looked'], new['next'] = found[0] if found else None, time.strftime('%Y-%m-%d'), time.time() + EVERY
                log.info('aurora_radio: %d playing. %s', len(new['all']), '%(call)s %(name)s, about %(miles)d miles' % found[0] if found else 'None within %d miles' % FARTHEST)
                aurora_diary.good(notes, 'radio')
            except Exception as e:
                new['next'] = time.time() + AGAIN
                log.info('aurora_radio: could not look for a radio station: %s', e)
                aurora_diary.bad(notes, 'radio', e)
            _write(path, new)
        except OSError as e:
            log.info('aurora_radio: %s', e)
        finally:
            _asking.release()

    if folder and had.get('all'):
        out = {'county': had.get('county'), 'looked': had.get('looked'), 'stations': had['all']}
        if _read(os.path.join(folder, LIST)) != out:
            os.makedirs(folder, exist_ok=True)
            _write(os.path.join(folder, LIST), out)
    if (had.get('version') != VERSION or not 0 < had.get('next', 0) - time.time() <= EVERY) and _asking.acquire(False):
        threading.Thread(target=ask, name='AuroraRadio', daemon=True).start()
    return had.get('station')


def main():
    try:
        lat, lon = float(sys.argv[1]), float(sys.argv[2])
    except (IndexError, ValueError):
        sys.exit('Usage: python3 aurora_radio.py LATITUDE LONGITUDE     for example 43.73 -75.71')
    try:
        found, county, everyone = look(lat, lon)
    except Exception as e:
        sys.exit('PROBLEM: the lists could not be read from this computer: %s' % e)
    print('County: %s. Stations playing with a known place: %d' % (county or 'not known', len(everyone)))
    for i, s in enumerate(found[:5]):
        print('%s %-7s %-28s about %2d miles   %s   %s' % ('->' if not i else '  ', s['call'], s['name'], s['miles'], 'for this county' if s['local'] else 'NOT for this county', s['link']))
    print('GOOD: both lists were read. The one with the arrow would be on the website.' if found else 'GOOD: both lists were read. Nothing is playing within %d miles, so there would be no radio.' % FARTHEST)


if __name__ == '__main__':
    main()
