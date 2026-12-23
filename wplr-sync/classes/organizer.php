<?php

/**
 * The Organizer: its folders and collections (the nodes), the photos of a place, and the changes made by hand.
 *
 * What comes from Lightroom is read-only here, as the next publication would overwrite it. Every change made to
 * the photos answers with what the collections contained before, so the Organizer can undo it.
 */
class Meow_WPLR_Sync_Organizer {

	const PAGE_SIZE = 60;
	const MAX_DETAILS = 100;
	// Many servers stop the requests which take too long. After this, a change answers with the number of photos
	// which are "left", and the Organizer sends the same request again to continue.
	const MAX_SECONDS = 10;

	private $core = null;
	private $started_at = 0;
	private $namespace = null;
	private $tbl_c = null;
	private $tbl_r = null;
	private $tbl_m = null;
	private $tbl_lr = null;

	public function __construct( $core, $namespace ) {
		global $wpdb;
		$this->core = $core;
		$this->namespace = $namespace;
		$this->tbl_c = $wpdb->prefix . 'lrsync_collections';
		$this->tbl_r = $wpdb->prefix . 'lrsync_relations';
		$this->tbl_m = $wpdb->prefix . 'lrsync_meta';
		$this->tbl_lr = $wpdb->prefix . 'lrsync';
	}

	public function register_routes() {
		$this->route( 'tree', 'GET', 'get_tree' );
		$this->route( 'latest', 'GET', 'get_latest' );
		$this->route( 'photos', 'GET', 'get_photos' );
		$this->route( 'photos', 'POST', 'change_photos' );
		$this->route( 'nodes', 'POST', 'create_node' );
		$this->route( 'nodes/(?P<id>\d+)', 'POST', 'update_node' );
		$this->route( 'nodes/(?P<id>\d+)/delete', 'GET', 'preview_delete' );
		$this->route( 'nodes/(?P<id>\d+)/delete', 'POST', 'delete_node', 'can_delete_collections' );
	}

	private function route( $path, $method, $callback, $permission = 'can_access_features' ) {
		register_rest_route( $this->namespace, "/organizer/$path", array(
			'methods' => $method,
			'permission_callback' => array( $this->core, $permission ),
			'callback' => function( $request ) use ( $callback ) {
				$this->started_at = microtime( true );
				try {
					return new WP_REST_Response( array( 'success' => true, 'data' => $this->$callback( $request ) ), 200 );
				}
				catch ( Exception $e ) {
					return new WP_REST_Response( array( 'success' => false, 'message' => $e->getMessage() ), 400 );
				}
			}
		) );
	}

	private function is_late() {
		return microtime( true ) - $this->started_at > self::MAX_SECONDS;
	}

	/*****************************************************************************
		FOLDERS AND COLLECTIONS
	*****************************************************************************/

	private function get_tree() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT * FROM $this->tbl_c" );
		$counts = $this->count_by_node( $rows );
		$covers = $this->get_covers( $rows );
		$posts = $this->get_linked_posts();

		$nodes = array();
		foreach ( $rows as $row ) {
			$id = (int)$row->wp_col_id;
			$nodes[] = array(
				'id' => $id,
				'parent' => (int)$row->wp_folder_id ?: null,
				'source' => $row->source === 'wp' ? 'wp' : 'lr',
				'isFolder' => (bool)$row->is_folder,
				// Names are stored encoded, see create_collection() in core.php.
				'name' => html_entity_decode( (string)$row->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => (string)$row->slug,
				'count' => $counts[$id] ?? 0,
				'cover' => $covers[$id] ?? null,
				'updated' => $this->core->to_timestamp( $row->lastsync ),
				'posts' => $posts[$id] ?? array()
			);
		}

		return array(
			'nodes' => $nodes,
			'all' => $this->count_photos( 'all' ),
			'loose' => $this->count_photos( 'loose' ),
			'lightroom' => $this->get_lightroom(),
			'canDelete' => $this->core->can_delete_collections()
		);
	}

