<?php
/**
 * Targets: the data behind a goal, and the posts that count towards it.
 *
 * @package AnnualTargets
 */

namespace AnnualTargets;

// Not covered, because this runs while WordPress loads, before PHPUnit starts recording.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use WP_Post;
use WP_Query;
use WP_Term;

const POST_TYPE = 'annual_target';
const META_GOAL = '_annual_targets_goal';
const META_YEAR = '_annual_targets_year';
const META_TYPE = '_annual_targets_type';
const META_TERM = '_annual_targets_term_id';
const META_PAGE = '_annual_targets_page_id';

// Cached on posts, because counting the words of a year of posts on every view would be slow.
const META_WORDS = '_annual_targets_words';

// What a target counts.
const TYPE_POSTS    = 'posts';
const TYPE_TAXONOMY = 'taxonomy';
const TYPE_WORDS    = 'words';

/**
 * Registers the post type that stores targets.
 *
 * Targets have no front end or core REST route of their own: visitors only see
 * them through the blocks. Anyone who can manage pages can manage targets.
 */
function register_target_post_type(): void {
	register_post_type(
		POST_TYPE,
		array(
			'labels'          => array(
				'name'               => __( 'Annual Targets', 'annual-targets' ),
				'singular_name'      => __( 'Annual Target', 'annual-targets' ),
				'add_new'            => __( 'Add Target', 'annual-targets' ),
				'add_new_item'       => __( 'Add Target', 'annual-targets' ),
				'new_item'           => __( 'New Target', 'annual-targets' ),
				'edit_item'          => __( 'Edit Target', 'annual-targets' ),
				'all_items'          => __( 'All Targets', 'annual-targets' ),
				'search_items'       => __( 'Search Targets', 'annual-targets' ),
				'not_found'          => __( 'No targets found.', 'annual-targets' ),
				'not_found_in_trash' => __( 'No targets found in Trash.', 'annual-targets' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'menu_icon'       => 'dashicons-flag',
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			'supports'        => array( 'title' ),
		)
	);
}

/**
 * Gets a target that is ready to be shown.
 *
 * @param int $target_id Target post ID.
 * @return array{id: int, title: string, type: string, goal: int, year: int, term: ?WP_Term}|null
 *         Null when the target is not published, or is missing any of its settings.
 *         The term is only set for the taxonomy type.
 */
function get_target( int $target_id ): ?array {
	// get_post( 0 ) would return the current post.
	$post = $target_id ? get_post( $target_id ) : null;

	if ( ! $post || POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
		return null;
	}

	$type = get_post_meta( $post->ID, META_TYPE, true );
	$goal = (int) get_post_meta( $post->ID, META_GOAL, true );
	$year = (int) get_post_meta( $post->ID, META_YEAR, true );
	$term = TYPE_TAXONOMY === $type ? get_target_term( $post->ID ) : null;

	if ( ! $type || ! $goal || ! $year || ( TYPE_TAXONOMY === $type && ! $term ) ) {
		return null;
	}

	return array(
		'id'    => $post->ID,
		'title' => $post->post_title ? $post->post_title : __( '(no title)', 'annual-targets' ),
		'type'  => $type,
		'goal'  => $goal,
		'year'  => $year,
		'term'  => $term,
	);
}

/**
 * Gets every target that is ready to be shown, sorted by year and then title.
 *
 * @param string $year_order 'ASC' for the earliest year first, or 'DESC' for the latest.
 * @return array[] Targets from get_target().
 */
function get_targets( string $year_order = 'DESC' ): array {
	$posts = get_posts(
		array(
			'post_type'   => POST_TYPE,
			'post_status' => 'publish',
			'numberposts' => -1,
		)
	);

	return wp_list_sort(
		array_filter( array_map( __NAMESPACE__ . '\get_target', wp_list_pluck( $posts, 'ID' ) ) ),
		array(
			'year'  => $year_order,
			'title' => 'ASC',
		)
	);
}

/**
 * Gets the term chosen for a target.
 *
 * @param int $target_id Target post ID.
 * @return WP_Term|null Null when none is chosen, or it or its taxonomy no longer exists.
 */
function get_target_term( int $target_id ): ?WP_Term {
	$term_id = (int) get_post_meta( $target_id, META_TERM, true );
	$term    = $term_id ? get_term( $term_id ) : null;

	return $term instanceof WP_Term ? $term : null;
}

/**
 * Builds the query arguments matching the published posts that count towards a target.
 *
 * @param array $target Target from get_target().
 * @return array WP_Query arguments.
 */
function get_query_args( array $target ): array {
	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'year'                => $target['year'],
		'ignore_sticky_posts' => true,
	);

	if ( $target['term'] ) {
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- This is what the target counts.
			array(
				'taxonomy' => $target['term']->taxonomy,
				'terms'    => $target['term']->term_id,
			),
		);
	}

	return $args;
}

