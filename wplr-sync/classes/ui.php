<?php

class Meow_WPLR_Sync_UI {
	private $core = null;

	function __construct( $core ) {
		$this->core = $core;
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
	}

	function admin_menu() {
		// The "read" capability alone would show it to the subscribers, who can't use it.
		if ( !get_option( 'wplr_media_organizer' ) || !$this->core->can_access_features() ) {
			return;
		}
		$page = add_media_page( 'Organizer', __( 'Organizer', 'wplr-sync' ), 'read',
			'wplr_sync_dashboard', array( $this, 'wplr_sync_dashboard' ), 1 );
		// To pick photos from WordPress.
		add_action( "admin_print_styles-$page", 'wp_enqueue_media' );
	}

	public function wplr_sync_dashboard() {
		echo '<div id="wplr-sync-dashboard"></div>';
	}
}
