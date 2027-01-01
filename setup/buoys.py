# buoys.py - finds the buoys around a station and draws the map for them, on the owner's own computer.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  the station is drawn at its rounded place, never at the exact one
#   0.8.6  31-Dec-2026  every map is as big as the one of auburnweatherlive.com, about 345 by 276 miles, and slides to where the most buoys are. All of them that fit are on it
#   0.8.3  31-Dec-2026  more stations on the shore of the lakes, because the buoys there are out of the water in winter
#   0.8.2  30-Dec-2026  one side may have two more buoys than the other; three buoys that send nothing the map can show are off the list
#   0.8.1  30-Dec-2026  first version
"""
Asks no other website. The buoys come from setup/buoys.txt, a list made for each release out of the pages of the National Data Buoy Center. One that sent
nothing for a year is not in it. The coast is setup/coast.txt.gz, made from GSHHG, us-atlas (U.S. Census Bureau) and Natural Earth.

Every map shows the same size of the world, and lies where the most buoys are. The station is somewhere on it, never close to an edge. No name is ever written over another one.
"""
import gzip
import hashlib
import math
import os
import random

HERE = os.path.dirname(os.path.abspath(__file__))
FAR = 100                    # miles. Nobody who lives farther from the closest buoy is asked
HIGH = 4.0                   # degrees from the top of the map to the bottom, about 276 miles
EDGE = 0.22                  # the station is never closer to an edge than this part of the map
W, H = 640, 512              # the page never shows the map narrower than this, so names that do not touch here never do
# well-known towns on the water, the best known of a coast first
TOWNS = ('New York City NY,Los Angeles CA,Chicago IL,Boston MA,San Francisco CA,Seattle WA,Miami FL,San Diego CA,New Orleans LA,Tampa FL,Cleveland OH,Milwaukee WI,Detroit MI,Buffalo NY,Honolulu HI,Anchorage AK,Jacksonville FL,'
         'Charleston SC,Norfolk VA,Baltimore MD,Portland ME,Savannah GA,Mobile AL,Corpus Christi TX,Duluth MN,Green Bay WI,Atlantic City NJ,Virginia Beach VA,Wilmington NC,Myrtle Beach SC,Daytona Beach FL,Key West FL,Fort Myers FL,Pensacola FL,'
         'Panama City FL,Biloxi MS,Galveston TX,Freeport TX,Brownsville TX,Port Arthur TX,Houma LA,Santa Barbara CA,Long Beach CA,Oceanside CA,Oxnard CA,Monterey CA,Santa Cruz CA,Eureka CA,Crescent City CA,Coos Bay OR,Newport OR,Astoria OR,'
         'San Luis Obispo CA,Fort Bragg CA,Olympia WA,Bellingham WA,Port Angeles WA,Aberdeen WA,Juneau AK,Sitka AK,Ketchikan AK,Kodiak AK,Homer AK,Seward AK,Valdez AK,Nome AK,Hilo HI,Kahului HI,Lihue HI,Kailua HI,San Juan PR,Ponce PR,Mayaguez PR,'
         'Providence RI,New Haven CT,New London CT,Hyannis MA,Portsmouth NH,Bar Harbor ME,Rockland ME,Eastport ME,Montauk NY,Ocean City MD,Annapolis MD,Kill Devil Hills NC,Morehead City NC,Hilton Head Island SC,Brunswick GA,Saint Augustine FL,'
         'Melbourne FL,Fort Pierce FL,West Palm Beach FL,Fort Lauderdale FL,Naples FL,Sarasota FL,Saint Petersburg FL,Cedar Key FL,Lake Charles LA,South Padre Island TX,Erie PA,Toledo OH,Sandusky OH,Ashtabula OH,Rochester NY,Oswego NY,Port Huron MI,'
         'Bay City MI,Alpena MI,Mackinaw City MI,Traverse City MI,Manistee MI,Ludington MI,Muskegon MI,Holland MI,South Haven MI,Saint Joseph MI,Gary IN,Michigan City IN,Kenosha WI,Racine WI,Sheboygan WI,Manitowoc WI,Sturgeon Bay WI,'
         'Escanaba MI,Marquette MI,Houghton MI,Sault Ste. Marie MI,Ashland WI,Grand Marais MN').split(',')


