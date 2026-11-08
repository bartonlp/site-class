<?php
// SiteExceptionHandler Class.
// Handle all exceptions and errors
// Set the namespace the same as in includes/siteload.php
// NOTE: this means that all non namespace item must have a \ prefix!

namespace bartonlp\SiteClass\Database;
use SendGrid\Mail\Mail;

define("EXCEPTION_VERSION", "7.0.2"); // BLP 2026-09-20 - 

class SiteExceptionHandler {
  private static bool $initialized = false;
  private static string $cspNonce = '';

  private static ?dbPdo $siteObject = null;

  public static function setSiteObject(dbPdo $site): void {
    self::$siteObject = $site;
  }

  public static function setCspNonce(string $nonce): void {
    self::$cspNonce = $nonce;
  }
  
  /*
   * init. Initialize my exception handler
   */
  public static function init(): void {
    if(self::$initialized) {
      return;
    }

    // Don't do this ever again.
    
    self::$initialized = true;
  }

  /*
   * formatStackTrace. Do a stack trace
   * @param: Throwable $e.
   * @return: string. The full trace formated.
   */
  private static function formatStackTrace(\Throwable $e): string {
    $trace = $e->getTrace();
    $output = '';

    foreach($trace as $index => $frame) {
      $num = $index + 1;
      $func = $frame['function'] ?? 'unknown_function';
      $class = $frame['class'] ?? '';
      $type = $frame['type'] ?? '';
      $file = $frame['file'] ?? '[internal]';
      $line = $frame['line'] ?? '?';

      $args = '';
      if(!empty($frame['args'])) {
        $argsList = [];
        foreach($frame['args'] as $arg) {
          if(is_object($arg)) {
            $argsList[] = 'Object(' . get_class($arg) . ')';
          } elseif(is_array($arg)) {
            $argsList[] = 'Array(' . count($arg) . ')';
          } elseif(is_string($arg)) {
            $argsList[] = "'" . (strlen($arg) > 20 ? substr($arg, 0, 17) . '...' : $arg) . "'";
          } elseif(is_null($arg)) {
            $argsList[] = 'NULL';
          } elseif(is_bool($arg)) {
            $argsList[] = $arg ? 'true' : 'false';
          } else {
            $argsList[] = (string) $arg;
          }
        }
        $args = implode(', ', $argsList);
      }

      $output .= sprintf("#%d %s%s%s(%s) called at [%s:%s]\n",
                         $num,
                         $class,
                         $type,
                         $func,
                         $args,
                         $file,
                         $line
                        );
    }

    return $output;
  }

  /**
   * logCentralError
   */
  private static function logCentralError(
                                          string $message,
                                          string $file,
                                          int $line
                                         ): void {
    $centralFile = '/home/barton/php-logs/PHP_ERRORS.log';

    $realip = trim(
                   explode(
                           ',',
                           $_SERVER['HTTP_X_FORWARDED_FOR']
                           ?? $_SERVER['REMOTE_ADDR']
                           ?? 'unknown'
                          )[0]
                  );

    // DigitalOcean writes directly.
    
    if (
        is_file('/home/barton/php-logs/CENTRAL_SERVER') &&
        is_writable($centralFile)
       )
    {
      $computer = PHP_SAPI === 'cli'
                  ? (gethostname() ?: 'unknown')
                  : $realip;
      $site = $_SERVER['HTTP_HOST'] ?? (gethostname() ?: 'CLI');
      $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
      $xip = $_SERVER['SERVER_ADDR'] ?? 'CLI';
      $page = $_SERVER['REQUEST_URI'] ??
              ($_SERVER['SCRIPT_FILENAME'] ?? 'CLI');

      $entry = sprintf(
                       "[%s] [ERROR] [%s] [%s] ip=%s, xip=%s,page=%s, %s in %s on line %d\n",
                       date("d-M-Y H:i:s e"),
                       $computer,
                       $site,
                       $ip,
                       $xip,
                       $page,
                       $message,
                       $file,
                       $line
                      );

      error_log($entry, 3, $centralFile);
      return;
    }

    // Spin and RPi send to DigitalOcean.
     
    if (!self::sendCentralLog(
                              'error',
                              $message,
                              $file,
                              $line
                             )) {

      // Preserve it locally if delivery fails.

      error_log(
                "CENTRAL ERROR DELIVERY FAILED: " .
                "$message in $file on line $line"
               );
    }
  }

  /**
   * sendCentralLog
   */
  private static function sendCentralLog(
                                         string $type,
                                         string $message,
                                         string $file,
                                         int $line
                                        ): bool {
    if (!function_exists('curl_init')) {
      return false;
    }

    $tokenFile = PHP_OS_FAMILY === 'Windows'
                 ? 'C:/Apache24/conf/php-log-token'
                 : '/etc/site-class/log-token';

    if (!is_readable($tokenFile)) {
      return false;
    }

    $token = trim((string) file_get_contents($tokenFile));

    if ($token === '') {
      return false;
    }

    $realip = trim(
                   explode(
                           ',',
                           $_SERVER['HTTP_X_FORWARDED_FOR']
                           ?? $_SERVER['REMOTE_ADDR']
                           ?? 'unknown'
                          )[0]
                  );

    $payload = json_encode([
                            'type'     => $type,
                            'computer' => $realip,
                            'site'     => $_SERVER['HTTP_HOST'] ?? 'CLI',
                            'ip'       => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'xip'      => $_SERVER['SERVER_ADDR'] ?? 'unknown',
                            'page'     => $_SERVER['REQUEST_URI'] ?? 'unknown',
                            'message'  => $message,
                            'file'     => $file,
                            'line'     => $line
                                        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($payload === false) {
      return false;
    }

    $curl = curl_init('https://bartonlp.com/otherpages/receive-log.php');

    if ($curl === false) {
      return false;
    }

    curl_setopt_array($curl, [
                              CURLOPT_POST           => true,
                              CURLOPT_POSTFIELDS     => $payload,
                              CURLOPT_HTTPHEADER     =>
        [
         'Content-Type: application/json',
         'X-Log-Token: ' . $token
        ],
                              CURLOPT_RETURNTRANSFER => true,
                              CURLOPT_CONNECTTIMEOUT => 1,
                              CURLOPT_TIMEOUT        => 2
      ]);

    $result = curl_exec($curl);
    $status = curl_getinfo(
                           $curl,
                           CURLINFO_RESPONSE_CODE
                          );
    curl_close($curl);
    
    return $result !== false && $status === 204;
  }
}
