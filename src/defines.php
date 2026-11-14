<?php
// Defines for tables.

define("DO_SERVER", "204.48.29.54"); // My server IP address through DigitalOcean ("192.241.132.229" old version) 
define("MY_IP", "195.252.232.86"); // My personal static IP address through MetroNet
define("SITECLASS_DEFAULT_NAME", "https://bartonphillips.net");
define("SITECLASS_OTHERPAGES", "https://bartonlp.com/otherpages");

define("DEFINES_VERSION", "2.1.2defines-pdo"); 

// These are the values for the tracker table.
// These are now used with the table tracker. We have dropped the bots3 table.

define("BOTS_ROBOTS", 1);     // For robots.txt
define("BOTS_SITEMAP", 2);    // For Sitemap.xml
define("BOTS_SITECLASS", 4);  // For is for Database.php but we use SITECLASS 
define("BOTS_ZBOT", 8); 
define("BOTS_GOODBOT", 0x10);
define("BOTS_COUNTED", 0x20); // Was counted in tracker.php or banner.php
define("BOTS_MATCH", 0x40);
define("BOTS_NOAGENT", 0x80);
define("BOTS_VISIBILITYCHANGE", 0x100);
define("BOTS_PAGEHIDE", 0x200); 
define("BOTS_BEFOREUNLOAD", 0x400);
define("BOTS_CRON_CHECKTRACKER", 0x1000);     // checktracker.php
define("BOTS_CRON_CHECKVISIBILITY", 0x2000);  // checkvisability.php
define("BOTS_HAS_DIFFTIME", 0x4000);          // tracker table has non zero difftime
define("BOTS_HAS_FINGER", 0x8000);            // has a finger print.
define("BOTS_NO_MYSITEMAP", 0x10000);         // No mysitemap.json passed to tracker.php or beacon.php etc.
define("BOTS_HAS_INTERACTION", 0x20000);      // has interaction from events like scroll, mousemove, click etc.
define("BOTS_ISMEFALSE", 0x40000);            // used the $this-isMeFalse === true. 
define("BOTS_FORCE", 0x80000);                // used the $this->forceBot === true. 
define("BOTS_BOT", 0x100000);                 // If a bot detected in files other than my class files

// Tracker defines. 

define("TRACKER_ZERO", 0);     // via SiteClass if isMe() is false and isBot is false. 
define("TRACKER_START", 1);    // via javascript but not on an event it is just the first thing java does.
define("TRACKER_LOAD", 2);     // via javascript
define("TRACKER_NORMAL", 4);   // via a GET in header image2 
define("TRACKER_NOSCRIPT", 8); // via a GET in noscript image3

define("BEACON_VISIBILITYCHANGE", 0x10); // via javascript. Just ran out of bits.
define("BEACON_PAGEHIDE", 0x20);         // via javascript
// No 0x40 it is not UNLOAD any more.
define("BEACON_BEFOREUNLOAD", 0x80);     // via javascript

define("TRACKER_TIMER", 0x100);    // via javascript. Recurring every interval via setTimer().
                                   // Increses by 10 seconds for 50 intervals, about 8 min at end.
define("TRACKER_BOT", 0x200);      // via SiteClass if isBot is true
define("TRACKER_CSS", 0x400);      // via .htaccess ReWriteRule. This is a GET.
define("TRACKER_ME", 0x800);       // via SiteClass if isMe() is true.
define("TRACKER_GOTO", 0x1000);    // via webstats.php, webstats.js and bartonlp.com/otherpages/goto.php
define("TRACKER_GOAWAY", 0x2000);  // via tracker if called with no info so GoAway
define("TRACKER_ADDED", 0x4000);   // BLP 2025-03-08 - via checkvischange.php via CRON once an hour
define("TRACKER_CHECKTRACKER", 0x8000); // BLP 2023-10-20 - via checktracker2.php via CRON once every 1/4 hour
define("TRACKER_ROBOTS", 0x10000); 
define("TRACKER_SITEMAP", 0x20000);

define("BEACON_MASK", BEACON_VISIBILITYCHANGE | BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD);

// Array of my servers.

define("MY_HOSTS", [
                    "bartonphillips.com",
                    "bartonphillips.net",
                    "bartonlp.com",
                    "bartonlp.org",
                    "bonnieburch.com",
                    "jt-lawnservice.com",
                    "swam.us"
                   ]);

/*
define("BOTS_ROBOTMAP", [
                         BOTS_ROBOTS => TRACKER_ROBOTS,
                         BOTS_SITEMAP => TRACKER_SITEMAP,
                         BOTS_SITECLASS => TRACKER_BOT,
                         BOTS_ZBOT => null,
                         BOTS_GOODBOT => null,
                         BOTS_NOAGENT => null,
                         BOTS_VISIBILITYCHANGE => BEACON_VISIBILITYCHANGE,
                         BOTS_PAGEHIDE => BEACON_PAGEHIDE,
                         BOTS_BEFOREUNLOAD => BEACON_BEFOREUNLOAD,
                         //BOTS_UNLOAD => BEACON_UNLOAD,
                         BOTS_CRON_CHECKTRACKER => null,
                         BOTS_CRON_CHECKVISIBILITY => null,
                         BOTS_HAS_DIFFTIME => null,
                         BOTS_HAS_FINGER => null,
                         BOTS_ISMEFALSE => null,
                         BOTS_FORCE => null,
                        ]);
*/

