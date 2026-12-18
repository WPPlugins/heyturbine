<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/heyturbine.php';

heyturbine_disconnect_remote( 'uninstall' );
heyturbine_forget_connection();
delete_option( 'heyturbine_activated_at' );
delete_option( 'heyturbine_activation_count' );
delete_option( 'heyturbine_page_views' );
delete_option( 'heyturbine_notices' );