def miles(a, b, c, d):
    r = math.radians
    h = math.sin(r(c - a) / 2) ** 2 + math.cos(r(a)) * math.cos(r(c)) * math.sin(r(d - b) / 2) ** 2
    return 7917.5 * math.asin(math.sqrt(h))


def stations():
    """[{id, name, lat, lon, shore, lake, now}]. now = it sent something in the last weeks before the list was made. The others are buoys that are only in the water in summer"""
    out = []
    with open(os.path.join(HERE, 'buoys.txt'), encoding='utf-8') as f:
        for l in f:
            if l.strip() and l[0] != '#':
                i, name, lat, lon, kind, lake, seen = l.rstrip('\n').split('|')
                out.append({'id': i, 'name': name, 'lat': float(lat), 'lon': float(lon), 'shore': kind == 'shore', 'lake': lake, 'now': seen == 'now'})
    return out


def window(lat, lon, gap=10):
    """[(west, north, the ones on it)]: the best places for the map, the one with the most buoys first. The buoys are at least so many miles apart. [] = too far from the water"""
    A = []
    for s in stations():
        if abs(s['lat'] - lat) < HIGH:
            s['far'] = miles(lat, lon, s['lat'], s['lon'])
            if s['far'] <= 300:
                A.append(s)
    A.sort(key=lambda s: s['far'])
    if A:                                                        # only the water that is closest: the ocean, the Great Lakes, or Lake Champlain
        water = lambda s: s['lake'] if s['lake'] == 'Lake Champlain' else bool(s['lake'])
        A = [s for s in A if water(s) == water(A[0])]
    if len(A) < 2 or A[0]['far'] > FAR:
        return []
    A.sort(key=lambda s: (s['shore'], s['far']))                 # buoys first
    clash, NONE = {}, set()
    for i, s in enumerate(A):
        for q in A[:i]:
            if miles(s['lat'], s['lon'], q['lat'], q['lon']) < (gap * 2.5 if s['shore'] else gap):      # stations on the shore stand close together, so they are spread out
                clash.setdefault(s['id'], set()).add(q['id'])
    wide = HIGH * W / H / math.cos(math.radians(lat))
    found = {}
    for i in range(29):
        for j in range(29):
            x, y = EDGE + (1 - 2 * EDGE) * i / 28, EDGE + (1 - 2 * EDGE) * j / 28            # where the station is on it
            west, north = lon - x * wide, lat + y * HIGH
            P, ids = [], set()
            for s in A:
                if 0.04 < (s['lon'] - west) / wide < 0.96 and 0.04 < (north - s['lat']) / HIGH < 0.95 and not clash.get(s['id'], NONE) & ids:
                    # stations on the shore: on the lakes, where most buoys are only in the water in summer, and where there are not many buoys
                    if s['shore'] and sum(q['shore'] for q in P) >= (4 if s['lake'] else min(8, 12 - sum(not q['shore'] for q in P))):
                        continue
                    P.append(s)
                    ids.add(s['id'])
            good = sum(0.3 if s['shore'] else 1 if s['now'] else 0.8 for s in P) - 2.5 * math.hypot(x - 0.5, y - 0.5)
            k = tuple(sorted(ids))                               # of the places with the same ones on it only the best counts
            if k not in found or good > found[k][0]:
                found[k] = (good, west, north, P)
    best = sorted(found.values(), key=lambda v: -v[0])
    if len(best[0][3]) < 2:                                         # a small lake: then they may be closer together
        return window(lat, lon, 5) if gap == 10 else []
    return [v[1:] for v in best[:6] if len(v[3]) > 1]


def around(lat, lon, gap=10):
    """the ones for this station, from the south to the north. [] = too far from the water"""
    G = window(lat, lon, gap)
    return sorted(G[0][2], key=lambda s: (s['lat'], s['lon'])) if G else []


def title(L):
    return 'Lake Buoys' if sum(bool(s['lake']) for s in L) * 2 > len(L) else 'Ocean Buoys'


