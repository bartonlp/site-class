<?php
// dbPdo.php

namespace bartonlp\SiteClass\Database;
use bartonlp\SiteClass\traits\UserAgentTools;
use bartonlp\SiteClass\traits\WarnToExceptionHandler;
use \PDO;
use \PDOStatement;

define("PDO_CLASS_VERSION", "7.3.0");

require_once(__DIR__ . "/../defines.php");

/**
 * dbPdo. Bottom of the SiteClass framework
 *
 * Wrapper around PHP standard PDO Database Class.
 * Class hierarchy:
 *   SiteClass extend Database,
 *   Database extends dbPdo,
 *   dbPdo extends PDO from PHP 
 * This class can also be used standalone. 
 *
 * @package SiteClass
 * @author Barton Phillips <barton@bartonphillips.com>
 * @link http://www.bartonphillips.com
 * @copyright Copyright (c) 2025, Barton Phillips
 * @license MIT
 * @see https://github.com/bartonlp/site-class My GitHub repository
 */
#[\AllowDynamicProperties]
class dbPdo extends PDO {
  public string $ip = 'unknown';
  public string $xip = 'unknown';
  public string $realip = 'unknown';
  public string $agent = 'unknown';
  public string $requestUri = '';
  public string $self = '';
  public string $database = '';
  public string $cspNonce = '';
  public int $botAsBits = 0;
  public bool $isBot = true;
  protected bool $databaseConnected = false;
  
  public
      $b_inlineScript, $emailAddress,
      $noEmailAddress, $noCopyright, $noAddress,
      $msg, $msg1, $msg2, $ctrmsg, $webServer,
      $nofooter, $nointeraction, $noCssLastId, $trackerImgPhone,
      $trackerImgPhone2, $nojquery, $htmlextra, $preheadcomment,
      $link, $cssLink, $h_extra, $h_script, $h_inlineScript, $css,
      $defaultCss, $meta, $viewport, $charset, $keywords,
      $base, $desc, $canonical, $trackerImg2, $address,
      $b_script, $mainTitle, $title, $LAST_ID, $doSiteClass, $geoLocation,
      $headFile, $bannerFile, $footerFile,
      $siteDomain;
  
  /**
   * The PDOstatement from the last sql query
   *
   * @var PDOStatement $result
   */
  private ?PDOStatement $result = null;

  /**
   * The last query that was executed
   *
   * @var string $lastQuery
   * @var string $lastParam
   */
  static public ?string $lastQuery = null; // for Exception.class.php
  static public ?string $lastParam = null; // same.
  
  private bool $Debug = false; // for debugging only

  // These two are needed on 8.4!!
  public array $myIp = [];
  public array $isMyIp = [];

  private array $defaultSrc = [
                               "'self'",
                              ];
  private array $connectSrc = [
                               "'self'",
                               "https://bartonlp.com/otherpages/",
                               "https://maps.googleapis.com/",
                              ];
  private array $scriptSrc = [
                              "'self'",
                              "https://bartonphillips.com",
                              "https://bartonphillips.net",
                              "https://bartonlp.com",
                              "https://bartonlp.org",
                              "https://jt-lawnservice.com",
                              "https://bonnieburch.com",
                              "https://swam.us",
                              "https://bartonphillips.org",
                              "https://rpi.bartonphillips.org",
                              "https://spin.bartonphillips.org",
                              "https://aspine.bartonphillips.org",
                              "https://hp.bartonphillips.org",
                              "https://code.jquery.com",
                              "https://maps.googleapis.com",
                              "https://maps.gstatic.com",
                              //"'unsafe-eval'",
                             ];
  private array $imgSrc = [
                           "'self'",
                           "data:",
                           "https://bartonphillips.net",
                           "https://web-platforms.sfo2.cdn.digitaloceanspaces.com/WWW/Badge%203.svg",
                          ];
  private array $styleSrc = [
                             "'self'",
                             "https://bartonphillips.net",
                            ];
  private array $frameSrc = [
                             "'self'",
                            ];
  private array $fontSrc = [
                            "'self'",
                            "https://bartonphillips.net",
                           ];
  private array $objectSrc = [
                              "'none'",
                             ];
  private array $baseUri = [
                            "'self'",
                           ];
  private array $formAction = [
                               "'self'",
                              ];
  private array $frameAncestors = [
                                   "'self'",
                                  ];
  private array $cspReportUri = [
                                 "https://bartonlp.com/otherpages/cspreport.php"
                                ];

