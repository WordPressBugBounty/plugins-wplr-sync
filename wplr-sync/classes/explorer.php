<?php

/**
 * The folders and collections in the Media Library of WordPress, and in the windows which open to choose photos.
 *
 * WordPress asks for its media with "col_id": the ID of a collection or a folder, or one of the places below.
 */
class Meow_WPLR_Sync_Explorer {

	const LATEST = 'lightroom';
	const LOOSE = 'loose';

	private $core = null;

	public function __construct( $core ) {
		$this->core = $core;
		add_filter( 'ajax_query_attachments_args', array( $this, 'ajax_query_attachments_args' ) );
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ) );
		add_filter( 'posts_clauses', array( $this, 'posts_clauses' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'restrict_manage_posts' ) );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		add_filter( 'manage_media_columns', array( $this, 'manage_media_columns' ) );
		add_action( 'manage_media_custom_column', array( $this, 'manage_media_custom_column' ), 10, 2 );
		add_filter( 'media_row_actions', array( $this, 'media_row_actions' ), 10, 2 );

		add_action( 'wp_enqueue_media', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
	}

	/*****************************************************************************
		SCRIPTS
	*****************************************************************************/

	// The list of the Media Library doesn't use the media scripts of WordPress, so wp_enqueue_media isn't called there.
	public function admin_enqueue_scripts( $page ) {
		if ( $page === 'upload.php' ) {
			$this->enqueue_scripts();
		}
	}

	public function enqueue_scripts() {
		$is_list = $this->is_list();
		if ( !$this->core->can_access_features() || wp_script_is( 'wplr-media' ) || ( !$is_list && !$this->has_collections() ) ) {
			return;
		}
		wp_enqueue_style( 'wplr-media', WPLR_SYNC_URL . 'app/media.css', array(), filemtime( WPLR_SYNC_PATH . '/app/media.css' ) );
		wp_enqueue_script( 'wplr-media', WPLR_SYNC_URL . 'app/media.js',
			array_merge( array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ), did_action( 'wp_enqueue_media' ) ? array( 'media-views' ) : array() ),
			filemtime( WPLR_SYNC_PATH . '/app/media.js' ), true );
		wp_set_script_translations( 'wplr-media', 'wplr-sync' );
		wp_localize_script( 'wplr-media', 'wplrMedia', array(
			'place' => $is_list ? ( $this->get_requested_place() ?: '' ) : '',
			'hasCollections' => $this->has_collections(),
			'inWindows' => (bool)get_option( 'wplr_media_modals' ),
			'inLibrary' => (bool)get_option( 'wplr_media_library' ),
			'organizer' => get_option( 'wplr_media_organizer' ) ? admin_url( 'upload.php?page=wplr_sync_dashboard' ) : ''
		) );
	}

	// The place of the tree is there from the start: the list doesn't move when it arrives.
	public function admin_body_class( $classes ) {
		$has_tree = $this->is_list() && $this->core->can_access_features() && get_option( 'wplr_media_library' ) && $this->has_collections();
		return $has_tree ? "$classes wplr-has-tree" : $classes;
	}

	// The Media Library, when it's not displayed as a grid. WordPress sets its mode at the beginning of this page only.
	private function is_list() {
		global $pagenow, $mode;
		return $pagenow === 'upload.php' && $mode === 'list';
	}

	private function has_collections() {
		global $wpdb;
		static $has_collections = null;
		$has_collections ??= (bool)$wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}lrsync_collections LIMIT 1" );
		return $has_collections;
	}

	/*****************************************************************************
		QUERIES
	*****************************************************************************/

	private function get_place( $place ) {
		return in_array( $place, array( self::LATEST, self::LOOSE ), true ) ? $place : max( 0, (int)$place );
	}

	private function get_requested_place() {
		return isset( $_GET['col_id'] ) && is_string( $_GET['col_id'] ) ? $this->get_place( $_GET['col_id'] ) : 0;
	}

	// The windows, and the grid of the Media Library. WordPress only keeps the arguments it knows.
	public function ajax_query_attachments_args( $args ) {
		$place = $_REQUEST['query']['col_id'] ?? 0;
		$place = is_string( $place ) ? $this->get_place( $place ) : 0;
		if ( !$place ) {
			return $args;
		}
		$args['wplr_place'] = $place;
		// Media Library Assistant does its own query in the windows, and it only keeps the arguments it knows too.
		add_filter( 'mla_media_modal_query_final_terms', function( $args ) use ( $place ) {
			$args['wplr_place'] = $place;
			return $args;
		} );
		// The scripts of WordPress sort the photos by date when they receive them: they need to know their position.
		$position = ( max( 1, (int)( $args['paged'] ?? 1 ) ) - 1 ) * (int)( $args['posts_per_page'] ?? 0 );
		add_filter( 'wp_prepare_attachment_for_js', function( $photo ) use ( &$position ) {
			$photo['wplrPosition'] = $position++;
			return $photo;
		} );
		return $args;
	}

	// The list of the Media Library.
	public function pre_get_posts( $query ) {
		if ( $query->is_main_query() && $this->is_list() && $this->get_requested_place() ) {
			$query->set( 'wplr_place', $this->get_requested_place() );
			$query->set( 'wplr_sorted_by_user', !empty( $_GET['orderby'] ) );
		}
	}

	/**
	 * Keeps the photos of the place, in its order. The tables are joined, rather than giving the IDs of the photos to
	 * WordPress: a folder can contain tens of thousands of them.
	 */
	public function posts_clauses( $clauses, $query ) {
		$place = $query->get( 'wplr_place' );
		if ( !$place ) {
			return $clauses;
		}
		global $wpdb;
		$relations = $wpdb->prefix . 'lrsync_relations';
		$order = null;
		if ( $place === self::LOOSE ) {
			$clauses['where'] .= " AND $wpdb->posts.ID NOT IN ( SELECT wp_id FROM $relations WHERE wp_col_id > 0 AND wp_id IS NOT NULL )";
			return $clauses;
		}
		if ( $place === self::LATEST ) {
			$photos = "SELECT wp_id, MAX( lastsync ) place FROM {$wpdb->prefix}lrsync WHERE lr_id > 0 GROUP BY wp_id";
			$order = "wplr.place DESC, $wpdb->posts.ID DESC";
		}
		else {
			$node = $this->core->get_collection( $place );
			$is_folder = $node && $node->is_folder;
			$collections = $is_folder ? $this->core->get_collections_from_folder_recursively( $place ) : array( $place );
			$in = implode( ',', array_map( 'intval', $collections ) ) ?: '0';
			$photos = "SELECT wp_id, MIN( sort ) place FROM $relations WHERE wp_col_id IN ( $in ) GROUP BY wp_id";
			$order = $is_folder ? null : "wplr.place ASC, $wpdb->posts.post_date ASC, $wpdb->posts.ID ASC";
		}
		$clauses['join'] .= " INNER JOIN ( $photos ) wplr ON wplr.wp_id = $wpdb->posts.ID";
		if ( $order && !$query->get( 'wplr_sorted_by_user' ) ) {
			$clauses['orderby'] = $order;
		}
		return $clauses;
	}

	/*****************************************************************************
		FILTER OF THE LIST
	*****************************************************************************/

	public function restrict_manage_posts( $post_type ) {
		if ( $post_type !== 'attachment' || !$this->is_list() || !$this->core->can_access_features() || !$this->has_collections() ) {
			return;
		}
		$current = $this->get_requested_place();
		$option = function( $value, $name, $level = 0 ) use ( $current ) {
			// The names are stored encoded, see create_collection() in core.php.
			printf( '<option value="%s"%s>%s%s</option>', esc_attr( $value ), selected( $value, $current, false ),
				str_repeat( '&nbsp;', $level * 3 ), esc_html( html_entity_decode( (string)$name, ENT_QUOTES, 'UTF-8' ) ) );
		};
		$groups = array( 'lr' => __( 'From Lightroom', 'wplr-sync' ), 'wp' => __( 'On this site', 'wplr-sync' ) );
		$nodes = $this->core->read_collections_recursively();

		echo '<label for="wplr-collections" class="screen-reader-text">' . esc_html__( 'Filter by collection', 'wplr-sync' ) . '</label>';
		echo '<select name="col_id" id="wplr-collections" class="wplr-collections">';
		$option( 0, __( 'All collections', 'wplr-sync' ) );
		$option( self::LATEST, __( 'Latest from Lightroom', 'wplr-sync' ) );
		$option( self::LOOSE, __( 'Not in a collection', 'wplr-sync' ) );
		foreach ( $groups as $source => $label ) {
			$group = array_filter( $nodes, function( $node ) use ( $source ) {
				return ( $node['source'] === 'wp' ? 'wp' : 'lr' ) === $source;
			} );
			if ( empty( $group ) ) {
				continue;
			}
			echo '<optgroup label="' . esc_attr( $label ) . '">';
			foreach ( $group as $node ) {
				$option( (int)$node['wp_col_id'], $node['name'], (int)$node['level'] );
			}
			echo '</optgroup>';
		}
		echo '</select>';
	}

	/*****************************************************************************
		COLUMN OF THE LIST
	*****************************************************************************/

	public function manage_media_columns( $columns ) {
		if ( $this->core->can_access_features() ) {
			$columns['WPLRSync'] = __( 'Lightroom', 'wplr-sync' );
		}
		return $columns;
	}

	// Whether the photo is linked to one of Lightroom. The script displays it, with what can be done about it.
	public function manage_media_custom_column( $column, $id ) {
		if ( $column !== 'WPLRSync' || !wp_attachment_is_image( $id ) ) {
			return;
		}
		$link = $this->core->get_sync_info( $id );
		printf( '<div class="wplr-link" data-id="%d" data-lr="%s" data-synced="%s" data-can-edit="%s"></div>', $id,
			$link ? (int)$link->lr_id : '', $link ? $this->core->to_timestamp( $link->lastsync ) : '', current_user_can( 'edit_post', $id ) ? 1 : '' );
	}

	// With the trash of the media enabled, a photo linked to Lightroom only leaves from there.
	public function media_row_actions( $actions, $post ) {
		$link = isset( $actions['trash'] ) ? $this->core->get_sync_info( $post->ID ) : null;
		if ( $link && $link->lr_id > 0 ) {
			$actions['trash'] = sprintf( '<span title="%s">%s</span>',
				esc_attr__( 'This photo is linked to Lightroom: delete it there, or unlink it first.', 'wplr-sync' ), esc_html__( 'Trash', 'wplr-sync' ) );
		}
		return $actions;
	}
}
