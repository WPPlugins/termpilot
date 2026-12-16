<?php
/**
 * Plugin data: settings, reading the term tree, renumbering, import from term_order plugins.
 *
 * How the order is stored. Every term has the term meta _termpilot_order: its index in a
 * depth-first walk of the taxonomy tree (parent, its children in order, the next parent…).
 * A single ORDER BY on that number is therefore correct both for one level and for a flat
 * list of the whole tree. It is recalculated on every save and whenever a term is added or
 * edited (a new term goes last among its siblings).
 *
 * @package TermPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings.
 *
 * @return array{taxonomies: string[]}
 */
function termpilot_settings() {
	// Read by every term query on the site: parse the option once per request (again after it changes).
	static $memo = null;

	if ( null !== $memo && ! did_action( 'update_option_' . TERMPILOT_OPTION ) && ! did_action( 'add_option_' . TERMPILOT_OPTION ) ) {
		return $memo;
	}

	$raw = get_option( TERMPILOT_OPTION, array() );
	$raw = is_array( $raw ) ? $raw : array();

	$taxonomies = isset( $raw['taxonomies'] ) && is_array( $raw['taxonomies'] )
		? array_values( array_filter( array_map( 'sanitize_key', $raw['taxonomies'] ) ) )
		: array( 'category' );

	$memo = array( 'taxonomies' => $taxonomies );

	return $memo;
}

/**
 * Taxonomies that can be enabled: those with an admin UI, minus service ones and ones
 * that already have their own ordering (WooCommerce product categories).
 *
 * @return WP_Taxonomy[] Name => object.
 */
function termpilot_candidate_taxonomies() {
	$all  = get_taxonomies( array( 'show_ui' => true ), 'objects' );
	$skip = array( 'nav_menu', 'link_category', 'post_format', 'wp_pattern_category', 'product_cat', 'product_shipping_class', 'product_type', 'product_visibility' );

	/**
	 * Taxonomies that are not offered in the plugin settings.
	 *
	 * @param string[] $skip Taxonomy names.
	 */
	$skip = (array) apply_filters( 'termpilot_exclude_taxonomies', $skip );

	foreach ( $skip as $name ) {
		unset( $all[ $name ] );
	}

	return $all;
}

/**
 * Taxonomies with manual order (existing ones only).
 *
 * @return string[]
 */
function termpilot_enabled_taxonomies() {
	return array_values( array_filter( termpilot_settings()['taxonomies'], 'taxonomy_exists' ) );
}

/**
 * Whether manual order is enabled for a taxonomy.
 *
 * @param string $taxonomy Taxonomy name.
 *
 * @return bool
 */
function termpilot_is_enabled( $taxonomy ) {
	return in_array( (string) $taxonomy, termpilot_enabled_taxonomies(), true );
}

/**
 * Whether the current user may reorder terms of a taxonomy.
 *
 * @param string $taxonomy Taxonomy name.
 *
 * @return bool
 */
function termpilot_user_can( $taxonomy ) {
	$tax = get_taxonomy( $taxonomy );

	return $tax && current_user_can( $tax->cap->manage_terms );
}

/**
 * All terms of a taxonomy in one query, bypassing WP_Term_Query, its filters and its cache.
 *
 * @param string $taxonomy  Taxonomy name.
 * @param bool   $old_order Also read the term_order column added by other plugins (if it exists).
 *
 * @return array<int, object> term_id => {id, name, slug, parent, count, order|null, old}.
 */
