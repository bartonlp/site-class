<?php
// Track the various thing that happen. Some of this is done via JavaScript while others are by the
// header images and the csstest that is in the .htaccess file as a RewirteRule.
// NOTE: the $_site info is from a mysitemap.json that is where the tracker.php
// is located (or a directory above it) not necessarily from the mysitemap.json.

/* New errno values:
   These all have these error codes plus the $e->getCode().
   It looks like: <below code>: $e->getCode().
   -100 = ID is not numeric: $id
   -102 = Insert to tracker failed
   -103 = NO ID: No tracker logic triggered
   -104 = HAS ID: No tracker logic triggered
   -105 = tracker: NO RECORD for id=$id, type=$msg
*/

define("TRACKER_VERSION", "7.3.0");

$_site = require_once getenv("SITELOADNAME");

// START OF IMAGE and CSSTEST FUNCTIONS. These are NOT javascript but rather use $_GET.
// NOTE: The image functions are GET calls from the original php file.
//       THESE ARE NOT DONE BY tracker.js!

// IMPORTANT *************************
// $_GET['mysitemap'] is the mysitemap.json from the original page not from the tracker
// location. That is, if the original page was https://bartonphillips.com, the mysitemap.json at
// that location is passed as $_GET['mysitemap'], it is NOT from the location of tracker.php. This
// is usually a symlink in https://bartonlp.com/otherpages.
// If you need things like 'trackerImg1' etc. or 'trackerLocation' etc. they must be set in the
// page that call tracker.php.
// When you are using '/var/www/site-class/includes/autoload.php' you will need to add
// 'trackerLocation' and 'trackerLocationJs'. These need to be a URL path either explisit like
// 'https://..." or relative like "./something". You may need to put symlinks in the home directory.
// If you are using the standard /var/www/vendor/bartonlp/site-class/includes/siteload.php, there
// is no need for the 'trackerLocation' and 'trackerLocationJs'.
// That means all of my personal URLs need it but DigitalOcean does not.
// *************************************************************

if(($__VERSION_ONLY ?? false) === true) {
  return TRACKER_VERSION;
}

// ***************************
// Special case for 'csstest'.
// It does not have an ip, agent or page
// and it does not have a 'mysitemap'!

$_SERVER['REMOTE_ADDR'] ??= null; // If I can't find the $ip
$_SERVER['SCRIPT_NAME'] ??= null;

if(($_GET['page'] ?? null) === "csstest") {
  $S = new dbPdo($_site);
  $S->checkPageVersion();

  $msg = strtoupper($_GET['page']);
  $id = $_GET['id'] ?? 'NONE';
  
  if(!is_numeric($id)) {
    $errno = -980;
    $errmsg = 'NO_ID';

    header("Content-Type: text/css");
    echo "/* csstest.css-NO_ID */";

    goaway($S, "tracker.php csstest.css-NO_ID: ip_real={$_SERVER['REMOTE_ADDR']}, errno=$errno, errmsg=$errmsg",
           __LINE__, false);

    // GOAWAYNOW
  }

  $n = $S->sql("select ip, site, page, botAsBits, agent, referer, isJavaScript from $S->masterdb.tracker where id=:id",
              [':id' => $id]
             );

  if($n === 0) {
    goaway($S, "tracker $msg: id=$id, id_real={$_SERVER['REMOTE_ADDR']}", __LINE__, true);
    // GOAWAY
  }

  [$ip, $site, $page, $botAsBits, $agent, $ref, $js] = $S->fetchrow('num');
  
  $js |= TRACKER_CSS;
  $botAsBits |= BOTS_COUNTED;

  $S->sql("update $S->masterdb.tracker set isJavaScript=:js, ".
          "botAsBits=botAsBits|:botAsBits, ".
          "referer=:ref, count=count+1 where id=:id",
          [
           ':js' => $js,
           ':botAsBits' => $botAsBits,
           ':ref' => $ref,
           ':id' => $id,
          ]
         );

  header("Content-Type: text/css");
  echo "/* csstest.css */";
  exit();
}

