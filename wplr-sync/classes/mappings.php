<?php

/**
 * Mappings: creates and maintains posts and terms from the folders, collections and keywords.
 *
 * Formerly the WP/LR Theme Assistant plugin. The name of the links (wplr_pt_*) must not change, since they
 * attach the collections already synchronized to their posts.
 */
class Meow_WPLR_Sync_Mappings {

	const COLUMN = 'wplr_mappings';

	private $core = null;
	private $store = null;

	// The folders and keywords being created on demand, to avoid an endless loop with a circular hierarchy.
	private $pending = array();

	public function __construct( $core ) {
		$this->core = $core;
		$this->store = new Meow_WPLR_Sync_Mappings_Store();

		add_filter( 'wplr_extensions', array( $this, 'extensions' ) );

		// Collections
		add_action( 'wplr_create_collection', array( $this, 'create_collection' ), 10, 3 );
		add_action( 'wplr_update_collection', array( $this, 'update_collection' ), 10, 2 );
		add_action( 'wplr_move_collection', array( $this, 'move_collection' ), 10, 3 );
		add_action( 'wplr_remove_collection', array( $this, 'remove_collection' ) );
		add_action( 'wplr_order_collection', array( $this, 'order_collection' ), 10, 2 );

		// Folders
		add_action( 'wplr_create_folder', array( $this, 'create_folder' ), 10, 3 );
		add_action( 'wplr_update_folder', array( $this, 'update_folder' ), 10, 2 );
		add_action( 'wplr_move_folder', array( $this, 'move_folder' ), 10, 3 );
		add_action( 'wplr_remove_folder', array( $this, 'remove_folder' ) );

		// Media
		add_action( 'wplr_add_media_to_collection', array( $this, 'add_media_to_collection' ), 10, 2 );
		add_action( 'wplr_remove_media_from_collection', array( $this, 'remove_media_from_collection' ), 10, 2 );

		// Keywords
		add_action( 'wplr_add_tag', array( $this, 'add_tag' ), 10, 3 );
		add_action( 'wplr_update_tag', array( $this, 'update_tag' ), 10, 3 );
		add_action( 'wplr_move_tag', array( $this, 'move_tag' ), 10, 2 );
		add_action( 'wplr_remove_tag', array( $this, 'remove_tag' ) );
		add_action( 'wplr_add_media_tag', array( $this, 'add_media_tag' ), 10, 2 );
		add_action( 'wplr_remove_media_tag', array( $this, 'remove_media_tag' ), 10, 2 );

		if ( is_admin() ) {
			add_filter( 'manage_posts_columns', array( $this, 'manage_posts_columns' ), 10, 2 );
			add_filter( 'manage_pages_columns', array( $this, 'manage_pages_columns' ) );
			add_action( 'manage_posts_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );
			add_action( 'manage_pages_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );
		}
	}

	/**
	 * The former plugin does the same work on the same data: both can't run together.
	 */
	public static function is_theme_assistant_active() {
		return class_exists( 'WPLR_Theme_Assistant', false );
	}

	public function extensions( $extensions ) {
		$extensions[] = 'Mappings';
		return $extensions;
	}

	/*****************************************************************************
		LINKS (COLLECTION OR FOLDER -> POST, FOLDER OR KEYWORD -> TERM)
	*****************************************************************************/

	// The first mapping has no suffix, for compatibility with the time there was only one.
	private function key( $name, $map ) {
		return $map->id <= 1 ? $name : ( $name . '_' . $map->id );
	}

	private function post_key( $map ) {
		return $this->key( 'wplr_pt_posttype', $map );
	}

	private function term_key( $map ) {
		return $this->key( 'wplr_pt_term_id', $map );
	}

	// Remembers the posts which existed before us (Reuse), as those are never deleted.
	private function reused_key( $map ) {
		return $this->key( 'wplr_pt_reused', $map );
	}

	private function get_link( $key, $id ) {
		if ( empty( $id ) ) {
			return 0;
		}
		$values = $this->core->get_meta( $key, $id, true );
		return empty( $values ) ? 0 : (int)$values[0];
	}

	// Names come raw from Lightroom, but encoded (Women&#039;s March) from our own tables, during a resync.
	private function get_name( $data ) {
		$name = isset( $data['name'] ) ? wp_strip_all_tags( html_entity_decode( $data['name'], ENT_QUOTES, 'UTF-8' ) ) : '';
		return $name === '' ? '[Unknown]' : $name;
	}

	/*****************************************************************************
		COLLECTIONS
	*****************************************************************************/

	public function create_collection( $collectionId, $folderId, $collection ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( !empty( $map->posttype ) ) {
				$this->create_post( $collectionId, $folderId, $collection, $map );
			}
		}
	}

	private function create_post( $collectionId, $folderId, $collection, $map, $is_folder = false ) {
		$key = $this->post_key( $map );
		$name = $this->get_name( $collection );
		$linked_id = $this->get_link( $key, $collectionId );
		$post = $linked_id ? get_post( $linked_id ) : null;

		// Already there, only its post type might need to follow the mapping.
		if ( $post ) {
			if ( $post->post_type !== $map->posttype ) {
				wp_update_post( array( 'ID' => $post->ID, 'post_type' => $map->posttype ) );
			}
			return;
		}

		if ( $map->posttype_reuse ) {
			$post_id = $this->find_post_by_title( $name, $map->posttype );
			if ( $post_id ) {
				// If we made that post for another collection, it isn't one of the user's own posts.
				$is_ours = false;
				foreach ( $this->core->get_meta_from_value( $key, $post_id, true ) as $otherId ) {
					$is_ours = $is_ours || $this->get_link( $this->reused_key( $map ), $otherId ) !== $post_id;
				}
				$this->core->set_meta( $key, $collectionId, $post_id, true );
				if ( !$is_ours ) {
					$this->core->set_meta( $this->reused_key( $map ), $collectionId, $post_id, true );
				}
				return;
			}
		}

		$parent_post_id = $map->posttype_hierarchical ? $this->get_folder_post( $folderId, $map ) : 0;
		$post_id = wp_insert_post( wp_slash( array(
			'post_title' => $name,
			'post_content' => $is_folder ? '' : $this->get_initial_content( $collectionId, $map ),
			'post_status' => $map->posttype_status,
			'post_type' => $map->posttype,
			'post_parent' => $parent_post_id
		) ) );
		if ( empty( $post_id ) ) {
			error_log( "Photo Engine: Could not create the post for $name ($collectionId)." );
			return;
		}
		$this->core->set_meta( $key, $collectionId, $post_id, true );

		if ( !$map->posttype_hierarchical && !empty( $map->taxonomy ) && !empty( $folderId ) ) {
			$this->add_folder_term( $folderId, $collectionId, $map );
		}
	}

	private function get_initial_content( $collectionId, $map ) {
		if ( $map->posttype_mode === 'gallery' ) {
			return '[gallery link="file" size="large" ids=""]';
		}
		if ( $map->posttype_mode === 'gallery-shortcode-block' ) {
			return "<!-- wp:shortcode -->\n[gallery link=\"file\" size=\"large\" ids=\"\"]\n<!-- /wp:shortcode -->";
		}
		if ( $map->posttype_mode === 'meow-gallery-block' ) {
			// The standard Gallery Block can only be updated by the editor: modified from here, it breaks.
			// The one of Meow Gallery is dynamic, it reads the photos of the collection when it is displayed. The
			// shortcode has to be exactly the one it writes itself, or the editor says that the block is broken.
			return '<!-- wp:meow-gallery/gallery {"wplrCollection":"' . $collectionId . '"} -->' . "\n" .
				'[gallery wplr-collection="' . $collectionId . '"]' . "\n" .
				'<!-- /wp:meow-gallery/gallery -->';
		}
		return '';
	}

	private function find_post_by_title( $title, $post_type ) {
		global $wpdb;
		// Depending on the user who created it, WordPress might have encoded the title (& as &amp;).
		$encoded = wp_unslash( sanitize_post_field( 'post_title', wp_slash( $title ), 0, 'db' ) );
		return (int)$wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts
			WHERE post_type = %s AND post_title IN ( %s, %s, %s )
			AND post_status NOT IN ( 'trash', 'auto-draft' )
			ORDER BY ID LIMIT 1", $post_type, $title, $encoded, esc_html( $title ) ) );
	}

	public function update_collection( $collectionId, $collection ) {
		foreach ( $this->store->get_all() as $map ) {
			$this->rename_post( $collectionId, $collection, $map );
		}
	}

	private function rename_post( $collectionId, $collection, $map ) {
		$post_id = $this->get_link( $this->post_key( $map ), $collectionId );
		if ( $post_id ) {
			wp_update_post( array( 'ID' => $post_id, 'post_title' => wp_slash( $this->get_name( $collection ) ) ) );
		}
	}

	// If $folderId is empty, it is moved to the root.
	public function move_collection( $collectionId, $folderId, $previousFolderId ) {
		foreach ( $this->store->get_all() as $map ) {
			$key = $this->post_key( $map );
			$post_id = $this->get_link( $key, $collectionId );
			if ( !$post_id ) {
				continue;
			}
			if ( $map->posttype_hierarchical ) {
				$this->move_post( $post_id, $folderId, $map );
			}
			else if ( !empty( $map->taxonomy ) ) {
				$this->core->remove_taxonomy_from_posttype( $previousFolderId, $collectionId, $map->taxonomy, $key, $this->term_key( $map ) );
				if ( !empty( $folderId ) ) {
					$this->add_folder_term( $folderId, $collectionId, $map );
				}
			}
		}
	}

	private function move_post( $post_id, $folderId, $map ) {
		wp_update_post( array( 'ID' => $post_id, 'post_parent' => $this->get_folder_post( $folderId, $map ) ) );
	}

	public function remove_collection( $collectionId ) {
		foreach ( $this->store->get_all() as $map ) {
			$this->remove_post( $collectionId, $map );
		}
	}

	private function remove_post( $collectionId, $map ) {
		$key = $this->post_key( $map );
		$post_id = $this->get_link( $key, $collectionId );
		$is_reused = $post_id && $this->get_link( $this->reused_key( $map ), $collectionId ) === $post_id;
		$this->core->delete_meta( $key, $collectionId );
		$this->core->delete_meta( $this->reused_key( $map ), $collectionId );

		// Never delete for good. Theme Assistant did, and users lost galleries they made before using it: a post
		// which wasn't created by us, or is still used by another collection, is only unlinked.
		if ( !$post_id || $is_reused || !empty( $this->core->get_meta_from_value( $key, $post_id, true ) ) ) {
			return;
		}
		// Without trash, wp_trash_post() deletes for good.
		if ( EMPTY_TRASH_DAYS ) {
			// So that the core knows that its categories and tags aren't used anymore.
			update_post_meta( $post_id, '_wplr_trashed', 1 );
			wp_trash_post( $post_id );
		}
		else {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
		}
	}

	/*****************************************************************************
		FOLDERS
		With a hierarchical mapping, they are the parents of the posts. Otherwise, they are terms.
	*****************************************************************************/

	public function create_folder( $folderId, $parentId, $folder ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( $map->posttype_hierarchical ) {
				$this->create_post( $folderId, $parentId, $folder, $map, true );
			}
			else if ( !empty( $map->taxonomy ) ) {
				$this->create_term( $folderId, $parentId, $this->get_name( $folder ), $map, true );
			}
		}
	}

