# buoys.py - finds the buoys around a station and draws the map for them, on the owner's own computer.
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.3   31-Dec-2026
# Revision history
#   0.8.3  31-Dec-2026  more stations on the shore of the lakes, because the buoys there are out of the water in winter
#   0.8.2  30-Dec-2026  one side may have two more buoys than the other; three buoys that send nothing the map can show are off the list
#   0.8.1  30-Dec-2026  first version
"""
Asks no other website. The buoys come from setup/buoys.txt, a list made for each release out of the pages of the National Data Buoy Center. One that sent
nothing for a year is not in it. The coast is setup/coast.txt.gz, made from GSHHG, us-atlas (U.S. Census Bureau) and Natural Earth.

The station is always in the middle of the map, with about as many buoys on one side of it along the coast as on the other: two more at most. No name is ever written over another one.
"""
import gzip
import hashlib
import math
import os
import random

HERE = os.path.dirname(os.path.abspath(__file__))
FAR = 100                    # miles. Nobody who lives farther from the closest buoy is asked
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


def around(lat, lon, gap=14):
    """the ones for this station, at least so many miles apart, along the coast from one end to the other. [] = too far from the water"""
    A = []
    for s in stations():
        if abs(s['lat'] - lat) < 4.5:
            s['far'] = miles(lat, lon, s['lat'], s['lon'])
            if s['far'] <= 250:
                s['x'], s['y'] = (s['lon'] - lon) * math.cos(math.radians(lat)) * 69.1, (s['lat'] - lat) * 69.1
                A.append(s)
    A.sort(key=lambda s: s['far'])
    if A:                                                        # only the water that is closest: the ocean, the Great Lakes, or Lake Champlain
        water = lambda s: s['lake'] if s['lake'] == 'Lake Champlain' else bool(s['lake'])
        A = [s for s in A if water(s) == water(A[0])]
    if len(A) < 2 or A[0]['far'] > FAR:
        return []
    # which way the coast runs: the line through the station that fits all of them best
    t = 0.5 * math.atan2(2 * sum(s['x'] * s['y'] for s in A), sum(s['x'] ** 2 - s['y'] ** 2 for s in A))
    ux, uy = math.cos(t), math.sin(t)
    if uy < 0:
        ux, uy = -ux, -uy
    sides = ([], [])
    for s in A:
        s['along'] = s['x'] * ux + s['y'] * uy
        sides[s['along'] > 0].append(s)
    got, taken = [], []
    for side in sides:
        P = []

        def take(L, most):
            for s in L:
                if len(P) < most and s not in P and all(miles(s['lat'], s['lon'], q['lat'], q['lon']) >= gap for q in P + taken):
                    P.append(s)
        take([s for s in side if not s['shore'] and s['far'] <= 150], 7)
        if len(P) < 4:
            take([s for s in side if s['far'] <= 170], 4)
        if len(P) < 3:
            take(side, 3)
        got.append(P)
        taken += P
    n = min(5, len(got[0]), len(got[1]))
    most = min(n + 2, 10 - n) if n >= 2 else 5                   # n < 2: the end of a coast or a lake. Nearly all of them are on one side, so there is nothing to make equal
    out = [s for P in got for s in sorted(P, key=lambda s: s['far'])[:n if n >= 2 and len(P) == n else most]]
    if len(out) < 2:                                             # a small lake: then they may be closer together
        return around(lat, lon, 5) if gap == 14 else []
    # most buoys on the lakes are only in the water in summer. Shore stations report all year, so some come along where there is room. They never make the map wider
    for s in A:
        if s['shore'] and s['lake'] and s not in out and len(out) < 10 and sum(q['shore'] for q in out) < 4 and s['far'] <= max(q['far'] for q in out) \
                and all(miles(s['lat'], s['lon'], q['lat'], q['lon']) >= gap for q in out):
            out.append(s)
    return sorted(out, key=lambda s: s['along'])


def title(L):
    return 'Lake Buoys' if sum(bool(s['lake']) for s in L) * 2 > len(L) else 'Ocean Buoys'


