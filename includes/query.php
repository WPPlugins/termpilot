<?php
/**
 * Ordering on the site and in the admin: the order is set in the term SQL query itself (terms_clauses).
 *
 * Why not sort afterwards. Plugins that usort() the result in get_terms / get_the_terms filters
 * lose the order whenever a call bypasses those filters or an answer comes from a cache. Here the
 * ORDER BY does the work, so the WP_Term_Query cache stores an already ordered answer and every core
 * function (get_terms, get_categories, wp_list_categories, get_the_category, widgets, the category
 * checklist in the editor) gets the same order.
 *
 * Reordered: every term query that includes an enabled taxonomy, sorted by name (the core default), term_order
 * or termpilot. Left alone: explicit sorting by other fields (count, slug, id, include, meta_value…),
 * counting (fields => count), queries with 'termpilot' => false, and admin term lists the user sorted
 * by clicking a column header (?orderby=…).
 *
 * @package TermPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'terms_clauses', 'termpilot_terms_clauses', 20, 3 );

/**
 * Whether a term query should be reordered.
 *
 * @param string[] $taxonomies Query taxonomies.
 * @param array    $args       WP_Term_Query arguments.
 *
 * @return bool
 */
function termpilot_should_apply( $taxonomies, $args ) {
	if ( isset( $args['termpilot'] ) && false === $args['termpilot'] ) {
		return false;
	}

	$taxonomies = array_filter( (array) $taxonomies );

	if ( ! $taxonomies ) {
		return false;
	}

	// A query may mix taxonomies: priming the term cache of posts asks for category, post_tag and
	// post_format at once. Apply when at least one of them is enabled; terms of the others get no
	// position (see termpilot_terms_clauses()) and keep their order by name.
	if ( ! array_intersect( $taxonomies, termpilot_enabled_taxonomies() ) ) {
		return false;
	}

	$orderby = isset( $args['orderby'] ) ? $args['orderby'] : 'name';

	if ( ! is_string( $orderby ) || ! in_array( strtolower( $orderby ), array( 'name', 'term_order', 'termpilot' ), true ) ) {
		return false;
	}

	// An admin term list sorted by a click on a column header — keep what the user asked for.
	if ( is_admin() && ! wp_doing_ajax() && isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		global $pagenow;
		if ( 'edit-tags.php' === $pagenow ) {
			return false;
		}
	}

	/**
	 * Whether to apply the manual order to this term query.
	 *
	 * @param bool     $apply      Plugin decision.
	 * @param string[] $taxonomies Query taxonomies.
	 * @param array    $args       WP_Term_Query arguments.
	 */
	return (bool) apply_filters( 'termpilot_apply', true, $taxonomies, $args );
}

/**
 * Replaces the ORDER BY of a term query with the manual order.
 *
 * @param array    $clauses    Query pieces: fields, join, where, distinct, orderby, order, limits.
 * @param string[] $taxonomies Taxonomies.
 * @param array    $args       Arguments.
 *
 * @return array
 */
function termpilot_terms_clauses( $clauses, $taxonomies, $args ) {
	if ( empty( $clauses['orderby'] ) || ! termpilot_should_apply( $taxonomies, $args ) ) {
		return $clauses; // Empty orderby: a count query or orderby => none.
	}

	global $wpdb;

	$order = ( isset( $clauses['order'] ) && 'DESC' === strtoupper( trim( (string) $clauses['order'] ) ) ) ? 'DESC' : 'ASC';

	$taxonomies = array_values( array_filter( (array) $taxonomies ) );
	$enabled    = array_values( array_intersect( $taxonomies, termpilot_enabled_taxonomies() ) );

	if ( count( $enabled ) === count( $taxonomies ) ) {
		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->termmeta} AS termpilot_o ON ( termpilot_o.term_id = t.term_id AND termpilot_o.meta_key = %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			TERMPILOT_META
		);
	} else {
		// Mixed query: only terms of enabled taxonomies get a position (a disabled one may keep an old one).
		// tt is joined by core before this filter runs.
		$in               = implode( ',', array_fill( 0, count( $enabled ), '%s' ) );
		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->termmeta} AS termpilot_o ON ( termpilot_o.term_id = t.term_id AND termpilot_o.meta_key = %s AND tt.taxonomy IN ({$in}) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name and %s placeholders only.
			array_merge( array( TERMPILOT_META ), $enabled )
		);
	}

	// Terms without a position (added bypassing hooks, e.g. straight into the database) go last, by name.
	$position = 'CAST( termpilot_o.meta_value AS SIGNED )';

	if ( ! empty( $clauses['distinct'] ) ) {
		// With DISTINCT (get_the_terms, meta_query) MySQL 5.7+ requires ORDER BY expressions to be selected
		// or depend on the selected key; the meta value does not, so it is added to the SELECT.
		$clauses['fields'] .= ', ' . $position . ' AS termpilot_pos';
		$position           = 'termpilot_pos';
	}

	$clauses['orderby'] = 'ORDER BY ( ' . $position . ' IS NULL ) ASC, ' . $position . ' ' . $order . ', t.name ' . $order;
	// The direction is already part of every expression; core appends order after orderby.
	$clauses['order'] = '';

	return $clauses;
}
