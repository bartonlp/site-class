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

    // Set the exception handler and the shutdown handler
    
//    set_exception_handler([self::class, 'my_exceptionhandler']);
//    register_shutdown_function([self::class, 'shutdownHandler']);

    // Don't do this ever again.
    
    self::$initialized = true;
  }

  /*
   * handle. When the system shuts down, handle any errors outstanding.
   */
  public static function shutdownHandler(): void {
    $error = error_get_last();
    
    $fatalTypes = [
                   E_ERROR,
                   E_PARSE,
                   E_CORE_ERROR,
                   E_COMPILE_ERROR,
                   E_USER_ERROR,
                   E_RECOVERABLE_ERROR
                  ];

    if($error && in_array($error['type'], $fatalTypes, true)) {
      // Handle fatal error gracefully

      self::logCentralError(
                            "shutdownHandler FATAL: {$error['message']}",
                            $error['file'],
                            $error['line']
                           );

      if(php_sapi_name() === 'cli') {
        // Terminal output
        echo "FATAL ERROR: {$error['message']} in {$error['file']} on line {$error['line']}\n";
      } else {
        // Browser output
        if(!headers_sent()) {
          http_response_code(500);
          header('Content-Type: text/html; charset=utf-8');
        }

        if(ErrorClass::getNoHtml() === true) {
          echo "FATAL ERROR: {$error['message']} in {$error['file']} on line {$error['line']}\n";
        } else {
          $nonce = htmlspecialchars(
                                    self::$cspNonce,
                                    ENT_QUOTES | ENT_SUBSTITUTE,
                                    'UTF-8'
                                   );
          echo <<<EOF
<style nonce='$nonce'>
#fatal-error {
  text-align: center;
  background-color: white;
  border: 1px solid black;
  width: 85%;
  margin: auto auto;
  padding: 10px;
}
.red { color: red; }
</style>
<div id='fatal-error'>
<h1 class='red'>Server Error</h1>
<p>An internal server error occurred. Please try again later.</p>
</div>
EOF;
        }
      }
    }
  }

  /*
   * my_exceptionhandler. Handle exceptions
   * @param: Throwable $e. Exception or Error
   * @return: void
   */
  public static function my_exceptionhandler(\Throwable $e): void {
    $last = null;
    $param = null;
    $stackTrace = '';
    $previous = '';
    $paramStr = '';;
    
    if (php_sapi_name() !== 'cli' && ob_get_level() > 0) {
      ob_clean();
    }

    $errorType = $e instanceof \Error
                 ? 'Runtime Error'
                 : ($e instanceof \Exception ? 'Exception' : 'Throwable');

    // Get dbPdo::$lastQuery

    if(ErrorClass::getNoLastQuery() !== true && class_exists('dbPdo', false)) {
      $last  = dbPdo::$lastQuery ?? null;
      $param = dbPdo::$lastParam ?? null;
    }

    if(self::$siteObject !== null) {
      $S = self::$siteObject;

      // Save the original SQL information.
      $savedQuery = dbPdo::$lastQuery;
      $savedParam = dbPdo::$lastParam;

      try {
        $S->sqlBadInsert();
      } catch(\Throwable $dbEx) {
        error_log("my_exceptionhandler sqlBadInsert failed: " . $dbEx->getMessage());
      } finally {
        // Restore the original SQL information.
        dbPdo::$lastQuery = $savedQuery;
        dbPdo::$lastParam = $savedParam;
      }
    }
    
    // Callback to get the user ID if the callback exists

    $userId = '';

    if(ErrorClass::getNoErrorId() !== true) {
      if(function_exists('ErrorGetId')) {
        $userId = "User: " . \ErrorGetId();
      }

      if(!$userId) {
        // This is the same default userId that ErrorGetId() would return

        $ip    = $_SERVER['REMOTE_ADDR']    ?? 'unknown';
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

        $userId = "ip=$ip, agent=$agent";
      }
    }

    if(ErrorClass::getNoBackTrace() !== true) {
      $stackTrace = self::formatStackTrace($e);
    }

    if($e->getPrevious()) {
      $previous = "\nPrevious: " . $e->getPrevious()->getMessage() . "\n";
    }
                 
    $paramStr = $param ? "lastParam=$param\n" : null;

    $file = $e->getFile();
    $line = $e->getLine();
    $message = $e->getMessage();
    
    $output = sprintf("#0 %s(%s) thrown in %s on line %s\n",
                  get_class($e),
                  $message,
                  $file,
                  $line
                 );

    $error = $output .
             "{$stackTrace}{$previous}lastQuery=$last\n{$paramStr}$userId";

    // $err is for CLI
    
    $err = preg_replace("~\\n~", ", ", $error);
    
    // Should we send an email? Yes if anything except true.

    if(ErrorClass::getNoEmail() !== true) {
      $s = $GLOBALS["_site"];
      logInfo("SENDGRID: SENDGRID", __LINE__);
      $email = new Mail();

      $email->setFrom("ErrorMessage@bartonphillips.com");
      $email->setSubject($errorType);
      $email->addTo($s->EMAILADDRESS);

      $contents = preg_replace(["~\"~", "~\\n~"], ['','<br>'], "$error<br>lastQuery: $last<br>$userId");

      $email->addContent("text/plain", $contents);

      $email->addContent("text/html", $contents);

      $keyFile = PHP_OS_FAMILY === 'Windows'
                 ? 'C:/Apache24/conf/sendgrid-api-key'
                 : '/home/barton/PASSWORDS/sendgrid-api-key';

      if(is_readable($keyFile)) {
        $apiKey = require $keyFile;

        $sendgrid = new \SendGrid($apiKey);

        try {
          $response = $sendgrid->send($email);

          // Add $resp and use it below. I had in error_log $response->statusCode()
          // instead of response and that caused an error.

          if(($resp = $response->statusCode()) > 299) {
            logInfo("Exception.class: sendgrid error, $resp, response header: " .
                    print_r($response->headers()), __LINE__);
          }
        } catch(\Throwable $mailEx) {
          logInfo("Exception.class: email send failed: " . $mailEx->getMessage(), __LINE__);
        }
      } else {
        error_log("SendGrid API key not readable: $keyFile");
      }
    }

    // This central error log must always remain.
    self::logCentralError(
                          "Exception.class $errorType: $err",
                          $file,
                          $line
                         );
    // ******************************************
    
    // Are we in development mode?

    $development = ErrorClass::getDevelopment() === true;
    $noHtml = ErrorClass::getNoHtml() === true;
    $isCli = php_sapi_name() === 'cli';

    if($isCli) {
      // Always show details on the command line.
      $displayError = "$errorType: $err";
    } elseif(!$development) {
      // Production: never show internal error details.
      $displayError = "An internal server error occurred. Please try again later.";

      if(!$noHtml) {
        $displayError = "<center><h1>Server Error</h1><p>$displayError</p></center>";
      }
    } elseif($noHtml) {
      // Development without HTML.
      $displayError = "$errorType: $err";
    } else {
      // Development with HTML.
      $nonce = htmlspecialchars(
                                self::$cspNonce,
                                ENT_QUOTES | ENT_SUBSTITUTE,
                                'UTF-8'
                               );

      $safeError = htmlspecialchars(
                                     $error,
                                     ENT_QUOTES | ENT_SUBSTITUTE,
                                     'UTF-8'
                                    );

      $safeErrorType = htmlspecialchars(
                                         $errorType,
                                         ENT_QUOTES | ENT_SUBSTITUTE,
                                         'UTF-8'
                                        );

      $displayError = <<<EOF
<style nonce='$nonce'>
body { font-family: system-ui, sans-serif; }
.error_message {
  margin: 2em auto;
  padding: 1em;
  max-width: 90vw;
  width: 100%;
  background: #f8f8f8;
  border: 1px solid #ccc;
  border-radius: 8px;
  overflow-x: auto;
}
.error_message h1 {
  text-align: center;
  color: red;
  font-size: 2em;
}
.error_message pre {
  white-space: pre-wrap;
  word-break: break-word;
  font-size: 1.5em;
  color: #333;
}
</style>

<div class="error_message">
<h1>$safeErrorType</h1>
<pre>$safeError</pre>
</div>
EOF;
    }

    // Should we output this message to the screen?

    if(ErrorClass::getNoOutput() !== true) {
      if(!$isCli && !headers_sent()) {
        http_response_code(500);

        header(
          $noHtml
            ? 'Content-Type: text/plain; charset=utf-8'
            : 'Content-Type: text/html; charset=utf-8'
        );
      }

      echo $displayError;
    }

    return;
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
