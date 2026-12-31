<?php
// aurora-settings.sample.php - every setting of an Aurora website, explained.
// Copyright (c) 2026 John Bonzey
// Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
// Version 0.7.1   29-Dec-2026
// Revision history
//   0.7.1  29-Dec-2026  has a version up here now; says that the setup writes the real file
//   0.7.0  29-Dec-2026  the secret code of the live readings
//   0.4.0  27-Dec-2026  first version
// The setup (sudo aurora setup) asks its questions and writes aurora-settings.php for you, so you don't have to fill this in.
// For a setting that it does not ask for, make the file own/aurora-own-settings.php. README.md tells how.
// Keep the quotes and the commas. Leave something blank ('') and it is not shown on the website at all.
// This file never shows anything to visitors. No passwords belong in it.
// Updates never change this file.
return [
    // ---- the station ----
    'name'         => '',                    // the big name at the top, for example 'Maple Hill Weather'
    'place'        => '',                    // the line under it. Blank = town and state
    'motto'        => '',                    // a third, small line. Blank = none
    'address'      => '',                    // the website's address, for example 'https://www.example.com'
    'banner_photo' => '',                    // a picture for the top right, for example 'my-photo.jpg'. Blank = plain banner
    'banner_photo_words' => '',              // what the picture shows, for people who can't see it

    // ---- where it is ----
    'town'         => '',                    // for example 'Springfield'
    'state'        => '',                    // two letters, for example 'IL'
    'latitude'     => 0,                     // for example 39.80. Visitors only ever get a rounded location, within about a mile
    'longitude'    => 0,                     // for example -89.64. West is a minus number
    'elevation_ft' => null,                  // feet above sea level. null = not shown
    'timezone'     => 'America/Chicago',     // America/New_York, America/Chicago, America/Denver, America/Phoenix, America/Los_Angeles, America/Anchorage, Pacific/Honolulu

    // ---- what is nearby ----
    'airport'      => '',                    // nearest airport that reports weather, four letters, for example 'KSPI'. Gives the words for the sky
    'radar'        => '',                    // nearest National Weather Service radar, four letters, for example 'KILX'. The backup when the moving map is down
    'radar_name'   => '',                    // its name, for example 'Lincoln, Illinois'
    'satellite'    => '',                    // satellite picture: ne, se, cgl (Great Lakes), umv (Upper Mississippi), smv (Lower Mississippi), sp (Southern Plains),
                                             // nr (Northern Rockies), sr (Southern Rockies), pnw (Northwest), psw (Southwest), ak (Alaska), hi (Hawaii). Blank = whole country only
    'other_places' => [],                    // more towns for the Forecast page, US only, for example ['Chicago, IL' => '41.88,-87.63']. None = no menu

    // ---- live readings ----
    'post_key'     => '',                    // made by the setup: a scrambled form of the secret code that the WeeWX computer sends along. Without it no live readings are taken

    // ---- webcam ----
    'webcam'       => '',                    // the newest picture, for example 'webcam/latest.jpg' or a full https address. Blank = no webcam anywhere on the site
    'webcam_video' => '',                    // a time lapse video (.mp4). Blank = none
    'webcam_words' => '',                    // a line under the picture, for example 'Looking west over the lake'

    // ---- snow ----
    'snow'         => false,                 // made by the setup: 'auto' = the official station, 'hand' = you type it in on snow-input.php, false = no snow, only in the forecast
    'snow_from'    => '',                    // where it is measured, for example 'Springfield Airport'
    'snow_depth'   => [],                    // on trial, off: the deepest snow on the ground of each winter, on the Records page. One or two stations of the Climate Centers (ACIS), the best one first, for example ['123456' => 'Springfield']

    // ---- the Station page. Whatever is blank has no button there ----
    'airports'     => [],                    // airports for Airport Weather in the More menu, for example ['KSPI' => 'Springfield, IL', 'KPIA' => 'Peoria, IL']. None = the nearest one above
    'buoys'        => [],                    // ocean and Great Lakes buoys, in the More menu, for example ['45007' => 'South Lake Michigan']
    'buoy_title'   => 'Ocean Buoys',         // the name of that page. The setup finds the buoys and draws the map by itself; your own list here comes before that
    'madis_id'     => '',                    // your CWOP or MADIS number, for example 'C1234'. Gives a button to your data quality results
    'about'        => '',                    // a few words about your station. A blank line starts a new paragraph
    'about_more'   => [],                    // more boxes on the About page, for example ['The town' => 'A few words about it']
    'thanks'       => '',                    // people you want to thank
    'contact_form' => '',                    // a contact form page of your own on this website. Blank = no Contact button there

    // ---- extras ----
    'own_pages'    => [],                    // pages of your own that get a line in the More menu, for example ['Garden' => 'garden/']
    'max_gust'     => 120,                   // gusts over this many mph are treated as a mistake
    'tip_link'     => '',                    // a tip jar page. Blank = not shown
    'contact_link' => '',                    // a contact page or 'mailto:...'. Blank = not shown
    'radio_auto'   => true,                  // the closest NOAA Weather Radio station playing on wxradio.org is found by itself. false = no radio, unless you name one below
    'radio_link'   => '',                    // the sound address of a radio of your own choice. It wins over the one that is found
    'radio_words'  => '',                    // a line about that radio. Blank = none
    'radio_name'   => '',                    // for example 'NOAA Weather Radio, Springfield'
];
