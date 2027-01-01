# aurora_images.py - draws the graphs with WeeWX's own program, and gives the reception charts room for a weak signal
# Copyright (c) 2026 John Bonzey
# Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
# Version 0.9.0   01-Jan-2027
# Revision history
#   0.9.0  01-Jan-2027  same as 0.8.9, the number goes along with the release
#   0.8.9  01-Jan-2027  same as 0.8.8, the number goes along with the release
#   0.8.8  31-Dec-2026  same as 0.8.7, the number goes along with the release
#   0.8.7  31-Dec-2026  one short bad moment gets a mark with its number, and no longer flattens the rest of the chart
#   0.8.6  31-Dec-2026  first version
"""
The reception charts go from 95 to 100%, so that a good signal shows small changes. With less than 95% the line would not be on the chart at all, so then the
chart begins lower, with lines at round numbers. In skin.conf such a chart has  stretch_down = true .

One bad moment in three days would make that 0 to 100%, and the small changes could not be seen any more. So up to 3 short dips, each at most 3 records long,
don't count for the bottom of the chart: the line then touches the bottom there, and a red mark with a number says how low it really was.
"""
import logging

import weeplot.utilities
import weewx.imagegenerator
from weeutil.weeutil import to_bool

log = logging.getLogger(__name__)

VERSION = '0.9.0'
FLOORS = ((90, 2), (80, 5), (50, 10), (0, 20))         # the bottom of the chart, and the step between its lines
DIPS, SHORT = 3, 3                                     # so many dips of at most so many records are left out
RED = '#c82020'


def runs(values, floor):
    """[(first, last)] of each stretch below the floor. A record without a number does not end a stretch"""
    out, last = [], None
    for i, v in enumerate(values):
        if v is None:
            continue
        if v < floor:
            if last is not None:
                out[-1][1] = i
            else:
                out.append([i, i])
            last = i
        else:
            last = None
    return out


def bottom_for(values, floor, step):
    """(bottom, step between the lines, the dips that are left out) for this chart"""
    for f, s in ((floor, step),) + FLOORS:
        low = runs(values, f)
        if len(low) <= DIPS and all(sum(v is not None for v in values[a:b + 1]) <= SHORT for a, b in low) or f == 0:
            return f, s, low
    return 0, 20, []


class AuroraImageGenerator(weewx.imagegenerator.ImageGenerator):

    def gen_plot(self, plotgen_ts, plot_options, plot_dict):
        plot = super().gen_plot(plotgen_ts, plot_options, plot_dict)
        if plot and to_bool(plot_options.get('stretch_down', False)):
            try:
                self.stretch(plot)
            except Exception as e:            # then it is drawn as always
                log.debug('aurora_images: %s: %s', type(e).__name__, e)
        return plot

    def stretch(self, plot):
        line = plot.line_list[0]
        x, y = list(line.x), list(line.y)
        floor, top, step = plot.yscale
        bottom, step, dips = bottom_for(y, floor, step)
        marks = []
        for a, b in dips:
            v, i = min((y[i], i) for i in range(a, b + 1) if y[i] is not None)
            marks.append((x[i], v))
            for i in range(a, b + 1):
                y[i] = None if y[i] is None else max(y[i], bottom)
        if bottom != floor:
            plot.y_label_spacing = 1
        plot.setYScaling((bottom, top, step))
        line.y = y
        if marks:
            draw = plot._renderPlotLines

            def with_marks(sdraw):
                draw(sdraw)
                self.mark(plot, sdraw, marks)
            plot._renderPlotLines = with_marks

    @staticmethod
    def mark(plot, sdraw, marks):
        """a small red triangle at the bottom, with the number beside it"""
        font, k = weeplot.utilities.get_font_handle(plot.axis_label_font_path, plot.axis_label_font_size), plot.anti_alias
        right = plot.image_width - plot.rmargin
        for at, v in marks:
            x, y = sdraw.xtranslate(at), sdraw.ytranslate(plot.yscale[0])
            sdraw.draw.polygon([(x - 4 * k, y - 7 * k), (x + 4 * k, y - 7 * k), (x, y)], fill=RED)
            t = '%.0f%%' % v
            w = sdraw.draw.textlength(t, font=font)
            sdraw.draw.text((x + 6 * k if x + 8 * k + w < right else x - 6 * k - w, y - 5 * k - plot.axis_label_font_size), t, fill=RED, font=font)