function termpilot_load_terms( $taxonomy, $old_order = false ) {
	global $wpdb;

	// The admin screen needs the tree several times per request — one query.
	$memo = &termpilot_load_terms_memo();
	$key  = $taxonomy . ( $old_order ? ':old' : '' );

	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	$with_old = $old_order && termpilot_term_order_column_exists();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a raw list without get_terms filters and cache is needed.
	if ( $with_old ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.parent, tt.count, tm.meta_value AS tp_order, t.term_order AS old_order
				FROM {$wpdb->terms} AS t
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id
				LEFT JOIN {$wpdb->termmeta} AS tm ON ( tm.term_id = t.term_id AND tm.meta_key = %s )
				WHERE tt.taxonomy = %s",
				TERMPILOT_META,
				$taxonomy
			)
		);
	} else {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.parent, tt.count, tm.meta_value AS tp_order, 0 AS old_order
				FROM {$wpdb->terms} AS t
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id
				LEFT JOIN {$wpdb->termmeta} AS tm ON ( tm.term_id = t.term_id AND tm.meta_key = %s )
				WHERE tt.taxonomy = %s",
				TERMPILOT_META,
				$taxonomy
			)
		);
	}
	// phpcs:enable

	$terms = array();

	foreach ( (array) $rows as $row ) {
		$id = (int) $row->term_id;

		if ( isset( $terms[ $id ] ) ) {
			continue; // Duplicate meta row (should not happen) — keep the first.
		}

		$terms[ $id ] = (object) array(
			'id'     => $id,
			'name'   => html_entity_decode( (string) $row->name, ENT_QUOTES, 'UTF-8' ), // Names are stored with &amp;.
			'slug'   => (string) $row->slug,
			'parent' => (int) $row->parent,
			'count'  => (int) $row->count,
			'order'  => ( null === $row->tp_order || '' === $row->tp_order ) ? null : (int) $row->tp_order,
			'old'    => (int) $row->old_order,
		);
	}

	$memo[ $key ] = $terms;

	return $terms;
}

/**
 * Per-request memory of termpilot_load_terms().
 *
 * @return array
 */
function &termpilot_load_terms_memo() {
	static $memo = array();

	return $memo;
}

/**
 * Forget termpilot_load_terms() results (after writing positions or editing terms).
 *
 * @return void
 */
function termpilot_load_terms_flush() {
	$memo = &termpilot_load_terms_memo();
	$memo = array();
}

/**
 * Children of every level in the current order: by position, terms without one last, then by name.
 * A term whose parent is not in the taxonomy is treated as top level.
 *
 * @param array<int, object> $terms From termpilot_load_terms().
 * @param string             $key   Order field: order (ours) or old (term_order column).
 *
 * @return array<int, int[]> parent_id => [term_id, …].
 */
function termpilot_children_map( array $terms, $key = 'order' ) {
	$map = array();

	foreach ( $terms as $id => $term ) {
		$parent_id           = ( $term->parent && isset( $terms[ $term->parent ] ) && $term->parent !== $id ) ? $term->parent : 0;
		$map[ $parent_id ][] = $id;
	}

	foreach ( $map as $parent_id => $ids ) {
		usort(
			$ids,
			static function ( $a, $b ) use ( $terms, $key ) {
				$x = $terms[ $a ]->$key;
				$y = $terms[ $b ]->$key;

				if ( $x !== $y ) {
					if ( null === $x ) {
						return 1;
					}
					if ( null === $y ) {
						return -1;
					}
					return $x <=> $y;
				}

				return strnatcasecmp( $terms[ $a ]->name, $terms[ $b ]->name );
			}
		);
		$map[ $parent_id ] = $ids;
	}

	return $map;
}

/**
 * Recalculate the positions of a taxonomy and write the ones that changed.
 *
 * @param string            $taxonomy Taxonomy name.
 * @param array<int, int[]> $override New order of levels: parent_id => [term_id, …]. Foreign IDs
 *                                    are dropped, missing children of the level go last.
 * @param string            $key      Where the current order comes from: order or old.
 *
 * @return int Number of terms that got a new position.
 */
