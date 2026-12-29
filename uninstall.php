<?php
// Removes plugin settings. Product 3D fields stay, so re-installing keeps the models assigned.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'lv3d_settings' );
