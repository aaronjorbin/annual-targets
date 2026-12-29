<?php
namespace AnnualTargets\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

use function AnnualTargets\get_progress;
use function AnnualTargets\create_landing_page;
use function AnnualTargets\get_landing_page;
use function AnnualTargets\get_progress_text;
use function AnnualTargets\get_target;
use function AnnualTargets\get_target_posts;
use function AnnualTargets\register_target_post_type;

use const AnnualTargets\META_GOAL;
use const AnnualTargets\META_TERM;
use const AnnualTargets\META_TYPE;
use const AnnualTargets\META_YEAR;
use const AnnualTargets\POST_TYPE;
use const AnnualTargets\TYPE_POSTS;
use const AnnualTargets\TYPE_WORDS;

final class TargetsTest extends TestCase {

	public function test_post_type_is_managed_in_the_admin_but_not_public(): void {
		// Already registered on init, but that is before coverage is recorded.
		register_target_post_type();
		$type = get_post_type_object( POST_TYPE );

		$this->assertTrue( $type->show_ui );
		$this->assertFalse( $type->public );
		$this->assertFalse( $type->show_in_rest );
		$this->assertFalse( $type->randomable );
		$this->assertSame( 'edit_pages', $type->cap->edit_posts );
	}

	public function test_discussion_is_closed_on_targets_only(): void {
		$open   = array(
			'comment_status' => 'open',
			'ping_status'    => 'open',
		);
		$target = $this->create_target( $this->create_tag(), array(), $open );
		$post   = wp_insert_post( $open + array( 'post_title' => 'Post' ) );

		$this->assertFalse( post_type_supports( POST_TYPE, 'comments' ) );
		$this->assertFalse( post_type_supports( POST_TYPE, 'trackbacks' ) );
		$this->assertFalse( comments_open( $target ) );
		$this->assertFalse( pings_open( $target ) );
		$this->assertTrue( comments_open( $post ) );
		$this->assertTrue( pings_open( $post ) );
	}

	public function test_get_target(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id );
		$target = get_target( $id );

