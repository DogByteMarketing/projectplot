<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

use DogByteMarketing\ProjectPlot\Utils;

class Analytics {

  /**
   * Date rules, in the WordPress timezone:
   * Total, status, priority, projects, workload, and tags use tasks created in the range.
   * Completed on the summary cards is the current completed status of that same created group.
   * Overdue is incomplete, due before today, and created in the range.
   * The activity chart counts created dates and recorded completion dates separately.
   * Completion performance uses a recorded completion time. It is hidden when none exist.
   * On-time figures skip tasks that have no due date.
   * Each task post is counted once, including subtasks. Parent totals are not added again.
   * Archived projects are left out unless the request includes them.
   *
   * Task posts and their meta are loaded once, then aggregated in PHP so project
   * permissions stay the same as the task list. Post meta is already indexed by post ID.
   */

  /**
   * Record a completion time only when a task changes to completed.
   *
   * Reopening a task clears the time. A later completion records a new time.
   * Saving an already completed task does not invent a timestamp.
   *
   * @param int    $post_id
   * @param string $new_status
   * @param string $previous_status
   * @return void
   */
  public static function record_status($post_id, $new_status, $previous_status) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
      return;
    }
    $new_status = (string) $new_status;
    $previous_status = (string) $previous_status;
    if ($new_status === 'complete' && $previous_status !== 'complete') {
      update_post_meta($post_id, '_task_completed_at', current_time('mysql'));
    } elseif ($new_status !== 'complete' && $previous_status === 'complete') {
      delete_post_meta($post_id, '_task_completed_at');
    }
  }

  /**
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function report($user_id, $params) {
    self::sync_recorded_completions();
    $filters = self::filters($user_id, $params);
    if (is_wp_error($filters)) {
      return $filters;
    }
    $loaded = self::load($user_id);
    $scope = array();
    foreach ($loaded['tasks'] as $task) {
      if (self::in_scope($task, $filters)) {
        $scope[] = $task;
      }
    }
    $cohort = array();
    foreach ($scope as $task) {
      if (self::in_range($task['created'], $filters['from'], $filters['to'])) {
        $cohort[] = $task;
      }
    }

    $summary = self::summary($cohort, $filters['today']);
    $activity = self::activity($scope, $filters);
    $statuses = self::statuses($cohort);
    $priorities = self::priorities($cohort);
    $projects = self::projects($loaded['projects'], $cohort, $filters);
    $workload = self::workload($cohort, $filters['today']);
    $tags = self::tags($cohort);
    $timing = self::timing($scope, $filters);
    $untracked = 0;
    foreach ($scope as $task) {
      if ($task['status'] === 'complete' && $task['completed'] === '') {
        $untracked++;
      }
    }

    return array(
      'range' => array(
        'key'         => $filters['range'],
        'label'       => $filters['label'],
        'from'        => $filters['from'],
        'to'          => $filters['to'],
        'granularity' => $filters['granularity'],
        'today'       => $filters['today'],
      ),
      'summary'    => $summary,
      'activity'   => $activity,
      'statuses'   => $statuses,
      'priorities' => $priorities,
      'projects'   => $projects,
      'workload'   => $workload,
      'tags'       => $tags,
      'timing'     => $timing,
      'untracked_completions' => $untracked,
      'definitions' => self::definitions(),
    );
  }

  /**
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  public static function export($user_id, $params) {
    self::sync_recorded_completions();
    $filters = self::filters($user_id, $params);
    if (is_wp_error($filters)) {
      return $filters;
    }
    $loaded = self::load($user_id);
    $projects = array();
    foreach ($loaded['projects'] as $project) {
      $projects[(int) $project['id']] = $project;
    }
    $rows = array();
    foreach ($loaded['tasks'] as $task) {
      if (!self::in_scope($task, $filters)) {
        continue;
      }
      if (!self::in_range($task['created'], $filters['from'], $filters['to'])) {
        continue;
      }
      $project = $task['project_id'] && isset($projects[$task['project_id']]) ? $projects[$task['project_id']] : null;
      $rows[] = array(
        $task['id'],
        self::csv_cell($task['title']),
        self::csv_cell(self::status_label($task['status'])),
        self::csv_cell(self::priority_label($task['priority'])),
        self::csv_cell($task['assignee_name']),
        self::csv_cell($project ? $project['name'] : ''),
        self::csv_cell(implode('; ', $task['tags'])),
        $task['created'],
        $task['due'],
        $task['completed'],
        self::is_overdue($task, $filters['today']) ? 'Yes' : 'No',
        $task['parent_id'] > 0 ? 'Yes' : 'No',
      );
    }

    $preamble = array(
      array('Report', 'ProjectPlot analytics'),
      array('Date range', $filters['label']),
      array('From', $filters['from']),
      array('To', $filters['to']),
      array('Assignee', self::assignee_label($filters, $loaded['tasks'])),
      array('Project', self::project_label($filters, $projects)),
      array('Tag', $filters['tag'] === '' ? 'All' : $filters['tag']),
      array('Include archived', $filters['include_archived'] ? 'Yes' : 'No'),
      array(),
      array('ID', 'Task', 'Status', 'Priority', 'Assignee', 'Project', 'Tags', 'Created', 'Due', 'Completed', 'Overdue', 'Subtask'),
    );

    $body = "\xEF\xBB\xBF";
    foreach ($preamble as $line) {
      $body .= self::csv_line($line);
    }
    foreach ($rows as $row) {
      $body .= self::csv_line($row);
    }

    $from = $filters['from'] !== '' ? $filters['from'] : 'all';
    $to = $filters['to'] !== '' ? $filters['to'] : 'time';
    return array(
      'filename' => 'projectplot-analytics-' . $from . '-' . $to . '.csv',
      'body'     => $body,
    );
  }

  /**
   * @return array
   */
  public static function definitions() {
    return array(
      'total' => 'Tasks created during the selected dates. Subtasks are included once, and a parent task is not counted again for its subtasks.',
      'completed' => 'Tasks created during the selected dates whose current status is completed.',
      'rate' => 'Completed tasks divided by tasks created in the period. An empty period is 0%.',
      'overdue' => 'Tasks created in the period that are still incomplete and due before today.',
      'activity' => 'Created uses the task creation date. Completed uses a recorded completion time, including tasks created before the period. Completions from before this was tracked are omitted.',
      'status' => 'Current status of tasks created in the period.',
      'priority' => 'Current priority of incomplete tasks created in the period.',
      'projects' => 'Accessible projects. Counts are tasks created in the period. Archived projects are excluded unless included.',
      'workload' => 'People assigned to tasks created in the period. These counts describe workload, not a productivity score.',
      'tags' => 'Tags on tasks created in the period. A task with several tags is counted once for each tag, so tag totals can be higher than the task total.',
      'timing' => 'Average time uses the recorded completion time minus the creation time. On-time figures use only tasks that also have a due date. This section stays hidden until a completion time has been recorded.',
    );
  }

  /**
   * @param int   $user_id
   * @param array $params
   * @return array|\WP_Error
   */
  private static function filters($user_id, $params) {
    if (!is_array($params)) {
      $params = array();
    }
    $today = new \DateTimeImmutable('now', wp_timezone());
    $today = $today->setTime(0, 0, 0);
    $range = isset($params['range']) ? sanitize_key((string) $params['range']) : '30';
    $labels = array(
      'today'      => 'Today',
      '7'          => 'Last 7 Days',
      '30'         => 'Last 30 Days',
      'month'      => 'This Month',
      'last_month' => 'Last Month',
      'year'       => 'This Year',
      'all'        => 'All Time',
      'custom'     => 'Custom Date Range',
    );
    if (!isset($labels[$range])) {
      $range = '30';
    }

    $from = '';
    $to = $today->format('Y-m-d');
    if ($range === 'today') {
      $from = $to;
    } elseif ($range === '7') {
      $from = $today->modify('-6 days')->format('Y-m-d');
    } elseif ($range === '30') {
      $from = $today->modify('-29 days')->format('Y-m-d');
    } elseif ($range === 'month') {
      $from = $today->modify('first day of this month')->format('Y-m-d');
    } elseif ($range === 'last_month') {
      $from = $today->modify('first day of last month')->format('Y-m-d');
      $to = $today->modify('last day of last month')->format('Y-m-d');
    } elseif ($range === 'year') {
      $from = $today->setDate((int) $today->format('Y'), 1, 1)->format('Y-m-d');
    } elseif ($range === 'all') {
      $from = '';
      $to = '';
    } else {
      $start = self::parse_date(isset($params['from']) ? $params['from'] : '');
      $end = self::parse_date(isset($params['to']) ? $params['to'] : '');
      if (!$start || !$end) {
        return new \WP_Error('projectplot_analytics_range', __('Choose a start and end date.', 'projectplot'), array('status' => 400));
      }
      if ($start > $end) {
        $swap = $start;
        $start = $end;
        $end = $swap;
      }
      $from = $start->format('Y-m-d');
      $to = $end->format('Y-m-d');
    }

    $assignee = isset($params['assignee']) ? sanitize_text_field((string) $params['assignee']) : '';
    if ($assignee !== '' && $assignee !== 'me' && $assignee !== 'none' && !ctype_digit($assignee)) {
      $assignee = '';
    }
    $project = isset($params['project']) ? sanitize_text_field((string) $params['project']) : '';
    if ($project !== '' && $project !== 'none' && !ctype_digit($project)) {
      $project = '';
    }
    if (ctype_digit($project) && (int) $project > 0 && !Projects::user_can((int) $user_id, (int) $project, 'view')) {
      return new \WP_Error('projectplot_analytics_project', __('Project not found.', 'projectplot'), array('status' => 404));
    }
    $tag = isset($params['tag']) ? sanitize_text_field((string) $params['tag']) : '';
    $tag = trim($tag);
    if (function_exists('mb_substr')) {
      $tag = mb_substr($tag, 0, 32);
    } else {
      $tag = substr($tag, 0, 32);
    }

    $days = 0;
    if ($from !== '' && $to !== '') {
      $start = new \DateTimeImmutable($from, wp_timezone());
      $end = new \DateTimeImmutable($to, wp_timezone());
      $days = (int) $start->diff($end)->days + 1;
    }
    if ($range === 'all' || $days > 180) {
      $granularity = 'month';
    } elseif ($days > 31) {
      $granularity = 'week';
    } else {
      $granularity = 'day';
    }

    return array(
      'range'            => $range,
      'label'            => $labels[$range],
      'from'             => $from,
      'to'               => $to,
      'granularity'      => $granularity,
      'today'            => $today->format('Y-m-d'),
      'assignee'         => $assignee,
      'user_id'          => (int) $user_id,
      'project'          => $project,
      'tag'              => $tag,
      'tag_key'          => strtolower($tag),
      'include_archived' => isset($params['include_archived']) && in_array((string) $params['include_archived'], array('1', 'true'), true),
    );
  }

  /**
   * @param mixed $raw
   * @return \DateTimeImmutable|null
   */
  private static function parse_date($raw) {
    $raw = is_string($raw) ? trim($raw) : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
      return null;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, wp_timezone());
    if (!$date || $date->format('Y-m-d') !== $raw) {
      return null;
    }
    return $date;
  }

  /**
   * Copy completion times that were already stored on the activity log.
   *
   * Tasks with no recorded completion event stay blank.
   *
   * @return void
   */
  private static function sync_recorded_completions() {
    if (get_option('projectplot_completion_sync') === '1') {
      return;
    }
    $ids = get_posts(array(
      'post_type'              => 'task_dbm',
      'post_status'            => 'publish',
      'posts_per_page'         => -1,
      'fields'                 => 'ids',
      'no_found_rows'          => true,
      'suppress_filters'       => false,
      'update_post_meta_cache' => true,
      'update_post_term_cache' => false,
    ));
    foreach ($ids as $post_id) {
      $post_id = (int) $post_id;
      $status = (string) get_post_meta($post_id, '_task_status', true);
      if ($status !== 'complete') {
        continue;
      }
      if ((string) get_post_meta($post_id, '_task_completed_at', true) !== '') {
        continue;
      }
      $recorded = self::completion_from_activity($post_id);
      if ($recorded !== '') {
        update_post_meta($post_id, '_task_completed_at', $recorded);
      }
    }
    update_option('projectplot_completion_sync', '1', false);
  }

  /**
   * @param int $post_id
   * @return string
   */
  private static function completion_from_activity($post_id) {
    $log = get_post_meta((int) $post_id, '_task_activity', true);
    if (!is_array($log)) {
      return '';
    }
    foreach ($log as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $action = isset($entry['action']) ? (string) $entry['action'] : '';
      $to = isset($entry['to']) ? (string) $entry['to'] : '';
      $at = isset($entry['at']) ? (string) $entry['at'] : '';
      if ($action !== 'status' || $to !== 'complete' || $at === '') {
        continue;
      }
      try {
        $when = new \DateTimeImmutable($at);
      } catch (\Exception $e) {
        continue;
      }
      return $when->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
    }
    return '';
  }

  /**
   * @param int $user_id
   * @return array
   */
  private static function load($user_id) {
    $ids = get_posts(array(
      'post_type'              => 'task_dbm',
      'post_status'            => 'publish',
      'posts_per_page'         => -1,
      'fields'                 => 'ids',
      'orderby'                => 'ID',
      'order'                  => 'ASC',
      'no_found_rows'          => true,
      'suppress_filters'       => false,
      'update_post_meta_cache' => false,
      'update_post_term_cache' => false,
    ));
    if ($ids) {
      _prime_post_caches($ids, false, true);
    }
    $allowed = array();
    if (!user_can((int) $user_id, 'manage_options')) {
      foreach (Projects::project_ids_for_user((int) $user_id) as $project_id) {
        $allowed[(int) $project_id] = true;
      }
    }
    $admin = user_can((int) $user_id, 'manage_options');
    $projects = Projects::list_for_user((int) $user_id);
    $project_map = array();
    foreach ($projects as $project) {
      $project_map[(int) $project['id']] = $project;
    }
    $tasks = array();
    $seen = array();
    foreach ($ids as $post_id) {
      $post_id = (int) $post_id;
      if (isset($seen[$post_id])) {
        continue;
      }
      $seen[$post_id] = true;
      $post = get_post($post_id);
      if (!$post) {
        continue;
      }
      $project_id = (int) get_post_meta($post_id, '_task_project_id', true);
      if ($project_id > 0 && !$admin && empty($allowed[$project_id])) {
        continue;
      }
      $assignee_meta = get_post_meta($post_id, '_task_assignee', true);
      $assignee_id = ($assignee_meta !== '' && $assignee_meta !== false) ? (int) $assignee_meta : (int) $post->post_author;
      $user = $assignee_id > 0 ? get_userdata($assignee_id) : false;
      $project = $project_id > 0 && isset($project_map[$project_id]) ? $project_map[$project_id] : null;
      $tasks[] = array(
        'id'            => $post_id,
        'title'         => (string) $post->post_title,
        'status'        => (string) get_post_meta($post_id, '_task_status', true),
        'priority'      => (string) get_post_meta($post_id, '_task_priority', true),
        'assignee_id'   => $assignee_id > 0 ? $assignee_id : 0,
        'assignee_name' => $user ? (string) ($user->display_name ?: $user->user_login) : '',
        'avatar'        => $assignee_id > 0 ? (string) (get_avatar_url($assignee_id, array('size' => 64)) ?: '') : '',
        'project_id'    => $project ? $project_id : ($project_id > 0 ? $project_id : 0),
        'archived'      => $project && $project['status'] === 'archived',
        'created'       => substr((string) $post->post_date, 0, 10),
        'created_at'    => (string) $post->post_date,
        'due'           => (string) get_post_meta($post_id, '_task_due', true),
        'completed'     => (string) get_post_meta($post_id, '_task_completed_at', true),
        'tags'          => self::tag_list($post_id),
        'parent_id'     => (int) get_post_meta($post_id, '_task_parent_id', true),
      );
    }
    return array(
      'tasks'    => $tasks,
      'projects' => $projects,
    );
  }

  /**
   * @param int $post_id
   * @return string[]
   */
  private static function tag_list($post_id) {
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
    foreach ($items as $item) {
      if (!is_string($item) && !is_numeric($item)) {
        continue;
      }
      $tag = trim(sanitize_text_field((string) $item));
      if ($tag !== '') {
        $out[] = $tag;
      }
    }
    return $out;
  }

  /**
   * @param array $task
   * @param array $filters
   * @return bool
   */
  private static function in_scope($task, $filters) {
    if (!$filters['include_archived'] && $task['archived'] && (string) $filters['project'] !== (string) $task['project_id']) {
      return false;
    }
    if ($filters['assignee'] === 'none' && $task['assignee_id'] > 0) {
      return false;
    }
    if ($filters['assignee'] === 'me' && $task['assignee_id'] !== (int) $filters['user_id']) {
      return false;
    }
    if (ctype_digit((string) $filters['assignee']) && $task['assignee_id'] !== (int) $filters['assignee']) {
      return false;
    }
    if ($filters['project'] === 'none' && $task['project_id'] > 0) {
      return false;
    }
    if (ctype_digit((string) $filters['project']) && $task['project_id'] !== (int) $filters['project']) {
      return false;
    }
    if ($filters['tag_key'] !== '') {
      $found = false;
      foreach ($task['tags'] as $tag) {
        if (strtolower($tag) === $filters['tag_key']) {
          $found = true;
        }
      }
      if (!$found) {
        return false;
      }
    }
    return true;
  }

  /**
   * @param string $ymd
   * @param string $from
   * @param string $to
   * @return bool
   */
  private static function in_range($ymd, $from, $to) {
    if ($ymd === '') {
      return false;
    }
    if ($from !== '' && $ymd < $from) {
      return false;
    }
    if ($to !== '' && $ymd > $to) {
      return false;
    }
    return true;
  }

  /**
   * @param array  $task
   * @param string $today
   * @return bool
   */
  private static function is_overdue($task, $today) {
    return $task['status'] !== 'complete' && $task['due'] !== '' && $task['due'] < $today;
  }

  /**
   * @param array  $cohort
   * @param string $today
   * @return array
   */
  private static function summary($cohort, $today) {
    $total = count($cohort);
    $completed = 0;
    $overdue = 0;
    foreach ($cohort as $task) {
      if ($task['status'] === 'complete') {
        $completed++;
      } elseif (self::is_overdue($task, $today)) {
        $overdue++;
      }
    }
    return array(
      'total'     => $total,
      'completed' => $completed,
      'rate'      => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
      'overdue'   => $overdue,
    );
  }

  /**
   * @param array $scope
   * @param array $filters
   * @return array
   */
  private static function activity($scope, $filters) {
    $from = $filters['from'];
    $to = $filters['to'];
    if ($from === '' || $to === '') {
      $from = '';
      $to = '';
      foreach ($scope as $task) {
        foreach (array($task['created'], substr($task['completed'], 0, 10)) as $ymd) {
          if ($ymd === '') {
            continue;
          }
          if ($from === '' || $ymd < $from) {
            $from = $ymd;
          }
          if ($to === '' || $ymd > $to) {
            $to = $ymd;
          }
        }
      }
    }
    if ($from === '' || $to === '') {
      return array();
    }
    $buckets = self::buckets($from, $to, $filters['granularity']);
    foreach ($scope as $task) {
      $created = $task['created'];
      if (isset($buckets[$created]) || self::bucket_key($created, $filters['granularity']) !== '') {
        $key = self::bucket_key($created, $filters['granularity']);
        if (isset($buckets[$key]) && self::in_range($created, $filters['from'], $filters['to'])) {
          $buckets[$key]['created']++;
        }
      }
      $done = substr($task['completed'], 0, 10);
      if ($done !== '') {
        $key = self::bucket_key($done, $filters['granularity']);
        if (isset($buckets[$key]) && self::in_range($done, $filters['from'], $filters['to'])) {
          $buckets[$key]['completed']++;
        }
      }
    }
    return array_values($buckets);
  }

  /**
   * @param string $from
   * @param string $to
   * @param string $granularity
   * @return array
   */
  private static function buckets($from, $to, $granularity) {
    $cursor = new \DateTimeImmutable($from, wp_timezone());
    $end = new \DateTimeImmutable($to, wp_timezone());
    $out = array();
    $guard = 0;
    while ($cursor <= $end && $guard < 800) {
      $key = self::bucket_key($cursor->format('Y-m-d'), $granularity);
      if ($key !== '' && !isset($out[$key])) {
        $label_date = $granularity === 'day' ? $cursor : self::parse_date($granularity === 'month' ? $cursor->format('Y-m-01') : $key);
        $out[$key] = array(
          'key'       => $key,
          'label'     => self::bucket_label($label_date ? $label_date : $cursor, $granularity),
          'created'   => 0,
          'completed' => 0,
        );
      }
      if ($granularity === 'month') {
        $cursor = $cursor->modify('first day of next month');
      } elseif ($granularity === 'week') {
        $cursor = $cursor->modify('+7 days');
      } else {
        $cursor = $cursor->modify('+1 day');
      }
      $guard++;
    }
    return $out;
  }

  /**
   * @param string $ymd
   * @param string $granularity
   * @return string
   */
  private static function bucket_key($ymd, $granularity) {
    $date = self::parse_date($ymd);
    if (!$date) {
      return '';
    }
    if ($granularity === 'month') {
      return $date->format('Y-m');
    }
    if ($granularity === 'week') {
      $start = (int) get_option('start_of_week', 1);
      $day = (int) $date->format('w');
      $diff = ($day - $start + 7) % 7;
      return $date->modify('-' . $diff . ' days')->format('Y-m-d');
    }
    return $date->format('Y-m-d');
  }

  /**
   * @param \DateTimeImmutable $date
   * @param string             $granularity
   * @return string
   */
  private static function bucket_label($date, $granularity) {
    if ($granularity === 'month') {
      return wp_date('M Y', $date->getTimestamp());
    }
    return wp_date('M j', $date->getTimestamp());
  }

  /**
   * @param array $cohort
   * @return array
   */
  private static function statuses($cohort) {
    $order = array('to_do', 'in_progress', 'complete');
    $counts = array('to_do' => 0, 'in_progress' => 0, 'complete' => 0);
    foreach ($cohort as $task) {
      if (isset($counts[$task['status']])) {
        $counts[$task['status']]++;
      }
    }
    $total = count($cohort);
    $out = array();
    $used = 0;
    $last = count($order) - 1;
    foreach ($order as $index => $key) {
      if ($index === $last) {
        $percent = $total > 0 ? max(0, 100 - $used) : 0;
      } else {
        $percent = $total > 0 ? (int) round(($counts[$key] / $total) * 100) : 0;
        $used += $percent;
      }
      $out[] = array(
        'key'     => $key,
        'label'   => self::status_label($key),
        'count'   => $counts[$key],
        'percent' => $percent,
      );
    }
    return $out;
  }

  /**
   * @param array $cohort
   * @return array
   */
  private static function priorities($cohort) {
    $counts = array('1' => 0, '2' => 0, '3' => 0, '4' => 0);
    foreach ($cohort as $task) {
      if ($task['status'] === 'complete') {
        continue;
      }
      if (isset($counts[$task['priority']])) {
        $counts[$task['priority']]++;
      }
    }
    $out = array();
    foreach (array('1', '2', '3', '4') as $key) {
      $out[] = array(
        'key'   => $key,
        'label' => self::priority_label($key),
        'count' => $counts[$key],
      );
    }
    return $out;
  }

  /**
   * @param array $projects
   * @param array $cohort
   * @param array $filters
   * @return array
   */
  private static function projects($projects, $cohort, $filters) {
    $stats = array();
    foreach ($cohort as $task) {
      $id = (int) $task['project_id'];
      if ($id <= 0) {
        continue;
      }
      if (!isset($stats[$id])) {
        $stats[$id] = array('total' => 0, 'completed' => 0, 'incomplete' => 0, 'overdue' => 0);
      }
      $stats[$id]['total']++;
      if ($task['status'] === 'complete') {
        $stats[$id]['completed']++;
      } else {
        $stats[$id]['incomplete']++;
        if (self::is_overdue($task, $filters['today'])) {
          $stats[$id]['overdue']++;
        }
      }
    }
    $out = array();
    foreach ($projects as $project) {
      if ($project['status'] === 'archived' && !$filters['include_archived'] && (string) $filters['project'] !== (string) $project['id']) {
        continue;
      }
      if ($filters['project'] === 'none') {
        continue;
      }
      if (ctype_digit((string) $filters['project']) && (int) $project['id'] !== (int) $filters['project']) {
        continue;
      }
      $stat = isset($stats[(int) $project['id']]) ? $stats[(int) $project['id']] : array('total' => 0, 'completed' => 0, 'incomplete' => 0, 'overdue' => 0);
      $out[] = array(
        'id'         => (int) $project['id'],
        'name'       => (string) $project['name'],
        'status'     => (string) $project['status'],
        'due_date'   => (string) $project['due_date'],
        'total'      => $stat['total'],
        'completed'  => $stat['completed'],
        'incomplete' => $stat['incomplete'],
        'overdue'    => $stat['overdue'],
        'rate'       => $stat['total'] > 0 ? (int) round(($stat['completed'] / $stat['total']) * 100) : 0,
      );
    }
    return $out;
  }

  /**
   * @param array  $cohort
   * @param string $today
   * @return array
   */
  private static function workload($cohort, $today) {
    $people = array();
    foreach ($cohort as $task) {
      $id = (int) $task['assignee_id'];
      if (!isset($people[$id])) {
        $people[$id] = array(
          'id'         => $id,
          'name'       => $id > 0 ? ($task['assignee_name'] !== '' ? $task['assignee_name'] : __('Unknown', 'projectplot')) : __('Unassigned', 'projectplot'),
          'avatar'     => $id > 0 ? $task['avatar'] : '',
          'assigned'   => 0,
          'incomplete' => 0,
          'completed'  => 0,
          'overdue'    => 0,
        );
      }
      $people[$id]['assigned']++;
      if ($task['status'] === 'complete') {
        $people[$id]['completed']++;
      } else {
        $people[$id]['incomplete']++;
        if (self::is_overdue($task, $today)) {
          $people[$id]['overdue']++;
        }
      }
    }
    $out = array_values($people);
    usort($out, function ($a, $b) {
      if ($a['incomplete'] === $b['incomplete']) {
        return strcasecmp($a['name'], $b['name']);
      }
      return $b['incomplete'] - $a['incomplete'];
    });
    return $out;
  }

  /**
   * @param array $cohort
   * @return array
   */
  private static function tags($cohort) {
    global $wpdb;
    $colors = array();
    $table = $wpdb->prefix . 'projectplot_tags';
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found === $table) {
      $rows = $wpdb->get_results($wpdb->prepare('SELECT name_key, color FROM %i', $table), ARRAY_A);
      foreach ((array) $rows as $row) {
        $colors[(string) $row['name_key']] = (string) $row['color'];
      }
    }
    $counts = array();
    $names = array();
    foreach ($cohort as $task) {
      $seen = array();
      foreach ($task['tags'] as $tag) {
        $key = strtolower($tag);
        if ($key === '' || isset($seen[$key])) {
          continue;
        }
        $seen[$key] = true;
        if (!isset($counts[$key])) {
          $counts[$key] = 0;
          $names[$key] = $tag;
        }
        $counts[$key]++;
      }
    }
    $out = array();
    foreach ($counts as $key => $count) {
      $out[] = array(
        'name'  => $names[$key],
        'color' => isset($colors[$key]) ? $colors[$key] : 'primary',
        'count' => $count,
      );
    }
    usort($out, function ($a, $b) {
      if ($a['count'] === $b['count']) {
        return strcasecmp($a['name'], $b['name']);
      }
      return $b['count'] - $a['count'];
    });
    return array_slice($out, 0, 10);
  }

  /**
   * @param array $scope
   * @param array $filters
   * @return array|null
   */
  private static function timing($scope, $filters) {
    $seconds = array();
    $on_time = 0;
    $late = 0;
    foreach ($scope as $task) {
      $done = substr($task['completed'], 0, 10);
      if ($done === '' || !self::in_range($done, $filters['from'], $filters['to'])) {
        continue;
      }
      try {
        $created = new \DateTimeImmutable($task['created_at'], wp_timezone());
        $finished = new \DateTimeImmutable($task['completed'], wp_timezone());
      } catch (\Exception $e) {
        continue;
      }
      $delta = $finished->getTimestamp() - $created->getTimestamp();
      $seconds[] = $delta > 0 ? $delta : 0;
      if ($task['due'] === '') {
        continue;
      }
      if ($done <= $task['due']) {
        $on_time++;
      } else {
        $late++;
      }
    }
    if (count($seconds) === 0) {
      return null;
    }
    $average = (int) round(array_sum($seconds) / count($seconds));
    $due_total = $on_time + $late;
    return array(
      'tracked'       => count($seconds),
      'average_label' => self::duration_label($average),
      'on_time'       => $due_total > 0 ? $on_time : null,
      'late'          => $due_total > 0 ? $late : null,
      'on_time_rate'  => $due_total > 0 ? (int) round(($on_time / $due_total) * 100) : null,
    );
  }

  /**
   * @param int $seconds
   * @return string
   */
  private static function duration_label($seconds) {
    $days = (int) floor($seconds / 86400);
    $hours = (int) floor(($seconds % 86400) / 3600);
    if ($days > 1) {
      return $days . ' days';
    }
    if ($days === 1) {
      return '1 day';
    }
    if ($hours > 1) {
      return $hours . ' hours';
    }
    if ($hours === 1) {
      return '1 hour';
    }
    return 'Under 1 hour';
  }

  /**
   * @param string $status
   * @return string
   */
  private static function status_label($status) {
    $labels = Utils::get_statuses();
    return isset($labels[$status]) ? $labels[$status] : $status;
  }

  /**
   * @param string $priority
   * @return string
   */
  private static function priority_label($priority) {
    $labels = Utils::get_priorities();
    $key = (int) $priority;
    return isset($labels[$key]) ? $labels[$key] : $priority;
  }

  /**
   * @param array $filters
   * @param array $tasks
   * @return string
   */
  private static function assignee_label($filters, $tasks) {
    if ($filters['assignee'] === '' ) {
      return 'All';
    }
    if ($filters['assignee'] === 'me') {
      return 'Me';
    }
    if ($filters['assignee'] === 'none') {
      return 'Unassigned';
    }
    foreach ($tasks as $task) {
      if ($task['assignee_id'] === (int) $filters['assignee']) {
        return $task['assignee_name'] !== '' ? $task['assignee_name'] : 'User';
      }
    }
    $user = get_userdata((int) $filters['assignee']);
    return $user ? (string) ($user->display_name ?: $user->user_login) : 'User';
  }

  /**
   * @param array $filters
   * @param array $projects
   * @return string
   */
  private static function project_label($filters, $projects) {
    if ($filters['project'] === '') {
      return 'All';
    }
    if ($filters['project'] === 'none') {
      return 'No project';
    }
    $id = (int) $filters['project'];
    return isset($projects[$id]) ? (string) $projects[$id]['name'] : 'Project';
  }

  /**
   * @param string $value
   * @return string
   */
  private static function csv_cell($value) {
    $value = str_replace(array("\r", "\n"), ' ', (string) $value);
    if (preg_match('/^[\t ]*[=+\-@]/', $value)) {
      $value = "'" . $value;
    }
    return $value;
  }

  /**
   * One CSV record. Matches fputcsv quoting without a filesystem stream.
   *
   * @param array $fields
   * @return string
   */
  private static function csv_line($fields) {
    if (!is_array($fields) || empty($fields)) {
      return "\n";
    }
    $cells = array();
    foreach ($fields as $field) {
      $field = (string) $field;
      if (strpbrk($field, ",\"\r\n") !== false) {
        $field = '"' . str_replace('"', '""', $field) . '"';
      }
      $cells[] = $field;
    }
    return implode(',', $cells) . "\n";
  }

}
