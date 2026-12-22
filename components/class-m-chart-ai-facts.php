<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a chart's data into the plain facts an AI model is asked to describe
 *
 * Everything here is deterministic and makes no outside requests
 * The numbers a model is bad at working out (extremes, change, shares, quartiles) are computed here and handed over as given
 *
 * The data is read from the Chart.js args rather than the sheet, the args are exactly what the chart draws
 */
class M_Chart_AI_Facts {
	// Bumped when the shape of the facts array changes
	const VERSION = 1;

	// How many plotted values are sent before the data is sampled
	const MAX_VALUES = 500;

	// How many member names are listed for one region of a venn or euler chart
	const MAX_MEMBERS = 20;

	// How many labels are named when several share a lowest or highest value
	const MAX_TIED_LABELS = 2;

	// The smallest number that is written out, anything closer to zero is written as 0
	// A sum of values that cancel out can leave a rounding error of the arithmetic behind, which is no figure to hand a model
	const SMALLEST = 1e-12;

	/**
	 * Build the facts for a chart from its Chart.js args
	 *
	 * @param array $chart_args the chart args as returned by M_Chart_Chartjs::get_chart_args_for_meta()
	 * @param array $post_meta  the chart's post meta
	 * @param array $context    post_id, library, title, type_name, units [ 'x' => name, 'y' => name ] and max_values
	 *
	 * @return array the facts, 'empty' is true when there's nothing to describe
	 */
	public static function from_chart_args( array $chart_args, array $post_meta, array $context = [] ): array {
		$facts    = self::base( $post_meta, $context );
		$data     = isset( $chart_args['data'] ) && is_array( $chart_args['data'] ) ? $chart_args['data'] : [];
		$datasets = isset( $data['datasets'] ) && is_array( $data['datasets'] ) ? array_values( $data['datasets'] ) : [];
		$labels   = isset( $data['labels'] ) && is_array( $data['labels'] ) ? array_values( $data['labels'] ) : [];
		$native   = isset( $chart_args['type'] ) ? (string) $chart_args['type'] : '';
		$first    = isset( $datasets[0] ) && is_array( $datasets[0] ) ? $datasets[0] : [];
		$max      = max( 10, (int) ( $context['max_values'] ?? self::MAX_VALUES ) );

		// The data set flags say what was built, a plugin type that renders as one of these is read the same way
		if ( ! empty( $first['mChartIsBoxplot'] ) ) {
			$facts = self::read_distribution( $facts, $labels, $datasets, $max );
		} elseif ( ! empty( $first['mChartIsTreemap'] ) ) {
			$facts = self::read_hierarchy( $facts, $first, $max );
		} elseif ( ! empty( $first['mChartIsVenn'] ) ) {
			$facts = self::read_sets( $facts, $first );
		} elseif ( in_array( $native, [ 'scatter', 'bubble' ], true ) ) {
			$facts = self::read_points( $facts, $datasets, $post_meta, 'bubble' === $native, $max );
		} else {
			// Stacked is read from the scales that were built, so a plugin type the library stacks is described as stacked too
			$scales  = isset( $chart_args['options']['scales'] ) && is_array( $chart_args['options']['scales'] ) ? $chart_args['options']['scales'] : [];
			$stacked = ! empty( $scales['x']['stacked'] ) && ! empty( $scales['y']['stacked'] );

			$facts = self::read_series( $facts, $labels, $datasets, $native, $max, $stacked );
		}

		$facts['empty'] = 0 === $facts['counts']['values'];

		return $facts;
	}

	/**
	 * Build the facts for a chart straight from its sheets, for a chart that isn't drawn by Chart.js
	 *
	 * Nothing is computed here, the sheet layout of an unknown type can't be assumed
	 *
	 * @param array $post_meta the chart's post meta
	 * @param array $context   see from_chart_args()
	 *
	 * @return array
	 */
	public static function from_grid( array $post_meta, array $context = [] ): array {
		$facts     = self::base( $post_meta, $context );
		$max       = max( 10, (int) ( $context['max_values'] ?? self::MAX_VALUES ) );
		$sets      = isset( $post_meta['data']['sets'] ) && is_array( $post_meta['data']['sets'] ) ? array_values( $post_meta['data']['sets'] ) : [];
		$set_names = isset( $post_meta['set_names'] ) && is_array( $post_meta['set_names'] ) ? array_values( $post_meta['set_names'] ) : [];
		$total     = 0;
		$sent      = 0;

		$facts['shape'] = 'table';
		$facts['hint']  = 'The data is laid out as a table';

		foreach ( $sets as $index => $sheet ) {
			$rows = self::trim_grid( is_array( $sheet ) ? $sheet : [] );

			if ( ! $rows ) {
				continue;
			}

			$kept = [];

			foreach ( $rows as $row ) {
				$total += count( $row );

				if ( $sent + count( $row ) > $max ) {
					continue;
				}

				$sent  += count( $row );
				$kept[] = $row;
			}

			$facts['datasets'][] = [
				'name' => isset( $set_names[ $index ] ) ? self::text( $set_names[ $index ] ) : '',
				'rows' => $kept,
			];
		}

		$facts['counts'] = [ 'values' => $total, 'sent' => $sent ];
		$facts['empty']  = 0 === $total;

		return $facts;
	}

	/**
	 * The parts of the facts every shape shares
	 *
	 * @param array $post_meta the chart's post meta
	 * @param array $context   see from_chart_args()
	 *
	 * @return array
	 */
	private static function base( array $post_meta, array $context ): array {
		$type = isset( $post_meta['type'] ) ? (string) $post_meta['type'] : '';

		return [
			'version'    => self::VERSION,
			'post_id'    => (int) ( $context['post_id'] ?? 0 ),
			'library'    => (string) ( $context['library'] ?? ( $post_meta['library'] ?? '' ) ),
			'type'       => $type,
			'type_name'  => (string) ( $context['type_name'] ?? ucwords( str_replace( '-', ' ', $type ) ) ),
			'shape'      => '',
			'ordered'    => false,
			'hint'       => '',
			'title'      => self::text( $context['title'] ?? '' ),
			'subtitle'   => self::text( $post_meta['subtitle'] ?? '' ),
			'axes'       => [
				'horizontal' => [
					'title' => self::text( $post_meta['x_title'] ?? '' ),
					'units' => self::text( $context['units']['x'] ?? '' ),
				],
				'vertical'   => [
					'title' => self::text( $post_meta['y_title'] ?? '' ),
					'units' => self::text( $context['units']['y'] ?? '' ),
				],
			],
			'source'     => self::text( $post_meta['source'] ?? '' ),
			'categories' => [],
			'datasets'   => [],
			'stats'      => [],
			// Free lines a plugin can add through the m_chart_ai_chart_facts filter, they're sent as written
			'notes'      => [],
			'counts'     => [ 'values' => 0, 'sent' => 0 ],
			'empty'      => true,
		];
	}

