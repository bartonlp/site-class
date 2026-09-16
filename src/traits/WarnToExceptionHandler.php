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
   */

  public function warningToExceptionHandler(int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) {
      // Honor the @ operator.
      return true;
    }

    if ($errno === \E_WARNING) {
      $message = sprintf(
          "[%s] %s in %s on line %d\n",
          date("Y-m-d H:i:s"),
          $errstr,
          $errfile,
          $errline
      );

      error_log(
                $message,
                3,
                "/var/www/PHP_WARNINGS.log"
                //"/storage/Dropbox/www/PHP_WARNINGS.log"
      );

      foreach ($this->exceptionTriggers as $fn) {
          if (str_contains($errstr, $fn)) {
              throw new \InvalidArgumentException(
                  "***Error: $errstr, $errfile, $errline"
              );
          }
      }

      // Prevent PHP from also putting it in PHP_ERRORS.log.
      return true;
    }

    return false;
  }
}