/**
 * Gets how much of a target has been published: a number of posts, or of words.
 *
 * @param array $target Target from get_target().
 */
function get_progress( array $target ): int {
	if ( TYPE_WORDS === $target['type'] ) {
		return array_sum( array_map( __NAMESPACE__ . '\get_word_count', get_target_posts( $target ) ) );
	}

	$query = new WP_Query(
		array(
			'posts_per_page' => 1,
			'fields'         => 'ids',
		) + get_query_args( $target )
	);

	return $query->found_posts;
}

/**
 * Counts the words in a post, the same way that the editor does.
 *
 * Like the editor, this counts characters instead in languages that do not separate words with spaces.
 *
 * @param WP_Post $post Post to count.
 */
function get_word_count( WP_Post $post ): int {
	$count = get_post_meta( $post->ID, META_WORDS, true );

	if ( '' === $count ) {
		$count = block_core_post_time_to_read_word_count( $post->post_content, wp_get_word_count_type() );
		update_post_meta( $post->ID, META_WORDS, $count );
	}

	return (int) $count;
}

/**
 * Clears a post's cached word count when it is saved.
 *
 * @param int $post_id Post ID.
 */
function forget_word_count( int $post_id ): void {
	delete_post_meta( $post_id, META_WORDS );
}

/**
 * Gets every published post that counts towards a target.
 *
 * @param array  $target Target from get_target().
 * @param string $order  'asc' for oldest first, anything else for newest first.
 * @return WP_Post[]
 */
function get_target_posts( array $target, string $order = 'desc' ): array {
	$direction = 'asc' === $order ? 'ASC' : 'DESC';
	$query     = new WP_Query(
		array(
			'posts_per_page'         => -1,
			'orderby'                => array(
				'date' => $direction,
				'ID'   => $direction,
			),
			'no_found_rows'          => true,
			// Post meta is only needed for its word counts.
			'update_post_meta_cache' => TYPE_WORDS === $target['type'],
		) + get_query_args( $target )
	);

	return $query->posts;
}

/**
 * Describes progress, for example "42/100 posts for 2027 have been published".
 *
 * @param array $target   Target from get_target().
 * @param int   $progress Progress from get_progress().
 */
function get_progress_text( array $target, int $progress ): string {
	if ( TYPE_WORDS === $target['type'] ) {
		/* translators: 1: Number of words published. 2: Number of words to publish. 3: Year. */
		$text = _n(
			'%1$s/%2$s word for %3$s has been published',
			'%1$s/%2$s words for %3$s have been published',
			$target['goal'],
			'annual-targets'
		);
	} else {
		/* translators: 1: Number of posts published. 2: Number of posts to publish. 3: Year. */
		$text = _n(
			'%1$s/%2$s post for %3$s has been published',
			'%1$s/%2$s posts for %3$s have been published',
			$target['goal'],
			'annual-targets'
		);
	}

	return sprintf( $text, number_format_i18n( $progress ), number_format_i18n( $target['goal'] ), $target['year'] );
}

/**
 * Gets the landing page created for a target.
 *
 * @param int $target_id Target post ID.
 * @return WP_Post|null Null when there is no page, or it is in the Trash.
 */
function get_landing_page( int $target_id ): ?WP_Post {
	$page_id = (int) get_post_meta( $target_id, META_PAGE, true );
	$page    = $page_id ? get_post( $page_id ) : null;

	return $page && 'trash' !== $page->post_status ? $page : null;
}

/**
 * Creates a draft page containing both blocks for a target.
 *
 * @param array $target Target from get_target().
 * @return int Page ID, or 0 on failure.
 */
function create_landing_page( array $target ): int {
	$attributes = array( 'targetId' => $target['id'] );
	$page_id    = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $target['title'],
				'post_content' => get_comment_delimited_block_content( 'annual-targets/progress', $attributes, '' )
					. "\n\n"
					. get_comment_delimited_block_content( 'annual-targets/posts', $attributes, '' ),
			)
		)
	);

	if ( $page_id ) {
		update_post_meta( $target['id'], META_PAGE, $page_id );
	}

	return $page_id;
}
