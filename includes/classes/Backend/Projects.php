<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

class Projects {

  const DB_VERSION = '2';

  /**
   * Create or update the project tables.
   *
   * @return void
   */
  public static function install() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset  = $wpdb->get_charset_collate();
    $projects = $wpdb->prefix . 'projectplot_projects';
    $members  = $wpdb->prefix . 'projectplot_project_members';

    $sql_projects = "CREATE TABLE {$projects} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      name varchar(191) NOT NULL DEFAULT '',
      description longtext NULL,
      icon varchar(64) NOT NULL DEFAULT 'folder',
      owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
      start_date date DEFAULT NULL,
      due_date date DEFAULT NULL,
      status varchar(20) NOT NULL DEFAULT 'not_started',
      status_before varchar(20) NOT NULL DEFAULT '',
      created_at datetime NOT NULL,
      updated_at datetime NOT NULL,
      PRIMARY KEY  (id),
      KEY status (status),
      KEY owner_id (owner_id),
      KEY due_date (due_date)
    ) {$charset};";

    $sql_members = "CREATE TABLE {$members} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      project_id bigint(20) unsigned NOT NULL DEFAULT 0,
      user_id bigint(20) unsigned NOT NULL DEFAULT 0,
      role varchar(20) NOT NULL DEFAULT 'member',
      PRIMARY KEY  (id),
      UNIQUE KEY project_user (project_id, user_id),
      KEY user_id (user_id)
    ) {$charset};";

    dbDelta($sql_projects);
    dbDelta($sql_members);
    $color_column = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $projects, 'color'));
    if ($color_column) {
      $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP COLUMN color', $projects));
    }
    update_option('projectplot_db_version', self::DB_VERSION);
  }

  /**
   * Install tables after an update without requiring reactivation.
   *
   * @return void
   */
  public static function maybe_install() {
    if (get_option('projectplot_db_version') !== self::DB_VERSION) {
      self::install();
    }
  }

  /**
   * @return string[]
   */
  public static function statuses() {
    return array(
      'not_started' => __('Not Started', 'projectplot'),
      'in_progress' => __('In Progress', 'projectplot'),
      'on_hold'     => __('On Hold', 'projectplot'),
      'completed'   => __('Completed', 'projectplot'),
      'archived'    => __('Archived', 'projectplot'),
    );
  }

  /**
   * @return string[]
   */
  public static function icons() {
    return array('folder', 'tasks', 'flag', 'calendar', 'inbox', 'tags', 'check', 'chart', 'user');
  }

  /**
   * @return string[]
   */
  public static function roles() {
    return array('owner', 'manager', 'member', 'viewer');
  }

  /**
   * @param string $projects
   * @param string $members
   * @return void
   */
  private static function table_names(&$projects, &$members) {
    global $wpdb;
    $projects = $wpdb->prefix . 'projectplot_projects';
    $members  = $wpdb->prefix . 'projectplot_project_members';
  }

  /**
   * @param int    $user_id
   * @param int    $project_id
   * @param string $ability view|edit_tasks|manage|delete
   * @return bool
   */
  public static function user_can($user_id, $project_id, $ability) {
    $user_id    = (int) $user_id;
    $project_id = (int) $project_id;
    if ($user_id <= 0 || $project_id <= 0) {
      return false;
    }
    if (user_can($user_id, 'manage_options')) {
      return true;
    }

    $role = self::member_role($project_id, $user_id);
    if ($role === '') {
      return false;
    }
    if ($ability === 'view') {
      return true;
    }
    if ($ability === 'edit_tasks') {
      return in_array($role, array('owner', 'manager', 'member'), true);
    }
    if ($ability === 'manage') {
      return in_array($role, array('owner', 'manager'), true);
    }
    if ($ability === 'delete') {
      return $role === 'owner';
    }
    return false;
  }

  /**
   * @param int $project_id
   * @param int $user_id
   * @return string
   */
  public static function member_role($project_id, $user_id) {
    global $wpdb;
    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $role = $wpdb->get_var($wpdb->prepare(
      "SELECT role FROM %i WHERE project_id = %d AND user_id = %d",
      $members,
      (int) $project_id,
      (int) $user_id
    ));
    $role = is_string($role) ? $role : '';
    return in_array($role, self::roles(), true) ? $role : '';
  }

  /**
   * @param \WP_Post $post
   * @return bool
   */
  public static function can_view_task($post) {
    $project_id = (int) get_post_meta($post->ID, '_task_project_id', true);
    if ($project_id <= 0) {
      return true;
    }
    return self::user_can(get_current_user_id(), $project_id, 'view');
  }

  /**
   * @param \WP_Post $post
   * @return bool
   */
  public static function can_edit_task($post) {
    $project_id = (int) get_post_meta($post->ID, '_task_project_id', true);
    if ($project_id <= 0) {
      return current_user_can('edit_posts');
    }
    return self::user_can(get_current_user_id(), $project_id, 'edit_tasks');
  }

  /**
   * @param int $user_id
   * @return int[]
   */
  public static function project_ids_for_user($user_id) {
    global $wpdb;
    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    if (user_can($user_id, 'manage_options')) {
      $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM %i", $projects));
    } else {
      $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT project_id FROM %i WHERE user_id = %d",
        $members,
        (int) $user_id
      ));
    }
    $out = array();
    foreach ((array) $ids as $id) {
      $out[] = (int) $id;
    }
    return $out;
  }

  /**
   * @param int $user_id
   * @return array
   */
  public static function list_for_user($user_id) {
    $ids = self::project_ids_for_user($user_id);
    if (empty($ids)) {
      return array();
    }
    $rows = self::rows_by_ids($ids);
    $stats = self::task_stats($ids);
    $out = array();
    foreach ($rows as $row) {
      $out[] = self::format_project($row, $user_id, isset($stats[(int) $row['id']]) ? $stats[(int) $row['id']] : null);
    }
    return $out;
  }

  /**
   * Names for the sidebar. Loaded with the page so the menu does not wait on REST.
   *
   * @param int $user_id
   * @return array
   */
  public static function nav_for_user($user_id) {
    $rows = self::rows_by_ids(self::project_ids_for_user($user_id));
    $out = array();
    foreach ($rows as $row) {
      $out[] = array(
        'id'     => (int) $row['id'],
        'name'   => (string) $row['name'],
        'status' => (string) $row['status'],
      );
    }
    return $out;
  }

  /**
   * @param int $project_id
   * @param int $user_id
   * @return array|\WP_Error
   */
  public static function get_for_user($project_id, $user_id) {
    $project_id = (int) $project_id;
    if (!self::user_can($user_id, $project_id, 'view')) {
      return new \WP_Error('projectplot_project_forbidden', __('Project not found.', 'projectplot'), array('status' => 404));
    }
    $rows = self::rows_by_ids(array($project_id));
    if (empty($rows)) {
      return new \WP_Error('projectplot_project_missing', __('Project not found.', 'projectplot'), array('status' => 404));
    }
    $stats = self::task_stats(array($project_id));
    return self::format_project($rows[0], $user_id, isset($stats[$project_id]) ? $stats[$project_id] : null);
  }

  /**
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function create($user_id, $params) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !user_can($user_id, 'edit_posts')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot create a project.', 'projectplot'), array('status' => 403));
    }

    $clean = self::sanitize_payload($params, true);
    if (is_wp_error($clean)) {
      return $clean;
    }

    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $now = current_time('mysql');
    $owner_id = $user_id;
    if (!empty($clean['owner_id']) && get_userdata((int) $clean['owner_id'])) {
      $owner_id = (int) $clean['owner_id'];
    }

    $inserted = $wpdb->insert($projects, array(
      'name'          => $clean['name'],
      'description'   => $clean['description'],
      'icon'          => $clean['icon'],
      'owner_id'      => $owner_id,
      'start_date'    => $clean['start_date'],
      'due_date'      => $clean['due_date'],
      'status'        => $clean['status'] === 'archived' ? 'not_started' : $clean['status'],
      'status_before' => '',
      'created_at'    => $now,
      'updated_at'    => $now,
    ), array('%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'));

    if ($inserted === false) {
      return new \WP_Error('projectplot_project_create', __('Could not create the project.', 'projectplot'), array('status' => 500));
    }

    $project_id = (int) $wpdb->insert_id;
    $member_rows = isset($params['members']) && is_array($params['members']) ? $params['members'] : array();
    if ($owner_id !== $user_id) {
      $member_rows[] = array(
        'user_id' => $user_id,
        'role'    => 'manager',
      );
    }
    self::replace_members($project_id, $owner_id, $member_rows);
    return self::get_for_user($project_id, $user_id);
  }

  /**
   * @param int   $project_id
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function update($project_id, $user_id, $params) {
    global $wpdb;
    $project_id = (int) $project_id;
    if (!self::user_can($user_id, $project_id, 'manage')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot edit this project.', 'projectplot'), array('status' => 403));
    }
    $rows = self::rows_by_ids(array($project_id));
    if (empty($rows)) {
      return new \WP_Error('projectplot_project_missing', __('Project not found.', 'projectplot'), array('status' => 404));
    }
    $current = $rows[0];
    if (!is_array($params)) {
      $params = array();
    }
    // Partial updates must keep omitted fields. A name-only save should not clear dates.
    $keep = array(
      'name'        => (string) $current['name'],
      'description' => (string) $current['description'],
      'icon'        => (string) $current['icon'],
      'status'      => (string) $current['status'],
      'start_date'  => !empty($current['start_date']) ? (string) $current['start_date'] : '',
      'due_date'    => !empty($current['due_date']) ? (string) $current['due_date'] : '',
    );
    foreach ($keep as $key => $value) {
      if (!array_key_exists($key, $params)) {
        $params[$key] = $value;
      }
    }
    $clean = self::sanitize_payload($params, false);
    if (is_wp_error($clean)) {
      return $clean;
    }

    $owner_id = (int) $current['owner_id'];
    if (array_key_exists('owner_id', $params)) {
      if (!self::user_can($user_id, $project_id, 'delete') && (int) $params['owner_id'] !== $owner_id) {
        return new \WP_Error('projectplot_project_owner', __('Only the project owner can transfer ownership.', 'projectplot'), array('status' => 403));
      }
      $next_owner = (int) $params['owner_id'];
      $owner_user = get_userdata($next_owner);
      if (!$owner_user) {
        return new \WP_Error('projectplot_project_owner', __('Choose a valid project owner.', 'projectplot'), array('status' => 400));
      }
      $owner_id = $next_owner;
    }

    $status = $clean['status'];
    $status_before = (string) $current['status_before'];
    if ($status === 'archived' && $current['status'] !== 'archived') {
      $status_before = (string) $current['status'];
    } elseif ($status !== 'archived') {
      $status_before = '';
    }

    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $updated = $wpdb->update($projects, array(
      'name'          => $clean['name'],
      'description'   => $clean['description'],
      'icon'          => $clean['icon'],
      'owner_id'      => $owner_id,
      'start_date'    => $clean['start_date'],
      'due_date'      => $clean['due_date'],
      'status'        => $status,
      'status_before' => $status_before,
      'updated_at'    => current_time('mysql'),
    ), array('id' => $project_id), array('%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s'), array('%d'));

    if ($updated === false) {
      return new \WP_Error('projectplot_project_update', __('Could not update the project.', 'projectplot'), array('status' => 500));
    }

    if (array_key_exists('members', $params) && is_array($params['members'])) {
      self::replace_members($project_id, $owner_id, $params['members']);
    } else {
      self::replace_members($project_id, $owner_id, self::members_of($project_id));
    }

    return self::get_for_user($project_id, $user_id);
  }

  /**
   * @param int $project_id
   * @param int $user_id
   * @return array|\WP_Error
   */
  public static function archive($project_id, $user_id) {
    $project = self::get_for_user($project_id, $user_id);
    if (is_wp_error($project)) {
      return $project;
    }
    if (!self::user_can($user_id, $project_id, 'manage')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot archive this project.', 'projectplot'), array('status' => 403));
    }
    $project['status'] = 'archived';
    return self::update($project_id, $user_id, $project);
  }

  /**
   * @param int $project_id
   * @param int $user_id
   * @return array|\WP_Error
   */
  public static function restore($project_id, $user_id) {
    global $wpdb;
    $project_id = (int) $project_id;
    if (!self::user_can($user_id, $project_id, 'manage')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot restore this project.', 'projectplot'), array('status' => 403));
    }
    $rows = self::rows_by_ids(array($project_id));
    if (empty($rows)) {
      return new \WP_Error('projectplot_project_missing', __('Project not found.', 'projectplot'), array('status' => 404));
    }
    $previous = (string) $rows[0]['status_before'];
    if (!isset(self::statuses()[$previous]) || $previous === 'archived') {
      $previous = 'not_started';
    }
    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $wpdb->update($projects, array(
      'status'        => $previous,
      'status_before' => '',
      'updated_at'    => current_time('mysql'),
    ), array('id' => $project_id), array('%s', '%s', '%s'), array('%d'));
    return self::get_for_user($project_id, $user_id);
  }

  /**
   * @param int  $project_id
   * @param int  $user_id
   * @param bool $delete_tasks
   * @return true|\WP_Error
   */
  public static function delete($project_id, $user_id, $delete_tasks) {
    global $wpdb;
    $project_id = (int) $project_id;
    if (!self::user_can($user_id, $project_id, 'delete')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot delete this project.', 'projectplot'), array('status' => 403));
    }
    $rows = self::rows_by_ids(array($project_id));
    if (empty($rows)) {
      return new \WP_Error('projectplot_project_missing', __('Project not found.', 'projectplot'), array('status' => 404));
    }

    $task_ids = self::task_ids_for_project($project_id);
    if ($delete_tasks) {
      foreach ($task_ids as $task_id) {
        wp_delete_post($task_id, true);
      }
    } else {
      foreach ($task_ids as $task_id) {
        delete_post_meta($task_id, '_task_project_id');
      }
    }

    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $wpdb->delete($members, array('project_id' => $project_id), array('%d'));
    $wpdb->delete($projects, array('id' => $project_id), array('%d'));
    return true;
  }

  /**
   * @param mixed $raw
   * @param int   $task_id
   * @return int|\WP_Error
   */
  public static function sanitize_task_project_id($raw, $task_id) {
    if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
      return 0;
    }
    $project_id = (int) $raw;
    if ($project_id <= 0) {
      return 0;
    }
    $rows = self::rows_by_ids(array($project_id));
    if (empty($rows)) {
      return new \WP_Error('projectplot_bad_project', __('That project does not exist.', 'projectplot'), array('status' => 400));
    }
    if (!self::user_can(get_current_user_id(), $project_id, 'edit_tasks')) {
      return new \WP_Error('projectplot_project_forbidden', __('You cannot add tasks to that project.', 'projectplot'), array('status' => 403));
    }
    $task_id = (int) $task_id;
    if ($task_id > 0) {
      $current = (int) get_post_meta($task_id, '_task_project_id', true);
      if ($current > 0 && $current !== $project_id && !self::user_can(get_current_user_id(), $current, 'edit_tasks')) {
        return new \WP_Error('projectplot_project_forbidden', __('You cannot move this task out of its project.', 'projectplot'), array('status' => 403));
      }
    }
    return $project_id;
  }

  /**
   * @param mixed $raw
   * @return string|\WP_Error
   */
  public static function sanitize_due_date($raw) {
    if ($raw === null || $raw === '') {
      return '';
    }
    $value = sanitize_text_field((string) $raw);
    $date = \DateTime::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
      return new \WP_Error('projectplot_bad_date', __('Use a valid due date.', 'projectplot'), array('status' => 400));
    }
    return $value;
  }

  /**
   * @param array $params
   * @param bool  $creating
   * @return array|\WP_Error
   */
  private static function sanitize_payload($params, $creating) {
    if (!is_array($params)) {
      $params = array();
    }
    $name = isset($params['name']) ? sanitize_text_field((string) $params['name']) : '';
    $name = trim($name);
    if ($name === '') {
      return new \WP_Error('projectplot_project_name', __('Project name is required.', 'projectplot'), array('status' => 400));
    }
    if (function_exists('mb_substr')) {
      $name = mb_substr($name, 0, 191);
    } else {
      $name = substr($name, 0, 191);
    }

    $description = isset($params['description']) ? wp_kses_post((string) $params['description']) : '';
    $icons = self::icons();
    $icon = isset($params['icon']) ? sanitize_key((string) $params['icon']) : 'folder';
    if (!in_array($icon, $icons, true)) {
      $icon = 'folder';
    }
    $statuses = self::statuses();
    $status = isset($params['status']) ? sanitize_key((string) $params['status']) : 'not_started';
    if (!isset($statuses[$status])) {
      $status = 'not_started';
    }
    if ($creating && $status === 'archived') {
      $status = 'not_started';
    }

    $start = self::nullable_date(isset($params['start_date']) ? $params['start_date'] : '');
    if (is_wp_error($start)) {
      return $start;
    }
    $due = self::nullable_date(isset($params['due_date']) ? $params['due_date'] : '');
    if (is_wp_error($due)) {
      return $due;
    }

    return array(
      'name'        => $name,
      'description' => $description,
      'icon'        => $icon,
      'status'      => $status,
      'start_date'  => $start,
      'due_date'    => $due,
      'owner_id'    => isset($params['owner_id']) ? (int) $params['owner_id'] : 0,
    );
  }

  /**
   * @param mixed $raw
   * @return string|null|\WP_Error
   */
  private static function nullable_date($raw) {
    if ($raw === null || $raw === '') {
      return null;
    }
    $value = self::sanitize_due_date($raw);
    if (is_wp_error($value)) {
      return $value;
    }
    return $value === '' ? null : $value;
  }

  /**
   * @param int[] $ids
   * @return array
   */
  private static function rows_by_ids($ids) {
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (empty($ids)) {
      return array();
    }
    $projects = '';
    $members  = '';
    self::table_names($projects, $members);
    $rows = $wpdb->get_results(
      $wpdb->prepare(
        'SELECT * FROM %i WHERE id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ') ORDER BY name ASC',
        array_merge(array($projects), $ids)
      ),
      ARRAY_A
    );
    return is_array($rows) ? $rows : array();
  }

  /**
   * @param int   $project_id
   * @param int   $owner_id
   * @param array $members
   * @return void
   */
  private static function replace_members($project_id, $owner_id, $members) {
    global $wpdb;
    $projects = '';
    $table    = '';
    self::table_names($projects, $table);
    $wpdb->delete($table, array('project_id' => (int) $project_id), array('%d'));

    $seen = array();
    $wpdb->insert($table, array(
      'project_id' => (int) $project_id,
      'user_id'    => (int) $owner_id,
      'role'       => 'owner',
    ), array('%d', '%d', '%s'));
    $seen[(int) $owner_id] = true;

    foreach ($members as $member) {
      if (!is_array($member)) {
        continue;
      }
      $user_id = isset($member['user_id']) ? (int) $member['user_id'] : 0;
      if ($user_id <= 0 || isset($seen[$user_id]) || !get_userdata($user_id)) {
        continue;
      }
      $role = isset($member['role']) ? sanitize_key((string) $member['role']) : 'member';
      if (!in_array($role, array('manager', 'member', 'viewer'), true)) {
        $role = 'member';
      }
      $wpdb->insert($table, array(
        'project_id' => (int) $project_id,
        'user_id'    => $user_id,
        'role'       => $role,
      ), array('%d', '%d', '%s'));
      $seen[$user_id] = true;
    }
  }

  /**
   * @param int $project_id
   * @return array
   */
  private static function members_of($project_id) {
    global $wpdb;
    $projects = '';
    $table    = '';
    self::table_names($projects, $table);
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT user_id, role FROM %i WHERE project_id = %d",
      $table,
      (int) $project_id
    ), ARRAY_A);
    return is_array($rows) ? $rows : array();
  }

  /**
   * @param array      $row
   * @param int        $user_id
   * @param array|null $stats
   * @return array
   */
  private static function format_project($row, $user_id, $stats) {
    $statuses = self::statuses();
    $status = (string) $row['status'];
    $members = array();
    foreach (self::members_of((int) $row['id']) as $member) {
      $brief = self::user_brief((int) $member['user_id']);
      if (!$brief) {
        continue;
      }
      $brief['role'] = (string) $member['role'];
      $members[] = $brief;
    }
    $owner = self::user_brief((int) $row['owner_id']);
    $total = $stats ? (int) $stats['total'] : 0;
    $complete = $stats ? (int) $stats['complete'] : 0;
    $overdue = $stats ? (int) $stats['overdue'] : 0;
    $role = user_can($user_id, 'manage_options') ? 'owner' : self::member_role((int) $row['id'], $user_id);
    return array(
      'id'            => (int) $row['id'],
      'name'          => (string) $row['name'],
      'description'   => (string) $row['description'],
      'icon'          => (string) $row['icon'],
      'owner_id'      => (int) $row['owner_id'],
      'owner_name'    => $owner ? $owner['name'] : '',
      'owner_avatar'  => $owner ? $owner['avatar'] : '',
      'start_date'    => $row['start_date'] ? (string) $row['start_date'] : '',
      'due_date'      => $row['due_date'] ? (string) $row['due_date'] : '',
      'status'        => $status,
      'status_label'  => isset($statuses[$status]) ? $statuses[$status] : $status,
      'role'          => $role,
      'can_manage'    => self::user_can($user_id, (int) $row['id'], 'manage'),
      'can_edit_tasks'=> self::user_can($user_id, (int) $row['id'], 'edit_tasks'),
      'can_delete'    => self::user_can($user_id, (int) $row['id'], 'delete'),
      'members'       => $members,
      'task_total'    => $total,
      'task_complete' => $complete,
      'task_overdue'  => $overdue,
      'progress'      => $total > 0 ? (int) round(($complete / $total) * 100) : 0,
    );
  }

  /**
   * @param int $user_id
   * @return array|null
   */
  private static function user_brief($user_id) {
    $user = get_userdata((int) $user_id);
    if (!$user) {
      return null;
    }
    return array(
      'user_id' => (int) $user_id,
      'name'    => (string) ($user->display_name ?: $user->user_login),
      'avatar'  => (string) (get_avatar_url($user_id, array('size' => 64)) ?: ''),
    );
  }

  /**
   * @param int[] $project_ids
   * @return array
   */
  private static function task_stats($project_ids) {
    global $wpdb;
    $project_ids = array_values(array_filter(array_map('intval', $project_ids)));
    if (empty($project_ids)) {
      return array();
    }
    $args = array(
      $wpdb->postmeta,
      $wpdb->posts,
      $wpdb->postmeta,
      '_task_status',
      $wpdb->postmeta,
      '_task_due',
      '_task_project_id',
    );
    foreach ($project_ids as $project_id) {
      $args[] = (string) $project_id;
    }
    $args[] = 'task_dbm';
    $args[] = 'publish';
    $rows = $wpdb->get_results(
      $wpdb->prepare(
        'SELECT proj.meta_value AS project_id, status.meta_value AS task_status, due.meta_value AS due_date
      FROM %i proj
      INNER JOIN %i p ON p.ID = proj.post_id
      LEFT JOIN %i status ON status.post_id = proj.post_id AND status.meta_key = %s
      LEFT JOIN %i due ON due.post_id = proj.post_id AND due.meta_key = %s
      WHERE proj.meta_key = %s AND proj.meta_value IN (' . implode(', ', array_fill(0, count($project_ids), '%s')) . ')
      AND p.post_type = %s AND p.post_status = %s',
        $args
      ),
      ARRAY_A
    );
    $today = wp_date('Y-m-d');
    $stats = array();
    foreach ((array) $rows as $row) {
      $id = (int) $row['project_id'];
      if (!isset($stats[$id])) {
        $stats[$id] = array('total' => 0, 'complete' => 0, 'overdue' => 0);
      }
      $stats[$id]['total']++;
      $task_status = (string) $row['task_status'];
      $due = (string) $row['due_date'];
      if ($task_status === 'complete') {
        $stats[$id]['complete']++;
      } elseif ($due !== '' && $due < $today) {
        $stats[$id]['overdue']++;
      }
    }
    return $stats;
  }

  /**
   * @param int $project_id
   * @return int[]
   */
  private static function task_ids_for_project($project_id) {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
      "SELECT post_id FROM %i WHERE meta_key = %s AND meta_value = %s",
      $wpdb->postmeta,
      '_task_project_id',
      (string) (int) $project_id
    ));
    $out = array();
    foreach ((array) $ids as $id) {
      $out[] = (int) $id;
    }
    return $out;
  }
}
