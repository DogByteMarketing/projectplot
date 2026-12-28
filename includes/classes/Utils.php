<?php

namespace DogByteMarketing\ProjectPlot;

if (!defined('ABSPATH')) exit;

class Utils {

  /**
   * Get projectplot options
   *
   * @return array $options The project management options
   */
  public static function get_options() {
    $options = get_option('projectplot_settings_dogbytemarketing');

    return $options;
  }
  
  /**
   * Get projectplot option from options array
   *
   * @param  string $section The section to retrieve from the options
   * @param  string $option  The option to retrieve from the section
   * @return mixed  $option  The retrieved option value
   */
  public static function get_option($section, $option) {
    $options = self::get_options();
    $option  = isset($options[$section][$option]) ? $options[$section][$option] : '';

    return $option;
  }
  
  /**
   * Update an option (top-level key).
   *
   * @param  string $option The option name
   * @param  mixed  $value  The option value
   * @return void
   */
  public static function update_option($option, $value) {
    $options          = self::get_options();
    if (!is_array($options)) {
      $options = array();
    }
    $options[$option] = $value;

    update_option('projectplot_settings_dogbytemarketing', $options);
  }

  /**
   * Update a nested section option.
   *
   * @param string $section Section key (e.g. general).
   * @param string $option  Option key within the section.
   * @param mixed  $value   Value to store.
   * @return void
   */
  public static function update_section_option($section, $option, $value) {
    $options = self::get_options();
    if (!is_array($options)) {
      $options = array();
    }
    if (!isset($options[$section]) || !is_array($options[$section])) {
      $options[$section] = array();
    }
    $options[$section][$option] = $value;
    update_option('projectplot_settings_dogbytemarketing', $options);
  }

  /**
   * Replace the full settings array after sanitization.
   *
   * @param array $options Full options payload.
   * @return void
   */
  public static function update_options($options) {
    update_option('projectplot_settings_dogbytemarketing', is_array($options) ? $options : array());
  }

  /**
   * Normalized settings payload for REST / UI.
   *
   * Site-wide general options plus the current user's shortcuts.
   *
   * @param int $user_id User id for shortcuts (0 = current user).
   * @return array
   */
  public static function get_settings_payload($user_id = 0) {
    return self::get_settings_payload_for_user($user_id);
  }

  /**
   * Settings payload for a specific user (shortcuts are per-user).
   *
   * @param int $user_id User id (0 = current user).
   * @return array
   */
  public static function get_settings_payload_for_user($user_id = 0) {
    $user_id = (int) $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    $general = array(
        'enabled'          => (bool) self::get_option('general', 'enabled'),
        'debug'            => (bool) self::get_option('general', 'debug'),
        'admin_bar_tasks'  => self::shows_admin_bar_tasks($user_id),
        'api_enabled'      => self::is_api_enabled(),
        'remember_session' => self::is_remember_session($user_id),
    );
    if (user_can($user_id, 'manage_options')) {
      $general['api_token'] = (string) self::get_option('general', 'api_token');
    }
    return array(
      'general' => $general,
      'shortcuts' => array(
        'new_task' => self::get_user_shortcut_new_task($user_id),
      ),
    );
  }

  /**
   * Whether ProjectPlot is turned on for this site.
   *
   * Missing values stay on so existing sites keep working.
   *
   * @return bool
   */
  public static function is_plugin_enabled() {
    $value = self::get_option('general', 'enabled');
    if ($value === '' || $value === null) {
      return true;
    }

    return $value === true || $value === 1 || $value === '1';
  }

  /**
   * Whether outside apps may use the ProjectPlot API.
   *
   * Missing values stay on so existing sites keep working.
   * wp-admin cookie requests are not affected.
   *
   * @return bool
   */
  public static function is_api_enabled() {
    $value = self::get_option('general', 'api_enabled');
    if ($value === '' || $value === null) {
      return true;
    }

    return $value === true || $value === 1 || $value === '1';
  }

  /**
   * Whether a refresh should reopen ProjectPlot on the same tab.
   *
   * Missing values stay on.
   *
   * @return bool
   */
  public static function is_remember_session($user_id = 0) {
    return self::is_user_flag($user_id, 'projectplot_remember_session', 'remember_session');
  }

  /**
   * Whether this user wants the Tasks link in the admin bar.
   *
   * Missing values stay on. A site-wide value is only the fallback
   * until the user saves their own preference.
   *
   * @param int $user_id User id (0 = current user).
   * @return bool
   */
  public static function shows_admin_bar_tasks($user_id = 0) {
    return self::is_user_flag($user_id, 'projectplot_admin_bar_tasks', 'admin_bar_tasks');
  }

