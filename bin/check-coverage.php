<?php
/**
 * Fails unless a Clover report shows that every statement is covered. PHPUnit has no such option.
 *
 * @package AnnualTargets
 */

$metrics = simplexml_load_file( $argv[1] )->project->metrics;
$total   = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];

if ( ! $total || $covered < $total ) {
	fwrite( STDERR, "PHP coverage must be 100%: $covered of $total statements are covered.\n" );
	exit( 1 );
}