	/**
	 * Read the label and value layout shared by line, column, bar, pie, doughnut, polar and radar charts
	 *
	 * @param array  $facts    the facts so far
	 * @param array  $labels   the category labels
	 * @param array  $datasets the chart args data sets
	 * @param string $native   the Chart.js type the chart renders as
	 * @param int    $max      how many plotted values to send
	 * @param bool   $stacked  whether the series are stacked on each other
	 *
	 * @return array
	 */
	private static function read_series( array $facts, array $labels, array $datasets, string $native, int $max, bool $stacked = false ): array {
		$series = [];
		$length = count( $labels );

		foreach ( $datasets as $dataset ) {
			if ( ! is_array( $dataset ) || ! isset( $dataset['data'] ) || ! is_array( $dataset['data'] ) ) {
				continue;
			}

			$raw     = isset( $dataset['rawData'] ) && is_array( $dataset['rawData'] ) ? array_values( $dataset['rawData'] ) : [];
			$values  = [];
			$texts   = [];
			$affixes = [];

			foreach ( array_values( $dataset['data'] ) as $index => $value ) {
				$values[ $index ] = is_numeric( $value ) ? (float) $value : null;
				$point            = self::raw_point( $raw[ $index ] ?? null );

				if ( null === $values[ $index ] && '' !== $point['text'] ) {
					$texts[ $index ] = $point['text'];
				}

				if ( null !== $values[ $index ] ) {
					$affixes[ $point['prefix'] . "\0" . $point['suffix'] ] = [ $point['prefix'], $point['suffix'] ];
				}
			}

			if ( ! array_filter( $values, 'is_float' ) ) {
				continue;
			}

			// An affix is only declared when every value in the series carries the same one
			$affix = 1 === count( $affixes ) ? reset( $affixes ) : [ '', '' ];

			$series[] = [
				'name'   => self::text( $dataset['label'] ?? '' ),
				'prefix' => $affix[0],
				'suffix' => $affix[1],
				'values' => $values,
				'texts'  => $texts,
				'stats'  => [],
			];

			$length = max( $length, count( $values ) );
		}

		if ( ! $series ) {
			return $facts;
		}

		$categories = [];

		for ( $index = 0; $index < $length; $index++ ) {
			$label = isset( $labels[ $index ] ) ? self::text( $labels[ $index ] ) : '';

			$categories[] = '' !== $label ? $label : 'Item ' . ( $index + 1 );
		}

		if ( in_array( $native, [ 'pie', 'doughnut' ], true ) ) {
			$facts['shape'] = 'whole';
			$facts['hint']  = 'One slice per label, sized by its share of the total';
			$series         = [ $series[0] ];
		} elseif ( 'polarArea' === $native ) {
			$facts['shape'] = 'polar';
			$facts['hint']  = 'One wedge per label, every wedge has the same angle and the value sets how far it reaches from the centre';
			$series         = [ $series[0] ];
		} elseif ( 'radar' === $native ) {
			$facts['shape'] = 'radar';
			$facts['hint']  = 'Each series is one shape, with a value on each of the axes listed as categories';
		} else {
			// A line always reads as a sequence, bars only do when their labels are numbers such as years
			$facts['ordered'] = 'line' === $native || self::all_numeric( $categories );
			$facts['shape']   = $stacked ? 'stacked' : 'series';

			$facts['hint'] = $stacked
				? 'The series are stacked, each category\'s bar is the sum of its series'
				: 'Each series has one value per category';

			$facts['hint'] .= $facts['ordered']
				? ', the categories run in order'
				: ', the categories are separate groups and not a sequence';
		}

		$total = 0;

		foreach ( $series as $key => $one ) {
			// Padded out so every series lines up with the categories
			$series[ $key ]['values'] = array_pad( $one['values'], $length, null );
			$series[ $key ]['stats']  = self::summarize_values( $series[ $key ]['values'], $categories, $facts['ordered'] );
			$total                   += count( array_filter( $one['values'], 'is_float' ) );
		}

		$facts['stats'] = self::series_stats( $facts['shape'], $series, $categories );

		// Statistics come from every value, only the table that's sent is sampled
		$sent = $total;

		if ( $total > $max ) {
			$always = [];

			foreach ( $series as $one ) {
				$numeric = array_filter( $one['values'], 'is_float' );

				if ( $numeric ) {
					$always[] = array_search( min( $numeric ), $numeric, true );
					$always[] = array_search( max( $numeric ), $numeric, true );
				}
			}

			$keep = self::sample_indexes( $length, (int) floor( $max / count( $series ) ), $always );
			$sent = 0;

			foreach ( $series as $key => $one ) {
				$series[ $key ]['values'] = array_intersect_key( $one['values'], array_flip( $keep ) );
				$series[ $key ]['texts']  = array_intersect_key( $one['texts'], array_flip( $keep ) );
				$sent                    += count( array_filter( $series[ $key ]['values'], 'is_float' ) );
			}

			$categories = array_intersect_key( $categories, array_flip( $keep ) );
		}

		$facts['categories'] = $categories;
		$facts['datasets']   = $series;
		$facts['counts']     = [ 'values' => $total, 'sent' => $sent ];

		return $facts;
	}

	/**
	 * The chart wide statistics for the label and value shapes
	 *
	 * @param string $shape      the facts shape
	 * @param array  $series     the series, each with its full list of values
	 * @param array  $categories the category labels
	 *
	 * @return array
	 */
	private static function series_stats( string $shape, array $series, array $categories ): array {
		$stats = [];

		if ( 'whole' === $shape ) {
			$values = array_filter( $series[0]['values'], 'is_float' );

			$stats['total'] = array_sum( $values );

			// Chart.js sizes a slice by how far its value is from zero, so that is what a share is a share of
			// With no value under zero that is the total
			$drawn = array_sum( array_map( 'abs', $values ) );

			foreach ( $values as $index => $value ) {
				$stats['shares'][ $index ] = 0.0 < $drawn ? abs( $value ) / $drawn * 100 : null;
			}

			// Only there when a value is under zero, the slices then aren't in the order of their values
			if ( $values && 0.0 > min( $values ) ) {
				$stats['drawn_total'] = $drawn;
			}

			return $stats;
		}

		// A total of percentages means nothing, so a stacked chart of them gets none
		if ( 'stacked' === $shape && '%' !== trim( $series[0]['suffix'] ) ) {
			$totals = [];

			foreach ( $categories as $index => $label ) {
				$column = [];

				foreach ( $series as $one ) {
					// Not kept under the series' name, two series can share a name or have none
					if ( isset( $one['values'][ $index ] ) ) {
						$column[] = $one['values'][ $index ];
					}
				}

				if ( $column ) {
					$totals[ $index ] = array_sum( $column );
				}
			}

			if ( $totals ) {
				$stats['totals']        = $totals;
				$stats['highest_total'] = [ 'value' => max( $totals ), 'label' => $categories[ array_search( max( $totals ), $totals, true ) ] ];
				$stats['lowest_total']  = [ 'value' => min( $totals ), 'label' => $categories[ array_search( min( $totals ), $totals, true ) ] ];
			}
		}

		if ( 1 < count( $series ) ) {
			$highest = null;
			$lowest  = null;

			foreach ( $series as $one ) {
				// Read from the values, a series with a single number has no statistics of its own and is on the chart all the same
				$numeric = array_filter( $one['values'], 'is_float' );

				if ( ! $numeric ) {
					continue;
				}

				$max = max( $numeric );
				$min = min( $numeric );

				if ( null === $highest || $max > $highest['value'] ) {
					$highest = [ 'value' => $max, 'series' => $one['name'], 'label' => self::labels_of( [ array_search( $max, $numeric, true ) ], $categories )[0] ];
				}

				if ( null === $lowest || $min < $lowest['value'] ) {
					$lowest = [ 'value' => $min, 'series' => $one['name'], 'label' => self::labels_of( [ array_search( $min, $numeric, true ) ], $categories )[0] ];
				}
			}

			if ( $highest ) {
				$stats['highest'] = $highest;
				$stats['lowest']  = $lowest;
			}
		}

		// Which series leads on each axis is the comparison a radar chart is drawn to show
		if ( 'radar' === $shape && 1 < count( $series ) ) {
			foreach ( $categories as $index => $label ) {
				$leader = null;

				foreach ( $series as $one ) {
					$value = $one['values'][ $index ] ?? null;

					if ( null !== $value && ( null === $leader || $value > $leader['value'] ) ) {
						$leader = [ 'value' => $value, 'series' => $one['name'] ];
					}
				}

				if ( $leader ) {
					$stats['leaders'][ $index ] = $leader;
				}
			}
		}

		return $stats;
	}