  /**
   * Whether to display the hit counter widget.
   *
   * If true, the hit count will be shown in the counter widget.
   * @var bool 
   */
  public bool $count = false;

  /**
   * The document type declaration (e.g., `<!DOCTYPE html>`).
   *
   * Starts with a default value unless overridden.
   *
   * @var string
   */
  public string $doctype = "<!DOCTYPE html>";
  
  // other values
  public bool $isMeFalse = false;
  
  use UserAgentTools; // This is a trait for isMe(), isMyIp(), setSiteCookie() and getIp().
                      // Putting it here means these are available to the entire hierarchy.
  use WarnToExceptionHandler; 

  /**
   * Constructor
   *
   * If the dbPdo class is to be run standalone object $s in the constructor
   * must have a dbinfo with host, user, database and optionally port.
   * The password is optional and if not pressent is picked up form my $HOME.
   * As a side effect opens the database, either the sqlite3 or MySql database via PDO
   *
   * @param object $s Has the mysitemap.json info
   * @see https://bartonlp.org/docs/mysitemap.json
   */
  public function __construct(object $s) {
    date_default_timezone_set('America/New_York');

    if(PHP_SAPI !== 'cli') {
      header('Cache-Control: no-cache, must-revalidate');

      header("Accept-CH: Sec-Ch-Ua-Platform, Sec-Ch-Ua-Platform-Version, " .
             "Sec-CH-UA-Full-Version-List, Sec-CH-UA-Arch, Sec-CH-UA-Model");
    }
    
    // We will map these WARNINGS to Exceptions. I may add more latter.
    
    $mapWarnToException = [
                           "preg_match",
                           "preg_replace",
                           "preg_match_all",
                           "preg_split",
                           "fopen",
                           "file_get_contents",
                           "file_put_contents",
                           "unlink",
                           "mkdir",
                           "rmdir",
                           "opendir",
                           "filesize",
                           "stat",
                           "lstat",
                          ];

    // Now register the new mapping.
    
    $this->registerWarningHandlers($mapWarnToException);
    
    // CLI has no REMOTE_ADDR or HTTP_USER_AGENT or REQUEST_URI

    if(PHP_SAPI === 'cli') {
      $s->ip = MY_IP;
      $s->xip = MY_IP;
      $s->realip = MY_IP;
      $s->agent = "CLI_NO_AGENT";
      $s->requestUri = "CLI_NO_REQUEST_URI";
    } else {
      // Web Based

      $s->ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
      $s->xip = $_SERVER['SERVER_ADDR'] ?? 'unknown';
      $s->realip = $s->ip;

      $s->agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
      $s->requestUri = $_SERVER['REQUEST_URI'] ?? '';
    }
    
    $s->self = $s->self ?? htmlentities(
                                        $_SERVER['PHP_SELF'] ?? '',
                                        ENT_QUOTES | ENT_SUBSTITUTE,
                                        'UTF-8'
                                       );

    // Move all of the arguments in $s to $this
    
    foreach($s as $k=>$v) {
      $this->$k = $v; // $this->$key = $value.
    }

    // Add Content Security Policy
    $this->configureCsp($this);
    // ***************************
    
    if(!isset($this->dbinfo)) {
      error_log(__CLASS__ . 
                ": dbinfo has no database, ".
                __LINE__ 
               );
      return; // All done if no database
    }

    if(!in_array($this->dbinfo->engine ?? '', ['mysql', 'sqlite'], true)) {
      throw new \InvalidArgumentException(
                                          __METHOD__ .
                                          ": Invalid or missing database engine, " .
                                          __LINE__
                                         );
    }

    if(empty($this->dbinfo->database)) {
      throw new \InvalidArgumentException(
                                          __METHOD__ .
                                          ": dbinfo missing database name, " .
                                          __LINE__
                                         );
    }

    if($this->dbinfo->engine === "mysql") {
      if(empty($this->dbinfo->host) || empty($this->dbinfo->user)) {
        throw new \InvalidArgumentException(__CLASS__ .
                                            ": dbinfo missing host or user in mysql, ".
                                            __LINE__
                                           );
      }
    }

    $engine = $this->dbinfo->engine;
    $database = $this->dbinfo->database;
    $host = $this->dbinfo->host ?? null;
    $user = $this->dbinfo->user ?? null;
    $password = $this->dbinfo->password ?? null;
    $port = $this->dbinfo->port ?? null;
      
    // $password is almost never present, but it can be under some conditions.
    // If it is not present then get the database password from a safe place.
    
    if($engine === "mysql" && !($password ?? null)) {
      $file = is_file("/home/barton/database-password")
              ? "/home/barton/database-password"
              : (is_file("C:/Apache24/database-password")
                 ? "C:/Apache24/database-password"
                 : null
                );

      if(!$file || !is_readable($file)) {
        throw new \InvalidArgumentException(
                                            __METHOD__ .
                                            ": Missing or unreadable database-password, " .
                                            __LINE__
                                           );
      }
      $password = require $file;

      if(!is_string($password) || $password === '') {
        throw new \InvalidArgumentException(
                                            __METHOD__ .
                                            ": Invalid database password, " .
                                            __LINE__
                                           );
      }
    }

    // I support 'sqlite' and 'mysql'
    // 'sqlite' support is limited!

    if($engine === "sqlite") {
      parent::__construct("$engine:$database");
      $this->databaseConnected = true;

      $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

      // The localtime must be done by sqlite (datetime('now', 'localtime'));
    } else {
      $dsn = "$engine:dbname=$database;host=$host";

      if(!empty($port)) {
        $dsn .= ";port=$port";
      }

      parent::__construct($dsn, $user, $password,
                          [
                           \PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                           \PDO::ATTR_EMULATE_PREPARES => false,
                          ]
                         );      

      $this->databaseConnected = true;

      $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

      $this->sql("set time_zone='America/New_York'");
    }

    // Save the database name.

    $this->database = $database;

    SiteExceptionHandler::setSiteObject($this);

    if($this->Debug === true && $this->realip !== MY_IP)
      logInfo("dbPdo constructor: ip=$this->realip, site=$this->siteName, page=$this->self", __LINE__);
  } // End of constructor.

