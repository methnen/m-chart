<?php
/**
 * Integration tests for the data sets of the charts that plot points: scatter and bubble
 *
 * A point is two values for a scatter chart and three for a bubble chart, the third being its size
 * Both are built by the same code from every layout a sheet can have: labels in the first row and first column
 * (read by rows or by columns), or labels on one side only, where the values are read as one run
 *
 * A sheet that stops short of a point's last value gives null for it and no PHP warning
 */

declare( strict_types=1 );

final class PointDataSetsTest extends M_Chart_Integration_Test_Case {

	private const ROWS_BOTH = [
		[ '', 'Days', 'pH', 'Jars' ],
		[ 'Dill', 3, 4.7, 20 ],
		[ 'Kimchi', 5, 4.4, 80 ],
		[ 'Kraut', '', 3.6, 5 ],
	];

	private const HEADER_ROW_ONLY = [
		[ 'Days', 'pH', 'Jars' ],
		[ 3, 4.7, 20 ],
		[ 5, 4.4, 80 ],
	];

	private const LABEL_COLUMN_ONLY = [
		[ 'Days', 3, 5 ],
		[ 'pH', 4.7, 4.4 ],
		[ 'Jars', 20, 80 ],
		[ 'Days 2', 1, 2 ],
		[ 'pH 2', 6, 7 ],
	];

	private const TWO_VALUES_A_POINT = [
		[ '', 'Days', 'pH' ],
		[ 'Dill', 3, 4.7 ],
	];

	private const HEADERS_AND_NOTHING_ELSE = [
		[ '', 'Days', 'pH', 'Jars' ],
		[ 'Dill', '', '', '' ],
	];