	/**
	 * Read the points of a scatter or bubble chart
	 *
	 * @param array $facts     the facts so far
	 * @param array $datasets  the chart args data sets, one per sheet
	 * @param array $post_meta the chart's post meta
	 * @param bool  $bubble    whether points carry a size
	 * @param int   $max       how many plotted values to send
	 *
	 * @return array
	 */
	private static function read_points( array $facts, array $datasets, array $post_meta, bool $bubble, int $max ): array {
		$sheets = isset( $post_meta['data']['sets'] ) && is_array( $post_meta['data']['sets'] ) ? array_values( $post_meta['data']['sets'] ) : [];
		$groups = [];
		$total  = 0;

		foreach ( $datasets as $index => $dataset ) {
			if ( ! is_array( $dataset ) || ! isset( $dataset['data'] ) || ! is_array( $dataset['data'] ) ) {
				continue;
			}

			$points = [];

			foreach ( $dataset['data'] as $point ) {
				if ( ! is_array( $point ) || ! is_numeric( $point['x'] ?? null ) || ! is_numeric( $point['y'] ?? null ) ) {
					continue;
				}

				$points[] = [
					'label' => self::text( $point['label'] ?? '' ),
					'x'     => (float) $point['x'],
					'y'     => (float) $point['y'],
					'r'     => $bubble && is_numeric( $point['r'] ?? null ) ? (float) $point['r'] : null,
				];
			}

			if ( ! $points ) {
				continue;
			}

			$groups[] = [
				'name'   => self::text( $dataset['label'] ?? '' ),
				'dims'   => self::point_dimensions( isset( $sheets[ $index ] ) && is_array( $sheets[ $index ] ) ? $sheets[ $index ] : [], $bubble ),
				'points' => $points,
				'stats'  => self::summarize_points( $points, $bubble ),
				'total'  => count( $points ),
			];

			$total += count( $points );
		}

		if ( ! $groups ) {
			return $facts;
		}

		$facts['shape'] = 'points';

		$facts['hint'] = $bubble
			? 'Each point is placed by its x and y values and sized by its r value'
			: 'Each point is placed by its x and y values';

		$sent = $total;
		$size = $bubble ? 3 : 2;

		if ( $total * $size > $max ) {
			$each = (int) floor( $max / $size / count( $groups ) );
			$sent = 0;

			foreach ( $groups as $key => $group ) {
				// Sorted by x so the points that are kept span the whole range
				usort( $group['points'], static function ( $a, $b ) {
					return $a['x'] <=> $b['x'];
				} );

				$keep = self::sample_indexes( count( $group['points'] ), $each );

				$groups[ $key ]['points'] = array_values( array_intersect_key( $group['points'], array_flip( $keep ) ) );
				$sent                    += count( $groups[ $key ]['points'] );
			}
		}

		$facts['datasets'] = $groups;
		$facts['counts']   = [ 'values' => $total, 'sent' => $sent ];

		return $facts;
	}

	/**
	 * What the x, y and r values of a scatter or bubble sheet are called
	 *
	 * A sheet with an empty first cell names them in its first row, after the column of point labels
	 *
	 * @param array $sheet  the raw sheet
	 * @param bool  $bubble whether points carry a size
	 *
	 * @return array [ 'x' => name, 'y' => name, 'r' => name ] with an empty string for a name that isn't there
	 */
	private static function point_dimensions( array $sheet, bool $bubble ): array {
		$dims = [ 'x' => '', 'y' => '', 'r' => '' ];
		$row  = isset( $sheet[0] ) && is_array( $sheet[0] ) ? array_values( $sheet[0] ) : [];

		if ( ! $row || '' !== trim( (string) $row[0] ) ) {
			return $dims;
		}

		foreach ( [ 'x' => 1, 'y' => 2, 'r' => 3 ] as $dim => $column ) {
			if ( 'r' === $dim && ! $bubble ) {
				continue;
			}

			$name = isset( $row[ $column ] ) && is_scalar( $row[ $column ] ) ? self::text( $row[ $column ] ) : '';

			// A number there is a value and not a name
			$dims[ $dim ] = is_numeric( $name ) ? '' : $name;
		}

		return $dims;
	}

	/**
	 * Ranges, means and the correlation of a group of points
	 *
	 * @param array $points [ [ 'label', 'x', 'y', 'r' ] ]
	 * @param bool  $bubble whether points carry a size
	 *
	 * @return array
	 */
	private static function summarize_points( array $points, bool $bubble ): array {
		$x     = array_column( $points, 'x' );
		$y     = array_column( $points, 'y' );
		$stats = [
			'n'      => count( $points ),
			'x_min'  => min( $x ),
			'x_max'  => max( $x ),
			'x_mean' => array_sum( $x ) / count( $x ),
			'y_min'  => min( $y ),
			'y_max'  => max( $y ),
			'y_mean' => array_sum( $y ) / count( $y ),
		];

		if ( 3 <= count( $points ) ) {
			$stats['correlation'] = self::correlation( $x, $y );
		}

		if ( ! $bubble ) {
			return $stats;
		}

		$sized = array_filter( $points, static function ( $point ) {
			return null !== $point['r'];
		} );

		if ( $sized ) {
			// A bubble is drawn by its size without the sign, see preprocessBubbleData() in the helper
			// So the smallest and largest are the ones nearest to and furthest from zero, each still given with its sign
			usort( $sized, static function ( $a, $b ) {
				return abs( $a['r'] ) <=> abs( $b['r'] );
			} );

			$stats['r_min'] = [ 'value' => $sized[0]['r'], 'label' => $sized[0]['label'] ];
			$stats['r_max'] = [ 'value' => end( $sized )['r'], 'label' => end( $sized )['label'] ];

			if ( 0 > min( array_column( $sized, 'r' ) ) ) {
				$stats['r_signed'] = true;
			}
		}

		return $stats;
	}

	/**
	 * Read a boxplot or violin chart, each category is summarised and its observations aren't sent
	 *
	 * @param array $facts    the facts so far
	 * @param array $labels   the category labels
	 * @param array $datasets the chart args data sets, one per sheet
	 * @param int   $max      how many summaries to send
	 *
	 * @return array
	 */
	private static function read_distribution( array $facts, array $labels, array $datasets, int $max ): array {
		$groups = [];
		$total  = 0;
		$sent   = 0;

		foreach ( $datasets as $dataset ) {
			if ( ! is_array( $dataset ) || ! isset( $dataset['data'] ) || ! is_array( $dataset['data'] ) ) {
				continue;
			}

			$summaries = [];

			foreach ( array_values( $dataset['data'] ) as $index => $observations ) {
				$values = array_values( array_filter( (array) $observations, 'is_numeric' ) );

				if ( ! $values ) {
					continue;
				}

				$total++;

				$label = isset( $labels[ $index ] ) ? self::text( $labels[ $index ] ) : '';

				$summaries[] = [ 'label' => '' !== $label ? $label : 'Item ' . ( $index + 1 ) ] + self::summarize_distribution( $values );
			}

			if ( ! $summaries ) {
				continue;
			}

			// The figures come from every category, only the summaries that are sent are held to the limit
			$medians = array_column( $summaries, 'median' );
			$stats   = [];
			$named   = [];

			if ( 1 < count( $summaries ) ) {
				$named = [ array_search( max( $medians ), $medians, true ), array_search( min( $medians ), $medians, true ) ];

				$stats['highest_median'] = [ 'value' => max( $medians ), 'label' => $summaries[ $named[0] ]['label'] ];
				$stats['lowest_median']  = [ 'value' => min( $medians ), 'label' => $summaries[ $named[1] ]['label'] ];
			}

			$left = max( 0, $max - $sent );

			if ( count( $summaries ) > $left ) {
				// The categories the figures name come first, a model told about one it wasn't sent would have nothing to check it against
				// After them the categories from the start, as many as there is room for
				$keep = array_slice( array_unique( array_merge( $named, array_keys( $summaries ) ) ), 0, $left );

				$summaries = array_values( array_intersect_key( $summaries, array_flip( $keep ) ) );
			}

			// Nothing of this sheet fits, its categories still count towards how many the chart has
			if ( ! $summaries ) {
				continue;
			}

			$sent += count( $summaries );

			$groups[] = [
				'name'      => self::text( $dataset['label'] ?? '' ),
				'prefix'    => (string) ( $dataset['mChartDatasetPrefix'] ?? '' ),
				'suffix'    => (string) ( $dataset['mChartDatasetSuffix'] ?? '' ),
				'summaries' => $summaries,
				'stats'     => $stats,
			];
		}

		if ( ! $groups ) {
			return $facts;
		}

		$facts['shape']    = 'distribution';
		$facts['hint']     = 'Each category shows the spread of a set of observations, summarised by its minimum, quartiles, median and maximum';
		$facts['datasets'] = $groups;
		$facts['counts']   = [ 'values' => $total, 'sent' => $sent ];

		return $facts;
	}