// *******************************************************
// This is the rest of the GET for 'normal' and 'noscript'

if($type = ($_GET['page'] ?? null)) {
  $S = new dbPdo($_site);
  $S->checkPageVersion();

  $id = ($_GET['id'] ?? 'NONE');
  $image = ($_GET['image'] ?? 'NONE');
  $msg = strtoupper($type);
  $mysitemap = ($_GET['mysitemap'] ?? null);

  $errno = 0;
  $errmsg = 'undefined';
  $error = null;
  
  if($id === 'NONE' && ($tmp = ($_GET['amp;id'] ?? null)) !== null) {
    $error = "WARMING NOT VALID (id=$tmp)" .
             ", ref=" . ($_SERVER['HTTP_REFERER'] ?? 'NONE') .
             ", method=" . ($_SERVER['REQUEST_METHOD'] ?? 'NONE');

    $id = $tmp ?? "NONE";
  }  

  // If $mysitemap is empty we can't proceed.

  if(empty($mysitemap)) {
    // Do I have an $id?

    $error = $error ? ", $error" : null; // Fix it up.
    
    if(is_numeric($id)) {
      $n = $S->sql("select ip, page, site, agent, botAsBits, isJavaScript from $S->masterdb.tracker where id=:id",
                   [':id' => $id]
                  );

      if($n === 0) {
        goaway($S,
               "tracker.php $msg: NO MATCHING ID{$error}",
               __LINE__,
               false
              );
      }
    } else {
      goaway($S,
             "tracker.php $msg: INVALID ID, id=" . var_export($id, true) . $error,
             __LINE__,
             false
            );
    }

    // We now know that the SELECT returned a matching record.

    [$ip, $page, $site, $agent, $botAsBits, $java] =
      $S->fetchrow('num');

    $botAsBits |= BOTS_NO_MYSITEMAP;
    $java |= TRACKER_BOT;

    $S->sql("UPDATE $S->masterdb.tracker ".
            "SET botAsBits=:bits, isJavaScript=:java ".
            "WHERE id=:id",
            [
             ':bits' => $botAsBits,
             ':java' => $java,
             ':id' => $id,
            ] 
           );

    // Has $error ", $error" or null.
    goaway($S, "tracker.php $msg: " .
           "NO mysitemap.json, method=" . ($_SERVER['REQUEST_METHOD'] ?? 'NONE') .
           ", script=" . ($_SERVER['SCRIPT_FILENAME'] ?? 'NONE') .
           ", uri=" . ($_SERVER['REQUEST_URI'] ?? 'NONE') .
           ", ip_real=" . ($_SERVER['REMOTE_ADDR'] ?? 'NONE') .
           ", referer=" . ($_SERVER['HTTP_REFERER'] ?? 'NONE') .
           ", mysitemap=" . (isset($_GET['mysitemap']) ? 'PRESENT' : 'MISSING') .
           $error,
           __LINE__, false
          );

    // GOAWAYNOW (exit)
  }

  // Validate mysitemap before trying to read it.

  try {
    isMysitemapValid($mysitemap);
  } catch(\InvalidArgumentException $e) {
    goaway($S,
           "tracker.php: Invalid mysitemap=$mysitemap" .
           ", reason=" . $e->getMessage(),
           __LINE__, false);
  }

  // This is from one of my domains so get the mysitemap.json informaton from the passed in
  // $mysitemap. We need to capture the output and put it into $tmp.

  $context = stream_context_create([
                                    'http' => [
                                               'follow_location' => 0,
                                               'timeout' => 10
    ]
    ]);

  $tmp = file_get_contents($mysitemap, false, $context);

  if($tmp === false) {
    throw new \RuntimeException("tracker.php: Cannot read sitemap: $mysitemap, " . __LINE__);
  }

  $_site = json_decode(stripComments($tmp));

  if(json_last_error() !== JSON_ERROR_NONE) {
    throw new \RuntimeException("tracker.php: Invalid JSON in $mysitemap: " .
                                json_last_error_msg() .
                                ", " . __LINE__
                               );
  }

  if(!is_object($_site)) {
    throw new \UnexpectedValueException("tracker.php: Expected a JSON object in $mysitemap, " . __LINE__);
  }

  // *************************************************************************************************
  // Now after all the hoki-pokie we have a valid $_site with information form $mysitemap, the calling
  // sites mysitemap.json
  // *************************************************************************************************  

  $S->noTrack = true; // Don't track or do geo!
  $S->noGeo = true;

  // If the $id is not numeric we can't go on.
  
  if(!is_numeric($id)) {
    $errno = "-100";
    $errmsg = "ID is not numeric: $id";

    // No id, and ip, site, page, and agent are not yet valid. Use $S->...

    goaway($S,
           "GET ID_IS_NOT_NUMERIC: id=$id, ip_real='{$_SERVER['REMOTE_ADDR']}', site=$S->siteName, ".
           "errno=$errno, errmsg=$errmsg, agent=$S->agent", __LINE__, true);
    // GOAWAY (exit)
  }

  // $S values are from the original pages mysitemap.json for every thing exept type 'csstest'..
  
  switch($type) {
    case "normal":
      $or = TRACKER_NORMAL;
      break;
    case "noscript":
      $or = TRACKER_NOSCRIPT;
      break;
    default:
      goaway($S, "GET: Switch Error: ip_real='{$_SERVER['REMOTE_ADDR']}', site=$S->siteName, type=$type", __LINE__, true);
      // GOAWAY (exit) 
  }

  // Get information from tracker.

  $n = $S->sql("select site, ip, page, finger, isJavaScript, agent, botAsBits, difftime ".
               "from $S->masterdb.tracker where id=:id",
               [':id' => $id]
              );
  
  if($n === 0) {
    goaway($S, "TRACKER TEMP GET, NO RECORD: id=$id, ip_real='{$_SERVER['REMOTE_ADDR']}', type=$type", __LINE__, true);
  }

  [$site, $ip, $page, $finger, $js, $agent, $botAsBits, $difftime] = $S->fetchrow('num');

  // I HAVE A VALID 'tracker' RECORD, with $id, $ip, $site, $page, $finger, $js, $agent,
  // $botAsBits, $difftime.
  // The variables, except for $id, may still my be empty if the original values in tracker were not correct.

  $page = basename($page);
  $java = dechex($js);
  $hexBotAsBits = dechex($botAsBits);
  
  $ref = $_SERVER["HTTP_REFERER"] ?? null;

  if(empty($agent) || isBot($agent) || $type == "noscript") { // isBot() from helper-functions()
    $botAsBits |= $S->botAsBits;
    
    if(empty($site)) $site = "NO_SITE";
    if(empty($page)) $page = "NO_PAGE";
    if(empty($agent)) {
      $agent = "NO_AGENT";
      $botAsBits |= BOTS_NOAGENT;
    }

    // Do I expect $difftime to ever be true?
    // This is happening because of a NORMAL or NOSCRIPT. I don't think it should be set yet.

    if($difftime) {
      logInfo("tracker HAS DIFFTIME: ip=$ip, difftime=$difftime", __LINE__);
    } else {
      $botAsBits |= BOTS_COUNTED;
      $js |= $or | TRACKER_BOT;
    }
    
    $hexBotAsBits = dechex($botAsBits);
    $java = dechex($js);

    // At this point we know that either $agent was empty of isBot() is true.
    
    $S->sql("update $S->masterdb.tracker set count=count+1, botAsBits=botAsBits|:botAsBits, ".
            "isJavaScript=isJavaScript|:js, referer=:ref where id=:id",
            [
             ':botAsBits' => $botAsBits,
             ':js' => $js,
             ':ref' => $ref,
             ':id' => $id,
            ]
           );
  } else {
    // $agent is not empty and the $agent is not a BOT and $type is not 'noscript'
    
    $js |= $or; 
    $java = dechex($js);

    $botAsBits |= BOTS_COUNTED; 
    
    $S->sql("update $S->masterdb.tracker " .
            "set count=count+1, botAsBits=botAsBits|:botAsBits, isJavaScript=isJavaScript|:js, referer=:ref ".
            "where id=:id",
            [
             ':botAsBits' => $botAsBits,
             ':js' => $js,
             ':ref' => $ref,
             ':id' => $id,
            ]
           );
  }

  $hexBotAsBits = dechex($botAsBits);
  
  // $S->defaultImage is from the mysitemap.json before anything in the original
  // page has done things to $_site. So NOTHING you do in the original page will affect these $S
  // values!!!
  
  $img = $S->defaultImage ?? SITECLASS_DEFAULT_NAME."/images/blank.png";

  // $type='noscript' has NO $image so it uses the default image above which is normally blank.png.
  // $type='normal' has an $image
  // The type='normal' $image must have http or just a /. Also, trackerLocation must be either an
  // absolute url or a relative url, but NOT a file prefix like /var/www!
  
  if($image) {
    if(str_contains($image, 'http')) { 
      $img = $image; // $image has the full url starting with http (could be https)
    } else {
      $trackerLocation = $S->trackerLocation ?? SITECLASS_DEFAULT_NAME;
      $img = "$trackerLocation$image";
    }
  }

  // If this $img is not existing.
  
  if(!file_exists($img)) {
    header("Content-Type: text/plain");
    exit;
  }

  $imageType = mime_content_type($img);

  $imgFinal = file_get_contents($img);

  if($imgFinal === false) {
    throw new \RuntimeException("tracker.php: Cannot read image: $img");
  }

  header("Content-Type: $imageType");

  echo $imgFinal;
  exit();
}
// END OF GET LOGIC