# ------------------------------------------------------------------ the map
def coast(keep=[]):
    """[(kind, points, and its west, east, south, north)]: U the outlines of the land, of the big lakes in it and of the islands in those, S the lines between states and countries"""
    if keep:
        return keep
    with gzip.open(os.path.join(HERE, 'coast.txt.gz'), 'rt') as f:
        for l in f:
            v = l.split()
            x = y = 0
            P = []
            for a, b in zip(v[1::2], v[2::2]):
                x, y = x + int(a), y + int(b)
                P.append((x / 1000, y / 1000))
            keep.append((v[0], P, min(p[0] for p in P), max(p[0] for p in P), min(p[1] for p in P), max(p[1] for p in P)))
    return keep


def cut(P, w, e, s, n):
    """the part of a ring inside a rectangle"""
    for k, lim, sign in ((0, w, 1), (0, e, -1), (1, s, 1), (1, n, -1)):
        out = []
        for i, b in enumerate(P):
            a = P[i - 1]
            ina, inb = (a[k] - lim) * sign >= 0, (b[k] - lim) * sign >= 0
            if ina != inb:
                f = (lim - a[k]) / (b[k] - a[k])
                out.append((lim, a[1] + f * (b[1] - a[1])) if k == 0 else (a[0] + f * (b[0] - a[0]), lim))
            if inb:
                out.append(b)
        P = out
        if not P:
            return []
    return P