		$this->assertSame( $id, $target['id'] );
		$this->assertSame( 'Ship 100 things', $target['title'] );
		$this->assertSame( 100, $target['goal'] );
		$this->assertSame( 2027, $target['year'] );
		$this->assertSame( $tag_id, $target['term']->term_id );
	}

	public function test_untitled_target_gets_a_fallback_title(): void {
		$id = $this->create_target( $this->create_tag(), array(), array( 'post_title' => '' ) );
		$this->assertSame( '(no title)', get_target( $id )['title'] );
	}

	public static function incomplete_targets(): array {
		return array(
			'no goal'     => array( array( META_GOAL => 0 ), array() ),
			'no year'     => array( array( META_YEAR => 0 ), array() ),
			'no type'     => array( array( META_TYPE => '' ), array() ),
			'no tag'      => array( array( META_TERM => 0 ), array() ),
			'missing tag' => array( array( META_TERM => 99999 ), array() ),
			'draft'       => array( array(), array( 'post_status' => 'draft' ) ),
			'not target'  => array( array(), array( 'post_type' => 'post' ) ),
		);
	}

	#[DataProvider( 'incomplete_targets' )]
	public function test_incomplete_targets_are_not_available( array $meta, array $post ): void {
		$this->assertNull( get_target( $this->create_target( $this->create_tag(), $meta, $post ) ) );
	}

	public function test_no_id_does_not_fall_back_to_the_current_post(): void {
		$GLOBALS['post'] = get_post( $this->create_target( $this->create_tag() ) );
		$this->assertNull( get_target( 0 ) );
	}

	public function test_only_published_posts_with_the_tag_in_the_year_count(): void {
		$tag_id = $this->create_tag();
		$target = get_target( $this->create_target( $tag_id ) );
		$last   = $this->create_post( 'Last', '2027-12-31 23:59:59', $tag_id );
		$first  = $this->create_post( 'First', '2027-01-01 00:00:00', $tag_id );
		$this->create_post( 'Year before', '2026-12-31 23:59:59', $tag_id );
		$this->create_post( 'Year after', '2028-01-01 00:00:00', $tag_id );
		$this->create_post( 'No tag', '2027-06-01 00:00:00', null );
		$this->create_post( 'Other tag', '2027-06-01 00:00:00', $this->create_tag( 'other' ) );
		$this->create_post( 'Draft', '2027-06-01 00:00:00', $tag_id, 'draft' );
		$this->create_post( 'Private', '2027-06-01 00:00:00', $tag_id, 'private' );
		$this->create_post( 'Scheduled', '2027-06-01 00:00:00', $tag_id, 'future' );
		// Sticky posts are not added to the results.
		stick_post( $this->create_post( 'Sticky', '2026-06-01 00:00:00', $tag_id ) );

		$this->assertSame( 2, get_progress( $target ) );
		$this->assertSame( array( $last, $first ), wp_list_pluck( get_target_posts( $target ), 'ID' ) );
		$this->assertSame( array( $first, $last ), wp_list_pluck( get_target_posts( $target, 'asc' ), 'ID' ) );
	}

	public function test_total_posts_counts_every_published_post_in_the_year(): void {
		$target = get_target( $this->create_target( 0, array( META_TYPE => TYPE_POSTS ) ) );
		$this->create_post( 'Tagged', '2027-01-01 00:00:00', $this->create_tag() );
		$this->create_post( 'Untagged', '2027-01-02 00:00:00', null );
		$this->create_post( 'Draft', '2027-01-03 00:00:00', null, 'draft' );
		$this->create_post( 'Year before', '2026-01-01 00:00:00', null );

		$this->assertNull( $target['term'] );
		$this->assertSame( 2, get_progress( $target ) );
		$this->assertCount( 2, get_target_posts( $target ) );
	}

	public function test_a_category_includes_its_child_categories(): void {
		$parent = wp_insert_term( 'Projects', 'category' )['term_id'];
		$child  = wp_insert_term( 'Plugins', 'category', array( 'parent' => $parent ) )['term_id'];
		$target = get_target( $this->create_target( $parent ) );
		foreach ( array( $parent, $child ) as $category ) {
			wp_set_post_categories( $this->create_post( 'Post', '2027-01-01 00:00:00', null ), array( $category ) );
		}
		$this->create_post( 'Uncategorized', '2027-01-01 00:00:00', null );

		$this->assertSame( 2, get_progress( $target ) );
	}

	public function test_words_are_counted_across_published_posts_in_the_year(): void {
		$target = get_target( $this->create_target( 0, array( META_TYPE => TYPE_WORDS ) ) );
		$this->assertSame( 0, get_progress( $target ) );

		$id = $this->create_post( 'A', '2027-01-01 00:00:00', null, 'publish', "<!-- wp:paragraph -->\n<p>Three <b>short</b> words.</p>\n<!-- /wp:paragraph -->" );
		$this->create_post( 'B', '2027-01-02 00:00:00', null, 'publish', 'Two&nbsp;more' );
		$this->create_post( 'Draft', '2027-01-03 00:00:00', null, 'draft' );
		$this->create_post( 'Year before', '2026-01-01 00:00:00', null );
		$this->assertSame( 5, get_progress( $target ) );

		// Counts are cached, but editing a post updates them.
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => 'One',
				'post_status'  => 'draft',
			)
		);
		$this->assertSame( 2, get_progress( $target ) );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'publish' ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		$this->assertSame( 3, get_progress( $target ) );
	}

	public static function units(): array {
		return array(
			'posts' => array( TYPE_POSTS, 1 ),
			'words' => array( TYPE_WORDS, 3 ),
		);
	}

	#[DataProvider( 'units' )]
	public function test_totals_are_cached( string $type, int $each ): void {
		global $wpdb;
		$target = get_target( $this->create_target( 0, array( META_TYPE => $type ) ) );
		$this->create_post( 'A', '2027-01-01 00:00:00', null );
		$this->assertSame( $each, get_progress( $target ) );

		$queries = $wpdb->num_queries;
		$this->assertSame( $each, get_progress( $target ) );
		$this->assertSame( $queries, $wpdb->num_queries );
	}

	#[DataProvider( 'units' )]
	public function test_cached_totals_follow_changes_to_posts( string $type, int $each ): void {
		$target = get_target( $this->create_target( 0, array( META_TYPE => $type ) ) );
		$a      = $this->create_post( 'A', '2027-01-01 00:00:00', null );
		$b      = $this->create_post( 'B', '2027-01-02 00:00:00', null, 'draft' );
		$this->assertSame( $each, get_progress( $target ) );

		wp_publish_post( $b );
		$this->assertSame( 2 * $each, get_progress( $target ) );
		wp_trash_post( $a );
		$this->assertSame( $each, get_progress( $target ) );
		wp_delete_post( $b, true );
		$this->assertSame( 0, get_progress( $target ) );
	}

	public function test_cached_totals_follow_changes_to_terms(): void {
		$parent = wp_insert_term( 'Projects', 'category' )['term_id'];
		$child  = wp_insert_term( 'Plugins', 'category' )['term_id'];
		$target = get_target( $this->create_target( $parent ) );
		$post   = $this->create_post( 'Post', '2027-01-01 00:00:00', null );
		$this->assertSame( 0, get_progress( $target ) );

		wp_set_post_categories( $post, array( $child ) );
		$this->assertSame( 0, get_progress( $target ) );
		wp_update_term( $child, 'category', array( 'parent' => $parent ) );
		$this->assertSame( 1, get_progress( $target ) );
		wp_remove_object_terms( $post, $child, 'category' );
		$this->assertSame( 0, get_progress( $target ) );
	}

	public function test_targets_do_not_share_totals(): void {
		$tag_id = $this->create_tag();
		$this->create_post( 'Tagged', '2027-01-01 00:00:00', $tag_id );
		$this->create_post( 'Untagged', '2027-01-01 00:00:00', null );

		$this->assertSame( 1, get_progress( get_target( $this->create_target( $tag_id ) ) ) );
		$this->assertSame( 2, get_progress( get_target( $this->create_target( 0, array( META_TYPE => TYPE_POSTS ) ) ) ) );
		$this->assertSame( 6, get_progress( get_target( $this->create_target( 0, array( META_TYPE => TYPE_WORDS ) ) ) ) );
		$this->assertSame( 0, get_progress( get_target( $this->create_target( $tag_id, array( META_YEAR => 2026 ) ) ) ) );
	}

	public function test_lists_more_posts_than_the_reading_setting(): void {
		update_option( 'posts_per_page', 2 );
		$tag_id = $this->create_tag();
		$target = get_target( $this->create_target( $tag_id ) );
		foreach ( range( 1, 5 ) as $day ) {
			$this->create_post( "Post $day", "2027-01-0$day 00:00:00", $tag_id );
		}

		$this->assertSame( 5, get_progress( $target ) );
		$this->assertCount( 5, get_target_posts( $target ) );
	}

	public function test_progress_text(): void {
		$text = static fn( int $goal, int $count, string $type = TYPE_POSTS ) => get_progress_text(
			array(
				'type' => $type,
				'goal' => $goal,
				'year' => 2027,
			),
			$count
		);

		$this->assertSame( '42/100 posts for 2027 have been published', $text( 100, 42 ) );
		$this->assertSame( '1,001/1,000 posts for 2027 have been published', $text( 1000, 1001 ) );
		$this->assertSame( '0/1 post for 2027 has been published', $text( 1, 0 ) );
		$this->assertSame( '1,200/50,000 words for 2027 have been published', $text( 50000, 1200, TYPE_WORDS ) );
		$this->assertSame( '0/1 word for 2027 has been published', $text( 1, 0, TYPE_WORDS ) );
	}

	public function test_landing_page_is_a_draft_page_with_both_blocks(): void {
		$id = $this->create_target( $this->create_tag(), array(), array( 'post_title' => wp_slash( 'Ship \o/ "things"' ) ) );
		$this->assertNull( get_landing_page( $id ) );

		$page_id = create_landing_page( get_target( $id ) );
		$page    = get_landing_page( $id );
		$blocks  = array_values( array_filter( parse_blocks( $page->post_content ), static fn( $block ) => $block['blockName'] ) );

		$this->assertSame( $page_id, $page->ID );
		$this->assertSame( 'page', $page->post_type );
		$this->assertSame( 'draft', $page->post_status );
		$this->assertSame( 'Ship \o/ "things"', $page->post_title );
		$this->assertSame( array( 'annual-targets/progress', 'annual-targets/posts' ), array_column( $blocks, 'blockName' ) );
		$this->assertSame( array( array( 'targetId' => $id ), array( 'targetId' => $id ) ), array_column( $blocks, 'attrs' ) );

		wp_trash_post( $page_id );
		$this->assertNull( get_landing_page( $id ) );
	}
}