  /**
   * private configureCsp 
   */
  private function configureCsp(object $site):void {
    $mode = strtolower(
      (string)($site->cspMode ?? "report")
    );

    if(
      PHP_SAPI === "cli" ||
      !in_array($mode, ["report", "enforce"], true)
    ) {
      $this->cspMode = "off";
      return;
    }

    $this->cspMode = $mode;
    $this->makeCspNonce();
    SiteExceptionHandler::setCspNonce(
                                      $this->cspNonce
                                     );
    
    $connectSrc = $this->mergeCspSources(
                                         $this->connectSrc,
                                         $site->cspConnectSrc ?? []
                                        );

    $scriptSrc = $this->mergeCspSources(
                                        $this->scriptSrc,
                                        $site->cspScriptSrc ?? []
                                       );

    $imgSrc = $this->mergeCspSources(
                                     $this->imgSrc,
                                     $site->cspImgSrc ?? []
                                    );
    $styleSrc = $this->mergeCspSources(
                                       $this->styleSrc,
                                       $site->cspStyleSrc ?? []
                                      );
    $frameSrc = $this->mergeCspSources(
                                       $this->frameSrc,
                                       $site->cspFrameSrc ?? []
                                      );
    $fontSrc = $this->mergeCspSources(
                                      $this->fontSrc,
                                      $site->cspFontSrc ?? []
                                     );
    $objectSrc = $this->mergeCspSources(
                                      $this->objectSrc,
                                      $site->cspObjectSrc ?? []
                                     );
    $baseUri = $this->mergeCspSources(
                                      $this->baseUri,
                                      $site->cspBaseUri ?? []
                                     );
    $formAction = $this->mergeCspSources(
                                         $this->formAction,
                                         $site->cspFormAction ?? []
                                        );
    $frameAncestors = $this->mergeCspSources(
                                             $this->frameAncestors,
                                             $site->cspFrameAncestors ?? []
                                            );

    $styleSrc[] = "'nonce-{$this->cspNonce}'";
    $styleSrc = array_values(array_unique($styleSrc));

    $scriptSrc[] = "'nonce-{$this->cspNonce}'";
    $scriptSrc = array_values(array_unique($scriptSrc));

    $reportUri = implode(" ",
                         $site->cspReportUri ?? $this->cspReportUri
                        );
    
    $policy = [
               "default-src " . implode(" ", $this->defaultSrc),
               "connect-src " . implode(" ", $connectSrc),
               "script-src " . implode(" ", $scriptSrc),
               "style-src " . implode(" ", $styleSrc),
               "img-src " . implode(" ", $imgSrc),
               "frame-src " . implode(" ", $frameSrc),
               "font-src " . implode(" ", $fontSrc),
               "object-src " . implode(" ", $objectSrc),
               "base-uri " . implode(" ", $baseUri),
               "form-action " . implode(" ", $formAction),
               "frame-ancestors " . implode(" ", $frameAncestors),
              ];

    if($reportUri !== "") {
      $policy[] = "report-uri $reportUri";
    }

    $headerName = $this->cspMode === "enforce"
                  ? "Content-Security-Policy"
                  : "Content-Security-Policy-Report-Only";

    if(headers_sent($file, $line)) {
      error_log(
                "CSP header could not be sent; output started at $file:$line"
               );

      return;
    }
    
    header($headerName . ": " . implode("; ", $policy));
  }

