# Credits

**Aurora for WeeWX was designed by John Bonzey** of Auburn, Massachusetts ([auburnweatherlive.com](https://www.auburnweatherlive.com)), **and created by Claude**, the AI from Anthropic. It stands on the work of others:

Every website made with Aurora shows these names too: under More, About this site, and on the phone under More.

- **WeeWX**, by Tom Keffer, Matthew Wall and contributors: collects the station's readings. The two report templates in `weewx/skins/AuroraExtra/NOAA/` are WeeWX's own, unchanged.
- **weewx-saratoga**, written by Gary Roderick and kept up by Ken True (https://github.com/ktrue/weewx-saratoga): makes most of the files these pages read. Aurora includes a changed copy. `weewx/PLUGIN-CHANGES.md` lists its files and the changes. `website/post_clientraw.php` comes from it too, changed so that it only takes readings that come with the secret code of the station, never leaves half a file, and tells that same station how the website is doing.
- **MapLibre GL JS**: draws the moving map. Its license is in `website/aurora-radar/maplibre-LICENSE.txt`.
- **NOAA MRMS** (National Severe Storms Laboratory): the radar pictures.
- **OpenFreeMap**, **OpenMapTiles** and **OpenStreetMap** contributors: the map under the radar.
- **[wxradio.org](https://wxradio.org/)** and its volunteers: the sound of NOAA Weather Radio.
- **Ken True** and **Chappelleweather.com**: the idea of a page with every weather radio station, from their [radio player](https://github.com/ktrue/Weather-radio-player). The code here is new.
- **US Census Bureau** and Mike Bostock's [us-atlas](https://github.com/topojson/us-atlas) (ISC license, in `website/aurora/us-atlas-LICENSE.txt`): the outline of the states on the radio map, and the state lines on the map of the buoys.
- **[GSHHG](https://www.soest.hawaii.edu/pwessel/gshhg/)**, by Paul Wessel and Walter H. F. Smith (GNU Lesser General Public License, version 3 or later): the coast on the map of the buoys, `setup/coast.txt.gz`, cut down to the USA. The borders with Canada and Mexico on it come from **[Natural Earth](https://www.naturalearthdata.com/)** (public domain).
- **National Weather Service** and **NOAA**: forecasts, alerts, the shapes of the counties and forecast zones, the backup radar loop, satellite pictures and the daily extremes for the USA. The daily records it checks those against come from the Regional Climate Centers (ACIS).
- **Regional Climate Centers** (ACIS, https://www.rcc-acis.org/): NOAA's 1991-2020 normals, the snowfall of the official stations, the deepest snow on the ground of each winter, and the list `weewx/bin/user/aurora_snow_depth.txt` that is made from it. Each website names its own stations.
- **[CoCoRaHS](https://www.cocorahs.org/)**, the Community Collaborative Rain, Hail and Snow Network, and its volunteers ([Creative Commons Attribution](https://creativecommons.org/licenses/by/4.0/)): the snow on the ground, snowfall where their volunteer is the snow station or the backup, most of the list `weewx/bin/user/aurora_snow_people.txt`, and part of `aurora_snow_depth.txt`. Aurora shows the town, never the exact place.
- **Spotters of the National Weather Service** and the volunteers of its Cooperative Observer Program: snowfall, the snow of today and the snow on the ground. The reports come through the [Iowa Environmental Mesonet](https://mesonet.agron.iastate.edu/) of Iowa State University.
- **[GeoNames](https://www.geonames.org/)** ([CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)): the list of towns in the setup, `setup/us-towns.txt`, cut down to names and places in the USA. **U.S. Geological Survey**: how high they are.
- **EPA AirNow** and the state and local agencies that measure: the air quality. Each website names its own agency. AirNow asks for credit, for the readings to be shown unchanged, and for them to be called preliminary ([guidelines](https://docs.airnowapi.org/docs/DataUseGuidelines.pdf)).
- **[TEMIS](https://www.temis.nl/)**, the Netherlands: the UV forecast. Copyright © KNMI/ESA; https://www.temis.nl/. Each website asks for it once a day.
- **U.S. Geological Survey**: the earthquakes. **National Data Buoy Center**: the buoys, and the list `setup/buoys.txt` that is made from its pages.
- Fonts: Exo 2 and Red Hat Display, from Google Fonts. Open Sans, on the wind roses and graphs of the plugin; its license (Apache 2.0) is in `weewx/skins/AuroraTags/font/LICENSE.txt`.
