<?php

if (!defined('ABSPATH')) {
  exit;
}

class KNCC_WP_Rocket {

  public function __construct() {
    add_filter('rocket_cache_dynamic_cookies', array($this, 'add_dynamic_cookie'));
    add_filter('rocket_delay_js_exclusions', array($this, 'delay_js_exclusions'));
    add_filter('rocket_buffer', array($this, 'mark_blocked_scripts'), 2);
    add_filter('rocket_exclude_js', array($this, 'exclude_local_files'));
    add_filter('rocket_minify_excluded_external_js', array($this, 'exclude_external_files'));
    add_filter('rocket_excluded_inline_js_content', array($this, 'exclude_inline_code'));
  }

  /**
   * "Combine JavaScript files" ignores type="text/plain" on a script with a src. WP Rocket leaves a
   * local file alone when its tag has data-no-minify. By this time
   * KNCC_Script_Blocker::block_before_optimizer() has marked every script to hold back.
   *
   * @param string|mixed $html The page.
   * @return string|mixed
   */
  public function mark_blocked_scripts($html) {
    if (!is_string($html)) {
      return $html;
    }
    $marked = preg_replace('/<script\b(?=[^>]*\sdata-kncc-category\s*=)(?![^>]*\sdata-no-minify\b)/i', '<script data-no-minify="1"', $html);
    return is_string($marked) ? $marked : $html;
  }

  /**
   * The same for a local file whose tag is written by the code of a held-back inline script: WP
   * Rocket finds that one too. Compared by path, here the whole path.
   *
   * @param string[]|mixed $exclusions Regular expressions for the path.
   * @return string[]
   */
  public function exclude_local_files($exclusions) {
    $paths = array();
    foreach (KNCC_Script_Blocker::get_held_addresses() as $address) {
      $paths[] = (string) strstr($address, '/');
    }
    return self::add_addresses($exclusions, $paths, true);
  }

  /**
   * External files: data-no-minify does not keep these out of the combined file.
   *
   * @param string[]|mixed $exclusions Addresses: Combine reads them as regular expressions, Minify
   *                                   as plain text.
   * @return string[]
   */
  public function exclude_external_files($exclusions) {
    return self::add_addresses($exclusions, KNCC_Script_Blocker::get_held_addresses());
  }

  /**
   * @param string[]|mixed $exclusions Plain parts of inline code.
   * @return string[]
   */
  public function exclude_inline_code($exclusions) {
    return array_values(array_unique(array_merge(self::to_list($exclusions), KNCC_Script_Blocker::get_own_inline_fragments())));
  }

  /**
   * An ordinary address works both as a regular expression and as plain text. Only one with other
   * characters is quoted: a single invalid expression would switch off WP Rocket's whole list.
   */
  private static function add_addresses($exclusions, $addresses, $whole = false) {
    $exclusions = self::to_list($exclusions);
    foreach ($addresses as $address) {
      $address = (string) strtok((string) $address, '?#');
      if (strlen($address) < 4) {
        continue;
      }
      if (!preg_match('~^[\w./:%&=@,;-]+\z~', $address)) {
        $address = preg_quote($address);
      }
      if ($whole) {
        $address = '^' . $address . '$';
      }
      if (!in_array($address, $exclusions, true)) {
        $exclusions[] = $address;
      }
    }
    return $exclusions;
  }

  /**
   * An empty string must become an empty list: as an entry it would match every script.
   */
  private static function to_list($value) {
    if (is_array($value)) {
      return $value;
    }
    return is_string($value) && $value !== '' ? array($value) : array();
  }

  /**
   * Cache separate versions per consent choice so iframe blocking stays accurate.
   */
  public function add_dynamic_cookie($cookies) {
    if (!is_array($cookies)) {
      $cookies = array();
    }

    if (!in_array('kncc_consent', $cookies, true)) {
      $cookies[] = 'kncc_consent';
    }

    return $cookies;
  }

  /**
   * Prevent WP Rocket Delay JS from rewriting consent-blocked or consent-critical scripts.
   */
  public function delay_js_exclusions($exclusions) {
    if (!is_array($exclusions)) {
      $exclusions = array();
    }

    $patterns = array(
      'google_gtagjs',
      'googlesitekit-consent-mode',
      'google_gtagjs-js-consent-mode',
      'kansleri-cookie-consent',
      'kncc-consent',
      'knccGuard',
      'wp-consent-api',
      'clarity.ms',
      // The order attribution settings and our stand-in for setOrderTracking() must run in place.
      'knccOrderStub',
      'var wc_order_attribution',
      // Meta pixel for WordPress: the held-back code that starts the pixel needs this file first. It
      // only defines functions; nothing is sent before fbq exists.
      'facebook_signal.js',
      'facebookSignalConfig',
    );

    foreach ($patterns as $pattern) {
      if (!in_array($pattern, $exclusions, true)) {
        $exclusions[] = $pattern;
      }
    }

    return $exclusions;
  }
}