// DEBUG. This is not from tracker.jr.
// It is used for DEBUG only!

if(($_POST['page'] ?? null) === 'ajaxmsg') {
  $msg = $_POST['msg'] ?? null;
  $id = $_POST['id'] ?? null;
  $ip = $_POST['ip'] ?? null;
  $agent = $_POST['agent'] ?? null;
  $site = $_POST['site'] ?? null;
  $arg1 = $_POST['arg1'] ?? null;
  $arg2 = $_POST['arg2'] ?? null;
  
  if($arg1) {
    $args = ", arg1=$arg1";
  }
  if($arg2) {
    $args .= ", arg2=$arg2";
  }

  echo "AJAXMSG OK";
  exit();
}

// ****************************************************************
// Moved all of the JAVASCRIPT $_POST logic after the $_GET.
// All of the following are the result of a JAVASCRIPT interactionl.
// If this is a POST from tracker.js via ajax,
// get the $_site via a file_get_contents($_POST['mysitemap']).
// See SiteClass::getPageHead(), siteload.php. 
// NOTE: all exits return to tracker.js with 'echo ...'.
// ****************************************************************

if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  // This allow us to keep the tracker.php at bartonlp.com/otherpages with a
  // symlink to vendor/bartonlp/site-class/includes/tracker.php
  // There are two remote sites where I have to do a get_file_contentes(): HP-Envy and RPI.
  // Everything on the server can use require.

  $mysite = $_POST['mysitemap'] ?? null;

  if(!is_string($mysite) || trim($mysite) === '') {
    http_response_code(400);
    throw new \InvalidArgumentException("tracker PRE-POST: Missing mysitemap, ip_real=" .
                                        ($_SERVER['REMOTE_ADDR'] ?? 'unknown') .
                                        ", " . __LINE__
                                       );
  }

  isMysitemapValid($mysite);

  $context = stream_context_create([
                                    'http' => [
                                               'follow_location' => 0,
                                               'timeout' => 10,
                                              ],
                                   ]
                                  );
  $tmp = file_get_contents($mysite, false, $context);

  if($tmp === false) {
    throw new \RuntimeException("tracker.php: Cannot read sitemap: $mysite, " . __LINE__);
  }

  $_site = json_decode(stripComments($tmp));

  if(json_last_error() !== JSON_ERROR_NONE) {
    throw new \RuntimeException("tracker.php: Invalid JSON in $mysite: " .
                                json_last_error_msg() . ", " . __LINE__);
  }

  if(!is_object($_site)) {
    throw new \UnexpectedValueException("tracker.php: Expected a JSON object in $mysite, " . __LINE__);
  }

  $S = new dbPdo($_site);
  $S->checkPageVersion();

  // This is not exit!! We save $S in dbPdo.
  // Now everything will be set to $S.
} 

