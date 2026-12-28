<?php

namespace DogByteMarketing\ProjectPlot;

if (!defined('ABSPATH')) exit;

use DogByteMarketing\ProjectPlot\Backend\API;
use DogByteMarketing\ProjectPlot\Backend\Custom_Post_Type;
use DogByteMarketing\ProjectPlot\Backend\Projects;
use DogByteMarketing\ProjectPlot\Backend\Tags;
use DogByteMarketing\ProjectPlot\Backend\Tasks_App;
use DogByteMarketing\ProjectPlot\Backend\Widget;

class Backend_Loader {

  /**
	 * Full path and filename of plugin.
	 *
	 * @var string $version Full path and filename of plugin.
	 */
  private $plugin;

	/**
	 * The version of this plugin.
	 *
	 * @var   string $version The current version of this plugin.
	 */
	private $version;
  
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
    $this->load_projects();
    $this->load_custom_post_type();
    $this->load_tasks_app();
    $this->load_widget();
    $this->load_api();
  }
  
  /**
   * Create project tables when the stored schema is older.
   *
   * @return void
   */
  public function load_projects() {
    add_action('init', array($this, 'install_projects'));
  }

  /**
   * @return void
   */
  public function install_projects() {
    Projects::maybe_install();
    Tags::maybe_install();
  }

  public function load_custom_post_type() {
    $custom_post_type = new Custom_Post_Type();
    $custom_post_type->init();
  }
  
  /**
   * Load fullscreen Tasks admin app
   *
   * @return void
   */
  public function load_tasks_app() {
    $tasks_app = new Tasks_App($this->plugin, $this->version);
    $tasks_app->init();
  }

  /**
   * Load dashboard widget
   *
   * @return void
   */
  public function load_widget() {
    $widget = new Widget();
    $widget->init();
  }
  
  /**
   * Load API
   *
   * @return void
   */
  public function load_api() {
    $api = new API($this->plugin, $this->version);
    $api->init();
  }

}