	/**
	 * How many photos there are in the collections, and in the folders with everything inside them. There, a photo
	 * counts once even if it's in several collections.
	 */
	private function count_by_node( $rows ) {
		global $wpdb;
		$parents = array_map( 'intval', wp_list_pluck( $rows, 'wp_folder_id', 'wp_col_id' ) );
		$folders = array();
		foreach ( array_keys( $parents ) as $id ) {
			$folders[$id] = array();
			for ( $up = $parents[$id]; $up && !in_array( $up, $folders[$id], true ); $up = $parents[$up] ?? 0 ) {
				$folders[$id][] = $up;
			}
		}

		$from = "FROM $this->tbl_r r INNER JOIN $wpdb->posts p ON p.ID = r.wp_id WHERE r.wp_col_id > 0";
		$counts = array();
		foreach ( $wpdb->get_results( "SELECT r.wp_col_id id, COUNT(*) photos $from GROUP BY r.wp_col_id" ) as $row ) {
			foreach ( array_merge( array( (int)$row->id ), $folders[$row->id] ?? array() ) as $id ) {
				$counts[$id] = ( $counts[$id] ?? 0 ) + (int)$row->photos;
			}
		}
		$shared = $wpdb->get_results( "SELECT ids, COUNT(*) photos FROM (
			SELECT GROUP_CONCAT( r.wp_col_id ORDER BY r.wp_col_id ) ids $from GROUP BY r.wp_id HAVING COUNT(*) > 1 ) shared GROUP BY ids" );
		foreach ( $shared as $row ) {
			$above = array_merge( ...array_map( function( $id ) use ( $folders ) { return $folders[$id] ?? array(); }, explode( ',', $row->ids ) ) );
			foreach ( array_count_values( $above ) as $id => $times ) {
				$counts[$id] -= ( $times - 1 ) * (int)$row->photos;
			}
		}
		return $counts;
	}

