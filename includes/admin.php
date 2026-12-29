<?php
/**
 * Admin screens for creating targets and checking on them.
 *
 * @package AnnualTargets
 */

namespace AnnualTargets;

// Not covered, because this runs while WordPress loads, before PHPUnit starts recording.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use WP_Post;

const NONCE_NAME = 'annual_targets_nonce';

/**
 * Sets up the meta boxes on the screens for adding and editing a target.
 */
function add_target_meta_boxes(): void {
	// WordPress adds the Discussion box if anything, such as another plugin, gives targets comment support.
	remove_meta_box( 'commentstatusdiv', POST_TYPE, 'normal' );

	add_meta_box(
		'annual-targets-settings',
		__( 'Goal', 'annual-targets' ),
		__NAMESPACE__ . '\render_settings_meta_box',
		POST_TYPE,
		'normal',
		'high'
	);
	add_meta_box(
		'annual-targets-progress',
		__( 'Progress', 'annual-targets' ),
		__NAMESPACE__ . '\render_progress_meta_box',
		POST_TYPE,
		'side'
	);
}

/**
 * Gets the taxonomies a target can use: those shown in the admin for posts.
 *
 * @return \WP_Taxonomy[] Taxonomies, keyed by name.
 */
function get_target_taxonomies(): array {
	return wp_filter_object_list( get_object_taxonomies( 'post', 'objects' ), array( 'show_ui' => true ) );
}

/**
 * Enqueues the script that shows the taxonomy fields when they are needed, and suggests terms.
 */
function enqueue_admin_script(): void {
	$screen = get_current_screen();
	if ( 'post' === $screen->base && POST_TYPE === $screen->post_type ) {
		wp_enqueue_script( 'annual-targets-admin', plugins_url( 'assets/admin.js', PLUGIN_FILE ), array( 'tags-suggest', 'wp-html-entities' ), VERSION, true );
	}
}

/**
 * Renders the fields that define a target.
 *
 * @param WP_Post $post Target being edited.
 */