  /**
   * private mergeCspSources
   */
  private function mergeCspSources(
                                   array $defaults,
                                   mixed $additional
                                  ): array {
    if(!is_array($additional)) {
      $additional = [];
    }

    return array_values(array_unique(array_merge(
      $defaults,
      $additional
                                                )));
  }

  /**
   * makeCspNonce private
   */
  private function makeCspNonce(): string {
    if($this->cspNonce === "") {
      $this->cspNonce = base64_encode(random_bytes(16));
    }

    return $this->cspNonce;
  }
  // *************** End of CSP
  
  /**
   * Create a class from the caller
   *
   * This is a STATIC function.
   * It can be used like this: $db = Database::create($s)
   * where $s is the $this or the $S or $_site.
   *
   * @param object $s like with the constructor.
   * @return static A new static class
   */
  public static function create(object $s): static {
    return new static($s);
  }
    
  /*
   * Get the version of the dbPdo class
   *
   * @return string VERSION of the pdo class.
   */
  public static function getVersion(): string {
    return PDO_CLASS_VERSION;
  }

  /**
   * Execute a Sql statment
   *
   * Execute a single SQL statement with optional prepared parameters.
   * Supports SELECT, INSERT, UPDATE, DELETE (DML), as well as CREATE, DROP, ALTER, TRUNCATE (DDL),
   * and GRANT, REVOKE, SET, USE (DCL). Automatically uses prepare/execute if parameters are supplied.
   *
   * @param string $query  The SQL statement to execute.
   * @param array  $params Optional array of values to bind to the statement (for prepared execution).
   * @return int|bool   - Row count for INSERT, UPDATE, DELETE
   *                    - True for successful DDL/DCL statements
   *                    - Row count for SELECT/SHOW/EXPLAIN (and sets $this->result)
   *                    - 0 for suppressed tracking query failures
   *                    - false only if something unusual occurs
   * @throws Exception  - On SQL preparation or execution failure.
   * @site-effect       - For SELECT/SHOW/EXPLAIN sets $this->result.
   */
  public function sql(string $query, array $params = []): int|bool {
    if(!$this->databaseConnected) {
      throw new \RuntimeException("Database connection not initialized");
    }

    $this->result = null;

    self::$lastQuery = trim(preg_replace('/\s+/', ' ', $query));

    // Protect sensitive SQL parameters in the error logs.

    static $myPasswords = null;

    if($myPasswords === null) {
      $myPasswords = [];

      $passwordDir = PHP_OS_FAMILY === 'Windows'
                     ? "C:/Apache24/PASSWORDS"
                     : "/home/barton/PASSWORDS";

      foreach(glob("$passwordDir/*") ?: [] as $file) {
        if(is_file($file) && is_readable($file)) {
          $password = require $file;

          if(is_string($password) && $password !== '') {
            $myPasswords[] = $password;
          }
        }
      }
    }

    $logParams = $params;

    foreach($logParams as $key => $value) {
      if(preg_match('~password|passwd|token|secret~i', (string)$key) ||
         (is_string($value) &&
          preg_match('~password|passwd|token|secret~i', $value)) ||
         in_array($value, $myPasswords, true)) {
        $logParams[$key] = '[REDACTED]';
      }
    }

    self::$lastParam = json_encode($logParams, JSON_INVALID_UTF8_SUBSTITUTE);

    // Extract the command type (first word in SQL)
    // We want $m[1] as the firt real character.
    
    if(!preg_match("~^\s*(\w+)~", $query, $m)) { // allow multi line queries.
      throw new \InvalidArgumentException(__METHOD__ . ": Invalid SQL query: '$query', " . __LINE__);
    }
    $m = strtolower($m[1]);

    // Prepared execution path

    try {
      $stmt = $this->prepare($query);
      $stmt->execute($params);

      // This array is basically $dml, $ddl and $dcl minus 'select'.
      
      if(in_array($m,
                  ['insert', 'update', 'delete', 'create', 'drop',
                   'alter', 'truncate', 'set', 'grant', 'revoke', 'use',
                  ]
                 )) {
        return in_array($m, ['insert', 'update', 'delete']) ? $stmt->rowCount() : true;
      } else {
        // SELECT, SHOW, DESCRIBE, EXPLAIN, etc. These all return a $result.

        $this->result = $stmt;

        // Row counting logic
        
        if($this->dbinfo->engine === 'mysql') {
          $numrows = $stmt->rowCount();
        } elseif($m === 'select') {
          // If engine is not 'mysql' then it is 'sqlite' as those are the only two databases I
          // support. So use count(*) to get the number of lines.
          
          $last = self::$lastQuery; // Get the query back

          // No remove 'select' the 'from ...' and create 'select count(*) from ...
          
          $last = preg_replace("~^(select) .*? (from .*)$~i", "$1 count(*) $2", $last);
          $countStmt = $this->prepare($last);
          $countStmt->execute($params);
          $numrows = (int)$countStmt->fetchColumn();
        } else {
          $numrows = 0;
        }

        return $numrows;
      }
    } catch(\Throwable $e) {
      $this->checkMysqlTableError($e);

      // Optional targeted debug logic
      if(str_contains($query, "by+lasttime")) {
        logInfo("dbPdo, by+lasttime: ip=$this->realip, site=$this->siteName, ".
                "page=$this->self, agent=$this->agent", __LINE__);
      }

      throw $e;
    }
  }