// $S is now valid!

// 'start' is an ajax call from tracker.js. If JavaScript is enabled we should always do this.

if(($_POST['page'] ?? null) === 'start') {
  $id = $_POST['id'] ?? null;
  $site = $_POST['site'] ?? null;
  $ip = $_POST['ip'] ?? null; // This is the real ip of the program. $S->ip will be the ip of ME.
  $agent = $_POST['agent'] ?? null;
  $thepage = $_POST['thepage'] ?? null;
  $ref = $_POST['referer'] ?? null;

  if(!$id) {
    echo "Start ERROR: NO ID, site=$site, page=$thepage"; // Send to POST.
    throw new \InvalidArgumentException("tracker START1 NO ID: site=$site, page=$thepage, ". __LINE__);
  }

  $n = $S->sql("select hex(botAsBits), isJavaScript, agent from $S->masterdb.tracker where id=:id",
               [':id' => $id]
              );
  if($n === 0) {
    echo "Start ERROR: NO ID, failed id=$id, site=$site, page=$thepage"; // Send to POST
    throw new \InvalidArgumentException("tracker START2: id=$id, ip=$ip, site=$site, page=$thepage, ".
                                        "Select of id=$id failed, " . __LINE__
                                       );
  }

  [$hexBotAsBits, $js, $agent] = $S->fetchrow('num');

  $java = dechex($js);
  $js |= TRACKER_START; 
  $js2 = dechex($js);

  $S->sql("update $S->masterdb.tracker set isJavaScript=:js, referer=:ref, count=count+1 where id=:id",
          [
           ':js' => $js,
           ':ref' => $ref,
           ':id' => $id,
          ]
         );

  echo "Start OK: java=$js";
  exit();
}

