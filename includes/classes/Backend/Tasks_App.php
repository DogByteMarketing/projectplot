<?php

namespace DogByteMarketing\ProjectPlot\Backend;

use DogByteMarketing\ProjectPlot\Utils;

if (!defined('ABSPATH')) exit;

/**
 * Tasks admin overlay app (mirrors the desktop app via REST).
 */
class Tasks_App {

  /**
   * Full path and filename of plugin.
   *
   * @var string
   */
  private $plugin;

  /**
   * Plugin version.
   *
   * @var string
   */
  private $version;

  /**
   * @param string $plugin
   * @param string $version
   */
  public function __construct($plugin, $version) {
    $this->plugin  = $plugin;
    $this->version = $version;
  }

  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('admin_menu', array($this, 'remove_add_new_submenu'), 999);
    add_action('admin_bar_menu', array($this, 'remove_admin_bar_new_task'), 999);
    add_action('admin_bar_menu', array($this, 'add_admin_bar_tasks_link'), 80);
    add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    add_action('admin_footer', array($this, 'render_overlay_mount'));
    add_action('load-edit.php', array($this, 'maybe_redirect_all_tasks'));
    add_action('load-post-new.php', array($this, 'maybe_redirect_post_new'));
    add_action('load-post.php', array($this, 'maybe_redirect_post_edit'));
  }

  /**
   * Remove "Add New Task" from the Tasks submenu.
   *
   * @return void
   */
  public function remove_add_new_submenu() {
    remove_submenu_page('edit.php?post_type=task_dbm', 'post-new.php?post_type=task_dbm');
  }

  /**
   * Remove "Task" from the admin bar New menu.
   *
   * @param  \WP_Admin_Bar $wp_admin_bar
   * @return void
   */
  public function remove_admin_bar_new_task($wp_admin_bar) {
    $wp_admin_bar->remove_node('new-task_dbm');
  }

  /**
   * Add a "Tasks" link to the admin bar that opens the overlay.
   *
   * @param  \WP_Admin_Bar $wp_admin_bar
   * @return void
   */
  public function add_admin_bar_tasks_link($wp_admin_bar) {
    if (!current_user_can('edit_posts')) {
      return;
    }

    if (!Utils::is_plugin_enabled()) {
      return;
    }

    if (!Utils::shows_admin_bar_tasks(get_current_user_id())) {
      return;
    }

    $wp_admin_bar->add_node(array(
      'id'    => 'projectplot-tasks',
      'title' => __('Tasks', 'projectplot'),
      'href'  => self::overlay_url(),
      'meta'  => array(
        'class'   => 'pp-admin-bar-tasks',
        'onclick' => 'if(window.ProjectPlotTasksApp){window.ProjectPlotTasksApp.open(0);return false;}',
      ),
    ));
  }

  /**
   * Open-tasks entry URL on the dashboard (overlay auto-opens).
   *
   * @param int  $task_id Optional task to open.
   * @param bool $create  When true, open the create-task quick-add popup.
   * @return string
   */
  public static function overlay_url($task_id = 0, $create = false) {
    $args = array('pp_tasks' => '1');
    if ($task_id > 0) {
      $args['pp_task'] = (int) $task_id;
    }
    if ($create) {
      $args['pp_create'] = '1';
    }
    return add_query_arg($args, admin_url('index.php'));
  }

  /**
   * Instance wrapper for overlay entry URLs.
   *
   * @param int  $task_id Optional task to open.
   * @param bool $create  When true, open the create-task quick-add popup.
   * @return string
   */
  private function overlay_entry_url($task_id = 0, $create = false) {
    return self::overlay_url($task_id, $create);
  }

  /**
   * Redirect classic Add New to overlay create popup.
   *
   * @return void
   */
  public function maybe_redirect_post_new() {
    if (!$this->can_use_overlay()) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin routing via query args; redirect only.
    $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
    if ($post_type !== 'task_dbm') {
      return;
    }

    wp_safe_redirect($this->overlay_entry_url(0, true));
    exit;
  }

  /**
   * Redirect classic task edit into the overlay with a deep-link.
   *
   * @return void
   */
  public function maybe_redirect_post_edit() {
    if (!$this->can_use_overlay()) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin routing via query args; redirect only.
    if (!isset($_GET['post'], $_GET['action']) || sanitize_key(wp_unslash($_GET['action'])) !== 'edit') {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin routing via query args; redirect only.
    $post_id = absint(wp_unslash($_GET['post']));
    $post    = get_post($post_id);
    if (!$post || $post->post_type !== 'task_dbm') {
      return;
    }

    wp_safe_redirect($this->overlay_entry_url($post_id));
    exit;
  }

  /**
   * Redirect All Tasks list URL to dashboard with overlay flag.
   *
   * Menu clicks are intercepted in JS and do not hit this path.
   *
   * @return void
   */
  public function maybe_redirect_all_tasks() {
    if (!$this->can_use_overlay() || !$this->is_all_tasks_screen()) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin routing via query args; redirect only.
    $task_id = isset($_GET['task']) ? absint(wp_unslash($_GET['task'])) : 0;
    wp_safe_redirect($this->overlay_entry_url($task_id));
    exit;
  }

  /**
   * Whether the current request is All Tasks (not Settings).
   *
   * @return bool
   */
  private function is_all_tasks_screen() {
    if (!is_admin()) {
      return false;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen detection via query args only.
    $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
    if ($post_type !== 'task_dbm') {
      return false;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen detection via query args only.
    if (isset($_GET['page'])) {
      return false;
    }

    return true;
  }

  /**
   * Enqueue overlay assets on admin screens for editors.
   *
   * @return void
   */
  public function enqueue_admin_assets() {
    if (!$this->can_use_overlay()) {
      return;
    }

    $style_path = plugin_dir_path($this->plugin) . 'assets/css/backend/tasks-app.css';
    $script_path = plugin_dir_path($this->plugin) . 'assets/js/backend/tasks-app.bundle.js';
    $style_ver  = file_exists($style_path) ? (string) filemtime($style_path) : $this->version;
    $script_ver = file_exists($script_path) ? (string) filemtime($script_path) : $this->version;

    wp_enqueue_style(
      'projectplot-tasks-app',
      plugins_url('/assets/css/backend/tasks-app.css', $this->plugin),
      array(),
      $style_ver
    );

    wp_enqueue_media();

    wp_enqueue_script(
      'projectplot-tasks-app',
      plugins_url('/assets/js/backend/tasks-app.bundle.js', $this->plugin),
      array(),
      $script_ver,
      true
    );

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only overlay bootstrap from query args.
    $auto_open = isset($_GET['pp_tasks']) && sanitize_text_field(wp_unslash($_GET['pp_tasks'])) === '1';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only overlay bootstrap from query args.
    $task_id   = isset($_GET['pp_task']) ? absint(wp_unslash($_GET['pp_task'])) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only overlay bootstrap from query args.
    $auto_create = isset($_GET['pp_create']) && sanitize_text_field(wp_unslash($_GET['pp_create'])) === '1';

    $can_manage = current_user_can('manage_options');
    $can_edit   = current_user_can('edit_posts');
    $settings   = $can_edit ? Utils::get_settings_payload_for_user(get_current_user_id()) : null;

    wp_localize_script(
      'projectplot-tasks-app',
      'ProjectPlotTasks',
      array(
        'restUrl'     => esc_url_raw(rest_url('projectplot/v1')),
        'nonce'       => wp_create_nonce('wp_rest'),
        'adminUrl'    => admin_url(),
        'iconUrl'     => plugins_url('/assets/projectplot.png', $this->plugin),
        'autoOpen'    => $auto_open,
        'autoCreate'  => $auto_create,
        'openTaskId'  => $task_id > 0 ? $task_id : 0,
        'overlayMode' => true,
        'canManageSettings' => $can_manage,
        'canEditSettings'   => $can_edit,
        'pluginEnabled' => Utils::is_plugin_enabled(),
        'timezone'    => wp_timezone_string(),
        'today'       => current_time('Y-m-d'),
        'shortcutNewTask' => Utils::get_user_shortcut_new_task(get_current_user_id()),
        'settings' => $settings,
        'support'  => array(
          'pluginVersion' => $this->version,
          'wpVersion'     => get_bloginfo('version'),
          'phpVersion'    => PHP_VERSION,
        ),
        'projects' => Projects::nav_for_user(get_current_user_id()),
        'currentUser' => is_user_logged_in() ? array(
          'id'           => (int) get_current_user_id(),
          'name'         => (string) wp_get_current_user()->user_login,
          'display_name' => (string) (wp_get_current_user()->display_name ?: wp_get_current_user()->user_login),
          'avatar'       => get_avatar_url(get_current_user_id(), array('size' => 64)) ?: '',
        ) : null,
        'statuses'    => array(
          'to_do'       => __('To Do', 'projectplot'),
          'in_progress' => __('In Progress', 'projectplot'),
          'complete'    => __('Complete', 'projectplot'),
        ),
        'priorities'  => array(
          '1' => __('Urgent', 'projectplot'),
          '2' => __('High', 'projectplot'),
          '3' => __('Normal', 'projectplot'),
          '4' => __('Low', 'projectplot'),
        ),
        'i18n'        => array(
          'appName'       => __('ProjectPlot', 'projectplot'),
          'tasks'         => __('Tasks', 'projectplot'),
          'myTasks'       => __('My Tasks', 'projectplot'),
          'allTasks'      => __('All Tasks', 'projectplot'),
          'workspace'     => __('Workspace', 'projectplot'),
          'organization'  => __('Organization', 'projectplot'),
          'overview'      => __('Overview', 'projectplot'),
          'management'    => __('Management', 'projectplot'),
          'dashboard'     => __('Dashboard', 'projectplot'),
          'inbox'         => __('Inbox', 'projectplot'),
          'analytics'     => __('Analytics', 'projectplot'),
          'projects'      => __('Projects', 'projectplot'),
          'calendar'      => __('Calendar', 'projectplot'),
          'reports'       => __('Reports', 'projectplot'),
          'team'          => __('Team', 'projectplot'),
          'tags'          => __('Tags', 'projectplot'),
          'collapse'      => __('Collapse', 'projectplot'),
          'sectionEmpty'  => __('Nothing here yet.', 'projectplot'),
          'list'          => __('List', 'projectplot'),
          'board'         => __('Board', 'projectplot'),
          'settings'      => __('Settings', 'projectplot'),
          'support'       => __('Support', 'projectplot'),
          'exitAdmin'     => __('Close', 'projectplot'),
          'addTask'       => __('Add Task', 'projectplot'),
          'refresh'       => __('Refresh', 'projectplot'),
          'task'          => __('Task', 'projectplot'),
          'date'          => __('Date', 'projectplot'),
          'status'        => __('Status', 'projectplot'),
          'priority'      => __('Priority', 'projectplot'),
          'assignee'      => __('Assignee', 'projectplot'),
          'activity'      => __('Activity', 'projectplot'),
          'title'         => __('Title', 'projectplot'),
          'description'   => __('Description', 'projectplot'),
          'subtasks'      => __('Subtasks', 'projectplot'),
          'addSubtask'    => __('Add subtask', 'projectplot'),
          'save'          => __('Save', 'projectplot'),
          'update'        => __('Update Task', 'projectplot'),
          'create'        => __('Add Task', 'projectplot'),
          'cancel'        => __('Cancel', 'projectplot'),
          'delete'        => __('Delete', 'projectplot'),
          'loading'       => __('Loading tasks…', 'projectplot'),
          'empty'         => __('No tasks yet. Add one to get started.', 'projectplot'),
          'error'         => __('Something went wrong.', 'projectplot'),
          'deleteConfirm' => __('Delete this task?', 'projectplot'),
          'deleteCascade' => __('Delete this task and its subtasks?', 'projectplot'),
          /* translators: 1: completed subtask count, 2: total subtask count */
          'completeOf'    => __('%1$s/%2$s complete', 'projectplot'),
        ),
      )
    );
  }

  /**
   * Mount point for the Tasks overlay.
   *
   * @return void
   */
  public function render_overlay_mount() {
    if (!$this->can_use_overlay()) {
      return;
    }
    ?>
    <div id="projectplot-tasks-overlay" class="pp-tasks-overlay" hidden>
      <div id="projectplot-tasks-root" class="pp-shell" aria-live="polite"></div>
    </div>
    <?php
  }

  /**
   * Editors can use the overlay while the plugin is on.
   * Admins can still open it when it is off so they can turn it back on.
   *
   * @return bool
   */
  private function can_use_overlay() {
    if (!current_user_can('edit_posts')) {
      return false;
    }

    return Utils::is_plugin_enabled() || current_user_can('manage_options');
  }

}
