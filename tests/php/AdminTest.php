<?php
namespace AnnualTargets\Tests;

use function AnnualTargets\create_landing_page;
use function AnnualTargets\get_landing_page;
use function AnnualTargets\get_target;

use const AnnualTargets\MAX_GOAL;
use const AnnualTargets\META_GOAL;
use const AnnualTargets\META_TERM;
use const AnnualTargets\META_TYPE;
use const AnnualTargets\META_YEAR;
use const AnnualTargets\NONCE_NAME;
use const AnnualTargets\POST_TYPE;
use const AnnualTargets\TYPE_POSTS;
use const AnnualTargets\TYPE_TAXONOMY;
use const AnnualTargets\TYPE_WORDS;

final class AdminTest extends TestCase {

	/** Saves a target as the edit screen would. */
	private function submit( int $id, array $fields ): void {
		foreach ( $fields as $name => $value ) {
			$_POST[ "annual_targets_$name" ] = wp_slash( $value );
		}
		$_POST[ NONCE_NAME ] = wp_create_nonce( 'annual_targets_save_' . $id );
		wp_update_post( array( 'ID' => $id ) );
		$_POST = array();
	}

	/** Submits a taxonomy target and returns the ID of the term that was saved. */
	private function submit_term( int $id, string $name, string $taxonomy = 'post_tag' ): int {
		$this->submit(
			$id,
			array(
				'type'     => TYPE_TAXONOMY,
				'goal'     => '50',
				'year'     => '2028',
				'taxonomy' => $taxonomy,
				'term'     => $name,
			)
		);
		return (int) get_post_meta( $id, META_TERM, true );
	}

	private function saved_meta( int $id ): array {
		return array_map(
			static fn( $key ) => get_post_meta( $id, $key, true ),
			array( META_TYPE, META_GOAL, META_YEAR, META_TERM )
		);
	}

	private function meta_boxes( int $id ): string {
		$post = get_post( $id );
		set_current_screen( POST_TYPE );
		do_action( 'add_meta_boxes_' . POST_TYPE, $post );
		return $this->capture(
			static function () use ( $post ) {
				do_meta_boxes( POST_TYPE, 'normal', $post );
				do_meta_boxes( POST_TYPE, 'side', $post );
			}
		);
	}

	private function column( string $name, int $id ): string {
		return $this->capture( static fn() => do_action( 'manage_' . POST_TYPE . '_posts_custom_column', "annual_targets_$name", $id ) );
	}

	private function request_page( int $id, ?string $nonce = null ): string {
		$_GET     = array( 'target' => (string) $id );
		$_REQUEST = array( '_wpnonce' => $nonce ?? wp_create_nonce( 'annual_targets_create_page_' . $id ) );
		return $this->catch_exit( static fn() => do_action( 'admin_post_annual_targets_create_page' ) );
	}

	public function test_saving_a_taxonomy_target_creates_the_term_once(): void {
		$id      = $this->create_target( 0 );
		$term_id = $this->submit_term( $id, "Aaron's R&D \\o/" );

		$this->assertSame( "Aaron's R&amp;D \\o/", get_term( $term_id, 'post_tag' )->name );
		$this->assertSame( array( TYPE_TAXONOMY, '50', '2028', (string) $term_id ), $this->saved_meta( $id ) );
		$this->assertSame( $term_id, $this->submit_term( $id, "Aaron's R&D \\o/" ) );
		$this->assertSame( $term_id, $this->submit_term( $this->create_target( 0 ), "Aaron's R&D \\o/" ) );
	}

	public function test_goal_has_a_maximum(): void {
		$id = $this->create_target( 0 );
		foreach ( array( (string) MAX_GOAL, (string) ( MAX_GOAL + 1 ), (string) PHP_INT_MAX ) as $goal ) {
			$this->submit(
				$id,
				array(
					'type' => TYPE_WORDS,
					'goal' => $goal,
					'year' => '2028',
				)
			);
			$this->assertSame( '1000000000', get_post_meta( $id, META_GOAL, true ) );
		}
		$this->assertStringContainsString( 'max="1000000000"', $this->meta_boxes( $id ) );
	}

	public function test_changing_the_taxonomy_changes_the_term(): void {
		$id  = $this->create_target( 0 );
		$tag = $this->submit_term( $id, 'Same' );
		$cat = $this->submit_term( $id, 'Same', 'category' );

		$this->assertSame( 'post_tag', get_term( $tag )->taxonomy );
		$this->assertSame( 'category', get_term( $cat )->taxonomy );
	}