	/**
	 * The five number summary, mean and outlier count of a list of observations
	 *
	 * Quartiles are the linear interpolation kind (type 7) and outliers sit past 1.5 times the interquartile range
	 * Both match the defaults of the boxplot library the chart is drawn with, so the text agrees with the tooltips
	 *
	 * @param array $values the observations
	 *
	 * @return array
	 */
	public static function summarize_distribution( array $values ): array {
		$values = array_map( 'floatval', array_values( $values ) );

		sort( $values );

		$q1    = self::quantile( $values, 0.25 );
		$q3    = self::quantile( $values, 0.75 );
		$fence = 1.5 * ( $q3 - $q1 );

		$outliers = array_filter( $values, static function ( $value ) use ( $q1, $q3, $fence ) {
			return $value < $q1 - $fence || $value > $q3 + $fence;
		} );

		return [
			'n'        => count( $values ),
			'min'      => $values[0],
			'q1'       => $q1,
			'median'   => self::quantile( $values, 0.5 ),
			'q3'       => $q3,
			'max'      => end( $values ),
			'mean'     => array_sum( $values ) / count( $values ),
			'outliers' => count( $outliers ),
		];
	}

	/**
	 * Read a treemap, either a flat list of labels and values or rows nested under one or more groups
	 *
	 * @param array $facts   the facts so far
	 * @param array $dataset the treemap data set
	 * @param int   $max     how many leaves to send
	 *
	 * @return array
	 */
	private static function read_hierarchy( array $facts, array $dataset, int $max ): array {
		$tree   = isset( $dataset['tree'] ) && is_array( $dataset['tree'] ) ? $dataset['tree'] : [];
		$key    = isset( $dataset['key'] ) ? (string) $dataset['key'] : 'value';
		$fields = ! empty( $dataset['mChartTreemapHierarchical'] ) && isset( $dataset['groups'] ) && is_array( $dataset['groups'] ) ? array_values( $dataset['groups'] ) : [];
		$leaves = [];
		$prefix = (string) ( $dataset['mChartDatasetPrefix'] ?? '' );
		$suffix = (string) ( $dataset['mChartDatasetSuffix'] ?? '' );

		foreach ( $tree as $entry ) {
			if ( ! is_array( $entry ) || ! is_numeric( $entry[ $key ] ?? null ) ) {
				continue;
			}

			$path = [];

			foreach ( $fields as $field ) {
				$path[] = self::text( $entry[ $field ] ?? '' );
			}

			if ( ! $fields ) {
				$path[] = self::text( $entry['label'] ?? '' );

				// The flat layout carries its affixes on each entry
				if ( '' === $prefix && '' === $suffix && ! $leaves ) {
					$prefix = (string) ( $entry['prefix'] ?? '' );
					$suffix = (string) ( $entry['suffix'] ?? '' );
				}
			}

			$leaves[] = [ 'path' => $path, 'value' => (float) $entry[ $key ] ];
		}

		if ( ! $leaves ) {
			return $facts;
		}

		$total  = array_sum( array_column( $leaves, 'value' ) );
		$groups = [];

		foreach ( $leaves as $index => $leaf ) {
			$leaves[ $index ]['share'] = 0.0 < $total ? $leaf['value'] / $total * 100 : null;

			// Subtotals for the outermost group, the largest rectangles on the chart
			if ( 1 < count( $leaf['path'] ) ) {
				$groups[ $leaf['path'][0] ] = ( $groups[ $leaf['path'][0] ] ?? 0 ) + $leaf['value'];
			}
		}

		usort( $leaves, static function ( $a, $b ) {
			return $b['value'] <=> $a['value'];
		} );

		arsort( $groups );

		$facts['shape']  = 'hierarchy';
		$facts['hint']   = $fields && 1 < count( $fields ) ? 'Rectangles sized by value and nested inside their group' : 'One rectangle per label, sized by its value';
		$facts['counts'] = [ 'values' => count( $leaves ), 'sent' => min( count( $leaves ), $max ) ];

		$facts['stats'] = [
			'total'  => $total,
			'groups' => $groups,
		];

		// The largest leaves are kept, what's left is summed so the total still adds up
		if ( count( $leaves ) > $max ) {
			$rest = array_slice( $leaves, $max );

			$facts['stats']['others'] = [ 'count' => count( $rest ), 'value' => array_sum( array_column( $rest, 'value' ) ) ];

			$leaves = array_slice( $leaves, 0, $max );
		}

		$facts['datasets'] = [
			[
				'levels' => array_map( [ __CLASS__, 'text' ], $fields ),
				'prefix' => $prefix,
				'suffix' => $suffix,
				'leaves' => $leaves,
			],
		];

		return $facts;
	}

	/**
	 * Read a venn or euler chart
	 *
	 * Region values are exclusive, each one counts what belongs to exactly that combination of sets
	 *
	 * @param array $facts   the facts so far
	 * @param array $dataset the venn data set
	 *
	 * @return array
	 */
	private static function read_sets( array $facts, array $dataset ): array {
		$regions = isset( $dataset['data'] ) && is_array( $dataset['data'] ) ? array_values( $dataset['data'] ) : [];
		$meta    = isset( $dataset['mChartVennMeta'] ) && is_array( $dataset['mChartVennMeta'] ) ? array_values( $dataset['mChartVennMeta'] ) : [];
		$sets    = isset( $dataset['mChartVennSets'] ) && is_array( $dataset['mChartVennSets'] ) ? array_values( $dataset['mChartVennSets'] ) : [];
		$totals  = array_fill_keys( array_map( [ __CLASS__, 'text' ], $sets ), 0.0 );
		$read    = [];
		$union   = 0.0;

		foreach ( $regions as $index => $region ) {
			if ( ! is_array( $region ) || ! isset( $region['sets'] ) || ! is_array( $region['sets'] ) ) {
				continue;
			}

			$value = is_numeric( $region['value'] ?? null ) ? (float) $region['value'] : 0.0;
			$names = array_map( [ __CLASS__, 'text' ], array_values( $region['sets'] ) );
			$union += $value;

			foreach ( $names as $name ) {
				$totals[ $name ] = ( $totals[ $name ] ?? 0.0 ) + $value;
			}

			$members = isset( $meta[ $index ]['members'] ) && is_array( $meta[ $index ]['members'] ) ? array_values( $meta[ $index ]['members'] ) : [];

			$read[] = [
				'sets'    => $names,
				'value'   => $value,
				'members' => array_map( [ __CLASS__, 'text' ], array_slice( $members, 0, self::MAX_MEMBERS ) ),
				'more'    => max( 0, count( $members ) - self::MAX_MEMBERS ),
			];
		}

		if ( ! $read || 0.0 === $union ) {
			return $facts;
		}

		$facts['shape']  = 'sets';
		$facts['hint']   = 'Overlapping circles, one per set, each region\'s value counts what belongs to exactly that combination of sets and no other';
		$facts['counts'] = [ 'values' => count( $read ), 'sent' => count( $read ) ];
		$facts['stats']  = [ 'set_totals' => $totals, 'union' => $union ];

		$facts['datasets'] = [
			[
				'sets'    => array_keys( $totals ),
				'prefix'  => (string) ( $dataset['mChartDatasetPrefix'] ?? '' ),
				'suffix'  => (string) ( $dataset['mChartDatasetSuffix'] ?? '' ),
				'regions' => $read,
			],
		];

		return $facts;
	}