  /**
   * Does a sql query and returns all rows
   *
   * Dose a query and then fetches all the rows
   * NOTE the $query must be a 'select' that returns a result set. It can't be 'insert', 'delete', etc.
   *
   * @param string $query
   * @param string|null Can be 'num', 'assoc', 'obj' or 'both'. If null then $type='both'
   * @param ?bool $returnarray=null
   *   If param 2 type is null, then $type='both' and $returnarray=param 2.
   * @param array $param=[]
   *
   * @return array
   *   1) if $returnarray is false returns the rows array.
   *   2) if $returnarray is true returns an array('rows'=>$rows, 'numrows'=>$numrows).
   */
  public function queryfetch(
                             string $query,
                             string|bool|null $type=null,
                             ?bool $returnarray=null,
                             array $params=[]
                            ): array {
    if(!preg_match('~^\s*select\b~i', $query)) {
      throw new \InvalidArgumentException(__CLASS__ . ": Query must be a select: $query, " . __LINE__);
    }

    // queryfetch() can be
    // 1) queryfetch($query) only 1 param in which case $type is set to 'both'.
    // 2) queryfetch($query, $type) if $type is a string ('assoc', 'num', 'obj' or 'both')
    // 3) queryfetch($query, $type) if $type is a boolian ($type is set to 'both'
    //    and $returnarray is set to the boolian value of $type.
    // 4) queryfetch($query, $type, $returnarray) no defaults.

    if(is_null($type)) {
      $type = 'both';
    } elseif(is_bool($type) && is_null($returnarray)) {
      $returnarray = $type;
      $type = 'both';
    }  
    
    $numrows = $this->sql($query, $params);
    $rows = [];

    while($row = $this->fetchrow($type)) {
      $rows[] = $row;
    }

    return ($returnarray) ? ['rows'=>$rows, 'numrows'=>$numrows] : $rows;
  }

/**
 * Fetch one row from a PDOStatement.
 *
 * @param PDOStatement|string|null $result
 *   PDOStatement: Use the supplied statement.
 *   String: Use as the fetch type and use $this->result.
 *   Null: Use $this->result.
 *
 * @param string $type Default 'both'.
 *   assoc = associative array
 *   num   = numerical array
 *   obj   = object
 *   both  = numerical and associative array
 *
 * @return object|array|null
 *   Returns null when there are no more rows.
 *
 * @throws \InvalidArgumentException
 *   If the result is null or the type is invalid.
 * @throws \PDOException On database error.
 */
  public function fetchrow(PDOStatement|string|null $result=null,
                           string $type="both"): object|array|null {
    if($result === null) {
      $result = $this->result; // PDOStatement
    } elseif(is_string($result)) {
      $type = $result;
      $result = $this->result;
    }

    if(!$result) {
      throw new \InvalidArgumentException(
                                          __METHOD__ . ", PDOStatement 'result' is null, " . __LINE__
                                         );
    }

    switch($type) {
      case "assoc": // associative array
        $row = $result->fetch(PDO::FETCH_ASSOC);
        break;
      case "num":  // numerical array
        $row = $result->fetch(PDO::FETCH_NUM);
        break;
      case "obj": // object BLP 2021-12-11 -- added
        $row = $result->fetch(PDO::FETCH_OBJ);
        break;
      case "both":
        $row = $result->fetch(PDO::FETCH_BOTH); // This is the default
        break;
      default:
        throw new \InvalidArgumentException(__METHOD__. ", invalid type=$type, ". __LINE__);
    }
    
    if($row === false) $row = null;
    return $row;
  }
  
