<?php

class Meow_WPLR_Sync_API {

	private $running = true;
	private $ob_enabled = false;
	private $ob = false;
	private $user = null;
	private $error = null;
	private $result = array(
		'success' => false,
		'error' => array(
			'message' => 'The API did not respond to that request. Please contact the developer.'
		)
	);

	public function __construct() {
		if ( $this->endsWith( $_SERVER['REQUEST_URI'], '/?wplr-sync-api' ) ) {
			$this->ob_enabled = get_option( 'wplr_catch_errors', false );
			add_action( 'init', array ( $this, 'handleRequest' ), 20, 0 );
			define( 'DOING_WPLR_REQUEST', 1 );
		}
	}

	function endsWith( $haystack, $needle ) {
		if ( $needle === '' )
			return true;
		$diff = strlen( $haystack ) - strlen( $needle );
		return $diff >= 0 && strpos( $haystack, $needle, $diff ) !== false;
	}

	public function handleRequest() {
		global $wplr;
		$this->initialize();

		// GET could returns some information about Photo Engine
		if ( $_SERVER['REQUEST_METHOD'] === 'GET' ) {
			$this->response( array( 'message' => "Photo Engine says hi!" ) );
		}
		// Upload
		else if ( isset( $_POST['action'] ) && $_POST['action'] === 'sync' ) {
			if ( !$user = $this->auth( isset( $_POST['token'] ) ? wp_unslash( $_POST['token'] ) : null ) ) {
				$this->response( null, false, $this->error );
				$this->finalize();
			}
			$wplr->log( "Action: sync" );
			$this->sync( $_POST );
		}
		// Other action
		else {
			$body = file_get_contents('php://input');
			$args = json_decode( $body );
			if ( !is_object( $args ) || !isset( $args->action ) ) {
				$this->response( null, false, "Invalid request." );
				$this->finalize();
			}
			if ( !$user = $this->auth( isset( $args->token ) ? $args->token : null ) ) {
				$this->response( null, false, $this->error );
				$this->finalize();
			}
			$wplr->log( "Action: " . $args->action );
			if ( $args->action === 'presync' )
				$this->presync( $args );
			else if ( $args->action === 'sync_collection' )
				$this->sync_collection( $args );
			else if ( $args->action === 'delete_collection' )
				$this->delete_collection( $args );
			else if ( $args->action === 'order_collection' )
				$this->order_collection( $args );
			else if ( $args->action === 'delete' )
				$this->delete( $args );
			else if ( $args->action === 'userinfo' )
				$this->userinfo( $args );
			else if ( $args->action === 'list_wpids' )
				$this->list_wpids( $args );
			else if ( $args->action === 'unlink' )
				$this->unlink( $args );
			else if ( $args->action === 'link' )
				$this->link( $args );
			else if ( $args->action === 'linkinfo_upload' )
				$this->linkinfo_upload( $args );
			else if ( $args->action === 'linkinfo' )
				$this->linkinfo( $args );
			else if ( $args->action === 'linkinfo_bulk' )
				$this->linkinfo_bulk( $args );
			else if ( $args->action === 'list_unlinks' )
				$this->list_unlinks( $args );
			else if ( $args->action === 'list_sync_media' )
				$this->list_sync_media( $args );
			else
				$this->response( null, false, "Action not available." );
		}
		$this->finalize();
	}

	function initialize() {
		global $wplr;
		if ( $this->ob_enabled ) {
			if ( ob_start( array( $this, 'buffer_end' ) ) ) {
				$this->ob = true;
				$wplr->log( "Output buffering started." );
			}
			else {
				$wplr->log( "Output buffering did not start." );
			}
		}
		$this->running = true;
	}

	function buffer_end( $buffer ) {
		return "";
	}

