<?php
/**
 * Integration tests for the chart type traits as rendering reads them
 *
 * The traits table says what each type can do, the editor shows its fields by it and the chart is built by it
 * Pins that a trait changed through the m_chart_type_traits filter changes the chart, not only the editor
 */

declare( strict_types=1 );

final class TypeTraitsRenderTest extends M_Chart_Integration_Test_Case {

	private const SHEET = [ [ '', 'Sales', 'Costs' ], [ 'North', 5, 2 ], [ 'South', 3, 1 ] ];

	private function chart_args( string $type, array $meta = [] ): array {
		$post_id = $this->create_chart( [], array_merge( [
			'type' => $type,
			'data' => [ 'sets' => [ self::SHEET ] ],
		], $meta ) );

		return m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) );
	}

	private function set_trait( string $type, string $trait, bool $value ): void {
		add_filter( 'm_chart_type_traits', static function ( $traits ) use ( $type, $trait, $value ) {
			$traits[ $type ][ $trait ] = $value;

			return $traits;
		} );
	}

	public function test_the_stacked_types_stack_both_scales_and_no_other_type_does(): void {
		foreach ( m_chart()->library( 'chartjs' )->get_type_options() as $type ) {
			$scales  = $this->chart_args( $type )['options']['scales'] ?? [];
			$stacked = ! empty( $scales['x']['stacked'] ) && ! empty( $scales['y']['stacked'] );

			$this->assertSame( in_array( $type, [ 'stacked-column', 'stacked-bar' ], true ), $stacked, $type );
		}
	}

	public function test_a_type_given_the_stacked_trait_is_stacked(): void {
		$this->set_trait( 'column', 'stacked', true );

		$scales = $this->chart_args( 'column' )['options']['scales'];

		$this->assertTrue( $scales['x']['stacked'] );
		$this->assertTrue( $scales['y']['stacked'] );
	}

	public function test_a_type_given_the_stacked_trait_is_described_as_stacked(): void {
		$this->set_trait( 'column', 'stacked', true );

		$post_id = $this->create_chart( [], [ 'type' => 'column', 'data' => [ 'sets' => [ self::SHEET ] ] ] );

		$this->assertSame( 'stacked', m_chart()->ai()->get_chart_facts( $post_id )['shape'] );
	}

	public function test_a_stacked_type_that_loses_the_trait_is_drawn_side_by_side(): void {
		$this->set_trait( 'stacked-column', 'stacked', false );

		$scales = $this->chart_args( 'stacked-column' )['options']['scales'];

		$this->assertArrayNotHasKey( 'stacked', $scales['x'] );
		$this->assertArrayNotHasKey( 'stacked', $scales['y'] );
	}

	public function test_a_type_with_no_legend_trait_never_shows_one(): void {
		$this->assertTrue( $this->chart_args( 'line', [ 'legend' => 1 ] )['options']['plugins']['legend']['display'] );
		$this->assertFalse( $this->chart_args( 'treemap', [ 'legend' => 1 ] )['options']['plugins']['legend']['display'] );

		$this->set_trait( 'line', 'legend', false );

		$this->assertFalse( $this->chart_args( 'line', [ 'legend' => 1 ] )['options']['plugins']['legend']['display'] );
	}

	public function test_the_y_minimum_is_only_applied_to_a_type_with_the_trait(): void {
		$meta = [ 'y_min' => 1, 'y_min_value' => 2 ];

		$this->assertEquals( 2, $this->chart_args( 'line', $meta )['options']['scales']['y']['min'] );
		$this->assertArrayNotHasKey( 'min', $this->chart_args( 'column', $meta )['options']['scales']['y'] );

		$this->set_trait( 'column', 'y_min', true );

		$this->assertEquals( 2, $this->chart_args( 'column', $meta )['options']['scales']['y']['min'] );
	}

	public function test_the_constrained_y_axis_is_only_flagged_for_a_type_with_the_trait(): void {
		$meta = [ 'constrain_y_axis' => 1 ];

		$this->assertTrue( $this->chart_args( 'boxplot', $meta )['options']['plugins']['mchart']['constrain_y_axis'] );
		$this->assertArrayNotHasKey( 'constrain_y_axis', $this->chart_args( 'column', $meta )['options']['plugins']['mchart'] ?? [] );

		$this->set_trait( 'column', 'constrain_y', true );

		$this->assertTrue( $this->chart_args( 'column', $meta )['options']['plugins']['mchart']['constrain_y_axis'] );
	}
}
