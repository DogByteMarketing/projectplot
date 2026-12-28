<?php

namespace DogByteMarketing\ProjectPlot\Backend;

if (!defined('ABSPATH')) exit;

use DogByteMarketing\ProjectPlot\Utils;

class Widget {

  private $priorities;
  private $statuses;
  
  /**
   * __construct
   *
   * @return void
   */
  public function __construct() {
    $this->priorities = Utils::get_priorities();
    $this->statuses   = Utils::get_statuses();
  }
  
  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
  }
  
  /**
   * Add task dashboard widget
   *
   * @return void
   */
  public function add_dashboard_widget() {
    if (!Utils::is_plugin_enabled()) {
      return;
    }

    wp_add_dashboard_widget(
      'projectplot_tasks_widget',        // Widget slug
      __('Recent Tasks', 'projectplot'), // Title
      array($this, 'render_dashboard_widget'),  // Display callback
      null,
      null,
      'column3'
    );
  }
  
  /**
   * Render task dashboard widget
   *
   * @return void
   */
  public function render_dashboard_widget() {
    $all_tasks = get_posts(array(
      'post_type'      => 'task_dbm',
      'posts_per_page' => -1, // Get all tasks to sort manually
      'post_status'    => 'publish',
      'meta_query'     => array(
        array(
          'key'     => '_task_status',
          'value'   => 'complete',
          'compare' => '!=',
        ),
      ),
    ));
  
    if (empty($all_tasks)) {
      echo '<p>' . esc_html__('No tasks found.', 'projectplot') . '</p>';
      $this->render_widget_actions();
      return;
    }
  
    // Build array with status order (in_progress first) and priority
    $priority_order = array_keys($this->priorities); // Assumes order in Utils defines priority (highest to lowest)
    $tasks_with_priority = [];
  
    foreach ($all_tasks as $task) {
      $status_key   = get_post_meta($task->ID, '_task_status', true);
      $priority_key = get_post_meta($task->ID, '_task_priority', true);
      $priority_index = array_search($priority_key, $priority_order);
  
      if ($priority_index === false) {
        $priority_index = count($priority_order); // lowest if not found
      }
  
      // In progress first (0), then to_do (1)
      $status_order = ($status_key === 'in_progress') ? 0 : 1;
  
      $tasks_with_priority[] = array(
        'task'           => $task,
        'status_order'   => $status_order,
        'priority_index' => $priority_index,
      );
    }
  
    // Sort: in progress first, then by priority (Urgent first; keys are 1=Urgent down to 4=Low)
    usort($tasks_with_priority, function ($a, $b) {
      if ($a['status_order'] !== $b['status_order']) {
        return $a['status_order'] - $b['status_order'];
      }
      return $b['priority_index'] - $a['priority_index'];
    });
  
    // Take top 5
    $tasks_with_priority = array_slice($tasks_with_priority, 0, 5);
  
    // Output
    echo '<table class="widefat fixed striped">';
    echo '<thead><tr>
            <th>' . esc_html__('Task', 'projectplot') . '</th>
            <th>' . esc_html__('Status', 'projectplot') . '</th>
            <th>' . esc_html__('Priority', 'projectplot') . '</th>
          </tr></thead><tbody>';
  
    foreach ($tasks_with_priority as $item) {
      $task         = $item['task'];
      $status_key   = get_post_meta($task->ID, '_task_status', true);
      $priority_key = get_post_meta($task->ID, '_task_priority', true);
      $status       = isset($this->statuses[$status_key]) ? $this->statuses[$status_key] : __('N/A', 'projectplot');
      $priority     = isset($this->priorities[$priority_key]) ? $this->priorities[$priority_key] : __('N/A', 'projectplot');
  
      echo '<tr>';
      echo '<td><a class="pp-open-task" data-pp-task-id="' . esc_attr((string) $task->ID) . '" href="' . esc_url(Tasks_App::overlay_url((int) $task->ID)) . '">' . esc_html(get_the_title($task)) . '</a></td>';
      echo '<td>' . esc_html($status) . '</td>';
      echo '<td>' . esc_html($priority) . '</td>';
      echo '</tr>';
    }
  
    echo '</tbody></table>';
    $this->render_widget_actions();
  }

  /**
   * Create / View All footer actions for the dashboard widget.
   *
   * @return void
   */
  private function render_widget_actions() {
    $create_url = Tasks_App::overlay_url(0, true);
    $view_url   = Tasks_App::overlay_url();

    echo '<div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px;">';
    echo '<a class="button button-primary pp-create-task" href="' . esc_url($create_url) . '">' . esc_html__('Create New Task', 'projectplot') . '</a>';
    echo '<a class="button button-secondary pp-view-tasks" href="' . esc_url($view_url) . '">' . esc_html__('View All Tasks', 'projectplot') . '</a>';
    echo '</div>';
  }
}