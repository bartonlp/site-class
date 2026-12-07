<?php
// Myapi.php uses with dbPdo.php to become a couple.
// dbPdo::WebServerApi() sends https://bartonlp.com/otherpages/Myapi.php,
// and will couple with DigitalOceans. DigitalOcean uses dbPdo, PDO to use
// $stmt = PDOprepare($query);
// and posilely $stmt->execute($params);
// The DigitalOcean uses a technique to send a POST to this application.
// INSERT, UPDATE, etc. we do just the function and return.
// SELECT, SHOW, etc. we get the PDOStatement and we return 

$DEBUG_MYAPI = false;

$_site = require_once getenv("SITELOADNAME");

// Use the restricted MySQL account for this API.

$passwordFile = "/etc/site-class/siteapi-db-password";

if(!is_readable($passwordFile)) {
  throw new \RuntimeException("Myapi.php: Password file not readable");
}

$password = require $passwordFile;

if(!is_string($password) || $password === '') {
  throw new \RuntimeException("Myapi.php: Invalid database password");
}

$_site->dbinfo->user = "siteapi";
$_site->dbinfo->password = $password;

$db = new dbPdo($_site);
$db->checkPageVersion();

header('Content-Type: application/json'); // Make it application/json.

// --- read JSON input ---
$input = json_decode(file_get_contents('php://input'), true);

// --- basic validation ---
if(!is_array($input)) {
  http_response_code(400);
  error_log("Myapi.php error=invalid from \$input:" . print_r($input, true));
  exit;
}

//error_log("Myapi.php input: " . print_r($input, true));

try {
  $sql = $input['sql'] ?? null;
  $params = $input['params'] ?? [];

  if(!is_string($sql) || trim($sql) === '') {
    throw new \InvalidArgumentException("Myapi.php: Missing SQL");
  }

  if(!is_array($params)) {
    throw new \InvalidArgumentException("Myapi.php: Invalid parameters");
  }

  $result = $db->sql($sql, $params);

  $commands = [
               'insert', 'update', 'delete', 'create',
               'drop', 'alter', 'truncate', 'set',
               'grant', 'revoke', 'use',
              ];

  preg_match('~^\s*(\w+)~', $sql, $m);
  $command = strtolower($m[1] ?? '');

  if(in_array($command, $commands, true)) {
    echo json_encode($result);
    exit;
  }

  $result = [];
  while($tbl = $db->fetchrow('assoc')) {
    $result[] = $tbl;
  }

  if($DEBUG_MYAPI) {
    error_log(
              "Myapi.php SQL=$sql\n" .
              "params=" . print_r($params, true) . "\n" .
              "result=" . print_r($result, true)
             );  
  }
  
  echo json_encode($result);
  exit;
} catch(\Throwable $e) {
  http_response_code(500);
  
  $computer = gethostname() ?: 'unknown';
  $site = $_SERVER['HTTP_HOST'] ?? 'unknown';
  $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
  $xip = $_SERVER['SERVER_ADDR'] ?? 'unknown';
  $page = $_SERVER['REQUEST_URI'] ?? 'unknown';

  error_log("[ERROR] [$computer] [$site] " .
            "ip=$ip, xip=$xip, page=$page, " .
            "Myapi.php ERROR: code=500\n" .
            "{$e->getMessage()}\n" .
            "{$e->getFile()}:{$e->getLine()}");

  echo json_encode(["ok, Myapi.php" => false,
                    "error" => "code=500\n{$e->getMessage()}\n{$e->getFile()}\n{$e->getLine()}",
                   ]);
}