	private function get_lightroom() {
		global $wpdb;
		// Up to 6.6.4, the updates of a photo were dated by the database, sometimes hours ahead of the site.
		$lightroom = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT l.wp_id) photos, MAX(CASE WHEN l.lastsync <= %s THEN l.lastsync END) lastsync
			FROM $this->tbl_lr l INNER JOIN $wpdb->posts p ON p.ID = l.wp_id WHERE l.lr_id > 0", current_time( 'mysql' ) ) );
		return array( 'photos' => (int)$lightroom->photos, 'updated' => $this->core->to_timestamp( $lightroom->lastsync ) );
	}

	// The last photos sent by Lightroom, for the settings.
	private function get_latest() {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT l.wp_id FROM $this->tbl_lr l
			INNER JOIN $wpdb->posts p ON p.ID = l.wp_id AND p.post_mime_type LIKE 'image/%'
			WHERE l.lr_id > 0 GROUP BY l.wp_id ORDER BY MAX(l.lastsync) DESC, l.wp_id DESC LIMIT 8" );
		return $this->get_lightroom() + array(
			'collections' => (int)$wpdb->get_var( "SELECT COUNT(*) FROM $this->tbl_c WHERE source <> 'wp' AND is_folder = 0" ),
			'latest' => $this->get_details( array_map( 'intval', $ids ) )
		);
	}

	// The cover which was chosen, or the first photo when it was deleted since, or never set.
	private function get_covers( $rows ) {
		_prime_post_caches( array_filter( array_map( 'intval', wp_list_pluck( $rows, 'featured_id' ) ) ), false, true );
		$covers = array();
		foreach ( $rows as $row ) {
			$cover = (int)$row->featured_id;
			if ( !$cover || get_post_type( $cover ) !== 'attachment' ) {
				$cover = $row->is_folder ? 0 : (int)current( $this->core->get_media_from_collection( $row->wp_col_id, 1 ) );
			}
			if ( $cover && wp_attachment_is_image( $cover ) ) {
				$covers[(int)$row->wp_col_id] = array( 'id' => $cover ) + $this->get_sizes( $cover );
			}
		}
		return $covers;
	}

	// The posts and pages made from the collections and folders by Mappings.
	private function get_linked_posts() {
		global $wpdb;
		$links = $wpdb->get_results( "SELECT id node, value post FROM $this->tbl_m WHERE name LIKE 'wplr\_pt\_posttype%'" );
		_prime_post_caches( array_map( 'intval', wp_list_pluck( $links, 'post' ) ), false, false );
		$posts = array();
		foreach ( $links as $link ) {
			$post = get_post( (int)$link->post );
			if ( !$post || $post->post_status === 'trash' ) {
				continue;
			}
			$is_public = $post->post_status === 'publish';
			if ( !$is_public && !current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$type = get_post_type_object( $post->post_type );
			$posts[(int)$link->node][] = array(
				'id' => $post->ID,
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'type' => $type ? $type->labels->singular_name : $post->post_type,
				'isPublic' => $is_public,
				'url' => $is_public ? get_permalink( $post ) : get_preview_post_link( $post )
			);
		}
		return $posts;
	}

	private function get_node( $id ) {
		$node = $id ? $this->core->get_collection( $id ) : null;
		if ( !$node ) {
			throw new Exception( __( 'This collection does not exist anymore.', 'wplr-sync' ) );
		}
		return $node;
	}

	private function get_editable_node( $id ) {
		$node = $this->get_node( $id );
		if ( $node->source !== 'wp' ) {
			throw new Exception( __( 'This collection comes from Lightroom, it can only be changed there.', 'wplr-sync' ) );
		}
		return $node;
	}

	private function get_editable_collection( $id ) {
		$node = $this->get_editable_node( $id );
		if ( $node->is_folder ) {
			throw new Exception( __( 'Photos go in collections, not directly in folders.', 'wplr-sync' ) );
		}
		return $node;
	}

	// Null for the top level.
	private function get_parent( $id, $node_id = null ) {
		if ( empty( $id ) ) {
			return null;
		}
		$parent = $this->get_editable_node( (int)$id );
		if ( !$parent->is_folder ) {
			throw new Exception( __( 'Only folders can contain other folders and collections.', 'wplr-sync' ) );
		}
		// A folder moved inside itself would disappear, with everything in it.
		$seen = array();
		for ( $up = $parent; $up && $node_id && !in_array( $up->wp_col_id, $seen ); $up = $up->wp_folder_id ? $this->core->get_collection( $up->wp_folder_id ) : null ) {
			if ( (int)$up->wp_col_id === $node_id ) {
				throw new Exception( __( 'A folder cannot go inside itself.', 'wplr-sync' ) );
			}
			$seen[] = $up->wp_col_id;
		}
		return (int)$parent->wp_col_id;
	}

	private function get_name( $request ) {
		$name = trim( sanitize_text_field( (string)$request['name'] ) );
		if ( $name === '' ) {
			throw new Exception( __( 'A name is needed.', 'wplr-sync' ) );
		}
		return $name;
	}

	// With "ids", the new collection starts with those photos ("from" is where they leave, if they move).
	private function create_node( $request ) {
		$type = $request['type'] === 'folder' ? 'folder' : 'collection';
		$node = $this->core->create_collection( $type, $this->get_name( $request ), $this->get_parent( $request['parent'] ), 'wp' );
		if ( !$node ) {
			throw new Exception( $this->core->get_error() );
		}
		$id = (int)$node->wp_col_id;
		$ids = wp_parse_id_list( $request['ids'] ?? array() );
		$left = 0;
		if ( $type === 'collection' && !empty( $ids ) ) {
			$left = $this->apply( $this->plan( empty( $request['from'] ) ? 'add' : 'move', $ids, $id, (int)$request['from'] ) )['left'];
		}
		return array( 'id' => $id, 'left' => $left );
	}

	private function update_node( $request ) {
		$id = (int)$request['id'];
		if ( isset( $request['cover'] ) ) {
			$this->get_node( $id );
			if ( !$this->core->collection_contains( $id, (int)$request['cover'] ) ) {
				throw new Exception( __( 'The cover has to be a photo of the collection.', 'wplr-sync' ) );
			}
			$this->core->set_featured_image( $id, (int)$request['cover'] );
		}
		if ( isset( $request['name'] ) ) {
			$this->get_editable_node( $id );
			$this->core->update_collection( $id, $this->get_name( $request ) );
		}
		if ( $request->has_param( 'parent' ) ) {
			$this->get_editable_node( $id );
			$this->core->move_collection( $id, $this->get_parent( $request['parent'], $id ) );
		}
		return array( 'id' => $id );
	}

	private function get_collections_in( $node ) {
		return array_map( 'intval', $node->is_folder ?
			$this->core->get_collections_from_folder_recursively( $node->wp_col_id ) : array( $node->wp_col_id ) );
	}

	// The photos from Lightroom which are in no other collection: they can be deleted with it.
	private function preview_delete( $request ) {
		global $wpdb;
		$collections = $this->get_collections_in( $this->get_node( (int)$request['id'] ) );
		if ( empty( $collections ) ) {
			return array( 'collections' => 0, 'photos' => 0, 'alone' => 0 );
		}
		$in = implode( ',', $collections );
		return array(
			'collections' => count( $collections ),
			'photos' => (int)$wpdb->get_var( "SELECT COUNT(DISTINCT r.wp_id) FROM $this->tbl_r r
				INNER JOIN $wpdb->posts p ON p.ID = r.wp_id WHERE r.wp_col_id IN ($in)" ),
			'alone' => (int)$wpdb->get_var( "SELECT COUNT(DISTINCT r.wp_id) FROM $this->tbl_r r
				INNER JOIN $wpdb->posts p ON p.ID = r.wp_id
				INNER JOIN $this->tbl_lr l ON l.wp_id = r.wp_id AND l.lr_id > 0
				WHERE r.wp_col_id IN ($in) AND r.wp_id NOT IN (
					SELECT wp_id FROM $this->tbl_r WHERE wp_col_id NOT IN ($in) AND wp_id IS NOT NULL )" )
		);
	}

	private function delete_node( $request ) {
		$node = $this->get_node( (int)$request['id'] );
		$left = 0;
		foreach ( $this->get_collections_in( $node ) as $id ) {
			$left += $this->empty_collection( $id, !empty( $request['photos'] ) );
		}
		if ( !$left && !$this->core->delete_collection( $node->wp_col_id ) ) {
			throw new Exception( $this->core->get_error() ?: __( 'It could not be deleted.', 'wplr-sync' ) );
		}
		return array( 'id' => (int)$node->wp_col_id, 'left' => $left );
	}

	// The photos stay on the site. With $is_deleting, the ones from Lightroom which are in no other collection don't.
	private function empty_collection( $id, $is_deleting ) {
		$photos = $this->get_content( $id );
		add_filter( 'wp_save_post_revision_post_has_changed', '__return_false', 100 );
		while ( !empty( $photos ) && !$this->is_late() ) {
			$photo = array_shift( $photos );
			$link = $is_deleting ? $this->core->get_sync_info( $photo ) : null;
			if ( $link && $link->lr_id > 0 && !$this->core->delete_media( $link->lr_id, $id ) ) {
				throw new Exception( $this->core->get_error() );
			}
			if ( $this->core->collection_contains( $id, $photo ) ) {
				$this->core->remove_media_from_collection( $photo, $id );
			}
		}
		remove_filter( 'wp_save_post_revision_post_has_changed', '__return_false', 100 );
		return count( $photos );
	}

	/*****************************************************************************
		PHOTOS
	*****************************************************************************/

	/**
	 * All the photos of a place, in order: their IDs, their proportions (the Organizer lays everything out at once,
	 * so nothing moves while scrolling) and how many there are by month. The details come with the first ones only.
	 * The others are asked by "ids" when they are about to be displayed: 5,000 photos open as fast as 50.
	 */
	private function get_photos( $request ) {
		if ( $request['ids'] ) {
			return array( 'photos' => $this->get_details( array_slice( wp_parse_id_list( $request['ids'] ), 0, self::MAX_DETAILS ) ) );
		}
		$place = (string)$request['place'];
		$rows = $this->list_photos( $place, (int)$request['id'], (string)$request['order'], trim( (string)$request['search'] ) );
		$ids = array_keys( $rows );
		$limit = min( (int)$request['limit'] ?: self::PAGE_SIZE, self::MAX_DETAILS );
		$by_month = in_array( $place, array( 'all', 'loose' ), true ) && $request['order'] !== 'name';
		return array(
			'name' => $place === 'keyword' ? (string)$this->core->get_meta( 'tag_name', (int)$request['id'] ) : null,
			'ids' => $ids,
			'ratios' => array_map( array( $this, 'get_ratio' ), array_values( wp_list_pluck( $rows, 'meta' ) ) ),
			'months' => $by_month ? (object)array_count_values( wp_list_pluck( $rows, 'month' ) ) : null,
			'photos' => $this->get_details( array_slice( $ids, 0, $limit ) )
		);
	}

	// Only the beginning of the metadata was read, as unserializing thousands of them would be slow.
	private function get_ratio( $meta ) {
		$found = preg_match( '/"width";i:(\d+);s:6:"height";i:(\d+);/', (string)$meta, $size );
		return $found && (int)$size[2] ? round( $size[1] / $size[2], 3 ) : null;
	}

	// The photos of the site: images and videos, once each if WPML has a copy of them by language.
	private function get_library_conditions( $place ) {
		global $wpdb;
		$where = array( "p.post_type = 'attachment'", "p.post_status = 'inherit'" );
		$where[] = $wpdb->prepare( '( p.post_mime_type LIKE %s OR p.post_mime_type LIKE %s )', 'image/%', 'video/%' );
		if ( $this->core->wpml_media_is_installed() ) {
			global $sitepress;
			$where[] = $wpdb->prepare( "p.ID IN ( SELECT element_id FROM {$wpdb->prefix}icl_translations
				WHERE element_type = 'post_attachment' AND language_code = %s )", $sitepress->get_default_language() );
		}
		if ( $place === 'loose' ) {
			// -1 is the default collection of Lightroom, which is not displayed anywhere.
			$where[] = "p.ID NOT IN ( SELECT wp_id FROM $this->tbl_r WHERE wp_col_id > 0 AND wp_id IS NOT NULL )";
		}
		return $where;
	}

	private function count_photos( $place ) {
		global $wpdb;
		return (int)$wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts p WHERE " . implode( ' AND ', $this->get_library_conditions( $place ) ) );
	}

	private function list_photos( $place, $id, $order, $search ) {
		global $wpdb;
		$join = '';
		$where = array( "p.post_type = 'attachment'" );
		$orders = array(
			'newest' => 'p.post_date DESC, p.ID DESC',
			'oldest' => 'p.post_date ASC, p.ID ASC',
			'name' => 'p.post_title ASC, p.ID ASC'
		);
		$default = $orders['newest'];
		if ( $place === 'collection' ) {
			$join = $wpdb->prepare( "INNER JOIN $this->tbl_r r ON r.wp_id = p.ID AND r.wp_col_id = %d", $id );
			$default = 'r.sort ASC, p.post_date ASC, p.ID ASC';
		}
		elseif ( $place === 'keyword' ) {
			$family = implode( ',', $this->get_keyword_family( $id ) );
			$where[] = "p.ID IN ( SELECT id FROM $this->tbl_m WHERE name = 'media_tag' AND value IN ($family) )";
		}
		elseif ( $place === 'lightroom' ) {
			$join = "INNER JOIN $this->tbl_lr l ON l.wp_id = p.ID AND l.lr_id > 0";
			$default = 'l.lastsync DESC, p.ID DESC';
		}
		else {
			$where = $this->get_library_conditions( $place );
		}
		if ( $search !== '' ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( "( p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s OR p.ID IN (
				SELECT post_id FROM $wpdb->postmeta WHERE meta_key IN ( '_wp_attached_file', '_wp_attachment_image_alt' )
				AND meta_value LIKE %s ) )", $like, $like, $like, $like );
		}
		$rows = $wpdb->get_results( "SELECT p.ID, LEFT( p.post_date, 7 ) month, LEFT( d.meta_value, 80 ) meta FROM $wpdb->posts p $join
			LEFT JOIN $wpdb->postmeta d ON d.post_id = p.ID AND d.meta_key = '_wp_attachment_metadata'
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY ' . ( $orders[$order] ?? $default ) );
		// By ID: a photo is only listed once, even if it's linked to Lightroom twice.
		$photos = array();
		foreach ( $rows as $row ) {
			$photos[(int)$row->ID] = $row;
		}
		return $photos;
	}

	// A keyword and the ones inside it: "Japan" is also what has only "Tokyo".
	private function get_keyword_family( $id ) {
		global $wpdb;
		$children = array();
		foreach ( $wpdb->get_results( "SELECT id, value parent FROM $this->tbl_m WHERE name = 'tag_parent'" ) as $keyword ) {
			$children[(int)$keyword->parent][] = (int)$keyword->id;
		}
		$family = array( $id );
		for ( $i = 0; $i < count( $family ); $i++ ) {
			$family = array_merge( $family, array_diff( $children[$family[$i]] ?? array(), $family ) );
		}
		return $family;
	}

	private function get_details( $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}
		global $wpdb;
		_prime_post_caches( $ids, false, true );
		$in = implode( ',', $ids );
		$links = $wpdb->get_results( "SELECT wp_id, lastsync FROM $this->tbl_lr WHERE lr_id > 0 AND wp_id IN ($in)", OBJECT_K );
		$collections = array();
		foreach ( $wpdb->get_results( "SELECT wp_id, wp_col_id FROM $this->tbl_r WHERE wp_col_id > 0 AND wp_id IN ($in)" ) as $row ) {
			$collections[(int)$row->wp_id][] = (int)$row->wp_col_id;
		}
		$keywords = array();
		foreach ( $wpdb->get_results( "SELECT m.id photo, t.id, t.value name FROM $this->tbl_m m
			INNER JOIN $this->tbl_m t ON t.name = 'tag_name' AND t.id = m.value
			WHERE m.name = 'media_tag' AND m.id IN ($in) ORDER BY t.value" ) as $row ) {
			$keywords[(int)$row->photo][] = array( 'id' => (int)$row->id, 'name' => $row->name );
		}

		$photos = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( !$post || $post->post_type !== 'attachment' ) {
				continue;
			}
			// WordPress stores HTML: "A &amp; B" is read as "A & B" on the site, and has to be here too.
			$photos[] = array(
				'id' => $id,
				'title' => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
				'caption' => str_replace( '&amp;', '&', $post->post_excerpt ),
				'description' => str_replace( '&amp;', '&', $post->post_content ),
				'alt' => (string)get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'file' => wp_basename( (string)get_post_meta( $id, '_wp_attached_file', true ) ),
				'type' => strtok( $post->post_mime_type, '/' ),
				'date' => $this->core->to_timestamp( $post->post_date ),
				'full' => $this->add_version( wp_get_attachment_url( $id ), $id ),
				'exif' => $this->get_exif( $id ),
				'collections' => $collections[$id] ?? array(),
				'keywords' => $keywords[$id] ?? array(),
				'synced' => isset( $links[$id] ) ? ( $this->core->to_timestamp( $links[$id]->lastsync ) ?: true ) : false,
				'canEdit' => current_user_can( 'edit_post', $id ),
			) + $this->get_sizes( $id );
		}
		return $photos;
	}

	// The browser picks the best file for the size of the photo on the screen, thanks to the srcset.
	private function get_sizes( $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$image = wp_get_attachment_image_src( $id, 'medium_large' );
		$thumbnail = wp_get_attachment_image_src( $id, 'thumbnail' );
		return array(
			'src' => $image ? $this->add_version( $image[0], $id ) : null,
			'srcset' => preg_replace_callback( '/\S+(?= \d+w)/', function( $url ) use ( $id ) { return $this->add_version( $url[0], $id ); },
				(string)wp_get_attachment_image_srcset( $id, 'medium_large' ) ) ?: null,
			'thumbnail' => $thumbnail ? $this->add_version( $thumbnail[0], $id ) : null,
			'width' => (int)( $meta['width'] ?? $image[1] ?? 0 ),
			'height' => (int)( $meta['height'] ?? $image[2] ?? 0 )
		);
	}

	// A photo sent again by Lightroom keeps its address: the browser would display the old one, from its cache.
	private function add_version( $url, $id ) {
		$version = (int)get_post_meta( $id, '_media_version', true );
		// An address with parameters is left alone, as it might be signed (private files on S3, for example).
		return $version && $url && strpos( $url, '?' ) === false ? "$url?v=$version" : $url;
	}

	private function get_exif( $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$exif = $meta['image_meta'] ?? array();
		$shutter = (float)( $exif['shutter_speed'] ?? 0 );
		return array_filter( array(
			'camera' => (string)( $exif['camera'] ?? '' ),
			'focal' => (float)( $exif['focal_length'] ?? 0 ) ? round( (float)$exif['focal_length'] ) . 'mm' : '',
			'aperture' => (float)( $exif['aperture'] ?? 0 ) ? 'f/' . round( (float)$exif['aperture'], 1 ) : '',
			'shutter' => $shutter ? ( $shutter < 0.4 ? '1/' . round( 1 / $shutter ) : round( $shutter, 1 ) ) . 's' : '',
			'iso' => (int)( $exif['iso'] ?? 0 ) ? 'ISO ' . (int)$exif['iso'] : '',
			'taken' => (int)( $exif['created_timestamp'] ?? 0 )
		) );
	}

	/*****************************************************************************
		CHANGES
	*****************************************************************************/

	/**
	 * Adds, moves or removes photos, or gives collections their exact content ("arrange", to reorder or to undo).
	 */
	private function change_photos( $request ) {
		$action = (string)$request['action'];
		if ( $action === 'arrange' ) {
			$after = array();
			foreach ( (array)$request['contents'] as $id => $ids ) {
				$after[(int)$id] = wp_parse_id_list( $ids );
			}
		}
		else {
			$after = $this->plan( $action, wp_parse_id_list( $request['ids'] ), (int)$request['to'], (int)$request['from'] );
		}
		return $this->apply( $after );
	}

	private function get_content( $id ) {
		return array_map( 'intval', $this->core->get_media_from_collection( $id ) );
	}

	// What the collections have to contain, by ID. The photos added go to the end, in the order they were given.
	private function plan( $action, $ids, $to, $from ) {
		$after = array();
		if ( $action === 'add' || $action === 'move' ) {
			$content = $this->get_content( $to );
			$after[$to] = array_merge( $content, array_diff( $ids, $content ) );
		}
		if ( ( $action === 'move' && $from !== $to ) || $action === 'remove' ) {
			$after[$from] = array_diff( $this->get_content( $from ), $ids );
		}
		if ( empty( $after ) || empty( $ids ) ) {
			throw new Exception( __( 'There is nothing to change.', 'wplr-sync' ) );
		}
		return $after;
	}

	// Answers with what was there before, and how many photos are left to add or remove if there was no time for all.
	private function apply( $after ) {
		$before = array();
		foreach ( array_keys( $after ) as $id ) {
			$this->get_editable_collection( $id );
			$before[$id] = $this->get_content( $id );
		}
		// The photos are added before they are removed: they are never without a collection in between.
		uksort( $after, function( $a, $b ) use ( $after, $before ) {
			return count( array_diff( $before[$a], $after[$a] ) ) <=> count( array_diff( $before[$b], $after[$b] ) );
		} );
		$left = 0;
		foreach ( $after as $id => $ids ) {
			$left += $this->set_content( $id, $before[$id], $ids );
		}
		return array( 'before' => (object)$before, 'left' => $left );
	}

	private function set_content( $id, $before, $after ) {
		$content = $before;
		$added = array_diff( $after, $before );
		$removed = array_diff( $before, $after );
		// The extensions update their posts for every photo: only the last update, at the end, deserves a revision.
		add_filter( 'wp_save_post_revision_post_has_changed', '__return_false', 100 );
		while ( !empty( $added ) && !$this->is_late() ) {
			$photo = array_shift( $added );
			if ( get_post_type( $photo ) !== 'attachment' ) {
				continue;
			}
			if ( $this->core->add_media_to_collection( $photo, $id ) === false ) {
				throw new Exception( $this->core->get_error() );
			}
			$content[] = $photo;
		}
		while ( !empty( $removed ) && !$this->is_late() ) {
			$this->core->remove_media_from_collection( array_shift( $removed ), $id );
		}
		remove_filter( 'wp_save_post_revision_post_has_changed', '__return_false', 100 );

		// In the new order, and what is still there at the end.
		$content = array_merge( array_intersect( $after, $content ), $removed );
		if ( $content !== $before ) {
			$this->save_order( $id, $content );
			$cover = (int)$this->core->get_collection( $id )->featured_id;
			if ( !in_array( $cover, $content, true ) ) {
				$this->core->set_featured_image( $id, $content[0] ?? 0 );
			}
			// The posts made by Mappings follow the order too.
			do_action( 'wplr_order_collection', $content, $id );
		}
		return count( $added ) + count( $removed );
	}

	private function save_order( $id, $ids ) {
		global $wpdb;
		foreach ( array_chunk( $ids, 500, true ) as $chunk ) {
			$cases = '';
			foreach ( $chunk as $sort => $photo ) {
				$cases .= sprintf( ' WHEN %d THEN %d', $photo, $sort );
			}
			$in = implode( ',', array_map( 'intval', $chunk ) );
			$wpdb->query( $wpdb->prepare( "UPDATE $this->tbl_r SET sort = CASE wp_id$cases ELSE sort END
				WHERE wp_col_id = %d AND wp_id IN ($in)", $id ) );
		}
	}
}