// 'load' is an ajax call from tracker.js

if(($_POST['page'] ?? null) === 'load') {
  $id = $_POST['id'] ?? null;
  $site = $_POST['site'] ?? null;
  $ip = $_POST['ip'] ?? null;
  $thepage = $_POST['thepage'] ?? null;
  
  if(!$id) {
    echo "Load ERROR: no id, exiting"; // Send to POST
    throw new \InvalidArgumentException("tracker LOAD NO ID: ip=$ip, site=$site, page=$thepage, " . __LINE__);
  }

  $js = $botAsBits = null;

  $n = $S->sql("select botAsBits, isJavaScript from $S->masterdb.tracker where id=:id",
               [':id' => $id]
              );
  
  if($n > 0) {
    [$botAsBits, $js] = $S->fetchrow('num');
  }

  $java = dechex($js);
  $js |= TRACKER_LOAD;
  $js2 = dechex($js);
  $hexBotAsBits = dechex($botAsBits);
  
  // This should maybe be insert/update?
  $botAsBits |= BOTS_COUNTED;

  $S->sql("update $S->masterdb.tracker ".
          "set botAsBits=botAsBits|:botAsBits, isJavaScript=isJavaScript|:js, count=count+1 ".
          "where id=:id",
          [
           ':botAsBits' => $botAsBits,
           ':js' => $js,
           ':id' => $id,
          ]
         );
  
  echo "Load OK: java=$js";
  exit();
}