function termpilot_renumber( $taxonomy, array $override = array(), $key = 'order' ) {
	$terms = termpilot_load_terms( $taxonomy, 'old' === $key );

	if ( ! $terms ) {
		return 0;
	}

	$map = termpilot_children_map( $terms, $key );

	foreach ( $override as $parent_id => $ids ) {
		$parent_id = (int) $parent_id;
		$current   = isset( $map[ $parent_id ] ) ? $map[ $parent_id ] : array();

		if ( ! $current ) {
			continue;
		}

		$ids  = array_values( array_unique( array_intersect( array_map( 'intval', (array) $ids ), $current ) ) );
		$rest = array_values( array_diff( $current, $ids ) );

		$map[ $parent_id ] = array_merge( $ids, $rest );
	}

	// Depth-first walk without recursion. Visited terms are skipped to survive parent loops.
	$position = 0;
	$visited  = array();
	$write    = array();
	$stack    = array_reverse( isset( $map[0] ) ? $map[0] : array() );

	while ( $stack ) {
		$id = array_pop( $stack );

		if ( isset( $visited[ $id ] ) ) {
			continue;
		}
		$visited[ $id ] = true;
		++$position;

		if ( $terms[ $id ]->order !== $position ) {
			$write[ $id ] = $position;
		}

		if ( isset( $map[ $id ] ) ) {
			foreach ( array_reverse( $map[ $id ] ) as $child ) {
				$stack[] = $child;
			}
		}
	}

	// Terms caught in a parent loop (the root is unreachable) go last, so every term has a position.
	foreach ( $terms as $id => $term ) {
		if ( ! isset( $visited[ $id ] ) ) {
			++$position;
			if ( $term->order !== $position ) {
				$write[ $id ] = $position;
			}
		}
	}

	$changed = termpilot_write_positions( $write, $terms );

	if ( $changed ) {
		// Invalidates cached term queries (including a persistent object cache).
		wp_cache_set_terms_last_changed();

		/**
		 * The order of a taxonomy has changed.
		 *
		 * @param string $taxonomy Taxonomy name.
		 * @param int    $changed  Number of terms that got a new position.
		 */
		do_action( 'termpilot_order_updated', $taxonomy, $changed );
	}

	return $changed;
}

/**
 * Write positions in bulk: one UPDATE … CASE per 500 terms and one INSERT for terms without a position.
 * update_term_meta() would cost 2–3 queries per term: inserting a term at the top of a 500-term tree
 * shifts every following position.
 *
 * @param array<int, int>    $positions term_id => new position.
 * @param array<int, object> $terms     From termpilot_load_terms() (order === null: no position yet).
 *
 * @return int Number of positions written.
 */
function termpilot_write_positions( array $positions, array $terms ) {
	global $wpdb;

	if ( ! $positions ) {
		return 0;
	}

	$update = array();
	$insert = array();

	foreach ( $positions as $id => $position ) {
		if ( null === $terms[ $id ]->order ) {
			$insert[ (int) $id ] = (int) $position;
		} else {
			$update[ (int) $id ] = (int) $position;
		}
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $cases, $in and $values hold only %d/%s placeholders built from the chunk size; every value goes through prepare().
	foreach ( array_chunk( $update, 500, true ) as $chunk ) {
		$args = array();
		foreach ( $chunk as $id => $position ) {
			$args[] = $id;
			$args[] = $position;
		}
		$args[] = TERMPILOT_META;
		$args   = array_merge( $args, array_keys( $chunk ) );

		$cases = implode( ' ', array_fill( 0, count( $chunk ), 'WHEN %d THEN %d' ) );
		$in    = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->termmeta} SET meta_value = CASE term_id {$cases} END WHERE meta_key = %s AND term_id IN ({$in})",
				$args
			)
		);
	}

	foreach ( array_chunk( $insert, 500, true ) as $chunk ) {
		$args = array();
		foreach ( $chunk as $id => $position ) {
			array_push( $args, $id, TERMPILOT_META, (string) $position );
		}

		$values = implode( ',', array_fill( 0, count( $chunk ), '(%d, %s, %s)' ) );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value) VALUES {$values}",
				$args
			)
		);
	}
	// phpcs:enable

	wp_cache_delete_multiple( array_keys( $positions ), 'term_meta' );
	termpilot_load_terms_flush();

	return count( $positions );
}

/**
 * Whether some terms of the taxonomy have no position yet (e.g. the taxonomy was just enabled).
 *
 * @param string $taxonomy Taxonomy name.
 *
 * @return bool
 */
function termpilot_needs_numbering( $taxonomy ) {
	foreach ( termpilot_load_terms( $taxonomy ) as $term ) {
		if ( null === $term->order ) {
			return true;
		}
	}

	return false;
}

/**
 * A term was added or edited: renumber (a new term goes last among its siblings; a moved
 * term keeps its relative place among its new siblings).
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy name.
 *
 * @return void
 */
function termpilot_on_term_saved( $term_id, $tt_id, $taxonomy ) {
	termpilot_load_terms_flush();

	// The WordPress importer adds terms by the hundred — skip. Terms without a position are listed
	// last and get one the next time the Term Order screen is opened.
	if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
		return;
	}

	if ( termpilot_is_enabled( $taxonomy ) ) {
		termpilot_renumber( $taxonomy );
	}
}
add_action( 'created_term', 'termpilot_on_term_saved', 20, 3 );
add_action( 'edited_term', 'termpilot_on_term_saved', 20, 3 );
add_action( 'delete_term', 'termpilot_load_terms_flush' );