  /**
   * Get the ID from the last insert
   *
   * WARNING NEVER do multiple inserts with AUTO_INCREMENT without doing this method in between.
   * If we need to do
   * 'insert ... on duplicate key' we better not need the insert id. If we do we should do
   * an insert in a try block and an update in a catch. That way if the insert succeeds we can
   * do the getLastInsertId() after the insert. If the insert fails for a duplicate key we do the
   * update in the catch. And if we need the id we can do a select to get it (somehow).
   * Note if the insert fails because we did a 'insert ignore ...'
   * then last_id is zero and we return zero.
   *
   * @return string|false Last insert ID or false on failure.
   */
  public function getLastInsertId(): string|false {
    return $this->lastInsertId();
  }

  /**
   * Get the last PDOStatement
   *
   * This is the result of the most current query. This can be passed to
   *   fetchrow() as the first parameter.
   *
   * @return PDOStatement
   */
  public function getResult(): PDOStatement {
    return $this->result;
  }

  /**
   * Check Mysql Table Error
   * Protected.
   *
   */
  protected function checkMysqlTableError(\Throwable $e): void {
    if($this->dbinfo->engine !== 'mysql' || !($e instanceof \PDOException)) {
      return;
    }

    $errno = (int)($e->errorInfo[1] ?? 0);

    $tableErrors = [
                    1034 => 'Incorrect key file',
                    1146 => 'Table does not exist',
                    1194 => 'Table is marked as crashed',
                    144  => 'Table is marked as crashed',
                    145  => 'Table was not closed properly',
                    1932 => 'Table does not exist in storage engine',
                   ];

    if(!isset($tableErrors[$errno])) {
      return;
    }

    $msg = "MYSQL TABLE ERROR: errno=$errno, reason={$tableErrors[$errno]}, " .
           "message={$e->getMessage()}";
    
    throw new \InvalidArgumentException(
                                        __CLASS__ . ": $msg " . __LINE__,
                                        $errno,
                                        $e
                                       );
  }

  /*
   * Get the column names for the last sql query.
   *
   * @param: string $prefix. Default null
   * @return: array. The column names in an array.
   */
  public function getColumnNames(string $prefix=null): array {
    if(!$this->result) return [];
    $cols = [];
    for($i = 0; $i < $this->result->columnCount(); $i++) {
      $meta = $this->result->getColumnMeta($i);
      $cols[] = "$prefix{$meta['name']}";
    }
    return $cols;
  }

