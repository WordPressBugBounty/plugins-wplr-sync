<?php

/**
 * Storage of the mappings (Lightroom structure -> post types, taxonomies and post meta).
 *
 * The option and its format come from the former WP/LR Theme Assistant plugin. They must not change:
 * the existing mappings keep working without migration, and going back to that plugin remains possible.
 */
class Meow_WPLR_Sync_Mappings_Store {

	const OPTION = 'wplr_themex_mappings';

	// Modes which write in a post meta, so they need its name.
	const META_MODES = array( 'ids_in_post_meta', 'ids_in_post_meta_imploded', 'urls_in_post_meta', 'ids_as_string_in_post_meta' );
	const CONTENT_MODES = array( 'gallery', 'meow-gallery-block', 'gallery-shortcode-block' );

	private static $defaults = array(
		'id' => 0,
		'name' => '',
		// Collections to Post Type
		'posttype' => '',
		'posttype_status' => 'draft',
		'posttype_reuse' => false,
		'posttype_hierarchical' => false,
		'posttype_mode' => 'gallery',
		'posttype_meta' => '',
		// Folders to Taxonomy
		'taxonomy' => '',
		'taxonomy_reuse' => false,
		// Keywords to Taxonomy
		'taxonomy_tags' => '',
		'taxonomy_tags_reuse' => false
	);

	private $items = null;

	/**
	 * @return object[] The mappings, with all their fields always set.
	 */
	public function get_all() {
		if ( is_null( $this->items ) ) {
			$data = get_option( self::OPTION, array() );
			$data = is_array( $data ) ? array_filter( $data, 'is_array' ) : array();
			$this->items = array_map( function( $item ) {
				return (object)array_merge( self::$defaults, array_intersect_key( $item, self::$defaults ) );
			}, array_values( $data ) );
		}
		return $this->items;
	}

	/**
	 * Replaces all the mappings. The new ones (without ID) are given one.
	 */
	public function save( $items ) {
		$items = array_map( array( $this, 'sanitize' ), array_values( array_filter( (array)$items, 'is_array' ) ) );
		$next_id = empty( $items ) ? 1 : max( array_column( $items, 'id' ) ) + 1;
		$used = array();
		foreach ( $items as &$item ) {
			// The ID is a part of the meta which links the collections to their posts: it has to be unique.
			if ( $item['id'] < 1 || in_array( $item['id'], $used, true ) ) {
				$item['id'] = $next_id++;
			}
			$used[] = $item['id'];
		}
		unset( $item );
		update_option( self::OPTION, $items, false );
		$this->items = null;
		return $this->get_all();
	}

	private function sanitize( $item ) {
		$item = array_merge( self::$defaults, array_intersect_key( $item, self::$defaults ) );
		$item['id'] = (int)$item['id'];
		foreach ( array( 'name', 'posttype', 'posttype_status', 'posttype_mode', 'posttype_meta', 'taxonomy', 'taxonomy_tags' ) as $field ) {
			$item[$field] = is_scalar( $item[$field] ) ? sanitize_text_field( (string)$item[$field] ) : '';
		}
		foreach ( array( 'posttype_reuse', 'posttype_hierarchical', 'taxonomy_reuse', 'taxonomy_tags_reuse' ) as $field ) {
			$item[$field] = (bool)$item[$field];
		}
		if ( !array_key_exists( $item['posttype_status'], get_post_statuses() ) ) {
			$item['posttype_status'] = 'draft';
		}
		if ( !in_array( $item['posttype_mode'], array_merge( self::CONTENT_MODES, self::META_MODES ), true ) ) {
			$item['posttype_mode'] = 'gallery';
		}

		// A post type or taxonomy which isn't registered is kept: its theme or plugin might only be disabled for now.
		if ( post_type_exists( $item['posttype'] ) ) {
			if ( !is_post_type_hierarchical( $item['posttype'] ) ) {
				$item['posttype_hierarchical'] = false;
			}
			foreach ( array( 'taxonomy', 'taxonomy_tags' ) as $field ) {
				if ( taxonomy_exists( $item[$field] ) && !is_object_in_taxonomy( $item['posttype'], $item[$field] ) ) {
					$item[$field] = '';
				}
			}
		}
		return $item;
	}

	/**
	 * What the mappings can be linked to on this site, for the settings.
	 */
	public function get_choices() {
		$post_types = array_filter( get_post_types( array(), 'objects' ), function( $type ) {
			return !$type->_builtin || in_array( $type->name, array( 'post', 'page' ), true );
		} );
		$choices = array( 'post_types' => array(), 'statuses' => array() );
		foreach ( $post_types as $type ) {
			$taxonomies = array();
			foreach ( get_object_taxonomies( $type->name, 'objects' ) as $taxonomy ) {
				$taxonomies[] = array( 'value' => $taxonomy->name, 'label' => $taxonomy->label );
			}
			$choices['post_types'][] = array(
				'value' => $type->name,
				'label' => $type->label,
				'hierarchical' => (bool)$type->hierarchical,
				'taxonomies' => $taxonomies
			);
		}
		foreach ( get_post_statuses() as $value => $label ) {
			$choices['statuses'][] = array( 'value' => $value, 'label' => $label );
		}
		return $choices;
	}
}
