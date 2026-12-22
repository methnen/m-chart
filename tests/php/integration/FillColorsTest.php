<?php
/**
 * Integration tests for the see through fills some chart types are given: area, radar area, bubble, boxplot and a flat treemap
 *
 * A fill is the theme's color for the data set made see through, written as an rgba() color
 * A theme is somebody's PHP file, so a color in it can be something other than a hex color
 * Such a color can't be made see through, the chart is drawn with it as it is
 */

declare( strict_types=1 );

final class FillColorsTest extends M_Chart_Integration_Test_Case {

	private string $dir;

	private array $directories;

	public function set_up(): void {
		parent::set_up();

		// A fresh directory per test, the theme loader caches by path for the length of the request
		$this->dir = trailingslashit( get_temp_dir() ) . 'm-chart-fill-themes-' . wp_generate_password( 12, false ) . '/';

		mkdir( $this->dir );

		file_put_contents( $this->dir . 'hex.php', "<?php\n/**\n * Theme Name: Hex\n */\nreturn [ 'colors' => [ '#ed6d85', '#0a0' ] ];\n" );
		file_put_contents( $this->dir . 'named.php', "<?php\n/**\n * Theme Name: Named\n */\nreturn [ 'colors' => [ 'rebeccapurple', 'rgb(1, 2, 3)' ] ];\n" );

		$chartjs = m_chart()->library( 'chartjs' );

		$this->directories          = $chartjs->theme_directories;
		$chartjs->theme_directories = [ $this->dir ];
	}

	public function tear_down(): void {
		m_chart()->library( 'chartjs' )->theme_directories = $this->directories;

		array_map( 'unlink', glob( $this->dir . '*' ) );
		rmdir( $this->dir );

		parent::tear_down();
	}

	/**
	 * The data sets of a chart drawn with one of the themes above
	 */
	private function datasets( array $meta ): array {
		$post_id = $this->create_chart( [], $meta );

		return m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )['data']['datasets'];
	}

	private const TWO_SERIES = [
		[ '', '2022', '2023' ],
		[ 'Dill', 3, 5 ],
		[ 'Kimchi', 4, 6 ],
	];

	public static function types_with_a_fill_per_series(): array {
		return [
			'area'       => [ 'area' ],
			'radar area' => [ 'radar-area' ],
		];
	}

	/**
	 * @dataProvider types_with_a_fill_per_series
	 */
	public function test_a_series_is_filled_with_its_color_half_see_through( string $type ): void {
		$datasets = $this->datasets( [ 'type' => $type, 'theme' => 'hex', 'data' => [ 'sets' => [ self::TWO_SERIES ] ] ] );

		$this->assertSame( 'rgba(237, 109, 133, 0.5)', $datasets[0]['backgroundColor'] );
		// The short form of a hex color is read as well
		$this->assertSame( 'rgba(0, 170, 0, 0.5)', $datasets[1]['backgroundColor'] );
	}

	public function test_bubbles_and_boxes_are_filled_the_same_way(): void {
		$bubbles = $this->datasets( [
			'type'  => 'bubble',
			'theme' => 'hex',
			'data'  => [ 'sets' => [ [ [ '', 'x', 'y', 'size' ], [ 'Dill', 1, 2, 3 ] ] ] ],
		] );

		$this->assertSame( 'rgba(237, 109, 133, 0.5)', $bubbles[0]['backgroundColor'] );

		$boxes = $this->datasets( [
			'type'      => 'boxplot',
			'theme'     => 'hex',
			'data'      => [ 'sets' => [ [ [ 'Dill', 'Kimchi' ], [ 3, 4 ], [ 5, 6 ], [ 7, 8 ] ], [ [ 'Dill', 'Kimchi' ], [ 1, 2 ], [ 3, 4 ], [ 5, 6 ] ] ] ],
			'set_names' => [ 'First', 'Second' ],
		] );

		$this->assertSame( 'rgba(237, 109, 133, 0.5)', $boxes[0]['backgroundColor'] );
		$this->assertSame( 'rgba(0, 170, 0, 0.5)', $boxes[1]['backgroundColor'] );
	}

	public function test_a_flat_treemap_shades_one_color_by_value(): void {
		$datasets = $this->datasets( [
			'type'  => 'treemap',
			'theme' => 'hex',
			'data'  => [ 'sets' => [ [ [ 'Dill', 100 ], [ 'Kimchi', 50 ], [ 'Kraut', 1 ] ] ] ],
		] );

		// The largest is solid, the smallest never fades out altogether
		$this->assertSame(
			[ 'rgba(237, 109, 133, 1)', 'rgba(237, 109, 133, 0.5)', 'rgba(237, 109, 133, 0.15)' ],
			$datasets[0]['mChartColors']
		);
	}

	/**
	 * @dataProvider types_with_a_fill_per_series
	 */
	public function test_a_theme_color_that_is_not_a_hex_color_is_used_as_it_is( string $type ): void {
		$datasets = $this->datasets( [ 'type' => $type, 'theme' => 'named', 'data' => [ 'sets' => [ self::TWO_SERIES ] ] ] );

		$this->assertSame( 'rebeccapurple', $datasets[0]['backgroundColor'] );
		$this->assertSame( 'rgb(1, 2, 3)', $datasets[1]['backgroundColor'] );
	}

	public function test_a_boxplot_and_a_treemap_are_drawn_with_such_a_color_too(): void {
		$boxes = $this->datasets( [
			'type'  => 'boxplot',
			'theme' => 'named',
			'data'  => [ 'sets' => [ [ [ 'Dill', 'Kimchi' ], [ 3, 4 ], [ 5, 6 ], [ 7, 8 ] ] ] ],
		] );

		$this->assertContains( 'rebeccapurple', (array) $boxes[0]['backgroundColor'] );

		$treemap = $this->datasets( [
			'type'  => 'treemap',
			'theme' => 'named',
			'data'  => [ 'sets' => [ [ [ 'Dill', 100 ], [ 'Kimchi', 50 ] ] ] ],
		] );

		$this->assertSame( [ 'rebeccapurple', 'rebeccapurple' ], $treemap[0]['mChartColors'] );
	}
}
