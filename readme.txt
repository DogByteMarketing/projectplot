=== ProjectPlot ===
Contributors: dogbytemarketing
Tags: project management, task tracking, team collaboration, project planner, productivity
Tested up to: 7.1
Stable tag: 1.2.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

ProjectPlot is a WordPress plugin that brings task and team management to WordPress.


== Description ==

ProjectPlot is a powerful and intuitive WordPress plugin that transforms your WordPress backend into a centralized hub for managing tasks. There are of course tools out there for project management, but for small businesses it's generally a lot of extra steps just create a task. This is built with small teams in mind, this way you can create tasks using a system you are already familiar with, without the need to load or install an additional application.


## Features

* Task creation
* Set task name
* Set task description
* Set task priority
* Set task status
* Subtasks via parent_id (REST API)
* Full-screen Tasks admin app (List/Board)
* REST API for create, read, update, and delete

## Roadmap

* Add ability to add projects and have it filterable
* Add additional integrations

## GDPR

We are not lawyers and always recommend doing your own compliance research into third party plugins, libraries, ect, as we've seen other plugins not be in compliance with these regulations.

Front-end assets for the Tasks admin app are loaded from your WordPress site. ProjectPlot does not set its own cookies.

### General

* Storing plugin settings
* Remembering which notices have been dismissed

### WordPress plugin (stored on your server)

* Task posts (`task_dbm`): title, description/HTML content, author, and dates
* Task meta: status, priority, due date, project, tags, parent/subtask relationship, assignee user id, and completion time
* Task activity log: user id, display name, timestamp, and change details (for example status, assignee, tags, or title updates). Inbox is built from this activity and is not stored separately
* Projects: name, description, icon, owner user id, start date, due date, status, and timestamps
* Project members: project id, user id, and role
* Tags: name, description, color, and timestamps
* Uploaded images used in task descriptions (WordPress Media Library)
* Plugin settings (site options such as enabled, debug, API enabled, and default shortcut)
* Optional API token and the admin user id it acts as, when an administrator sets one
* Per-user preferences (user meta): keyboard shortcut, admin bar Tasks link, and remember session
* JWT token version (user meta) so desktop tokens can be invalidated when a password changes
* Temporary login rate-limit data (IP and username hashed into a short-lived transient) to reduce brute-force attempts
* Optional debug log files under uploads when debug mode is enabled
* A task export the user downloads from Settings. The file includes titles, descriptions, status, priority, tags, due dates, created dates, project names, assignee usernames, and parent links. Import writes those tasks onto the site
* An analytics CSV the user downloads. The file includes task titles, status, priority, assignee names, project names, tags, created dates, due dates, completion dates, overdue state, and whether the row is a subtask

### WordPress plugin (used but not stored by ProjectPlot)

* WordPress user accounts (id, login, display name) for assignee and project member pickers; avatars may use WordPress/`get_avatar_url` (often Gravatar) and can cause browser requests to that avatar provider
* WordPress logged-in session cookies and REST nonces for editors using the admin Tasks UI (core WordPress auth)
* Browser `localStorage` in wp-admin for task and settings caches, theme, menu order, last open screen, and whether the projects menu is expanded (on the user's machine)

### External links

* The Support screen links to the WordPress.org plugin forum and reviews. Visiting those pages is optional and may be subject to WordPress.org privacy practices

### Desktop app (ProjectPlot desktop)

* Project connection profiles on the device (site URL, project name, connected user id/name)
* Auth tokens (JWT) stored on the device; encrypted with OS secure storage when available
* Local-only projects store tasks in browser `localStorage` on the device
* UI preferences (theme, default view, shortcut) in `localStorage`
* Passwords are sent only to your WordPress site during login and are not stored by the desktop app after a token is issued
* Optional user-initiated export files may include tasks/profiles; auth tokens are only included if explicitly enabled


== Installation ==

1. Backup WordPress
1. Upload the plugin files to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugins screen directly
1. Activate the plugin through the 'Plugins' screen in WordPress


== Screenshots ==

1. Preview
2. Settings


== Changelog ==

= 1.3.0 =
* Added: Full-screen Tasks admin app (List and Board)
* Added: Subtasks via parent_id
* Added: Task assignees
* Added: Task activity history
* Added: JWT login for desktop/API clients
* Added: Cookie auth so editors can use the task API from wp-admin
* Added: REST DELETE for tasks with cascade delete of subtasks
* Added: REST media upload for task images
* Added: REST settings get/update for admins
* Added: Assignable users endpoint
* Added: Admin bar Tasks link that opens the app
* Added: Parent validation (must exist, cannot be self, cannot create cycles)
* Updated: Task API payloads with parent_id, assignee, and activity
* Updated: Dashboard widget Create/View Task links open the Tasks app
* Removed: Classic Add New Task admin flow (create/edit in the app instead)

= 1.2.0 =
* Added: Subtask support via parent_id on create, update, and task responses
* Added: REST DELETE /tasks/{id} with cascade delete for descendant subtasks
* Added: Parent validation (must exist, cannot be self, cannot create cycles)
* Updated: Task API payloads include parent_id (null when the task is a root)

= 1.1.0 =
* Added: API so you can access tasks in other applications without going to the backend
* Bugfix: Completed tasks not showing when filtering by Completed.

= 1.0.1 =
* Updated: Translations

= 1.0.0 =
* Initial Release

