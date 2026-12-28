<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

class Transfer {

  const FORMAT = 'projectplot-tasks';

  const VERSION = 1;

  const MAX_TASKS = 5000;

  /**
   * Tasks the user can see, in a file that import can read back.
   *
   * @param int $user_id
   * @return array
   */
  public static function export($user_id) {
    $user_id = (int) $user_id;
    $projects = array();
    foreach (Projects::list_for_user($user_id) as $project) {
      $projects[(int) $project['id']] = (string) $project['name'];
    }

    $query = new \WP_Query(array(
      'post_type'        => 'task_dbm',
      'post_status'      => 'publish',
      'posts_per_page'   => -1,
      'orderby'          => 'ID',
      'order'            => 'ASC',
      'suppress_filters' => false,
    ));

    $tasks = array();
    foreach ($query->posts as $post) {
      if (!Projects::can_view_task($post)) {
        continue;
      }
      $tasks[] = self::task_row($post, $projects);
    }

    return array(
      'format'      => self::FORMAT,
      'version'     => self::VERSION,
      'exported_at' => gmdate('c'),
      'tasks'       => $tasks,
    );
  }

  /**
   * Add tasks from an export. Existing tasks are left as they are.
   *
   * @param int   $user_id
   * @param array $payload
   * @return array|\WP_Error
   */
  public static function import($user_id, $payload) {
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !user_can($user_id, 'edit_posts')) {
      return new \WP_Error('projectplot_import_forbidden', __('You cannot import tasks.', 'projectplot'), array('status' => 403));
    }
    if (!is_array($payload)) {
      return new \WP_Error('projectplot_import_file', __('Choose a ProjectPlot task export.', 'projectplot'), array('status' => 400));
    }
    if (isset($payload['format']) && $payload['format'] !== self::FORMAT) {
      return new \WP_Error('projectplot_import_file', __('Choose a ProjectPlot task export.', 'projectplot'), array('status' => 400));
    }
    if (!isset($payload['tasks']) || !is_array($payload['tasks'])) {
      return new \WP_Error('projectplot_import_file', __('Choose a ProjectPlot task export.', 'projectplot'), array('status' => 400));
    }
    if (count($payload['tasks']) > self::MAX_TASKS) {
      return new \WP_Error('projectplot_import_file', __('That export has too many tasks.', 'projectplot'), array('status' => 400));
    }

    $project_ids = array();
    foreach (Projects::list_for_user($user_id) as $project) {
      if (empty($project['can_edit_tasks'])) {
        continue;
      }
      $key = strtolower((string) $project['name']);
      if ($key !== '' && !isset($project_ids[$key])) {
        $project_ids[$key] = (int) $project['id'];
      }
    }

    $map = array();
    $imported = 0;
    $skipped = 0;
    foreach ($payload['tasks'] as $row) {
      if (!is_array($row)) {
        $skipped++;
        continue;
      }
      $created = self::insert_task($user_id, $row, $project_ids);
      if ($created <= 0) {
        $skipped++;
        continue;
      }
      $old_id = isset($row['id']) ? (int) $row['id'] : 0;
      if ($old_id > 0) {
        $map[$old_id] = $created;
      }
      $imported++;
    }

    foreach ($payload['tasks'] as $row) {
      if (!is_array($row)) {
        continue;
      }
      $old_id = isset($row['id']) ? (int) $row['id'] : 0;
      $parent = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
      if ($old_id <= 0 || $parent <= 0 || !isset($map[$old_id]) || !isset($map[$parent])) {
        continue;
      }
      $post_id = $map[$old_id];
      $parent_id = $map[$parent];
      if ($post_id === $parent_id || !self::parent_is_safe($post_id, $parent_id)) {
        continue;
      }
      update_post_meta($post_id, '_task_parent_id', $parent_id);
    }