# ------------------------------------------------------------------ the map
def coast():
    """(kind, points): U the outlines of the land, of the big lakes in it and of the islands in those, S the lines between states and countries"""
    with gzip.open(os.path.join(HERE, 'coast.txt.gz'), 'rt') as f:
        for l in f:
            v = l.split()
            x = y = 0
            P = []
            for a, b in zip(v[1::2], v[2::2]):
                x, y = x + int(a), y + int(b)
                P.append((x / 1000, y / 1000))
            yield v[0], P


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


def draw(lat, lon, town, L):
    """(the picture, the settings of the page's map)"""
    k = math.cos(math.radians(lat))
    # the station in the middle, and just far enough out for every buoy, with a quarter extra for the names
    high = max([2.6] + [2.5 * abs(s['lat'] - lat) for s in L] + [2.5 * abs(s['lon'] - lon) * k * H / W for s in L])
    wide = high * W / H / k
    west, north = lon - wide / 2, lat + high / 2
    X, Y = lambda a: (a - west) / wide * W, lambda b: (north - b) / high * H
    box = (west - wide * 0.02, west + wide * 1.02, north - high * 1.02, north + high * 0.02)
    rings, path = [], {'U': [], 'S': []}

    def thin(P, near):
        out = []
        for a, b in P:
            q = (round(X(a), 1), round(Y(b), 1))
            if not out or abs(q[0] - out[-1][0]) + abs(q[1] - out[-1][1]) >= near:
                out.append(q)
        return out
    for c, P in coast():
        xs, ys = [p[0] for p in P], [p[1] for p in P]
        if max(xs) < box[0] or min(xs) > box[1] or max(ys) < box[2] or min(ys) > box[3]:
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

    land = lambda x, y: sum(1 for R in rings for i in range(len(R)) if (R[i][1] > y) != (R[i - 1][1] > y) and x < (R[i - 1][0] - R[i][0]) * (y - R[i][1]) / (R[i - 1][1] - R[i][1]) + R[i][0]) % 2

    def wet(x, y):
        """is there room for a whole dot on the water"""
        return math.hypot(x - W / 2, y - H / 2) >= 17 and not any(land(x + 6 * math.cos(a * math.pi / 4), y + 6 * math.sin(a * math.pi / 4)) for a in range(8)) and not land(x, y)
    B = []
    for s in L:                                                  # a buoy close to shore is moved a little, at most 3 miles or so, so that its dot is on the water. It is a small map
        x, y = X(s['lon']), Y(s['lat'])
        if not s['shore'] and not wet(x, y):
            x, y = next(((x + r * math.cos(a * math.pi / 12), y + r * math.sin(a * math.pi / 12)) for r in range(1, 17) for a in range(24) if wet(x + r * math.cos(a * math.pi / 12), y + r * math.sin(a * math.pi / 12))), (x, y))
        if s['shore'] and math.hypot(x - W / 2, y - H / 2) < 17:     # it would cover the dot of the town
            d = math.atan2(y - H / 2, x - W / 2)
            x, y = W / 2 + 17 * math.cos(d), H / 2 + 17 * math.sin(d)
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
    hx, hy = W / 2, H / 2
    boxes += [(x - 8, y - 8, x + 8, y + 8) for _, x, y in B] + [(hx - 6, hy - 6, hx + 6, hy + 6)]
    T = []
    side = spot(hx, hy, len(town) * 9.6 + 2, 18, 9)
    T.append([town, round(lat, 3), round(lon, 3), ('home ' + (side or '')).strip()])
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
    best = None
    for gap in (14, 20, 28):                                     # where they are close together, some are left out until every name fits
        L = around(lat, lon, gap)
        if not L:
            break
        svg, m = draw(lat, lon, town, L)
        bad = sum('bare' in x for x in m['labels'].values())
        if best is None or bad < best[0]:
            best = (bad, L, svg, m)
        if not bad:
            break
    if not best:
        return None
    _, L, svg, m = best
    m['picture'] += '?v=' + hashlib.sha256(svg.encode()).hexdigest()[:8]                 # a new map is seen right away
    return {'buoys': {s['id']: s['name'] for s in L}, 'buoy_title': title(L), 'buoy_map': m}, svg
