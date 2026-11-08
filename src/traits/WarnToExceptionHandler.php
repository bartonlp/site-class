<?php

namespace bartonlp\SiteClass\traits;

/**
 * Trait: WarningToExceptionHandler
 * Allows selective conversion of PHP warnings to exceptions,
 * based on registered function names that typically emit E_WARNING.
 */
trait WarnToExceptionHandler {
  protected array $exceptionTriggers = [];
  protected bool $handlerRegistered = false;

  /**
   * Register specific function names whose warnings should become exceptions.
   *
   * @param array $functions List of function name substrings to match against warning messages.
   */
  public function registerWarningHandlers(array $functions): void {
    $this->exceptionTriggers = $functions;

    if(!$this->handlerRegistered) {
      set_error_handler([$this, 'warningToExceptionHandler']);
      $this->handlerRegistered = true;
    }
  }

  /**
   * Restore the original PHP error handler.
   */
  public function restoreWarningHandler(): void {
    if($this->handlerRegistered) {
      restore_error_handler();
      $this->handlerRegistered = false;
    }
  }

  /**
   * Internal error handler callback that promotes select warnings to exceptions.
   * This is using /home/barton/php-logs/PHP_WARNINGS.log.
   */
  public function warningToExceptionHandler(
                                            int $errno,
                                            string $errstr,
                                            string $errfile,
                                            int $errline
                                           ): bool {
    if(!(error_reporting() & $errno)) {
      return true;
    }

    if($errno !== E_WARNING && $errno !== E_USER_WARNING) {
      return false;
    }

    $errfile = str_replace('\\', '/', $errfile);

    // **********************************
    /* I can selectivly allow WARNINGS */
    /* These are only for 'tricker.php' and 'beacon.php' or all others.
    /*
    if($this->isSiteClassFile($errfile) && basename($errfile) !== 'tracker.php') {
      return true;
    }
    if($this->isSiteClassFile($errfile) && basename($errfile) !== 'beacon.php') {
      return true;
    }
    // This is all others
    if($this->isSiteClassFile($errfile)) {
      return true;
    }
    */
    
    $protectedUrls = [
                      '~file_get_contents\(https?://(?:www\.)?bartonphillips\.org/test_examples(?=[/?)])~i',
                      '~file_get_contents\(https?://(?:www\.)?bonnieburch\.com/marathon(?=[/?)])~i',
                     ];

    if (str_contains($errstr, '401 Unauthorized')) {
      foreach ($protectedUrls as $pattern) {
        if (preg_match($pattern, $errstr) === 1) {
          $agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
          error_log(
                    "Auth Required: ip_real=" . ($_SERVER['REMOTE_ADDR'] ?? 'CLI') .
                    ", xip=" . ($_SERVER['SERVER_ADDR'] ?? 'CLI') .
                    ", source=$errfile:$errline, agent=$agent, warning=$errstr"
                   );
          return true;
        }
      }
    }

    foreach($this->exceptionTriggers as $fn) {
      if(str_contains($errstr, $fn)) {
        throw new \InvalidArgumentException(
                                            "***Error: $errstr, $errfile, $errline"
                                           );
      }
    }

    // The loop has ended. Log the warning once.
    $centralFile = '/home/barton/php-logs/PHP_WARNINGS.log';
    $computer = \gethostname() ?: 'unknown';
    $site = $_SERVER['HTTP_HOST'] ?? 'CLI';
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $xip = $_SERVER['SERVER_ADDR'] ?? 'CLI';
    $page = $_SERVER['REQUEST_URI'] ?? 'CLI';
    
    $message = sprintf(
                       "[%s] [WARNING] [%s] [%s] ip=%s, xip=%s, page=%s, %s in %s on line %d\n",
                       date("d-M-Y H:i:s e"),
                       $computer,
                       $site,
                       $ip,
                       $xip,
                       $page,
                       $errstr,
                       $errfile,
                       $errline
                      );

    if(is_file('/home/barton/php-logs/CENTRAL_SERVER') &&
       is_writable($centralFile))
    {
      error_log($message, 3, $centralFile);
    } else {
      $sent = $this->sendCentralLog(
                                    'warning',
                                    $errstr,
                                    $errfile,
                                    $errline
                                   );

      if(!$sent) {
        error_log(
                  "CENTRAL WARNING DELIVERY FAILED: " .
                  "$errstr in $errfile on line $errline"
                 );
      }
    }

    return true;
  }

  /**
   * Send Central Log
   * Private sendCentralLog
   */
  private function sendCentralLog(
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
      error_log("Central logging token not readable: $tokenFile");
      return false;
    }

    $token = trim((string) file_get_contents($tokenFile));

    if ($token === '') {
      return false;
    }

    if (PHP_SAPI === 'cli' && $type === 'warning') {
      return true;
    }

    $payload = json_encode([
                            'type'     => $type,
                            'computer' => gethostname() ?: 'unknown',
                            'ip'       => $_SERVER['REMOTE_ADDR'] ?? 'CLI',
                            'xip'      => $_SERVER['SERVER_ADDR'] ?? 'CLI',
                            'site'     => $_SERVER['HTTP_HOST'] ?? 'CLI',
                            'page'     => $_SERVER['REQUEST_URI'] ?? 'CLI',
                            'message'  => $message,
                            'file'     => $file,
                            'line'     => $line
                                        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($payload === false) {
      return false;
    }

    $curl = curl_init(
                      'https://bartonlp.com/otherpages/receive-log.php'
                     );

    if ($curl === false) {
      return false;
    }

    curl_setopt_array($curl, [
                              CURLOPT_POST           => true,
                              CURLOPT_POSTFIELDS     => $payload,
                              CURLOPT_HTTPHEADER     => [
      'Content-Type: application/json',
      'X-Log-Token: ' . $token
      ],
                              CURLOPT_RETURNTRANSFER => true,
                              CURLOPT_CONNECTTIMEOUT => 1,
                              CURLOPT_TIMEOUT        => 2
      ]);

    $result = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);

    curl_close($curl);

    if($result === false || $status !== 204) {
      error_log(
                "sendCentralLog FAILED: " .
                "status=$status, curlError=$curlError, " .
                "response=" . substr((string)$result, 0, 200)
               );
      return false;
    }

    return true;
  }

  /**
   * Is Site Class File
   *
   */
  private function isSiteClassFile(string $errfile): bool {
    $siteClassPaths = [
                       '/vendor/bartonlp/site-class/',
                       '/home/barton/site-class/',
                       '/home/barton/src/',
                       'C:/Apache24/src/'
                      ];

    foreach($siteClassPaths as $path) {
      if(str_contains($errfile, $path)) {
        return true;
      }
    }

    return false;
  }
}