  /** THIS MAY NOT BE USED
   * Get the column names from the most recient sql select.
   *
   * @param: string $sql The sql statement
   * @param: array $attr
   *    An array ['prefix'=>$prefix, 'hdr'=>$hdr, 'features'=>$features,
   *   'hdrcallback'=>$hdrcallback, 'bodycallback'=>$bodycallback, 'ftrcallback'=>$ftrcallback].
   *   'features' can be a string of attributes for the <table> e.g. "class='myclass' id='myid' border='1'..."
   *   'prefix' if present. $prefix null|string.
   *   'hdr' if present. $hdr null, true, string.
   *   *callback if present. A callback function.
   *   Signitures of callbacks:
   *    hdrcallback(string $col): mixed.
   *    bodycallback(string $con, mixed, $val, array $row): mixed.
   *    ftrcallback(string $col): mixed.
   *
   * @return: string
   *   A fully formed table. If the sql($sql) returns 0 then returns null.
   *   By returning null we can do ?? and something.
   */
  public function maketableFromRows(string $sql, array $attr = null): string|null {
    if(!$this->sql($sql)) return null;

    // Safeguarded options
    $prefix        = $attr['prefix']        ?? '';
    $hdr           = $attr['hdr']           ?? null;
    $ftr           = $attr['ftr']           ?? null;
    $features      = $attr['features']      ?? '';
    $hdrcallback   = $attr['hdrcallback']   ?? null;
    $bodycallback  = $attr['bodycallback']  ?? null;
    $ftrcallback   = $attr['ftrcallback']   ?? null;

    // Collect column names and class names
    $colnames   = [];
    $classnames = [];
    for($i = 0; $i < $this->result->columnCount(); $i++) {
      $meta = $this->result->getColumnMeta($i);
      $colnames[] = $meta['name'];
      $classnames[] = $prefix . $meta['name'];
    }

    // Build header
    if($hdr === true) {
      $hdr = "<thead><tr>";
      foreach($colnames as $col) {
        $val = $hdrcallback ? $hdrcallback($col) : $col;
        $hdr .= "<th>" . htmlspecialchars($val) . "</th>";
      }
      $hdr .= "</tr></thead>\n<tbody>\n";
    } elseif(is_string($hdr)) {
      $hdr = "<thead>$hdr</thead>\n<tbody>\n";
    } else {
      $hdr = "<tbody>\n";
    }

    // Build body
    $lines = '';
    while($row = $this->fetchrow($this->result, 'num')) {
      $lines .= "<tr>";
      foreach($row as $i => $v) {
        $val = $bodycallback ? $bodycallback($colnames[$i], $v, $row) : $v;
        $lines .= "<td class='" . htmlspecialchars($classnames[$i]) . "'>" . htmlspecialchars($val) . "</td>";
      }
      $lines .= "</tr>\n";
    }

    // Build footer
    if($ftr === true) {
      $ftr = "<tfoot><tr>";
      foreach($colnames as $col) {
        $ftr .= "<td></td>"; // or some default cell
      }
      $ftr .= "</tr></tfoot>\n";
    } elseif(is_string($ftr)) {
      $ftr = "<tfoot>$ftr</tfoot>\n";
    } elseif(is_callable($ftrcallback)) {
      $ftr = "<tfoot>" . $ftrcallback($colnames) . "</tfoot>\n";
    } else {
      $ftr = ''; // no footer
    }

    return "<table $features>\n$hdr$lines</tbody>\n$ftr</table>\n";
  }

  /**
   * WebServerApi
   * This can be run in WebServerApi on Rpi, Spin and HP-envy (and anywhere).
   * This is used with the $url that is in the src and is symlinked to
   * https://bartonlp.com/otherpages/Myapi.php.
   *
   * @params string $sql
   * @params ?array $params or empty
   * @return array|int|stdClass
   */
  public function WebServerApi(string $sql, ?array $params=[]): array|int|bool|\stdClass {
    $passwordFile = PHP_OS_FAMILY === 'Windows'
                    ? "C:/Apache24/conf/mysql-api-password"
                    : "/etc/site-class/mysql-api-password";

    if(!is_readable($passwordFile)) {
      throw new \RuntimeException("MySQL API password file not readable");
    }

    $password = file_get_contents($passwordFile);

    if($password === false) {
      throw new \RuntimeException("MySQL API password file read failed");
    }

    $password = trim($password);

    if($password === '') {
      throw new \RuntimeException("MySQL API password is empty");
    }

    $auth = base64_encode("siteclass:$password");

    $payload = $params === null
               ? ['sql'=>$sql]
                        : ['sql'=>$sql, 'params'=>$params];

    $options = [
                'http' => [
                           'method' => 'POST',
                           'header' => "Content-Type: application/json\r\n" .
                                     "Authorization: Basic $auth\r\n",
                           'content' => json_encode($payload, JSON_THROW_ON_ERROR),
                           'timeout' => 10,
                           'follow_location' => 0,
                           'ignore_errors' => true,
                          ],
               ];

    $url = "https://bartonlp.com/otherpages/Myapi.php";

    $response = file_get_contents(
                                  $url,
                                  false,
                                  stream_context_create($options)
                                 );

    if($response === false) {
      throw new \RuntimeException("WebServerApi: Request failed");
    }

    $status = 0;

    $headers = function_exists('http_get_last_response_headers')
               ? http_get_last_response_headers()
               : ($http_response_header ?? []);

    foreach($headers ?? [] as $header) {
      if(preg_match('~^HTTP/\S+\s+(\d{3})~i', $header, $m)) {
        $status = (int)$m[1];
      }
    }

    if($status === 401) {
      throw new \RuntimeException("WebServerApi: Authentication failed");
    }

    if($status === 403) {
      throw new \RuntimeException("WebServerApi: Access forbidden");
    }

    if($status !== 200 && $status !== 500) {
      throw new \RuntimeException("WebServerApi: Unexpected HTTP status $status");
    }

    $result = json_decode($response, flags: JSON_THROW_ON_ERROR);

    if(is_object($result) && isset($result->error)) {
      throw new \RuntimeException("WebServerApi: " . $result->error);
    }

    if($status === 500) {
      throw new \RuntimeException("WebServerApi: Internal server error");
    }

    if(!is_array($result) && !is_int($result) &&
       !is_bool($result) && !($result instanceof \stdClass)) {
      throw new \RuntimeException("WebServerApi: Invalid response type");
    }

    return $result;
  }

