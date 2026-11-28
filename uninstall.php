<?php
/**
 * On uninstall: remove settings and original-file backups.
 * (Uploaded SVG files stay in the Media Library.)
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'svgmo_options' );
delete_post_meta_by_key( '_svgmo_original' );