def draw(lat, lon, town, west, north, L):
    """(the picture, the settings of the page's map)"""
    k = math.cos(math.radians(lat))
    high, wide = HIGH, HIGH * W / H / k
    X, Y = lambda a: (a - west) / wide * W, lambda b: (north - b) / high * H
    hx, hy = X(lon), Y(lat)                                      # the station
    box = (west - wide * 0.02, west + wide * 1.02, north - high * 1.02, north + high * 0.02)
    rings, path = [], {'U': [], 'S': []}

    def thin(P, near):
        out = []
        for a, b in P:
            q = (round(X(a), 1), round(Y(b), 1))
            if not out or abs(q[0] - out[-1][0]) + abs(q[1] - out[-1][1]) >= near:
                out.append(q)
        return out
    for c, P, x0, x1, y0, y1 in coast():
        if x1 < box[0] or x0 > box[1] or y1 < box[2] or y0 > box[3]:
            continue
        if c == 'S':
            Q = []
            for p in P + [(999, 999)]:
                if box[0] < p[0] < box[1] and box[2] < p[1] < box[3]:
                    Q.append(p)
                elif Q:
                    T = thin(Q, 1.2)
                    if len(T) > 1:
                        path['S'].append('M' + 'L'.join('%g %g' % q for q in T))
                    Q = []
            continue
        T = thin(cut(P, *box), 0.5)
        if len(T) > 3:
            rings.append(T)
            path[c[0]].append('M' + 'L'.join('%g %g' % q for q in T) + 'Z')
    svg = ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" preserveAspectRatio="none"><rect width="%d" height="%d" fill="#0a2044"/><g fill="#234280" fill-rule="evenodd" stroke-width=".9" stroke-linejoin="round">'
           '<path stroke="#6d93d6" d="%s"/></g><path d="%s" fill="none" stroke="#a9c0ea" stroke-width="1" stroke-dasharray="6 4" opacity=".75"/></svg>\n'
           % (W, H, W, H, ''.join(path['U']), ''.join(path['S'])))

    rows = {}                                                    # the edges of the land in each row of the picture, so that a look only takes the ones of its own row
    for R in rings:
        for i, (c, d) in enumerate(R):
            e, f = R[i - 1]
            for r in range(int(min(d, f) // 4), int(max(d, f) // 4) + 1) if d != f else ():
                rows.setdefault(r, []).append((c, d, e, f))
    land = lambda x, y: sum(1 for c, d, e, f in rows.get(int(y // 4), ()) if (d > y) != (f > y) and x < (e - c) * (y - d) / (f - d) + c) % 2

    def wet(x, y):
        """is there room for a whole dot on the water"""
        return math.hypot(x - hx, y - hy) >= 17 and not any(land(x + 6 * math.cos(a * math.pi / 4), y + 6 * math.sin(a * math.pi / 4)) for a in range(8)) and not land(x, y)
    B = []
    for s in L:                                                  # a buoy close to shore is moved a little, at most 3 miles or so, so that its dot is on the water. It is a small map
        x, y = X(s['lon']), Y(s['lat'])
        if not s['shore'] and not wet(x, y):
            x, y = next(((x + r * math.cos(a * math.pi / 12), y + r * math.sin(a * math.pi / 12)) for r in range(1, 17) for a in range(24) if wet(x + r * math.cos(a * math.pi / 12), y + r * math.sin(a * math.pi / 12))), (x, y))
        if s['shore'] and math.hypot(x - hx, y - hy) < 17:     # it would cover the dot of the town
            d = math.atan2(y - hy, x - hx)
            x, y = hx + 17 * math.cos(d), hy + 17 * math.sin(d)
        B.append((s, x, y))

    # the names. Each one tries six places around its dot, and is only written where it touches nothing: the name of a buoy over water when it can, the name of a town over land
    boxes = []
    hit = lambda b: b[0] < 2 or b[1] < 2 or b[2] > W - 2 or b[3] > H - 2 or any(b[0] < c[2] and c[0] < b[2] and b[1] < c[3] and c[1] < b[3] for c in boxes)

    def places(x, y, w, h, o):
        return (('', (x + o, y - h / 2, x + o + w, y + h / 2)), ('left', (x - o - w, y - h / 2, x - o, y + h / 2)), ('over', (x - w / 2, y - o - h + 3, x + w / 2, y - o + 3)), ('under', (x - w / 2, y + o - 3, x + w / 2, y + o + h - 3)),
                ('ne', (x + o - 3, y - h - 2, x + o + w - 3, y - 2)), ('se', (x + o - 3, y + 2, x + o + w - 3, y + h + 2)))

    def spot(x, y, w, h, o):
        """the name of a town, over land when it can"""
        C = [(-sum(land(b[0] + (b[2] - b[0]) * f, (b[1] + b[3]) / 2) for f in (.05, .3, .55, .8, .95)) + 0.1 * k, n, b) for k, (n, b) in enumerate(places(x, y, w, h, o)) if not hit(b)]
        if not C:
            return None
        boxes.append(min(C)[2])
        return min(C)[1]
    boxes += [(x - 8, y - 8, x + 8, y + 8) for _, x, y in B] + [(hx - 6, hy - 6, hx + 6, hy + 6)]
    T = []
    side = spot(hx, hy, len(town) * 9.6 + 2, 18, 9)
    T.append([town, round(lat, 2), round(lon, 2), ('home ' + (side or '')).strip()])
    first = min(L, key=lambda s: (not s['now'], s['shore'], s['far']))['id']
    # many orders are tried. The best one leaves no name out, then has room for the wind at each, and then the fewest names over land
    dry, start, best = {}, list(boxes), None

    def over_land(i, n, b):
        if (i, n) not in dry:
            dry[i, n] = sum(land(b[0] + (b[2] - b[0]) * f, (b[1] + b[3]) / 2) for f in (.05, .3, .55, .8, .95))
        return dry[i, n]
    mix = random.Random(1)                                       # always the same, so the same map comes out every time
    for turn in range(80):
        order = sorted(range(len(B)), key=lambda i: B[i][0]['id'] != first) if not turn else mix.sample(range(len(B)), len(B))
        boxes[:], labels, bad = start, {}, 0
        for i in order:
            s, x, y = B[i]
            got = None
            for w, less in ((142, ''), (78, 'none-wind ')):      # room for the longest one, a wind like WNW 27, or at least for a temperature
                C = [((0 if s['shore'] else over_land(i, n + less, b)) + (0, 0.1, 0.4, 0.5, 2, 2.1)[k], n, b) for k, (n, b) in enumerate(places(x, y, w, 20, 11)) if not hit(b)]
                if C:
                    got = min(C)
                    break
            if not got:
                labels[s['id']], bad = 'bare', bad + 1000
                continue
            boxes.append(got[2])
            bad += got[0] + (60 if less else 0)
            if less or got[1]:
                labels[s['id']] = (less + got[1]).strip()
        if best is None or bad < best[0]:
            best = (bad, list(boxes), labels)
    boxes[:], labels = best[1], best[2]
    at = {'San Juan PR': (18.466, -66.106), 'Ponce PR': (18.011, -66.614), 'Mayaguez PR': (18.201, -67.14)}
    with open(os.path.join(HERE, 'us-towns.txt'), encoding='utf-8') as f:
        for l in list(f)[1:]:
            st, name, a, b = l.rstrip('\n').split('|')
            at[name + ' ' + st] = (float(a), float(b))
    put = []
    for t in TOWNS:
        p = at.get(t)
        name = t[:-3].replace('Saint ', 'St. ').replace('New York City', 'New York')
        if not p or town in (name, t[:-3]):
            continue
        x, y = X(p[1]), Y(p[0])
        if len(put) >= 7 or any(math.hypot(x - c, y - d) < 75 for c, d in put) or math.hypot(x - hx, y - hy) < 55 or hit((x - 4, y - 4, x + 4, y + 4)):
            continue
        n = spot(x, y, len(name) * 8.4 + 2, 17, 9)
        if n is not None:
            boxes.append((x - 4, y - 4, x + 4, y + 4))
            put.append((x, y))
            T.append([name, p[0], p[1], n])

    # the name of the water, in the emptiest part of it
    lakes = [s['lake'] for s in L if s['lake']]
    sea = max(sorted(set(lakes)), key=lakes.count) if title(L) == 'Lake Buoys' else 'Pacific Ocean' if lon < -115 else 'Gulf' if lat < 31.5 and lon < -83.5 or 24 < lat < 30.5 and lon < -81.9 else 'Atlantic Ocean' if lat > 19 else 'Caribbean Sea'
    w, best = len(sea) * 8.2, None
    for y in range(30, H - 30, 14):
        for x in range(int(w / 2 + 14), int(W - w / 2 - 14), 18):
            if hit((x - w / 2 - 6, y - 14, x + w / 2 + 6, y + 14)):
                continue
            room = min([math.hypot((b[0] + b[2]) / 2 - x, (b[1] + b[3]) / 2 - y) for b in boxes] + [150]) - math.hypot(x - hx, y - hy) / 6
            if (best is None or room > best[0]) and not any(land(x + f * w / 2, y + g) for f in (-1.4, -.7, 0, .7, 1.4) for g in (-26, 0, 26)):
                best = (room, x, y)
    if best:
        if lat < 19 and lon > -70:                               # Puerto Rico has another one on each side
            sea = 'Atlantic Ocean' if best[2] < hy else 'Caribbean Sea'
        T.append([sea, round(north - best[2] / H * high, 3), round(west + best[1] / W * wide, 3), 'sea mid'])
    return svg, {'picture': 'aurora/aurora-coast-map.svg', 'words': 'Map of the water around %s' % town, 'west': round(west, 4), 'wide': round(wide, 4), 'north': round(north, 4), 'high': round(high, 4),
                 'first': first, 'labels': labels, 'shore': [s['id'] for s in L if s['shore']], 'at': {s['id']: [round(north - y / H * high, 4), round(west + x / W * wide, 4)] for s, x, y in B}, 'towns': T}


def settings(lat, lon, town):
    """(settings for the website, the picture), or None when there is no water near"""
    lat, lon = round(lat, 2), round(lon, 2)                      # anybody can see the map, so the station is drawn within about half a mile
    best = None
    for west, north, L in window(lat, lon):
        L = sorted(L, key=lambda s: (s['lat'], s['lon']))
        while True:                                              # where they are close together, the ones without room for their name are left out
            svg, m = draw(lat, lon, town, west, north, L)
            bare = [s for s in L if 'bare' in m['labels'].get(s['id'], '')]
            if not bare or len(L) < 3:
                break
            L = [s for s in L if s is not max(bare, key=lambda s: (s['shore'], not s['now'], s['far']))]
        good = sum(0.3 if s['shore'] else 1 if s['now'] else 0.8 for s in L) - 0.2 * sum('none' in x for x in m['labels'].values()) - 2.5 * math.hypot((lon - west) / m['wide'] - 0.5, (north - lat) / HIGH - 0.5)
        if best is None or good > best[0]:
            best = (good, L, svg, m)
    if not best:
        return None
    _, L, svg, m = best
    m['picture'] += '?v=' + hashlib.sha256(svg.encode()).hexdigest()[:8]                 # a new map is seen right away
    return {'buoys': {s['id']: s['name'] for s in L}, 'buoy_title': title(L), 'buoy_map': m}, svg