	// The post of a folder, created if needed: the folder might have been synchronized before the mapping existed.
	private function get_folder_post( $folderId, $map ) {
		$post_id = $this->get_link( $this->post_key( $map ), $folderId );
		if ( empty( $folderId ) || isset( $this->pending[$folderId] ) || ( $post_id && get_post( $post_id ) ) ) {
			return $post_id;
		}
		$folder = $this->core->get_folder( $folderId );
		if ( empty( $folder ) ) {
			return 0;
		}
		$this->pending[$folderId] = true;
		$this->create_post( $folderId, (int)$folder->wp_folder_id, array( 'name' => $folder->name ), $map, true );
		unset( $this->pending[$folderId] );
		return $this->get_link( $this->post_key( $map ), $folderId );
	}

	public function update_folder( $folderId, $folder ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( $map->posttype_hierarchical ) {
				$this->rename_post( $folderId, $folder, $map );
			}
			else {
				$this->rename_term( $folderId, $this->get_name( $folder ), $map->taxonomy, $map );
			}
		}
	}

	public function move_folder( $folderId, $parentId, $previousParentId ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( $map->posttype_hierarchical ) {
				$post_id = $this->get_link( $this->post_key( $map ), $folderId );
				if ( $post_id ) {
					$this->move_post( $post_id, $parentId, $map );
				}
			}
			else {
				$this->move_term( $folderId, $parentId, $map, true );
			}
		}
	}

	public function remove_folder( $folderId ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( $map->posttype_hierarchical ) {
				$this->remove_post( $folderId, $map );
			}
			else {
				$this->remove_term( $folderId, $map->taxonomy, $map );
			}
		}
	}

	/*****************************************************************************
		TERMS
	*****************************************************************************/

	private function get_taxonomy( $map, $is_folder ) {
		return $is_folder ? $map->taxonomy : $map->taxonomy_tags;
	}

	private function create_term( $id, $parentId, $name, $map, $is_folder = false ) {
		$taxonomy = $this->get_taxonomy( $map, $is_folder );
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$this->ensure_term( $parentId, $map, $is_folder );
		}
		$this->core->create_taxonomy( $id, $parentId, array( 'name' => $name ), $taxonomy, $this->term_key( $map ) );
	}

	// Creates the term of a folder or keyword if it is missing, with its parents. Those synchronized before the mapping
	// existed have none: Lightroom only announces them once, so create_folder() and add_tag() are never called for them.
	private function ensure_term( $id, $map, $is_folder = false ) {
		$taxonomy = $this->get_taxonomy( $map, $is_folder );
		if ( empty( $id ) || isset( $this->pending[$id] ) || !taxonomy_exists( $taxonomy ) ) {
			return;
		}
		$term_id = $this->get_link( $this->term_key( $map ), $id );
		if ( $term_id && get_term_by( 'term_id', $term_id, $taxonomy ) ) {
			return;
		}
		if ( $is_folder ) {
			$folder = $this->core->get_folder( $id );
			$name = empty( $folder ) ? '' : $this->get_name( array( 'name' => $folder->name ) );
			$parentId = empty( $folder ) ? 0 : (int)$folder->wp_folder_id;
		}
		else {
			$name = current( $this->core->get_meta( 'tag_name', $id, true ) );
			$parentId = $this->get_link( 'tag_parent', $id );
		}
		if ( empty( $name ) ) {
			return;
		}
		$this->pending[$id] = true;
		$this->create_term( $id, $parentId, $name, $map, $is_folder );
		unset( $this->pending[$id] );
	}

	private function add_folder_term( $folderId, $collectionId, $map ) {
		$this->ensure_term( $folderId, $map, true );
		$this->core->add_taxonomy_to_posttype( $folderId, $collectionId, $map->taxonomy, $this->post_key( $map ), $this->term_key( $map ) );
		$this->remove_default_term( $folderId, $collectionId, $map );
	}

	private function add_keyword_term( $tagId, $collectionId, $map ) {
		$this->ensure_term( $tagId, $map );
		$this->core->add_taxonomy_to_posttype( $tagId, $collectionId, $map->taxonomy_tags, $this->post_key( $map ), $this->term_key( $map ) );
	}

	// WordPress adds the default category (Uncategorized) to the new posts. Once a post has the category of its folder,
	// it is only noise. The posts which weren't created by us (Reuse) are never touched.
	private function remove_default_term( $folderId, $collectionId, $map ) {
		$post_id = $this->get_link( $this->post_key( $map ), $collectionId );
		$term_id = $this->get_link( $this->term_key( $map ), $folderId );
		$default_id = (int)get_option( $map->taxonomy === 'category' ? 'default_category' : 'default_term_' . $map->taxonomy );
		if ( !$post_id || !$term_id || !$default_id || $default_id === $term_id
			|| $this->get_link( $this->reused_key( $map ), $collectionId ) === $post_id ) {
			return;
		}
		if ( is_object_in_term( $post_id, $map->taxonomy, $term_id ) === true ) {
			wp_remove_object_terms( $post_id, $default_id, $map->taxonomy );
		}
	}

	private function has_term( $id, $taxonomy, $map ) {
		return !empty( $taxonomy ) && $this->get_link( $this->term_key( $map ), $id );
	}

	private function rename_term( $id, $name, $taxonomy, $map ) {
		if ( $this->has_term( $id, $taxonomy, $map ) ) {
			$this->core->update_taxonomy( $id, array( 'name' => $name ), $taxonomy, $this->term_key( $map ) );
		}
	}

	private function move_term( $id, $parentId, $map, $is_folder = false ) {
		$taxonomy = $this->get_taxonomy( $map, $is_folder );
		if ( $this->has_term( $id, $taxonomy, $map ) && is_taxonomy_hierarchical( $taxonomy ) ) {
			$this->ensure_term( $parentId, $map, $is_folder );
			$this->core->move_taxonomy( $id, $parentId, $taxonomy, $this->term_key( $map ) );
		}
	}

	private function remove_term( $id, $taxonomy, $map ) {
		if ( $this->has_term( $id, $taxonomy, $map ) ) {
			$this->core->remove_taxonomy( $id, $taxonomy, $map->posttype, $this->term_key( $map ) );
		}
	}

	/*****************************************************************************
		MEDIA IN COLLECTIONS
	*****************************************************************************/

	public function add_media_to_collection( $mediaId, $collectionId ) {
		foreach ( $this->store->get_all() as $map ) {
			$key = $this->post_key( $map );
			$post_id = $this->get_link( $key, $collectionId );
			if ( !$post_id ) {
				continue;
			}
			foreach ( $this->get_translations( $post_id ) as $translation_id ) {
				$this->add_media_to_post( $translation_id, $mediaId, $map );
			}
			if ( !$this->add_media_to_post( $post_id, $mediaId, $map ) ) {
				continue;
			}
			wp_update_post( array( 'ID' => $mediaId, 'post_parent' => $post_id ) );
			if ( !empty( $map->taxonomy_tags ) ) {
				foreach ( $this->core->get_tags_from_media( $mediaId ) as $tagId ) {
					$this->add_keyword_term( $tagId, $collectionId, $map );
				}
			}
		}
	}

	public function remove_media_from_collection( $mediaId, $collectionId ) {
		foreach ( $this->store->get_all() as $map ) {
			$key = $this->post_key( $map );
			$post_id = $this->get_link( $key, $collectionId );
			if ( !$post_id ) {
				continue;
			}
			foreach ( array_merge( array( $post_id ), $this->get_translations( $post_id ) ) as $id ) {
				$this->remove_media_from_post( $id, $mediaId, $collectionId, $map );
			}
			if ( wp_get_post_parent_id( $mediaId ) === $post_id ) {
				wp_update_post( array( 'ID' => $mediaId, 'post_parent' => 0 ) );
			}
			if ( !empty( $map->taxonomy_tags ) ) {
				$tags = array_diff( $this->core->get_tags_from_media( $mediaId ), $this->get_other_tags( $collectionId, $mediaId ) );
				foreach ( $tags as $tagId ) {
					$this->core->remove_taxonomy_from_posttype( $tagId, $collectionId, $map->taxonomy_tags, $key, $this->term_key( $map ) );
				}
			}
		}
	}

	public function order_collection( $mediaIds, $collectionId ) {
		foreach ( $this->store->get_all() as $map ) {
			$post_id = $this->get_link( $this->post_key( $map ), $collectionId );
			if ( !$post_id ) {
				continue;
			}
			foreach ( array_merge( array( $post_id ), $this->get_translations( $post_id ) ) as $id ) {
				$this->write_media_ids( $id, $mediaIds, $map );
			}
		}
	}

	// Returns false if the photo was already there.
	private function add_media_to_post( $post_id, $mediaId, $map ) {
		$ids = $this->read_media_ids( $post_id, $map );
		$exists = in_array( (int)$mediaId, $ids, true );
		if ( !$exists ) {
			$ids[] = (int)$mediaId;
		}
		// Written even if the photo exists: Theme Assistant could leave a value in the wrong format, this repairs it.
		$this->write_media_ids( $post_id, $ids, $map );
		if ( !$exists ) {
			add_post_meta( $post_id, '_thumbnail_id', $mediaId, true );
		}
		return !$exists;
	}

	private function remove_media_from_post( $post_id, $mediaId, $collectionId, $map ) {
		$ids = $map->posttype_mode === 'meow-gallery-block' ? $this->core->get_media_from_collection( $collectionId ) :
			$this->read_media_ids( $post_id, $map );
		$ids = array_values( array_diff( array_map( 'intval', $ids ), array( (int)$mediaId ) ) );
		$this->write_media_ids( $post_id, $ids, $map );

		// The next photo becomes the featured image, if it was this one.
		if ( (int)get_post_meta( $post_id, '_thumbnail_id', true ) === (int)$mediaId ) {
			if ( empty( $ids ) ) {
				delete_post_meta( $post_id, '_thumbnail_id' );
			}
			else {
				update_post_meta( $post_id, '_thumbnail_id', $ids[0] );
			}
		}
	}

	/*****************************************************************************
		GALLERY IN POSTS (DEPENDS ON THE MODE)
	*****************************************************************************/

	const GALLERY_REGEX = '/(\[gallery\b[^\]]*?\sids=")([0-9,\s]*)(")/';

	// The same gallery, with the opening of its Meow Gallery block if it has been converted to one.
	const GALLERY_BLOCK_REGEX = '/(?:<!-- wp:meow-gallery\/gallery (\{[^\n]*?\}) -->(\s*(?:<div[^>]*>\s*)?))?(\[gallery\b[^\]]*?\sids=")[0-9,\s]*"/';

	// The Meow Gallery block keeps the photos in its attributes and in its shortcode. If they differ, the editor says
	// that the block is broken, and its recovery only keeps the photos of the attributes.
	private function replace_gallery_ids( $content, $ids, &$count ) {
		return preg_replace_callback( self::GALLERY_BLOCK_REGEX, function( $matches ) use ( $ids ) {
			$gallery = $matches[3] . implode( ',', $ids ) . '"';
			if ( $matches[1] === '' ) {
				return $gallery;
			}
			$attributes = json_decode( $matches[1] );
			if ( !is_object( $attributes ) ) {
				return '<!-- wp:meow-gallery/gallery ' . $matches[1] . ' -->' . $matches[2] . $gallery;
			}
			// The older blocks have more than the ID of each photo, that is kept.
			$images = array();
			foreach ( isset( $attributes->images ) ? (array)$attributes->images : array() as $image ) {
				if ( isset( $image->id ) ) {
					$images[(int)$image->id] = $image;
				}
			}
			$attributes->images = array_map( function( $id ) use ( $images ) {
				return isset( $images[$id] ) ? $images[$id] : array( 'id' => $id );
			}, $ids );
			return '<!-- wp:meow-gallery/gallery ' . serialize_block_attributes( $attributes ) . ' -->' . $matches[2] . $gallery;
		}, $content, 1, $count );
	}

	private function read_media_ids( $post_id, $map ) {
		$mode = $map->posttype_mode;
		$ids = array();
		if ( $mode === 'gallery' || $mode === 'gallery-shortcode-block' ) {
			if ( preg_match( self::GALLERY_REGEX, get_post_field( 'post_content', $post_id, 'raw' ), $matches ) ) {
				$ids = explode( ',', $matches[2] );
			}
		}
		else if ( $this->is_meta_mode( $map ) ) {
			$value = get_post_meta( $post_id, $map->posttype_meta, true );
			$ids = is_array( $value ) ? $value : explode( ',', (string)$value );
			if ( $mode === 'urls_in_post_meta' && is_array( $value ) ) {
				// Media ID => File. The entries which are only an ID were left by Theme Assistant, after ordering.
				$ids = array_map( function( $id, $file ) {
					return is_numeric( $file ) ? $file : $id;
				}, array_keys( $value ), $value );
			}
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	private function write_media_ids( $post_id, $ids, $map ) {
		$ids = array_values( array_map( 'intval', $ids ) );
		switch ( $map->posttype_mode ) {
			case 'gallery':
			case 'gallery-shortcode-block':
				$content = get_post_field( 'post_content', $post_id, 'raw' );
				$count = 0;
				$new_content = $this->replace_gallery_ids( $content, $ids, $count );
				if ( !$count || $new_content === null ) {
					error_log( "Photo Engine: Cannot find the gallery in the post $post_id." );
				}
				else if ( $new_content !== $content ) {
					// Lightroom sends its photos one by one: 3,000 photos would make 3,000 revisions, all read again each time.
					$no_revision = function() { return false; };
					add_filter( 'wp_save_post_revision_post_has_changed', $no_revision, 100 );
					wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $new_content ) ) );
					remove_filter( 'wp_save_post_revision_post_has_changed', $no_revision, 100 );
				}
				return;
			case 'ids_in_post_meta':
				$value = $ids;
				break;
			case 'ids_as_string_in_post_meta':
				$value = array_map( 'strval', $ids );
				break;
			case 'ids_in_post_meta_imploded':
				$value = implode( ',', $ids );
				break;
			case 'urls_in_post_meta':
				$value = array();
				foreach ( $ids as $id ) {
					$value[$id] = get_attached_file( $id );
				}
				break;
			default:
				return;
		}
		if ( $this->is_meta_mode( $map ) ) {
			update_post_meta( $post_id, $map->posttype_meta, wp_slash( $value ) );
		}
	}

	private function is_meta_mode( $map ) {
		return in_array( $map->posttype_mode, Meow_WPLR_Sync_Mappings_Store::META_MODES, true ) && $map->posttype_meta !== '';
	}

	// The posts in the other languages, with Polylang.
	private function get_translations( $post_id ) {
		if ( !function_exists( 'pll_get_post_translations' ) ) {
			return array();
		}
		return array_values( array_diff( array_map( 'intval', pll_get_post_translations( $post_id ) ), array( $post_id ) ) );
	}

	/*****************************************************************************
		KEYWORDS
	*****************************************************************************/

	public function add_tag( $tagId, $name, $parentId ) {
		foreach ( $this->store->get_all() as $map ) {
			if ( !empty( $map->taxonomy_tags ) ) {
				$this->create_term( $tagId, $parentId, $name, $map );
			}
		}
	}

	// The parent is only given by a resync, in which a keyword might be created before its parent.
	public function update_tag( $tagId, $name, $parentId = null ) {
		foreach ( $this->store->get_all() as $map ) {
			$this->rename_term( $tagId, $name, $map->taxonomy_tags, $map );
			if ( $this->has_term( $parentId, $map->taxonomy_tags, $map ) ) {
				$this->move_term( $tagId, $parentId, $map );
			}
		}
	}

	public function move_tag( $tagId, $parentId ) {
		foreach ( $this->store->get_all() as $map ) {
			$this->move_term( $tagId, $parentId, $map );
		}
	}

	public function remove_tag( $tagId ) {
		foreach ( $this->store->get_all() as $map ) {
			$this->remove_term( $tagId, $map->taxonomy_tags, $map );
		}
	}

	public function add_media_tag( $mediaId, $tagId ) {
		foreach ( $this->get_posts_with_tags( $mediaId ) as list( $map, $collectionId ) ) {
			$this->add_keyword_term( $tagId, $collectionId, $map );
		}
	}

	public function remove_media_tag( $mediaId, $tagId ) {
		foreach ( $this->get_posts_with_tags( $mediaId ) as list( $map, $collectionId ) ) {
			if ( !in_array( (string)$tagId, $this->get_other_tags( $collectionId, $mediaId ), true ) ) {
				$this->core->remove_taxonomy_from_posttype( $tagId, $collectionId, $map->taxonomy_tags,
					$this->post_key( $map ), $this->term_key( $map ) );
			}
		}
	}

	private function get_posts_with_tags( $mediaId ) {
		$posts = array();
		$collections = $this->core->get_collections_from_media( $mediaId );
		foreach ( $this->store->get_all() as $map ) {
			if ( empty( $map->taxonomy_tags ) ) {
				continue;
			}
			foreach ( $collections as $collectionId ) {
				if ( $this->get_link( $this->post_key( $map ), $collectionId ) ) {
					$posts[] = array( $map, $collectionId );
				}
			}
		}
		return $posts;
	}

	// The keywords used by the other photos of the collection: the post has to keep them.
	private function get_other_tags( $collectionId, $mediaId ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.value
			FROM {$wpdb->prefix}lrsync_relations r
			INNER JOIN {$wpdb->prefix}lrsync_meta m ON m.id = r.wp_id AND m.name = 'media_tag'
			WHERE r.wp_col_id = %d AND r.wp_id <> %d", $collectionId, $mediaId ) );
	}

	/*****************************************************************************
		COLUMN IN THE LISTS OF POSTS
	*****************************************************************************/

	public function manage_posts_columns( $columns, $post_type ) {
		if ( in_array( $post_type, wp_list_pluck( $this->store->get_all(), 'posttype' ), true ) ) {
			$columns[self::COLUMN] = 'Photo Engine';
		}
		return $columns;
	}

	public function manage_pages_columns( $columns ) {
		return $this->manage_posts_columns( $columns, 'page' );
	}

	public function manage_posts_custom_column( $column, $post_id ) {
		if ( $column !== self::COLUMN ) {
			return;
		}
		$names = array();
		foreach ( $this->store->get_all() as $map ) {
			foreach ( $this->core->get_meta_from_value( $this->post_key( $map ), $post_id, true ) as $collectionId ) {
				$collection = $this->core->get_collection( $collectionId );
				if ( $collection ) {
					$names[$collectionId] = esc_html( html_entity_decode( $collection->name, ENT_QUOTES, 'UTF-8' ) );
				}
			}
		}
		echo implode( '<br />', $names );
	}
}
