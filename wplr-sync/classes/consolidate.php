<?php

/**
 * Consolidate: the photos which aren't linked to Lightroom, the ones the user chose to ignore, and the ones linked to
 * the same photo of Lightroom. The Organizer's API gives their details.
 */
class Meow_WPLR_Sync_Consolidate {

	private $core = null;
	private $namespace = null;

	public function __construct( $core, $namespace ) {
		$this->core = $core;
		$this->namespace = $namespace;
	}

	public function register_routes() {
		$permission = array( $this->core, 'can_access_settings' );
		register_rest_route( $this->namespace, '/consolidate', array(
			array(
				'methods' => 'GET',
				'permission_callback' => $permission,
				'callback' => function() {
					return new WP_REST_Response( array( 'success' => true, 'data' => $this->get_lists() ), 200 );
				}
			),
			array(
				'methods' => 'POST',
				'permission_callback' => $permission,
				'callback' => array( $this, 'change' )
			)
		) );
	}

	private function get_lists() {
		global $wpdb;
		$tbl_lr = $wpdb->prefix . 'lrsync';
		$original = '';
		if ( $this->core->wpml_media_is_installed() ) {
			global $sitepress;
			$original = $wpdb->prepare( "AND p.ID IN ( SELECT element_id FROM {$wpdb->prefix}icl_translations
				WHERE element_type = 'post_attachment' AND language_code = %s )", $sitepress->get_default_language() );
		}
		$twice = array();
		foreach ( $this->core->list_duplicates() as $photo ) {
			$twice[] = array( 'lr' => (int)$photo->lr_id, 'file' => (string)$photo->lr_file, 'photos' => wp_parse_id_list( $photo->wpids ) );
		}
		return array(
			'unlinked' => array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM $wpdb->posts p
				WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE 'image/%'
				AND p.ID NOT IN ( SELECT wp_id FROM $tbl_lr WHERE wp_id IS NOT NULL ) $original ORDER BY p.post_date DESC, p.ID DESC" ) ),
			'ignored' => array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM $wpdb->posts p
				INNER JOIN $tbl_lr l ON l.wp_id = p.ID AND l.lr_id = 0 GROUP BY p.ID ORDER BY p.post_date DESC, p.ID DESC" ) ),
			'twice' => $twice
		);
	}

	// action: ignore, restore (stop ignoring), link (to the ID "lr"), unlink, or delete. Answers with the photos changed.
	public function change( $request ) {
		$action = (string)$request['action'];
		$done = array();
		$error = null;
		foreach ( wp_parse_id_list( $request['ids'] ) as $id ) {
			if ( get_post_type( $id ) !== 'attachment' || !current_user_can( $action === 'delete' ? 'delete_post' : 'edit_post', $id ) ) {
				$error = __( 'You are not allowed to change this photo.', 'wplr-sync' );
			}
			else if ( $this->apply( $action, $id, (int)$request['lr'] ) ) {
				$done[] = $id;
			}
			else {
				$error = $this->core->get_error();
			}
		}
		if ( empty( $done ) ) {
			return new WP_REST_Response( array( 'success' => false,
				'message' => is_string( $error ) && $error ? $error : __( 'There is nothing to change.', 'wplr-sync' ) ), 400 );
		}
		return new WP_REST_Response( array( 'success' => true, 'data' => $done ), 200 );
	}

	private function apply( $action, $id, $lr_id ) {
		$link = $this->core->get_sync_info( $id );
		$is_linked = $link && (int)$link->lr_id > 0;
		switch ( $action ) {
			case 'ignore':
				// Never on a photo from Lightroom: its link would be lost.
				return !$is_linked && $this->core->link_media( 0, $id );
			case 'restore':
				return $link && !$is_linked && $this->core->unlink_media( null, $id );
			case 'link':
				return $lr_id > 0 && $this->core->link_media( $lr_id, $id );
			case 'unlink':
				return $is_linked && $this->core->unlink_media( null, $id );
			case 'delete':
				return $is_linked && $this->core->unlink_media( null, $id ) && wp_delete_attachment( $id );
		}
		return false;
	}
}