	/**
	 * Lowest, highest, mean and (for values that run in order) first, last and change of one series
	 *
	 * @param array $values  the values, null where a cell held no number
	 * @param array $labels  the label of each value, by the same index
	 * @param bool  $ordered whether the values run in a sequence
	 *
	 * @return array an empty array when there are fewer than two numbers
	 */
	public static function summarize_values( array $values, array $labels, bool $ordered ): array {
		$numeric = array_filter( $values, 'is_float' );

		if ( 2 > count( $numeric ) ) {
			return [];
		}

		$min = min( $numeric );
		$max = max( $numeric );

		$stats = [
			'n'          => count( $numeric ),
			'min'        => $min,
			'min_labels' => self::labels_of( array_keys( $numeric, $min, true ), $labels ),
			'max'        => $max,
			'max_labels' => self::labels_of( array_keys( $numeric, $max, true ), $labels ),
			'mean'       => array_sum( $numeric ) / count( $numeric ),
			'sum'        => array_sum( $numeric ),
		];

		if ( ! $ordered ) {
			return $stats;
		}

		$first = array_key_first( $numeric );
		$last  = array_key_last( $numeric );

		$stats['first']       = $numeric[ $first ];
		$stats['first_label'] = (string) ( $labels[ $first ] ?? '' );
		$stats['last']        = $numeric[ $last ];
		$stats['last_label']  = (string) ( $labels[ $last ] ?? '' );
		$stats['change']      = $numeric[ $last ] - $numeric[ $first ];

		// A percentage change from zero or from a negative number reads as nonsense
		$stats['change_percent'] = 0.0 < $numeric[ $first ] ? $stats['change'] / $numeric[ $first ] * 100 : null;

		return $stats;
	}

	/**
	 * A quantile of a sorted list by linear interpolation (type 7, the kind spreadsheets and Chart.js boxplots use)
	 *
	 * @param array $sorted the values in ascending order
	 * @param float $p      the quantile, from 0 to 1
	 *
	 * @return float
	 */
	public static function quantile( array $sorted, float $p ): float {
		$sorted = array_values( $sorted );
		$count  = count( $sorted );

		if ( ! $count ) {
			return 0.0;
		}

		$position = ( $count - 1 ) * min( 1.0, max( 0.0, $p ) );
		$lower    = (int) floor( $position );
		$upper    = (int) ceil( $position );

		return (float) ( $sorted[ $lower ] + ( $sorted[ $upper ] - $sorted[ $lower ] ) * ( $position - $lower ) );
	}

	/**
	 * Pearson correlation of two equally long lists
	 *
	 * @param array $x
	 * @param array $y
	 *
	 * @return float|null null when either list doesn't vary
	 */
	public static function correlation( array $x, array $y ): ?float {
		$count = min( count( $x ), count( $y ) );

		if ( 2 > $count ) {
			return null;
		}

		$x      = array_slice( array_values( $x ), 0, $count );
		$y      = array_slice( array_values( $y ), 0, $count );
		$mean_x = array_sum( $x ) / $count;
		$mean_y = array_sum( $y ) / $count;
		$top    = 0.0;
		$left   = 0.0;
		$right  = 0.0;

		for ( $index = 0; $index < $count; $index++ ) {
			$top   += ( $x[ $index ] - $mean_x ) * ( $y[ $index ] - $mean_y );
			$left  += ( $x[ $index ] - $mean_x ) ** 2;
			$right += ( $y[ $index ] - $mean_y ) ** 2;
		}

		if ( 0.0 === $left || 0.0 === $right ) {
			return null;
		}

		return $top / sqrt( $left * $right );
	}

	/**
	 * Pick evenly spaced positions from a list, always with the first and the last
	 *
	 * @param int   $count  how long the list is
	 * @param int   $keep   how many positions to pick
	 * @param array $always positions to include whatever the spacing
	 *
	 * @return int[] the positions in ascending order
	 */
	public static function sample_indexes( int $count, int $keep, array $always = [] ): array {
		if ( 0 >= $count ) {
			return [];
		}

		$keep = max( 2, $keep );

		if ( $keep >= $count ) {
			return range( 0, $count - 1 );
		}

		$indexes = [];

		for ( $step = 0; $step < $keep; $step++ ) {
			$indexes[] = (int) round( $step * ( $count - 1 ) / ( $keep - 1 ) );
		}

		foreach ( $always as $index ) {
			if ( is_int( $index ) && 0 <= $index && $index < $count ) {
				$indexes[] = $index;
			}
		}

		$indexes = array_values( array_unique( $indexes ) );

		sort( $indexes );

		return $indexes;
	}

	/**
	 * Write the facts out as the text a model is given
	 *
	 * Type names and hints stay in English whatever the site language, the model is told separately what language to answer in
	 *
	 * @param array $facts the facts as returned by from_chart_args() or from_grid()
	 *
	 * @return string
	 */
	public static function render( array $facts ): string {
		$lines = [ 'Chart type: ' . $facts['type_name'] . ( '' !== $facts['hint'] ? '. ' . $facts['hint'] : '' ) ];

		if ( '' !== $facts['title'] ) {
			$lines[] = 'Title: ' . $facts['title'];
		}

		if ( '' !== $facts['subtitle'] ) {
			$lines[] = 'Subtitle: ' . $facts['subtitle'];
		}

		foreach ( [ 'horizontal' => 'Horizontal axis', 'vertical' => 'Vertical axis' ] as $axis => $name ) {
			$title = $facts['axes'][ $axis ]['title'];
			$units = $facts['axes'][ $axis ]['units'];

			if ( '' !== $title && '' !== $units ) {
				$lines[] = $name . ': ' . $title . ' (' . $units . ')';
			} elseif ( '' !== $title . $units ) {
				$lines[] = $name . ': ' . $title . $units;
			}
		}

		if ( '' !== $facts['source'] ) {
			$lines[] = 'Source: ' . $facts['source'];
		}

		switch ( $facts['shape'] ) {
			case 'series':
			case 'stacked':
			case 'radar':
				$lines = array_merge( $lines, self::render_series( $facts ) );
				break;

			case 'whole':
			case 'polar':
				$lines = array_merge( $lines, self::render_single( $facts ) );
				break;

			case 'points':
				$lines = array_merge( $lines, self::render_points( $facts ) );
				break;

			case 'distribution':
				$lines = array_merge( $lines, self::render_distribution( $facts ) );
				break;

			case 'hierarchy':
				$lines = array_merge( $lines, self::render_hierarchy( $facts ) );
				break;

			case 'sets':
				$lines = array_merge( $lines, self::render_sets( $facts ) );
				break;

			case 'table':
				$lines = array_merge( $lines, self::render_table( $facts ) );
				break;
		}

		foreach ( (array) $facts['notes'] as $note ) {
			if ( is_scalar( $note ) && '' !== trim( (string) $note ) ) {
				$lines[] = self::text( $note );
			}
		}

		// The text is wrapped in <chart> tags when it's sent, a cell can't be allowed to close them early
		return str_ireplace( [ '<chart>', '</chart>' ], [ '(chart)', '(/chart)' ], implode( "\n", $lines ) );
	}

