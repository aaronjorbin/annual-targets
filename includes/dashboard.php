<?php
/**
 * The dashboard widget, and the pace calculations it shows.
 *
 * @package AnnualTargets
 */

namespace AnnualTargets;

// Not covered, because this runs while WordPress loads, before PHPUnit starts recording.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use DateTimeInterface;

/**
 * Adds the dashboard widget for anyone who can write posts.
 */
function add_dashboard_widget(): void {
	if ( current_user_can( 'edit_posts' ) ) {
		wp_add_dashboard_widget( 'annual_targets', __( 'Annual Targets', 'annual-targets' ), __NAMESPACE__ . '\render_dashboard_widget' );
	}
}

/**
 * Renders this year's targets, followed by those for later years.
 */
function render_dashboard_widget(): void {
	$now     = current_datetime();
	$targets = array_filter(
		get_targets( 'ASC' ),
		static function ( array $target ) use ( $now ): bool {
			return $target['year'] >= (int) $now->format( 'Y' );
		}
	);

	if ( ! $targets ) {
		printf( '<p>%s</p>', esc_html__( 'There are no current targets.', 'annual-targets' ) );
	}

	foreach ( $targets as $target ) {
		$progress  = get_progress( $target );
		$edit_link = get_edit_post_link( $target['id'] );
		$id        = 'annual-targets-widget-' . $target['id'];

		printf(
			$edit_link ? '<h3><a href="%2$s">%1$s</a></h3>' : '<h3>%1$s</h3>',
			esc_html( $target['title'] ),
			esc_url( (string) $edit_link )
		);
		printf(
			'<p id="%1$s">%2$s</p><progress aria-labelledby="%1$s" max="%3$d" value="%4$d" style="width:100%%"></progress>',
			esc_attr( $id ),
			esc_html( get_progress_text( $target, $progress ) ),
			(int) $target['goal'],
			(int) min( $progress, $target['goal'] )
		);
		printf( '<p>%s</p>', esc_html( get_pace_text( $target, $progress, $now ) ) );
	}

	if ( current_user_can( 'edit_pages' ) ) {
		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( admin_url( 'post-new.php?post_type=' . POST_TYPE ) ),
			esc_html__( 'Add Target', 'annual-targets' )
		);
	}
}

/**
 * Describes whether a target is on pace, and what it will take to reach it.
 *
 * @param array             $target   Target from get_target(), for the current year or later.
 * @param int               $progress Progress from get_progress().
 * @param DateTimeInterface $now      Current time, in the site's time zone.
 */
function get_pace_text( array $target, int $progress, DateTimeInterface $now ): string {
	$remaining = $target['goal'] - $progress;
	if ( $remaining <= 0 ) {
		return __( 'You have reached this goal!', 'annual-targets' );
	}

	if ( $target['year'] > (int) $now->format( 'Y' ) ) {
		return sprintf(
			/* translators: 1: How often to publish, such as "a post every 3.5 days". 2: Year. */
			__( 'To hit this goal, you will need to publish %1$s in %2$s.', 'annual-targets' ),
			get_rate_text( $target['type'], $remaining, 365 + (int) gmdate( 'L', gmmktime( 0, 0, 0, 1, 1, $target['year'] ) ) ),
			$target['year']
		);
	}

	// Whole days: those before today have passed, and today still counts as left.
	$days_passed = (int) $now->format( 'z' );
	$days_total  = 365 + (int) $now->format( 'L' );
	$difference  = $progress - intdiv( $target['goal'] * $days_passed, $days_total );

	if ( 0 === $difference ) {
		$status = __( 'You are on pace.', 'annual-targets' );
	} else {
		$status = sprintf(
			$difference > 0
				/* translators: %s: Amount, such as "3 posts". */
				? __( 'You are %s ahead of pace.', 'annual-targets' )
				/* translators: %s: Amount, such as "3 posts". */
				: __( 'You are %s behind pace.', 'annual-targets' ),
			get_amount_text( $target['type'], abs( $difference ) )
		);
	}

	$days_left = $days_total - $days_passed;
	if ( 1 === $days_left ) {
		/* translators: %s: Amount, such as "3 posts". */
		$need = sprintf( __( 'To hit this goal, you need to publish %s today.', 'annual-targets' ), get_amount_text( $target['type'], $remaining ) );
	} else {
		/* translators: %s: How often to publish, such as "a post every 3.5 days". */
		$need = sprintf( __( 'To hit this goal, you need to publish %s left this year.', 'annual-targets' ), get_rate_text( $target['type'], $remaining, $days_left ) );
	}

	return $status . ' ' . $need;
}

/**
 * Describes how often to publish. Rounds towards publishing more, so that keeping it up reaches the goal.
 *
 * @param string $type   One of the TYPE_ constants.
 * @param int    $amount Number of posts or words to publish.
 * @param int    $days   Number of days to publish them in.
 */
function get_rate_text( string $type, int $amount, int $days ): string {
	if ( TYPE_WORDS !== $type && $amount <= $days ) {
		$interval = intdiv( $days * 10, $amount ) / 10;

		return 1.0 === (float) $interval
			? __( 'a post every day', 'annual-targets' )
			/* translators: %s: Number of days, always more than 1. */
			: sprintf( __( 'a post every %s days', 'annual-targets' ), format_decimal( $interval ) );
	}

	return sprintf(
		/* translators: %s: Amount, such as "3 posts". */
		__( '%s every day', 'annual-targets' ),
		get_amount_text( $type, TYPE_WORDS === $type ? (int) ceil( $amount / $days ) : ceil( $amount * 10 / $days ) / 10 )
	);
}

/**
 * Describes a number of posts or words, for example "3 posts".
 *
 * @param string    $type   One of the TYPE_ constants.
 * @param int|float $amount Number of posts or words.
 */
function get_amount_text( string $type, $amount ): string {
	// Fractions are plural.
	$plural = (int) ceil( $amount );
	$text   = TYPE_WORDS === $type
		/* translators: %s: Number of words. */
		? _n( '%s word', '%s words', $plural, 'annual-targets' )
		/* translators: %s: Number of posts. */
		: _n( '%s post', '%s posts', $plural, 'annual-targets' );

	return sprintf( $text, format_decimal( $amount ) );
}

/**
 * Formats a number with one decimal place, or none if it is whole.
 *
 * @param int|float $number Number to format.
 */
function format_decimal( $number ): string {
	return number_format_i18n( $number, floor( $number ) === (float) $number ? 0 : 1 );
}