// 'timer' is an ajax call from tracker.js
// TIMER. This runs while the page is up.

if(($_POST['page'] ?? null) === 'timer') {
  $id = $_POST['id'] ?? null;
  $site = $_POST['site'] ?? null;
  $ip = $_POST['ip'] ?? null;
  $agent = $_POST['agent'] ?? null;
  $visits = $_POST['visits'] ?? null;
  $thepage = $_POST['thepage'] ?? null;
  $time = $_POST['difftime'] ?? null; // number of seconds.

  if(!$id) {
    echo "Timer ERROR: no id, exiting"; // Send to POST.
    throw new \InvalidArgumentException("tracker TIMER_NOID: ip=$ip,site=$site, difftime=$time, " . __LINE__);
  }

  $n = $S->sql("select botAsBits, isJavaScript, finger, agent, difftime from $S->masterdb.tracker where id=:id",
               [':id' => $id]
              );
  if($n === 0) {
    echo "Timer ERROR: no tracker record";
    throw new \InvalidArgumentException("tracker TIMER: No record for id=$id, site=$site, ".
                                         "page=$thepage, time=$time, " . __LINE__
                                        );
  }

  [$botAsBits, $js, $finger, $agent, $difftime] = $S->fetchrow('num');

  $java = dechex($js);
  $js |= TRACKER_TIMER; // Or in TIMER
  $js2 = dechex($js);

  if(!empty($agent)) {
    if(isBot($agent)) { // From helper-functions().
      $hexBotAsBits = dechex($S->botAsBits);

      echo "Timer ERROR: botAsBits=$hexBotAsBits. This is a BOT, $id, $ip, $site, $thepage"; // Send POST.
    }
  } else {
    // If we no agent.
    echo "Timer ERROR: no agent"; // Send POST.
    throw new \InvalidArgumentException("tracker TIMER_EMPTY_AGENT: id=$id, ip=$ip, site=$site, ".
                                         "page=$thepage, time=$time, difftime=$difftime, ".
                                         "java=$js2, botAsBits=$hexBotAsBits, " . __LINE__
                                        );
  }
  
  $botAsBits = BOTS_COUNTED | ($difftime ? BOTS_HAS_DIFFTIME : 0);

  $S->sql("update $S->masterdb.tracker ".
          "set botAsBits=botAsBits|:botAsBits, ".
          "count=count+1, isJavaScript=:js, endtime=now(), ".
          "difftime=timestampdiff(second, starttime, now()) where id=:id",
          [
           ':botAsBits' => $botAsBits,
           ':js' => $js,
           ':id' => $id,
          ]
         );

  echo "Timer OK: visits: $visits, java=$js2, finger=$finger";
  exit();
}
// *********************************************
// This is the END of the javascript AJAX calls.
// *********************************************

// *****************************************************************************
/**
 * GOAWAY is only used by the GET logic.
 * goaway($S, $msg, $myline=null, $type). 
 * GOAWAYNOW.
 * @param: $S SiteClass. The site class
 * @param: $msg string.  $msg should have a full header plus a message. That is it should have "tracker ...: other info.
 * @param: $myLine int. The line number where this occured. Default is null
 * @param: $type bool. False if $S is from the tracker mysitemap.json,
 *                     true if from callers mysitemap.json. Default to false.
 * @return: does not return it does an exit().
 */