	/**
	 * The data and statistics lines for the shapes with several series across a list of categories
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_series( array $facts ): array {
		$series     = $facts['datasets'];
		$categories = $facts['categories'];
		$lines      = self::render_affixes( $series );
		$named      = 1 < count( $series ) || '' !== $series[0]['name'];
		$what       = 'radar' === $facts['shape'] ? 'axes' : 'categories';

		$lines[] = sprintf(
			'Data: %d series x %d %s, %s',
			count( $series ),
			count( $categories ),
			$what,
			self::render_counts( $facts['counts'] )
		);

		$lines[] = self::csv( array_merge( [ '' ], array_values( $categories ) ) );

		foreach ( $series as $number => $one ) {
			$row = [ $named ? self::series_name( $one['name'], $number ) : 'Value' ];

			foreach ( array_keys( $categories ) as $index ) {
				$row[] = isset( $one['values'][ $index ] ) ? self::num( $one['values'][ $index ] ) : ( $one['texts'][ $index ] ?? '' );
			}

			$lines[] = self::csv( $row );
		}

		$computed = [];

		foreach ( $series as $number => $one ) {
			if ( ! $one['stats'] ) {
				continue;
			}

			$stats = $one['stats'];
			$parts = [
				'lowest ' . self::num( $stats['min'] ) . ' (' . self::render_tied( $stats['min_labels'] ) . ')',
				'highest ' . self::num( $stats['max'] ) . ' (' . self::render_tied( $stats['max_labels'] ) . ')',
			];

			if ( isset( $stats['first'] ) ) {
				$parts[] = 'first ' . self::num( $stats['first'] );
				$parts[] = 'last ' . self::num( $stats['last'] );

				$change = 'change ' . self::signed( $stats['change'] );

				if ( null !== $stats['change_percent'] ) {
					$change .= ' (' . self::signed( $stats['change_percent'], 1 ) . '%)';
				}

				$parts[] = $change;
			}

			$parts[] = 'mean ' . self::num( $stats['mean'], 2 );

			if ( 'stacked' === $facts['shape'] && isset( $facts['stats']['totals'] ) ) {
				$parts[] = 'sum ' . self::num( $stats['sum'], 2 );
			}

			$computed[] = '- ' . ( $named ? self::series_name( $one['name'], $number ) : 'Values' ) . ': ' . implode( ', ', $parts );
		}

		if ( isset( $facts['stats']['highest'] ) ) {
			$computed[] = sprintf(
				'- Overall: highest %s (%s, %s), lowest %s (%s, %s)',
				self::num( $facts['stats']['highest']['value'] ),
				self::series_name( $facts['stats']['highest']['series'] ),
				$facts['stats']['highest']['label'],
				self::num( $facts['stats']['lowest']['value'] ),
				self::series_name( $facts['stats']['lowest']['series'] ),
				$facts['stats']['lowest']['label']
			);
		}

		if ( isset( $facts['stats']['highest_total'] ) ) {
			$computed[] = sprintf(
				'- Stacked totals: highest %s (%s), lowest %s (%s)',
				self::num( $facts['stats']['highest_total']['value'], 2 ),
				$facts['stats']['highest_total']['label'],
				self::num( $facts['stats']['lowest_total']['value'], 2 ),
				$facts['stats']['lowest_total']['label']
			);
		}

		if ( isset( $facts['stats']['leaders'] ) ) {
			$leaders = [];

			foreach ( $facts['stats']['leaders'] as $index => $leader ) {
				if ( isset( $categories[ $index ] ) ) {
					$leaders[] = $categories[ $index ] . ': ' . self::series_name( $leader['series'] ) . ' (' . self::num( $leader['value'] ) . ')';
				}
			}

			if ( $leaders ) {
				$computed[] = '- Highest on each axis: ' . implode( '; ', $leaders );
			}
		}

		return array_merge( $lines, self::render_computed( $computed ) );
	}

	/**
	 * The data and statistics lines for the shapes with one value per label (pie, doughnut, polar)
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_single( array $facts ): array {
		$one   = $facts['datasets'][0];
		$whole = 'whole' === $facts['shape'];
		$lines = self::render_affixes( [ $one ] );

		// A value under zero is drawn as a slice the size of the value without its sign
		// With values on both sides of zero the shares describe the circle and no longer add up the way the total does
		$signed = $whole && isset( $facts['stats']['drawn_total'] );
		$mixed  = $signed && abs( $facts['stats']['total'] ) !== $facts['stats']['drawn_total'];
		$share  = $mixed ? 'share of the circle' : 'share of total';

		$lines[] = sprintf(
			'Data: %d %s (%s), %s',
			count( $facts['categories'] ),
			$whole ? 'slices' : 'wedges',
			$whole ? 'label, value, ' . $share : 'label, value',
			self::render_counts( $facts['counts'] )
		);

		foreach ( $facts['categories'] as $index => $label ) {
			if ( ! isset( $one['values'][ $index ] ) ) {
				continue;
			}

			$row = [ $label, self::num( $one['values'][ $index ] ) ];

			if ( $whole && isset( $facts['stats']['shares'][ $index ] ) ) {
				$row[] = self::num( $facts['stats']['shares'][ $index ], 1 ) . '%';
			}

			$lines[] = self::csv( $row );
		}

		$computed = [];

		if ( $whole ) {
			$computed[] = '- Total: ' . self::num( $facts['stats']['total'], 2 );
		}

		if ( $signed ) {
			$computed[] = '- Some values are below zero. A slice is sized by its value without the sign'
				. ( $mixed ? ', so the shares are of the circle and do not add up to the total' : ', so the lowest value has the largest slice' );
		}

		if ( $one['stats'] ) {
			// The slice of the lowest value isn't the smallest slice once a value is under zero, with every value under zero it is the largest
			$line = '- ' . ( $signed ? 'Highest value ' : 'Largest ' ) . self::num( $one['stats']['max'] ) . ' (' . self::render_tied( $one['stats']['max_labels'] ) . ')'
				. ( $signed ? ', lowest value ' : ', smallest ' ) . self::num( $one['stats']['min'] ) . ' (' . self::render_tied( $one['stats']['min_labels'] ) . ')';

			if ( ! $whole ) {
				$line .= ', mean ' . self::num( $one['stats']['mean'], 2 );
			}

			$computed[] = $line;
		}

		return array_merge( $lines, self::render_computed( $computed ) );
	}

	/**
	 * The data and statistics lines for scatter and bubble charts
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_points( array $facts ): array {
		$lines = [
			sprintf(
				'Data: %d %s, %s',
				count( $facts['datasets'] ),
				1 === count( $facts['datasets'] ) ? 'group of points' : 'groups of points',
				self::render_counts( $facts['counts'] )
			),
		];

		foreach ( $facts['datasets'] as $number => $group ) {
			$sized   = null !== $group['points'][0]['r'];
			$labeled = (bool) array_filter( array_column( $group['points'], 'label' ), 'strlen' );
			$columns = $labeled ? [ 'label' ] : [];

			foreach ( [ 'x', 'y', 'r' ] as $dim ) {
				if ( 'r' === $dim && ! $sized ) {
					continue;
				}

				$columns[] = '' !== $group['dims'][ $dim ] ? $dim . ' = ' . $group['dims'][ $dim ] : $dim;
			}

			$lines[] = sprintf(
				'Group "%s", %d points, columns: %s',
				self::series_name( $group['name'], $number ),
				$group['total'],
				implode( ', ', $columns )
			);

			foreach ( $group['points'] as $point ) {
				$row = $labeled ? [ $point['label'] ] : [];
				$row = array_merge( $row, [ self::num( $point['x'] ), self::num( $point['y'] ) ] );

				if ( $sized ) {
					$row[] = null !== $point['r'] ? self::num( $point['r'] ) : '';
				}

				$lines[] = self::csv( $row );
			}

			$stats = $group['stats'];
			$parts = [
				'x from ' . self::num( $stats['x_min'] ) . ' to ' . self::num( $stats['x_max'] ) . ' (mean ' . self::num( $stats['x_mean'], 2 ) . ')',
				'y from ' . self::num( $stats['y_min'] ) . ' to ' . self::num( $stats['y_max'] ) . ' (mean ' . self::num( $stats['y_mean'], 2 ) . ')',
			];

			if ( isset( $stats['correlation'] ) ) {
				$parts[] = 'correlation between x and y r = ' . self::num( $stats['correlation'], 2 );
			}

			if ( isset( $stats['r_max'] ) ) {
				// With a size under zero the largest bubble no longer has the largest size, so it is named for what it is
				$what = ! empty( $stats['r_signed'] ) ? 'bubble' : 'size';

				$parts[] = 'largest ' . $what . ' ' . self::num( $stats['r_max']['value'] ) . ( '' !== $stats['r_max']['label'] ? ' (' . $stats['r_max']['label'] . ')' : '' );
				$parts[] = 'smallest ' . $what . ' ' . self::num( $stats['r_min']['value'] ) . ( '' !== $stats['r_min']['label'] ? ' (' . $stats['r_min']['label'] . ')' : '' );

				if ( ! empty( $stats['r_signed'] ) ) {
					$parts[] = 'some sizes are below zero, a bubble is sized by its value without the sign';
				}
			}

			$lines[] = 'Computed from all ' . $group['total'] . ' points (use these, do not recalculate): ' . implode( ', ', $parts );
		}

		return $lines;
	}

	/**
	 * The summary lines for boxplot and violin charts
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_distribution( array $facts ): array {
		$lines = self::render_affixes( $facts['datasets'] );

		$lines[] = 'Data: one summary per category, computed from its observations (use these, do not recalculate), ' . self::render_counts( $facts['counts'] );

		foreach ( $facts['datasets'] as $number => $group ) {
			if ( 1 < count( $facts['datasets'] ) || '' !== $group['name'] ) {
				$lines[] = 'Group "' . self::series_name( $group['name'], $number ) . '"';
			}

			$lines[] = 'category,observations,minimum,first quartile,median,third quartile,maximum,mean,outliers';

			foreach ( $group['summaries'] as $summary ) {
				$lines[] = self::csv( [
					$summary['label'],
					(string) $summary['n'],
					self::num( $summary['min'] ),
					self::num( $summary['q1'], 2 ),
					self::num( $summary['median'], 2 ),
					self::num( $summary['q3'], 2 ),
					self::num( $summary['max'] ),
					self::num( $summary['mean'], 2 ),
					(string) $summary['outliers'],
				] );
			}

			if ( isset( $group['stats']['highest_median'] ) ) {
				$lines[] = sprintf(
					'- Highest median %s (%s), lowest median %s (%s)',
					self::num( $group['stats']['highest_median']['value'], 2 ),
					$group['stats']['highest_median']['label'],
					self::num( $group['stats']['lowest_median']['value'], 2 ),
					$group['stats']['lowest_median']['label']
				);
			}
		}

		return $lines;
	}

	/**
	 * The data and statistics lines for a treemap
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_hierarchy( array $facts ): array {
		$one   = $facts['datasets'][0];
		$lines = self::render_affixes( [ $one ] );

		$lines[] = sprintf(
			'Data: %d rectangles, largest first (%s, value, share of total), %s',
			$facts['counts']['values'],
			1 < count( $one['levels'] ) ? implode( ' > ', $one['levels'] ) : 'label',
			self::render_counts( $facts['counts'] )
		);

		foreach ( $one['leaves'] as $leaf ) {
			$lines[] = self::csv( [
				implode( ' > ', $leaf['path'] ),
				self::num( $leaf['value'] ),
				null !== $leaf['share'] ? self::num( $leaf['share'], 1 ) . '%' : '',
			] );
		}

		$computed = [ '- Total: ' . self::num( $facts['stats']['total'], 2 ) ];

		if ( isset( $facts['stats']['others'] ) ) {
			$computed[] = sprintf(
				'- Not listed: %d smaller rectangles adding up to %s',
				$facts['stats']['others']['count'],
				self::num( $facts['stats']['others']['value'], 2 )
			);
		}

		if ( $facts['stats']['groups'] ) {
			$groups = [];

			foreach ( $facts['stats']['groups'] as $name => $value ) {
				$share    = 0.0 < $facts['stats']['total'] ? ' (' . self::num( $value / $facts['stats']['total'] * 100, 1 ) . '%)' : '';
				$groups[] = $name . ' ' . self::num( $value, 2 ) . $share;
			}

			$computed[] = '- Group totals: ' . implode( '; ', $groups );
		}

		return array_merge( $lines, self::render_computed( $computed ) );
	}

	/**
	 * The data and statistics lines for venn and euler charts
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_sets( array $facts ): array {
		$one   = $facts['datasets'][0];
		$lines = self::render_affixes( [ $one ] );
		$zero  = 0;

		$lines[] = 'Sets: ' . implode( ', ', $one['sets'] );
		$lines[] = 'Data: what belongs to exactly each combination of sets';

		foreach ( $one['regions'] as $region ) {
			if ( 0.0 === $region['value'] ) {
				$zero++;

				continue;
			}

			$line = ( 1 === count( $region['sets'] ) ? $region['sets'][0] . ' only' : implode( ' and ', $region['sets'] ) . ' only' ) . ': ' . self::num( $region['value'] );

			if ( $region['members'] ) {
				$line .= ' (' . implode( ', ', $region['members'] ) . ( $region['more'] ? ' and ' . $region['more'] . ' more' : '' ) . ')';
			}

			$lines[] = $line;
		}

		if ( $zero ) {
			$lines[] = 'Every other combination: 0';
		}

		$totals = [];

		foreach ( $facts['stats']['set_totals'] as $name => $value ) {
			$totals[] = $name . ' ' . self::num( $value, 2 );
		}

		return array_merge(
			$lines,
			self::render_computed( [
				'- Total in each set, overlaps included: ' . implode( '; ', $totals ),
				'- Total across all sets, each item counted once: ' . self::num( $facts['stats']['union'], 2 ),
			] )
		);
	}

	/**
	 * The sheets of a chart that's read as a plain table
	 *
	 * @param array $facts
	 *
	 * @return string[]
	 */
	private static function render_table( array $facts ): array {
		$lines = [ 'Data: ' . count( $facts['datasets'] ) . ( 1 === count( $facts['datasets'] ) ? ' table' : ' tables' ) . ', ' . self::render_counts( $facts['counts'], 'cells' ) ];

		foreach ( $facts['datasets'] as $number => $sheet ) {
			if ( 1 < count( $facts['datasets'] ) || '' !== $sheet['name'] ) {
				$lines[] = 'Table "' . self::series_name( $sheet['name'], $number ) . '"';
			}

			foreach ( $sheet['rows'] as $row ) {
				$lines[] = self::csv( $row );
			}
		}

		return $lines;
	}

