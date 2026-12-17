<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class M_Chart_Chartjs {
	public $library            = 'chartjs';
	public $library_name       = 'Chart.js';
	public $value_labels_limit = 15;
	public $value_labels_div   = 10;
	public $original_labels;
	public $post;
	public $post_meta;
	public $args;
	public $type_options      = [
		'line',
		'spline',
		'area',
		'column',
		'stacked-column',
		'bar',
		'stacked-bar',
		'pie',
		'doughnut',
		'scatter',
		'bubble',
		'radar',
		'radar-area',
		'polar',
		'treemap',
		'boxplot',
		'violin',
		'venn',
		'euler',
	];
	public $type_option_names = [];
	public $theme_directories;
	public $colors;
	public $points;
	public $chart_types    = [
		'column'         => 'bar',
		'stacked-column' => 'bar',
		'bar'            => 'bar',
		'stacked-bar'    => 'bar',
		'pie'            => 'pie',
		'doughnut'       => 'doughnut',
		'line'           => 'line',
		'spline'         => 'line',
		'area'           => 'line',
		'scatter'        => 'scatter',
		'bubble'         => 'bubble',
		'radar'          => 'radar',
		'radar-area'     => 'radar',
		'polar'          => 'polarArea',
		'treemap'        => 'treemap',
		'boxplot'        => 'boxplot',
		'violin'         => 'violin',
		'venn'           => 'venn',
		'euler'          => 'euler',
	];
	public $helpers_loaded = false;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->register_hooks();

		$this->colors = self::get_colors_defaults();
		$this->points = self::get_points_defaults();

		$this->theme_directories = [
			get_stylesheet_directory() . '/m-chart-chartjs-themes/', // Child theme
			get_template_directory() . '/m-chart-chartjs-themes/', // Parent theme
			__DIR__ . '/chartjs-themes/',
		];

		$this->type_option_names = [
			'line'           => esc_html__( 'Line', 'm-chart' ),
			'spline'         => esc_html__( 'Spline', 'm-chart' ),
			'area'           => esc_html__( 'Area', 'm-chart' ),
			'column'         => esc_html__( 'Column', 'm-chart' ),
			'stacked-column' => esc_html__( 'Stacked Column', 'm-chart' ),
			'bar'            => esc_html__( 'Bar', 'm-chart' ),
			'stacked-bar'    => esc_html__( 'Stacked Bar', 'm-chart' ),
			'pie'            => esc_html__( 'Pie', 'm-chart' ),
			'doughnut'       => esc_html__( 'Doughnut', 'm-chart' ),
			'scatter'        => esc_html__( 'Scatter', 'm-chart' ),
			'bubble'         => esc_html__( 'Bubble', 'm-chart' ),
			'radar'          => esc_html__( 'Radar', 'm-chart' ),
			'radar-area'     => esc_html__( 'Radar Area', 'm-chart' ),
			'polar'          => esc_html__( 'Polar', 'm-chart' ),
			'treemap'        => esc_html__( 'Treemap', 'm-chart' ),
			'boxplot'        => esc_html__( 'Boxplot', 'm-chart' ),
			'violin'         => esc_html__( 'Violin', 'm-chart' ),
			'venn'           => esc_html__( 'Venn', 'm-chart' ),
			'euler'          => esc_html__( 'Euler', 'm-chart' ),
		];
	}

	/**
	 * Canonical Chart.js options scaffold that get_chart_args() builds on top of.
	 *
	 * Pure static defaults with no post-meta dependencies
	 * Extensions read this to get the same literals m-chart will apply at render time
	 *
	 * @return array
	 */
	public static function get_chart_options_defaults() {
		return [
			// Override Chart.js's global default text color so axis ticks, legend labels, and tooltip text always pass WCAG 2.1 AA contrast on white
			'color'   => '#222222',
			'plugins' => [
				'title' => [
					'color'   => '#222222',
					'font'    => [
						'size'   => 21,
						'weight' => 'normal',
					],
					'padding' => [
						'bottom' => 15,
					],
				],
				'subtitle' => [
					'color'   => '#222222',
					'font'    => [
						'size'   => 18,
						'weight' => 'normal',
					],
					'padding' => [
						'bottom' => 15,
					],
				],
				'legend' => [
					'position' => 'bottom',
					'labels'   => [
						'color'         => '#222222',
						'font'          => [
							'weight' => 'bold',
						],
						'usePointStyle' => true,
					],
				],
				'tooltip' => [
					'enabled' => true,
				],
				'datalabels' => [
					'color'  => '#222222',
					'font'   => [
						'weight' => 'bold',
					],
					'offset' => 3,
				],
			],
			'layout' => [
				'padding' => 16,
			],
			'responsive'          => true,
			'maintainAspectRatio' => false,
		];
	}

	/**
	 * Canonical per-dataset point defaults cycle.
	 *
	 * Each entry's `point` array is what core assigns to a dataset's `elements` slot for line/scatter/radar charts
	 * Extensions read this to get the same literals m-chart will apply at render time
	 *
	 * @return array
	 */
	/**
	 * Attach this library's hooks
	 *
	 * Called from the constructor, and callable again by code that has replaced the global hook table (the WordPress test suite does this between tests)
	 */
	public function register_hooks() {
		add_filter( 'm_chart_image_support', [ $this, 'm_chart_image_support' ], 10, 2 );
		add_filter( 'm_chart_iframe_scripts', [ $this, 'm_chart_iframe_scripts' ], 10, 2 );
		add_action( 'm_chart_get_chart_begin', [ $this, 'm_chart_get_chart_begin' ], 10, 3 );
	}

	/**
	 * The chart type slugs this library offers, in menu order
	 *
	 * @return string[]
	 */
	public function get_type_options() {
		return apply_filters( 'm_chart_type_options', $this->type_options );
	}

	/**
	 * The Chart.js controller type an m-chart type renders with (column → bar, polar → polarArea, ...)
	 *
	 * An unknown type is returned unchanged so a type whose plugin is inactive doesn't silently draw as something else
	 *
	 * @param string $type the m-chart chart type
	 *
	 * @return string
	 */
	public function get_native_type( $type ) {
		return isset( $this->chart_types[ $type ] ) ? $this->chart_types[ $type ] : (string) $type;
	}

	/**
	 * What each chart type can do, keyed by type
	 *
	 * Core's own rendering and the React settings rows read these, so a plugin adding a type can describe it once through
	 * the m_chart_type_traits filter instead of patching every list. Keys:
	 * native, data_lines, raw_grid, multi_sheet, axes (has x/y scales and shows the axis fields), points (gets point styles),
	 * shared_tooltip, legend, labels, data_point_colors, simple_2d_required, single_sheet_required, boxplot_points, y_min, constrain_y
	 *
	 * @return array [ type => [ trait => value ] ]
	 */
	public function get_type_traits() {
		$traits = [];

		foreach ( $this->get_type_options() as $type ) {
			$traits[ $type ] = $this->type_trait_defaults( $type );
		}

		return apply_filters( 'm_chart_type_traits', $traits );
	}

	/**
	 * Look up one trait for a type, falling back to the built in defaults for a type the traits list doesn't know
	 *
	 * @param string $type  the m-chart chart type
	 * @param string $trait the trait key
	 *
	 * @return mixed
	 */
	public function type_has_trait( $type, $trait ) {
		$traits = $this->get_type_traits();
		$row    = isset( $traits[ $type ] ) ? $traits[ $type ] : $this->type_trait_defaults( $type );

		return isset( $row[ $trait ] ) ? $row[ $trait ] : false;
	}

	/**
	 * Core's traits for a type before the m_chart_type_traits filter
	 *
	 * @param string $type the m-chart chart type
	 *
	 * @return array
	 */
	private function type_trait_defaults( $type ) {
		$native = $this->get_native_type( $type );

		return [
			'native'                => $native,
			'data_lines'            => self::get_data_lines_per_series( $type ),
			'raw_grid'              => in_array( $type, self::get_raw_grid_types(), true ),
			'multi_sheet'           => in_array( $type, m_chart()->get_multi_sheet_types(), true ),
			// Keyed by the native type so a plugin type rendering as pie or radar is treated the way those are
			'axes'                  => ! in_array( $native, [ 'pie', 'doughnut', 'radar', 'polarArea', 'treemap', 'venn', 'euler' ], true ),
			'points'                => in_array( $type, [ 'line', 'spline', 'area', 'radar', 'radar-area', 'scatter' ], true ),
			'shared_tooltip'        => in_array( $type, [ 'line', 'spline', 'area', 'radar', 'radar-area' ], true ),
			'legend'                => ! in_array( $type, [ 'treemap', 'venn', 'euler' ], true ),
			'labels'                => ! in_array( $type, [ 'boxplot', 'violin' ], true ),
			'data_point_colors'     => in_array( $type, [ 'column', 'bar', 'treemap', 'boxplot', 'violin' ], true ),
			'simple_2d_required'    => in_array( $type, [ 'column', 'bar', 'treemap' ], true ),
			'single_sheet_required' => in_array( $type, [ 'boxplot', 'violin' ], true ),
			'boxplot_points'        => in_array( $type, [ 'boxplot', 'violin' ], true ),
			'y_min'                 => in_array( $type, [ 'line', 'spline', 'area' ], true ),
			'constrain_y'           => in_array( $type, [ 'boxplot', 'violin' ], true ),
		];
	}

	/**
	 * Chart types that read the raw sheet grid themselves instead of (or before) going through M_Chart_Parse
	 *
	 * boxplot and violin treat each row as a category with its observations, treemap tries build_treemap_hierarchy()
	 * first and only falls back to the parsed path when it returns null, venn and euler read membership lists or region rows
	 *
	 * @return string[]
	 */
	public static function get_raw_grid_types() {
		return apply_filters( 'm_chart_raw_grid_types', [ 'boxplot', 'violin', 'treemap', 'venn', 'euler' ] );
	}

	/**
	 * How many consecutive values from the parsed data stream make up one point for a chart type
	 *
	 * scatter consumes x,y pairs and bubble consumes x,y,r triples, every other type uses one value per point
	 *
	 * @param string $type the m-chart chart type
	 *
	 * @return int
	 */
	public static function get_data_lines_per_series( $type ) {
		$lines = 1;

		if ( 'scatter' === $type ) {
			$lines = 2;
		} elseif ( 'bubble' === $type ) {
			$lines = 3;
		}

		return max( 1, (int) apply_filters( 'm_chart_data_lines_per_series', $lines, $type ) );
	}

	/**
	 * The palette used when a theme doesn't define its own colors
	 *
	 * @return string[] hex colors
	 */
	public static function get_colors_defaults() {
		return [
			'#ed6d85', // Pink
			'#f7d06b', // Yellow
			'#f2a354', // Orange
			'#56a0e5', // Blue
			'#6cbebf', // Turquoise
			'#47494b', // Gray
		];
	}

	public static function get_points_defaults() {
		return [
			[
				'point' => [
					'pointStyle'  => 'circle',
					'hoverRadius' => 7,
					'hitRadius'   => 13,
				],
			],
			[
				'point' => [
					'pointStyle'  => 'rectRot',
					'hoverRadius' => 7,
					'hitRadius'   => 13,
				],
			],
			[
				'point' => [
					'pointStyle'  => 'rect',
					'hoverRadius' => 7,
					'hitRadius'   => 13,
				],
			],
			[
				'point' => [
					'pointStyle'  => 'triangle',
					'hoverRadius' => 7,
					'hitRadius'   => 13,
				],
			],
			[
				'point' => [
					'pointStyle'  => 'triangle',
					'rotation'    => 180,
					'hoverRadius' => 7,
					'hitRadius'   => 13,
				],
			],
		];
	}

	/**
	 * Canonical chartjs-chart-treemap dataset defaults (style-only).
	 *
	 * Returns the static color/font/spacing values core writes onto every treemap dataset
	 * Per-instance flags (`captions.display`, `labels.display`) are intentionally omitted
	 *
	 * Extensions read this to get the same literals m-chart will apply at render time
	 *
	 * @return array
	 */
	public static function get_treemap_dataset_defaults() {
		return [
			'spacing'          => 3,
			'borderWidth'      => 0,
			'borderColor'      => '#ffffff',
			'hoverBorderWidth' => 0,
			'hoverBorderColor' => '#ffffff',
			'captions'         => [
				'align'    => 'left',
				'color'    => '#000000',
				'font'     => [ 'weight' => 'bold' ],
				'padding'  => 4,
				'overflow' => 'fit',
			],
			'labels'           => [
				'color'    => '#000000',
				'font'     => [ 'weight' => 'bold' ],
				'align'    => 'center',
				'position' => 'middle',
				'overflow' => 'fit',
			],
		];
	}

	/**
	 * Canonical chartjs-chart-venn dataset defaults (style-only).
	 *
	 * Returns the static border values core writes onto every venn/euler dataset
	 * Extensions read this to get the same literals m-chart will apply at render time
	 *
	 * @return array
	 */
	public static function get_venn_dataset_defaults() {
		return [
			'borderColor' => '#ffffff',
			'borderWidth' => 2,
		];
	}

	/**
	 * Get the necessary chart data for a given chart and assign it the right class vars
	 *
	 * @param int $post_id the WP ID for the chart post
	 * @param array $args any args we want to override the defaults for
	 */
	public function get_chart_data( $post_id, $args ) {
		$this->args = wp_parse_args( $args, m_chart()->get_chart_default_args );
		$this->post = get_post( $post_id );

		// If the post wasn't valid might as well stop here
		if ( ! $this->post ) {
			return;
		}

		$this->post_meta = m_chart()->get_post_meta( $this->post->ID );
	}

	/**
	 * Hook: m_chart_get_chart_begin — enqueue Chart.js plugin scripts when a Chart.js chart is about to render
	 *
	 * Fires once per render via M_Chart::get_chart() right before the template loads
	 *
	 * @param int   $post_id The chart post ID
	 * @param array $args    The chart shortcode args
	 */
	public function m_chart_get_chart_begin( $post_id, $args, $uses_chartjs = true ) {
		// Bail if this chart isn't using the Chart.js library, or a plugin is rendering it without Chart.js
		$post_meta = m_chart()->get_post_meta( $post_id );

		if ( ! $uses_chartjs || $post_meta['library'] !== $this->library ) {
			return;
		}

		// Inside the embed iframe ask with the same context the iframe's script list and the template use
		$this->enqueue_chartjs_plugins( $post_meta, $post_id, m_chart()->is_iframe ? 'iframe' : 'inline' );
	}

	/**
	 * The Chart.js plugin scripts a chart needs, keyed by script handle
	 *
	 * The value is the window global the template passes to Chart.register(), or null for a build that registers itself on load
	 * (the bundled treemap, boxplot and venn controllers do). The same list feeds the inline page, the embed iframe and the admin editor,
	 * so a plugin that adds a Chart.js plugin through the m_chart_chartjs_plugins filter gets it loaded on all three
	 *
	 * @param int    $post_id   WP post ID of the chart
	 * @param array  $post_meta the chart's post meta
	 * @param string $context   'inline', 'iframe' or 'admin' (the admin loads every type's plugin since the type can change)
	 *
	 * @return array [ 'script-handle' => 'WindowGlobal' | null ]
	 */
	public function get_chartjs_plugins( $post_id, $post_meta, $context = 'inline' ) {
		$type = isset( $post_meta['type'] ) ? $post_meta['type'] : '';
		$all  = 'admin' === $context;

		$plugins = [
			'chartjs-helper'     => 'MChartHelper',
			'chartjs-datalabels' => 'ChartDataLabels',
		];

		if ( $all || 'treemap' === $type ) {
			$plugins['chartjs-treemap'] = null;
		}

		if ( $all || 'boxplot' === $type || 'violin' === $type ) {
			$plugins['chartjs-boxplot'] = null;
		}

		if ( $all || 'venn' === $type || 'euler' === $type ) {
			$plugins['chartjs-venn'] = null;
		}

		return apply_filters( 'm_chart_chartjs_plugins', $plugins, $post_id, $post_meta, $context );
	}

	/**
	 * Enqueue any Chart.js plugins that we'll need
	 *
	 * @param array|null $post_meta the chart's post meta, falls back to the instance post meta
	 * @param int        $post_id   WP post ID of the chart
	 * @param string     $context   see get_chartjs_plugins()
	 */
	public function enqueue_chartjs_plugins( $post_meta = null, $post_id = 0, $context = 'inline' ) {
		if ( null === $post_meta ) {
			$post_meta = is_array( $this->post_meta ) ? $this->post_meta : [];
		}

		foreach ( array_keys( $this->get_chartjs_plugins( $post_id, $post_meta, $context ) ) as $handle ) {
			wp_enqueue_script( $handle );
		}
	}

	/**
	 * Returns an array of all settings and data needed to build a chart
	 *
	 * @param int $post_id WP post ID of the post you want chart args for
	 * @param array $args any args we want to override the defaults for
	 * @param bool $force optional param to force a rebuild of the data even if a cache was found
	 * @param bool $cache optional param to override the default behavior to cache the results
	 *
	 * @return array complete chart args ready to hand to Chart.js
	 */
	public function get_chart_args( $post_id, $args, $force = false, $cache = true ) {
		// There's a ton of work that goes into generating the chart args so we cache them
		$cache_key = m_chart()->chart_args_cache_key( $post_id );

		if ( ! $force && $chart_args = wp_cache_get( $cache_key, m_chart()->slug ) ) {
			// The width can be set via the args so we'll override whatever the cache has with the arg value
			$chart_args['graph']['width'] = isset( $this->args['width'] ) && is_numeric( $this->args['width'] ) ? $this->args['width'] : '';
			return $chart_args;
		}

		if ( ! $this->args || ! $this->post || ! $this->post_meta ) {
			$this->get_chart_data( $post_id, $args );
		}

		// Run the parse class on the data
		$data = isset( $this->post_meta['data']['sets'][0] ) ? $this->post_meta['data']['sets'][0] : [];
		m_chart()->parse()->parse_data( $data, $this->post_meta['parse_in'], m_chart()->parse_text_mode( 'chartjs' ) );

		$type = $this->post_meta['type'];

		$defaults = self::get_chart_options_defaults();

		$chart_args = [
			'type'    => $this->get_native_type( $this->post_meta['type'] ),
			'options' => [
				'plugins' => [
					'title' => array_merge(
						$defaults['plugins']['title'],
						[
							'display' => true,
							'text'    => $this->title_text( apply_filters( 'the_title', $this->post->post_title, $this->post->ID ) ),
						]
					),
					'legend' => array_merge(
						$defaults['plugins']['legend'],
						[
							'display' => $this->post_meta['legend'] ? true : false,
						]
					),
					'tooltip' => $defaults['plugins']['tooltip'],
				],
				'layout'              => $defaults['layout'],
				'responsive'          => $defaults['responsive'],
				'maintainAspectRatio' => $defaults['maintainAspectRatio'],
				'locale'              => m_chart()->get_settings( 'locale' ),
			],
		];

		// Subtitles are handled by a plugin so we have to conditionally set these values
		if ( '' != $this->post_meta['subtitle'] ) {
			$chart_args['options']['plugins']['title']['padding']['bottom'] = 10;

			$chart_args['options']['plugins']['subtitle'] = array_merge(
				$defaults['plugins']['subtitle'],
				[
					'display' => true,
					'text'    => $this->canvas_text( $this->post_meta['subtitle'] ),
				]
			);
		}

		// If we're in the admin panel we need to bump up the devicePixelRatio to get a better image
		if ( is_admin() ) {
			$chart_args['options']['devicePixelRatio'] = m_chart()->get_settings( 'image_multiplier' );
		}

		if ( $this->type_has_trait( $this->post_meta['type'], 'axes' ) ) {
			$chart_args['options']['scales']['x']['grid']['borderWidth'] = 0;
			$chart_args['options']['scales']['y']['grid']['borderWidth'] = 0;
		}

		if ( $this->post_meta['shared'] ) {
			$chart_args['options']['plugins']['tooltip']['mode'] = 'index';
			$chart_args['options']['interaction']['mode']        = 'index';
		}

		// Treemap and venn/euler have no meaningful series legend; force it off regardless of stored meta
		if (
			   'treemap' === $chart_args['type']
			|| 'venn' === $chart_args['type']
			|| 'euler' === $chart_args['type']
		) {
			$chart_args['options']['plugins']['legend']['display'] = false;
		}

		// Chart.js auto-picks a y-axis minimum with headroom which can look odd
		// Forcing the stored minimum overrides that
		if (
			$this->post_meta['y_min']
			&& (
				   'line' == $this->post_meta['type']
				|| 'spline' == $this->post_meta['type']
				|| 'area' == $this->post_meta['type']
			)
		) {
			$chart_args['options']['scales']['y']['min'] = $this->post_meta['y_min_value'];
		}

		// Flag boxplot/violin charts that opt in to auto-tightened y-axis bounds
		// The MChartHelper runtime plugin reads this flag and computes bounds from the data
		if (
			! empty( $this->post_meta['constrain_y_axis'] )
			&& ( 'boxplot' === $this->post_meta['type'] || 'violin' === $this->post_meta['type'] )
		) {
			if ( ! isset( $chart_args['options']['plugins']['mchart'] ) ) {
				$chart_args['options']['plugins']['mchart'] = [];
			}

			$chart_args['options']['plugins']['mchart']['constrain_y_axis'] = true;
		}

		// In-chart source attribution — MChartHelper.afterDraw paints the source line bottom-left of the canvas
		// and afterEvent wires up the clickable behavior when source_url is present
		if (
			! empty( $this->post_meta['include_source'] )
			&& '' !== $this->post_meta['source']
		) {
			if ( ! isset( $chart_args['options']['plugins']['mchart'] ) ) {
				$chart_args['options']['plugins']['mchart'] = [];
			}

			$chart_args['options']['plugins']['mchart']['source']         = $this->source_text( $this->post_meta['source'] );
			$chart_args['options']['plugins']['mchart']['source_url']     = $this->post_meta['source_url'];
			$chart_args['options']['plugins']['mchart']['include_source'] = true;
			// How much extra bottom padding the source line is given, so plugins positioning their own content can allow for it
			$chart_args['options']['plugins']['mchart']['sourceReserve']  = 20;

			// Push the bottom of the plot area up so the source line has room to render
			$chart_args['options']['layout']['padding'] = [
				'top'    => 16,
				'right'  => 16,
				'bottom' => 16 + $chart_args['options']['plugins']['mchart']['sourceReserve'],
				'left'   => 16,
			];
		}

		$chart_args['data']['labels'] = $this->get_value_labels_array();

		if ( $this->type_has_trait( $this->post_meta['type'], 'axes' ) ) {
			$chart_args = $this->add_axis_labels( $chart_args );
		}

		if (
			   'bar' == $this->post_meta['type']
			|| 'stacked-bar' == $this->post_meta['type']
		) {
			$chart_args['options']['indexAxis']                          = 'y';
			$chart_args['options']['scales']['y']['grid']['display']     = false;
			$chart_args['options']['scales']['y']['grid']['borderWidth'] = 0;
		} elseif ( $this->type_has_trait( $this->post_meta['type'], 'axes' ) ) {
			$chart_args['options']['scales']['x']['grid']['display'] = false;
		}

		if (
			   'stacked-bar' == $this->post_meta['type']
			|| 'stacked-column' == $this->post_meta['type']
		) {
			$chart_args['options']['scales']['x']['stacked'] = true;
			$chart_args['options']['scales']['y']['stacked'] = true;
		}

		$chart_args = $this->add_data_sets( $chart_args );

		// Add some stuff for the helper plugin
		$chart_args['locale']                                             = m_chart()->get_settings( 'locale' );
		$chart_args['options']['plugins']['m-chart-helper']['labels_pos'] = m_chart()->parse()->value_labels_position;

		// Chart.js 3.x.x requires at least some form of data set (even if it's empty) or the chart object doesn't get generated
		if ( ! isset( $chart_args['data']['datasets'] ) ) {
			$chart_args['data']['datasets'] = [
				[
					'label' => '',
					'data'  => [],
				],
			];
		}

		// Apply the theme
		if ( $theme = $this->get_theme( $this->post_meta['theme'] ) ) {
			if ( isset( $theme['colors'] ) ) {
				$this->colors = $theme['colors'];
				unset( $theme['colors'] );
			}

			if ( isset( $theme['points'] ) ) {
				$this->points = $theme['points'];
				unset( $theme['points'] );
			}
		}

		$this->colors = apply_filters( 'm_chart_chartjs_colors', $this->colors, $this->post, $this->post_meta );
		$this->points = apply_filters( 'm_chart_chartjs_points', $this->points, $this->post, $this->post_meta );

		// It's possible to have more data points/sets than colors or point styles so we need to perform a modulo operation when iterating through them
		$color_count = count( $this->colors );
		$point_count = count( $this->points );

		$use_per_point_colors = ! empty( $this->post_meta['data_point_colors'] );

		// Apply colors and point styles
		// The per-type branching mirrors how unevenly Chart.js spreads color config across chart types
		if ( 'treemap' === $chart_args['type'] && isset( $chart_args['data']['datasets'][0]['tree'] ) ) {
			$ds = &$chart_args['data']['datasets'][0];

			if ( ! empty( $ds['mChartTreemapHierarchical'] ) ) {
				// Hierarchical: build a stable map from each unique top-level group VALUE to a palette color in first-seen order
				// This allows downstream JS to paint top groups + alpha-shaded descendants
				$top_field  = $ds['mChartTopGroupField'];
				$top_colors = [];
				$top_rgb    = [];

				foreach ( $ds['tree'] as $entry ) {
					if ( ! isset( $entry[ $top_field ] ) ) {
						continue;
					}

					$top_id = $entry[ $top_field ];
					
					if ( isset( $top_colors[ $top_id ] ) ) {
						continue;
					}

					$hex = $this->colors[ count( $top_colors ) % $color_count ];
					
					$top_colors[ $top_id ] = $hex;
					$top_rgb[ $top_id ]    = $this->hex_to_rgb( $hex );
				}

				$ds['mChartTopGroupColors'] = $top_colors;
				$ds['mChartTopGroupRgb']    = $top_rgb;
			} else {
				$values = wp_list_pluck( $ds['tree'], 'value' );
				$max    = ! empty( $values ) ? max( $values ) : 0;
				$max    = $max > 0 ? $max : 1;

				$colors = [];

				if ( $use_per_point_colors ) {
					foreach ( $values as $i => $_v ) {
						$colors[] = $this->colors[ $i % $color_count ];
					}
				} else {
					$rgb = $this->hex_to_rgb( $this->colors[0] );

					foreach ( $values as $v ) {
						// Floor at 0.15 so the smallest rectangles still render visibly
						$alpha    = max( 0.15, min( 1, $v / $max ) );
						$colors[] = sprintf( 'rgba(%d, %d, %d, %.3f)', $rgb['red'], $rgb['green'], $rgb['blue'], $alpha );
					}
				}

				$ds['mChartColors'] = $colors;
			}

			unset( $ds );
		} elseif (
			   ( 'venn' === $chart_args['type'] || 'euler' === $chart_args['type'] )
			&& isset( $chart_args['data']['datasets'][0]['mChartVennSets'] )
		) {
			// One palette color per set — the JS helper derives each region's color from these
			// (single-set regions get the set color, intersections blend their member sets)
			$set_colors = [];
			$set_rgb    = [];

			foreach ( $chart_args['data']['datasets'][0]['mChartVennSets'] as $i => $set_name ) {
				$hex = $this->colors[ $i % $color_count ];

				$set_colors[ $set_name ] = $hex;
				$set_rgb[ $set_name ]    = $this->hex_to_rgb( $hex );
			}

			$chart_args['data']['datasets'][0]['mChartVennSetColors'] = $set_colors;
			$chart_args['data']['datasets'][0]['mChartVennSetRgb']    = $set_rgb;
		} elseif (
			   isset( $chart_args['data']['datasets'] )
			&& ( 'boxplot' === $chart_args['type'] || 'violin' === $chart_args['type'] )
		) {
			$is_single_dataset = 1 === count( $chart_args['data']['datasets'] );
			$mean_radius       = ! empty( $this->post_meta['mean_point'] )         ? 3 : 0;
			$item_radius       = ! empty( $this->post_meta['sample_points'] ) ? 3 : 0;

			foreach ( $chart_args['data']['datasets'] as $key => $dataset ) {
				if ( $use_per_point_colors && $is_single_dataset ) {
					// Per-box palette cycling for the single-dataset case
					$count       = isset( $dataset['data'] ) && is_array( $dataset['data'] ) ? count( $dataset['data'] ) : 0;
					$bg_per_box  = [];
					$bd_per_box  = [];

					for ( $i = 0; $i < $count; $i++ ) {
						$hex = $this->colors[ $i % $color_count ];
						$rgb = $this->hex_to_rgb( $hex );
						$bg_per_box[] = sprintf( 'rgba(%d, %d, %d, 0.5)', $rgb['red'], $rgb['green'], $rgb['blue'] );
						$bd_per_box[] = $hex;
					}

					$chart_args['data']['datasets'][ $key ]['backgroundColor']        = $bg_per_box;
					$chart_args['data']['datasets'][ $key ]['borderColor']            = $bd_per_box;
					$chart_args['data']['datasets'][ $key ]['outlierBackgroundColor'] = $bd_per_box;
					$chart_args['data']['datasets'][ $key ]['outlierBorderColor']     = $bd_per_box;
					$chart_args['data']['datasets'][ $key ]['meanBackgroundColor']    = $bd_per_box;
					$chart_args['data']['datasets'][ $key ]['meanBorderColor']        = $bd_per_box;
				} else {
					$hex = $this->colors[ $key % $color_count ];
					$rgb = $this->hex_to_rgb( $hex );

					$chart_args['data']['datasets'][ $key ]['backgroundColor']        = sprintf( 'rgba(%d, %d, %d, 0.5)', $rgb['red'], $rgb['green'], $rgb['blue'] );
					$chart_args['data']['datasets'][ $key ]['borderColor']            = $hex;
					$chart_args['data']['datasets'][ $key ]['outlierBackgroundColor'] = $hex;
					$chart_args['data']['datasets'][ $key ]['outlierBorderColor']     = $hex;
					$chart_args['data']['datasets'][ $key ]['meanBackgroundColor']    = $hex;
					$chart_args['data']['datasets'][ $key ]['meanBorderColor']        = $hex;
				}

				$chart_args['data']['datasets'][ $key ]['borderWidth'] = 2;

				// Outlier dots: solid filled circles in the box's color, no border
				$chart_args['data']['datasets'][ $key ]['outlierRadius']      = 3;
				$chart_args['data']['datasets'][ $key ]['outlierBorderWidth'] = 0;

				// Mean dot: same visual style as outliers; toggle via mean_point meta
				$chart_args['data']['datasets'][ $key ]['meanRadius']         = $mean_radius;
				$chart_args['data']['datasets'][ $key ]['meanBorderWidth']    = 0;

				// Item dots (raw value distribution overlay): light gray, no border, smaller; toggle via sample_points
				$chart_args['data']['datasets'][ $key ]['itemRadius']            = $item_radius;
				$chart_args['data']['datasets'][ $key ]['itemBorderWidth']       = 0;
				$chart_args['data']['datasets'][ $key ]['itemBackgroundColor']   = 'rgba(160, 160, 160, 0.5)';
			}
		} elseif (
			   isset( $chart_args['data']['datasets'] )
			&& ( 'bar' == $chart_args['type'] || 'horizontalBar' == $chart_args['type'] )
		) {
			$is_single_series = 1 === count( $chart_args['data']['datasets'] );
			$is_stacked       = 'stacked-column' == $this->post_meta['type'] || 'stacked-bar' == $this->post_meta['type'];

			foreach ( $chart_args['data']['datasets'] as $key => $dataset ) {
				if ( $use_per_point_colors && $is_single_series && ! $is_stacked ) {
					// Each bar/column gets a different color cycled from the palette
					$per_point = [];
					$count     = isset( $dataset['data'] ) && is_array( $dataset['data'] ) ? count( $dataset['data'] ) : 0;

					for ( $i = 0; $i < $count; $i++ ) {
						$per_point[] = $this->colors[ $i % $color_count ];
					}

					$chart_args['data']['datasets'][ $key ]['backgroundColor'] = $per_point;
				} else {
					$chart_args['data']['datasets'][ $key ]['backgroundColor'] = $this->colors[ $key % $color_count ];
				}

				if ( true == $this->post_meta['labels'] ) {
					if ( $is_stacked ) {
						$chart_args['data']['datasets'][ $key ]['datalabels'] = [
							'align'  => 'center',
							'anchor' => 'center',
							'color'  => '#ffffff',
						];
					} else {
						$chart_args['data']['datasets'][ $key ]['datalabels'] = [
							'align'  => 'end',
							'anchor' => 'end',
							// When color per data point is on match each label to its bar so the per-point colors carry through
							'color'  => ( $use_per_point_colors && $is_single_series ) ? $per_point : $this->colors[ $key % $color_count ],
						];
					}
				}
			}
		} elseif (
			   isset( $chart_args['data']['datasets'] )
			&& (
				  'pie' == $chart_args['type']
			   || 'doughnut' == $chart_args['type']
			)
		) {
			foreach ( $chart_args['data']['datasets'][0]['data'] as $key => $data ) {
				$chart_args['data']['datasets'][0]['backgroundColor'][ $key ] = $this->colors[ $key % $color_count ];

				if ( true == $this->post_meta['labels'] ) {
					$chart_args['data']['datasets'][0]['datalabels'] = [
						'align'  => 'end',
						'anchor' => 'end',
						'color'  => $this->colors,
					];
				}
			}
		} elseif (
			   isset( $chart_args['data']['datasets'] )
			&& 'polarArea' == $chart_args['type']
		) {
			$chart_args['data']['datasets'][0]['backgroundColor'] = $this->colors;

			if ( true == $this->post_meta['labels'] ) {
				$chart_args['data']['datasets'][0]['datalabels'] = [
					'align'  => 'end',
					'anchor' => 'end',
					'color'  => $this->colors,
				];
			}
		} elseif ( isset( $chart_args['data']['datasets'] ) ) {
			foreach ( $chart_args['data']['datasets'] as $key => $dataset ) {
				$color = $this->colors[ $key % $color_count ];

				$chart_args['data']['datasets'][ $key ]['backgroundColor'] = $color;
				$chart_args['data']['datasets'][ $key ]['borderColor']     = $color;

				if ( 'spline' == $this->post_meta['type'] ) {
					$chart_args['data']['datasets'][ $key ]['tension'] = 0.25;
				} else {
					$chart_args['data']['datasets'][ $key ]['tension'] = 0;
				}

				if ( $this->type_has_trait( $this->post_meta['type'], 'points' ) ) {
					$chart_args['data']['datasets'][ $key ]['elements'] = $this->points[ $key % $point_count ];
				}

				if (
					   'area' == $this->post_meta['type']
					|| 'bubble' == $this->post_meta['type']
					|| 'radar-area' == $this->post_meta['type']
				) {
					$rgb = $this->hex_to_rgb( $color );

					$chart_args['data']['datasets'][ $key ]['backgroundColor'] = 'rgba( ' . implode( ', ', $rgb ) . ', .5 )';
					$chart_args['data']['datasets'][ $key ]['fill']            = true;

					// Bubbles are the points, an opaque point colour would hide the translucent fill
					if ( 'bubble' !== $this->post_meta['type'] ) {
						$chart_args['data']['datasets'][ $key ]['elements']['point']['backgroundColor'] = $color;
					}
				} else {
					$chart_args['data']['datasets'][ $key ]['fill'] = false;
				}

				if ( true == $this->post_meta['labels'] ) {
					$chart_args['data']['datasets'][ $key ]['datalabels'] = [
						'align'  => 'end',
						'anchor' => 'end',
						'color'  => $color,
					];
				}
			}
		}

		// Data labels are handled by a plugin so we have to conditionally set these values
		$chart_args['options']['plugins']['datalabels']['display'] = false;

		if (
			   true == $this->post_meta['labels']
			&& 'treemap' !== $chart_args['type']
			&& 'boxplot' !== $chart_args['type']
			&& 'violin' !== $chart_args['type']
			&& 'venn' !== $chart_args['type']
			&& 'euler' !== $chart_args['type']
		) {
			$chart_args['options']['plugins']['datalabels'] = array_merge(
				$defaults['plugins']['datalabels'],
				[ 'display' => 'auto' ]
			);
		}

		if ( $theme ) {
			$chart_args = m_chart()->array_merge_recursive( $chart_args, $theme );
		}

		// Expose the full resolved color palette so plugins can use it
		$chart_args['colors'] = $this->colors;

		$chart_args = apply_filters( 'm_chart_chart_args', $chart_args, $this->post, $this->post_meta, $this->args );

		// Re-index the datasets so the list is always a JSON array
		// Skipped null sets upstream can leave non-sequential keys which json_encode would turn into an object and crash Chart.js
		// Only the outer order is re-keyed so each dataset keeps its own label and data
		if ( isset( $chart_args['data']['datasets'] ) ) {
			$chart_args['data']['datasets'] = array_values( $chart_args['data']['datasets'] );
		}

		// Same treatment for the labels
		// A filter that unsets entries would otherwise leave non-sequential keys
		// Only act when it's a flat list since the LABELS_BOTH map is intentionally associative
		if ( isset( $chart_args['data']['labels'] ) && is_array( $chart_args['data']['labels'] ) && ! isset( $chart_args['data']['labels'][ M_Chart_Parse::LABELS_FIRST_ROW ] ) ) {
			$chart_args['data']['labels'] = array_values( $chart_args['data']['labels'] );
		}

		// Set the cache, we'll regenerate this when someone updates the post
		if ( $cache ) {
			wp_cache_set( $cache_key, $chart_args, m_chart()->slug );
		}

		// Clear out all of the class vars so the next chart instance starts fresh
		// The palette and point styles go back to the defaults so a theme without its own doesn't inherit the previous chart's
		$this->args      = null;
		$this->post      = null;
		$this->post_meta = null;
		$this->colors    = self::get_colors_defaults();
		$this->points    = self::get_points_defaults();

		return $chart_args;
	}

	/**
	 * Build chart args for a chart from post meta you supply, without touching the cache or the instance state
	 *
	 * The admin preview uses this with unsaved meta, plugins use it to see what a chart would look like with masked or modified meta
	 * The shared M_Chart_Parse instance is driven as with every render, and left the way it was found
	 *
	 * @param WP_Post|int $post      the chart post or its ID (a stub WP_Post with ID 0 is fine for an unsaved chart)
	 * @param array       $post_meta validated chart post meta to build from
	 * @param array       $args      optional chart args to override the defaults
	 *
	 * @return array complete chart args, or an empty array when the post can't be resolved
	 */
	public function get_chart_args_for_meta( $post, array $post_meta, array $args = [] ) {
		if ( ! $post instanceof WP_Post ) {
			$post = absint( $post ) ? get_post( absint( $post ) ) : null;
		}

		if ( ! $post instanceof WP_Post ) {
			return [];
		}

		$saved = [ $this->args, $this->post, $this->post_meta, $this->colors, $this->points ];

		// The shared parser is put back as it was found too, so this can be called in the middle of another render
		$parser_state = get_object_vars( m_chart()->parse() );

		$this->args      = wp_parse_args( $args, m_chart()->get_chart_default_args );
		$this->post      = $post;
		$this->post_meta = $post_meta;

		try {
			return $this->get_chart_args( $post->ID, $this->args, true, false );
		} finally {
			[ $this->args, $this->post, $this->post_meta, $this->colors, $this->points ] = $saved;

			foreach ( $parser_state as $property => $value ) {
				m_chart()->parse()->$property = $value;
			}
		}
	}

	/**
	 * Hook to the m_chart_update_post_meta action and drop the chart args cache
	 *
	 * The cache used to be rebuilt here from the raw parsed meta, which ran before other plugins had saved
	 * their related meta and skipped the m_chart_get_post_meta filters
	 * Flushing instead lets the next front end request rebuild through the full get_post_meta() path
	 *
	 * @param int $post_id WP post ID of the post you want chart args for
	 * @param array $parsed_meta the parsed chart meta passed by the action hook
	 */
	public function m_chart_update_post_meta( $post_id, $parsed_meta ) {
		m_chart()->flush_chart_args_cache( $post_id );
	}

	/**
	 * Hook to the m_chart_image_support filter and indicate that Chart.js supports images
	 *
	 * @param string $supports_images yes/no whether the library supports image generation
	 * @param string $library the library in question
	 *
	 * @return string $supports_images yes/no whether the library supports image generation
	 */
	public function m_chart_image_support( $supports_images, $library ) {
		if ( $library != $this->library ) {
			return $supports_images;
		}

		return 'yes';
	}

	/**
	 * Returns the value labels array
	 *
	 * @return array an array of the value labels needed for the active chart
	 */
	public function get_value_labels_array() {
		$value_labels = m_chart()->parse()->value_labels;

		// In LABELS_BOTH mode value_labels is an associative map keyed by first_row / first_column
		// We must return the relevant sub-array as a flat list
		// Gating on the position (rather than isset of one sub-key) avoids returning the whole map when a side has no labels
		// e.g. an empty A1 with a value in B1 - returning the map there would json_encode to an object and crash Chart.js (n.slice)
		if ( M_Chart_Parse::LABELS_BOTH === m_chart()->parse()->value_labels_position ) {
			$label_key = M_Chart_Parse::PARSE_ROWS == $this->post_meta['parse_in']
				? M_Chart_Parse::LABELS_FIRST_ROW
				: M_Chart_Parse::LABELS_FIRST_COLUMN;

			return $value_labels[ $label_key ] ?? [];
		}

		return $value_labels;
	}

	/**
	 * Handle adding units to axis labels and/or flipping axis labels on bar chart
	 *
	 * @param array the current array of chart args
	 *
	 * @return array the chart args array with axis labels (and units) added to it
	 */
	public function add_axis_labels( $chart_args ) {
		// Force tick + axis-title text color so dark text always passes WCAG 2.1 AA contrast
		$chart_args['options']['scales']['x']['ticks']['color'] = '#222222';
		$chart_args['options']['scales']['y']['ticks']['color'] = '#222222';

		$chart_args['options']['scales']['x']['title'] = [
			'color'   => '#222222',
			'display' => '' == $this->post_meta['x_title'] ? false : true,
			'text'    => $this->canvas_text( $this->post_meta['x_title'] ),
		];

		// We've got x axis units so we'll add them to the axis label
		if ( '' != $this->post_meta['x_units'] ) {
			$units = get_term_by( 'slug', $this->post_meta['x_units'], m_chart()->slug . '-units' );

			// The unit can be missing if its term was deleted or the meta didn't come through the editor
			if ( $units instanceof WP_Term ) {
				$chart_args['options']['scales']['x']['title']['display'] = true;

				$unit_name = $this->unit_text( $units->name );
				$x_units   = '' != $this->post_meta['x_title'] ? ' (' . $unit_name . ')' : $unit_name;

				$chart_args['options']['scales']['x']['title']['text'] .= $x_units;
			}
		}

		$chart_args['options']['scales']['y']['title'] = [
			'color'   => '#222222',
			'display' => '' == $this->post_meta['y_title'] ? false : true,
			'text'    => $this->canvas_text( $this->post_meta['y_title'] ),
		];

		// We've got y axis units so we'll add them to the axis label
		if ( '' != $this->post_meta['y_units'] ) {
			$units = get_term_by( 'slug', $this->post_meta['y_units'], m_chart()->slug . '-units' );

			// The unit can be missing if its term was deleted or the meta didn't come through the editor
			if ( $units instanceof WP_Term ) {
				$chart_args['options']['scales']['y']['title']['display'] = true;

				$unit_name = $this->unit_text( $units->name );
				$y_units   = '' != $this->post_meta['y_title'] ? ' (' . $unit_name . ')' : $unit_name;

				$chart_args['options']['scales']['y']['title']['text'] .= $y_units;
			}
		}

		return $chart_args;
	}

	/**
	 * Handle adding data sets to the chart args
	 *
	 * @param array the current array of chart args
	 *
	 * @return array the chart args array with data sets added to it
	 */
	public function add_data_sets( $chart_args ) {
		// When Chart.js encounters an empty data value it stops so we set them to NULL
		$data_array = array_map( [ $this, 'fix_null_values' ], m_chart()->parse()->set_data );
		$raw_data   = m_chart()->parse()->raw_data;

		if ( 'boxplot' === $this->post_meta['type'] || 'violin' === $this->post_meta['type'] ) {
			$sheets    = isset( $this->post_meta['data']['sets'] ) && is_array( $this->post_meta['data']['sets'] ) ? $this->post_meta['data']['sets'] : [];
			$set_names = isset( $this->post_meta['set_names'] ) ? $this->post_meta['set_names'] : [];
			$parse_in  = $this->post_meta['parse_in'];

			$primary_categories = null;
			$datasets           = [];

			foreach ( $sheets as $sheet_index => $sheet ) {
				$rows = ( 'columns' === $parse_in ) ? $this->transpose_sheet( $sheet ) : $sheet;
				$rows = $this->strip_empty_rows( $rows );

				$categories     = [];
				$values_array   = [];
				$dataset_prefix = '';
				$dataset_suffix = '';
				$affixes_set    = false;

				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}

					$category = isset( $row[0] ) ? trim( (string) $row[0] ) : '';
				
					if ( '' === $category ) {
						continue;
					}

					$values = [];
					$cell_count = count( $row );
					
					for ( $i = 1; $i < $cell_count; $i++ ) {
						$cell = isset( $row[ $i ] ) ? (string) $row[ $i ] : '';
					
						if ( '' === trim( $cell ) ) {
							continue;
						}

						$parsed = m_chart()->parse()->parse_data_point( $cell );
					
						if ( null === $parsed->value ) {
							continue;
						}

						$values[] = (float) $parsed->value;

						if ( ! $affixes_set ) {
							$dataset_prefix = $parsed->prefix;
							$dataset_suffix = $parsed->suffix;
							$affixes_set    = true;
						}
					}

					if ( empty( $values ) ) {
						continue;
					}

					$categories[]   = $category;
					$values_array[] = $values;
				}

				if ( empty( $values_array ) ) {
					continue;
				}

				if ( null === $primary_categories ) {
					$primary_categories = $categories;
				}

				// Pass raw value arrays to the library so it computes both stats AND the KDE
				// The violin controller needs the KDE to draw its density curve
				$datasets[] = [
					'label'               => isset( $set_names[ $sheet_index ] ) && '' !== $set_names[ $sheet_index ] ? $set_names[ $sheet_index ] : ( 'Sheet ' . ( $sheet_index + 1 ) ),
					'data'                => $values_array,
					'mChartIsBoxplot'     => true,
					'mChartDatasetPrefix' => $dataset_prefix,
					'mChartDatasetSuffix' => $dataset_suffix,
				];
			}

			$chart_args['data']['labels']   = null !== $primary_categories ? $primary_categories : [];
			$chart_args['data']['datasets'] = $datasets;

			return $chart_args;
		}

		if ( 'treemap' === $this->post_meta['type'] ) {
			$raw_sheet = isset( $this->post_meta['data']['sets'][0] ) ? $this->post_meta['data']['sets'][0] : [];
			$hierarchy = $this->build_treemap_hierarchy( $raw_sheet, $this->post_meta['parse_in'] );

			if ( null !== $hierarchy ) {
				$treemap_defaults = self::get_treemap_dataset_defaults();
				$treemap_defaults['captions']['display'] = true;
				$treemap_defaults['labels']['display']   = (bool) $this->post_meta['labels'];

				$dataset_defaults = apply_filters(
					'm_chart_treemap_dataset_defaults',
					$treemap_defaults,
					$this->post,
					$this->args
				);

				$chart_args['data']['labels']   = [];
				$chart_args['data']['datasets'] = [
					array_merge(
						$dataset_defaults,
						[
							'tree'                      => $hierarchy['tree'],
							'key'                       => $hierarchy['key'],
							'groups'                    => $hierarchy['groups'],
							'mChartIsTreemap'           => true,
							'mChartTreemapHierarchical' => true,
							'mChartTopGroupField'       => $hierarchy['top_field'],
							'mChartDatasetPrefix'       => $hierarchy['dataset_prefix'],
							'mChartDatasetSuffix'       => $hierarchy['dataset_suffix'],
						]
					),
				];

				return $chart_args;
			}

			$tree = [];

			foreach ( $chart_args['data']['labels'] as $key => $label ) {
				if ( ! isset( $data_array[ $key ] ) ) {
					continue;
				}

				// raw_data entries are M_Chart_Parsed_Data_Point objects produced by parse_data_point()
				$raw = isset( $raw_data[ $key ] ) && $raw_data[ $key ] instanceof M_Chart_Parsed_Data_Point ? $raw_data[ $key ] : null;

				$tree[] = [
					'label'  => $label,
					'value'  => is_numeric( $data_array[ $key ] ) ? (float) $data_array[ $key ] : 0,
					'prefix' => $raw ? $raw->prefix : '',
					'suffix' => $raw ? $raw->suffix : '',
					'text'   => $raw ? $raw->text : null,
				];
			}

			$treemap_defaults = self::get_treemap_dataset_defaults();
			// Flat (single-level) data — captions don't render, so reset
			// the array to just the off flag and let the styling drop
			$treemap_defaults['captions']           = [ 'display' => false ];
			$treemap_defaults['labels']['display']  = (bool) $this->post_meta['labels'];

			$dataset_defaults = apply_filters(
				'm_chart_treemap_dataset_defaults',
				$treemap_defaults,
				$this->post,
				$this->args
			);

			$chart_args['data']['labels']   = [];
			$chart_args['data']['datasets'] = [
				array_merge(
					$dataset_defaults,
					[
						'tree'            => $tree,
						'key'             => 'value',
						'rawData'         => $tree,
						'mChartIsTreemap' => true,
					]
				),
			];

			return $chart_args;
		}

		if ( 'venn' === $this->post_meta['type'] || 'euler' === $this->post_meta['type'] ) {
			$raw_sheet = isset( $this->post_meta['data']['sets'][0] ) ? $this->post_meta['data']['sets'][0] : [];
			$venn      = $this->build_venn_regions( $raw_sheet, $this->post_meta['parse_in'], 'euler' === $this->post_meta['type'] );

			$dataset_defaults = apply_filters(
				'm_chart_venn_dataset_defaults',
				self::get_venn_dataset_defaults(),
				$this->post,
				$this->args
			);

			// The venn library reads set-name labels from scales.y.ticks and in-region value labels from scales.x.ticks
			// These ticks keys are the ONLY scale config safe to set — the controller owns the actual (hidden) scales
			// and any axis/min/max config here would corrupt its layout math
			$chart_args['options']['scales'] = [
				'x' => [
					'ticks' => [
						'display' => (bool) $this->post_meta['labels'],
						'color'   => '#222222',
					],
				],
				'y' => [
					'ticks' => [
						'display' => true,
						'color'   => '#222222',
						'font'    => [ 'weight' => 'bold' ],
					],
				],
			];

			$chart_args['data']['labels']   = $venn ? $venn['labels'] : [];
			$chart_args['data']['datasets'] = [
				array_merge(
					$dataset_defaults,
					[
						'data'                => $venn ? $venn['regions'] : [],
						'mChartIsVenn'        => true,
						'mChartVennSets'      => $venn ? $venn['sets'] : [],
						'mChartVennMeta'      => $venn ? $venn['meta'] : [],
						'mChartDatasetPrefix' => $venn ? $venn['dataset_prefix'] : '',
						'mChartDatasetSuffix' => $venn ? $venn['dataset_suffix'] : '',
					]
				),
			];

			return $chart_args;
		}

		if (
			   'pie' == $this->post_meta['type']
			|| 'doughnut' == $chart_args['type']
			|| 'polar' == $this->post_meta['type']
			|| M_Chart_Parse::LABELS_BOTH != m_chart()->parse()->value_labels_position
			&& (
				   'scatter' != $this->post_meta['type']
				&& 'bubble' != $this->post_meta['type']
				&& 'radar' != $this->post_meta['type']
				&& 'radar-area' != $this->post_meta['type']
			)
		) {
			// Only pie, doughnut and polar get here with names along both edges of the sheet, the layout of a line or column chart
			// The parser then hands back a list of values per series and these types draw one series, so the first one kept is drawn
			// A list of values where Chart.js expects a value is a blank pie and an error in a polar chart
			if ( M_Chart_Parse::LABELS_BOTH == m_chart()->parse()->value_labels_position ) {
				$first_series = array_key_first( $data_array );

				$raw_data   = null !== $first_series && isset( $raw_data[ $first_series ] ) ? array_values( (array) $raw_data[ $first_series ] ) : [];
				$data_array = null !== $first_series ? array_values( (array) $data_array[ $first_series ] ) : [];
			}

			foreach ( $chart_args['data']['labels'] as $key => $label ) {
				if ( isset( $data_array[ $key ] ) ) {
					$chart_args['data']['datasets'][0]['data'][]    = $data_array[ $key ];
					$chart_args['data']['datasets'][0]['rawData'][] = isset( $raw_data[ $key ] ) ? $raw_data[ $key ] : '';
				}
			}
		} elseif (
			   'radar' == $this->post_meta['type']
			|| 'radar-area' == $this->post_meta['type']
		) {
			$set_names   = $this->post_meta['set_names'];
			$many_sheets = 1 < count( $this->post_meta['data']['sets'] );
			$label_key   = ( M_Chart_Parse::PARSE_ROWS == $this->post_meta['parse_in'] ) ? M_Chart_Parse::LABELS_FIRST_COLUMN : M_Chart_Parse::LABELS_FIRST_ROW;
			$datasets    = [];

			foreach ( $this->post_meta['data']['sets'] as $key => $data ) {
				$parse = m_chart()->parse()->parse_data( $data, $this->post_meta['parse_in'], m_chart()->parse_text_mode( 'chartjs' ) );

				$data_array = array_map( [ $this, 'fix_null_values' ], $parse->set_data );
				$sheet_name = isset( $set_names[ $key ] ) ? $set_names[ $key ] : 'Sheet 1';

				// A label and a value on every line is one shape, named after the sheet
				if ( M_Chart_Parse::LABELS_BOTH != $parse->value_labels_position ) {
					$datasets[] = [
						'label'   => $sheet_name,
						'data'    => $data_array,
						'rawData' => $parse->raw_data,
					];

					continue;
				}

				// Names along both edges is the layout of a line or column chart, a series on every line and each one its own shape
				// The parser hands back a list of values per series there, and Chart.js throws when a point is a list
				foreach ( $data_array as $series => $values ) {
					$series_name = $parse->value_labels[ $label_key ][ $series ] ?? '';

					// With several sheets the sheet name goes in front, two sheets can hold a series of the same name
					if ( '' === $series_name ) {
						$series_name = $sheet_name;
					} elseif ( $many_sheets ) {
						$series_name = $sheet_name . ': ' . $series_name;
					}

					$datasets[] = [
						'label'   => $series_name,
						'data'    => array_values( (array) $values ),
						'rawData' => isset( $parse->raw_data[ $series ] ) ? array_values( (array) $parse->raw_data[ $series ] ) : [],
					];
				}
			}

			// Left unset when no sheet held anything to draw, the caller then adds the empty data set Chart.js needs
			if ( [] !== $datasets ) {
				$chart_args['data']['datasets'] = $datasets;
			}
		} elseif ( 'scatter' == $this->post_meta['type'] ) {
			$set_names = $this->post_meta['set_names'];

			foreach ( $this->post_meta['data']['sets'] as $key => $data ) {
				$parse = m_chart()->parse()->parse_data( $data, $this->post_meta['parse_in'], m_chart()->parse_text_mode( 'chartjs' ) );

				$data_array = array_map( [ $this, 'fix_null_values' ], $parse->set_data );

				$new_data_array = [];

				if ( M_Chart_Parse::LABELS_BOTH == $parse->value_labels_position ) {
					if ( M_Chart_Parse::PARSE_COLUMNS == $this->post_meta['parse_in'] ) {
						// PARSE_COLUMNS: set_data is [x_values_array, y_values_array] — zip by index
						foreach ( ( $data_array[0] ?? [] ) as $i => $x ) {
							$new_data_array[] = [
								'x'     => $x,
								'y'     => $data_array[1][ $i ],
								'label' => $parse->value_labels[ M_Chart_Parse::LABELS_FIRST_COLUMN ][ $i ] ?? '',
							];
						}
					} else {
						// PARSE_ROWS: set_data is [[x1,y1], [x2,y2], ...] — one entry per point
						foreach ( $data_array as $data_key => $data ) {
							$new_data_array[] = [
								'x'     => $data[0],
								'y'     => $data[1],
								'label' => $parse->value_labels[ M_Chart_Parse::LABELS_FIRST_COLUMN ][ $data_key ] ?? '',
							];
						}
					}
				} else {
					$lines = self::get_data_lines_per_series( 'scatter' );

					foreach ( $data_array as $data_key => $data ) {
						if ( $data_key % $lines ) {
							continue;
						}

						if ( ! isset( $data_array[ $data_key + 1 ] ) ) {
							continue;
						}

						$new_data_array[] = [
							'x' => $data,
							'y' => $data_array[ $data_key + 1 ],
						];
					}
				}

				$chart_args['data']['datasets'][ $key ] = [
					'label'   => isset( $set_names[ $key ] ) ? $set_names[ $key ] : 'Sheet 1',
					'data'    => $new_data_array,
					'rawData' => $parse->raw_data,
				];
			}
		} elseif ( 'bubble' == $this->post_meta['type'] ) {
			$set_names = $this->post_meta['set_names'];

			foreach ( $this->post_meta['data']['sets'] as $key => $data ) {
				$parse = m_chart()->parse()->parse_data( $data, $this->post_meta['parse_in'], m_chart()->parse_text_mode( 'chartjs' ) );

				$data_array = array_map( [ $this, 'fix_null_values' ], $parse->set_data );

				$new_data_array = [];

				if ( M_Chart_Parse::LABELS_BOTH == $parse->value_labels_position ) {
					if ( M_Chart_Parse::PARSE_COLUMNS == $this->post_meta['parse_in'] ) {
						// PARSE_COLUMNS: set_data is [x_values_array, y_values_array, r_values_array] — zip by index
						foreach ( $data_array[0] as $i => $x ) {
							$new_data_array[] = [
								'x'     => $x,
								'y'     => $data_array[1][ $i ],
								'r'     => $data_array[2][ $i ],
								'label' => $parse->value_labels[ M_Chart_Parse::LABELS_FIRST_COLUMN ][ $i ] ?? '',
							];
						}
					} else {
						// PARSE_ROWS: set_data is [[x1,y1,r1], [x2,y2,r2], ...] — one entry per point
						foreach ( $data_array as $data_key => $data ) {
							$new_data_array[] = [
								'x'     => $data[0],
								'y'     => $data[1],
								'r'     => $data[2],
								'label' => $parse->value_labels[ M_Chart_Parse::LABELS_FIRST_COLUMN ][ $data_key ] ?? '',
							];
						}
					}
				} else {
					$lines = self::get_data_lines_per_series( 'bubble' );

					foreach ( $data_array as $data_key => $data ) {
						if ( $data_key % $lines ) {
							continue;
						}

						if ( ! isset( $data_array[ $data_key + 1 ] ) || ! isset( $data_array[ $data_key + 2 ] ) ) {
							continue;
						}

						$new_data_array[] = [
							'x' => $data,
							'y' => $data_array[ $data_key + 1 ],
							'r' => $data_array[ $data_key + 2 ],
						];
					}
				}

				$chart_args['data']['datasets'][ $key ] = [
					'label'   => isset( $set_names[ $key ] ) ? $set_names[ $key ] : 'Sheet 1',
					'data'    => $new_data_array,
					'rawData' => $parse->raw_data,
				];
			}
		} else {
			$set_data = [];

			$label_key = ( $this->post_meta['parse_in'] == M_Chart_Parse::PARSE_ROWS ) ? M_Chart_Parse::LABELS_FIRST_COLUMN : M_Chart_Parse::LABELS_FIRST_ROW;

			foreach ( $data_array as $key => $data_chunk ) {
				$set_data[ $key ] = [
					'label'   => m_chart()->parse()->value_labels[ $label_key ][ $key ] ?? '',
					'data'    => [],
					'rawData' => isset( $raw_data[ $key ] ) ? $raw_data[ $key ] : [],
				];

				if ( is_array( $data_chunk ) ) {
					foreach ( $data_chunk as $data ) {
						$set_data[ $key ]['data'][] = $data;
					}
				} else {
					$set_data[ $key ]['data'] = [];
				}
			}

			$chart_args['data']['datasets'] = $set_data;
		}

		return $chart_args;
	}

	/**
	 * Hook to the m_chart_iframe_scripts filter and add additional scripts if needed
	 *
	 * @param array $scripts an array of scripts needed for the iframe to render the chart
	 * @param int $post_id WP post ID of the chart being displayed
	 *
	 * @return array $scripts an array of scripts needed for the iframe to render the chart
	 */
	public function m_chart_iframe_scripts( $scripts, $post_id ) {
		$post_meta = m_chart()->get_post_meta( $post_id );

		// If Chart.js isn't the library type, or a plugin renders this chart without Chart.js, we'll stop here
		if ( $post_meta['library'] != $this->library || ! m_chart()->render_uses_chartjs( $post_id, $post_meta ) ) {
			return $scripts;
		}

		return array_merge( $scripts, array_keys( $this->get_chartjs_plugins( $post_id, $post_meta, 'iframe' ) ) );
	}

	/**
	 * Whether this library's charts keep text exactly as typed (see M_Chart::library_paints_plain_text())
	 *
	 * @return bool
	 */
	private function paints_plain_text() {
		return m_chart()->library_paints_plain_text( 'chartjs' );
	}

	/**
	 * A stored subtitle or axis title as the text to paint on the canvas
	 *
	 * These are stored HTML encoded and the canvas paints characters, not HTML, so they are decoded and nothing else
	 *
	 * @param string $string a stored text field
	 *
	 * @return string
	 */
	private function canvas_text( $string ) {
		return $this->paints_plain_text() ? M_Chart::decode_text( $string ) : $this->esc_title( $string );
	}

	/**
	 * The stored source name as the text to paint on the canvas
	 *
	 * It was passed on still HTML encoded before 2.4, which painted "R&D" as "R&amp;D"
	 *
	 * @param string $string the stored source name
	 *
	 * @return string
	 */
	private function source_text( $string ) {
		return $this->paints_plain_text() ? M_Chart::decode_text( $string ) : $string;
	}

	/**
	 * A unit term's name as the text to paint on the canvas
	 *
	 * WordPress stores term names HTML encoded
	 *
	 * @param string $string the term name
	 *
	 * @return string
	 */
	private function unit_text( $string ) {
		return $this->paints_plain_text() ? M_Chart::decode_text( $string ) : $string;
	}

	/**
	 * The chart's title as the text to paint on the canvas
	 *
	 * WordPress treats a post title as HTML, so real tags are dropped first and what is left is decoded
	 * esc_title() decodes first, which turns a title typed as "&lt;b&gt;" into a tag and then deletes it
	 *
	 * @param string $title the post title after the_title filters
	 *
	 * @return string
	 */
	private function title_text( $title ) {
		if ( ! $this->paints_plain_text() ) {
			return $this->esc_title( $title );
		}

		$title = M_Chart::decode_text( wp_strip_all_tags( (string) $title ) );

		// the_title has been through wptexturize(), which turns " - " and "--" into dashes
		// Putting the hyphen back shows what was typed, and keeps existing titles looking the way they always have
		return str_replace( [ '—', '–' ], '-', $title );
	}

	/**
	 * Helper function escapes and modifies text/title values
	 *
	 * Only used when chart text is not kept as typed (the m_chart_library_paints_plain_text filter returns false)
	 * It was written for Highcharts: the <br /> markers are Highcharts line breaks, which Chart.js paints literally
	 *
	 * @param string a string you want to use in Chart.js
	 *
	 * @return string an escaped and modified string
	 */
	public function esc_title( $string ) {
		$string = html_entity_decode( $string, ENT_QUOTES );

		$find = [
			"\n",
			"\r",
			'<br><br>',
			'—',
			'–',
		];

		$replace = [
			'<br />',
			'<br />',
			'<br />',
			'-',
			'-',
		];

		$string = str_replace( $find, $replace, $string );

		// Strip any markup that entity-decoding may have resurrected
		// keep only the <br /> line break markers this method intentionally emits
		// wp_strip_all_tags rather than wp_kses since wp_kses re-encodes entities (& becomes &amp;)
		// and Chart.js paints these strings with fillText which does no HTML decoding
		// The markers hide behind a token during the strip since strip_tags would eat them (and any null byte placeholder)
		$string = str_replace( '<br />', '{{m-chart-br}}', $string );
		$string = wp_strip_all_tags( $string );
		$string = str_replace( '{{m-chart-br}}', '<br />', $string );

		return $string;
	}

	/**
	 * Helper function sets empty values to NULL so that Chart.js handles them correctly
	 *
	 * @param string/int a data value
	 *
	 * @return int/null the integer value or NULL if the value was not numeric
	 */
	public function fix_null_values( $value ) {
		if ( is_array( $value ) ) {
			return array_map( [ $this, 'fix_null_values' ], $value );
		}

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Detect and build a hierarchical tree config for a treemap from a raw spreadsheet
	 * Returns null when the sheet is flat (<=2 columns/rows after orientation normalization) so the caller can fall through to the existing flat treemap path
	 *
	 * @param array  $sheet    Raw sheet, array of rows in Jspreadsheet getData() shape
	 * @param string $parse_in 'rows' or 'columns'
	 *
	 * @return array|null { 'tree', 'key', 'groups', 'top_field', 'dataset_prefix', 'dataset_suffix' } or null
	 */
	public function build_treemap_hierarchy( $sheet, $parse_in ) {
		if ( ! is_array( $sheet ) || count( $sheet ) < 2 ) {
			return null;
		}

		$rows = ( 'columns' === $parse_in ) ? $this->transpose_sheet( $sheet ) : $sheet;

		$rows = array_values( array_filter( $rows, function( $r ) {
			if ( ! is_array( $r ) ) {
				return false;
			}
			foreach ( $r as $c ) {
				if ( '' !== trim( (string) $c ) ) {
					return true;
				}
			}
			return false;
		} ) );

		if ( count( $rows ) < 2 ) {
			return null;
		}

		// Effective column count: the rightmost column with any non-empty cell across all rows
		// Jspreadsheet pads sheets out to a minimum width (37 cols by default)
		// A raw max-width reading would include trailing padding columns that aren't real .data
		$col_count = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			for ( $i = count( $row ) - 1; $i >= 0; $i-- ) {
				if ( '' !== trim( (string) $row[ $i ] ) ) {
					if ( $i + 1 > $col_count ) {
						$col_count = $i + 1;
					}
					break;
				}
			}
		}

		if ( $col_count < 3 ) {
			return null;
		}

		// Header detection — empty top-left cell signals "row 0 contains field-name headers"
		// Mirrors the LABELS_BOTH convention used by line/bar/scatter chart types
		$has_headers = isset( $rows[0][0] ) && '' === trim( (string) $rows[0][0] );

		if ( $has_headers ) {
			$headers      = array_map( function( $h ) { return trim( (string) $h ); }, $rows[0] );
			$data_rows    = array_slice( $rows, 1 );
			$value_field  = isset( $headers[ $col_count - 1 ] ) && '' !== $headers[ $col_count - 1 ] ? $headers[ $col_count - 1 ] : 'value';
			$group_fields = [];

			// Outermost group field (col 0) is always synthesized
			// The corner cell IS the empty-headers signal so there's no name there to read
			$group_fields[] = 'group_1';

			// Inner grouping fields (cols 1..col_count-2) take their names from row 0
			for ( $i = 1; $i < $col_count - 1; $i++ ) {
				$group_fields[] = isset( $headers[ $i ] ) && '' !== $headers[ $i ] ? $headers[ $i ] : 'group_' . ( $i + 1 );
			}
		} else {
			$data_rows    = $rows;
			$value_field  = 'value';
			$group_fields = [];

			for ( $i = 0; $i < $col_count - 1; $i++ ) {
				$group_fields[] = 'group_' . ( $i + 1 );
			}
		}

		$group_fields = $this->disambiguate_field_names( $group_fields, $value_field );

		$tree           = [];
		$dataset_prefix = '';
		$dataset_suffix = '';
		$affixes_set    = false;

		foreach ( $data_rows as $row ) {
			$entry = [];
			$skip  = false;

			for ( $i = 0; $i < $col_count - 1; $i++ ) {
				$cell = isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
				
				if ( '' === $cell ) {
					$skip = true;
					break;
				}
				
				$entry[ $group_fields[ $i ] ] = $cell;
			}

			if ( $skip ) {
				continue;
			}

			$value_cell = isset( $row[ $col_count - 1 ] ) ? (string) $row[ $col_count - 1 ] : '';
			$parsed     = m_chart()->parse()->parse_data_point( $value_cell );

			if ( null === $parsed->value ) {
				continue;
			}

			$entry[ $value_field ] = (float) $parsed->value;
			$entry['prefix']       = $parsed->prefix;
			$entry['suffix']       = $parsed->suffix;

			if ( ! $affixes_set ) {
				$dataset_prefix = $parsed->prefix;
				$dataset_suffix = $parsed->suffix;
				$affixes_set    = true;
			}

			$tree[] = $entry;
		}

		if ( empty( $tree ) ) {
			return null;
		}

		return [
			'tree'           => $tree,
			'key'            => $value_field,
			'groups'         => $group_fields,
			'top_field'      => $group_fields[0],
			'dataset_prefix' => $dataset_prefix,
			'dataset_suffix' => $dataset_suffix,
		];
	}

	/**
	 * Build the venn/euler region data from the raw spreadsheet sheet
	 *
	 * Two shapes are supported and detected from the data:
	 * - Region rows: two columns of [set combo, value] where the combo cell joins set names with &
	 *   e.g. ['Soccer', 12], ['Tennis', 8], ['Soccer & Tennis', 3]
	 *   Values are the exclusive counts for each region exactly as they should display
	 * - Membership lists: one row per set with the set name in the first cell and its member
	 *   names in the cells after it (the same row-per-entity shape boxplot uses)
	 *   Exclusive region counts are computed from the shared member names
	 *
	 * The output honors the chartjs-chart-venn layout contract:
	 * - All 2^n - 1 regions are present, zero-filled when absent from the data
	 *   The library derives the set count as log2(length + 1) so a partial list is a hard error
	 * - Regions are ordered degree-ascending then lexicographic by set index
	 *   The library maps region i to layout slot i and ignores the sets arrays for positioning
	 * - labels leads with the n set names in set order followed by the ' ∩ ' joined region names
	 *   The library reads set-name labels from labels[0..n-1]
	 *
	 * @param array  $sheet     raw spreadsheet data (rows of cells)
	 * @param string $parse_in  rows or columns
	 * @param bool   $for_euler when true sets with a zero total are dropped since they would
	 *                          produce degenerate radius-0 circles in the euler layout
	 *
	 * @return array|null sets/labels/regions/meta/dataset affixes, or null when the sheet is unusable
	 */
	public function build_venn_regions( $sheet, $parse_in, $for_euler = false ) {
		if ( ! is_array( $sheet ) || ! count( $sheet ) ) {
			return null;
		}

		$rows = ( 'columns' === $parse_in ) ? $this->transpose_sheet( $sheet ) : $sheet;
		$rows = $this->strip_empty_rows( $rows );

		if ( ! count( $rows ) ) {
			return null;
		}

		// Effective column count: the rightmost column with any non-empty cell across all rows
		// Jspreadsheet pads sheets out to a minimum width so a raw width reading would include padding
		$col_count = 0;

		foreach ( $rows as $row ) {
			for ( $i = count( $row ) - 1; $i >= 0; $i-- ) {
				if ( '' !== trim( (string) $row[ $i ] ) ) {
					if ( $i + 1 > $col_count ) {
						$col_count = $i + 1;
					}

					break;
				}
			}
		}

		if ( $col_count < 1 ) {
			return null;
		}

		// Region-rows detection: exactly two effective columns and every second cell contains a number
		$is_region_rows = 2 === $col_count;

		if ( $is_region_rows ) {
			foreach ( $rows as $row ) {
				$point = m_chart()->parse()->parse_data_point( isset( $row[1] ) ? $row[1] : '' );

				if ( ! $point->is_numeric() ) {
					$is_region_rows = false;
					break;
				}
			}
		}

		$set_names      = [];
		$region_values  = [];
		$region_members = [];
		$dataset_prefix = '';
		$dataset_suffix = '';
		$affixes_set    = false;

		if ( $is_region_rows ) {
			foreach ( $rows as $row ) {
				$combo = array_values( array_filter( array_map( 'trim', explode( '&', (string) $row[0] ) ), 'strlen' ) );

				if ( ! count( $combo ) ) {
					continue;
				}

				// The library supports at most five sets so the first five distinct names win
				// Rows referencing a dropped set are skipped entirely
				$skip = false;

				foreach ( $combo as $name ) {
					if ( isset( $set_names[ $name ] ) ) {
						continue;
					}

					if ( count( $set_names ) >= 5 ) {
						$skip = true;
						break;
					}

					$set_names[ $name ] = true;
				}

				if ( $skip ) {
					continue;
				}

				$point = m_chart()->parse()->parse_data_point( $row[1] );
				$key   = $this->venn_region_key( $combo );

				$region_values[ $key ] = ( isset( $region_values[ $key ] ) ? $region_values[ $key ] : 0 ) + (float) $point->value;

				if ( ! $affixes_set && ( '' !== $point->prefix || '' !== $point->suffix ) ) {
					$dataset_prefix = $point->prefix;
					$dataset_suffix = $point->suffix;
					$affixes_set    = true;
				}
			}
		} else {
			// Membership lists: each row is one set — name in the first cell, member names after it
			// Same row-per-entity orientation as boxplot; transpose_sheet above already
			// normalized parse_in='columns' (sets down columns, names in row 0) into this shape

			// Element name → the exact combination of sets it belongs to
			$element_sets = [];

			foreach ( $rows as $row ) {
				$name = trim( (string) $row[0] );

				if ( '' === $name ) {
					continue;
				}

				// The library supports at most five sets so the first five distinct names win
				if ( ! isset( $set_names[ $name ] ) ) {
					if ( count( $set_names ) >= 5 ) {
						continue;
					}

					$set_names[ $name ] = true;
				}

				foreach ( array_slice( $row, 1 ) as $cell ) {
					$element = trim( (string) $cell );

					if ( '' === $element ) {
						continue;
					}

					$element_sets[ $element ][ $name ] = true;
				}
			}

			if ( ! count( $set_names ) || ! count( $element_sets ) ) {
				return null;
			}

			// Exclusive region counts from each element's exact membership combination
			foreach ( $element_sets as $element => $memberships ) {
				$key = $this->venn_region_key( array_keys( $memberships ) );

				$region_values[ $key ]    = ( isset( $region_values[ $key ] ) ? $region_values[ $key ] : 0 ) + 1;
				$region_members[ $key ][] = (string) $element;
			}
		}

		$ordered_sets = array_keys( $set_names );

		// Euler sizes circles by their totals so a zero-total set would collapse to a radius-0 circle
		if ( $for_euler ) {
			$totals = array_fill_keys( $ordered_sets, 0 );

			foreach ( $region_values as $key => $value ) {
				foreach ( explode( "\0", $key ) as $name ) {
					if ( isset( $totals[ $name ] ) ) {
						$totals[ $name ] += $value;
					}
				}
			}

			$ordered_sets = array_values( array_filter( $ordered_sets, function( $name ) use ( $totals ) {
				return $totals[ $name ] > 0;
			} ) );
		}

		$set_count = count( $ordered_sets );

		if ( ! $set_count ) {
			return null;
		}

		// Assemble every region in the library's required order (see the docblock)
		$labels  = $ordered_sets;
		$regions = [];
		$meta    = [];

		for ( $degree = 1; $degree <= $set_count; $degree++ ) {
			foreach ( $this->venn_index_combinations( $set_count, $degree ) as $combo ) {
				$names = array_map( function( $i ) use ( $ordered_sets ) {
					return $ordered_sets[ $i ];
				}, $combo );

				$key = $this->venn_region_key( $names );

				$regions[] = [
					'sets'  => $names,
					'value' => isset( $region_values[ $key ] ) ? $region_values[ $key ] : 0,
				];

				$meta[] = [
					'members' => isset( $region_members[ $key ] ) ? $region_members[ $key ] : null,
				];

				if ( $degree > 1 ) {
					$labels[] = implode( ' ∩ ', $names );
				}
			}
		}

		return [
			'sets'           => $ordered_sets,
			'labels'         => $labels,
			'regions'        => $regions,
			'meta'           => $meta,
			'dataset_prefix' => $dataset_prefix,
			'dataset_suffix' => $dataset_suffix,
		];
	}

	/**
	 * Canonical lookup key for a combination of set names
	 * Sorted so the key is order-independent, joined on a null byte which can't appear in cell text
	 *
	 * @param array $names set names
	 *
	 * @return string the canonical key
	 */
	private function venn_region_key( $names ) {
		$names = array_values( array_unique( $names ) );
		sort( $names, SORT_STRING );

		return implode( "\0", $names );
	}

	/**
	 * All size-$degree combinations of the indices 0..$count-1 in lexicographic order
	 *
	 * Combined with the degree-ascending loop in build_venn_regions this produces the fixed
	 * region order chartjs-chart-venn's layouts expect, e.g. for three sets:
	 * [0], [1], [2], [0,1], [0,2], [1,2], [0,1,2]
	 *
	 * @param int $count  number of sets
	 * @param int $degree combination size
	 * @param int $start  first index to consider (used by the recursion)
	 *
	 * @return array array of index arrays
	 */
	private function venn_index_combinations( $count, $degree, $start = 0 ) {
		$out = [];

		if ( 1 === $degree ) {
			for ( $i = $start; $i < $count; $i++ ) {
				$out[] = [ $i ];
			}

			return $out;
		}

		for ( $i = $start; $i <= $count - $degree; $i++ ) {
			foreach ( $this->venn_index_combinations( $count, $degree - 1, $i + 1 ) as $rest ) {
				$out[] = array_merge( [ $i ], $rest );
			}
		}

		return $out;
	}

	/**
	 * Transpose a 2D sheet so columns become rows
	 * Normalizes parse_in='columns' to a row-oriented shape for treemap and venn/euler construction
	 *
	 * @param array $sheet array of rows
	 *
	 * @return array array of rows (transposed)
	 */
	private function transpose_sheet( $sheet ) {
		if ( ! is_array( $sheet ) || empty( $sheet ) ) {
			return [];
		}

		$row_count = count( $sheet );
		$col_count = 0;

		foreach ( $sheet as $row ) {
			if ( is_array( $row ) ) {
				$col_count = max( $col_count, count( $row ) );
			}
		}

		$out = [];

		for ( $c = 0; $c < $col_count; $c++ ) {
			$new_row = [];
			
			for ( $r = 0; $r < $row_count; $r++ ) {
				$new_row[] = isset( $sheet[ $r ][ $c ] ) ? $sheet[ $r ][ $c ] : '';
			}
			
			$out[] = $new_row;
		}

		return $out;
	}

	/**
	 * Ensure no two field names collide and that none collide with the value field
	 * Appends _2, _3, etc as needed to disambiguate
	 *
	 * @param array  $group_fields array of group field names
	 * @param string $value_field  the value field name
	 *
	 * @return array deduplicated group fields
	 */
	private function disambiguate_field_names( $group_fields, $value_field ) {
		$seen = [ $value_field => 1 ];
		$out  = [];

		foreach ( $group_fields as $name ) {
			$candidate = $name;
			$suffix    = 2;

			while ( isset( $seen[ $candidate ] ) ) {
				$candidate = $name . '_' . $suffix;
				$suffix++;
			}

			$seen[ $candidate ] = 1;
			
			$out[] = $candidate;
		}

		return $out;
	}

	/**
	 * Drop fully-empty rows from a 2D sheet (matches the filter used by build_treemap_hierarchy)
	 *
	 * @param array $sheet array of rows
	 *
	 * @return array sheet with empty rows removed and indices reset
	 */
	private function strip_empty_rows( $sheet ) {
		if ( ! is_array( $sheet ) ) {
			return [];
		}

		return array_values( array_filter( $sheet, function( $row ) {
			if ( ! is_array( $row ) ) {
				return false;
			}

			foreach ( $row as $cell ) {
				if ( '' !== trim( (string) $cell ) ) {
					return true;
				}
			}

			return false;
		} ) );
	}

	/**
	 * Helper function takes a hex color value and returns an array of RGB values to match
	 *
	 * @param string a hex color value
	 *
	 * @return array the color as separate RGB values
	 */
	public function hex_to_rgb( $hex ) {
		// Make sure the hex string is a proper hex string
		$hex = preg_replace( '#[^0-9A-Fa-f]#', '', $hex );
		$rgb = [];

		switch ( strlen( $hex ) ) {
			case 6:
				// Full 6-digit hex converts with bitwise ops
				$color_value = hexdec( $hex );

				$rgb['red']   = 0xFF & ( $color_value >> 0x10 );
				$rgb['green'] = 0xFF & ( $color_value >> 0x8 );
				$rgb['blue']  = 0xFF & $color_value;
				break;

			case 3:
				// If shorthand notation we need to do some string manipulations
				$rgb['red']   = hexdec( str_repeat( substr( $hex, 0, 1 ), 2 ) );
				$rgb['green'] = hexdec( str_repeat( substr( $hex, 1, 1 ), 2 ) );
				$rgb['blue']  = hexdec( str_repeat( substr( $hex, 2, 1 ), 2 ) );
				break;

			default:
				// Invalid hex color code so we return false
				return false;
		}

		return $rgb;
	}

	/**
	 * Get all themes available from the various theme directories
	 *
	 * @return array an array of themes
	 */
	public function get_themes() {
		$themes = [];

		foreach ( $this->theme_directories as $directory ) {
			$themes = array_merge( $themes, $this->_get_themes_readdir( $directory ) );
		}

		/**
		 * Filter the Chart.js theme list before it's returned to admin consumers (chart-editor dropdown, settings-page default-theme select)
		 * Extensions can append entries shaped like the built-in theme objects
		 * At minimum `slug` and `name` are required for the dropdowns
		 * `file` and `options` may be empty if the extension applies the theme via the `m_chart_chart_args` filter instead of a theme file on disk
		 *
		 * @param array $themes Array of theme objects ( slug, name, file, options ).
		 */
		return apply_filters( 'm_chart_chartjs_themes', $themes );
	}

	/**
	 * Returns the theme options for a given theme
	 *
	 * @param string a theme slug
	 *
	 * @return array|false the theme's options array or false when not found
	 */
	private function get_theme( $slug ) {
		foreach ( $this->theme_directories as $directory ) {
			if ( ! $themes = $this->_get_themes_readdir( $directory ) ) {
				continue;
			}

			foreach ( $themes as $theme ) {
				if ( $theme->slug == $slug ) {
					return $theme->options;
				}
			}
		}

		return false;
	}

	/**
	 * Get all themes from a given directory
	 *
	 * @param string a path to a server directory
	 *
	 * @return array an array of all the themes available in a given directory
	 */
	private function _get_themes_readdir( $theme_base ) {
		static $cache = [];

		if ( isset( $cache[ $theme_base ] ) ) {
			return $cache[ $theme_base ];
		}

		// Sanity check to make sure we have a real directory
		if ( ! is_dir( $theme_base ) ) {
			return $cache[ $theme_base ] = [];
		}

		$theme_dir = new DirectoryIterator( $theme_base );
		$themes    = [];

		foreach ( $theme_dir as $file ) {
			if ( ! $file->isFile() || ! preg_match( '#\.php$#i', $file->getFilename() ) ) {
				continue;
			}

			$theme_data = implode( '', file( $theme_base . $file ) );

			// Only a file that says it is a theme gets loaded
			// $name starts empty for every file, otherwise one real theme would vouch for every PHP file after it
			$name = '';

			if ( preg_match( '|Theme Name:(.*)$|mi', $theme_data, $header ) ) {
				$name = trim( _cleanup_header_comment( $header[1] ) );
			}

			if ( '' !== $name ) {
				$file    = basename( $file );
				$options = require $theme_base . $file;

				// Skip any theme file that doesn't return an array of options
				if ( ! is_array( $options ) ) {
					continue;
				}

				$themes[ $file ] = (object) [
					'slug'    => substr( $file, 0, -4 ),
					'name'    => $name,
					'file'    => $file,
					'options' => $options,
				];
			}
		}

		asort( $themes );

		$cache[ $theme_base ] = $themes;

		return $themes;
	}
}
