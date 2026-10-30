<?php
// Beacon from tracker.js

define("BEACON_VERSION", "7.1.2"); 

// When loaded by whatisloaded.php, return only the version.
if(!empty($__VERSION_ONLY)) {
    return BEACON_VERSION;
}

// The normal beacon starts here.

$_site = require_once getenv("SITELOADNAME");

$S = new dbPdo($_site);
$S->checkPageVersion();
// Don't track or do geo!

$S->noTrack = true;
$S->noGeo = true;

// If you want the version defined ONLY and no other information.
// If we have $__VERSION_ONLY, then just return the version info.

if(($__VERSION_ONLY ?? null) === true) {
  return BEACON_VERSION;
}

$DEBUG_HERE = false;
$DEBUG_ISABOT = false;
$DEBUG_IPS = false;

// The input comes via php as json data not $_GET or $_POST

$data = file_get_contents('php://input');

$data = json_decode($data, true);

$id        = $data['id']        ?? '';
$type      = $data['type']      ?? '';
$site      = $data['site']      ?? ($_SERVER['HTTP_HOST'] ?? 'unknown');
$ip        = $data['ip']        ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$agent     = $data['agent']     ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
$thepage   = $data['thepage']   ?? '';
$state     = $data['state']     ?? '';
$prevState = $data['prevState'] ?? '';

$S->isMeFalse = $data['isMeFalse'] ?? false;

$msg = strtoupper($type); // This is the type in upper case, like PAGEHIDE.

// If we do not have an $id thiss an error.

if(!is_numeric($id)) {
  if(!$msg) {
    $errmsg = "ID_NOT_NUMERIC";
    $errno = -200;
  }
  
  $S->sql("
insert into $S->masterdb.badplayer (ip, site, page, type, errno, errmsg, agent, created, lasttime)
values('$S->ip', '$site', '$S->self', '{$msg}_BEACON_GOAWAY', '$errno', '$errmsg', '$S->agent', now(), now())");

  $ip_real = $_SERVER['REMOTE_ADDR'];
  logInfo("beacon GO_AWAY NO_ID: id=$id, ip_real=$ip_real, ip=$ip, site=$site, page=$thepage, ".
          "type=$type, state=$state, prevstate=$prevState, agent=$agent", __LINE__);
  
  exit();
}

// Now get botAsBits and isJavaScrip etc. from the tracker table.

if($S->sql("select botAsBits, isJavaScript, difftime, finger from $S->masterdb.tracker where id=$id")) {
  [$botAsBits, $js, $difftime, $finger] = $S->fetchrow('num'); 
} else {
  $botAsBits ??= null;
  logInfo("beacon: NO record for $id, botAsBits=$botAsBits, js=$js, difftime=$difftime, finger=$finger", __LINE__);
}

switch($type) {
  case "pagehide":
    $beacon =  BEACON_PAGEHIDE;
    $botAsBits |= BOTS_PAGEHIDE;
    break;
  case "beforeunload":
    $beacon =  BEACON_BEFOREUNLOAD;
    $botAsBits |= BOTS_BEFOREUNLOAD;
    break;
  case "visibilitychange":
    $beacon =  BEACON_VISIBILITYCHANGE;
    $botAsBits |= BOTS_VISIBILITYCHANGE;
    break;
  default:
    logInfo("beacon Error: id=$id, ip=$ip, state=$site, page=$thepage, SWITCH_ERROR_{$type}, ".
            "botAsBits=$botAsBits, java=$js, ".
            "-- \$S->ip=$S->ip", __LINE__);
    exit();
}

$jsin = $js;
$java = strtoupper(dechex($js));
$js |= $beacon;
$js2 = strtoupper(dechex($js));

if($DEBUG_IPS && ($ip !== $S->ip)) {
  logInfo("beacon Warning: id=$id, ip=$ip, site=$site, page=$thepage, IP_MISMATCH_{$msg}, ".
          "\$ip != \$S->ip -- \$S->ip=$S->ip, botAsBits=$botAsBits, jsin=$java, jsout=$js2", __LINE__);
}

$botAsBits |= BOTS_COUNTED;

// BLP 2025-02-26 - moved $S->sql below error messages.

$masked = dechex($js & (BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD | BEACON_VISIBILITYCHANGE)); // | BEACON_UNLOAD 

// NOTE: {$msg}{1,2,4} will be PAGEHIDE, BEFOREUNLOAD and VISIBILITYCHANGE

if(!$S->isMyIp($ip) && $DEBUG_HERE) {
  if($type === 'visibilitychange') {
    logInfo("beacon {$msg}2: id=$id, ip=$ip, site=$site, page=$thepage, state=$state, prevState=$prevState, ".
            "botAsBits=$botAsBits, jsin=$java, jsout=$js2, difftime=$difftime", __LINE__);
  } else {
    if(($js & (BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD)) !== 0) {
      logInfo("beacon {$msg}3: id=$id, ip=$ip, site=$site, page=$thepage, state=$state, prevState=$prevState, ".
              "botAsBits=$botAsBits, jsin=$java, jsout=$js2, difftime=$difftime", __LINE__);
    }
  }
}

$botAsBits |= ($difftime ? BOTS_HAS_DIFFTIME : 0);

// Is this a bot without a difftime?

if($agent && $S->isBot($agent) && ($botAsBits & BOTS_HAS_DIFFTIME) === 0) {
  if($DEBUG_ISABOT) logInfo("beacon ISABOT_{$msg}1: id=$id, ip=$ip, state=$site, page=$thepage, state=$state, ".
                            "botAsBits=$botAsBits, jsin=$java, jsout=$js2", __LINE__);

  $botAsBits |= BOTS_BOT;
}

$S->sql("
update $S->masterdb.tracker set botAsBits=botAsBits|$botAsBits, endtime=now(), count=count+1,
difftime=timestampdiff(second, starttime, now()),
isJavaScript='$js' where id=$id");

// Update bots3 table.

$S->updateBots3($ip, $agent, $thepage, $site, $botAsBits);
