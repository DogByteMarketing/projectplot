<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

/**
 * Minimal HS256 JWT helper for desktop auth (no Composer dependency).
 */
class JWT {

  const TTL_SECONDS = 2592000; // 30 days
  const META_TOKEN_VERSION = '_projectplot_token_ver';

  /**
   * Secret derived from WordPress salts.
   *
   * @return string
   */
  public static function secret() {
    $parts = array(
      defined('AUTH_KEY') ? AUTH_KEY : '',
      defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '',
      defined('LOGGED_IN_KEY') ? LOGGED_IN_KEY : '',
      'projectplot-jwt-v1',
    );
    return hash('sha256', implode('|', $parts), true);
  }

  /**
   * Current token version for a user (bumped on password change).
   *
   * @param int $user_id
   * @return int
   */
  public static function token_version($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
      return 0;
    }
    $ver = (int) get_user_meta($user_id, self::META_TOKEN_VERSION, true);
    return $ver > 0 ? $ver : 1;
  }

  /**
   * Invalidate outstanding JWTs for a user.
   *
   * @param int $user_id
   * @return void
   */
  public static function bump_token_version($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
      return;
    }
    $next = self::token_version($user_id) + 1;
    update_user_meta($user_id, self::META_TOKEN_VERSION, $next);
  }

  /**
   * Base64 URL-safe encode.
   *
   * @param string $data
   * @return string
   */
  private static function b64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
  }

  /**
   * Base64 URL-safe decode.
   *
   * @param string $data
   * @return string|false
   */
  private static function b64url_decode($data) {
    $remainder = strlen($data) % 4;
    if ($remainder) {
      $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/'));
  }

  /**
   * Issue a JWT for a WordPress user.
   *
   * @param int $user_id
   * @return string
   */
  public static function encode($user_id) {
    $user_id = (int) $user_id;
    $now     = time();
    $header  = array('typ' => 'JWT', 'alg' => 'HS256');
    $payload = array(
      'sub' => $user_id,
      'iat' => $now,
      'exp' => $now + self::TTL_SECONDS,
      'iss' => 'projectplot',
      'ver' => self::token_version($user_id),
    );

    $segments = array(
      self::b64url_encode(wp_json_encode($header)),
      self::b64url_encode(wp_json_encode($payload)),
    );
    $signing_input = implode('.', $segments);
    $signature     = hash_hmac('sha256', $signing_input, self::secret(), true);
    $segments[]    = self::b64url_encode($signature);

    return implode('.', $segments);
  }

  /**
   * Decode and validate a JWT. Returns user id or 0.
   *
   * @param string $token
   * @return int
   */
  public static function decode_user_id($token) {
    $token = trim((string) $token);
    if ($token === '' || substr_count($token, '.') !== 2) {
      return 0;
    }

    $parts = explode('.', $token);
    $header_json  = self::b64url_decode($parts[0]);
    $payload_json = self::b64url_decode($parts[1]);
    $signature    = self::b64url_decode($parts[2]);

    if ($header_json === false || $payload_json === false || $signature === false) {
      return 0;
    }

    $header  = json_decode($header_json, true);
    $payload = json_decode($payload_json, true);
    if (!is_array($header) || !is_array($payload)) {
      return 0;
    }
    if (($header['alg'] ?? '') !== 'HS256') {
      return 0;
    }

    $signing_input = $parts[0] . '.' . $parts[1];
    $expected      = hash_hmac('sha256', $signing_input, self::secret(), true);
    if (!hash_equals($expected, $signature)) {
      return 0;
    }

    $exp = isset($payload['exp']) ? (int) $payload['exp'] : 0;
    if ($exp > 0 && time() >= $exp) {
      return 0;
    }

    $user_id = isset($payload['sub']) ? (int) $payload['sub'] : 0;
    if ($user_id <= 0) {
      return 0;
    }

    $claim_ver = isset($payload['ver']) ? (int) $payload['ver'] : 0;
    if ($claim_ver <= 0 || $claim_ver !== self::token_version($user_id)) {
      return 0;
    }

    $user = get_userdata($user_id);
    if (!$user || !user_can($user, 'edit_posts')) {
      return 0;
    }

    return $user_id;
  }
}
