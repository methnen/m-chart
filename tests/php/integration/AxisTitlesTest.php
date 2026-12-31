<?php
/**
 * Integration tests for the titles of a chart's two axes
 *
 * An axis shows its title, its units, or the title with the units in brackets after it
 * Both axes are built by the same code, and the name of a unit is looked up in one place for the chart and for the AI description's facts
 */

declare( strict_types=1 );

final class AxisTitlesTest extends M_Chart_Integration_Test_Case {

	private string $unit = '';

	public function set_up(): void {
		parent::set_up();

		$term = wp_insert_term( 'R&D hours "a" week', m_chart()->slug . '-units' );

		$this->unit = get_term( $term['term_id'] )->slug;
	}

	/**
	 * The title of both axes of a chart
	 *
	 * @return array [ 'x' => the x axis title args, 'y' => the y axis title args ]
	 */
	private function titles( array $meta ): array {
		$post_id = $this->create_chart( [], $meta );
		$scales  = m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )['options']['scales'];

		return [ 'x' => $scales['x']['title'], 'y' => $scales['y']['title'] ];
	}

	public static function axes(): array {
		return [
			'the x axis' => [ 'x', 'y' ],
			'the y axis' => [ 'y', 'x' ],
		];
	}

	/**
	 * @dataProvider axes
	 */
	public function test_an_axis_with_nothing_to_say_has_no_title( string $axis, string $other ): void {
		$titles = $this->titles( [ $other . '_title' => 'Something' ] );

		$this->assertSame( [ 'color' => '#222222', 'display' => false, 'text' => '' ], $titles[ $axis ] );
		$this->assertSame( [ 'color' => '#222222', 'display' => true, 'text' => 'Something' ], $titles[ $other ], 'The other axis is not affected' );
	}

	/**
	 * @dataProvider axes
	 */
	public function test_an_axis_shows_its_title( string $axis ): void {
		$this->assertSame(
			[ 'color' => '#222222', 'display' => true, 'text' => 'Jars & "lids" <i>sold</i>' ],
			$this->titles( [ $axis . '_title' => 'Jars & "lids" <i>sold</i>' ] )[ $axis ],
			'As it was typed'
		);
	}

	/**
	 * @dataProvider axes
	 */
	public function test_units_stand_in_for_a_title_that_is_not_there( string $axis ): void {
		$this->assertSame(
			[ 'color' => '#222222', 'display' => true, 'text' => 'R&D hours "a" week' ],
			$this->titles( [ $axis . '_units' => $this->unit ] )[ $axis ]
		);
	}

	/**
	 * @dataProvider axes
	 */
	public function test_units_follow_the_title_in_brackets( string $axis ): void {
		$this->assertSame(
			[ 'color' => '#222222', 'display' => true, 'text' => 'Time (R&D hours "a" week)' ],
			$this->titles( [ $axis . '_title' => 'Time', $axis . '_units' => $this->unit ] )[ $axis ]
		);
	}

	/**
	 * @dataProvider axes
	 */
	public function test_a_unit_that_no_longer_exists_is_left_out( string $axis ): void {
		$this->assertSame(
			[ 'color' => '#222222', 'display' => true, 'text' => 'Time' ],
			$this->titles( [ $axis . '_title' => 'Time', $axis . '_units' => 'no-such-unit' ] )[ $axis ]
		);

		$this->assertSame(
			[ 'color' => '#222222', 'display' => false, 'text' => '' ],
			$this->titles( [ $axis . '_units' => 'no-such-unit' ] )[ $axis ],
			'And on its own it gives the axis no title'
		);
	}

	public function test_the_axis_labels_are_dark_enough_to_read(): void {
		$post_id = $this->create_chart();
		$scales  = m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )['options']['scales'];

		$this->assertSame( '#222222', $scales['x']['ticks']['color'] );
		$this->assertSame( '#222222', $scales['y']['ticks']['color'] );
	}

	public function test_a_units_name_is_looked_up_by_its_slug(): void {
		// The name comes back the way WordPress stores it, the chart and the AI facts each decode it for where they put it
		$this->assertSame( 'R&amp;D hours "a" week', m_chart()->get_unit_name( $this->unit ) );

		$this->assertSame( '', m_chart()->get_unit_name( 'no-such-unit' ) );
		$this->assertSame( '', m_chart()->get_unit_name( '' ) );
		$this->assertSame( '', m_chart()->get_unit_name( null ) );
		$this->assertSame( '', m_chart()->get_unit_name( [ $this->unit ] ) );
	}

	public function test_the_ai_facts_name_the_same_units_the_axes_show(): void {
		$post_id = $this->create_chart( [], [ 'x_units' => $this->unit, 'y_title' => 'Time', 'y_units' => 'no-such-unit' ] );
		$axes    = m_chart()->ai()->get_chart_facts( $post_id )['axes'];

		$this->assertSame( 'R&D hours "a" week', $axes['horizontal']['units'] );
		$this->assertSame( '', $axes['vertical']['units'] );
	}
}