	public function test_resaving_keeps_the_chosen_category_when_names_are_shared(): void {
		foreach ( array( 'One', 'Two' ) as $name ) {
			$parent  = wp_insert_term( $name, 'category' )['term_id'];
			$notes[] = wp_insert_term( 'Notes', 'category', array( 'parent' => $parent ) )['term_id'];
		}
		foreach ( $notes as $term_id ) {
			$this->assertSame( $term_id, $this->submit_term( $this->create_target( $term_id ), 'Notes', 'category' ) );
		}
	}

	public function test_saving_other_types_forgets_the_term(): void {
		foreach ( array( TYPE_POSTS, TYPE_WORDS ) as $type ) {
			$id = $this->create_target( $this->create_tag( $type ) );
			$this->submit(
				$id,
				array(
					'type' => $type,
					'goal' => '5000',
					'year' => '2027',
					'term' => 'ignored',
				)
			);
			$this->assertSame( array( $type, '5000', '2027', '' ), $this->saved_meta( $id ) );
			$this->assertSame( $type, get_target( $id )['type'] );
		}
		$this->assertNull( term_exists( 'ignored' ) );
	}

	public function test_invalid_fields_leave_the_target_incomplete(): void {
		$id = $this->create_target( $this->create_tag() );
		$this->submit(
			$id,
			array(
				'type' => 'nonsense',
				'goal' => '-5',
				'year' => '27',
			)
		);
		$this->assertSame( array( '', '0', '0', '' ), $this->saved_meta( $id ) );
		$this->assertSame( 0, $this->submit_term( $id, ' ' ) );
		$this->assertSame( 0, $this->submit_term( $id, 'Aside', 'post_format' ) );
	}

	public function test_term_that_cannot_be_created_is_not_saved(): void {
		$id = $this->create_target( 0 );

		add_filter( 'pre_insert_term', $fail = static fn() => new \WP_Error( 'no' ) );
		$this->assertSame( 0, $this->submit_term( $id, 'new' ) );
		remove_filter( 'pre_insert_term', $fail );

		add_filter( 'user_has_cap', $deny = static fn( $caps ) => array( 'manage_categories' => false ) + $caps );
		$this->assertSame( 0, $this->submit_term( $id, 'new' ) );
		remove_filter( 'user_has_cap', $deny );
		$this->assertNull( term_exists( 'new' ) );
	}

	public function test_saves_without_the_form_or_permission_change_nothing(): void {
		$id     = $this->create_target( $this->create_tag() );
		$before = $this->saved_meta( $id );

		wp_update_post( array( 'ID' => $id ) );
		$this->assertSame( $before, $this->saved_meta( $id ) );

		$this->log_in_as( 'author' );
		$this->submit( $id, array( 'goal' => '1' ) );
		$this->assertSame( $before, $this->saved_meta( $id ) );
	}

	public function test_script_is_only_added_to_the_target_edit_screen(): void {
		foreach ( array( 'dashboard' => false, 'post' => false, 'edit-' . POST_TYPE => false, POST_TYPE => true ) as $screen => $expected ) {
			set_current_screen( $screen );
			do_action( 'admin_enqueue_scripts', '' );
			$this->assertSame( $expected, wp_script_is( 'annual-targets-admin' ), $screen );
		}
	}

	public function test_meta_boxes_for_a_new_target(): void {
		$html = $this->meta_boxes( $this->create_target( 0, array( META_TYPE => '', META_GOAL => 0, META_YEAR => 0 ), array( 'post_status' => 'draft' ) ) );

		$this->assertMatchesRegularExpression( '#name="annual_targets_goal"[^>]* value=""#', $html );
		$this->assertMatchesRegularExpression( '#name="annual_targets_year"[^>]* value="' . wp_date( 'Y' ) . '"#', $html );
		$this->assertStringContainsString( '<option value="category" >', $html );
		$this->assertStringNotContainsString( 'post_format', $html );
		$this->assertStringContainsString( 'to start tracking it', $html );
		$this->assertStringNotContainsString( 'Create landing page', $html );
	}

	/** Gets the IDs of the meta boxes on the screen for adding a post, set up as WordPress does. */
	private function add_screen_boxes( string $post_type ): array {
		global $wp_meta_boxes;
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		$wp_meta_boxes = array();
		set_current_screen( $post_type );
		register_and_do_post_meta_boxes( get_default_post_to_edit( $post_type, true ) );

		// Removed boxes are left behind as false.
		$boxes         = array_filter( array_merge( ...array_values( $wp_meta_boxes[ $post_type ]['normal'] ) ) );
		$wp_meta_boxes = array();
		return array_keys( $boxes );
	}

