<?php
// Saratoga WEEWX-plugin info for checking version information
// Version 0.1.1 - 21 May 2021 - initial release
// Version 0.1.2 - 23 Dec 2026 - write to temporary file then rename
// Version 0.1.3 - 29 Dec 2026 - only takes readings that come with this station's secret code
/*
post_clientraw.php

Accept a string via HTTP POST and then save the string as clientraw.txt.

Copyright (C) 2021 Gary Roderick                    gjroderick<at>gmail.com

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with
this program.  If not, see http://www.gnu.org/licenses/.

Version: 0.1.3                                          Date: 29 December 2026

Revision History
  29 December 2026      v0.1.3   Aurora for WeeWX 0.7.0, John Bonzey
      - only takes readings that come with the secret code of this station.
        Setup makes the code by itself. The WeeWX computer sends it along, and
        aurora-settings.php holds a scrambled form of it ('post_key')
      - refuses anything that is far too big for a clientraw.txt
      - new return codes:
        403 - Forbidden if the code is missing or wrong
        413 - Content Too Large
  23 December 2026      v0.1.2
      - write to a temporary file then rename it, so that a web page never
        reads a partly written clientraw.txt
  21 May 2021           v0.1.1   K. True mods
      - added return codes for results:
        200 - OK for proper operation
        400 - Bad Request for malformed POST request (clientraw missing/malformed)
        405 - Method Not Allowed for GET or HEAD requests
        507 - Insufficient Storage if writing clientraw.txt to disk fails
  2 April 2021         v0.1.0
      - initial release


Instructions for use:

1.  Copy this file to an appropriate directory in the web server document tree

2.  Change $cr_file variable if required. Absolute paths with be relative to
    the web server document root, relative paths will be relative to the
    location of this file. The file name can be changed as well but should be
    left as clientraw.txt if using the received file with the Saratoga Weather
    Web Site templates or the Alternative dashboard.
*/

// define our destination path and file name
$cr_file = "./clientraw.txt";
// we are only interested in HTTP POST
if($_SERVER['REQUEST_METHOD'] == 'POST') {
  // get the data, and never more than a little. A real one is about 1,000 bytes
  $data = (string)file_get_contents("php://input", false, null, 0, 20001);
  if(strlen($data) > 20000) {
    header('HTTP/1.0 413 Content Too Large');
    exit('<h1>413 Content Too Large</h1>');
  }
  // only this station's own WeeWX computer knows the code. Without a code in
  // the settings nothing is taken at all
  // (read as text, because a web host may keep an older copy of a PHP file in
  // its cache for a while)
  $set = is_file(__DIR__ . '/aurora-settings.php') ? (string)file_get_contents(__DIR__ . '/aurora-settings.php') : '';
  $key = preg_match('/[\'"]post_key[\'"]\s*=>\s*[\'"]([0-9a-f]{64})[\'"]/', $set, $m) ? $m[1] : '';
  $sent = preg_match('/(?:^|&)token=([0-9a-f]{64})(?:&|$)/D', $data, $m) ? $m[1] : '';
  if(strlen($key) !== 64 or $sent === '' or !hash_equals($key, hash('sha256', $sent))) {
    header('HTTP/1.0 403 Forbidden');
    exit('<h1>403 Forbidden</h1><p>Aurora: not from this station</p>');
  }
  // the data should be urlencoded in key=value pairs, we want the pair whose
  // key=='clientraw'

  // iterate over each of the key=value pairs
  foreach (explode('&', $data) as $chunk) {
    // split the pair into key and value
    $param = explode("=", $chunk);
    // we are interested in the 'clientraw' data
    if (urldecode($param[0]) == 'clientraw' and isset($param[1])) {
      $CRrec = urldecode($param[1]);
      $CRarray = explode(' ',$CRrec);
      // make sure it's a clientraw.txt record we've got
      if(isset($CRarray[0]) and isset($CRarray[177]) and
         $CRarray[0] == '12345' and preg_match('/^!!\S+!!/',$CRarray[177]) ) {
       // save the decoded data to a temporary file then rename it, so that a
       // web page never reads a partly written clientraw.txt
       $tmp_file = $cr_file . '.' . uniqid('', true) . '.tmp';
       $flag = file_put_contents($tmp_file, $CRrec);
       if($flag === strlen($CRrec) and rename($tmp_file, $cr_file)) {
         // we have our data so exit the loop
         header('HTTP/1.0 200 OK');
         exit('<h1>200 OK</h1>');
        } else {
         if(file_exists($tmp_file)) { unlink($tmp_file); }
         header('HTTP/1.0 507 Insufficient Storage');
         exit('<h1>507 Insufficient Storage</h1>');
       }
      }
    }
  }
} else { // GET or HEAD requests are rejected
  header('HTTP/1.0 405 Method Not Allowed');
  exit('<h1>405 Method Not Allowed</h1>');  
}

// oops.. malformed POST request.. let'em know
header('HTTP/1.0 400 Bad Request');
exit('<h1>400 Bad Request</h1>');  

