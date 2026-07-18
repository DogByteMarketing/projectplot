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
   * @return array
   */
  public static function get_settings_payload() {
    $admin_bar = self::get_option('general', 'admin_bar_tasks');

    return array(
      'general' => array(
        'enabled'         => (bool) self::get_option('general', 'enabled'),
        'debug'           => (bool) self::get_option('general', 'debug'),
        'admin_bar_tasks' => ($admin_bar === '' ? true : (bool) $admin_bar),
      ),
      'shortcuts' => array(
        'new_task' => self::get_option('shortcuts', 'new_task') ?: 'Alt+N',
      ),
    );
  }

  /**
   * Merge and sanitize a partial settings update.
   *
   * @param array $input   Incoming JSON body.
   * @param array $current Current normalized settings.
   * @return array
   */
  public static function sanitize_settings_payload($input, $current) {
    if (!is_array($input)) {
      $input = array();
    }
    if (!is_array($current)) {
      $current = self::get_settings_payload();
    }

    $out = $current;

    if (isset($input['general']) && is_array($input['general'])) {
      if (array_key_exists('enabled', $input['general'])) {
        $out['general']['enabled'] = (bool) $input['general']['enabled'];
      }
      if (array_key_exists('debug', $input['general'])) {
        $out['general']['debug'] = (bool) $input['general']['debug'];
      }
      if (array_key_exists('admin_bar_tasks', $input['general'])) {
        $out['general']['admin_bar_tasks'] = (bool) $input['general']['admin_bar_tasks'];
      }
    }

    if (isset($input['shortcuts']) && is_array($input['shortcuts'])) {
      if (array_key_exists('new_task', $input['shortcuts'])) {
        $shortcut = sanitize_text_field((string) $input['shortcuts']['new_task']);
        $out['shortcuts']['new_task'] = $shortcut !== '' ? $shortcut : 'Alt+N';
      }
    }

    // Drop legacy shared API token from stored options when saving.
    if (isset($out['general']['api_token'])) {
      unset($out['general']['api_token']);
    }

    return $out;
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