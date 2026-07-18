![ProjectPlot Banner](.wordpress-org/banner-1880x609.png)

## Description

ProjectPlot is a powerful and intuitive WordPress plugin that transforms your WordPress backend into a centralized hub for managing tasks. There are of course tools out there for project management, but for small businesses it's generally a lot of extra steps just create a task. This is built with small teams in mind, this way you can create tasks using a system you are already familiar with, without the need to load or install an additional application.

### Features

- Task creation
- Set task name
- Set task description
- Set task priority
- Set task status
- Subtasks via `parent_id` (REST API)
- Full-screen Tasks admin app (List/Board) powered by the REST API
- REST API for create, read, update, and delete

## Roadmap

- Add ability to add projects and have it filterable
- Add additional integrations

## GDPR

We are not lawyers and always recommend doing your own compliance research into third party plugins, libraries, ect, as we've seen other plugins not be in compliance with these regulations.

This plugin uses the Bootstrap, BootStrap Icons, and SweetAlert2 3rd party libraries. These libraries are loaded locally to be compliant with data protection regulations.

This plugin collects and stores certain data on your server to ensure proper functionality. This includes:

* Storing plugin settings
* Remembering which notices have been dismissed


## Installation

1. Backup your WordPress site.
2. Upload the plugin files to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugins screen directly.
3. Activate the plugin through the 'Plugins' screen in WordPress.

## Screenshots

![Preview](.wordpress-org/screenshot-1.jpg)
![Plugin Settings](.wordpress-org/screenshot-2.jpg)

## Changelog

### 1.3.0
- Added: Full-screen All Tasks admin app (List and Board) using the REST API
- Added: Logged-in editors can use the task API from wp-admin (cookie auth)
- Removed: Add New Task from the Tasks admin submenu (create tasks in the app)
- Updated: Dashboard widget Create New Task opens the Tasks app

### 1.2.0
- Added: Subtask support via `parent_id` on create, update, and task responses
- Added: REST DELETE `/tasks/{id}` with cascade delete for descendant subtasks
- Added: Parent validation (must exist, cannot be self, cannot create cycles)
- Updated: Task API payloads include `parent_id` (`null` when the task is a root)

### 1.1.0
- Added: API so you can access tasks in other applications without going to the backend
- Bugfix: Completed tasks not showing when filtering by Completed.

### 1.0.1
- Updated: Translations

### 1.0.0
- Initial Release
