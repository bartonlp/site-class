<?php
// This is receive-log.php
// It writes to /home/barton/php-logs/{PHP_ERRORS.log,PHP_WARNINGS.log}
// receive-log.php will be in all of my home systems. It will be in SiteClass and it will use
// https://bartonlp.com/otherpages/receive-log.php. It is used with curl with SiteClass.
// THIS WILL NOT RUN ON A NORMAL PAGE as 'GET'.

declare(strict_types=1);

date_default_timezone_set('America/New_York');

$tokenFile = '/home/barton/php-logs/log-token';
$errorFile = '/home/barton/php-logs/PHP_ERRORS.log';
$warningFile = '/home/barton/php-logs/PHP_WARNINGS.log';
$infoFile = '/home/barton/php-logs/PHP_INFO.log';

function finish(int $status, string $message = ''): never {
  http_response_code($status);

  if ($message !== '') {
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
  }

  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  echo '<h1>Method Not Allowed</h1>';
  exit;
}

if (!is_readable($tokenFile)) {
  finish(503, 'Token file unavailable');
}

$expectedToken = trim(file_get_contents($tokenFile));
$receivedToken = $_SERVER['HTTP_X_LOG_TOKEN'] ?? '';

if (
    $expectedToken === '' ||
    !hash_equals($expectedToken, $receivedToken)
) {
  finish(403, 'Invalid token');
}

$input = file_get_contents('php://input');

if ($input === false || strlen($input) > 32768) {
  finish(400, 'Invalid request body');
}

$data = json_decode($input, true);

if (!is_array($data)) {
  finish(400, 'Invalid JSON');
}

$type = strtolower((string) ($data['type'] ?? ''));

$logFile = match($type) {
  'error'   => $errorFile,
  'warning' => $warningFile,
  'info'    => $infoFile,
  default   => null
};

if($logFile === null) {
  finish(400, 'Type must be error, warning or info');
}

$clean = static function (mixed $value, int $length = 8192): string {
  $value = substr((string) $value, 0, $length);
  return str_replace(["\r", "\n"], ' ', $value);
};

$computer = $clean($data['computer'] ?? 'unknown', 100);
$site = $clean($data['site'] ?? 'unknown', 255);
$message = substr((string)($data['message'] ?? ''), 0, 8192);
$message = str_replace("\r\n", "\n", $message);
$message = str_replace("\r", "\n", $message);
$file = $clean($data['file'] ?? 'unknown', 1024);
$line = (int) ($data['line'] ?? 0);
$ip = $clean($data['ip'] ?? 'unknown', 100);
$xip = $clean($data['xip'] ?? 'unknown', 100);
$page = $clean($data['page'] ?? 'unknown', 4096);

$entry = sprintf(
                 "[%s] [%s] [%s] [%s] ip=%s, xip=%s, page=%s, %s in %s on line %d\n",
                 date('d-M-Y H:i:s e'),
                 strtoupper($type),
                 $computer,
                 $site,
                 $ip,
                 $xip,
                 $page,
                 $message,
                 $file,
                 $line
                );

if (file_put_contents(
                      $logFile,
                      $entry,
                      FILE_APPEND | LOCK_EX
                     ) === false)
{
  finish(500, 'Unable to write log');
}

finish(204);