	/**
	 * The points of the first data set of a chart with the same sheet twice
	 *
	 * @return array [ the points, the labels of the two data sets ]
	 */
	private function points( string $type, string $parse_in, array $sheet ): array {
		$post_id = $this->create_chart( [], [
			'type'      => $type,
			'parse_in'  => $parse_in,
			'data'      => [ 'sets' => [ $sheet, $sheet ] ],
			'set_names' => [ 'First', 'Second' ],
		] );

		$args     = m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) );
		$datasets = $args['data']['datasets'];

		$this->assertCount( 2, $datasets, 'one data set per sheet' );
		$this->assertSame( $datasets[0]['data'], $datasets[1]['data'], 'the same sheet gives the same points' );

		return [ $datasets[0]['data'], array_column( $datasets, 'label' ) ];
	}

	public static function a_sheet_with_labels_on_both_sides(): array {
		return [
			'scatter read by rows'    => [ 'scatter', 'rows' ],
			'scatter read by columns' => [ 'scatter', 'columns' ],
			'bubble read by rows'     => [ 'bubble', 'rows' ],
			'bubble read by columns'  => [ 'bubble', 'columns' ],
		];
	}

	/**
	 * @dataProvider a_sheet_with_labels_on_both_sides
	 */
	public function test_a_row_is_a_point_named_by_its_first_cell( string $type, string $parse_in ): void {
		[ $points, $labels ] = $this->points( $type, $parse_in, self::ROWS_BOTH );

		$expected = [
			[ 'x' => 3.0, 'y' => 4.7, 'r' => 20.0, 'label' => 'Dill' ],
			[ 'x' => 5.0, 'y' => 4.4, 'r' => 80.0, 'label' => 'Kimchi' ],
			// A cell with no number in it is a value the chart leaves out
			[ 'x' => null, 'y' => 3.6, 'r' => 5.0, 'label' => 'Kraut' ],
		];

		if ( 'scatter' === $type ) {
			$expected = array_map( static fn( $point ) => array_diff_key( $point, [ 'r' => true ] ), $expected );
		}

		$this->assertSame( $expected, $points );
		$this->assertSame( [ 'First', 'Second' ], $labels );
	}

	/**
	 * The cells as typed go to the page beside the points, the data labels and a bubble's size are written from them
	 * The helper reads them a point at a time, so they have to come in the order the points do
	 *
	 * @dataProvider a_sheet_with_labels_on_both_sides
	 */
	public function test_the_cells_as_typed_are_handed_over_a_point_at_a_time( string $type, string $parse_in ): void {
		$sheet = [
			[ '', 'Days', 'pH', 'Jars' ],
			[ 'Dill', '3 d', '4.7', '$20' ],
			[ 'Kimchi', '5 d', '4.4', '$80' ],
			[ 'Kraut', '7 d', '3.6', '$5' ],
			[ 'Olives', '9 d', '3.9', '$12' ],
		];

		$post_id = $this->create_chart( [], [
			'type'     => $type,
			'parse_in' => $parse_in,
			'data'     => [ 'sets' => [ $sheet ] ],
		] );

		$dataset = m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )['data']['datasets'][0];

		// Through JSON, which is how the page gets them
		$raw = json_decode( wp_json_encode( $dataset['rawData'] ), true );

		$this->assertCount( 4, $dataset['data'] );
		$this->assertCount( 4, $raw, 'one entry per point' );

		foreach ( $dataset['data'] as $index => $point ) {
			$this->assertEquals( $point['x'], $raw[ $index ][0]['value'], "x of point {$index}" );
			$this->assertSame( ' d', $raw[ $index ][0]['suffix'], "x of point {$index}" );
			$this->assertEquals( $point['y'], $raw[ $index ][1]['value'], "y of point {$index}" );
			$this->assertEquals( [ 20, 80, 5, 12 ][ $index ], $raw[ $index ][2]['value'], "size of point {$index}" );
			$this->assertSame( '$', $raw[ $index ][2]['prefix'], "size of point {$index}" );
		}
	}

	public function test_a_run_of_values_under_a_header_row_is_cut_into_points(): void {
		// Read row by row: 3, 4.7, 20, 5, 4.4, 80
		$this->assertSame(
			[ [ 'x' => 3.0, 'y' => 4.7 ], [ 'x' => 20.0, 'y' => 5.0 ], [ 'x' => 4.4, 'y' => 80.0 ] ],
			$this->points( 'scatter', 'rows', self::HEADER_ROW_ONLY )[0]
		);

		$this->assertSame(
			[ [ 'x' => 3.0, 'y' => 4.7, 'r' => 20.0 ], [ 'x' => 5.0, 'y' => 4.4, 'r' => 80.0 ] ],
			$this->points( 'bubble', 'rows', self::HEADER_ROW_ONLY )[0]
		);
	}

	public function test_a_run_that_stops_part_way_through_a_point_leaves_that_point_out(): void {
		// Ten values: five points of two, or three points of three and one value over
		$this->assertSame(
			[ [ 'x' => 3.0, 'y' => 5.0 ], [ 'x' => 4.7, 'y' => 4.4 ], [ 'x' => 20.0, 'y' => 80.0 ], [ 'x' => 1.0, 'y' => 2.0 ], [ 'x' => 6.0, 'y' => 7.0 ] ],
			$this->points( 'scatter', 'rows', self::LABEL_COLUMN_ONLY )[0]
		);

		$this->assertSame(
			[ [ 'x' => 3.0, 'y' => 5.0, 'r' => 4.7 ], [ 'x' => 4.4, 'y' => 20.0, 'r' => 80.0 ], [ 'x' => 1.0, 'y' => 2.0, 'r' => 6.0 ] ],
			$this->points( 'bubble', 'rows', self::LABEL_COLUMN_ONLY )[0]
		);
	}

	/**
	 * @dataProvider a_sheet_with_labels_on_both_sides
	 */
	public function test_a_point_the_sheet_has_no_size_for_gets_none_and_no_warning( string $type, string $parse_in ): void {
		[ $points ] = $this->points( $type, $parse_in, self::TWO_VALUES_A_POINT );

		$expected = 'bubble' === $type
			? [ [ 'x' => 3.0, 'y' => 4.7, 'r' => null, 'label' => 'Dill' ] ]
			: [ [ 'x' => 3.0, 'y' => 4.7, 'label' => 'Dill' ] ];

		$this->assertSame( $expected, $points );
	}

	/**
	 * @dataProvider a_sheet_with_labels_on_both_sides
	 */
	public function test_a_sheet_with_labels_and_no_values_gives_no_points_and_no_warning( string $type, string $parse_in ): void {
		$this->assertSame( [], $this->points( $type, $parse_in, self::HEADERS_AND_NOTHING_ELSE )[0] );
	}
}
