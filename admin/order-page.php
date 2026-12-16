<?php
/**
 * The Posts → Term Order screen: pick a taxonomy and a level, reorder, save;
 * settings (which taxonomies) and import from term_order plugins.
 *
 * Saving is a plain form post to admin-post.php with a nonce and a capability check,
 * then a redirect back. Dragging, ↑↓ and the position field only move rows in the browser.
 *
 * @package TermPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'termpilot_admin_menu' );
add_action( 'admin_enqueue_scripts', 'termpilot_admin_assets' );
add_action( 'admin_post_termpilot_save', 'termpilot_handle_save' );
add_action( 'admin_post_termpilot_settings', 'termpilot_handle_settings' );
add_action( 'admin_post_termpilot_import', 'termpilot_handle_import' );
add_filter( 'plugin_action_links_' . plugin_basename( TERMPILOT_FILE ), 'termpilot_plugin_action_links' );

/**
 * Admin page hook (add_submenu_page() result).
 *
 * @param string|null $set New value.
 *
 * @return string
 */
function termpilot_page_hook( $set = null ) {
	static $hook = '';

	if ( null !== $set ) {
		$hook = (string) $set;
	}

	return $hook;
}

/**
 * Menu item. Capability: the same as managing categories.
 *
 * @return void
 */
function termpilot_admin_menu() {
	$hook = add_submenu_page(
		'edit.php',
		__( 'Term Order', 'termpilot' ),
		__( 'Term Order', 'termpilot' ),
		'manage_categories',
		TERMPILOT_PAGE,
		'termpilot_render_page'
	);

	termpilot_page_hook( $hook ? $hook : '' );
}

/**
 * "Order terms" link on the Plugins screen.
 *
 * @param string[] $links Action links.
 *
 * @return string[]
 */
function termpilot_plugin_action_links( $links ) {
	array_unshift(
		$links,
		sprintf( '<a href="%s">%s</a>', esc_url( termpilot_page_url() ), esc_html__( 'Order terms', 'termpilot' ) )
	);

	return $links;
}

/**
 * Styles and script — only on the plugin screen.
 *
 * @param string $hook Current admin page.
 *
 * @return void
 */
function termpilot_admin_assets( $hook ) {
	if ( '' === termpilot_page_hook() || termpilot_page_hook() !== $hook ) {
		return;
	}

	wp_enqueue_style( 'termpilot-admin', TERMPILOT_URL . 'assets/admin.css', array(), TERMPILOT_VERSION );
	wp_enqueue_script( 'termpilot-admin', TERMPILOT_URL . 'assets/admin.js', array(), TERMPILOT_VERSION, true );
	wp_localize_script(
		'termpilot-admin',
		'TermPilot',
		array(
			'i18n' => array(
				'leave'  => __( 'The order of this level is not saved. Leave without saving?', 'termpilot' ),
				'import' => __( 'Replace the order of this taxonomy with the imported one?', 'termpilot' ),
			),
		)
	);
}

/**
 * Screen URL.
 *
 * @param string $taxonomy  Taxonomy.
 * @param int    $parent_id Parent (0 — top level).
 * @param array  $extra     Extra query args.
 *
 * @return string
 */
function termpilot_page_url( $taxonomy = '', $parent_id = 0, array $extra = array() ) {
	$args = array( 'page' => TERMPILOT_PAGE );

	if ( '' !== $taxonomy ) {
		$args['taxonomy'] = $taxonomy;
	}
	if ( $parent_id > 0 ) {
		$args['parent'] = (int) $parent_id;
	}

	return add_query_arg( array_merge( $args, $extra ), admin_url( 'edit.php' ) );
}

/**
 * Taxonomy from the URL (?taxonomy=) — enabled ones only; the first enabled one by default.
 *
 * @return string Empty string when none is enabled.
 */
function termpilot_requested_taxonomy() {
	$enabled = termpilot_enabled_taxonomies();
	$asked   = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.

	if ( in_array( $asked, $enabled, true ) ) {
		return $asked;
	}

	return $enabled ? $enabled[0] : '';
}

/**
 * The plugin screen.
 *
 * @return void
 */
