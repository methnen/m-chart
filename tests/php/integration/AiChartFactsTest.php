<?php
/**
 * Integration tests for M_Chart_AI::get_chart_facts()
 *
 * The facts a description is written from are read off the chart args, the same data the chart is drawn from
 * Every chart type has a fixture, each one is saved through the plugin's own validation and read back here
 */

declare( strict_types=1 );

final class AiChartFactsTest extends M_Chart_Integration_Test_Case {

	// What each fixture's data should be read as
	private const SHAPES = [
		'pickle-line'           => 'series',
		'pickle-spline'         => 'series',
		'pickle-area'           => 'series',
		'pickle-column'         => 'series',
		'pickle-bar'            => 'series',
		'pickle-stacked-column' => 'stacked',
		'pickle-stacked-bar'    => 'stacked',
		'pickle-pie'            => 'whole',
		'pickle-doughnut'       => 'whole',
		'pickle-polar'          => 'polar',
		'pickle-radar'          => 'radar',
		'pickle-radar-area'     => 'radar',
		'pickle-scatter'        => 'points',
		'pickle-bubble'         => 'points',
		'pickle-boxplot'        => 'distribution',
		'pickle-violin'         => 'distribution',
		'boxplot-multi-sheet'   => 'distribution',
		'pickle-treemap'        => 'hierarchy',
		'treemap-hierarchical'  => 'hierarchy',
		'pickle-venn'           => 'sets',
		'pickle-euler'          => 'sets',
	];

	/**
	 * Save a fixture as a chart
	 *
	 * @return int the chart's post ID
	 */
	private function chart_from_fixture( string $name, array $post_args = [] ): int {
		$fixture = json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/charts/' . $name . '.json' ), true );
		$title   = $fixture['_post_title'] ?? $name;

		unset( $fixture['_post_title'] );

		return $this->create_chart( array_merge( [ 'post_title' => $title ], $post_args ), $fixture );
	}

	public function test_there_is_an_expected_shape_for_every_fixture(): void {
		$fixtures = array_map(
			static fn( $path ) => basename( $path, '.json' ),
			glob( dirname( __DIR__, 2 ) . '/fixtures/charts/*.json' )
		);

		// These two are about awkward text and awkward rows, they have tests of their own below
		$fixtures = array_diff( $fixtures, [ 'special-characters', 'jagged-rows', 'line-3x3' ] );

		sort( $fixtures );

		$expected = array_keys( self::SHAPES );

		sort( $expected );

		$this->assertSame( $expected, array_values( $fixtures ) );
	}

