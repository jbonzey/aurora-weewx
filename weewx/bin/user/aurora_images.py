# aurora_images.py - draws the graphs with WeeWX's own program, and gives the reception charts room for a weak signal
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.8.6   31-Dec-2026
# Revision history
#   0.8.6  31-Dec-2026  first version
"""
The reception charts go from 95 to 100%, so that a good signal shows small changes. With less than 95% the line would not be on the chart at all, so then the
chart begins lower: as far down as the lowest reading in it needs, with lines at round numbers. In skin.conf such a chart has  stretch_down = true .
"""
import logging
import time

import weewx.imagegenerator
from weeutil.weeutil import to_bool

log = logging.getLogger(__name__)

VERSION = '0.8.6'
FLOORS = ((90, 2), (80, 5), (50, 10), (0, 20))         # the bottom of the chart, and the step between its lines


class AuroraImageGenerator(weewx.imagegenerator.ImageGenerator):

    def setup(self):
        super().setup()
        for span in self.image_dict.sections:
            for name in self.image_dict[span].sections:
                P = self.image_dict[span][name]
                if not to_bool(P.get('stretch_down', False)):
                    continue
                try:
                    self.stretch(P, P.sections[0], int(self.image_dict[span].get('time_length', 259200)))
                except Exception as e:        # then it is drawn as always
                    log.debug('aurora_images: %s: %s: %s', name, type(e).__name__, e)

    def stretch(self, P, column, length):
        db = self.db_binder.get_manager(P.get('data_binding', self.image_dict.get('data_binding', 'wx_binding')))
        now = self.gen_ts or db.lastGoodStamp() or time.time()
        row = db.getSql('SELECT MIN(%s) FROM %s WHERE dateTime > ? AND dateTime <= ?' % (column, db.table_name), (now - length - 10800, now))
        low, floor = row[0] if row else None, float(P['yscale'][0])
        if low is None or low >= floor:
            return
        bottom, step = next((f, s) for f, s in FLOORS if low >= f or f == 0)
        P['yscale'] = [str(bottom), P['yscale'][1], str(step)]
        P['y_label_spacing'] = '1'
