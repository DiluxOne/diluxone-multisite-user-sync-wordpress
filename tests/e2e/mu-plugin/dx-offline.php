<?php
/**
 * Plugin Name: DiluxOne offline mount point
 * Description: Test-only, and does nothing. The mount point of the organisation's offline must-use plugin: in CI the offline step bind-mounts its own dx-offline.php over this file. Committed so Docker never has to create the file in this shared folder while wp-env's containers start together (a race that made `wp-env start` fail). Do not remove it. Its folder is mapped as mu-plugins by .wp-env.json and the Plugin Check environment; never shipped (tests/ is in .distignore).
 *
 * @package WPMUS\Tests\E2E
 */

defined( 'ABSPATH' ) || exit;