	/**
	 * Say whether everything was sent or only a sample
	 *
	 * @param array  $counts [ 'values' => all of them, 'sent' => how many are in the text ]
	 * @param string $what   what's being counted
	 *
	 * @return string
	 */
	private static function render_counts( array $counts, string $what = 'values' ): string {
		if ( $counts['sent'] >= $counts['values'] ) {
			return sprintf( 'all %d %s shown', $counts['values'], $what );
		}

		return sprintf( 'a sample of %d of the %d %s is shown, the computed figures come from all %d', $counts['sent'], $counts['values'], $what, $counts['values'] );
	}

	/**
	 * Say once what symbols the values carry, they're sent as bare numbers
	 *
	 * @param array $datasets data sets with 'name', 'prefix' and 'suffix'
	 *
	 * @return string[]
	 */
	private static function render_affixes( array $datasets ): array {
		$kinds = [];

		foreach ( $datasets as $number => $dataset ) {
			$prefix = (string) ( $dataset['prefix'] ?? '' );
			$suffix = (string) ( $dataset['suffix'] ?? '' );

			if ( '' === $prefix . $suffix ) {
				continue;
			}

			$parts = [];

			if ( '' !== $prefix ) {
				$parts[] = 'the prefix "' . $prefix . '"';
			}

			if ( '' !== $suffix ) {
				$parts[] = 'the suffix "' . $suffix . '"';
			}

			$kinds[ implode( ' and ', $parts ) ][] = self::series_name( (string) ( $dataset['name'] ?? '' ), $number );
		}

		if ( ! $kinds ) {
			return [];
		}

		// Every data set written the same way is the usual case and needs no names
		if ( 1 === count( $kinds ) && count( reset( $kinds ) ) === count( $datasets ) ) {
			return [ 'Values are written with ' . array_key_first( $kinds ) ];
		}

		$lines = [];

		foreach ( $kinds as $kind => $names ) {
			$lines[] = 'Values of ' . implode( ', ', $names ) . ' are written with ' . $kind;
		}

		return $lines;
	}

