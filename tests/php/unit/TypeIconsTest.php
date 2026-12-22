<?php
/**
 * Unit tests for the chart type icons
 *
 * The chart list in wp-admin and the block's chart picker show an icon for a chart's type
 * The stylesheets get their rules from one list of types in the Sass, which has to keep up with the types PHP knows
 * A type that is missing from it shows no icon in the list and the pie icon in the block
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 3 ) . '/components/class-m-chart-chartjs.php';

final class TypeIconsTest extends TestCase {

	private const COMPONENTS = __DIR__ . '/../../../components';

	/**
	 * @return string[] the chart types, as M_Chart_Chartjs declares them
	 */
	private function types(): array {
		return ( new ReflectionClass( M_Chart_Chartjs::class ) )->getDefaultProperties()['type_options'];
	}

	public function test_the_sass_list_of_types_is_the_one_php_has(): void {
		$sass = file_get_contents( self::COMPONENTS . '/sass/_global-mixins-and-variables.scss' );

		$this->assertSame( 1, preg_match( '/^\$chart-types:\s*(.+);$/m', $sass, $match ), 'the list of chart types is in the shared Sass partial' );
		$this->assertSame( $this->types(), array_map( 'trim', explode( ',', $match[1] ) ) );
	}

	public function test_every_type_has_an_icon_file(): void {
		foreach ( $this->types() as $type ) {
			$this->assertFileExists( self::COMPONENTS . '/images/types/' . $type . '.svg' );
		}
	}

	public function test_the_built_stylesheets_have_a_rule_for_every_type(): void {
		$admin = file_get_contents( self::COMPONENTS . '/css/m-chart-admin.css' );
		$block = file_get_contents( self::COMPONENTS . '/block/index.css' );

		foreach ( $this->types() as $type ) {
			$this->assertStringContainsString( 'span.type.' . $type . '::after', $admin, "the chart list has an icon for {$type}" );

			// Once in the list of charts to pick from and once for the chart that was picked
			$this->assertSame( 2, substr_count( $block, '.icon.' . $type . ':before' ), "the block has both of its icons for {$type}" );
		}
	}
}