	/**
	 * {@inheritDoc}
	 * @see Meow_WPLR_Sync_API::auth()
	 */
	function auth( $token ) {
		global $wplr, $wpdb;

		// Failed attempts are counted per IP: a token can't be guessed by hammering the endpoint.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$fail_key = 'wplr_api_fail_' . md5( $ip );
		$fails = (int) get_transient( $fail_key );
		if ( $fails >= 20 ) {
			$this->error = "Too many failed attempts. Please try again in 15 minutes.";
			$wplr->log( $this->error );
			return false;
		}

		// A pasted token often carries spaces, line breaks or invisible characters; a token never has any.
		if ( is_string( $token ) ) {
			$clean = preg_replace( '/[\s\p{C}]+/u', '', $token );
			$token = is_string( $clean ) ? $clean : trim( $token );
		}
		if ( !is_string( $token ) || strlen( $token ) < 12 || strlen( $token ) > 128 ) {
			$this->error = "Authentification is missing.";
			$wplr->log( $this->error );
			set_transient( $fail_key, $fails + 1, 15 * MINUTE_IN_SECONDS );
			return false;
		}

		// $wpdb->usermeta is the table WordPress itself writes the token to (multisite and custom tables included).
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta}
			WHERE meta_value = %s AND meta_key = %s", $token, 'wplr_auth_token' ) );
		// The SQL match can be case-insensitive (collation): the token must match exactly.
		if ( empty( $row ) || !is_string( $row->meta_value ) || !hash_equals( $row->meta_value, $token ) ) {
			$this->error = "This token seems to be invalid.";
			// Never log the token itself: only what tells a bad paste from a lookup problem.
			$stored = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta}
				WHERE meta_key = %s AND meta_value <> ''", 'wplr_auth_token' ) );
			$wplr->log( $this->error . " Received " . strlen( $token ) . " characters ("
				. ( ctype_alnum( $token ) ? "letters and digits only" : "with other characters" ) . "), "
				. "{$stored} user token(s) stored in {$wpdb->usermeta}."
				. ( $wpdb->last_error ? " DB error: " . $wpdb->last_error : "" ) );
			set_transient( $fail_key, $fails + 1, 15 * MINUTE_IN_SECONDS );
			return false;
		}
		$this->user = get_userdata( $row->user_id );
		if ( empty( $this->user ) ) {
			$this->error = 'User does not exist.';
			$wplr->log( $this->error );
			return false;
		}

		// Act as this user, so every capability check below applies to them.
		wp_set_current_user( $this->user->ID );
		if ( !current_user_can( 'upload_files' ) ) {
			$this->error = 'This user is not allowed to upload files.';
			$wplr->log( $this->error );
			$this->user = null;
			return false;
		}
		$wplr->log( "Authenticated as " . $this->user->user_login );
		return $this->user;
	}

	// The attachment(s) behind a Lightroom ID must be editable (or deletable) by the authenticated user.
	function can_on_lr_id( $lr_id, $cap ) {
		global $wplr;
		foreach ( (array) $wplr->list_wpids( (int) $lr_id ) as $row ) {
			if ( !empty( $row->wp_id ) && !current_user_can( $cap, (int) $row->wp_id ) ) {
				return false;
			}
		}
		return true;
	}

	function can_on_wp_id( $wp_id, $cap ) {
		$wp_id = (int) $wp_id;
		return $wp_id > 0 && get_post_type( $wp_id ) === 'attachment' && current_user_can( $cap, $wp_id );
	}

	/**
	 * The final post-process for every responce
	 * @param array|string|Meow_WPLR_Sync_LRInfo $payload
	 */
	function response( $payload, $success = true, $error = null ) {
		global $wplr;
		$wplr->get_version();
		$r = array(
			'success' => $success,
			'payload' => $payload,
			'error' => is_string( $error ) ? array( 'message' => $error ) : $error,
			'version' => $wplr->get_version(),
		);
		$this->result = &$r;
		return $r;
	}

	function finalize() {
		if ( $this->ob ) {
			global $wplr;
			$content = ob_get_contents();
			if ( !empty( $content ) ) {
				error_log( "There was unwanted activity during the Photo Engine process (probably generated by another plugin). Request: " . $_SERVER['REQUEST_URI'] . ". The output which was caught will follow: " . $content );
				$wplr->log( "There was unwanted activity during the Photo Engine process (probably generated by another plugin). Request: " . $_SERVER['REQUEST_URI'] . ". The output which was caught will follow.\r\n" . $content, true );
			}
			if ( !ob_end_clean() )
				$wplr->log( "[OB] CLEAN FAILED" );
			$wplr->log( "[OB] END (OB level is now " . ob_get_level() . ")" );
			if ( ob_get_level() > 0 ) {
				while ( @ob_end_clean() ) {}
				$wplr->log( "[OB] ALL END" );
			}
		}
		$this->running = false;
		wp_send_json( $this->result, 200 );
		exit;
	}

	/**
	 * {@inheritDoc}
	 * @see Meow_WPLR_Sync_API::sync()
	 */
	function sync( $args ) {
		global $wplr;

		if ( !$_FILES || !isset( $_FILES['file'] ) ) {
			$wplr->log( 'Parameter missing.' );
			return $this->response( null, false, 'Parameter missing.' );
		}

		$filename = isset( $args['file'] ) ? $args['file'] : '';
		
		$allowed_mimes = get_allowed_mime_types();
		$filetype = wp_check_filetype( $filename, $allowed_mimes );

		$is_valid = $filetype['type'] && $filetype['ext'] && $filetype['ext'] !== false;

		if ( !$is_valid ) {
			$wplr->log( 'File type validation failed: ' . $filetype['type'] );
			return $this->response( null, false, 'File type validation failed: ' . $filetype['type'] );
		}

		// Decode tags 
		$args["tags"] = json_decode( stripslashes( $args["tags"] ), true );
		$args = apply_filters( 'wplr_sync_api_sync_args', $args );

		$lrinfo = new Meow_WPLR_Sync_LRInfo();
		$lrinfo->lr_id = $args["id"];
		$lrinfo->lr_file = $args["file"];
		$lrinfo->lr_title = $args["title"];
		$lrinfo->lr_caption = $args["caption"];
		$lrinfo->lr_desc = $args["desc"];
		$lrinfo->lr_alt_text = $args["altText"];
		$lrinfo->sync_title = $args["syncTitle"];
		$lrinfo->sync_caption = $args["syncCaption"];
		$lrinfo->sync_desc = $args["syncDesc"];
		$lrinfo->sync_alt_text = $args["syncAltText"];
		$lrinfo->tags = $args["tags"];
		$file = $_FILES['file']['tmp_name'];

		// Syncing over an existing photo replaces its file: the user must be allowed to edit it.
		if ( !$this->can_on_lr_id( $args["id"], 'edit_post' ) ) {
			return $this->response( null, false, 'You are not allowed to edit this media.' );
		}

		if ( !isset( $args["wp_col_id"] ) || $args["wp_col_id"] == null )
			$args["wp_col_id"] = -1;
		if ( !$sync = $wplr->sync_media( $lrinfo, $file, $args["wp_col_id"], $this->user->ID ) ) {
			return $this->response( null, false, $wplr->get_error() );
		}

		return $this->response($sync);
	}

	function presync( $args ) {
		global $wplr;
		if ( defined ('HHVM_VERSION' ) ) {
			$max_execution_time = ini_get( 'max_execution_time' ) ? (int)ini_get( 'max_execution_time' ) : 30;
			$post_max_size = ini_get( 'post_max_size' ) ? (int)$wplr->parse_ini_size( ini_get( 'post_max_size' ) ) : (int)ini_get( 'hhvm.server.max_post_size' );
			$upload_max_filesize = ini_get( 'upload_max_filesize' ) ? (int)$wplr->parse_ini_size( ini_get( 'upload_max_filesize' ) ) : (int)ini_get( 'hhvm.server.upload.upload_max_file_size' );
		}
		else {
			$max_execution_time = (int)ini_get( 'max_execution_time' );
			$post_max_size = (int)$wplr->parse_ini_size( ini_get( 'post_max_size' ) );
			$upload_max_filesize = (int)$wplr->parse_ini_size( ini_get( 'upload_max_filesize' ) );
		}
		$max = min( $post_max_size, $upload_max_filesize );
		$presync = array(
			'max_execution_time' => $max_execution_time > 0 ? $max_execution_time : 666,
			'post_max_size' => $post_max_size,
			'upload_max_filesize' => $upload_max_filesize > 0 ? $upload_max_filesize : 66600000,
			'max_size' => $max > 0 ? $max : 66600000
		);
		return $this->response( $presync );
	}

	// Order collection
	function order_collection( $args ) {
		global $wplr;
		$remoteId = property_exists( $args, 'remoteId' ) ? $args->remoteId : null;
		$lrIds = property_exists( $args, 'lrIds' ) ? $args->lrIds : null;
		$order = property_exists( $args, 'order' ) ? $args->order : null;
		if ( empty( $remoteId ) )
			return $this->response( true );

		if ( empty( $lrIds ) ) {
			$res = $wplr->order_collection_by( $remoteId, $order );
			return $this->response( $res );
		}
		else {
			$res = $wplr->order_collection( $remoteId, $lrIds );
			return $this->response( $res );
		}
	}

	// Sync file
	function sync_collection( $args ) {
		global $wplr;
		$hierarchy = $args->hierarchy;
		if ( !$list = $wplr->sync_collection( $hierarchy ) ) {
			return $this->response( null, false, $wplr->get_error() );
		}
		return $this->response( $list );
	}

	// Delete collection
	function delete_collection( $args ) {
		global $wplr;
		$res = false;
		// Deleting a collection also deletes its photos, which may belong to anyone.
		if ( !current_user_can( 'delete_others_posts' ) ) {
			return $this->response( null, false, 'You are not allowed to delete collections.' );
		}
		if ( property_exists( $args, 'remoteId' ) )
			$res = $wplr->delete_collection( $args->remoteId );
		return $this->response( $res );
	}

	// Delete file
	function delete( $args ) {
		global $wplr;
		$collectionId = -1;
		if ( property_exists( $args, 'collection_id' ) )
			$collectionId = $args->collection_id;
		if ( !property_exists( $args, 'lr_id' ) || !$this->can_on_lr_id( $args->lr_id, 'delete_post' ) ) {
			return $this->response( null, false, 'You are not allowed to delete this media.' );
		}
		$list = $wplr->delete_media( (int) $args->lr_id, $collectionId );
		return $this->response( $list );
	}

	// Get the User
	function userinfo( $args ) {
		// Only what Lightroom shows. The whole user record held the password hash and the email.
		return $this->response( array(
			'ID' => (string) $this->user->ID,
			'user_login' => $this->user->user_login,
			'display_name' => $this->user->display_name,
		) );
	}

	/*******************************************************************
	 * TOTAL SYNCHRONIZATION MODULE
	 ******************************************************************/

	// Get WP IDs for a given LR ID
	function list_wpids( $args ) {
		global $wplr;
		$res = $wplr->list_wpids( $args->lr_id );
		return $this->response( $res );
	}

	// Unlink
	function unlink( $args ) {
		global $wplr;
		$wp_id = property_exists( $args, 'wp_id' ) ? (int) $args->wp_id : 0;
		$lr_id = property_exists( $args, 'lr_id' ) ? (int) $args->lr_id : 0;
		if ( $wp_id ? !$this->can_on_wp_id( $wp_id, 'edit_post' ) : !$this->can_on_lr_id( $lr_id, 'edit_post' ) ) {
			return $this->response( null, false, 'You are not allowed to edit this media.' );
		}
		$res = $wplr->unlink_media( $lr_id, $wp_id );
		return $this->response( $res );
	}

	// Get LinkInfo for the Media ID
	function link( $args ) {
		global $wplr;
		// Linking decides which attachment a later sync or delete will touch.
		$wp_id = property_exists( $args, 'wp_id' ) ? (int) $args->wp_id : 0;
		if ( !$this->can_on_wp_id( $wp_id, 'edit_post' ) ) {
			return $this->response( null, false, 'You are not allowed to link this media.' );
		}
		$res = $wplr->link_media( (int) $args->lr_id, $wp_id );
		return $this->response( $res );
	}

	// Get LinkInfo for the upload
	function linkinfo_upload( $args ) {
		global $wplr;
		$file = $wplr->b64_to_file( $args->file );
		$linkinfo = $wplr->linkinfo_upload( $file, null );
		return $this->response( $linkinfo );
	}

	// Get LinkInfo for the Media ID
	function linkinfo( $args ) {
		global $wplr;
		if ( !$this->can_on_wp_id( property_exists( $args, 'wp_id' ) ? $args->wp_id : 0, 'edit_post' ) ) {
			return $this->response( null, false, 'You are not allowed to access this media.' );
		}
		$linkinfo = $wplr->linkinfo_media( (int) $args->wp_id );
		return $this->response( $linkinfo );
	}

	// Get LinkInfo (without the hash) for many Media IDs at once
	function linkinfo_bulk( $args ) {
		global $wplr;
		$wp_ids = isset( $args->wp_ids ) ? (array)$args->wp_ids : array();
		$wp_ids = array_values( array_filter( array_map( 'intval', $wp_ids ), function ( $id ) {
			return $this->can_on_wp_id( $id, 'edit_post' );
		} ) );
		$list = $wplr->linkinfo_bulk( $wp_ids );
		return $this->response( $list );
	}

	// List files (the Media IDs) that are not linked
	function list_unlinks( $args ) {
		global $wplr;
		$list = $wplr->list_unlinks();
		return $this->response( $list );
	}

	// List synced files
	function list_sync_media( $args ) {
		global $wplr;
		$list = $wplr->list_sync_media();
		return $this->response( $list );
	}

}

?>