function goaway(dbPdo $S, string $msg, ?int $myline=null, bool $type=false): void {
  // If $type === false do the GOAWAYNON logic.
  // If $type === true do the GOAWAY ligic.
  // The information is from the tracker.php mysitemap.json NOT the site that called this.

  $errno = 0;
  $errmsg = '';
  $id = $_GET['id'] ?? null;
  
  // Here not true can be false or undefined.
  
  if($type !== true) {
    // If it is false!
    
    $errno = -105;
    
    logInfo("tracker.php GOAWAYNOW: error=$errno, $msg, line=$myline");

    // This is the GOAWAYNOW logic.
    // **********************************************************************************
    // logInfo goes directly to echo <<<. It will say "<h1>NOT AUTHORIZED</h1>" and exit.
    // **********************************************************************************
  } else {
    // Here we have a valid mysitemap.json from the caller via $mysitemap.
    
    if(!is_numeric($id)) {
      $errno = "-103";  
      $errmsg = "GOAWAY: NO ID, $msg";
      
      logInfo("tracker no id: ip=$S->ip, site=$S->siteName, ".
              "page=$S->self, $errno, $errmsg, $S->agent, line=$myline");

    } else {
      // If this ID is not in the tracker table, add it with TRACKER_GOAWAY.
      // Here $S->ip etc are from the $mysitemap.

      $trackerGoaway = TRACKER_GOAWAY;
      $botAsBits = BOTS_BOT;

      $S->sql("INSERT INTO $S->masterdb.tracker ".
              "(id, site, ip, agent, botAsBits, isJavaScript, starttime) ".
              "VALUES (:id, :site, :ip, :agent, :botAsBits, :trackerGoaway, NOW()) ".
              "ON DUPLICATE KEY UPDATE ".
              "count=count+1, ".
              "botAsBits=botAsBits|:updateBotAsBits, ".
              "isJavaScript=isJavaScript|:updateTrackerGoaway", 
              [
               ':id'                  => $id,
               ':site'                => $S->siteDomain, // BLP 2026-11-05 - $S->siteName,
               ':ip'                  => $S->ip,
               ':agent'               => $S->agent,
               ':botAsBits'           => $botAsBits,
               ':trackerGoaway'       => $trackerGoaway,
               ':updateBotAsBits'     => $botAsBits,
               ':updateTrackerGoaway' => $trackerGoaway,
              ]
             );
      
      logInfo("tracker.php GOAWAY: id=$id, ip=$S->ip, site=$S->siteName, $errmsg, line=$myline");

      $S->sql("select finger from tracker where id=:id", [':id' => $id]);
      $finger = $S->fetchrow('num')[0] ?? "NONE";
    }

    $req = '';

    foreach($_REQUEST as $k=>$v) {
      $req .= "$k=>$v, ";
    }
    $req = rtrim($req, ', ');
    
    $id = $id ?? "NO_ID";

    // Now try to update the tracker record (if it exists) with TRACKER_GOAWAY.

    try {
      $java = TRACKER_GOAWAY;
      $S->sql("update $S->masterdb.tracker set isJavaScript=isJavaScript|:java where id=:id",
              [':java' => $java, ':id' =>$id]);
    } catch(\Throwable $e) {
      // There may not be a tracker record for this id or id may be empty.

      $errno = $e->getCode();
      $errmsg = $e->getMessage();
      logInfo("tracker.php GOAWAY: No tracker record to update, $errno, $errmsg, line=$myline");
    }
  }

  $S->sqlBadInsert($id);
  
  $version = TRACKER_VERSION;

  echo <<<EOF
<!DOCTYPE html>
<html>
<head>
<title>Go Away</title>
<meta name='robots' content='noindex'>
</head>
<body>
<h1>NOT AUTHORIZED</h1>
<h2>Please Do Not Index</h2>
<p>Please look at the <i>robots.txt</i> or the <i>Sitemap.xml</i> files.</p>
<p>$version</p>
</body>
</html>
EOF;
  exit();
}

header("Location: NotAuthorized.php");
exit();

// This is the end of PHP '?>'  
?>
<h1>Go Away</h1>