function termpilot_render_page() {
	if ( ! current_user_can( 'manage_categories' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'termpilot' ), '', array( 'response' => 403 ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- notice flags and level selection only.
	$taxonomy  = termpilot_requested_taxonomy();
	$parent_id = isset( $_GET['parent'] ) ? absint( wp_unslash( $_GET['parent'] ) ) : 0;
	$highlight = isset( $_GET['highlight'] ) ? absint( wp_unslash( $_GET['highlight'] ) ) : 0;
	$updated   = isset( $_GET['updated'] );
	$saved     = isset( $_GET['settings-saved'] );
	$imported  = isset( $_GET['imported'] ) ? absint( wp_unslash( $_GET['imported'] ) ) : -1;
	// phpcs:enable
	?>
	<div class="wrap termpilot-wrap">
		<h1><?php esc_html_e( 'Term Order', 'termpilot' ); ?></h1>

		<?php if ( $updated ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Order saved.', 'termpilot' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'termpilot' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $imported >= 0 ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of terms whose position changed. */
						_n( 'Order imported. %d term changed its position.', 'Order imported. %d terms changed their positions.', $imported, 'termpilot' ),
						$imported
					)
				);
				?>
			</p></div>
		<?php endif; ?>
		<?php termpilot_conflict_notice(); ?>

		<p class="description termpilot-intro">
			<?php esc_html_e( 'For enabled taxonomies, terms are shown in the order set here instead of by name: in category lists on the site, in the categories of a post and in the admin. The order is set level by level: the top level, then the children of each term.', 'termpilot' ); ?>
		</p>

		<?php
		if ( '' === $taxonomy ) {
			echo '<p>' . esc_html__( 'Manual order is not enabled for any taxonomy yet. Enable the ones you need in the settings below.', 'termpilot' ) . '</p>';
		} else {
			termpilot_render_picker( $taxonomy, $parent_id );
			termpilot_render_editor( $taxonomy, $parent_id, $highlight );
		}

		if ( current_user_can( 'manage_options' ) ) {
			termpilot_render_settings();
			termpilot_render_import();
		}
		?>
	</div>
	<?php
}

/**
 * Taxonomy and level picker.
 *
 * @param string $taxonomy  Taxonomy.
 * @param int    $parent_id Parent.
 *
 * @return void
 */
function termpilot_render_picker( $taxonomy, $parent_id ) {
	$enabled = termpilot_enabled_taxonomies();
	$tax     = get_taxonomy( $taxonomy );
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="termpilot-picker js-termpilot-picker">
		<input type="hidden" name="page" value="<?php echo esc_attr( TERMPILOT_PAGE ); ?>">

		<?php if ( count( $enabled ) > 1 ) : ?>
			<label for="termpilot-taxonomy"><?php esc_html_e( 'Taxonomy', 'termpilot' ); ?></label>
			<select name="taxonomy" id="termpilot-taxonomy" class="js-termpilot-taxonomy">
				<?php foreach ( $enabled as $name ) : ?>
					<?php $obj = get_taxonomy( $name ); ?>
					<option value="<?php echo esc_attr( $name ); ?>"<?php selected( $taxonomy, $name ); ?>><?php echo esc_html( $obj->labels->name ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php else : ?>
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>">
		<?php endif; ?>

		<?php if ( $tax && $tax->hierarchical ) : ?>
			<label for="termpilot-parent"><?php esc_html_e( 'Level', 'termpilot' ); ?></label>
			<select name="parent" id="termpilot-parent" class="js-termpilot-parent">
				<option value="0"><?php esc_html_e( '— Top level —', 'termpilot' ); ?></option>
				<?php termpilot_render_parent_options( $taxonomy, $parent_id ); ?>
			</select>
		<?php endif; ?>

		<button type="submit" class="button"><?php esc_html_e( 'Open', 'termpilot' ); ?></button>
	</form>
	<?php
}

/**
 * Level options: terms that have children, as an indented tree.
 *
 * @param string $taxonomy Taxonomy.
 * @param int    $selected Selected parent.
 *
 * @return void
 */
function termpilot_render_parent_options( $taxonomy, $selected ) {
	$terms   = termpilot_load_terms( $taxonomy );
	$map     = termpilot_children_map( $terms );
	$stack   = array();
	$visited = array();

	foreach ( array_reverse( isset( $map[0] ) ? $map[0] : array() ) as $id ) {
		$stack[] = array( $id, 0 );
	}

	while ( $stack ) {
		list( $id, $depth ) = array_pop( $stack );

		if ( isset( $visited[ $id ] ) || empty( $map[ $id ] ) ) {
			continue; // No children — no level.
		}
		$visited[ $id ] = true;

		$label = sprintf(
			/* translators: 1: term name, 2: number of child terms. */
			__( '%1$s (children: %2$d)', 'termpilot' ),
			$terms[ $id ]->name,
			count( $map[ $id ] )
		);

		printf(
			'<option value="%s"%s>%s</option>',
			esc_attr( $id ),
			selected( $selected, $id, false ),
			esc_html( str_repeat( '— ', $depth ) . $label )
		);

		foreach ( array_reverse( $map[ $id ] ) as $child ) {
			$stack[] = array( $child, $depth + 1 );
		}
	}
}

/**
 * Breadcrumbs "Top level › Parent › …" down to the current level.
 *
 * @param string             $taxonomy  Taxonomy.
 * @param int                $parent_id Current parent.
 * @param array<int, object> $terms     Terms of the taxonomy.
 *
 * @return void
 */
function termpilot_render_breadcrumbs( $taxonomy, $parent_id, array $terms ) {
	$chain = array();
	$guard = 0;
	$id    = $parent_id;

	while ( $id > 0 && isset( $terms[ $id ] ) && $guard++ < 50 ) {
		array_unshift( $chain, $terms[ $id ] );
		$id = $terms[ $id ]->parent;
	}

	echo '<p class="termpilot-crumbs">';

	if ( $parent_id > 0 ) {
		echo '<a href="' . esc_url( termpilot_page_url( $taxonomy ) ) . '">' . esc_html__( 'Top level', 'termpilot' ) . '</a>';
	} else {
		echo '<strong>' . esc_html__( 'Top level', 'termpilot' ) . '</strong>';
	}

	foreach ( $chain as $term ) {
		echo ' <span aria-hidden="true">›</span> ';
		if ( (int) $term->id === (int) $parent_id ) {
			echo '<strong>' . esc_html( $term->name ) . '</strong>';
		} else {
			echo '<a href="' . esc_url( termpilot_page_url( $taxonomy, $term->id ) ) . '">' . esc_html( $term->name ) . '</a>';
		}
	}

	echo '</p>';
}

/**
 * Editor of one level.
 *
 * @param string $taxonomy  Taxonomy.
 * @param int    $parent_id Parent (0 — top level).
 * @param int    $highlight Term to highlight (came from the term list).
 *
 * @return void
 */
function termpilot_render_editor( $taxonomy, $parent_id, $highlight ) {
	if ( ! termpilot_user_can( $taxonomy ) ) {
		echo '<p class="description">' . esc_html__( 'You are not allowed to change this taxonomy.', 'termpilot' ) . '</p>';
		return;
	}

	// Taxonomy just enabled and has no positions yet — number it, keeping the current (alphabetical) order.
	if ( termpilot_needs_numbering( $taxonomy ) ) {
		termpilot_renumber( $taxonomy );
	}

	$terms = termpilot_load_terms( $taxonomy );
	$map   = termpilot_children_map( $terms );
	$tax   = get_taxonomy( $taxonomy );

	if ( $parent_id > 0 && ! isset( $terms[ $parent_id ] ) ) {
		$parent_id = 0;
	}

	$ids = isset( $map[ $parent_id ] ) ? $map[ $parent_id ] : array();
	?>
	<div class="termpilot" id="termpilot">
		<?php
		if ( $tax->hierarchical ) {
			termpilot_render_breadcrumbs( $taxonomy, $parent_id, $terms );
		}

		if ( ! $ids ) {
			echo '<p class="description">' . esc_html__( 'There are no terms on this level.', 'termpilot' ) . '</p></div>';
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="js-termpilot-form">
			<input type="hidden" name="action" value="termpilot_save">
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>">
			<input type="hidden" name="parent" value="<?php echo esc_attr( $parent_id ); ?>">
			<?php // The script fills this field ("12,7,33") before submitting. Without JS the position fields are saved. ?>
			<input type="hidden" name="termpilot_order" value="" class="js-termpilot-order" disabled>
			<?php wp_nonce_field( 'termpilot_save_' . $taxonomy . '_' . $parent_id, 'termpilot_nonce' ); ?>

			<div class="termpilot-toolbar">
				<span class="termpilot-counter">
					<?php
					/* translators: %s: number of terms on the level. */
					echo wp_kses( sprintf( __( 'Terms on this level: %s', 'termpilot' ), '<strong>' . (int) count( $ids ) . '</strong>' ), array( 'strong' => array() ) );
					?>
				</span>
				<button type="button" class="button js-termpilot-alpha"><?php esc_html_e( 'Sort A–Z', 'termpilot' ); ?></button>
				<button type="button" class="button js-termpilot-reset"><?php esc_html_e( 'Undo changes', 'termpilot' ); ?></button>
				<button type="submit" class="button button-primary termpilot-save"><?php esc_html_e( 'Save order', 'termpilot' ); ?></button>
			</div>

			<p class="description"><?php esc_html_e( 'Drag a row by ⋮⋮, move it with ↑ ↓, or type its position. Child terms move together with their parent.', 'termpilot' ); ?></p>

			<table class="widefat striped termpilot-table">
				<thead>
					<tr>
						<th scope="col" class="termpilot-col-drag"><span class="screen-reader-text"><?php esc_html_e( 'Drag', 'termpilot' ); ?></span></th>
						<th scope="col" class="termpilot-col-pos"><?php esc_html_e( 'No.', 'termpilot' ); ?></th>
						<th scope="col" class="termpilot-col-move"><span class="screen-reader-text"><?php esc_html_e( 'Move', 'termpilot' ); ?></span></th>
						<th scope="col"><?php esc_html_e( 'Name', 'termpilot' ); ?></th>
						<th scope="col" class="termpilot-col-slug"><?php esc_html_e( 'Slug', 'termpilot' ); ?></th>
						<th scope="col" class="termpilot-col-count"><?php esc_html_e( 'Count', 'termpilot' ); ?></th>
						<?php if ( $tax->hierarchical ) : ?>
							<th scope="col" class="termpilot-col-sub"><?php esc_html_e( 'Children', 'termpilot' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody class="js-termpilot-list">
					<?php
					foreach ( $ids as $index => $id ) {
						$children = isset( $map[ $id ] ) ? count( $map[ $id ] ) : 0;
						termpilot_render_row( $taxonomy, $terms[ $id ], $index + 1, $children, $tax->hierarchical, $id === $highlight );
					}
					?>
				</tbody>
			</table>

			<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save order', 'termpilot' ); ?></button></p>
		</form>
	</div>
	<?php
}

/**
 * A term row.
 *
 * @param string $taxonomy     Taxonomy.
 * @param object $term         Term from termpilot_load_terms().
 * @param int    $position     Position on the level.
 * @param int    $children     Number of child terms.
 * @param bool   $hierarchical Whether the taxonomy is hierarchical.
 * @param bool   $highlight    Highlight the row.
 *
 * @return void
 */
function termpilot_render_row( $taxonomy, $term, $position, $children, $hierarchical, $highlight ) {
	$id    = (int) $term->id;
	$name  = $term->name;
	$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
	$edit  = admin_url( 'term.php?taxonomy=' . rawurlencode( $taxonomy ) . '&tag_ID=' . $id );
	?>
	<tr class="termpilot-row<?php echo $highlight ? ' termpilot-row--highlight' : ''; ?>" data-id="<?php echo esc_attr( $id ); ?>" data-seq="<?php echo (int) $position; ?>" data-title="<?php echo esc_attr( $lower ); ?>">
		<td class="termpilot-col-drag"><span class="termpilot-handle js-termpilot-handle" title="<?php esc_attr_e( 'Drag', 'termpilot' ); ?>" aria-hidden="true">⋮⋮</span></td>
		<td class="termpilot-col-pos">
			<label class="screen-reader-text" for="termpilot-pos-<?php echo esc_attr( $id ); ?>">
				<?php
				/* translators: %s: term name. */
				echo esc_html( sprintf( __( 'Position of “%s”', 'termpilot' ), $name ) );
				?>
			</label>
			<input type="number" class="small-text termpilot-pos js-termpilot-pos" id="termpilot-pos-<?php echo esc_attr( $id ); ?>"
				name="termpilot_pos[<?php echo esc_attr( $id ); ?>]" min="1" step="1" value="<?php echo (int) $position; ?>">
		</td>
		<td class="termpilot-col-move">
			<?php /* translators: %s: term name. */ ?>
			<button type="button" class="button button-small termpilot-move js-termpilot-up" aria-label="<?php echo esc_attr( sprintf( __( 'Move up: %s', 'termpilot' ), $name ) ); ?>">↑</button>
			<?php /* translators: %s: term name. */ ?>
			<button type="button" class="button button-small termpilot-move js-termpilot-down" aria-label="<?php echo esc_attr( sprintf( __( 'Move down: %s', 'termpilot' ), $name ) ); ?>">↓</button>
		</td>
		<td class="termpilot-col-title"><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $name ); ?></a></td>
		<td class="termpilot-col-slug"><code><?php echo esc_html( urldecode( $term->slug ) ); ?></code></td>
		<td class="termpilot-col-count"><?php echo (int) $term->count; ?></td>
		<?php if ( $hierarchical ) : ?>
			<td class="termpilot-col-sub">
				<?php if ( $children > 0 ) : ?>
					<a href="<?php echo esc_url( termpilot_page_url( $taxonomy, $id ) ); ?>" class="js-termpilot-level">
						<?php
						/* translators: %d: number of child terms. */
						echo esc_html( sprintf( _n( 'Order %d child →', 'Order %d children →', $children, 'termpilot' ), $children ) );
						?>
					</a>
				<?php else : ?>
					<span class="termpilot-muted">—</span>
				<?php endif; ?>
			</td>
		<?php endif; ?>
	</tr>
	<?php
}

/**
 * Stop with an error message.
 *
 * @param string $message Message.
 * @param int    $status  HTTP status.
 *
 * @return void
 */
function termpilot_die( $message, $status ) {
	wp_die(
		esc_html( $message ),
		'',
		array(
			'response'  => (int) $status,
			'back_link' => true,
		)
	);
}

/**
 * Save the order of a level (admin-post.php?action=termpilot_save).
 *
 * @return void
 */
function termpilot_handle_save() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked below; it depends on the taxonomy and level.
	$taxonomy  = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
	$parent_id = isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0;
	// phpcs:enable

	// The nonce is bound to the taxonomy and level: a form for one level cannot be replayed on another.
	check_admin_referer( 'termpilot_save_' . $taxonomy . '_' . $parent_id, 'termpilot_nonce' );

	if ( ! termpilot_is_enabled( $taxonomy ) ) {
		termpilot_die( __( 'Manual order is not enabled for this taxonomy.', 'termpilot' ), 400 );
	}

	if ( ! current_user_can( 'manage_categories' ) || ! termpilot_user_can( $taxonomy ) ) {
		termpilot_die( __( 'Sorry, you are not allowed to do that.', 'termpilot' ), 403 );
	}

	termpilot_renumber( $taxonomy, array( $parent_id => termpilot_submitted_order() ) );

	wp_safe_redirect( termpilot_page_url( $taxonomy, $parent_id, array( 'updated' => 1 ) ) );
	exit;
}

/**
 * Order from the submitted form: the termpilot_order field ("12,7,33") filled by the script,
 * or without JS the position fields (by position, ties in row order).
 *
 * @return int[]
 */
function termpilot_submitted_order() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked in termpilot_handle_save().
	if ( isset( $_POST['termpilot_order'] ) && is_string( $_POST['termpilot_order'] ) ) {
		$order = sanitize_text_field( wp_unslash( $_POST['termpilot_order'] ) );

		return '' === $order ? array() : array_values( array_filter( array_map( 'absint', explode( ',', $order ) ) ) );
	}

	$raw = isset( $_POST['termpilot_pos'] ) && is_array( $_POST['termpilot_pos'] )
		? wp_unslash( $_POST['termpilot_pos'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int below.
		: array();
	// phpcs:enable

	$items = array();
	$seq   = 0;

	foreach ( $raw as $id => $pos ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$pos     = is_scalar( $pos ) ? (int) $pos : 0;
			$items[] = array( $id, $pos > 0 ? $pos : PHP_INT_MAX, $seq++ );
		}
	}

	usort(
		$items,
		static function ( $a, $b ) {
			$by_position = $a[1] <=> $b[1];

			return 0 !== $by_position ? $by_position : $a[2] <=> $b[2];
		}
	);

	return array_column( $items, 0 );
}

/**
 * Settings: which taxonomies get manual order.
 *
 * @return void
 */
function termpilot_render_settings() {
	$enabled = termpilot_enabled_taxonomies();
	?>
	<div class="termpilot-section">
		<h2><?php esc_html_e( 'Settings', 'termpilot' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="termpilot_settings">
			<?php wp_nonce_field( 'termpilot_settings', 'termpilot_nonce' ); ?>
			<fieldset>
				<legend class="termpilot-legend"><?php esc_html_e( 'Manual order for taxonomies', 'termpilot' ); ?></legend>
				<?php foreach ( termpilot_candidate_taxonomies() as $name => $tax ) : ?>
					<label class="termpilot-check">
						<input type="checkbox" name="termpilot_taxonomies[]" value="<?php echo esc_attr( $name ); ?>"<?php checked( in_array( $name, $enabled, true ) ); ?>>
						<?php echo esc_html( $tax->labels->name ); ?> <code><?php echo esc_html( $name ); ?></code>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p class="description"><?php esc_html_e( 'A disabled taxonomy is sorted as without the plugin (by name). Its saved order is kept.', 'termpilot' ); ?></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Save settings', 'termpilot' ); ?></button></p>
		</form>
	</div>
	<?php
}

/**
 * Save the settings.
 *
 * @return void
 */
function termpilot_handle_settings() {
	check_admin_referer( 'termpilot_settings', 'termpilot_nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		termpilot_die( __( 'Sorry, you are not allowed to do that.', 'termpilot' ), 403 );
	}

	$raw        = isset( $_POST['termpilot_taxonomies'] ) && is_array( $_POST['termpilot_taxonomies'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['termpilot_taxonomies'] ) ) : array();
	$candidates = array_keys( termpilot_candidate_taxonomies() );
	$taxonomies = array_values( array_intersect( $raw, $candidates ) );

	update_option( TERMPILOT_OPTION, array( 'taxonomies' => $taxonomies ), true ); // Read on every page of the site.

	foreach ( $taxonomies as $name ) {
		termpilot_renumber( $name ); // Newly enabled ones get positions in their current order.
	}

	wp_cache_set_terms_last_changed();

	wp_safe_redirect( termpilot_page_url( '', 0, array( 'settings-saved' => 1 ) ) );
	exit;
}

/**
 * Import block — only if a term_order column from another plugin exists.
 *
 * @return void
 */
function termpilot_render_import() {
	if ( ! termpilot_term_order_column_exists() ) {
		return;
	}

	$rows = array();
	foreach ( termpilot_enabled_taxonomies() as $name ) {
		$rows[ $name ] = termpilot_old_order_count( $name );
	}

	$done = get_option( 'termpilot_imported' );
	?>
	<div class="termpilot-section">
		<h2><?php esc_html_e( 'Import from another plugin', 'termpilot' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Custom Taxonomy Order and Category Order and Taxonomy Terms Order keep their order in a term_order column of the terms table. TermPilot imported it automatically on activation. Importing again replaces the order set here.', 'termpilot' ); ?>
			<?php
			if ( is_array( $done ) && ! empty( $done['taxonomies'] ) ) {
				echo esc_html(
					sprintf(
						/* translators: 1: list of taxonomies, 2: date and time. */
						__( 'Imported: %1$s, %2$s.', 'termpilot' ),
						implode( ', ', $done['taxonomies'] ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $done['time'] )
					)
				);
			}
			?>
		</p>
		<table class="widefat striped termpilot-import">
			<thead><tr><th><?php esc_html_e( 'Taxonomy', 'termpilot' ); ?></th><th><?php esc_html_e( 'Terms ordered in term_order', 'termpilot' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $name => $count ) : ?>
				<tr>
					<td><?php echo esc_html( get_taxonomy( $name )->labels->name ); ?> <code><?php echo esc_html( $name ); ?></code></td>
					<td><?php echo (int) $count; ?></td>
					<td>
						<?php if ( $count > 0 ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="js-termpilot-import">
								<input type="hidden" name="action" value="termpilot_import">
								<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $name ); ?>">
								<?php wp_nonce_field( 'termpilot_import_' . $name, 'termpilot_nonce' ); ?>
								<button type="submit" class="button"><?php esc_html_e( 'Import again', 'termpilot' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Import again from the term_order column.
 *
 * @return void
 */
function termpilot_handle_import() {
	$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked right below.

	check_admin_referer( 'termpilot_import_' . $taxonomy, 'termpilot_nonce' );

	if ( ! current_user_can( 'manage_options' ) || ! termpilot_is_enabled( $taxonomy ) ) {
		termpilot_die( __( 'Sorry, you are not allowed to do that.', 'termpilot' ), 403 );
	}

	$changed = termpilot_import_term_order( $taxonomy );

	wp_safe_redirect( termpilot_page_url( $taxonomy, 0, array( 'imported' => (int) $changed ) ) );
	exit;
}
