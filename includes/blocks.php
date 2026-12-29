<?php
/**
 * The progress and post list blocks, and the REST route their editor UI uses.
 *
 * @package AnnualTargets
 */

namespace AnnualTargets;

// Not covered, because this runs while WordPress loads, before PHPUnit starts recording.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use WP_REST_Response;

/**
 * Registers the blocks and their shared assets.
 */
function register_blocks(): void {
	wp_register_script(
		'annual-targets-editor',
		plugins_url( 'blocks/editor.js', PLUGIN_FILE ),
		array(
			'wp-api-fetch',
			'wp-block-editor',
			'wp-blocks',
			'wp-components',
			'wp-element',
			'wp-i18n',
			'wp-server-side-render',
		),
		VERSION,
		true
	);
	wp_set_script_translations( 'annual-targets-editor', 'annual-targets' );
	wp_register_style( 'annual-targets-blocks', plugins_url( 'blocks/style.css', PLUGIN_FILE ), array(), VERSION );

	$blocks = dirname( PLUGIN_FILE ) . '/blocks';
	register_block_type( $blocks . '/progress', array( 'render_callback' => __NAMESPACE__ . '\render_progress_block' ) );
	register_block_type( $blocks . '/posts', array( 'render_callback' => __NAMESPACE__ . '\render_posts_block' ) );
}

/**
 * Renders the progress block.
 *
 * @param array $attributes Block attributes.
 */
function render_progress_block( array $attributes ): string {
	$target = get_target( $attributes['targetId'] );
	if ( ! $target ) {
		return '';
	}

	$progress = get_progress( $target );
	$id       = wp_unique_id( 'annual-targets-progress-' );

	return sprintf(
		'<div %1$s><p id="%2$s" class="wp-block-annual-targets-progress__text">%3$s</p><progress aria-labelledby="%2$s" max="%4$d" value="%5$d"></progress></div>',
		get_block_wrapper_attributes(),
		esc_attr( $id ),
		esc_html( get_progress_text( $target, $progress ) ),
		$target['goal'],
		min( $progress, $target['goal'] )
	);
}

/**
 * Renders the post list block.
 *
 * Posts are numbered in the order they were published, whichever way the list is sorted.
 * Only the first MAX_LISTED_POSTS in that order are listed.
 *
 * @param array $attributes Block attributes.
 */
function render_posts_block( array $attributes ): string {
	$target = get_target( $attributes['targetId'] );
	if ( ! $target ) {
		return '';
	}

	$posts = get_target_posts( $target, $attributes['order'], MAX_LISTED_POSTS );
	if ( ! $posts ) {
		return sprintf(
			'<div %1$s><p>%2$s</p></div>',
			get_block_wrapper_attributes(),
			esc_html__( 'No posts have been published yet.', 'annual-targets' )
		);
	}

	$items = '';
	foreach ( $posts as $post ) {
		$title   = get_the_title( $post );
		$details = '';
		if ( $attributes['showDate'] ) {
			$details .= sprintf(
				' <time datetime="%1$s">%2$s</time>',
				esc_attr( get_the_date( 'c', $post ) ),
				esc_html( get_the_date( '', $post ) )
			);
		}

		if ( TYPE_WORDS === $target['type'] ) {
			$words    = get_word_count( $post );
			$details .= sprintf(
				' <span class="wp-block-annual-targets-posts__words">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: Number of words in a post. */
						_n( '%s word', '%s words', $words, 'annual-targets' ),
						number_format_i18n( $words )
					)
				)
			);
		}

		$items .= sprintf(
			'<li><a href="%1$s">%2$s</a>%3$s</li>',
			esc_url( get_permalink( $post ) ),
			'' === $title ? esc_html__( '(no title)', 'annual-targets' ) : wp_kses_post( $title ),
			$details
		);
	}

	$numbering = '';
	if ( 'asc' !== $attributes['order'] ) {
		$numbering = ' reversed';
		// Browsers count down from the number of items, which is too low when older posts are left out.
		if ( MAX_LISTED_POSTS === count( $posts ) ) {
			$numbering .= sprintf( ' start="%d"', get_total( $target, TYPE_POSTS ) );
		}
	}

	return sprintf(
		'<div %1$s><ol%2$s>%3$s</ol></div>',
		get_block_wrapper_attributes(),
		$numbering,
		$items
	);
}

/**
 * Registers the route the block editor uses to list targets.
 */
function register_rest_routes(): void {
	register_rest_route(
		'annual-targets/v1',
		'/targets',
		array(
			'methods'             => 'GET',
			'callback'            => __NAMESPACE__ . '\get_rest_targets',
			'permission_callback' => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		)
	);
}

/**
 * Lists the targets that blocks can show, latest year first.
 */
function get_rest_targets(): WP_REST_Response {
	return new WP_REST_Response(
		array_map(
			static function ( array $target ): array {
				return array(
					'id'    => $target['id'],
					'title' => wp_specialchars_decode( $target['title'], ENT_QUOTES ),
					'year'  => $target['year'],
				);
			},
			get_targets()
		)
	);
}