    return array(
      'imported' => $imported,
      'skipped'  => $skipped,
    );
  }

  /**
   * @param \WP_Post $post
   * @param array    $projects
   * @return array
   */
  private static function task_row($post, $projects) {
    $project_id = (int) get_post_meta($post->ID, '_task_project_id', true);
    $parent_id = (int) get_post_meta($post->ID, '_task_parent_id', true);
    $due = (string) get_post_meta($post->ID, '_task_due', true);
    $assignee_id = (int) get_post_meta($post->ID, '_task_assignee', true);
    if ($assignee_id <= 0) {
      $assignee_id = (int) $post->post_author;
    }
    $user = $assignee_id > 0 ? get_userdata($assignee_id) : false;
    $status = (string) get_post_meta($post->ID, '_task_status', true);
    if (!in_array($status, array('to_do', 'in_progress', 'complete'), true)) {
      $status = 'to_do';
    }
    $priority = (string) get_post_meta($post->ID, '_task_priority', true);
    if (!in_array($priority, array('1', '2', '3', '4'), true)) {
      $priority = '3';
    }

    return array(
      'id'        => (int) $post->ID,
      'title'     => (string) $post->post_title,
      'content'   => (string) $post->post_content,
      'status'    => $status,
      'priority'  => $priority,
      'tags'      => self::tags_from_meta($post->ID),
      'due_date'  => $due,
      'date'      => (string) $post->post_date,
      'project'   => ($project_id > 0 && isset($projects[$project_id])) ? $projects[$project_id] : '',
      'parent_id' => $parent_id > 0 ? $parent_id : 0,
      'assignee'  => $user ? (string) $user->user_login : '',
    );
  }

  /**
   * @param int   $user_id
   * @param array $row
   * @param array $project_ids
   * @return int
   */
  private static function insert_task($user_id, $row, $project_ids) {
    $title = isset($row['title']) ? sanitize_text_field((string) $row['title']) : '';
    $title = trim($title);
    if ($title === '') {
      return 0;
    }

    $status = isset($row['status']) ? sanitize_text_field((string) $row['status']) : 'to_do';
    if (!in_array($status, array('to_do', 'in_progress', 'complete'), true)) {
      $status = 'to_do';
    }
    $priority = isset($row['priority']) ? sanitize_text_field((string) $row['priority']) : '3';
    if (!in_array($priority, array('1', '2', '3', '4'), true)) {
      $priority = '3';
    }

    $post = array(
      'post_type'    => 'task_dbm',
      'post_status'  => 'publish',
      'post_title'   => $title,
      'post_content' => isset($row['content']) ? wp_kses_post((string) $row['content']) : '',
      'post_author'  => $user_id,
    );
    $date = isset($row['date']) ? sanitize_text_field((string) $row['date']) : '';
    $parsed = $date !== '' ? \DateTime::createFromFormat('Y-m-d H:i:s', $date) : false;
    if ($parsed && $parsed->format('Y-m-d H:i:s') === $date) {
      $post['post_date'] = $date;
      $post['post_date_gmt'] = get_gmt_from_date($date);
    }

    $post_id = wp_insert_post($post, true);
    if (is_wp_error($post_id) || (int) $post_id <= 0) {
      return 0;
    }
    $post_id = (int) $post_id;

    update_post_meta($post_id, '_task_status', $status);
    Analytics::record_status($post_id, $status, '');
    update_post_meta($post_id, '_task_priority', $priority);

    $due = isset($row['due_date']) ? Projects::sanitize_due_date($row['due_date']) : '';
    if (!is_wp_error($due) && $due !== '') {
      update_post_meta($post_id, '_task_due', $due);
    }

    $project_name = isset($row['project']) ? strtolower(trim(sanitize_text_field((string) $row['project']))) : '';
    if ($project_name !== '' && isset($project_ids[$project_name])) {
      update_post_meta($post_id, '_task_project_id', $project_ids[$project_name]);
    }

    $assignee = self::assignee_id(isset($row['assignee']) ? $row['assignee'] : '', $user_id);
    if ($assignee > 0) {
      update_post_meta($post_id, '_task_assignee', $assignee);
    }

    $tags = self::sanitize_tags(isset($row['tags']) ? $row['tags'] : array());
    update_post_meta($post_id, '_task_tags', wp_json_encode($tags));
    Tags::ensure_names($tags);
    self::record_created($post_id, $title);

    return $post_id;
  }

  /**
   * @param mixed $raw
   * @param int   $fallback
   * @return int
   */
  private static function assignee_id($raw, $fallback) {
    $login = sanitize_user((string) $raw, true);
    if ($login !== '') {
      $user = get_user_by('login', $login);
      if ($user && user_can($user, 'edit_posts')) {
        return (int) $user->ID;
      }
    }
    return (int) $fallback;
  }

  /**
   * @param int $post_id
   * @param int $parent_id
   * @return bool
   */
  private static function parent_is_safe($post_id, $parent_id) {
    $cursor = (int) $parent_id;
    $guard = 0;
    while ($cursor > 0 && $guard < 50) {
      if ($cursor === (int) $post_id) {
        return false;
      }
      $cursor = (int) get_post_meta($cursor, '_task_parent_id', true);
      $guard++;
    }
    return true;
  }

  /**
   * @param int $post_id
   * @return string[]
   */
  private static function tags_from_meta($post_id) {
    $raw = get_post_meta((int) $post_id, '_task_tags', true);
    $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
    return self::sanitize_tags($decoded);
  }

  /**
   * @param mixed $raw
   * @return string[]
   */
  private static function sanitize_tags($raw) {
    if (!is_array($raw)) {
      return array();
    }
    $out = array();
    $seen = array();
    foreach ($raw as $item) {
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
      $key = strtolower($tag);
      if (isset($seen[$key])) {
        continue;
      }
      $seen[$key] = true;
      $out[] = $tag;
    }
    return $out;
  }

  /**
   * @param int    $post_id
   * @param string $title
   * @return void
   */
  private static function record_created($post_id, $title) {
    $user = wp_get_current_user();
    $entry = array(
      'id'        => function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('act_', true),
      'at'        => gmdate('c'),
      'user_id'   => (int) get_current_user_id(),
      'user_name' => $user && $user->ID
        ? (string) ($user->display_name ?: $user->user_login)
        : __('Unknown', 'projectplot'),
      'action'    => 'created',
      'from'      => '',
      'to'        => sanitize_text_field($title),
    );
    update_post_meta($post_id, '_task_activity', array($entry));
  }

}
