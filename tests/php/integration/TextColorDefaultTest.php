<?php
/**
 * Integration tests for the text color every chart is given
 *
 * get_chart_options_defaults() names a text color that extensions read as the one M Chart applies
 * Pins that the chart args carry it, for every type, so the two can't drift apart again
 */

declare( strict_types=1 );

final class TextColorDefaultTest extends M_Chart_Integration_Test_Case {

	private function chart_args( string $type ): array {
		$post_id = $this->create_chart( [], [
			'type' => $type,
			'data' => [ 'sets' => [ [ [ '', 'Sales', 'Costs' ], [ 'North', 5, 2 ], [ 'South', 3, 1 ] ] ] ],
		] );

		return m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) );
	}

	public function test_every_type_is_given_the_default_text_color(): void {
		$color = M_Chart_Chartjs::get_chart_options_defaults()['color'];

		$this->assertSame( '#222222', $color );

		foreach ( m_chart()->library( 'chartjs' )->get_type_options() as $type ) {
			$this->assertSame( $color, $this->chart_args( $type )['options']['color'] ?? null, $type );
		}
	}

	public function test_legend_text_keeps_the_color_it_had_before_the_default_was_sent(): void {
		$args = $this->chart_args( 'column' );

		$this->assertSame( $args['options']['color'], $args['options']['plugins']['legend']['labels']['color'] );
	}

	public function test_a_plugin_can_still_set_its_own_text_color(): void {
		add_filter( 'm_chart_chart_args', static function ( $chart_args ) {
			$chart_args['options']['color'] = '#005500';

			return $chart_args;
		} );

		$this->assertSame( '#005500', $this->chart_args( 'column' )['options']['color'] );
	}
}