  /**
   * Check Page Version
   */
  public function checkPageVersion(): void {
    if(PHP_SAPI === 'cli' ||
       ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
      return;
    }

    header('Cache-Control: no-cache, must-revalidate');

    $version = (string) filemtime($_SERVER['SCRIPT_FILENAME']);

    if(($_GET['v'] ?? '') !== $version) {
      $path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];

      $params = $_GET;
      $params['v'] = $version;

      $url = $path . '?' . http_build_query($params);

      header('Cache-Control: no-store');
      header('Location: ' . $url, true, 302);
      exit;
    }
  }

  /**
   * Sql Bad Insert
   *
   */
  public function sqlBadInsert(int|string|null $id = null, string $reason='NONE'): void {
    $this->sql("insert into $this->masterdb.bad (id, xip, ip, site, page, reason, agent, count, ".
               "method, script, uri, ref, mysitemap, " .
               "created, lasttime) ".
               "values(:id, :xip, :ip, :site, :page, :reason, :agent, :count, ".
               ":method, :script, :uri, :ref, :mysitemap, ".
               "now(), now()) ".
               "on duplicate key update count=count+1, lasttime=now(), ".
               "reason=VALUES(reason), ".
               "id=case when VALUES(id) NOT IN ('', 'NONE') THEN VALUES(id) ".
               "when id='' then VALUES(id) else id end",
               [
                ':id'     => $id ?? 'NONE',
                ':ip'     => $_SERVER['REMOTE_ADDR'] ?? 'NONE',
                ':xip'    => $_SERVER['SERVER_ADDR'] ?? 'NONE',
                ':site'   => $this->siteName ?? 'NONE',
                ':page'   => $_SERVER['PHP_SELF'] ?? 'NONE',
                ':reason' => $reason,
                ':agent'  => $_SERVER['HTTP_USER_AGENT'] ?? 'NONE', 
                ':count'  => 1,
                ':method' => $_SERVER['REQUEST_METHOD'] ?? 'NONE',
                ':script' => $_SERVER['SCRIPT_FILENAME'] ?? 'NONE',
                ':uri'    => $_SERVER['REQUEST_URI'] ?? 'NONE',
                ':ref'    => $_SERVER['HTTP_REFERER'] ?? 'NONE',
                ':mysitemap' => $this->mysitemap ?? 'NONE',
               ]
              );
  }

  /**
   * Bad Request
   *
   */
  public function badRequest(
                             string $reason,
                             int $status = 400,
                             int|string|null $id = null
                            ): never {
    $this->sqlBadInsert($id, $reason);

    logInfo(
            "BAD REQUEST: $reason, ip=$this->realip, ".
            "site=$this->siteName, page=$this->self",
            __LINE__
           );

    http_response_code($status);
    exit("ERROR: $reason");
  }

  /**
   * Magic __toString() returns the actual class name.
   *
   * @return string Class name
   */
  public function __toString(): string {
    return static::class;
  }
}
// End of class