	public function test_add_target_screen_has_no_discussion_box(): void {
		$this->assertContains( 'commentstatusdiv', $this->add_screen_boxes( 'post' ) );

		$boxes = $this->add_screen_boxes( POST_TYPE );
		$this->assertContains( 'annual-targets-settings', $boxes );
		$this->assertNotContains( 'commentstatusdiv', $boxes );

		add_post_type_support( POST_TYPE, 'comments' );
		try {
			$this->assertNotContains( 'commentstatusdiv', $this->add_screen_boxes( POST_TYPE ) );
		} finally {
			remove_post_type_support( POST_TYPE, 'comments' );
		}
	}

	public function test_meta_boxes_for_a_published_target(): void {
		$id   = $this->create_target( $this->create_tag() );
		$html = $this->meta_boxes( $id );

		$this->assertMatchesRegularExpression( '#name="annual_targets_goal"[^>]* value="100"#', $html );
		$this->assertMatchesRegularExpression( '#name="annual_targets_year"[^>]* value="2027"#', $html );
		$this->assertMatchesRegularExpression( '#<option value="taxonomy"\s+selected#', $html );
		$this->assertMatchesRegularExpression( '#<option value="post_tag"\s+selected#', $html );
		$this->assertMatchesRegularExpression( '#name="annual_targets_term"[^>]* value="shipped"#', $html );
		$this->assertStringContainsString( '0/100 posts for 2027', $html );
		$this->assertStringContainsString( 'Create landing page', $html );

		create_landing_page( get_target( $id ) );
		$html = $this->meta_boxes( $id );
		$this->assertStringNotContainsString( 'Create landing page', $html );
		$this->assertStringContainsString( 'Ship 100 things</a> (Draft)', $html );
	}

	public function test_create_page_button_opens_the_editor_and_never_makes_a_second_page(): void {
		$id       = $this->create_target( $this->create_tag() );
		$location = $this->request_page( $id );
		$page     = get_landing_page( $id );

		$this->assertSame( admin_url( "post.php?post={$page->ID}&action=edit" ), $location );
		$this->assertSame( $location, $this->request_page( $id ) );
	}

	public function test_create_page_refusals(): void {
		$tag_id     = $this->create_tag();
		$id         = $this->create_target( $tag_id );
		$incomplete = $this->create_target( 0 );

		$this->assertStringContainsString( 'expired', $this->request_page( $id, 'bad' ) );
		$this->assertStringContainsString( 'not ready', $this->request_page( $incomplete ) );

		add_filter( 'wp_insert_post_empty_content', '__return_true' );
		$message = $this->request_page( $id );
		remove_filter( 'wp_insert_post_empty_content', '__return_true' );
		$this->assertStringContainsString( 'could not be created', $message );

		$this->log_in_as( 'author' );
		$this->assertStringContainsString( 'not allowed', $this->request_page( $id ) );
		$this->assertNull( get_landing_page( $id ) );
	}

	public function test_list_columns(): void {
		$columns = apply_filters( 'manage_' . POST_TYPE . '_posts_columns', array( 'title' => 'Title', 'date' => 'Date' ) );
		$this->assertSame(
			array( 'title', 'annual_targets_progress', 'annual_targets_counts', 'annual_targets_page' ),
			array_keys( $columns )
		);

		$id = $this->create_target( $this->create_tag() );
		$this->assertSame( '0/100 posts for 2027 have been published', $this->column( 'progress', $id ) );
		$this->assertSame(
			'Tag: <a href="' . esc_url( admin_url( 'edit.php?taxonomy=post_tag&term=shipped' ) ) . '">shipped</a>',
			$this->column( 'counts', $id )
		);
		$this->assertSame( 'Total posts', $this->column( 'counts', $this->create_target( 0, array( META_TYPE => TYPE_POSTS ) ) ) );
		$this->assertSame( 'Words published', $this->column( 'counts', $this->create_target( 0, array( META_TYPE => TYPE_WORDS ) ) ) );
		$this->assertSame( '&#8212;', $this->column( 'page', $id ) );
		$this->assertSame( '&#8212;', $this->column( 'progress', $this->create_target( 0 ) ) );

		$page_id = create_landing_page( get_target( $id ) );
		wp_publish_post( $page_id );
		$this->assertStringEndsWith( '>Ship 100 things</a>', $this->column( 'page', $id ) );
		$this->assertStringContainsString( 'action=edit', $this->column( 'page', $id ) );

		// People who cannot edit the page get a link to view it.
		$this->log_in_as( 'author' );
		$this->assertStringContainsString( esc_url( get_permalink( $page_id ) ), $this->column( 'page', $id ) );
	}
}