	public function test_every_chart_type_is_read_as_the_right_shape(): void {
		foreach ( self::SHAPES as $name => $shape ) {
			$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( $name ) );

			$this->assertFalse( $facts['empty'], "{$name} has something to describe" );
			$this->assertSame( $shape, $facts['shape'], "{$name} is read as {$shape}" );
			$this->assertGreaterThan( 0, $facts['counts']['values'], "{$name} has plotted values" );

			$text = M_Chart_AI_Facts::render( $facts );

			$this->assertStringStartsWith( 'Chart type: ', $text, $name );
			$this->assertStringNotContainsString( 'Array', $text, "{$name} renders without a stray array" );
		}
	}

	public function test_the_line_fixture_reads_the_way_the_chart_draws_it(): void {
		$post_id = $this->chart_from_fixture( 'pickle-line' );
		$facts   = m_chart()->ai()->get_chart_facts( $post_id );
		$text    = M_Chart_AI_Facts::render( $facts );

		$this->assertSame( $post_id, $facts['post_id'] );
		$this->assertSame( 'Line', $facts['type_name'] );
		$this->assertTrue( $facts['ordered'] );
		$this->assertSame( [ 'values' => 40, 'sent' => 40 ], $facts['counts'] );

		$this->assertStringContainsString( 'Title: Cucumber yield by top producer country, 2014-2023', $text );
		$this->assertStringContainsString( 'Horizontal axis: Year', $text );
		$this->assertStringContainsString( 'Vertical axis: Yield (tonnes/hectare)', $text );
		$this->assertStringContainsString( 'Data: 4 series x 10 categories, all 40 values shown', $text );
		$this->assertStringContainsString( 'Spain,67,69,71,73,76,78,80,82,85,87', $text );
		$this->assertStringContainsString( '- Spain: lowest 67 (2014), highest 87 (2023), first 67, last 87, change +20 (+29.9%), mean 76.8', $text );
		$this->assertStringContainsString( '- Overall: highest 87 (Spain, 2023), lowest 11 (Russia, 2014)', $text );
	}

	public function test_the_pie_fixture_carries_its_suffix_once_and_its_shares(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( 'pickle-pie' ) );
		$text  = M_Chart_AI_Facts::render( $facts );

		$this->assertSame( 79.0, $facts['stats']['total'] );
		$this->assertStringContainsString( 'Values are written with the suffix " B CNY"', $text );
		$this->assertStringContainsString( 'Sichuan pao cai (泡菜),33,41.8%', $text );
		$this->assertStringContainsString( '- Total: 79', $text );
	}

	public function test_the_scatter_fixture_has_a_group_of_points_per_sheet(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( 'pickle-scatter' ) );

		$this->assertCount( 4, $facts['datasets'] );
		$this->assertSame( 'Kimchi (15°C)', $facts['datasets'][0]['name'] );
		$this->assertSame( 0.0, $facts['datasets'][0]['stats']['x_min'] );
		$this->assertLessThan( -0.7, $facts['datasets'][0]['stats']['correlation'] );
	}

	public function test_the_bubble_fixture_names_what_its_three_values_are(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( 'pickle-bubble' ) );

		$this->assertSame( [ 'x' => 'Consumption', 'y' => 'Production', 'r' => 'Export volume' ], $facts['datasets'][0]['dims'] );
		$this->assertStringContainsString( 'China,55,55,80', M_Chart_AI_Facts::render( $facts ) );
	}

	public function test_the_boxplot_fixture_is_summarised(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( 'pickle-boxplot' ) );
		$dill  = $facts['datasets'][0]['summaries'][0];

		$this->assertSame( 'Dill pickle', $dill['label'] );
		$this->assertSame( 10, $dill['n'] );
		$this->assertSame( 3.4, $dill['min'] );
		$this->assertSame( 4.0, $dill['max'] );
		$this->assertEqualsWithDelta( 3.675, $dill['median'], 0.0001 );
	}

	public function test_the_venn_fixture_adds_up(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->chart_from_fixture( 'pickle-venn' ) );

		$this->assertSame( [ 'Cucumbers', 'Cabbages', 'Chillies' ], $facts['datasets'][0]['sets'] );
		$this->assertSame( array_sum( array_column( $facts['datasets'][0]['regions'], 'value' ) ), $facts['stats']['union'] );
		// Cucumbers alone, plus every overlap they are part of
		$this->assertGreaterThanOrEqual( 7.0, $facts['stats']['set_totals']['Cucumbers'] );
	}

	public function test_text_reaches_the_facts_as_it_was_typed(): void {
		$units = wp_insert_term( 'kg & lb', m_chart()->slug . '-units' );

		$post_id = $this->create_chart(
			[ 'post_title' => 'R&D <spend> "quoted"' ],
			[
				'type'      => 'column',
				'subtitle'  => 'A & B > C',
				'x_title'   => "Year's <end>",
				'y_title'   => 'Weight',
				'y_units'   => get_term( $units['term_id'] )->slug,
				'source'    => 'Smith & Sons',
				'data'      => [ 'sets' => [ [ [ '', 'R&D', '<5%' ], [ 'Café &amp; bar', 1, 2 ] ] ] ],
				'set_names' => [ 'Sheet 1' ],
			]
		);

		$text = M_Chart_AI_Facts::render( m_chart()->ai()->get_chart_facts( $post_id ) );

		$this->assertStringContainsString( 'Subtitle: A & B > C', $text );
		$this->assertStringContainsString( "Horizontal axis: Year's <end>", $text );
		$this->assertStringContainsString( 'Vertical axis: Weight (kg & lb)', $text );
		$this->assertStringContainsString( 'Source: Smith & Sons', $text );
		$this->assertStringContainsString( ',R&D,<5%', $text );
		$this->assertStringContainsString( 'Café &amp; bar,1,2', $text );
	}

	public function test_unsaved_meta_and_title_are_described_in_place_of_the_saved_ones(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Saved title' ] );

		$meta = wp_unslash( $this->validated_meta( [
			'type' => 'pie',
			'data' => [ 'sets' => [ [ [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ] ],
		] ) );

		$facts = m_chart()->ai()->get_chart_facts( $post_id, $meta, 'Typed title' );

		$this->assertSame( 'Typed title', $facts['title'] );
		$this->assertSame( 'whole', $facts['shape'] );
		$this->assertSame( [ 'Dill', 'Kimchi' ], $facts['categories'] );

		// A chart that has never been saved works too
		$stub = new WP_Post( (object) [ 'ID' => 0, 'post_title' => '', 'post_type' => m_chart()->slug, 'post_status' => 'auto-draft' ] );

		$this->assertSame( 'whole', m_chart()->ai()->get_chart_facts( $stub, $meta, 'New' )['shape'] );
	}

	public function test_a_filter_on_the_title_does_not_reach_the_facts(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Plain title', 'post_password' => 'secret' ] );

		$this->assertSame( 'Plain title', m_chart()->ai()->get_chart_facts( $post_id )['title'] );
	}

	public function test_a_chart_shown_as_something_else_is_read_as_a_table(): void {
		$post_id = $this->create_chart();

		add_filter( 'm_chart_render_uses_chartjs', '__return_false' );

		$facts = m_chart()->ai()->get_chart_facts( $post_id );

		$this->assertSame( 'table', $facts['shape'] );
		$this->assertStringContainsString( "A,B\nRow,1,2", M_Chart_AI_Facts::render( $facts ) );
	}

	public function test_a_chart_with_no_data_is_empty(): void {
		$post_id = $this->create_chart( [], [ 'data' => [ 'sets' => [ [ [ '', '' ], [ '', '' ] ] ] ] ] );

		$this->assertTrue( m_chart()->ai()->get_chart_facts( $post_id )['empty'] );
		$this->assertSame( [], m_chart()->ai()->get_chart_facts( 0 ) );
	}

	public function test_the_cap_and_the_facts_can_be_filtered(): void {
		$post_id = $this->chart_from_fixture( 'pickle-line' );

		add_filter( 'm_chart_ai_max_cells', static fn() => 12 );

		add_filter( 'm_chart_ai_chart_facts', static function ( $facts, $post, $post_meta ) {
			$facts['notes'][] = 'Note for ' . $post->ID . ' (' . $post_meta['type'] . ')';

			return $facts;
		}, 10, 3 );

		$facts = m_chart()->ai()->get_chart_facts( $post_id );

		$this->assertSame( 40, $facts['counts']['values'] );
		$this->assertLessThan( 40, $facts['counts']['sent'] );
		$this->assertStringEndsWith( 'Note for ' . $post_id . ' (line)', M_Chart_AI_Facts::render( $facts ) );
	}

	public function test_reading_the_facts_leaves_the_shared_parser_as_it_was(): void {
		$post_id = $this->chart_from_fixture( 'pickle-scatter' );
		$parser  = m_chart()->parse();

		$parser->parse_data( [ [ '', 'Mine' ], [ 'Row', 42 ] ], 'rows' );

		$before = get_object_vars( $parser );

		m_chart()->ai()->get_chart_facts( $post_id );

		$this->assertEquals( $before, get_object_vars( $parser ) );
	}
}