function render_settings_meta_box( WP_Post $post ): void {
	$goal       = (int) get_post_meta( $post->ID, META_GOAL, true );
	$year       = (int) get_post_meta( $post->ID, META_YEAR, true );
	$type       = get_post_meta( $post->ID, META_TYPE, true );
	$term       = get_target_term( $post->ID );
	$taxonomies = get_target_taxonomies();
	$types      = array(
		TYPE_POSTS    => __( 'Total posts', 'annual-targets' ),
		TYPE_TAXONOMY => __( 'Posts in a taxonomy', 'annual-targets' ),
		TYPE_WORDS    => __( 'Words published', 'annual-targets' ),
	);

	wp_nonce_field( 'annual_targets_save_' . $post->ID, NONCE_NAME );
	?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="annual-targets-type"><?php esc_html_e( 'What to count', 'annual-targets' ); ?></label></th>
			<td>
				<select id="annual-targets-type" name="annual_targets_type">
					<?php foreach ( $types as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr class="annual-targets-taxonomy-field">
			<th scope="row"><label for="annual-targets-taxonomy"><?php esc_html_e( 'Taxonomy', 'annual-targets' ); ?></label></th>
			<td>
				<select id="annual-targets-taxonomy" name="annual_targets_taxonomy">
					<?php foreach ( $taxonomies as $taxonomy ) : ?>
						<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $term ? $term->taxonomy : 'post_tag', $taxonomy->name ); ?>><?php echo esc_html( $taxonomy->labels->singular_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr class="annual-targets-taxonomy-field">
			<th scope="row"><label for="annual-targets-term"><?php esc_html_e( 'Term', 'annual-targets' ); ?></label></th>
			<td>
				<input type="text" id="annual-targets-term" name="annual_targets_term" class="regular-text" autocomplete="off" aria-describedby="annual-targets-term-description" value="<?php echo esc_attr( $term ? $term->name : '' ); ?>">
				<p class="description" id="annual-targets-term-description"><?php esc_html_e( 'The name of the tag, category or other term that posts must have. If it does not exist yet, it will be created.', 'annual-targets' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="annual-targets-goal"><?php esc_html_e( 'Goal', 'annual-targets' ); ?></label></th>
			<td>
				<input type="number" id="annual-targets-goal" name="annual_targets_goal" min="1" max="<?php echo esc_attr( (string) MAX_GOAL ); ?>" required aria-describedby="annual-targets-goal-description" value="<?php echo esc_attr( $goal ? $goal : '' ); ?>">
				<p class="description" id="annual-targets-goal-description"><?php esc_html_e( 'The number of posts or words to publish.', 'annual-targets' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="annual-targets-year"><?php esc_html_e( 'Year', 'annual-targets' ); ?></label></th>
			<td><input type="number" id="annual-targets-year" name="annual_targets_year" min="1000" max="9999" required value="<?php echo esc_attr( $year ? $year : wp_date( 'Y' ) ); ?>"></td>
		</tr>
	</table>
	<?php
}

/**
 * Renders the current progress and the landing page link.
 *
 * @param WP_Post $post Target being edited.
 */
function render_progress_meta_box( WP_Post $post ): void {
	$target = get_target( $post->ID );
	if ( ! $target ) {
		printf( '<p>%s</p>', esc_html__( 'Fill in every field and publish this target to start tracking it.', 'annual-targets' ) );
		return;
	}

	printf( '<p>%s</p>', esc_html( get_progress_text( $target, get_progress( $target ) ) ) );

	if ( get_landing_page( $post->ID ) ) {
		echo '<p>';
		render_landing_page_link( $post->ID );
		echo '</p>';
	} elseif ( current_user_can( 'edit_pages' ) ) {
		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url(
				wp_nonce_url(
					admin_url( 'admin-post.php?action=annual_targets_create_page&target=' . $post->ID ),
					'annual_targets_create_page_' . $post->ID
				)
			),
			esc_html__( 'Create landing page', 'annual-targets' )
		);
	}
}

/**
 * Prints a link to a target's landing page: to edit it when allowed, otherwise to view it.
 *
 * @param int $target_id Target post ID.
 */
function render_landing_page_link( int $target_id ): void {
	$page = get_landing_page( $target_id );
	if ( ! $page ) {
		echo '&#8212;';
		return;
	}

	$edit_link = get_edit_post_link( $page );
	$status    = get_post_status_object( $page->post_status );

	printf(
		'<a href="%1$s">%2$s</a>%3$s',
		esc_url( $edit_link ? $edit_link : get_permalink( $page ) ),
		esc_html( '' === $page->post_title ? __( '(no title)', 'annual-targets' ) : $page->post_title ),
		'publish' === $page->post_status || ! $status ? '' : esc_html( ' (' . $status->label . ')' )
	);
}

/**
 * Saves the fields that define a target.
 *
 * Anything invalid is stored as empty, which leaves the target incomplete rather than wrong.
 * A goal that is too high is lowered to MAX_GOAL.
 *
 * @param int $post_id Target post ID.
 */
function save_target_settings( int $post_id ): void {
	// Quick Edit, autosaves and programmatic saves do not submit the fields.
	$nonce = isset( $_POST[ NONCE_NAME ] ) ? sanitize_key( $_POST[ NONCE_NAME ] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'annual_targets_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$type     = isset( $_POST['annual_targets_type'] ) ? sanitize_key( $_POST['annual_targets_type'] ) : '';
	$goal     = isset( $_POST['annual_targets_goal'] ) ? min( MAX_GOAL, max( 0, (int) $_POST['annual_targets_goal'] ) ) : 0;
	$year     = isset( $_POST['annual_targets_year'] ) ? (int) $_POST['annual_targets_year'] : 0;
	$taxonomy = isset( $_POST['annual_targets_taxonomy'] ) ? sanitize_key( $_POST['annual_targets_taxonomy'] ) : '';
	$name     = isset( $_POST['annual_targets_term'] ) ? sanitize_text_field( wp_unslash( $_POST['annual_targets_term'] ) ) : '';

	update_post_meta( $post_id, META_TYPE, in_array( $type, array( TYPE_POSTS, TYPE_TAXONOMY, TYPE_WORDS ), true ) ? $type : '' );
	update_post_meta( $post_id, META_GOAL, $goal );
	update_post_meta( $post_id, META_YEAR, $year >= 1000 && $year <= 9999 ? $year : 0 );

	if ( TYPE_TAXONOMY !== $type ) {
		delete_post_meta( $post_id, META_TERM );
		return;
	}

	// Categories can share a name, so an unchanged field must keep the term it already has.
	$current = get_target_term( $post_id );
	if ( ! $current || $current->taxonomy !== $taxonomy || wp_specialchars_decode( $current->name, ENT_QUOTES ) !== $name ) {
		update_post_meta( $post_id, META_TERM, get_or_create_term( $name, $taxonomy ) );
	}
}

/**
 * Finds a term by name, creating it if needed and allowed.
 *
 * @param string $name     Unslashed term name.
 * @param string $taxonomy Taxonomy name.
 * @return int Term ID, or 0 if there is no such term and it could not be created.
 */
function get_or_create_term( string $name, string $taxonomy ): int {
	$taxonomies = get_target_taxonomies();
	if ( '' === $name || ! isset( $taxonomies[ $taxonomy ] ) ) {
		return 0;
	}

	// Both functions expect slashed names.
	$term = get_term_by( 'name', wp_slash( $name ), $taxonomy );
	if ( $term ) {
		return $term->term_id;
	}

	if ( ! current_user_can( $taxonomies[ $taxonomy ]->cap->edit_terms ) ) {
		return 0;
	}

	$created = wp_insert_term( wp_slash( $name ), $taxonomy );

	return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
}

/**
 * Handles the "Create landing page" button, then opens the page in the editor.
 */
function handle_create_landing_page(): void {
	$target_id = isset( $_GET['target'] ) ? absint( $_GET['target'] ) : 0;
	check_admin_referer( 'annual_targets_create_page_' . $target_id );

	if ( ! current_user_can( 'edit_post', $target_id ) || ! current_user_can( 'edit_pages' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to create a landing page for this target.', 'annual-targets' ), 403 );
	}

	$target = get_target( $target_id );
	if ( ! $target ) {
		wp_die( esc_html__( 'This target is not ready for a landing page.', 'annual-targets' ), 400 );
	}

	$page    = get_landing_page( $target_id );
	$page_id = $page ? $page->ID : create_landing_page( $target );
	if ( ! $page_id ) {
		wp_die( esc_html__( 'The landing page could not be created.', 'annual-targets' ), 500 );
	}

	wp_safe_redirect( get_edit_post_link( $page_id, 'raw' ) );
	// Not covered, because exiting would end the test run.
	exit; // @codeCoverageIgnore
}

/**
 * Adds columns to the list of targets.
 *
 * @param array<string, string> $columns Column labels, keyed by name.
 * @return array<string, string>
 */
function target_columns( array $columns ): array {
	unset( $columns['date'] );

	return $columns + array(
		'annual_targets_progress' => __( 'Progress', 'annual-targets' ),
		'annual_targets_counts'   => __( 'Counts', 'annual-targets' ),
		'annual_targets_page'     => __( 'Landing page', 'annual-targets' ),
	);
}

/**
 * Prints the contents of the columns added by target_columns().
 *
 * @param string $column  Column name.
 * @param int    $post_id Target post ID.
 */
function render_target_column( string $column, int $post_id ): void {
	if ( 'annual_targets_page' === $column ) {
		render_landing_page_link( $post_id );
		return;
	}

	$target = get_target( $post_id );
	if ( ! $target ) {
		echo '&#8212;';
	} elseif ( 'annual_targets_progress' === $column ) {
		echo esc_html( get_progress_text( $target, get_progress( $target ) ) );
	} elseif ( 'annual_targets_counts' === $column && $target['term'] ) {
		$term = $target['term'];
		printf(
			'%1$s: <a href="%2$s">%3$s</a>',
			esc_html( get_taxonomy( $term->taxonomy )->labels->singular_name ),
			esc_url( admin_url( "edit.php?taxonomy={$term->taxonomy}&term={$term->slug}" ) ),
			esc_html( $term->name )
		);
	} elseif ( 'annual_targets_counts' === $column ) {
		echo esc_html( TYPE_WORDS === $target['type'] ? __( 'Words published', 'annual-targets' ) : __( 'Total posts', 'annual-targets' ) );
	}
}
