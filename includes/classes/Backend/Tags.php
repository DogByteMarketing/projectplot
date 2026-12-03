<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

class Tags {

  const DB_VERSION = '1';

  /**
   * Create the tag catalog table.
   *
   * Task associations stay on the existing _task_tags meta.
   *
   * @return void
   */
  public static function install() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $table   = $wpdb->prefix . 'projectplot_tags';

    $sql = "CREATE TABLE {$table} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      name varchar(32) NOT NULL DEFAULT '',
      name_key varchar(32) NOT NULL DEFAULT '',
      description text NULL,
      color varchar(16) NOT NULL DEFAULT 'primary',
      created_at datetime NOT NULL,
      updated_at datetime NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY name_key (name_key)
    ) {$charset};";

    dbDelta($sql);
    update_option('projectplot_tags_db_version', self::DB_VERSION);
  }

  /**
   * @return void
   */
  public static function maybe_install() {
    if (get_option('projectplot_tags_db_version') !== self::DB_VERSION) {
      self::install();
    }
  }

  /**
   * @return string[]
   */
  public static function preset_colors() {
    return array('primary', 'blue', 'green', 'orange', 'red', 'navy', 'purple', 'slate');
  }

  /**
   * @param int $user_id
   * @return array
   */
  public static function list_for_user($user_id) {
    self::sync_discovered_tags();
    $rows = self::all_rows();
    $counts = self::counts_for_user($user_id);
    $global = self::global_counts();
    $out = array();
    foreach ($rows as $row) {
      $key = (string) $row['name_key'];
      $stat = isset($counts[$key]) ? $counts[$key] : array('total' => 0, 'open' => 0, 'complete' => 0);
      $used = isset($global[$key]) ? (int) $global[$key]['total'] : 0;
      $out[] = self::format_row($row, $stat, $used);
    }
    return $out;
  }

  /**
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function create($user_id, $params) {
    if (!self::can_manage($user_id)) {
      return new \WP_Error('projectplot_tag_forbidden', __('You cannot create tags.', 'projectplot'), array('status' => 403));
    }
    $clean = self::sanitize_payload($params, 0);
    if (is_wp_error($clean)) {
      return $clean;
    }
    $id = self::insert_row($clean['name'], $clean['description'], $clean['color']);
    if (is_wp_error($id)) {
      return $id;
    }
    return self::get($id, $user_id);
  }

  /**
   * @param int   $tag_id
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function update($tag_id, $user_id, $params) {
    if (!self::can_manage($user_id)) {
      return new \WP_Error('projectplot_tag_forbidden', __('You cannot edit tags.', 'projectplot'), array('status' => 403));
    }
    $row = self::row_by_id($tag_id);
    if (!$row) {
      return new \WP_Error('projectplot_tag_missing', __('Tag not found.', 'projectplot'), array('status' => 404));
    }
    $clean = self::sanitize_payload($params, (int) $row['id']);
    if (is_wp_error($clean)) {
      return $clean;
    }

    global $wpdb;
    $table = self::table_name();
    $updated = $wpdb->update($table, array(
      'name'        => $clean['name'],
      'name_key'    => $clean['name_key'],
      'description' => $clean['description'],
      'color'       => $clean['color'],
      'updated_at'  => current_time('mysql'),
    ), array('id' => (int) $row['id']), array('%s', '%s', '%s', '%s', '%s'), array('%d'));

    if ($updated === false) {
      return new \WP_Error('projectplot_tag_update', __('Could not update the tag.', 'projectplot'), array('status' => 500));
    }

    if ($clean['name_key'] !== (string) $row['name_key']) {
      self::rewrite_tasks((string) $row['name_key'], $clean['name']);
    }

    return self::get((int) $row['id'], $user_id);
  }

  /**
   * @param int $tag_id
   * @param int $user_id
   * @return true|\WP_Error
   */
  public static function delete($tag_id, $user_id) {
    if (!self::can_manage($user_id)) {
      return new \WP_Error('projectplot_tag_forbidden', __('You cannot delete tags.', 'projectplot'), array('status' => 403));
    }
    $row = self::row_by_id($tag_id);
    if (!$row) {
      return new \WP_Error('projectplot_tag_missing', __('Tag not found.', 'projectplot'), array('status' => 404));
    }
    self::rewrite_tasks((string) $row['name_key'], null);
    self::delete_row((int) $row['id']);
    return true;
  }

  /**
   * @param int[] $ids
   * @param int   $user_id
   * @return array|\WP_Error
   */
  public static function delete_unused($ids, $user_id) {
    if (!self::can_manage($user_id)) {
      return new \WP_Error('projectplot_tag_forbidden', __('You cannot delete tags.', 'projectplot'), array('status' => 403));
    }
    $counts = self::global_counts();
    $deleted = array();
    foreach ($ids as $id) {
      $row = self::row_by_id($id);
      if (!$row) {
        continue;
      }
      $key = (string) $row['name_key'];
      $used = isset($counts[$key]) ? (int) $counts[$key]['total'] : 0;
      if ($used > 0) {
        continue;
      }
      self::delete_row((int) $row['id']);
      $deleted[] = (int) $row['id'];
    }
    return array('deleted' => $deleted);
  }

  /**
   * @param int $source_id
   * @param int $dest_id
   * @param int $user_id
   * @return array|\WP_Error
   */
  public static function merge($source_id, $dest_id, $user_id) {
    if (!self::can_manage($user_id)) {
      return new \WP_Error('projectplot_tag_forbidden', __('You cannot merge tags.', 'projectplot'), array('status' => 403));
    }
    $source = self::row_by_id($source_id);
    $dest = self::row_by_id($dest_id);
    if (!$source || !$dest) {
      return new \WP_Error('projectplot_tag_missing', __('Tag not found.', 'projectplot'), array('status' => 404));
    }
    if ((int) $source['id'] === (int) $dest['id']) {
      return new \WP_Error('projectplot_tag_merge', __('Choose a different tag to merge into.', 'projectplot'), array('status' => 400));
    }
    $affected = self::rewrite_tasks((string) $source['name_key'], (string) $dest['name']);
    self::delete_row((int) $source['id']);
    $tag = self::get((int) $dest['id'], $user_id);
    if (is_wp_error($tag)) {
      return $tag;
    }
    $tag['affected'] = $affected;
    return $tag;
  }

  /**
   * Keep free-typed task tags in the catalog without changing their color.
   *
   * @param string[] $names
   * @return void
   */
  public static function ensure_names($names) {
    if (!is_array($names)) {
      return;
    }
    foreach ($names as $name) {
      if (!is_string($name) || trim($name) === '') {
        continue;
      }
      $key = self::name_key($name);
      if ($key === '' || self::find_by_key($key)) {
        continue;
      }
      self::insert_row($name, '', 'primary');
    }
  }

  /**
   * @param int $user_id
   * @return bool
   */
  private static function can_manage($user_id) {
    return user_can((int) $user_id, 'edit_posts');
  }

  /**
   * @return string
   */
  private static function table_name() {
    global $wpdb;
    return $wpdb->prefix . 'projectplot_tags';
  }

  /**
   * @param string $name
   * @return string
   */
  private static function name_key($name) {
    $name = trim((string) $name);
    if (function_exists('mb_strtolower')) {
      return mb_strtolower($name);
    }
    return strtolower($name);
  }

  /**
   * @param array $params
   * @param int   $current_id
   * @return array|\WP_Error
   */
  private static function sanitize_payload($params, $current_id) {
    if (!is_array($params)) {
      $params = array();
    }
    $name = isset($params['name']) ? sanitize_text_field((string) $params['name']) : '';
    $name = trim($name);
    if ($name === '') {
      return new \WP_Error('projectplot_tag_name', __('Tag name is required.', 'projectplot'), array('status' => 400));
    }
    if (function_exists('mb_substr')) {
      $name = mb_substr($name, 0, 32);
    } else {
      $name = substr($name, 0, 32);
    }
    $key = self::name_key($name);
    $existing = self::find_by_key($key);
    if ($existing && (int) $existing['id'] !== (int) $current_id) {
      return new \WP_Error('projectplot_tag_duplicate', __('A tag with that name already exists.', 'projectplot'), array('status' => 400));
    }

    $description = isset($params['description']) ? sanitize_textarea_field((string) $params['description']) : '';
    if (function_exists('mb_substr')) {
      $description = mb_substr($description, 0, 300);
    } else {
      $description = substr($description, 0, 300);
    }

    return array(
      'name'        => $name,
      'name_key'    => $key,
      'description' => $description,
      'color'       => self::sanitize_color(isset($params['color']) ? $params['color'] : 'primary'),
    );
  }

  /**
   * @param mixed $raw
   * @return string
   */
  private static function sanitize_color($raw) {
    $color = is_string($raw) ? strtolower(trim($raw)) : '';
    if (in_array($color, self::preset_colors(), true)) {
      return $color;
    }
    if (preg_match('/^#[0-9a-f]{6}$/', $color)) {
      return $color;
    }
    return 'primary';
  }

  /**
   * @param string $name
   * @param string $description
   * @param string $color
   * @return int|\WP_Error
   */
  private static function insert_row($name, $description, $color) {
    global $wpdb;
    $key = self::name_key($name);
    $existing = self::find_by_key($key);
    if ($existing) {
      return new \WP_Error('projectplot_tag_duplicate', __('A tag with that name already exists.', 'projectplot'), array('status' => 400));
    }
    $now = current_time('mysql');
    $inserted = $wpdb->insert(self::table_name(), array(
      'name'        => $name,
      'name_key'    => $key,
      'description' => $description,
      'color'       => self::sanitize_color($color),
      'created_at'  => $now,
      'updated_at'  => $now,
    ), array('%s', '%s', '%s', '%s', '%s', '%s'));
    if ($inserted === false) {
      return new \WP_Error('projectplot_tag_create', __('Could not create the tag.', 'projectplot'), array('status' => 500));
    }
    return (int) $wpdb->insert_id;
  }

  /**
   * @param int $id
   * @return void
   */
  private static function delete_row($id) {
    global $wpdb;
    $wpdb->delete(self::table_name(), array('id' => (int) $id), array('%d'));
  }

  /**
   * @return array
   */
  private static function all_rows() {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT * FROM %i ORDER BY name ASC",
      self::table_name()
    ), ARRAY_A);
    return is_array($rows) ? $rows : array();
  }

  /**
   * @param int $id
   * @return array|null
   */
  private static function row_by_id($id) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT * FROM %i WHERE id = %d",
      self::table_name(),
      (int) $id
    ), ARRAY_A);
    return is_array($row) ? $row : null;
  }

  /**
   * @param string $key
   * @return array|null
   */
  private static function find_by_key($key) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT * FROM %i WHERE name_key = %s",
      self::table_name(),
      (string) $key
    ), ARRAY_A);
    return is_array($row) ? $row : null;
  }

  /**
   * @param int $id
   * @param int $user_id
   * @return array|\WP_Error
   */
  private static function get($id, $user_id) {
    $row = self::row_by_id($id);
    if (!$row) {
      return new \WP_Error('projectplot_tag_missing', __('Tag not found.', 'projectplot'), array('status' => 404));
    }
    $counts = self::counts_for_user($user_id);
    $global = self::global_counts();
    $key = (string) $row['name_key'];
    $stat = isset($counts[$key]) ? $counts[$key] : array('total' => 0, 'open' => 0, 'complete' => 0);
    $used = isset($global[$key]) ? (int) $global[$key]['total'] : 0;
    return self::format_row($row, $stat, $used);
  }

  /**
   * @param array $row
   * @param array $stat
   * @return array
   */
  private static function format_row($row, $stat, $used) {
    return array(
      'id'            => (int) $row['id'],
      'name'          => (string) $row['name'],
      'description'   => (string) $row['description'],
      'color'         => (string) $row['color'],
      'task_total'    => (int) $stat['total'],
      'task_open'     => (int) $stat['open'],
      'task_complete' => (int) $stat['complete'],
      'using'         => (int) $used,
      'in_use'        => (int) $used > 0,
    );
  }

  /**
   * Add catalog rows for tag names that already exist on visible tasks.
   *
   * @return void
   */
  private static function sync_discovered_tags() {
    $known = array();
    foreach (self::all_rows() as $row) {
      $known[(string) $row['name_key']] = true;
    }
    self::each_task(function ($post) use (&$known) {
      if (!Projects::can_view_task($post)) {
        return;
      }
      foreach (self::task_tag_list($post->ID) as $tag) {
        $key = self::name_key($tag);
        if ($key === '' || isset($known[$key])) {
          continue;
        }
        $inserted = self::insert_row($tag, '', 'primary');
        if (!is_wp_error($inserted)) {
          $known[$key] = true;
        }
      }
    });
  }

  /**
   * @param int $user_id
   * @return array
   */
  private static function counts_for_user($user_id) {
    $counts = array();
    self::each_task(function ($post) use (&$counts) {
      if (!Projects::can_view_task($post)) {
        return;
      }
      $status = (string) get_post_meta($post->ID, '_task_status', true);
      foreach (self::task_tag_list($post->ID) as $tag) {
        $key = self::name_key($tag);
        if (!isset($counts[$key])) {
          $counts[$key] = array('total' => 0, 'open' => 0, 'complete' => 0);
        }
        $counts[$key]['total']++;
        if ($status === 'complete') {
          $counts[$key]['complete']++;
        } else {
          $counts[$key]['open']++;
        }
      }
    });
    return $counts;
  }

  /**
   * @return array
   */
  private static function global_counts() {
    $counts = array();
    self::each_task(function ($post) use (&$counts) {
      foreach (self::task_tag_list($post->ID) as $tag) {
        $key = self::name_key($tag);
        if (!isset($counts[$key])) {
          $counts[$key] = array('total' => 0);
        }
        $counts[$key]['total']++;
      }
    });
    return $counts;
  }

  /**
   * Replace or remove a tag name on every task.
   *
   * Passing null for $replacement removes the tag.
   *
   * @param string      $from_key
   * @param string|null $replacement
   * @return int
   */
  private static function rewrite_tasks($from_key, $replacement) {
    $affected = 0;
    self::each_task(function ($post) use ($from_key, $replacement, &$affected) {
      $tags = self::task_tag_list($post->ID);
      $next = array();
      $changed = false;
      $seen = array();
      foreach ($tags as $tag) {
        $key = self::name_key($tag);
        $value = $tag;
        if ($key === $from_key) {
          $changed = true;
          if ($replacement === null || $replacement === '') {
            continue;
          }
          $value = $replacement;
          $key = self::name_key($replacement);
        }
        if ($key === '' || isset($seen[$key])) {
          continue;
        }
        $seen[$key] = true;
        $next[] = $value;
      }
      if (!$changed) {
        return;
      }
      update_post_meta($post->ID, '_task_tags', wp_json_encode($next));
      $affected++;
    });
    return $affected;
  }

  /**
   * @param int $post_id
   * @return string[]
   */
  private static function task_tag_list($post_id) {
    $raw = get_post_meta((int) $post_id, '_task_tags', true);
    $items = array();
    if (is_string($raw) && $raw !== '') {
      $decoded = json_decode($raw, true);
      if (is_array($decoded)) {
        $items = $decoded;
      }
    } elseif (is_array($raw)) {
      $items = $raw;
    }
    $out = array();
    $seen = array();
    foreach ($items as $item) {
      if (count($out) >= 8) {
        break;
      }
      if (!is_string($item) && !is_numeric($item)) {
        continue;
      }
      $tag = trim(sanitize_text_field((string) $item));
      if ($tag === '') {
        continue;
      }
      if (function_exists('mb_substr')) {
        $tag = mb_substr($tag, 0, 32);
      } else {
        $tag = substr($tag, 0, 32);
      }
      $key = self::name_key($tag);
      if ($key === '' || isset($seen[$key])) {
        continue;
      }
      $seen[$key] = true;
      $out[] = $tag;
    }
    return $out;
  }

  /**
   * @param callable $callback
   * @return void
   */
  private static function each_task($callback) {
    $posts = get_posts(array(
      'post_type'      => 'task_dbm',
      'post_status'    => 'publish',
      'posts_per_page' => -1,
    ));
    foreach ($posts as $post) {
      $callback($post);
    }
  }

}
