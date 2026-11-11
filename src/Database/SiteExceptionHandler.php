<?php
// SiteExceptionHandler Class.
// Handle all exceptions and errors
// Set the namespace the same as in includes/siteload.php
// NOTE: this means that all non namespace item must have a \ prefix!

namespace bartonlp\SiteClass\Database;
use SendGrid\Mail\Mail;

define("EXCEPTION_VERSION", "7.3.0"); // BLP 2026-11-09 - Restore original handler with central logging. 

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
  
  /**
   * init. Initialize my exception handler
   */
  public static function init(): void {
    if(self::$initialized) {
      return;
    }

    self::$initialized = true;

    set_exception_handler([self::class, 'my_exceptionhandler']);
    register_shutdown_function([self::class, 'shutdownHandler']);
  }

  /**
   * Shut Down Handler
   * When the system shuts down, handle any errors outstanding.
   *
   */
  public static function shutdownHandler(): void {
    $error = error_get_last();

    if($error && $error['type'] === E_ERROR) {
      // Handle fatal error gracefully

      error_log("shutdownHandler FATAL:  msg={$error['message']}, file={$error['file']} ,line={$error['line']}");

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
          echo "FATAL ERROR: {$error['message']} in {$error['file']} on line {$error['line']}";
        } else {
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
<h1 class='red'>Fatal Error</h1>
<p>{$error['message']}<br>in {$error['file']} on line {$error['line']}</p>
</div>
EOF;
        }
      }
    }
  }

  /**
   * my_exceptionhandler. Handle exceptions
   * @param: Throwable $e. Exception or Error
   * @return: void
   */
  public static function my_exceptionhandler(\Throwable $e): void {
    if (php_sapi_name() !== 'cli' && ob_get_level() > 0) {
      ob_clean();
    }

    $errorType = $e instanceof \Error
                 ? 'Runtime Error'
                 : ($e instanceof \Exception ? 'Exception' : 'Throwable');

    // Get dbPdo::$lastQuery

    $last = $param = null;

    if(ErrorClass::getNoLastQuery() !== true && class_exists('dbPdo', false)) {
      $last  = dbPdo::$lastQuery ?? null;
      $param = dbPdo::$lastParam ?? null;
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

    $previous = '';
    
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
    
    // Should we send an email?

    if(ErrorClass::getNoEmail() !== true) {
      $s = $GLOBALS["_site"];
      error_log("SENDGRID");
      $email = new Mail();

      $email->setFrom("ErrorMessage@bartonphillips.com");
      $email->setSubject($errorType);
      $email->addTo($s->EMAILADDRESS);

      // Plain text version.
      $email->addContent("text/plain", $error);

      // HTML version.
      $html = nl2br(
                    htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                   );

      $email->addContent("text/html", $html);

      try {
        $apiKey = require "/home/barton/PASSWORDS/sendgrid-api-key";
        $sendgrid = new \SendGrid($apiKey);

        $response = $sendgrid->send($email);

        // Add $resp and use it below. I had in error_log $response->statusCode()
        // instead of response and that caused an error.
      
        if(($resp = $response->statusCode()) > 299) {
          error_log("Exception.class: sendgrid error, $resp, response header: " . print_r($response->headers()));
        }
      } catch(\Throwable $mailEx) {
        error_log("Exception.class: email send failed: " . $mailEx->getMessage());
      }
    }

    // Log the raw error info.
    // This error_log should always stay in!! *****************
    error_log("Exception.class $errorType: $err");
    // ********************************************************

    // Add forwardException
    self::forwardException($e);
    
    // Are we in development mode?
    $nonce = htmlspecialchars(
                              self::$cspNonce,
                              ENT_QUOTES | ENT_SUBSTITUTE,
                              "UTF-8"
                             );
    
    if(ErrorClass::getDevelopment() !== true) {
      // Not in development mod. Minimal error message
      $displayError = <<<EOF
<p>The webmaster has been notified of this error and it should be fixed shortly.
Please try again in a couple of hours.</p>
EOF;
    } elseif(ErrorClass::getNoHtml() === true) {
      // No HTML
      
      $displayError = "$errorType: $err"; // No HTML means /n only
    } else {
      // Yes send full HTML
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
<h1>$errorType</h1>
<pre>
$error
</pre>
</div>
EOF;
    }

    // Should we output this message to the screen?
    
    if(ErrorClass::getNoOutput() !== true) {
      // Yes, output it.
      
      //************************
      // Don't remove this echo
      if(php_sapi_name() === 'cli') {
        $displayError = $err; // without all the html
      }
      echo $displayError; // on CLI this outputs to the console, on apache it goes to the client screen.
      //***********************
    }
    return;
  }

  /**
   * Forward Exception
   *
   */
  public static function forwardException(\Throwable $e): void {
    $message = sprintf(
                       "Uncaught %s: %s in %s:%d\nStack trace:\n%s",
                       get_class($e),
                       $e->getMessage(),
                       $e->getFile(),
                       $e->getLine(),
                       $e->getTraceAsString()
                      );
    // DigitalOcean: write the exception locally with context.
    if(is_file('/home/barton/php-logs/CENTRAL_SERVER')) {
      $computer = gethostname() ?: 'unknown';
      $site = $_SERVER['HTTP_HOST'] ?? 'CLI';
      $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
      $xip = $_SERVER['SERVER_ADDR'] ?? 'CLI';
      $page = $_SERVER['REQUEST_URI'] ?? 'CLI';

      error_log(
                "[ERROR] [$computer] [$site] " .
                "ip=$ip, xip=$xip, page=$page, $message"
               );
      return;
    }

    // Forward the exception from HP-Envy, Rpi, Spin or Aspine.
    if(!sendCentralLog('error', $message, $e->getFile(), $e->getLine())) {
      error_log("CENTRAL ERROR DELIVERY FAILED: " . $e->getMessage());
    }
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
}
