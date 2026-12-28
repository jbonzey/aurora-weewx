# Credits

**Aurora for WeeWX was designed and created by John Bonzey** of Auburn, Massachusetts ([auburnweatherlive.com](https://www.auburnweatherlive.com)). It stands on the work of others:

Every website made with Aurora shows these names too: on the Station page under About, and on the phone under More.

- **WeeWX**, by Tom Keffer, Matthew Wall and contributors: collects the station's readings. The two report templates in `weewx/skins/Aurora/NOAA/` are WeeWX's own, unchanged.
- **weewx-saratoga**, written by Gary Roderick and kept up by Ken True (https://github.com/ktrue/weewx-saratoga): makes most of the files these pages read. Aurora includes a changed copy. `weewx/PLUGIN-CHANGES.md` lists its files and the changes. `website/post_clientraw.php` comes from it too, with one change: it writes to a temporary file first.
- **MapLibre GL JS**: draws the moving map. Its license is in `website/aurora-radar/maplibre-LICENSE.txt`.
- **NOAA MRMS** (National Severe Storms Laboratory): the radar pictures.
- **OpenFreeMap**, **OpenMapTiles** and **OpenStreetMap** contributors: the map under the radar.
- **[wxradio.org](https://wxradio.org/)** and its volunteers: the sound of NOAA Weather Radio.
- **Ken True** and **Chappelleweather.com**: the idea of a page with every weather radio station, from their [radio player](https://github.com/ktrue/Weather-radio-player). The code here is new.
- **US Census Bureau** and Mike Bostock's [us-atlas](https://github.com/topojson/us-atlas) (ISC license): the outline of the states on the radio map.
- **National Weather Service** and **NOAA**: forecasts, alerts, the shapes of the counties and forecast zones, the backup radar loop, satellite pictures and the daily extremes for the USA. The daily records it checks those against come from the Regional Climate Centers (ACIS).
- **Regional Climate Centers** (ACIS, https://www.rcc-acis.org/): NOAA's 1991-2020 normals. Each website names its own official station.
- **EPA AirNow** and the state and local agencies that measure: the air quality. Each website names its own agency. AirNow asks for credit, for the readings to be shown unchanged, and for them to be called preliminary ([guidelines](https://docs.airnowapi.org/docs/DataUseGuidelines.pdf)).
- **[TEMIS](https://www.temis.nl/uvradiation/)**, the Netherlands: the UV forecast. Its rules for use on many websites are still to be checked.
- **U.S. Geological Survey**: the earthquakes. **National Data Buoy Center**: the buoys.
- Fonts: Exo 2 and Red Hat Display, from Google Fonts.
