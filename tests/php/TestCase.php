<?php
/**
 * Base class for tests that use WordPress.
 *
 * @package AnnualTargets
 */

namespace AnnualTargets\Tests;

use RuntimeException;

use const AnnualTargets\META_GOAL;
use const AnnualTargets\META_TERM;
use const AnnualTargets\META_TYPE;
use const AnnualTargets\META_YEAR;
use const AnnualTargets\POST_TYPE;
use const AnnualTargets\TYPE_TAXONOMY;

abstract class TestCase extends \PHPUnit\Framework\TestCase {

	/** Each test runs in a transaction, as an administrator. */
	protected function setUp(): void {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		wp_cache_flush();
		wp_set_current_user( 1 );
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['post'] );
	}

	protected function create_tag( string $name = 'shipped' ): int {
		return wp_insert_term( $name, 'post_tag' )['term_id'];
	}

	/** Creates a target, for 100 posts with a tag in 2027 unless told otherwise. */
	protected function create_target( int $tag_id, array $meta = array(), array $post = array() ): int {
		return wp_insert_post(
			$post + array(
				'post_type'   => POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Ship 100 things',
				'meta_input'  => $meta + array(
					META_GOAL => 100,
					META_YEAR => 2027,
					META_TYPE => TYPE_TAXONOMY,
					META_TERM => $tag_id,
				),
			)
		);
	}

	/**
	 * Creates a published post. The status is set directly, because WordPress would schedule posts
	 * dated in the future, and these tests need to give the same result in any year.
	 */
	protected function create_post( string $title, string $date, ?int $tag_id, string $status = 'publish', string $content = 'Some words here' ): int {
		global $wpdb;
		$id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'draft',
			)
		);
		if ( $tag_id ) {
			wp_set_post_terms( $id, array( $tag_id ) );
		}
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_status'   => $status,
				'post_date'     => $date,
				'post_date_gmt' => $date,
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );
		return $id;
	}

	protected function log_in_as( string $role ): void {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => $role,
					'user_pass'  => 'password',
					'user_email' => $role . '@example.org',
					'role'       => $role,
				)
			)
		);
	}

	/** Runs code that ends by redirecting or dying, and returns the location or message. */
	protected function catch_exit( callable $callback ): string {
		$redirect = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		$die      = static function () {
			return static function ( $message ) {
				throw new RuntimeException( $message );
			};
		};
		add_filter( 'wp_redirect', $redirect );
		add_filter( 'wp_die_handler', $die );
		try {
			$callback();
		} catch ( RuntimeException $exception ) {
			return $exception->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			remove_filter( 'wp_die_handler', $die );
		}
		$this->fail( 'Expected a redirect or wp_die().' );
	}

	protected function capture( callable $callback ): string {
		ob_start();
		$callback();
		return ob_get_clean();
	}
}