  /**
   * Read a per-user on/off preference, then the old site-wide value.
   *
   * Stored user meta is "1" or "0". Anything else means unset.
   *
   * @param int    $user_id  User id (0 = current user).
   * @param string $meta_key User meta key.
   * @param string $site_key general option used as the fallback.
   * @return bool
   */
  public static function is_user_flag($user_id, $meta_key, $site_key) {
    $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
    if ($user_id > 0) {
      $stored = get_user_meta($user_id, $meta_key, true);
      if ($stored === '0' || $stored === '1') {
        return $stored === '1';
      }
    }

    $value = self::get_option('general', $site_key);
    if ($value === '' || $value === null) {
      return true;
    }

    return $value === true || $value === 1 || $value === '1';
  }

  /**
   * Save a per-user on/off preference.
   *
   * @param int    $user_id  User id (0 = current user).
   * @param string $meta_key User meta key.
   * @param mixed  $enabled  Truthy values turn the preference on.
   * @return bool
   */
  public static function set_user_flag($user_id, $meta_key, $enabled) {
    $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
    $stored  = $enabled ? '1' : '0';
    if ($user_id > 0) {
      update_user_meta($user_id, $meta_key, $stored);
    }

    return $stored === '1';
  }

  /**
   * Default (site-wide) new-task shortcut fallback.
   *
   * @return string
   */
  public static function get_default_shortcut_new_task() {
    $fallback = self::get_option('shortcuts', 'new_task');
    return $fallback !== '' ? (string) $fallback : 'Alt+N';
  }

  /**
   * Per-user new-task shortcut (falls back to site default).
   *
   * @param int $user_id User id (0 = current user).
   * @return string
   */
  public static function get_user_shortcut_new_task($user_id = 0) {
    $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
    if ($user_id <= 0) {
      return self::get_default_shortcut_new_task();
    }

    $stored = get_user_meta($user_id, 'projectplot_shortcut_new_task', true);
    if (is_string($stored) && $stored !== '') {
      return $stored;
    }

    return self::get_default_shortcut_new_task();
  }

  /**
   * Persist a user's new-task shortcut.
   *
   * @param int    $user_id  User id (0 = current user).
   * @param string $shortcut Shortcut string (e.g. Alt+N).
   * @return string Sanitized shortcut that was stored.
   */
  public static function update_user_shortcut_new_task($user_id, $shortcut) {
    $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
    $clean   = sanitize_text_field((string) $shortcut);
    if ($clean === '') {
      $clean = 'Alt+N';
    }
    if ($user_id > 0) {
      update_user_meta($user_id, 'projectplot_shortcut_new_task', $clean);
    }
    return $clean;
  }

  /**
   * Merge and sanitize a partial settings update.
   *
   * General options are site-wide. Shortcuts are applied to the given user.
   *
   * @param array $input    Incoming JSON body.
   * @param array $current  Current normalized settings.
   * @param int   $user_id  User id for shortcut updates (0 = current user).
   * @param bool  $can_manage_general Whether the requester may change site-wide general options.
   * @return array
   */
  public static function sanitize_settings_payload($input, $current, $user_id = 0, $can_manage_general = true) {
    if (!is_array($input)) {
      $input = array();
    }
    if (!is_array($current)) {
      $current = self::get_settings_payload_for_user($user_id);
    }

    $out = $current;

    if ($can_manage_general && isset($input['general']) && is_array($input['general'])) {
      if (array_key_exists('enabled', $input['general'])) {
        $out['general']['enabled'] = (bool) $input['general']['enabled'];
      }
      if (array_key_exists('debug', $input['general'])) {
        $out['general']['debug'] = (bool) $input['general']['debug'];
      }
      if (array_key_exists('api_enabled', $input['general'])) {
        $out['general']['api_enabled'] = (bool) $input['general']['api_enabled'];
      }
      if (array_key_exists('api_token', $input['general'])) {
        $token = self::sanitize_api_token($input['general']['api_token']);
        if ($token !== null) {
          $previous = (string) self::get_option('general', 'api_token');
          $out['general']['api_token'] = $token;
          if ($token === '') {
            $out['general']['api_token_user'] = 0;
          } elseif ($token !== $previous) {
            $out['general']['api_token_user'] = (int) $user_id;
          } else {
            $out['general']['api_token_user'] = (int) self::get_option('general', 'api_token_user');
          }
        }
      }
    }

    if (isset($input['general']) && is_array($input['general'])) {
      if (array_key_exists('admin_bar_tasks', $input['general'])) {
        $out['general']['admin_bar_tasks'] = self::set_user_flag(
          $user_id,
          'projectplot_admin_bar_tasks',
          $input['general']['admin_bar_tasks']
        );
      }
      if (array_key_exists('remember_session', $input['general'])) {
        $out['general']['remember_session'] = self::set_user_flag(
          $user_id,
          'projectplot_remember_session',
          $input['general']['remember_session']
        );
      }
    }

    if (isset($input['shortcuts']) && is_array($input['shortcuts'])) {
      if (array_key_exists('new_task', $input['shortcuts'])) {
        $out['shortcuts']['new_task'] = self::update_user_shortcut_new_task(
          $user_id,
          (string) $input['shortcuts']['new_task']
        );
      }
    }

    return $out;
  }

