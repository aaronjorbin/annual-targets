<?php
namespace AnnualTargets\Tests;

use WP_Block_Type_Registry;
use WP_REST_Request;

use function AnnualTargets\create_landing_page;
use function AnnualTargets\get_target;
use function AnnualTargets\register_blocks;

use const AnnualTargets\MAX_LISTED_POSTS;
use const AnnualTargets\META_GOAL;
use const AnnualTargets\META_TYPE;
use const AnnualTargets\META_YEAR;
use const AnnualTargets\TYPE_WORDS;

final class BlocksTest extends TestCase {

	private function render( string $block, array $attributes ): string {
		return do_blocks( get_comment_delimited_block_content( "annual-targets/$block", $attributes, '' ) );
	}

	private function titles( string $html ): array {
		preg_match_all( '#<li><a [^>]+>(.*?)</a>#', $html, $matches );
		return $matches[1];
	}

	public function test_blocks_are_registered_with_their_assets(): void {
		// Already registered on init, but that is before coverage is recorded.
		unregister_block_type( 'annual-targets/progress' );
		unregister_block_type( 'annual-targets/posts' );
		register_blocks();

		foreach ( array( 'progress', 'posts' ) as $name ) {
			$block = WP_Block_Type_Registry::get_instance()->get_registered( "annual-targets/$name" );
			$this->assertSame( array( 'annual-targets-editor' ), $block->editor_script_handles );
			$this->assertSame( array( 'annual-targets-blocks' ), $block->style_handles );
		}
		$this->assertTrue( wp_script_is( 'annual-targets-editor', 'registered' ) );
		$this->assertTrue( wp_style_is( 'annual-targets-blocks', 'registered' ) );
	}

	public function test_landing_page_shows_progress_and_posts(): void {
		$tag_id = $this->create_tag();
		$target = get_target( $this->create_target( $tag_id ) );
		$post   = $this->create_post( 'Shipped it', '2027-03-04 05:06:07', $tag_id );
		$html   = do_blocks( get_post( create_landing_page( $target ) )->post_content );

		$this->assertStringContainsString( '1/100 posts for 2027 have been published', $html );
		$this->assertMatchesRegularExpression( '#<p id="([^"]+)".*<progress aria-labelledby="\1" max="100" value="1">#', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( get_permalink( $post ) ) . '">Shipped it</a>', $html );
		$this->assertStringContainsString( '<time datetime="2027-03-04T05:06:07+00:00">March 4, 2027</time>', $html );
	}

	public function test_progress_bar_stops_at_the_goal_but_the_text_does_not(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id, array( META_GOAL => 2 ) );
		foreach ( range( 1, 3 ) as $day ) {
			$this->create_post( "Post $day", "2027-01-0$day 00:00:00", $tag_id );
		}
		$html = $this->render( 'progress', array( 'targetId' => $id ) );

