<?php
namespace AnnualTargets\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

use function AnnualTargets\get_pace_text;

use const AnnualTargets\MAX_GOAL;
use const AnnualTargets\META_GOAL;
use const AnnualTargets\META_YEAR;
use const AnnualTargets\TYPE_POSTS;
use const AnnualTargets\TYPE_WORDS;

final class DashboardTest extends TestCase {

	public static function paces(): array {
		$posts = TYPE_POSTS;
		$words = TYPE_WORDS;
		return array(
			// Type, goal, progress, today, expected.
			'example'           => array( $posts, 100, 60, '2027-08-14', 'You are 1 post behind pace. To hit this goal, you need to publish a post every 3.5 days left this year.' ),
			'first day'         => array( $posts, 100, 0, '2027-01-01', 'You are on pace. To hit this goal, you need to publish a post every 3.6 days left this year.' ),
			'whole days'        => array( $posts, 100, 95, '2027-12-22', 'You are 2 posts behind pace. To hit this goal, you need to publish a post every 2 days left this year.' ),
			'ahead'             => array( $posts, 100, 5, '2027-01-02', 'You are 5 posts ahead of pace. To hit this goal, you need to publish a post every 3.8 days left this year.' ),
			'every day'         => array( $posts, 100, 90, '2027-12-22', 'You are 7 posts behind pace. To hit this goal, you need to publish a post every day left this year.' ),
			'several a day'     => array( $posts, 100, 75, '2027-12-22', 'You are 22 posts behind pace. To hit this goal, you need to publish 2.5 posts every day left this year.' ),
			'just over one'     => array( $posts, 100, 89, '2027-12-22', 'You are 8 posts behind pace. To hit this goal, you need to publish 1.1 posts every day left this year.' ),
			'last day'          => array( $posts, 100, 97, '2027-12-31', 'You are 2 posts behind pace. To hit this goal, you need to publish 3 posts today.' ),
			'leap year'         => array( $posts, 366, 365, '2028-12-31', 'You are on pace. To hit this goal, you need to publish 1 post today.' ),
			'reached'           => array( $posts, 100, 100, '2027-06-01', 'You have reached this goal!' ),
			'exceeded'          => array( $posts, 100, 101, '2027-06-01', 'You have reached this goal!' ),
			'words'             => array( $words, 50000, 40001, '2027-12-22', 'You are 8,629 words behind pace. To hit this goal, you need to publish 1,000 words every day left this year.' ),
			'upcoming'          => array( $posts, 100, 0, '2026-12-22', 'To hit this goal, you will need to publish a post every 3.6 days in 2027.' ),
			'upcoming leap'     => array( $words, 3660, 0, '2026-12-22', 'To hit this goal, you will need to publish 10 words every day in 2028.' ),
		);
	}

	#[DataProvider( 'paces' )]
	public function test_pace( string $type, int $goal, int $progress, string $today, string $expected ): void {
		$target = array(
			'type' => $type,
			'goal' => $goal,
			'year' => str_contains( $expected, '2028' ) || str_starts_with( $today, '2028' ) ? 2028 : 2027,
		);
		$this->assertSame( $expected, get_pace_text( $target, $progress, new DateTimeImmutable( $today . ' 12:00' ) ) );
	}

	private function widget(): string {
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_meta_boxes'] = array();
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		do_action( 'wp_dashboard_setup' );
		return $this->capture( static fn() => do_meta_boxes( 'dashboard', 'normal', '' ) );
	}

	public function test_widget_shows_current_and_upcoming_targets(): void {
		$year = (int) wp_date( 'Y' );
		$tag  = $this->create_tag();
		$this->create_target( $tag, array( META_YEAR => $year + 1 ), array( 'post_title' => 'Next' ) );
		$this->create_target( $tag, array( META_YEAR => $year - 1 ), array( 'post_title' => 'Last' ) );
		$id = $this->create_target( $tag, array( META_YEAR => $year, META_GOAL => 2 ), array( 'post_title' => 'Now' ) );
		foreach ( range( 1, 3 ) as $day ) {
			$this->create_post( 'Post', "$year-01-0$day 00:00:00", $tag );
		}
		$html = $this->widget();

		$this->assertStringContainsString( '<h3><a href="' . esc_url( get_edit_post_link( $id ) ) . '">Now</a></h3>', $html );
		$this->assertStringContainsString( "3/2 posts for $year have been published", $html );
		$this->assertStringContainsString( 'max="2" value="2"', $html );
		$this->assertStringContainsString( 'You have reached this goal!', $html );
		$this->assertStringContainsString( 'you will need to publish', $html );
		$this->assertGreaterThan( strpos( $html, '>Now<' ), strpos( $html, '>Next<' ) );
		$this->assertStringNotContainsString( '>Last<', $html );
		$this->assertStringContainsString( 'Add Target', $html );
	}

	public function test_widget_survives_a_goal_stored_above_the_maximum(): void {
		$this->create_target(
			$this->create_tag(),
			array(
				META_YEAR => (int) wp_date( 'Y' ),
				META_GOAL => PHP_INT_MAX,
			)
		);
		$this->assertStringContainsString( '0/1,000,000,000 posts', $this->widget() );
	}

	public function test_pace_of_the_highest_goal(): void {
		$target = array(
			'type' => TYPE_WORDS,
			'goal' => MAX_GOAL,
			'year' => 2028,
		);
		$this->assertStringContainsString( 'behind pace', get_pace_text( $target, 0, new DateTimeImmutable( '2028-12-31 12:00' ) ) );
	}

	public function test_widget_without_targets(): void {
		$this->assertStringContainsString( 'There are no current targets.', $this->widget() );
	}

	public function test_widget_depends_on_what_the_user_can_do(): void {
		$this->create_target( $this->create_tag(), array( META_YEAR => (int) wp_date( 'Y' ) ) );

		$this->log_in_as( 'author' );
		$html = $this->widget();
		$this->assertStringContainsString( '<h3>Ship 100 things</h3>', $html );
		$this->assertStringNotContainsString( 'Add Target', $html );

		$this->log_in_as( 'subscriber' );
		$this->assertStringNotContainsString( 'Ship 100 things', $this->widget() );
	}
}
