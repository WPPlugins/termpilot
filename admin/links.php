<?php
/**
 * Links to the Term Order screen from term screens, and a warning while a conflicting
 * ordering plugin is still active.
 *
 * @package TermPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'termpilot_register_term_screen_hooks' );
add_action( 'admin_notices', 'termpilot_conflict_global_notice' );

/**
 * Hooks for the screens of enabled taxonomies.
 *
 * @return void
 */
function termpilot_register_term_screen_hooks() {
	foreach ( termpilot_enabled_taxonomies() as $taxonomy ) {
		add_action( $taxonomy . '_pre_add_form', 'termpilot_term_screen_link' );
		add_filter( $taxonomy . '_row_actions', 'termpilot_row_action', 10, 2 );
	}
}

/**
 * Above the "Add New" term form: where the order is set.
 *
 * @param string $taxonomy Taxonomy.
 *
 * @return void
 */
function termpilot_term_screen_link( $taxonomy ) {
	if ( ! termpilot_user_can( $taxonomy ) ) {
		return;
	}
	?>
	<div class="notice notice-info inline termpilot-inline-notice">
		<p>
			<?php
			printf(
				wp_kses(
					/* translators: %s: link to the Term Order screen. */
					__( 'The display order is set manually on the %s screen. A new term is added last among its siblings.', 'termpilot' ),
					array( 'a' => array( 'href' => array() ) )
				),
				'<a href="' . esc_url( termpilot_page_url( $taxonomy ) ) . '">' . esc_html__( 'Posts → Term Order', 'termpilot' ) . '</a>'
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * "Order" row action: opens the term's level and highlights it.
 *
 * @param string[] $actions Row actions.
 * @param WP_Term  $term    Term.
 *
 * @return string[]
 */
function termpilot_row_action( $actions, $term ) {
	if ( $term instanceof WP_Term && termpilot_user_can( $term->taxonomy ) ) {
		$actions['termpilot'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( termpilot_page_url( $term->taxonomy, (int) $term->parent, array( 'highlight' => (int) $term->term_id ) ) ),
			esc_html__( 'Order', 'termpilot' )
		);
	}

	return $actions;
}

/**
 * Warning about conflicting ordering plugins.
 *
 * @return void
 */
function termpilot_conflict_notice() {
	$plugins = termpilot_conflicting_plugins();

	if ( ! $plugins ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p>
			<strong>
				<?php
				/* translators: %s: plugin name(s). */
				echo esc_html( sprintf( __( 'Please deactivate %s.', 'termpilot' ), implode( ', ', $plugins ) ) );
				?>
			</strong>
			<?php esc_html_e( 'It reorders terms on its own and overrides the order set in TermPilot. Its order has already been imported, and deactivating it does not delete its data.', 'termpilot' ); ?>
			<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Plugins', 'termpilot' ); ?></a>
		</p>
	</div>
	<?php
}

/**
 * The warning on the Plugins screen and on term screens.
 *
 * @return void
 */
function termpilot_conflict_global_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( $screen && in_array( $screen->base, array( 'plugins', 'edit-tags', 'term' ), true ) ) {
		termpilot_conflict_notice();
	}
}
