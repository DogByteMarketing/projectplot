<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

use DogByteMarketing\ProjectPlot\Log;
use DogByteMarketing\ProjectPlot\Utils;

class API {

  /**
	 * Full path and filename of plugin.
	 *
	 * @var string $version Full path and filename of plugin.
	 */
  private $plugin;

	/**
	 * The version of this plugin.
	 *
	 * @var string $version The current version of this plugin.
	 */
	private $version;

	/**
	 * The token
	 *
	 * @var string $token The token.
	 */
	private $token;
  
  /**
   * __construct
   *
   * @return void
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
    add_action('rest_api_init', array($this, 'register_routes'));
    add_action('profile_update', array($this, 'maybe_bump_token_version_on_profile_update'), 10, 2);
    add_action('after_password_reset', array($this, 'bump_token_version_for_user'), 10, 1);
  }

  /**
   * Invalidate JWTs when the WordPress password hash changes.
   *
   * @param int      $user_id
   * @param \WP_User $old_user
   * @return void
   */
  public function maybe_bump_token_version_on_profile_update($user_id, $old_user) {
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !($old_user instanceof \WP_User)) {
      return;
    }
    $user = get_userdata($user_id);
    if (!$user) {
      return;
    }
    if ((string) $old_user->user_pass !== (string) $user->user_pass) {
      JWT::bump_token_version($user_id);
    }
  }

  /**
   * @param \WP_User $user
   * @return void
   */
  public function bump_token_version_for_user($user) {
    if ($user instanceof \WP_User) {
      JWT::bump_token_version((int) $user->ID);
    }
  }

  public function register_routes() {
    register_rest_route('projectplot/v1', '/auth/login', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'auth_login'),
      'permission_callback' => '__return_true',
    ));

    register_rest_route('projectplot/v1', '/users', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_assignable_users'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tasks', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_tasks'),
      'permission_callback' => array($this, 'validate_request_auth'),
      'args'                => array(
        'status' => array(
          'required'          => false,
          'sanitize_callback' => 'sanitize_text_field',
        ),
      ),
    ));

    register_rest_route('projectplot/v1', '/tasks', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'create_task'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tasks/export', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'export_tasks'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tasks/import', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'import_tasks'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_projects'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'create_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects/(?P<id>\d+)', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects/(?P<id>\d+)', array(
      'methods'             => 'PATCH',
      'callback'            => array($this, 'update_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects/(?P<id>\d+)/archive', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'archive_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects/(?P<id>\d+)/restore', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'restore_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/projects/(?P<id>\d+)', array(
      'methods'             => 'DELETE',
      'callback'            => array($this, 'delete_project'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_tags'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'create_tag'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags/unused', array(
      'methods'             => 'DELETE',
      'callback'            => array($this, 'delete_unused_tags'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags/(?P<id>\d+)', array(
      'methods'             => 'PATCH',
      'callback'            => array($this, 'update_tag'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags/(?P<id>\d+)', array(
      'methods'             => 'DELETE',
      'callback'            => array($this, 'delete_tag'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/tags/(?P<id>\d+)/merge', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'merge_tag'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/analytics', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_analytics'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    register_rest_route('projectplot/v1', '/analytics/export', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'export_analytics'),
      'permission_callback' => array($this, 'validate_request_auth'),
    ));

    if (!has_filter('rest_pre_serve_request', array(__CLASS__, 'serve_analytics_csv'))) {
      add_filter('rest_pre_serve_request', array(__CLASS__, 'serve_analytics_csv'), 10, 3);
    }

    register_rest_route('projectplot/v1', '/tasks/(?P<id>\d+)', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_task'),
      'permission_callback' => array($this, 'validate_request_auth'),
      'args'                => array(
        'id' => array(
          'required'          => true,
          'validate_callback' => function($param) { return is_numeric($param); },
        ),
      ),
    ));

    register_rest_route('projectplot/v1', '/tasks/(?P<id>\d+)', array(
      'methods'             => 'PATCH',
      'callback'            => array($this, 'update_task'),
      'permission_callback' => array($this, 'validate_request_auth'),
      'args'                => array(
        'id' => array(
          'required'          => true,
          'validate_callback' => function($param) { return is_numeric($param); },
        ),
      ),
    ));

    register_rest_route('projectplot/v1', '/tasks/(?P<id>\d+)', array(
      'methods'             => 'DELETE',
      'callback'            => array($this, 'delete_task_by_id'),
      'permission_callback' => array($this, 'validate_request_auth'),
      'args'                => array(
        'id' => array(
          'required'          => true,
          'validate_callback' => function($param) { return is_numeric($param); },
        ),
      ),
    ));

    register_rest_route('projectplot/v1', '/media', array(
      'methods'             => 'POST',
      'callback'            => array($this, 'upload_media'),
      'permission_callback' => array($this, 'validate_media_upload'),
    ));

    register_rest_route('projectplot/v1', '/settings', array(
      'methods'             => 'GET',
      'callback'            => array($this, 'get_settings'),
      'permission_callback' => array($this, 'validate_edit_settings'),
    ));

    register_rest_route('projectplot/v1', '/settings', array(
      'methods'             => 'PATCH',
      'callback'            => array($this, 'update_settings'),
      'permission_callback' => array($this, 'validate_edit_settings'),
    ));
  }

  /**
   * Permission check for plugin settings (admins only).
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  public function validate_manage_settings(\WP_REST_Request $request) {
    if (!$this->authenticate_request($request)) {
      return false;
    }
    return current_user_can('manage_options');
  }

  /**
   * Permission check for reading/updating settings UI (editors+).
   *
   * General options remain admin-only in update_settings; shortcuts are per-user.
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  public function validate_edit_settings(\WP_REST_Request $request) {
    if (!$this->authenticate_request($request)) {
      return false;
    }
    return current_user_can('edit_posts');
  }

  /**
   * GET /settings
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function get_settings(\WP_REST_Request $request) {
    return rest_ensure_response(Utils::get_settings_payload_for_user(get_current_user_id()));
  }

  /**
   * PATCH /settings
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function update_settings(\WP_REST_Request $request) {
    $body = $request->get_json_params();
    if (!is_array($body)) {
      return new \WP_Error(
        'projectplot_invalid_settings',
        __('Invalid settings payload.', 'projectplot'),
        array('status' => 400)
      );
    }

    $user_id    = get_current_user_id();
    $can_manage = current_user_can('manage_options');
    if ($can_manage && isset($body['general']['api_token']) && Utils::sanitize_api_token($body['general']['api_token']) === null) {
      return new \WP_Error(
        'projectplot_invalid_token',
        __('Use letters, numbers, and . _ ~ + / = - only, up to 128 characters.', 'projectplot'),
        array('status' => 400)
      );
    }
    $current    = Utils::get_settings_payload_for_user($user_id);
    $next       = Utils::sanitize_settings_payload($body, $current, $user_id, $can_manage);

    if ($can_manage) {
      Utils::persist_site_settings_from_payload($next);
    }

    Log::debug('ProjectPlot settings updated via REST.');

    return rest_ensure_response(Utils::get_settings_payload_for_user($user_id));
  }

  /**
   * Desktop login: username/password → JWT.
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function auth_login(\WP_REST_Request $request) {
    if (!Utils::is_plugin_enabled()) {
      return new \WP_Error(
        'projectplot_disabled',
        __('ProjectPlot is disabled.', 'projectplot'),
        array('status' => 403)
      );
    }

    if (!Utils::is_api_enabled()) {
      return new \WP_Error(
        'projectplot_api_disabled',
        __('The ProjectPlot API is disabled.', 'projectplot'),
        array('status' => 403)
      );
    }

    $rate = $this->check_login_rate_limit($request);
    if (is_wp_error($rate)) {
      return $rate;
    }

    $params = $request->get_json_params();
    if (!is_array($params)) {
      $params = array();
    }

    $username = isset($params['username']) ? sanitize_text_field((string) $params['username']) : '';
    $password = isset($params['password']) ? (string) $params['password'] : '';

    if ($username === '' || $password === '') {
      $this->record_login_failure($request, $username);
      return new \WP_Error(
        'projectplot_invalid_credentials',
        __('Invalid username or password.', 'projectplot'),
        array('status' => 401)
      );
    }

    $user = wp_authenticate($username, $password);
    if (is_wp_error($user)) {
      $this->record_login_failure($request, $username);
      return new \WP_Error(
        'projectplot_invalid_credentials',
        __('Invalid username or password.', 'projectplot'),
        array('status' => 401)
      );
    }

    if (!user_can($user, 'edit_posts')) {
      $this->record_login_failure($request, $username);
      return new \WP_Error(
        'projectplot_forbidden',
        __('This account cannot access ProjectPlot.', 'projectplot'),
        array('status' => 403)
      );
    }

    $this->clear_login_failures($request, $username);
    $token = JWT::encode((int) $user->ID);

    return rest_ensure_response(array(
      'token' => $token,
      'user'  => $this->user_payload($user),
    ));
  }

  /**
   * Client IP for rate limiting (best effort behind proxies).
   *
   * @param \WP_REST_Request $request
   * @return string
   */
  private function login_client_ip(\WP_REST_Request $request) {
    $forwarded = $request->get_header('X-Forwarded-For');
    if (is_string($forwarded) && $forwarded !== '') {
      $parts = explode(',', $forwarded);
      $ip = trim($parts[0]);
      if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
      }
    }
    $remote = isset($_SERVER['REMOTE_ADDR'])
      ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
      : '';
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
  }

  /**
   * @param \WP_REST_Request $request
   * @param string           $username
   * @return string
   */
  private function login_rate_key(\WP_REST_Request $request, $username = '') {
    $ip = $this->login_client_ip($request);
    $user_part = $username !== '' ? strtolower($username) : '';
    return 'pp_login_' . md5($ip . '|' . $user_part);
  }

  /**
   * @param \WP_REST_Request $request
   * @return true|\WP_Error
   */
  private function check_login_rate_limit(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $username = is_array($params) && isset($params['username'])
      ? sanitize_text_field((string) $params['username'])
      : '';
    $key = $this->login_rate_key($request, $username);
    $data = get_transient($key);
    if (!is_array($data)) {
      return true;
    }
    $failures = isset($data['failures']) ? (int) $data['failures'] : 0;
    $locked_until = isset($data['locked_until']) ? (int) $data['locked_until'] : 0;
    if ($locked_until > time() || $failures >= 8) {
      return new \WP_Error(
        'projectplot_rate_limited',
        __('Too many login attempts. Try again in a few minutes.', 'projectplot'),
        array('status' => 429)
      );
    }
    return true;
  }

  /**
   * @param \WP_REST_Request $request
   * @param string           $username
   * @return void
   */
  private function record_login_failure(\WP_REST_Request $request, $username) {
    $key = $this->login_rate_key($request, $username);
    $data = get_transient($key);
    if (!is_array($data)) {
      $data = array('failures' => 0, 'locked_until' => 0);
    }
    $data['failures'] = isset($data['failures']) ? ((int) $data['failures'] + 1) : 1;
    if ($data['failures'] >= 8) {
      $data['locked_until'] = time() + 15 * MINUTE_IN_SECONDS;
    }
    set_transient($key, $data, 15 * MINUTE_IN_SECONDS);
  }

  /**
   * @param \WP_REST_Request $request
   * @param string           $username
   * @return void
   */
  private function clear_login_failures(\WP_REST_Request $request, $username) {
    delete_transient($this->login_rate_key($request, $username));
    delete_transient($this->login_rate_key($request, ''));
  }

  /**
   * Assignable users (edit_posts).
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function get_assignable_users(\WP_REST_Request $request) {
    $users = get_users(array(
      'capability' => 'edit_posts',
      'orderby'    => 'display_name',
      'order'      => 'ASC',
    ));

    $out = array();
    foreach ($users as $user) {
      $out[] = $this->user_payload($user);
    }

    return rest_ensure_response(array('users' => $out));
  }

  /**
   * Normalize a WP_User for API responses.
   *
   * @param  \WP_User $user
   * @return array
   */
  private function user_payload($user) {
    return array(
      'id'           => (int) $user->ID,
      'name'         => (string) $user->user_login,
      'display_name' => (string) ($user->display_name ?: $user->user_login),
      'avatar'       => get_avatar_url($user->ID, array('size' => 64)) ?: '',
    );
  }

  /**
   * Authenticate JWT Bearer or WP cookie session. Sets current user when JWT is valid.
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  private function authenticate_request(\WP_REST_Request $request) {
    $auth_header = $request->get_header('Authorization');
    if ($auth_header && preg_match('/Bearer\s+(.+)/', $auth_header, $m)) {
      if (!Utils::is_api_enabled()) {
        return false;
      }
      $presented = trim($m[1]);
      $user_id = JWT::decode_user_id($presented);
      if ($user_id <= 0) {
        $user_id = Utils::api_token_user_id($presented);
      }
      if ($user_id > 0) {
        wp_set_current_user($user_id);
        return current_user_can('edit_posts');
      }
      return false;
    }

    return is_user_logged_in() && current_user_can('edit_posts');
  }

  /**
   * Permission callback for task/user routes.
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  public function validate_request_auth(\WP_REST_Request $request) {
    if (!Utils::is_plugin_enabled()) {
      return false;
    }

    return $this->authenticate_request($request);
  }

  /**
   * @deprecated Use validate_request_auth.
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  public function validate_api_token(\WP_REST_Request $request) {
    return $this->validate_request_auth($request);
  }

  /**
   * Permission check for media uploads.
   *
   * @param  \WP_REST_Request $request
   * @return bool
   */
  public function validate_media_upload(\WP_REST_Request $request) {
    if (!Utils::is_plugin_enabled()) {
      return false;
    }
    if (!$this->authenticate_request($request)) {
      return false;
    }
    return current_user_can('upload_files');
  }
  /**
   * Delete task
   *
   * @param  string $task_id The task ID
   * @return void
   */
  private function delete_task($task_id) {
    Log::debug("Deleting task ID " . $task_id);

    if (!$task_id) {
      return;
    }

    $task_id    = sanitize_text_field($task_id);

    $args = array(
      'post_type'  => 'task_dbm',
      'numberposts' => 1,
      'meta_query' => array(
        array(
          'key'     => '_task_id',
          'value'   => $task_id,
          'compare' => '='
        )
      )
    );
    
    $posts = get_posts($args);

    if (!$posts) {
      Log::debug("No task found by that ID");
    }

    $post    = $posts[0];
    $post_id = $post->ID;

    Log::debug("Deleting task");

    wp_delete_post($post_id);
  }
  
  /**
   * Update task status
   *
   * @param  string $task_id    The Task ID
   * @param  string $new_status The new status
   * @return void
   */
  private function update_task_status($task_id, $new_status) {
    Log::debug("Updating task ID " . $task_id);

    if (!$task_id || !$new_status) {
      return;
    }

    $task_id    = sanitize_text_field($task_id);
    $new_status = str_replace(" ", "_", sanitize_text_field($new_status));

    $args = array(
      'post_type'  => 'task_dbm',
      'numberposts' => 1,
      'meta_query' => array(
        array(
          'key'     => '_task_id',
          'value'   => $task_id,
          'compare' => '='
        )
      )
    );
    
    $posts = get_posts($args);

    if (!$posts) {
      Log::debug("No task found by that ID");
    }

    $post    = $posts[0];
    $post_id = $post->ID;

    Log::debug("Updating task status to " . $new_status);

    $previous_status = (string) get_post_meta($post_id, '_task_status', true);
    update_post_meta($post_id, '_task_status', $new_status);
    Analytics::record_status($post_id, $new_status, $previous_status);
  }
  
  /**
   * Update task name
   *
   * @param  string $task_id  The task ID
   * @param  string $new_name The new name of the task
   * @return void
   */
  private function update_task_name($task_id, $new_name) {
    Log::debug("Updating task ID " . $task_id);

    if (!$task_id || !$new_name) {
      return;
    }

    $task_id  = sanitize_text_field($task_id);
    $new_name = sanitize_text_field($new_name);

    $args = array(
      'post_type'  => 'task_dbm',
      'numberposts' => 1,
      'meta_query' => array(
        array(
          'key'     => '_task_id',
          'value'   => $task_id,
          'compare' => '='
        )
      )
    );
    
    $posts = get_posts($args);

    if (!$posts) {
      Log::debug("No task found by that ID");
    }

    $post    = $posts[0];
    $post_id = $post->ID;

    Log::debug("Updating task name to " . $new_name);

    $updated_post = array(
      'ID'         => $post_id,
      'post_title' => $new_name,
    );
    
    wp_update_post($updated_post);
  }
  
  /**
   * Update task priority
   *
   * @param  string $task_id      The task ID
   * @param  int    $new_priority The new priority
   * @return void
   */
  private function update_task_priority($task_id, $new_priority) {
    Log::debug("Updating task ID " . $task_id);

    if (!$task_id || !$new_priority) {
      return;
    }

    $task_id      = sanitize_text_field($task_id);
    $new_priority = sanitize_text_field($new_priority);

    $args = array(
      'post_type'  => 'task_dbm',
      'numberposts' => 1,
      'meta_query' => array(
        array(
          'key'     => '_task_id',
          'value'   => $task_id,
          'compare' => '='
        )
      )
    );
    
    $posts = get_posts($args);

    if (!$posts) {
      Log::debug("No task found by that ID");
    }

    $post    = $posts[0];
    $post_id = $post->ID;

    Log::debug("Updating task priority to " . $new_priority);

    update_post_meta($post_id, '_task_priority', $new_priority);
  }

  /**
   * Get tasks for other API clients
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function get_tasks(\WP_REST_Request $request) {
    $status_filter = $request->get_param('status');

    $args = array(
      'post_type'      => 'task_dbm',
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'orderby'        => 'date',
      'order'          => 'DESC',
    );

    if (!empty($status_filter)) {
      $args['meta_query'] = array(
        array(
          'key'     => '_task_status',
          'value'   => sanitize_text_field($status_filter),
          'compare' => '=',
        ),
      );
    }

    $query = new \WP_Query($args);
    $tasks = array();

    foreach ($query->posts as $post) {
      if (!Projects::can_view_task($post)) {
        continue;
      }
      $tasks[] = $this->task_from_post($post);
    }

    return new \WP_REST_Response(array('tasks' => $tasks), 200);
  }

  /**
   * Build a single task array from a post (task_dbm).
   *
   * @param  \WP_Post $post
   * @return array
   */
  private function task_from_post($post) {
    $statuses  = Utils::get_statuses();
    $priorities = Utils::get_priorities();
    $task_status  = get_post_meta($post->ID, '_task_status', true);
    $task_priority = get_post_meta($post->ID, '_task_priority', true);
    $parent_id = (int) get_post_meta($post->ID, '_task_parent_id', true);
    $project_id = (int) get_post_meta($post->ID, '_task_project_id', true);
    $due_date = (string) get_post_meta($post->ID, '_task_due', true);

    $assignee_meta = get_post_meta($post->ID, '_task_assignee', true);
    $assignee_id   = $assignee_meta !== '' && $assignee_meta !== false
      ? (int) $assignee_meta
      : (int) $post->post_author;

    if ($assignee_id <= 0) {
      $assignee_id = (int) $post->post_author;
    }

    // Backfill missing meta for older tasks.
    if (($assignee_meta === '' || $assignee_meta === false) && $assignee_id > 0) {
      update_post_meta($post->ID, '_task_assignee', $assignee_id);
    }

    $assignee_user = $assignee_id > 0 ? get_userdata($assignee_id) : false;
    $assignee_name = $assignee_user
      ? (string) ($assignee_user->display_name ?: $assignee_user->user_login)
      : '';
    $assignee_avatar = $assignee_id > 0 ? (get_avatar_url($assignee_id, array('size' => 64)) ?: '') : '';

    return array(
      'id'            => (int) $post->ID,
      'title'         => $post->post_title,
      'content'       => $post->post_content,
      'status'        => $task_status,
      'status_label'  => isset($statuses[$task_status]) ? $statuses[$task_status] : $task_status,
      'priority'      => $task_priority,
      'priority_label' => isset($priorities[(int) $task_priority]) ? $priorities[(int) $task_priority] : '',
      'task_id'       => get_post_meta($post->ID, '_task_id', true),
      'date'          => $post->post_date,
      'parent_id'     => $parent_id > 0 ? $parent_id : null,
      'project_id'    => $project_id > 0 ? $project_id : null,
      'due_date'      => $due_date !== '' ? $due_date : null,
      'can_edit'      => Projects::can_edit_task($post),
      'assignee_id'   => $assignee_id,
      'assignee_name' => $assignee_name,
      'assignee_avatar' => $assignee_avatar,
      'tags'          => $this->get_task_tags($post->ID),
      'activity'      => $this->get_task_activity($post->ID),
    );
  }

  /**
   * Normalize and sanitize a tags payload into a capped string list.
   *
   * @param  mixed $raw
   * @return string[]
   */
  private function sanitize_task_tags($raw) {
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
      $tag = sanitize_text_field((string) $item);
      $tag = trim($tag);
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
   * @param int $post_id
   * @return string[]
   */
  private function get_task_tags($post_id) {
    $raw = get_post_meta((int) $post_id, '_task_tags', true);
    if (is_string($raw) && $raw !== '') {
      $decoded = json_decode($raw, true);
      if (is_array($decoded)) {
        return $this->sanitize_task_tags($decoded);
      }
    }
    if (is_array($raw)) {
      return $this->sanitize_task_tags($raw);
    }
    return array();
  }

  /**
   * @param int   $post_id
   * @param mixed $raw
   * @return string[]
   */
  private function set_task_tags($post_id, $raw) {
    $tags = $this->sanitize_task_tags($raw);
    update_post_meta((int) $post_id, '_task_tags', wp_json_encode($tags));
    Tags::ensure_names($tags);
    return $tags;
  }

  /**
   * @param int $post_id
   * @return array
   */
  private function get_task_activity($post_id) {
    $raw = get_post_meta((int) $post_id, '_task_activity', true);
    if (!is_array($raw)) {
      return array();
    }
    $out = array();
    foreach ($raw as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $out[] = array(
        'id'        => isset($entry['id']) ? sanitize_text_field((string) $entry['id']) : '',
        'at'        => isset($entry['at']) ? sanitize_text_field((string) $entry['at']) : '',
        'user_id'   => isset($entry['user_id']) ? (int) $entry['user_id'] : 0,
        'user_name' => isset($entry['user_name']) ? sanitize_text_field((string) $entry['user_name']) : '',
        'action'    => isset($entry['action']) ? sanitize_key((string) $entry['action']) : '',
        'from'      => isset($entry['from']) ? sanitize_text_field((string) $entry['from']) : '',
        'to'        => isset($entry['to']) ? sanitize_text_field((string) $entry['to']) : '',
      );
    }
    return $out;
  }

  /**
   * Append an activity entry (newest first, capped at 100).
   *
   * @param int    $post_id
   * @param string $action
   * @param string $from
   * @param string $to
   * @return void
   */
  private function append_task_activity($post_id, $action, $from = '', $to = '') {
    $post_id = (int) $post_id;
    $action  = sanitize_key((string) $action);
    if ($post_id <= 0 || $action === '') {
      return;
    }

    $user = wp_get_current_user();
    $entry = array(
      'id'        => function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('act_', true),
      'at'        => gmdate('c'),
      'user_id'   => (int) get_current_user_id(),
      'user_name' => $user && $user->ID
        ? (string) ($user->display_name ?: $user->user_login)
        : __('Unknown', 'projectplot'),
      'action'    => $action,
      'from'      => sanitize_text_field((string) $from),
      'to'        => sanitize_text_field((string) $to),
    );

    $log = get_post_meta($post_id, '_task_activity', true);
    if (!is_array($log)) {
      $log = array();
    }
    array_unshift($log, $entry);
    $log = array_slice($log, 0, 100);
    update_post_meta($post_id, '_task_activity', $log);
  }

  /**
   * Resolve assignee user id (must have edit_posts).
   *
   * @param  mixed $raw
   * @param  int   $fallback
   * @return int|\WP_Error
   */
  private function resolve_assignee_id($raw, $fallback = 0) {
    if ($raw === null || $raw === '' || $raw === false) {
      $fallback = (int) $fallback;
      return $fallback > 0 ? $fallback : (int) get_current_user_id();
    }

    $assignee_id = (int) $raw;
    if ($assignee_id <= 0) {
      return new \WP_Error('invalid_assignee', __('Invalid assignee.', 'projectplot'), array('status' => 400));
    }

    $user = get_userdata($assignee_id);
    if (!$user || !user_can($user, 'edit_posts')) {
      return new \WP_Error('invalid_assignee', __('Assignee must be a user who can edit posts.', 'projectplot'), array('status' => 400));
    }

    return $assignee_id;
  }

  /**
   * Persist assignee meta.
   *
   * @param int $post_id
   * @param int $assignee_id
   * @return void
   */
  private function set_task_assignee($post_id, $assignee_id) {
    $post_id     = (int) $post_id;
    $assignee_id = (int) $assignee_id;
    if ($assignee_id > 0) {
      update_post_meta($post_id, '_task_assignee', $assignee_id);
    }
  }

  /**
   * Resolve and validate a parent task id (0 clears parent).
   *
   * @param  mixed $raw_parent_id
   * @param  int   $task_id Current task id when updating (0 on create).
   * @return int|\WP_Error
   */
  private function resolve_parent_id($raw_parent_id, $task_id = 0) {
    if ($raw_parent_id === null || $raw_parent_id === '' || $raw_parent_id === false) {
      return 0;
    }

    $parent_id = (int) $raw_parent_id;
    if ($parent_id <= 0) {
      return 0;
    }

    if ($task_id > 0 && $parent_id === (int) $task_id) {
      return new \WP_Error('invalid_parent', __('A task cannot be its own parent.', 'projectplot'), array('status' => 400));
    }

    $parent = get_post($parent_id);
    if (!$parent || $parent->post_type !== 'task_dbm' || $parent->post_status !== 'publish') {
      return new \WP_Error('invalid_parent', __('Parent task not found.', 'projectplot'), array('status' => 400));
    }

    if ($task_id > 0) {
      $cursor = $parent_id;
      $guard  = 0;
      while ($cursor > 0 && $guard < 50) {
        if ($cursor === (int) $task_id) {
          return new \WP_Error('invalid_parent', __('Cannot nest a task under its own descendant.', 'projectplot'), array('status' => 400));
        }
        $cursor = (int) get_post_meta($cursor, '_task_parent_id', true);
        $guard++;
      }
    }

    return $parent_id;
  }

  /**
   * Persist parent meta (delete when cleared).
   *
   * @param  int $post_id
   * @param  int $parent_id
   * @return void
   */
  private function set_task_parent_id($post_id, $parent_id) {
    $post_id   = (int) $post_id;
    $parent_id = (int) $parent_id;

    if ($parent_id > 0) {
      update_post_meta($post_id, '_task_parent_id', $parent_id);
      return;
    }

    delete_post_meta($post_id, '_task_parent_id');
  }

  /**
   * Get a single task by ID
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function get_task(\WP_REST_Request $request) {
    $id = (int) $request->get_param('id');
    $post = get_post($id);

    if (!$post || $post->post_type !== 'task_dbm' || $post->post_status !== 'publish' || !Projects::can_view_task($post)) {
      return new \WP_Error('not_found', __('Task not found.', 'projectplot'), array('status' => 404));
    }

    return new \WP_REST_Response($this->task_from_post($post), 200);
  }

  /**
   * Update a task via API (title, content, status, priority).
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function update_task(\WP_REST_Request $request) {
    $id = (int) $request->get_param('id');
    $post = get_post($id);

    if (!$post || $post->post_type !== 'task_dbm' || $post->post_status !== 'publish' || !Projects::can_view_task($post)) {
      return new \WP_Error('not_found', __('Task not found.', 'projectplot'), array('status' => 404));
    }
    if (!Projects::can_edit_task($post)) {
      return new \WP_Error('projectplot_task_forbidden', __('You cannot edit this task.', 'projectplot'), array('status' => 403));
    }

    $params = $request->get_json_params();
    if (!is_array($params)) {
      $params = array();
    }

    $before_title = (string) $post->post_title;
    $before_content = (string) $post->post_content;
    $before_status = (string) get_post_meta($id, '_task_status', true);
    $before_priority = (string) get_post_meta($id, '_task_priority', true);
    $before_assignee = (string) ((int) get_post_meta($id, '_task_assignee', true) ?: (int) $post->post_author);
    $before_parent = (string) ((int) get_post_meta($id, '_task_parent_id', true));

    if (isset($params['title'])) {
      $next_title = sanitize_text_field($params['title']);
      wp_update_post(array(
        'ID'         => $id,
        'post_title' => $next_title,
      ));
      if ($next_title !== $before_title) {
        $this->append_task_activity($id, 'title', $before_title, $next_title);
      }
    }

    if (array_key_exists('content', $params)) {
      $next_content = wp_kses_post($params['content']);
      wp_update_post(array(
        'ID'           => $id,
        'post_content' => $next_content,
      ));
      if ($next_content !== $before_content) {
        $this->append_task_activity($id, 'content', '', '');
      }
    }

    if (isset($params['status'])) {
      $status = sanitize_text_field($params['status']);
      if (in_array($status, array('to_do', 'in_progress', 'complete'), true)) {
        update_post_meta($id, '_task_status', $status);
        Analytics::record_status($id, $status, $before_status);
        if ($status !== $before_status) {
          $this->append_task_activity($id, 'status', $before_status, $status);
        }
      }
    }

    if (isset($params['priority'])) {
      $priority = sanitize_text_field($params['priority']);
      if (in_array($priority, array('1', '2', '3', '4'), true)) {
        update_post_meta($id, '_task_priority', $priority);
        if ($priority !== $before_priority) {
          $this->append_task_activity($id, 'priority', $before_priority, $priority);
        }
      }
    }

    if (array_key_exists('parent_id', $params)) {
      $parent_id = $this->resolve_parent_id($params['parent_id'], $id);
      if (is_wp_error($parent_id)) {
        return $parent_id;
      }
      $this->set_task_parent_id($id, $parent_id);
      if ((string) $parent_id !== $before_parent) {
        $this->append_task_activity($id, 'parent', $before_parent, (string) $parent_id);
      }
    }

    if (array_key_exists('assignee_id', $params)) {
      $assignee_id = $this->resolve_assignee_id($params['assignee_id'], (int) get_current_user_id());
      if (is_wp_error($assignee_id)) {
        return $assignee_id;
      }
      $this->set_task_assignee($id, $assignee_id);
      if ((string) $assignee_id !== $before_assignee) {
        $from_user = get_userdata((int) $before_assignee);
        $to_user = get_userdata((int) $assignee_id);
        $this->append_task_activity(
          $id,
          'assignee',
          $from_user ? (string) ($from_user->display_name ?: $from_user->user_login) : $before_assignee,
          $to_user ? (string) ($to_user->display_name ?: $to_user->user_login) : (string) $assignee_id
        );
      }
    }

    if (array_key_exists('tags', $params)) {
      $this->set_task_tags($id, $params['tags']);
    }

    if (array_key_exists('project_id', $params)) {
      $project_id = Projects::sanitize_task_project_id($params['project_id'], $id);
      if (is_wp_error($project_id)) {
        return $project_id;
      }
      if ($project_id > 0) {
        update_post_meta($id, '_task_project_id', $project_id);
      } else {
        delete_post_meta($id, '_task_project_id');
      }
    }

    if (array_key_exists('due_date', $params)) {
      $due_date = Projects::sanitize_due_date($params['due_date']);
      if (is_wp_error($due_date)) {
        return $due_date;
      }
      if ($due_date === '') {
        delete_post_meta($id, '_task_due');
      } else {
        update_post_meta($id, '_task_due', $due_date);
      }
    }

    $updated = get_post($id);
    return new \WP_REST_Response($this->task_from_post($updated), 200);
  }

  /**
   * Create a task via API (title required; content, status, priority, parent_id optional).
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function create_task(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
      $params = array();
    }

    $title = isset($params['title']) ? sanitize_text_field($params['title']) : '';
    if (empty($title)) {
      return new \WP_Error('missing_title', __('Title is required.', 'projectplot'), array('status' => 400));
    }

    $content = isset($params['content']) ? wp_kses_post($params['content']) : '';
    $status  = isset($params['status']) ? sanitize_text_field($params['status']) : 'to_do';
    if (!in_array($status, array('to_do', 'in_progress', 'complete'), true)) {
      $status = 'to_do';
    }
    $priority = isset($params['priority']) ? sanitize_text_field($params['priority']) : '3';
    if (!in_array($priority, array('1', '2', '3', '4'), true)) {
      $priority = '3';
    }

    $parent_id = 0;
    if (array_key_exists('parent_id', $params)) {
      $parent_id = $this->resolve_parent_id($params['parent_id'], 0);
      if (is_wp_error($parent_id)) {
        return $parent_id;
      }
    }

    $project_id = 0;
    if (array_key_exists('project_id', $params)) {
      $project_id = Projects::sanitize_task_project_id($params['project_id'], 0);
      if (is_wp_error($project_id)) {
        return $project_id;
      }
    }

    $due_date = '';
    if (array_key_exists('due_date', $params)) {
      $due_date = Projects::sanitize_due_date($params['due_date']);
      if (is_wp_error($due_date)) {
        return $due_date;
      }
    }

    $current_user_id = (int) get_current_user_id();
    $assignee_raw = array_key_exists('assignee_id', $params) ? $params['assignee_id'] : $current_user_id;
    $assignee_id = $this->resolve_assignee_id($assignee_raw, $current_user_id);
    if (is_wp_error($assignee_id)) {
      return $assignee_id;
    }

    $post_id = wp_insert_post(array(
      'post_type'    => 'task_dbm',
      'post_status'  => 'publish',
      'post_title'   => $title,
      'post_content' => $content,
      'post_author'  => $current_user_id > 0 ? $current_user_id : $assignee_id,
    ));

    if (is_wp_error($post_id)) {
      return $post_id;
    }

    update_post_meta($post_id, '_task_status', $status);
    Analytics::record_status($post_id, $status, '');
    update_post_meta($post_id, '_task_priority', $priority);
    if ($project_id > 0) {
      update_post_meta($post_id, '_task_project_id', $project_id);
    }
    if ($due_date !== '') {
      update_post_meta($post_id, '_task_due', $due_date);
    }
    $this->set_task_parent_id($post_id, $parent_id);
    $this->set_task_assignee($post_id, $assignee_id);
    if (array_key_exists('tags', $params)) {
      $this->set_task_tags($post_id, $params['tags']);
    } else {
      $this->set_task_tags($post_id, array());
    }
    $this->append_task_activity($post_id, 'created', '', $title);

    $post = get_post($post_id);
    return new \WP_REST_Response($this->task_from_post($post), 201);
  }

  /**
   * Delete a task by WordPress post ID (and its descendant subtasks).
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function delete_task_by_id(\WP_REST_Request $request) {
    $id = (int) $request->get_param('id');
    $post = get_post($id);

    if (!$post || $post->post_type !== 'task_dbm' || $post->post_status !== 'publish' || !Projects::can_view_task($post)) {
      return new \WP_Error('not_found', __('Task not found.', 'projectplot'), array('status' => 404));
    }
    if (!Projects::can_edit_task($post)) {
      return new \WP_Error('projectplot_task_forbidden', __('You cannot delete this task.', 'projectplot'), array('status' => 403));
    }

    $to_delete = array($id);
    $queue     = array($id);
    $guard     = 0;

    while (!empty($queue) && $guard < 500) {
      $parent = array_shift($queue);
      $children = get_posts(array(
        'post_type'      => 'task_dbm',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => array(
          array(
            'key'     => '_task_parent_id',
            'value'   => $parent,
            'compare' => '=',
            'type'    => 'NUMERIC',
          ),
        ),
      ));

      foreach ($children as $child_id) {
        $child_id = (int) $child_id;
        if (!in_array($child_id, $to_delete, true)) {
          $to_delete[] = $child_id;
          $queue[]     = $child_id;
        }
      }
      $guard++;
    }

    foreach ($to_delete as $delete_id) {
      wp_delete_post($delete_id, true);
    }

    return new \WP_REST_Response(array('deleted' => true, 'ids' => $to_delete), 200);
  }

  /**
   * Upload an image for task descriptions.
   *
   * Accepts JSON: { filename, mime_type, data } where data is base64.
   *
   * @param  \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function upload_media(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
      $params = array();
    }

    $filename  = isset($params['filename']) ? sanitize_file_name((string) $params['filename']) : '';
    $mime_type = isset($params['mime_type']) ? sanitize_mime_type((string) $params['mime_type']) : '';
    $data      = isset($params['data']) ? (string) $params['data'] : '';

    if ($filename === '' || $data === '') {
      return new \WP_Error('invalid_media', __('Filename and data are required.', 'projectplot'), array('status' => 400));
    }

    $allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
    if ($mime_type !== '' && !in_array($mime_type, $allowed, true)) {
      return new \WP_Error('invalid_type', __('Only JPEG, PNG, GIF, and WebP images are allowed.', 'projectplot'), array('status' => 400));
    }

    if (strpos($data, ',') !== false) {
      $parts = explode(',', $data, 2);
      $data  = $parts[1];
    }

    $binary = base64_decode($data, true);
    if ($binary === false) {
      return new \WP_Error('invalid_data', __('Invalid base64 image data.', 'projectplot'), array('status' => 400));
    }

    $max_bytes = 5 * 1024 * 1024;
    if (strlen($binary) > $max_bytes) {
      return new \WP_Error('too_large', __('Images must be 5MB or smaller.', 'projectplot'), array('status' => 400));
    }

    $detected = $this->detect_image_mime($binary);
    if ($detected === '') {
      return new \WP_Error('invalid_type', __('File content is not a supported image.', 'projectplot'), array('status' => 400));
    }
    if ($detected !== $mime_type) {
      // Prefer bytes over client-claimed type.
      $mime_type = $detected;
    }

    $extension = '';
    switch ($mime_type) {
      case 'image/jpeg':
        $extension = 'jpg';
        break;
      case 'image/png':
        $extension = 'png';
        break;
      case 'image/gif':
        $extension = 'gif';
        break;
      case 'image/webp':
        $extension = 'webp';
        break;
    }

    if ($extension === '') {
      return new \WP_Error('invalid_type', __('Unsupported image type.', 'projectplot'), array('status' => 400));
    }

    if (!preg_match('/\.' . preg_quote($extension, '/') . '$/i', $filename)) {
      $filename = pathinfo($filename, PATHINFO_FILENAME);
      if ($filename === '') {
        $filename = 'projectplot-image';
      }
      $filename .= '.' . $extension;
    }

    if (!function_exists('wp_upload_bits')) {
      require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if (!function_exists('wp_generate_attachment_metadata')) {
      require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    if (!function_exists('media_handle_sideload') && !function_exists('wp_insert_attachment')) {
      require_once ABSPATH . 'wp-admin/includes/media.php';
    }

    $upload = wp_upload_bits($filename, null, $binary);
    if (!empty($upload['error'])) {
      return new \WP_Error('upload_failed', (string) $upload['error'], array('status' => 500));
    }

    $file_path = $upload['file'];
    $file_type = wp_check_filetype(basename($file_path), null);
    $attachment = array(
      'post_mime_type' => $file_type['type'] ? $file_type['type'] : $mime_type,
      'post_title'     => sanitize_text_field(pathinfo($filename, PATHINFO_FILENAME)),
      'post_content'   => '',
      'post_status'    => 'inherit',
    );

    $attachment_id = wp_insert_attachment($attachment, $file_path);
    if (is_wp_error($attachment_id)) {
      return $attachment_id;
    }

    $metadata = wp_generate_attachment_metadata($attachment_id, $file_path);
    if (is_array($metadata)) {
      wp_update_attachment_metadata($attachment_id, $metadata);
    }

    $url = wp_get_attachment_url($attachment_id);
    if (!$url) {
      return new \WP_Error('upload_failed', __('Could not resolve uploaded image URL.', 'projectplot'), array('status' => 500));
    }

    return new \WP_REST_Response(array(
      'id'        => (int) $attachment_id,
      'url'       => esc_url_raw($url),
      'mime_type' => get_post_mime_type($attachment_id),
      'title'     => get_the_title($attachment_id),
      'alt'       => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
    ), 201);
  }

  /**
   * Detect image MIME from magic bytes.
   *
   * @param string $binary
   * @return string Empty when unsupported.
   */
  private function detect_image_mime($binary) {
    if (!is_string($binary) || strlen($binary) < 12) {
      return '';
    }
    $bytes = substr($binary, 0, 12);
    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
      return 'image/jpeg';
    }
    if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) {
      return 'image/png';
    }
    if (strncmp($bytes, 'GIF87a', 6) === 0 || strncmp($bytes, 'GIF89a', 6) === 0) {
      return 'image/gif';
    }
    if (strncmp($bytes, 'RIFF', 4) === 0 && strncmp(substr($bytes, 8, 4), 'WEBP', 4) === 0) {
      return 'image/webp';
    }
    return '';
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function get_projects(\WP_REST_Request $request) {
    return new \WP_REST_Response(array(
      'projects' => Projects::list_for_user(get_current_user_id()),
    ), 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function create_project(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $project = Projects::create(get_current_user_id(), is_array($params) ? $params : array());
    if (is_wp_error($project)) {
      return $project;
    }
    return new \WP_REST_Response($project, 201);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function get_project(\WP_REST_Request $request) {
    $project = Projects::get_for_user((int) $request->get_param('id'), get_current_user_id());
    if (is_wp_error($project)) {
      return $project;
    }
    return new \WP_REST_Response($project, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function update_project(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $project = Projects::update((int) $request->get_param('id'), get_current_user_id(), is_array($params) ? $params : array());
    if (is_wp_error($project)) {
      return $project;
    }
    return new \WP_REST_Response($project, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function archive_project(\WP_REST_Request $request) {
    $project = Projects::archive((int) $request->get_param('id'), get_current_user_id());
    if (is_wp_error($project)) {
      return $project;
    }
    return new \WP_REST_Response($project, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function restore_project(\WP_REST_Request $request) {
    $project = Projects::restore((int) $request->get_param('id'), get_current_user_id());
    if (is_wp_error($project)) {
      return $project;
    }
    return new \WP_REST_Response($project, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function delete_project(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $delete_tasks = is_array($params) && !empty($params['delete_tasks']);
    $result = Projects::delete((int) $request->get_param('id'), get_current_user_id(), $delete_tasks);
    if (is_wp_error($result)) {
      return $result;
    }
    return new \WP_REST_Response(null, 204);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function get_tags(\WP_REST_Request $request) {
    return new \WP_REST_Response(array(
      'tags' => Tags::list_for_user(get_current_user_id()),
    ), 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function create_tag(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $tag = Tags::create(get_current_user_id(), is_array($params) ? $params : array());
    if (is_wp_error($tag)) {
      return $tag;
    }
    return new \WP_REST_Response($tag, 201);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function update_tag(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $tag = Tags::update((int) $request->get_param('id'), get_current_user_id(), is_array($params) ? $params : array());
    if (is_wp_error($tag)) {
      return $tag;
    }
    return new \WP_REST_Response($tag, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function delete_tag(\WP_REST_Request $request) {
    $result = Tags::delete((int) $request->get_param('id'), get_current_user_id());
    if (is_wp_error($result)) {
      return $result;
    }
    return new \WP_REST_Response(null, 204);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function delete_unused_tags(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $ids = array();
    if (is_array($params) && isset($params['ids']) && is_array($params['ids'])) {
      foreach ($params['ids'] as $id) {
        $ids[] = (int) $id;
      }
    }
    $result = Tags::delete_unused($ids, get_current_user_id());
    if (is_wp_error($result)) {
      return $result;
    }
    return new \WP_REST_Response($result, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function merge_tag(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $dest = is_array($params) && isset($params['destination_id']) ? (int) $params['destination_id'] : 0;
    $tag = Tags::merge((int) $request->get_param('id'), $dest, get_current_user_id());
    if (is_wp_error($tag)) {
      return $tag;
    }
    return new \WP_REST_Response($tag, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function get_analytics(\WP_REST_Request $request) {
    $report = Analytics::report(get_current_user_id(), $request->get_params());
    if (is_wp_error($report)) {
      return $report;
    }
    return new \WP_REST_Response($report, 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function export_analytics(\WP_REST_Request $request) {
    $export = Analytics::export(get_current_user_id(), $request->get_params());
    if (is_wp_error($export)) {
      return $export;
    }
    $response = new \WP_REST_Response($export['body'], 200);
    $response->header('Content-Type', 'text/csv; charset=utf-8');
    $response->header('Content-Disposition', 'attachment; filename="' . $export['filename'] . '"');
    return $response;
  }

  /**
   * Send the analytics CSV without JSON encoding.
   *
   * @param bool              $served
   * @param \WP_REST_Response $result
   * @param \WP_REST_Request  $request
   * @return bool
   */
  public static function serve_analytics_csv($served, $result, $request) {
    if ($served || !($result instanceof \WP_REST_Response) || !($request instanceof \WP_REST_Request)) {
      return $served;
    }
    if ($request->get_route() !== '/projectplot/v1/analytics/export' || $result->get_status() !== 200) {
      return $served;
    }
    foreach ($result->get_headers() as $key => $value) {
      header($key . ': ' . $value);
    }
    // CSV file body, not HTML. Cells are already sanitized before this is sent.
    echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    return true;
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response
   */
  public function export_tasks(\WP_REST_Request $request) {
    return new \WP_REST_Response(Transfer::export(get_current_user_id()), 200);
  }

  /**
   * @param \WP_REST_Request $request
   * @return \WP_REST_Response|\WP_Error
   */
  public function import_tasks(\WP_REST_Request $request) {
    $params = $request->get_json_params();
    $result = Transfer::import(get_current_user_id(), is_array($params) ? $params : array());
    if (is_wp_error($result)) {
      return $result;
    }
    return new \WP_REST_Response($result, 200);
  }

}