/*
 * ---------------------------------------------------------------------------
 * Import from plugins that store the order in a term_order column added to wp_terms:
 * Custom Taxonomy Order (custom-taxonomy-order-ne) and Category Order and Taxonomy
 * Terms Order (taxonomy-terms-order). Both keep a position within the level.
 * ---------------------------------------------------------------------------
 */

/**
 * Whether wp_terms has a term_order column added by another plugin.
 *
 * @return bool
 */
function termpilot_term_order_column_exists() {
	static $exists = null;

	if ( null === $exists ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table structure check.
		$exists = (bool) $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->terms} LIKE 'term_order'" );
	}

	return $exists;
}

/**
 * Active plugins that reorder terms on their own and conflict with this one.
 *
 * @return string[] Plugin names.
 */
function termpilot_conflicting_plugins() {
	$known = array(
		'customtaxorder'       => 'Custom Taxonomy Order',
		'taxonomy-terms-order' => 'Category Order and Taxonomy Terms Order',
		'wp-term-order'        => 'WP Term Order',
	);

	$active = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	$found = array();

	foreach ( $active as $plugin ) {
		foreach ( $known as $needle => $name ) {
			if ( false !== strpos( (string) $plugin, $needle ) ) {
				$found[ $needle ] = $name;
			}
		}
	}

	return array_values( $found );
}

/**
 * How many terms of the taxonomy have a non-zero term_order.
 *
 * @param string $taxonomy Taxonomy name.
 *
 * @return int
 */
function termpilot_old_order_count( $taxonomy ) {
	if ( ! termpilot_term_order_column_exists() ) {
		return 0;
	}

	$count = 0;

	foreach ( termpilot_load_terms( $taxonomy, true ) as $term ) {
		if ( 0 !== $term->old ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Taxonomies that had custom order enabled in Custom Taxonomy Order (customtaxorder_settings: 1 = custom).
 *
 * @return string[]
 */
function termpilot_cto_custom_taxonomies() {
	$settings = get_option( 'customtaxorder_settings' );
	$list     = array();

	if ( is_array( $settings ) ) {
		foreach ( $settings as $taxonomy => $mode ) {
			if ( 1 === (int) $mode && taxonomy_exists( (string) $taxonomy ) ) {
				$list[] = (string) $taxonomy;
			}
		}
	}

	return $list;
}

/**
 * Import the order of a taxonomy from the term_order column: within each level by term_order,
 * ties by name (the way those plugins sort).
 *
 * @param string $taxonomy Taxonomy name.
 *
 * @return int|false Number of terms that got a new position; false if there is nothing to import.
 */
function termpilot_import_term_order( $taxonomy ) {
	if ( ! termpilot_term_order_column_exists() ) {
		return false;
	}

	return termpilot_renumber( $taxonomy, array(), 'old' );
}

/**
 * Activation: on first run take settings and order from term_order plugins, then number
 * every enabled taxonomy.
 *
 * @return void
 */
function termpilot_activate() {
	if ( false === get_option( 'termpilot_imported', false ) ) {
		$taxonomies = array( 'category' );
		$imported   = array();

		if ( termpilot_term_order_column_exists() ) {
			$from_cto = termpilot_cto_custom_taxonomies();

			foreach ( termpilot_candidate_taxonomies() as $name => $tax ) {
				if ( in_array( $name, $from_cto, true ) || ( ! $from_cto && termpilot_old_order_count( $name ) > 0 ) ) {
					$imported[] = $name;
				}
			}

			$taxonomies = array_values( array_unique( array_merge( $taxonomies, $imported ) ) );
		}

		if ( false === get_option( TERMPILOT_OPTION, false ) ) {
			update_option( TERMPILOT_OPTION, array( 'taxonomies' => $taxonomies ), true ); // Read on every page of the site.
		}

		foreach ( $imported as $name ) {
			termpilot_import_term_order( $name );
		}

		update_option(
			'termpilot_imported',
			array(
				'time'       => time(),
				'taxonomies' => $imported,
			),
			false
		);
	}

	foreach ( termpilot_enabled_taxonomies() as $name ) {
		termpilot_renumber( $name );
	}

	update_option( 'termpilot_version', TERMPILOT_VERSION, false );
}