		$this->assertStringContainsString( '3/2 posts', $html );
		$this->assertStringContainsString( 'max="2" value="2"', $html );
	}

	public function test_post_list_order_and_numbering(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id );
		$this->create_post( 'First', '2027-01-01 00:00:00', $tag_id );
		$this->create_post( 'Second', '2027-01-02 00:00:00', $tag_id );

		$newest = $this->render( 'posts', array( 'targetId' => $id ) );
		$this->assertSame( array( 'Second', 'First' ), $this->titles( $newest ) );
		$this->assertStringContainsString( '<ol reversed>', $newest );

		$oldest = $this->render(
			'posts',
			array(
				'targetId' => $id,
				'order'    => 'asc',
			)
		);
		$this->assertSame( array( 'First', 'Second' ), $this->titles( $oldest ) );
		$this->assertStringContainsString( '<ol>', $oldest );
	}

	public function test_post_list_is_limited_but_keeps_its_numbering(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id );
		foreach ( range( 1, MAX_LISTED_POSTS + 1 ) as $number ) {
			$this->create_post( "Post $number", gmdate( 'Y-m-d H:i:s', gmmktime( 0, $number, 0, 1, 1, 2027 ) ), $tag_id );
		}

		$newest = $this->render( 'posts', array( 'targetId' => $id ) );
		$titles = $this->titles( $newest );
		$this->assertCount( MAX_LISTED_POSTS, $titles );
		$this->assertSame( 'Post 501', $titles[0] );
		$this->assertStringContainsString( '<ol reversed start="501">', $newest );

		$oldest = $this->render(
			'posts',
			array(
				'targetId' => $id,
				'order'    => 'asc',
			)
		);
		$titles = $this->titles( $oldest );
		$this->assertCount( MAX_LISTED_POSTS, $titles );
		$this->assertSame( 'Post 1', $titles[0] );
		$this->assertStringContainsString( '<ol>', $oldest );
		$this->assertStringContainsString( '501/100 posts', $this->render( 'progress', array( 'targetId' => $id ) ) );
	}

	public function test_post_list_can_hide_dates(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id );
		$this->create_post( 'Post', '2027-01-01 00:00:00', $tag_id );
		$html = $this->render(
			'posts',
			array(
				'targetId' => $id,
				'showDate' => false,
			)
		);

		$this->assertStringNotContainsString( '<time', $html );
	}

	public function test_post_titles_are_safe_and_never_empty(): void {
		$tag_id = $this->create_tag();
		$id     = $this->create_target( $tag_id );
		$this->create_post( '', '2027-01-01 00:00:00', $tag_id );
		$this->create_post( '<em>Hi</em><script>x</script>', '2027-01-02 00:00:00', $tag_id );

		$html = $this->render( 'posts', array( 'targetId' => $id ) );
		$this->assertStringContainsString( '<em>Hi</em>', $html );
		$this->assertStringContainsString( '>(no title)</a>', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_word_target(): void {
		$id = $this->create_target( 0, array( META_TYPE => TYPE_WORDS ) );
		$this->create_post( 'Post', '2027-01-01 00:00:00', null );

		$this->assertStringContainsString( '3/100 words for 2027 have been published', $this->render( 'progress', array( 'targetId' => $id ) ) );
		$this->assertStringContainsString( '__words">3 words</span>', $this->render( 'posts', array( 'targetId' => $id ) ) );
	}

	public function test_post_list_without_posts(): void {
		$id = $this->create_target( $this->create_tag() );
		$this->assertStringContainsString( 'No posts have been published yet.', $this->render( 'posts', array( 'targetId' => $id ) ) );
	}

	public function test_blocks_without_a_target_render_nothing(): void {
		foreach ( array( array(), array( 'targetId' => 99999 ) ) as $attributes ) {
			$this->assertSame( '', $this->render( 'progress', $attributes ) );
			$this->assertSame( '', $this->render( 'posts', $attributes ) );
		}
	}

	public function test_rest_route_lists_complete_targets_latest_year_first(): void {
		$tag_id = $this->create_tag();
		$old    = $this->create_target( $tag_id, array( META_YEAR => 2026 ), array( 'post_title' => 'Ship &amp; tell' ) );
		$b      = $this->create_target( $tag_id, array(), array( 'post_title' => 'B' ) );
		$a      = $this->create_target( $tag_id, array(), array( 'post_title' => 'A' ) );
		$this->create_target( 0 );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/annual-targets/v1/targets' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'    => $a,
					'title' => 'A',
					'year'  => 2027,
				),
				array(
					'id'    => $b,
					'title' => 'B',
					'year'  => 2027,
				),
				array(
					'id'    => $old,
					'title' => 'Ship & tell',
					'year'  => 2026,
				),
			),
			$response->get_data()
		);
	}

	public function test_rest_route_is_only_for_people_who_can_edit(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/annual-targets/v1/targets' ) )->get_status() );
	}
}