	/**
	 * Head a list of computed figures so the model takes them as given
	 *
	 * @param string[] $computed
	 *
	 * @return string[]
	 */
	private static function render_computed( array $computed ): array {
		if ( ! $computed ) {
			return [];
		}

		return array_merge( [ 'Computed from all values (use these, do not recalculate):' ], $computed );
	}

	/**
	 * The labels that share a lowest or highest value, cut short when there are many
	 *
	 * @param string[] $labels
	 *
	 * @return string
	 */
	private static function render_tied( array $labels ): string {
		if ( count( $labels ) <= self::MAX_TIED_LABELS ) {
			return implode( ' and ', $labels );
		}

		$more = count( $labels ) - 1;

		return $labels[0] . ' and ' . $more . ' others';
	}

	/**
	 * A name for a series that may not have one
	 *
	 * @param string   $name   the series name
	 * @param int|null $number its position, used when there's no name
	 *
	 * @return string
	 */
	private static function series_name( string $name, ?int $number = null ): string {
		if ( '' !== $name ) {
			return $name;
		}

		return null === $number ? 'unnamed series' : 'Series ' . ( $number + 1 );
	}

	/**
	 * The labels at a list of positions
	 *
	 * @param array $indexes
	 * @param array $labels
	 *
	 * @return string[]
	 */
	private static function labels_of( array $indexes, array $labels ): array {
		$found = [];

		foreach ( $indexes as $index ) {
			$found[] = (string) ( $labels[ $index ] ?? 'Item ' . ( $index + 1 ) );
		}

		return $found;
	}

	/**
	 * Read one rawData entry, which is a parsed data point object or (after a trip through JSON) an array
	 *
	 * @param mixed $point
	 *
	 * @return array [ 'prefix', 'suffix', 'text' ]
	 */
	private static function raw_point( $point ): array {
		if ( is_object( $point ) ) {
			$point = get_object_vars( $point );
		}

		if ( ! is_array( $point ) ) {
			return [ 'prefix' => '', 'suffix' => '', 'text' => '' ];
		}

		return [
			'prefix' => (string) ( $point['prefix'] ?? '' ),
			'suffix' => (string) ( $point['suffix'] ?? '' ),
			'text'   => self::text( $point['text'] ?? '' ),
		];
	}

	/**
	 * Whether every label is a number, which is how a column chart of years is told from one of countries
	 *
	 * @param string[] $labels
	 *
	 * @return bool
	 */
	private static function all_numeric( array $labels ): bool {
		if ( 2 > count( $labels ) ) {
			return false;
		}

		foreach ( $labels as $label ) {
			if ( ! is_numeric( trim( (string) $label ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Drop the empty rows and trailing empty cells a saved sheet is padded with
	 *
	 * @param array $sheet
	 *
	 * @return array rows of trimmed strings
	 */
	private static function trim_grid( array $sheet ): array {
		$rows  = [];
		$width = 0;

		foreach ( $sheet as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$cells = [];
			$used  = 0;

			foreach ( array_values( $row ) as $column => $cell ) {
				$cells[ $column ] = is_scalar( $cell ) ? self::text( $cell ) : '';

				if ( '' !== $cells[ $column ] ) {
					$used = $column + 1;
				}
			}

			if ( ! $used ) {
				continue;
			}

			$rows[] = $cells;
			$width  = max( $width, $used );
		}

		foreach ( $rows as $index => $cells ) {
			$rows[ $index ] = array_slice( array_pad( $cells, $width, '' ), 0, $width );
		}

		return $rows;
	}

	/**
	 * Text as it was typed, on one line
	 *
	 * @param mixed $text
	 *
	 * @return string
	 */
	public static function text( $text ): string {
		if ( ! is_scalar( $text ) ) {
			return '';
		}

		$clean = preg_replace( '/\s+/u', ' ', (string) $text );

		// The u flag gives null for text that isn't valid UTF-8, which is still text
		if ( null === $clean ) {
			$clean = preg_replace( '/\s+/', ' ', (string) $text );
		}

		return trim( (string) $clean );
	}

	/**
	 * A number in plain form: a dot for the decimal point, no thousands separator, no trailing zeros
	 *
	 * A locale formatted number such as 1.234 can be read two ways, this can't
	 *
	 * A number under 1 that the decimal places would round away to 0, or down to a single digit, keeps its first three digits
	 * To two places 0.004 would be 0 and 0.0149 would be 0.01, and a model can't tell either from the number it was
	 *
	 * @param float|int $number
	 * @param int       $decimals the most decimal places to keep, more are kept for a small number
	 *
	 * @return string
	 */
	public static function num( $number, int $decimals = 6 ): string {
		$number = (float) $number;
		$size   = abs( $number );

		if ( self::SMALLEST <= $size && 1.0 > $size ) {
			// How many zeros follow the decimal point before the number's first digit
			$zeros = (int) ceil( -log10( $size ) ) - 1;

			if ( $zeros >= $decimals - 1 ) {
				$decimals = $zeros + 3;
			}
		}

		$text = number_format( $number, $decimals, '.', '' );

		if ( str_contains( $text, '.' ) ) {
			$text = rtrim( rtrim( $text, '0' ), '.' );
		}

		return '-0' === $text ? '0' : $text;
	}

	/**
	 * A number with its sign always shown
	 *
	 * @param float|int $number
	 * @param int       $decimals the most decimal places to keep
	 *
	 * @return string
	 */
	private static function signed( $number, int $decimals = 6 ): string {
		$text = self::num( $number, $decimals );

		return 0 < (float) $text ? '+' . $text : $text;
	}

	/**
	 * One row of comma separated values
	 *
	 * @param array $cells
	 *
	 * @return string
	 */
	private static function csv( array $cells ): string {
		$row = [];

		foreach ( $cells as $cell ) {
			$cell = (string) $cell;

			$row[] = preg_match( '/[",\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
		}

		return implode( ',', $row );
	}
}