  /**
   * Normalize a token an admin typed in. Null means leave the saved token alone.
   *
   * @param mixed $raw
   * @return string|null
   */
  public static function sanitize_api_token($raw) {
    $token = trim((string) $raw);
    if ($token === '') {
      return '';
    }
    if (strlen($token) > 128 || !preg_match('/^[A-Za-z0-9._~+\/=-]+$/', $token)) {
      return null;
    }
    return $token;
  }

  /**
   * User id represented by a matching API token, or 0.
   *
   * @param string $token
   * @return int
   */
  public static function api_token_user_id($token) {
    $stored = (string) self::get_option('general', 'api_token');
    $token = trim((string) $token);
    if ($stored === '' || $token === '' || !hash_equals($stored, $token)) {
      return 0;
    }
    return (int) self::get_option('general', 'api_token_user');
  }

  /**
   * Persist site-wide general options from a normalized payload.
   *
   * Shortcuts are stored separately in user meta.
   *
   * @param array $payload Normalized settings payload.
   * @return void
   */
  public static function persist_site_settings_from_payload($payload) {
    if (!is_array($payload)) {
      return;
    }

    $options = self::get_options();
    if (!is_array($options)) {
      $options = array();
    }

    if (isset($payload['general']) && is_array($payload['general'])) {
      $previous = isset($options['general']) && is_array($options['general']) ? $options['general'] : array();
      $options['general'] = array(
        'enabled'     => !empty($payload['general']['enabled']),
        'debug'       => !empty($payload['general']['debug']),
        'api_enabled' => !empty($payload['general']['api_enabled']),
      );
      if (array_key_exists('api_token', $payload['general'])) {
        $options['general']['api_token'] = (string) $payload['general']['api_token'];
        $options['general']['api_token_user'] = isset($payload['general']['api_token_user']) ? (int) $payload['general']['api_token_user'] : 0;
      } elseif (isset($previous['api_token'])) {
        $options['general']['api_token'] = (string) $previous['api_token'];
        $options['general']['api_token_user'] = isset($previous['api_token_user']) ? (int) $previous['api_token_user'] : 0;
      }
      if (array_key_exists('admin_bar_tasks', $previous)) {
        $options['general']['admin_bar_tasks'] = $previous['admin_bar_tasks'];
      }
      if (array_key_exists('remember_session', $previous)) {
        $options['general']['remember_session'] = $previous['remember_session'];
      }
    }

    // Keep a site default shortcut for users who have not customized yet.
    if (!isset($options['shortcuts']) || !is_array($options['shortcuts'])) {
      $options['shortcuts'] = array();
    }
    if (!isset($options['shortcuts']['new_task']) || $options['shortcuts']['new_task'] === '') {
      $options['shortcuts']['new_task'] = 'Alt+N';
    }

    self::update_options($options);
  }
  
  /**
   * Send success json
   *
   * @param  string $message The message to send
   * @param  int    $code    The status code
   * @return void
   */
  public static function send_success($message, $code = 200) {
    $message = $message ? sanitize_text_field($message) : __('Success', 'projectplot');
    $code    = is_numeric($code) ? (int) $code : 200;

    wp_send_json_success(array(
      'message' => sanitize_text_field($message),
      'status' => $code
    ), $code);
  }
  
  /**
   * Send error json
   *
   * @param  mixed $message
   * @param  mixed $code
   * @return void
   */
  public static function send_error($message, $code = 400) {
    $message = $message ? sanitize_text_field($message) : __('Error', 'projectplot');
    $code    = is_numeric($code) ? (int) $code : 400;

    wp_send_json_error(array(
      'message' => sanitize_text_field($message),
      'status' => $code
    ), $code);
  }

  /**
   * Convert Hex color to RGBA
   *
   * @param  mixed $hex
   * @param  mixed $alpha
   * @return void
   */
  public static function hex_to_rgba($hex, $alpha = null) {
    // Remove the '#' if present
    $hex = ltrim($hex, '#');
    
    // Get the red, green, and blue values
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));

    // If alpha is provided, return rgba format, otherwise return rgb
    if ($alpha !== null) {
      if ($alpha > 1) {
        $alpha = $alpha / 100; // Convert percentage to decimal
      }

      return "rgba($r, $g, $b, $alpha)";
    } else {
      return "rgb($r, $g, $b)";
    }
  }

  public static function get_priorities() {
    $priorities = array(
      4 => 'Low',
      3 => 'Normal',
      2 => 'High',
      1 => 'Urgent',
    );

    return $priorities;
  }

  public static function get_statuses() {
    $statuses = array(
      'to_do'       => 'To Do',
      'in_progress' => 'In Progress',
      'complete'    => 'Completed',
    );

    return $statuses;
  }

}