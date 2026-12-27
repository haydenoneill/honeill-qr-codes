<?php
/** Stand-in for WordPress's wp-admin/includes/file.php in tests/run.php, where ABSPATH is the tests folder. */
function wp_tempnam($name) { return tempnam(sys_get_temp_dir(), $name); }
