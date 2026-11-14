<?php
// site-class/includes/traits/UserAgentTools.php

namespace bartonlp\SiteClass\traits;

define("USER_AGENT_TOOLS_VERSION", "7.1.0"); // BLP 2026-11-03 - Change isMe to realip from ip

trait UserAgentTools {
  /*
   * isMyIp. Verify if an arbitrary IP address belongs to Me.
   * @param: string $ip.
   * @return: bool.
   * if $this->isMeFalse is true returns false always.
   * if $ip is not in the $this->myIp array returns false.
   * else true.
   * @side-effect: can set $this->botAsBits.
   */
  public function isMyIp(string $ip): bool {
    if ($this->isMeFalse === true) {
      $this->botAsBits |= BOTS_ISMEFALSE;
      return false;
    }
    
    return in_array($ip, $this->myIp ?? [], true);
  }

  /*
   * isMe. Verify if $this->realip belongs to ME.
   * @param: none.
   * @return: bool.
   * calls $this->isMyIp($this->realip or blank.
   */
  public function isMe(): bool {
    return $this->isMyIp($this->realip ?? '');
  }

  /**
   * Set Site Cookie
   *
   * @param: string $cookie
   * @param: string $value
   * @param: int $expire
   * @param: string $path Defaults to '/'.
   * @param: string $thedomain Defaults to null.
   * @return bool true if OK else false.
   */
  public function setSiteCookie(string $cookie, string $value, int $expire, string $path="/", ?string $thedomain=null,
                                bool $secure=true, bool $httponly=false, string $samesite='Lax'):bool
  {
    $ref = $thedomain ?? "." . $this->siteDomain; // BLP 2021-10-16 -- added dot back to ref.
    
    $options =  array(
                      'expires' => $expire,
                      'path' => $path,
                      'domain' => $ref, // (defaults to $this->siteDomain with leading period.
                      'secure' => $secure,
                      'httponly' => $httponly,    // If true javascript can't be used (defaults to false.
                      'samesite' => $samesite    // None || Lax  || Strict (defaults to Lax)
                     );

    if(!setcookie($cookie, $value, $options)) {
      error_log("UserAgentTools setSiteCookie: failed, site=$this->siteName, page=$this->self, line=". __LINE__);
      return false;
    }

    return true;
  }

  /**
   * getIp()
   * Get the ip address
   * @return int ip address
   */
  public function getIp():string {
    return $this->realip;
  }
}
