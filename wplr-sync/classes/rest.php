<?php

class Meow_WPLR_Sync_Rest
{
	private $core = null;
	private $admin = null;
	private $namespace = 'wplr-sync/v1';

	public function __construct( $core, $admin ) {
		if ( !current_user_can( 'upload_files' ) ) {
			return;
		} 
		$this->core = $core;
		$this->admin = $admin;
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
	}

	function rest_api_init() {
		try {
			// SETTINGS
			register_rest_route( $this->namespace, '/update_option', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_update_option' )
			) );
			register_rest_route( $this->namespace, '/all_settings', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_all_settings' ),
			) );
			register_rest_route( $this->namespace, '/generate_auth_token', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_generate_auth_token' ),
			) );
			register_rest_route( $this->namespace, '/regenerate_user_token', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_regenerate_user_token' ),
			) );
			register_rest_route( $this->namespace, '/mappings', array(
				array(
					'methods' => 'GET',
					'permission_callback' => array( $this->core, 'can_access_settings' ),
					'callback' => array( $this, 'rest_get_mappings' ),
				),
				array(
					'methods' => 'POST',
					'permission_callback' => array( $this->core, 'can_access_settings' ),
					'callback' => array( $this, 'rest_save_mappings' ),
				)
			) );
			register_rest_route( $this->namespace, '/replace_theme_assistant', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_replace_theme_assistant' ),
			) );
			register_rest_route( $this->namespace, '/keywords_hierarchy', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_keywords_hierarchy' ),
			) );
			register_rest_route( $this->namespace, '/delete_keywords_hierarchy', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_delete_keywords_hierarchy' ),
			) );

			register_rest_route( $this->namespace, '/link', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_link' )
			) );
			register_rest_route( $this->namespace, '/unlink', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_unlink' )
			) );
			// They are on the Settings page, and Reset sends posts to the trash: not for everybody who can upload.
			register_rest_route( $this->namespace, '/extensions_query', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_extensions_query' )
			) );
			register_rest_route( $this->namespace, '/extensions_init', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_extensions_init' )
			) );
			register_rest_route( $this->namespace, '/extensions_reset', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_extensions_reset' )
			) );
			register_rest_route( $this->namespace, '/clean', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_clean' )
			) );
			register_rest_route( $this->namespace, '/repair', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_repair' )
			) );
			register_rest_route( $this->namespace, '/update_media', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_update_media' )
			) );

			// ORGANIZER
			$organizer = new Meow_WPLR_Sync_Organizer( $this->core, $this->namespace );
			$organizer->register_routes();

			// CONSOLIDATE
			$consolidate = new Meow_WPLR_Sync_Consolidate( $this->core, $this->namespace );
			$consolidate->register_routes();
		}
		catch (Exception $e) {
			var_dump($e);
		}
	}

	function rest_all_settings() {
		return new WP_REST_Response( [
			'success' => true,
			'data' => $this->admin->get_all_options()
		], 200 );
	}

	function rest_generate_auth_token() {
		if ( !get_option( 'wplr_public_api', false ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'The Public API is not enabled.'
			], 400 );
		}
		$token = $this->admin->generate_public_api_token();
		$qr = $this->admin->get_public_api_qr( $token );
		return new WP_REST_Response( [
			'success' => true,
			'data' => [
				'wplr_auth_token' => $token,
				'wplr_qr' => $qr
			]
		], 200 );
	}

	function rest_get_mappings() {
		$store = new Meow_WPLR_Sync_Mappings_Store();
		return new WP_REST_Response( [
			'success' => true,
			'data' => [
				'mappings' => $store->get_all(),
				'choices' => $store->get_choices(),
				'theme_assistant' => Meow_WPLR_Sync_Mappings::is_theme_assistant_active()
			]
		], 200 );
	}

	function rest_save_mappings( $request ) {
		$params = $request->get_json_params();
		if ( !isset( $params['mappings'] ) || !is_array( $params['mappings'] ) ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => 'The mappings are missing.' ], 400 );
		}
		$store = new Meow_WPLR_Sync_Mappings_Store();
		return new WP_REST_Response( [ 'success' => true, 'data' => $store->save( $params['mappings'] ) ], 200 );
	}

	// Switches from the Theme Assistant plugin to the built-in mappings. The data is shared, nothing to migrate.
	function rest_replace_theme_assistant() {
		require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		if ( Meow_WPLR_Sync_Mappings::is_theme_assistant_active() ) {
			$class = new ReflectionClass( 'WPLR_Theme_Assistant' );
			$plugin = plugin_basename( $class->getFileName() );
			$is_network = is_plugin_active_for_network( $plugin );
			if ( !current_user_can( $is_network ? 'manage_network_plugins' : 'deactivate_plugin', $plugin ) ) {
				return new WP_REST_Response( [ 'success' => false,
					'message' => __( 'You are not allowed to deactivate Theme Assistant. Please ask your administrator.', 'wplr-sync' )
				], 403 );
			}
			deactivate_plugins( $plugin );
			if ( is_plugin_active( $plugin ) ) {
				return new WP_REST_Response( [ 'success' => false,
					'message' => __( 'Theme Assistant could not be deactivated. Please do it in the Plugins screen.', 'wplr-sync' )
				], 500 );
			}
		}
		update_option( 'wplr_mappings_enabled', '1' );
		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	function rest_regenerate_user_token() {
		$user_id = get_current_user_id();
		if ( !$user_id ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'No user is currently logged in.'
			], 400 );
		}
		try {
			$token = $this->core->generate_auth_token( $user_id );
			return new WP_REST_Response( [
				'success' => true,
				'data' => [
					'wplr_user_token' => $token
				]
			], 200 );
		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_keywords_hierarchy() {
		$hierarchy = $this->core->get_keywords_hierarchy();
		return new WP_REST_Response( [
			'success' => true,
			'data' => $hierarchy
		], 200 );
	}

	function rest_delete_keywords_hierarchy($request) {
		$params = $request->get_json_params();
		$delete_keyword = isset( $params['delete_keyword'] ) ? $params['delete_keyword'] : null;

		if (!$delete_keyword) {
			return new WP_REST_Response([
				'success' => false,
				'message' => 'delete_keyword is missing.',
			], 400 );
		}
		$data = $this->core->delete_keyword( $delete_keyword );
		return new WP_REST_Response( [ 'success' => true, 'data' => $data ], 200 );
	}

	function rest_update_option( $request ) {
		$params = $request->get_json_params();
		try {
			$name = $params['name'];
			$options = $this->admin->list_options();
			if ( !array_key_exists( $name, $options ) ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'This option does not exist.' ], 200 );
			}
			$value = is_bool( $params['value'] ) ? ( $params['value'] ? '1' : '' ) : $params['value'];
			// update_option() also answers false when the value is already the right one.
			$success = update_option( $name, $value ) || (string)get_option( $name ) === (string)$value;
			if ( $success && $name === 'wplr_debuglogs' ) {
				$value ? $this->core->log( 'Photo Engine ' . WPLR_SYNC_VERSION . ', WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION ) : $this->core->delete_log();
			}
			if ( $success ) {
				$res = $this->validate_updated_option( $name );
				$result = $res['result'];
				$message = $res['message'];
				return new WP_REST_Response([ 'success' => $result, 'message' => $message ], 200 );
			}
			return new WP_REST_Response([ 'success' => false, 'message' => "Could not update option." ], 200 );
		} 
		catch (Exception $e) {
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	function validate_updated_option( $option_name ) {
		$wplr_library_show_hierarchy = get_option( 'wplr_library_show_hierarchy', 'none' );
		$wplr_public_api = get_option( 'wplr_public_api', false );
		if ( $wplr_library_show_hierarchy === '' )
			update_option( 'wplr_library_show_hierarchy', 'none' );
		if ( $wplr_public_api === '' )
			update_option( 'wplr_public_api', false );
		if (!get_option( 'wplr_public_api', false ) && get_transient( 'wplr_auth_token' ) !== false) {
			delete_transient( 'wplr_auth_token' );
		}
		return $this->createValidationResult();
	}

	function createValidationResult( $result = true, $message = null) {
		$message = $message ? $message : __( 'OK', 'wplr-sync' );
		return ['result' => $result, 'message' => $message];
	}

	function rest_unlink($request) {
		$params = $request->get_json_params();
		$lr_id = isset( $params['lrId'] ) ? (int)$params['lrId'] : null;
		$wp_id = isset( $params['wpId'] ) ? (int)$params['wpId'] : null;
		$afterDelete = isset( $params['afterDelete'] ) ? (int)$params['afterDelete'] : false;

		list($result, $message, $code) = $this->validate_link_unlink($lr_id, $wp_id);
		if ( $result && $afterDelete && !current_user_can( 'delete_post', $wp_id ) ) {
			list($result, $message, $code) = [ false, 'You are not allowed to delete this media.', 403 ];
		}

		if (!$result) {
			return new WP_REST_Response([
				'success' => $result,
				'message' => $message,
			], $code );
		}

		$result = $this->core->unlink_media( $lr_id, $wp_id );

		if ($result && $afterDelete) {
			wp_delete_attachment( $wp_id );
		}

		return new WP_REST_Response([
			'success' => $result,
			'data' => !$result ? null : [
				'wp_id' => $wp_id,
				'lr_id' => null
			],
			'message' => $result ? 'Success.' : $this->core->get_error(),
		], 200 );
	}

	function rest_link($request) {
		$params = $request->get_json_params();
		$lr_id = isset( $params['lrId'] ) ? (int)$params['lrId'] : null;
		$wp_id = isset( $params['wpId'] ) ? (int)$params['wpId'] : null;

		list($result, $message, $code) = $this->validate_link_unlink($lr_id, $wp_id);

		if (!$result) {
			return new WP_REST_Response([
				'success' => $result,
				'message' => $message,
			], $code );
		}

		$sync = $this->core->link_media( $lr_id, $wp_id );
		$result = (bool)$sync;
		return new WP_REST_Response([
			'success' => $result,
			'data' => !$result ? null : [
				'wp_id' => $wp_id,
				'lr_id' => $sync->lr_id,
				'lastsync' => $sync->lastsync,
				'synced' => $this->core->to_timestamp( $sync->lastsync )
			],
			'message' => $result ? 'Success.' : $this->core->get_error(),
		], 200 );
	}

	// Several tasks at once, or a single one. They stop at the first error: the answer says how many were done.
	function rest_extensions_query($request) {
		$params = $request->get_json_params();
		$tasks = $params['tasks'] ?? ( isset( $params['task'] ) ? array( $params['task'] ) : array() );
		if ( empty( $tasks ) || !is_array( $tasks ) )
			return new WP_REST_Response([
				'success' => false,
				'message' => 'The tasks are missing.'
			], 500 );
		$done = 0;
		try {
			foreach ( $tasks as $task ) {
				$this->run_extensions_task( (array)$task );
				$done++;
			}
			return new WP_REST_Response([ 'success' => true, 'done' => $done ], 200 );
		}
		catch ( Throwable $e ) {
			error_log( print_r( $e, true ) );
			return new WP_REST_Response([
				'success' => false,
				'done' => $done,
				'message' => $e->getMessage() ?: 'An exception was caught and written in the PHP error logs.',
			], 500 );
		}
	}

	private function run_extensions_task( $task ) {
		if ( $task['action'] == 'add_collection' ) {
			if ( $task['is_folder'] )
				do_action( 'wplr_create_folder', (int)$task['wp_col_id'], (int)$task['wp_folder_id'], array( 'name' => $task['name'] ) );
			else
				do_action( 'wplr_create_collection', (int)$task['wp_col_id'], (int)$task['wp_folder_id'], array( 'name' => $task['name'] ) );
		}
		else if ( $task['action'] == 'remove_collection' ) {
			if ( $task['is_folder'] )
				do_action( 'wplr_remove_folder', (int)$task['wp_col_id'] );
			else
				do_action( 'wplr_remove_collection', (int)$task['wp_col_id'] );
		}
		else if ( $task['action'] == 'add_media' )
			do_action( 'wplr_add_media_to_collection', (int)$task['wp_id'], (int)$task['wp_col_id'] );
		else if ( $task['action'] == 'remove_media' )
			do_action( 'wplr_remove_media_from_collection', (int)$task['wp_id'], (int)$task['wp_col_id'] );
		else if ( $task['action'] == 'add_tag' ) {
			$pTagParent = $this->core->get_meta( 'tag_parent', (int)$task['id'] );
			do_action( 'wplr_add_tag', (int)$task['id'], $task['name'], $pTagParent );
		}
		else if ( $task['action'] == 'remove_tag' )
			do_action( 'wplr_remove_tag', (int)$task['id'] );
		else if ( $task['action'] == 'update_tag' )
			do_action( 'wplr_update_tag', (int)$task['id'], $task['name'], (int)$task['parent'] );
		else if ( $task['action'] == 'add_media_tag' )
			do_action( 'wplr_add_media_tag', (int)$task['wp_id'], (int)$task['id'] );
		else if ( $task['action'] == 'remove_media_tag' )
			do_action( 'wplr_remove_media_tag', (int)$task['wp_id'], (int)$task['id'] );
	}

	function rest_extensions_init($request) {
		global $wpdb;
		$params = $request->get_json_params();
		$isRemoval = isset( $params['is_removal'] ) && $params['is_removal'] == 1;
		$tbl_m = $wpdb->prefix . 'lrsync';
		$tbl_r = $wpdb->prefix . 'lrsync_relations';
		$tbl_t = $wpdb->prefix . 'lrsync_meta';

		$tasks = array();
		$tagTasks = array();

		// Tags
		$tags = $wpdb->get_results( $wpdb->prepare( "SELECT id as id, value as name FROM $tbl_t WHERE name = %s", 'tag_name' ), ARRAY_A );
		foreach ( $tags as $tag )
			array_push( $tagTasks, array_merge( array( 'action' => $isRemoval ? 'remove_tag' : 'add_tag' ), $tag ) );

		// Tag's Parents
		if ( !$isRemoval ) {
			$tags = $wpdb->get_results( $wpdb->prepare( "SELECT m1.id as id, m1.value as name, m2.value as parent
				FROM $tbl_t m1
				JOIN $tbl_t m2 ON m2.id = m1.id AND m2.name = %s
				WHERE m1.name = %s", 'tag_parent', 'tag_name' ), ARRAY_A );

			foreach ( $tags as $tag )
				array_push( $tagTasks, array_merge( array( 'action' => 'update_tag' ), $tag ) );
		}

		// The tasks are executed in this order: what contains (tags, folders, collections) has to be created before
		// what it contains. The removal is the other way around: a term is only deleted once nothing uses it.
		if ( !$isRemoval )
			$tasks = $tagTasks;

		// Collections
		$collections = $this->core->read_collections_recursively( null, array(), $isRemoval );
		if ( $isRemoval )
			$collections = array_reverse( $collections );
		$tasks = array_merge( $tasks, $collections );

		// Photos
		foreach ( $collections as $c ) {
			if ( !$c['is_folder'] ) {
				$photos = $wpdb->get_results( $wpdb->prepare( "SELECT wp_id, wp_col_id, sort FROM $tbl_r WHERE wp_col_id = %d ORDER BY sort", $c['wp_col_id'] ), ARRAY_A );
				foreach ( $photos as $p )
					array_push( $tasks, array_merge( array( 'action' => $isRemoval ? 'remove_media' : 'add_media' ), $p ) );
			}
		};

		// Media Tags
		$tags = $wpdb->get_results( $wpdb->prepare( "
			SELECT id as wp_id, value as id
			FROM $tbl_t
			WHERE name = %s", 'media_tag' ), ARRAY_A );
		foreach ( $tags as $tag )
			array_push( $tasks, array_merge( array( 'action' => $isRemoval ? 'remove_media_tag' : 'add_media_tag' ), $tag ) );

		// A keyword was created after its parent, so in the reverse order it goes first.
		if ( $isRemoval )
			$tasks = array_merge( $tasks, array_reverse( $tagTasks ) );

		return new WP_REST_Response([
			'success' => true,
			'data' => $tasks
		], 200 );
	}

	function rest_extensions_reset() {
		try {
			do_action( 'wplr_reset' );
			return new WP_REST_Response([
				'success' => true,
			], 200 );
		}
		catch ( Exception $e ) {
			error_log( print_r( $e, true ) );
			return new WP_REST_Response([
				'success' => false,
				'data' => 'An exception was caught and written in the PHP error logs.'
			], 500 );
		}
	}

	function rest_clean() {
		global $wpdb;
		$tbl_m = $wpdb->prefix . 'lrsync';
		$tbl_r = $wpdb->prefix . 'lrsync_relations';
		$tbl_c = $wpdb->prefix . 'lrsync_collections';
		$tbl_mt = $wpdb->prefix . 'lrsync_meta';
		try {
			do_action( 'wplr_clean' );
			$wpdb->query( "DELETE FROM $tbl_m WHERE wp_id NOT IN (SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment')" );
			$wpdb->query( "DELETE FROM $tbl_r WHERE wp_id NOT IN (SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment')" );
			$wpdb->query( "DELETE FROM $tbl_r WHERE wp_col_id NOT IN (SELECT wp_col_id FROM $tbl_c)" );
			$wpdb->query( "DELETE FROM $tbl_mt WHERE name = 'media_tag' AND id NOT IN (SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment')" );
			meow_wplrsync_activate();
			return new WP_REST_Response([
				'success' => true,
			], 200 );
		}
		catch ( Exception $e ) {
			error_log( print_r( $e, true ) );
			return new WP_REST_Response([
				'success' => false,
				'data' => 'An exception was caught and written in the PHP error logs.'
			], 500 );
		}
	}

	function rest_repair() {
		$messages = $this->core->check_db();

		if ( empty( $messages ) ) {
			$messages[] = '🟢 No issues found.';
		}

		return new WP_REST_Response([
			'success' => true,
			'data' => $messages
		], 200 );
	}

	// Only the texts which are given change.
	function rest_update_media( $request ) {
		$params = $request->get_json_params();
		$wp_id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
		// wp_update_post() checks no rights, so upload_files alone let an Author rewrite any post or page.
		if ( get_post_type( $wp_id ) !== 'attachment' || !current_user_can( 'edit_post', $wp_id ) ) {
			return new WP_REST_Response([
				'success' => false,
				'message' => 'You are not allowed to edit this media.',
			], 403 );
		}
		$post = array( 'ID' => $wp_id );
		foreach ( array( 'title' => 'post_title', 'caption' => 'post_excerpt', 'description' => 'post_content' ) as $name => $column ) {
			if ( isset( $params[$name] ) ) {
				$post[$column] = $params[$name];
			}
		}
		// WordPress removes one level of slashes: without wp_slash(), a backslash in a text is lost.
		$result = count( $post ) > 1 ? wp_update_post( wp_slash( $post ), true ) : $wp_id;
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response([
				'success' => false,
				'message' => $result->get_error_message(),
			], 500 );
		}
		if ( isset( $params['alt'] ) ) {
			update_post_meta( $wp_id, '_wp_attachment_image_alt', wp_slash( wp_strip_all_tags( $params['alt'], true ) ) );
		}
		return new WP_REST_Response([
			'success' => true,
		], 200 );
	}

	/**
	 * Private Methods
	 */
	private function validate_link_unlink($lr_id, $wp_id)
	{
		if ( !current_user_can('upload_files') ) {
			return [ false, 'You do not have the roles to perform this action.', 403 ];
		}
		if ( $lr_id === '' || $lr_id === null || $wp_id === '' || $wp_id === null ) {
			return [ false, 'Some information is missing.', 422 ];
		}
		// upload_files alone let an Author link, unlink (and delete) anyone's media.
		if ( get_post_type( $wp_id ) !== 'attachment' || !current_user_can( 'edit_post', $wp_id ) ) {
			return [ false, 'You are not allowed to edit this media.', 403 ];
		}
		return [ true, null, null ];
	}
}
