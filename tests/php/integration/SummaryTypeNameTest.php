<?php
/**
 * Integration tests for the chart type named in a chart's hidden summary
 *
 * A chart with no description gets a summary that opens with its type
 * Pins that the name is the translated one the editor's type menu shows, and what a type with no name gets
 */

declare( strict_types=1 );

final class SummaryTypeNameTest extends M_Chart_Integration_Test_Case {

	private array $names;

	public function set_up(): void {
		parent::set_up();

		$this->names = m_chart()->library( 'chartjs' )->type_option_names;
	}

	public function tear_down(): void {
		m_chart()->library( 'chartjs' )->type_option_names = $this->names;

		parent::tear_down();
	}

	private function summary( string $type ): string {
		$post_id = $this->create_chart( [ 'post_excerpt' => '' ], [ 'type' => $type ] );

		// The type is written straight to the meta, validation would turn one the library doesn't offer into the default
		$meta         = get_post_meta( $post_id, m_chart()->slug, true );
		$meta['type'] = $type;

		update_post_meta( $post_id, m_chart()->slug, $meta );

		$html = $this->render( fn() => m_chart()->get_chart( $post_id ) );

		$this->assertSame( 1, preg_match( '#<p id="[^"]+-summary"[^>]*>(.*?)</p>#s', $html, $match ), 'The chart has a hidden summary' );

		return trim( $match[1] );
	}

	public function test_every_type_is_named_as_the_type_menu_names_it(): void {
		foreach ( m_chart()->library( 'chartjs' )->get_type_options() as $type ) {
			$this->assertStringStartsWith( $this->names[ $type ] . ' chart.', $this->summary( $type ), $type );
		}
	}

	public function test_a_translated_name_is_used(): void {
		m_chart()->library( 'chartjs' )->type_option_names['stacked-bar'] = 'Barres empilées';

		$this->assertStringStartsWith( 'Barres empilées chart.', $this->summary( 'stacked-bar' ) );
	}

	public function test_a_name_stored_escaped_is_not_escaped_a_second_time(): void {
		// What esc_html__() makes of a translation with an apostrophe and an ampersand
		m_chart()->library( 'chartjs' )->type_option_names['euler'] = 'Diagramme d&#039;Euler &amp; co';

		$summary = $this->summary( 'euler' );

		$this->assertStringNotContainsString( '&amp;#039;', $summary );
		$this->assertStringNotContainsString( '&amp;amp;', $summary );
		$this->assertStringStartsWith( 'Diagramme d\'Euler & co chart.', html_entity_decode( $summary, ENT_QUOTES ) );
	}

	public function test_a_type_with_no_name_is_named_from_its_slug(): void {
		$this->assertStringStartsWith( 'No Such Type chart.', $this->summary( 'no-such-type' ) );
	}
}
