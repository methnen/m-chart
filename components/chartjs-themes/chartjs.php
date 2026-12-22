<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme Name: Chart.js
 */

return array(
	'colors' => array(
		'#56a0e5', // Blue
		'#ed6d85', // Pink
		'#6cbdbf', // Turquoise
		'#f1a354', // Orange
		'#9169f6', // Purple
		'#f7cf6b', // Yellow
		'#c9cbce', // Gray
	),
	// No points of its own: the point styles are M_Chart_Chartjs::get_points_defaults(), hover and hit targets included
);
