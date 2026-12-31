<?php
/**
 * Integration tests for what reads a sheet past its padding
 *
 * The editor's spreadsheet saves more rows and columns than were filled in, and a sheet can have an empty row between two blocks of data
 * The hidden summary a screen reader is read, and the treemap, venn and box plot builders, all go by the data that is really there
 * They ask M_Chart_Parse for it, the same way the parser does when it looks for the labels
 */

declare( strict_types=1 );

final class SheetPaddingTest extends M_Chart_Integration_Test_Case {

	/**
	 * A sheet the way the editor saves it: wider and longer than its data, with an empty row in the middle
	 */
	private function padded( array $sheet ): array {
		$width  = max( array_map( 'count', $sheet ) ) + 3;
		$padded = [];

		foreach ( $sheet as $index => $row ) {
			$padded[] = array_pad( $row, $width, '' );

			if ( 1 === $index ) {
				$padded[] = array_fill( 0, $width, '' );
			}
		}

		$padded[] = array_fill( 0, $width, ' ' );
		$padded[] = array_fill( 0, $width, '' );

		return $padded;
	}

	private function chart_data( string $type, array $sheet, string $parse_in = 'rows' ): array {
		$post_id = $this->create_chart( [], [
			'type'     => $type,
			'parse_in' => $parse_in,
			'data'     => [ 'sets' => [ $sheet ] ],
		] );

		return m_chart()->library( 'chartjs' )->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )['data'];
	}

	private function summary( array $sets ): string {
		$post_id = $this->create_chart( [ 'post_excerpt' => '' ], [
			'data'      => [ 'sets' => $sets ],
			'set_names' => array_map( static fn( $index ) => 'Sheet ' . ( $index + 1 ), array_keys( $sets ) ),
		] );

		$html = $this->render( fn() => m_chart()->get_chart( $post_id ) );

		$this->assertSame( 1, preg_match( '#<p id="[^"]+-summary"[^>]*>(.*?)</p>#s', $html, $match ), 'The chart has a hidden summary' );

		return trim( $match[1] );
	}

	public function test_the_summary_counts_the_rows_and_columns_that_hold_data(): void {
		$sheet = [
			[ '', 'Jan', 'Feb' ],
			[ 'Dill', 3, 4 ],
			[ 'Kraut', 5, '' ],
		];

		$this->assertSame( 'Column chart. Data table with 3 rows and 3 columns follows.', $this->summary( [ $sheet ] ) );
		$this->assertSame( 'Column chart. Data table with 3 rows and 3 columns follows.', $this->summary( [ $this->padded( $sheet ) ] ), 'Padding and an empty row in the middle are not counted' );
	}

	public function test_the_summary_is_as_wide_as_the_widest_row(): void {
		$this->assertSame(
			'Column chart. Data table with 2 rows and 4 columns follows.',
			$this->summary( [ [ [ 'Dill', 3, '', '' ], [ 'Kraut', '', '', 0 ], [ '', '', '', '' ] ] ] )
		);
	}

	public function test_the_summary_says_nothing_about_a_table_for_an_empty_sheet(): void {
		$this->assertSame( 'Column chart.', $this->summary( [ [ [ '', '' ], [ ' ', '' ] ] ] ) );
	}

	public function test_the_summary_counts_the_tables_when_there_is_more_than_one(): void {
		$this->assertSame( 'Column chart. 2 data tables follow.', $this->summary( [ [ [ 'Dill', 3 ] ], [ [ 'Kraut', 5 ] ] ] ) );
	}

	public static function sheets_read_past_their_padding(): array {
		$tree = [
			[ '', 'Region', 'Jars' ],
			[ 'Pickles', 'North', 5 ],
			[ 'Pickles', 'South', 3 ],
			[ 'Kraut', 'North', 2 ],
		];

		$regions = [
			[ 'Dill', 10 ],
			[ 'Garlic', 5 ],
			[ 'Dill & Garlic', 2 ],
		];

		$members = [
			[ '', 'Dill', 'Garlic', 'Chili' ],
			[ 'Jar one', 1, 1, '' ],
			[ 'Jar two', 1, '', 1 ],
			[ 'Jar three', '', 1, 1 ],
		];

		$samples = [
			[ 'Dill', 3, 4, 4, 5, 9 ],
			[ 'Kraut', 2, 2, 3, 6, 7 ],
			[ 'Kimchi', 1, 5, 5, 6, 8 ],
		];

		return [
			'treemap with levels'         => [ 'treemap', $tree ],
			'treemap, flat'               => [ 'treemap', [ [ 'Pickles', 8 ], [ 'Kraut', 2 ], [ 'Kimchi', 4 ] ] ],
			'venn from regions'           => [ 'venn', $regions ],
			'venn from members'           => [ 'venn', $members ],
			'euler from regions'          => [ 'euler', $regions ],
			'box plot'                    => [ 'boxplot', $samples ],
			'violin'                      => [ 'violin', $samples ],
		];
	}

	/**
	 * @dataProvider sheets_read_past_their_padding
	 */
	public function test_a_padded_sheet_gives_the_chart_its_data_alone_would( string $type, array $sheet ): void {
		$plain = $this->chart_data( $type, $sheet );

		$this->assertNotEmpty( $plain['datasets'][0]['data'] ?? $plain['datasets'][0]['tree'] ?? [], 'The sheet makes a chart' );
		$this->assertSame( $plain, $this->chart_data( $type, $this->padded( $sheet ) ) );
	}

	/**
	 * @dataProvider sheets_read_past_their_padding
	 */
	public function test_the_same_holds_for_a_sheet_read_by_columns( string $type, array $sheet ): void {
		// The sheet on its side, so that reading it by columns gives the rows above
		// Its padding is turned with it: what was an empty row between two rows of data is an empty column now
		$turned = array_map( null, ...$sheet );
		$padded = array_map( null, ...$this->padded( $sheet ) );

		$this->assertSame( $this->chart_data( $type, $sheet ), $this->chart_data( $type, $turned, 'columns' ), 'Turned, it is the same chart' );
		$this->assertSame( $this->chart_data( $type, $turned, 'columns' ), $this->chart_data( $type, $padded, 'columns' ) );
	}
}
