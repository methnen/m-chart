<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class M_Chart_Admin {
	// Used by both the Docs submenu entry and the footer script that adds target="_blank" to it
	const DOCS_URL = 'https://docs.mch.art';

	private $safe_settings = [
		'performance' => [
			'default',
			'no-images',
		],
		// The ones the CSV importer takes
		'csv_delimiter' => M_Chart_Parse::CSV_DELIMITERS,
		'defer_rendering' => [
			'',
			'enabled',
		],
		'archive' => [
			'',
			'enabled',
		],
		'show_description' => [
			'',
			'enabled',
		],
		'ai_auto_generate' => [
			'',
			'enabled',
		],
	];
	private $plugin_url;

	// The hook suffix WordPress assigned to the settings page, for load-{suffix} / admin_print_scripts-{suffix} hooks
	public $settings_hook_suffix = '';

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->plugin_url = m_chart()->plugin_url();

		add_action( 'admin_init', [ $this, 'admin_init' ] );
		add_action( 'admin_menu', [ $this, 'admin_menu' ] );
		// Runs after Freemius adds its own submenu links so we can relabel/reposition the Upgrade link
		// Freemius hooks its menu at WP_FS__LOWEST_PRIORITY so we go one higher
		add_action( 'admin_menu', [ $this, 'admin_submenu_links' ], ( defined( 'WP_FS__LOWEST_PRIORITY' ) ? WP_FS__LOWEST_PRIORITY : 999999998 ) + 1 );
		add_action( 'admin_print_footer_scripts', [ $this, 'admin_print_footer_scripts' ] );
		add_action( 'admin_head', [ $this, 'admin_head' ] );
		add_action( 'current_screen', [ $this, 'current_screen' ] );
		add_action( 'admin_footer', [ $this, 'admin_footer' ] );
		add_action( 'wp_ajax_m_chart_export_csv', [ $this, 'ajax_export_csv' ] );
		add_action( 'wp_ajax_m_chart_get_chart_args', [ $this, 'ajax_get_chart_args' ] );
		add_action( 'wp_ajax_m_chart_import_csv', [ $this, 'ajax_import_csv' ] );
		add_action( 'edit_form_before_permalink', [ $this, 'edit_form_before_permalink' ] );
		add_action( 'manage_' . m_chart()->slug . '_posts_custom_column', [ $this, 'manage_posts_custom_column' ], 10, 2 );

		add_filter( 'manage_' . m_chart()->slug . '_posts_columns', [ $this, 'manage_posts_columns' ] );
	}

	/**
	 * Look for save settings submissions
	 */
	public function admin_init() {
		$this->save_settings();
		$this->repair_freemius_plugin_path();

		add_action( 'admin_notices', [ $this, 'library_warning' ] );
		add_action( 'admin_notices', [ $this, 'migration_success_notice' ] );
		add_action( 'admin_post_m_chart_migrate_highcharts', [ $this, 'admin_post_migrate_highcharts' ] );
		add_action( 'admin_post_m_chart_dismiss_migration_notice', [ $this, 'admin_post_dismiss_migration_notice' ] );
	}

	/**
	 * Repair the Freemius cached plugin path when it has drifted to the free plugin
	 *
	 * Freemius caches its plugin file path in fs_accounts; with the shared free/premium
	 * setup, activation order can leave it pointing at the free plugin. Freemius then
	 * compares against the core version and premium updates never appear
	 *
	 * Lives in core as well as in M Chart Pro because affected sites can't see Pro
	 * updates at all — this fix reaches them through core's own updates
	 */
	private function repair_freemius_plugin_path() {
		$premium_basename = m_chart()->get_freemius_config()['parallel_activation']['premium_version_basename'];

		if (
			! function_exists( 'm_chart_fs' )
			|| ! class_exists( 'FS_Option_Manager' )
			|| ! function_exists( 'is_plugin_active' )
			|| ! is_plugin_active( $premium_basename )
		) {
			return;
		}

		$accounts = FS_Option_Manager::get_manager( WP_FS__ACCOUNTS_OPTION_NAME, true );
		$map      = $accounts->get_option( 'id_slug_type_path_map', [] );
		$id       = m_chart_fs()->get_id();

		if ( isset( $map[ $id ]['path'] ) && $premium_basename !== $map[ $id ]['path'] ) {
			$map[ $id ]['path'] = $premium_basename;
			$accounts->set_option( 'id_slug_type_path_map', $map, true );
			delete_site_transient( 'update_plugins' );
		}
	}

	/**
	 * Add settings admin page
	 */
	public function admin_menu() {
		$this->settings_hook_suffix = add_submenu_page(
			'edit.php?post_type=' . m_chart()->slug,
			esc_html__( 'M Chart Settings', 'm-chart' ),
			esc_html__( 'Settings', 'm-chart' ),
			'manage_options',
			m_chart()->slug . '-settings',
			[ $this, 'm_chart_settings' ]
		);
	}

	/**
	 * Parse the admin page slug out of a Freemius page URL
	 *
	 * Lets us find/style Freemius's submenu entries without relying on its internals
	 *
	 * @param string $url a Freemius admin page URL (upgrade, account, etc)
	 *
	 * @return string the page slug, or '' when the URL has none
	 */
	private function freemius_page_slug( $url ) {
		$query = wp_parse_url( $url, PHP_URL_QUERY );

		if ( ! $query ) {
			return '';
		}

		parse_str( $query, $query_args );

		return $query_args['page'] ?? '';
	}

	/**
	 * Find the first free submenu position at or after the requested one
	 *
	 * Keeps our hardcoded ordering positions from silently clobbering entries another plugin may have placed there
	 *
	 * @param string $menu_slug the parent menu slug
	 * @param int    $position  the preferred position
	 *
	 * @return int the first unoccupied position
	 */
	private function free_submenu_position( $menu_slug, $position ) {
		global $submenu;

		while ( isset( $submenu[ $menu_slug ][ $position ] ) ) {
			$position++;
		}

		return $position;
	}

	/**
	 * Arrange the extra Charts submenu links
	 *
	 * Runs at a priority above Freemius so its pricing link already exists when we relabel and reposition it
	 * Handles the Upgrade link, the Docs link, and the per library Add Chart links all in one place so ordering is predictable
	 */
	public function admin_submenu_links() {
		global $submenu;

		$menu_slug = 'edit.php?post_type=' . m_chart()->slug;

		// Freemius adds its own pricing/upgrade submenu link for free users
		// We relabel it to Upgrade and move it just above the Docs link
		// Repositioning leaves the page route registered so the link still works
		$pricing_slug = $this->freemius_page_slug( m_chart()->freemius()->get_upgrade_url() );

		if ( '' !== $pricing_slug && ! empty( $submenu[ $menu_slug ] ) ) {
			foreach ( $submenu[ $menu_slug ] as $position => $item ) {
				if ( isset( $item[2] ) && $item[2] === $pricing_slug ) {
					unset( $submenu[ $menu_slug ][ $position ] );

					$item[0] = esc_html__( 'Upgrade', 'm-chart' );

					$submenu[ $menu_slug ][ $this->free_submenu_position( $menu_slug, 99 ) ] = $item;

					break;
				}
			}
		}

		// Pin the Freemius Account link to a predictable order just below Settings
		// Freemius's own ordering can drift against our ksort so we set an explicit position
		$account_slug = $this->freemius_page_slug( m_chart()->freemius()->get_account_url() );

		if ( '' !== $account_slug && ! empty( $submenu[ $menu_slug ] ) ) {
			foreach ( $submenu[ $menu_slug ] as $position => $item ) {
				if ( isset( $item[2] ) && $item[2] === $account_slug ) {
					unset( $submenu[ $menu_slug ][ $position ] );

					$submenu[ $menu_slug ][ $this->free_submenu_position( $menu_slug, 96 ) ] = $item;

					break;
				}
			}
		}

		// Docs link — sits at the bottom of the Charts submenu
		// The third array element is the href; WordPress treats it as a full URL when it includes a scheme
		// target="_blank" is added by admin_print_footer_scripts() since WP's $submenu API doesn't accept link attributes
		$submenu[ $menu_slug ][ $this->free_submenu_position( $menu_slug, 100 ) ] = [
			esc_html__( 'Docs', 'm-chart' ),
			'edit_posts',
			self::DOCS_URL,
		];

		// If multiple libraries are active we'll give you the option of using each one
		// @TODO the hardcoded positions 10+ collide with the Docs/Account/Upgrade slots if there are ever more than ~10 active libraries
		$libraries = m_chart()->get_libraries();

		if ( 1 < count( $libraries ) ) {
			// Put the default library into the admin menu first
			$args = [
				'post_type' => m_chart()->slug,
				'library'   => m_chart()->get_library(),
			];

			$submenu[ $menu_slug ][10] = [
				'Add ' . $libraries[ m_chart()->get_library() ] . ' Chart',
				'edit_posts',
				add_query_arg( $args, admin_url( 'post-new.php' ) ),
			];

			unset( $libraries[ m_chart()->get_library() ] );

			// Add a Add Chart option for each active library that isn't the current default
			$key = 11;

			foreach ( $libraries as $library => $library_name ) {
				$args = [
					'post_type' => m_chart()->slug,
					'library'   => $library,
				];

				$submenu[ $menu_slug ][ $key ] = [
					'Add ' . $library_name . ' Chart',
					'edit_posts',
					add_query_arg( $args, admin_url( 'post-new.php' ) ),
				];

				$key++;
			}
		}

		// ksort so the numeric positions assigned above actually take effect
		if ( ! empty( $submenu[ $menu_slug ] ) ) {
			ksort( $submenu[ $menu_slug ] );
		}
	}

	/**
	 * Add target="_blank" to the Docs link in the Charts submenu
	 *
	 * WordPress's add_submenu_page() / $submenu API has no concept of link attributes
	 * So we do it via a tiny footer script that runs on every admin page since the menu is global
	 */
	public function admin_print_footer_scripts() {
		// The Charts menu only renders for users who can edit posts so everyone else can skip this
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		?>
<script>
( () => {
	const link = document.querySelector( '#adminmenu a[href="<?php echo esc_url( self::DOCS_URL ); ?>"]' );

	if ( link ) {
		link.setAttribute( 'target', '_blank' );
		link.setAttribute( 'rel', 'noopener noreferrer' );
	}
} )();
</script>
		<?php
	}

	/**
	 * Hook: admin_head — print inline <style> for the Charts admin menu
	 *
	 * Lives inline rather than in the main SCSS bundle because the sidebar renders on every admin page
	 * and that bundle only enqueues on chart screens
	 *
	 * First block hides Freemius's "↳" sub-item arrow on the Account link
	 * Printed for every user since the Account link shows for paying users too
	 *
	 * Second block renders the Upgrade submenu link as a filled pill button with a trailing trendingUp icon
	 * Only printed for free users since that is when the Upgrade link exists
	 * The pill mimics the Pro plugin's menu badge - accent fill via --wp-admin-theme-color, white text, darker accent on hover
	 * The icon is the trendingUp icon from @wordpress/icons masked so background-color: currentColor tints it white to match the text
	 */
	public function admin_head() {
		// The Charts menu only renders for users who can edit posts so everyone else can skip all of this
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		// Freemius prefixes its sub-submenu items with a "↳" arrow via span.fs-submenu-item.fs-sub:before
		// The #adminmenu prefix beats that selector so we can drop the glyph on our Account link
		?>
		<style id="m-chart-menu-account">
			#adminmenu .fs-submenu-item.account.fs-sub::before {
				display: none;
			}
		</style>
		<?php

		// Recolor the top-level menu logo so it adapts to the admin color scheme
		// WP prints the menu_icon SVG as a non-recolorable background-image and our logo has no fill so it renders black
		// Masking it with currentColor makes it follow the menu link color - white on the active/hover item, scheme gray otherwise
		?>
		<style id="m-chart-menu-icon">
			#adminmenu #menu-posts-<?php echo esc_attr( m_chart()->slug ); ?> .wp-menu-image.svg {
				/* WP sets the background-image via an inline style attribute so this needs !important */
				background-image:  none !important;
				background-color:  currentColor;
				-webkit-mask:      url("data:image/svg+xml;base64,<?php echo esc_attr( m_chart()->logo ); ?>") no-repeat center;
				mask:              url("data:image/svg+xml;base64,<?php echo esc_attr( m_chart()->logo ); ?>") no-repeat center;
				/* Match WP's .wp-menu-image.svg background-size */
				-webkit-mask-size: 20px auto;
				mask-size:         20px auto;
			}
		</style>
		<?php

		if ( ! m_chart()->freemius()->is_free_plan() ) {
			return;
		}

		// Parse the pricing page slug from the upgrade URL so the selector tracks the Freemius menu slug scheme
		// Matching the full page slug avoids also styling the Settings link
		$pricing_slug = $this->freemius_page_slug( m_chart()->freemius()->get_upgrade_url() );

		// No pricing slug means there's no Upgrade link to style
		if ( '' === $pricing_slug ) {
			return;
		}

		$pricing_attr = esc_attr( $pricing_slug );
		?>
		<style id="m-chart-menu-upgrade">
			#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"] {
				display:       inline-block;
				margin:        4px 0 4px 13px;
				/* 
				Using !important to beat WordPress's own submenu link padding (5px 12px)
				the mobile media query overrides this again under 782px so the button can still grow
				*/
				padding:       2px 10px !important;
				border-radius: 2px;
				font-weight:   600;
				background:    var( --wp-admin-theme-color, #3858e9 ) !important;
				color:         #fff !important;
			}

			#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"]:hover,
			#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"]:focus {
				background: color-mix( in srgb, var( --wp-admin-theme-color, #3858e9 ), black 10% ) !important;
				color:      #fff !important;
				/* 
				WordPress paints an inset 4px left bar on submenu hover/focus
				We remove it so the button stays clean 
				*/
				box-shadow: none !important;
			}

			#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"]::after {
				content:          "";
				display:          inline-block;
				width:            18px;
				height:           18px;
				margin-left:      4px;
				vertical-align:   middle;
				background-color: currentColor;
				-webkit-mask:     url("data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20viewBox='0%200%2024%2024'%3E%3Cpath%20d='M3.445%2016.505a.75.75%200%20001.06.05l5.005-4.55%204.024%203.521%204.716-4.715V14h1.5V8.25H14v1.5h3.19l-3.724%203.723L9.49%209.995l-5.995%205.45a.75.75%200%2000-.05%201.06z'/%3E%3C/svg%3E") no-repeat center / contain;
				mask:             url("data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20viewBox='0%200%2024%2024'%3E%3Cpath%20d='M3.445%2016.505a.75.75%200%20001.06.05l5.005-4.55%204.024%203.521%204.716-4.715V14h1.5V8.25H14v1.5h3.19l-3.724%203.723L9.49%209.995l-5.995%205.45a.75.75%200%2000-.05%201.06z'/%3E%3C/svg%3E") no-repeat center / contain;
			}

			/* 
			Under 782px WordPress enlarges submenu links for touch with an asymmetric 10px 10px 10px 20px padding
			This keeps the bigger size but matches the left padding to the right so the button looks normal
			*/
			@media screen and ( max-width: 782px ) {
				#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"] {
					padding: 10px !important;
				}

				#adminmenu a[href*="page=<?php echo $pricing_attr; ?>"]::after {
					width:  23px;
					height: 23px;
				}
			}
		</style>
		<?php
	}

	/**
	 * Display the M Chart settings admin page
	 */
	public function m_chart_settings() {
		// Asked for before the template fires m_chart_settings_admin, a plugin with a tab of its own relies on that order
		$tabs = $this->get_settings_tabs();

		require __DIR__ . '/templates/m-chart-settings.php';
	}

	/**
	 * The tabs of the M Chart settings page
	 *
	 * A tab without a callback is drawn by the settings app (core's own are, and so is any a plugin adds through
	 * the m_chart.settings_tabs Javascript filter), a tab with one has its callback's output shown as the tab
	 *
	 * @return array [ slug => [ 'title' => string, 'order' => int, 'callback' => callable|null ] ] in display order
	 */
	public function get_settings_tabs() {
		$tabs = [
			'general' => [
				'title' => __( 'General', 'm-chart' ),
				'order' => 10,
			],
			'chartjs' => [
				'title' => __( 'Chart.js', 'm-chart' ),
				'order' => 20,
			],
			'ai'      => [
				'title' => __( 'AI Descriptions', 'm-chart' ),
				'order' => 30,
			],
		];

		/**
		 * Filter the tabs of the M Chart settings page
		 *
		 * Always applied before the m_chart_settings_admin action fires, so a plugin that adds a tab here can tell
		 * from did_filter( 'm_chart_settings_tabs' ) that it shouldn't print its settings through that action as well
		 *
		 * @param array $tabs [ slug => [ 'title' => string, 'order' => int, 'callback' => callable ] ]
		 *                    The callback prints the tab's fields, named with m_chart()->admin()->get_field_name()
		 *                    Core's tabs are at 10, 20 and 30, a tab without an order is placed at 100
		 */
		$tabs = apply_filters( 'm_chart_settings_tabs', $tabs );

		$settings_tabs = [];

		if ( ! is_array( $tabs ) ) {
			return $settings_tabs;
		}

		foreach ( $tabs as $slug => $tab ) {
			$slug = sanitize_key( $slug );

			if ( '' === $slug || ! is_array( $tab ) || ! isset( $tab['title'] ) || ! is_scalar( $tab['title'] ) || '' === trim( (string) $tab['title'] ) ) {
				continue;
			}

			$settings_tabs[ $slug ] = [
				'title'    => (string) $tab['title'],
				'order'    => isset( $tab['order'] ) && is_numeric( $tab['order'] ) ? (int) $tab['order'] : 100,
				'callback' => isset( $tab['callback'] ) && is_callable( $tab['callback'] ) ? $tab['callback'] : null,
			];
		}

		// Stable, so tabs sharing an order stay in the order they were added
		uasort(
			$settings_tabs,
			function ( $a, $b ) {
				return $a['order'] <=> $b['order'];
			}
		);

		return $settings_tabs;
	}

	/**
	 * Everything the settings app needs to draw the page
	 *
	 * Lists of choices are arrays of value/label pairs so they keep their order on the way through JSON
	 * A choice that says what picking it gives (an AI audience or length) carries that as its description
	 *
	 * @return array
	 */
	public function get_settings_page_data() {
		$options = function ( $choices ) {
			$list = [];

			foreach ( $choices as $value => $label ) {
				$option = [
					'value' => (string) $value,
					'label' => (string) ( is_array( $label ) ? ( $label['label'] ?? $value ) : $label ),
				];

				if ( is_array( $label ) && is_string( $label['description'] ?? null ) && '' !== $label['description'] ) {
					$option['description'] = $label['description'];
				}

				$list[] = $option;
			}

			return $list;
		};

		$tabs = [];

		foreach ( $this->get_settings_tabs() as $slug => $tab ) {
			$tabs[] = [
				'name'   => $slug,
				'title'  => $tab['title'],
				'order'  => $tab['order'],
				'server' => null !== $tab['callback'],
			];
		}

		$themes = [];

		foreach ( m_chart()->library( 'chartjs' )->get_themes() as $theme ) {
			$themes[ $theme->slug ] = $theme->name;
		}

		// get_locales() hands back names escaped for HTML, the app shows them as text
		$locales = [];

		foreach ( m_chart()->get_locales() as $locale => $locale_name ) {
			$locales[ $locale ] = html_entity_decode( (string) $locale_name, ENT_QUOTES, 'UTF-8' );
		}

		// The models a description can be written with, grouped by the provider offering them
		$model_groups = [];

		foreach ( m_chart()->ai()->get_models() as $group ) {
			$model_groups[] = [
				'label'   => $group['label'],
				'options' => $options( $group['models'] ),
			];
		}

		return [
			'field_prefix'   => m_chart()->slug,
			'settings'       => m_chart()->get_settings(),
			'tabs'           => $tabs,
			'libraries'      => $options( m_chart()->get_libraries() ),
			'csv_delimiters' => $options( m_chart()->csv_delimiters ),
			'themes'         => $options( $themes ),
			'locales'        => $options( $locales ),
			'height_min'     => M_Chart::HEIGHT_MIN,
			'height_max'     => M_Chart::HEIGHT_MAX,
			'ai'             => [
				'available'      => m_chart()->ai()->is_available(),
				// Only somewhere to send a person when this WordPress has the Connectors screen
				'connectors_url' => function_exists( 'wp_ai_client_prompt' ) && current_user_can( 'manage_options' ) ? admin_url( 'options-connectors.php' ) : '',
				'audiences'      => $options( m_chart()->ai()->get_audiences() ),
				'lengths'        => $options( m_chart()->ai()->get_lengths() ),
				'models'         => $model_groups,
				// How many characters the two free text settings take, so the fields stop where the save would cut them off
				'limits'         => [
					'field'        => M_Chart_AI::MAX_FIELD,
					'instructions' => M_Chart_AI::MAX_INSTRUCTIONS,
				],
			],
		];
	}

	/**
	 * Load the settings app on the M Chart settings page
	 */
	public function enqueue_settings_app() {
		$settings_app_asset = require __DIR__ . '/settings-ui/index.asset.php';

		wp_enqueue_script(
			'm-chart-settings-ui',
			$this->plugin_url . '/components/settings-ui/index.js',
			array_merge( $settings_app_asset['dependencies'], [ 'wp-hooks' ] ),
			$settings_app_asset['version'],
			// In the footer and not deferred: the app waits for DOMContentLoaded before it builds its tabs, and a
			// deferred script would already be past the point where it can tell whether that has fired
			[ 'in_footer' => true ]
		);

		wp_set_script_translations(
			'm-chart-settings-ui',
			'm-chart',
			plugin_dir_path( __DIR__ ) . 'components/languages/'
		);

		// An inline script of our own for the reason given where m_chart_admin is printed
		wp_add_inline_script(
			'm-chart-settings-ui',
			'var m_chart_settings = ' . wp_json_encode( $this->get_settings_page_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);

		/**
		 * Fires once the settings app is enqueued, for a plugin to enqueue the script that adds its own tab
		 */
		do_action( 'm_chart_settings_scripts' );
	}

	/**
	 * Check for and save M Chart settings
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check the nonce
		$nonce = $_POST[ m_chart()->slug ]['nonce'] ?? '';

		if (
			   ! isset( $_POST[ m_chart()->slug ] )
			|| ! wp_verify_nonce( $nonce, m_chart()->slug . '-save-settings' )
		) {
			return;
		}

		$previous_settings  = m_chart()->get_settings();
		$validated_settings = [];
		$submitted_settings = $_POST[ m_chart()->slug ];

		$default_settings = apply_filters( 'm_chart_default_settings', m_chart()->settings );

		foreach ( $default_settings as $setting => $default ) {
			if ( ! isset( $submitted_settings[ $setting ] ) ) {
				$validated_settings[ $setting ] = $default;
				continue;
			}

			// Unslashed here so a quote or backslash typed into a text setting is stored as typed
			$validated_settings[ $setting ] = $this->validate_setting( $setting, wp_unslash( $submitted_settings[ $setting ] ), $default );
		}

		m_chart()->store_settings( $validated_settings, $submitted_settings, $previous_settings );

		add_action( 'admin_notices', [ $this, 'save_success' ] );
	}

	/**
	 * Validate one submitted setting value
	 *
	 * Values with a fixed list of options are checked against it, default_height is clamped, the AI text fields are
	 * cleaned as text, anything else has to be a plain string of letters, digits, dots, dashes and underscores
	 * Non scalar submissions fall back to the default
	 * Plugins that need to persist complex shapes should hook 'm_chart_validated_settings' to inject their own validated value
	 *
	 * @param string $setting the setting key
	 * @param mixed  $value   the submitted value
	 * @param mixed  $default the setting's default, returned when the value isn't acceptable
	 *
	 * @return mixed the validated value
	 */
	public function validate_setting( $setting, $value, $default ) {
		// Default chart height is numeric so clamp it to the same range as the per-chart height field
		if ( 'default_height' === $setting ) {
			return is_scalar( $value ) ? M_Chart::clamp_height( $value ) : $default;
		}

		if ( isset( $this->safe_settings[ $setting ] ) ) {
			return in_array( $value, $this->safe_settings[ $setting ], true ) ? $value : $default;
		}

		// The audiences can be added to by a filter, so the list is asked for rather than kept here
		if ( 'ai_audience' === $setting ) {
			return is_string( $value ) && array_key_exists( $value, m_chart()->ai()->get_audiences() ) ? $value : $default;
		}

		// The lengths are asked for as well, so there is one list of them
		if ( 'ai_length' === $setting ) {
			return is_string( $value ) && array_key_exists( $value, m_chart()->ai()->get_lengths() ) ? $value : $default;
		}

		// Free text someone typed for the AI model to read, kept as typed and escaped wherever it's printed
		if ( 'ai_field' === $setting ) {
			return is_string( $value ) ? mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', M_Chart::plain_text( $value ) ) ), 0, M_Chart_AI::MAX_FIELD ) : $default;
		}

		if ( 'ai_instructions' === $setting ) {
			return is_string( $value ) ? M_Chart_AI::clean_instructions( $value ) : $default;
		}

		// Empty leaves the choice of model to WordPress
		if ( 'ai_model' === $setting ) {
			$value = is_string( $value ) ? trim( $value ) : null;

			return '' === $value || M_Chart_AI::is_model_id( $value ) ? $value : $default;
		}

		// D so that $ only matches at the very end, without it a value with a line break after it would pass
		if ( is_string( $value ) && preg_match( '#^[a-zA-Z0-9._-]+$#D', $value ) ) {
			return $value;
		}

		return $default;
	}

	/**
	 * Display an admin notice that the settings have been saved
	 */
	public function save_success() {
		?>
<div class="updated notice notice-success">
	<p><?php esc_html_e( 'Settings saved', 'm-chart' ); ?></p>
</div>
		<?php
	}

	/**
	 * Display a deprecation/migration notice when the site has charts built with Highcharts
	 *
	 * The M Chart Highcharts Library is deprecated so every site with Highcharts charts sees
	 * this — not just sites where the library plugin is inactive
	 * With the library plugin active the charts still work, so that variant can be dismissed
	 * (persisted via the m_chart_hide_migration_notice option); with it inactive the charts
	 * are actually broken and the notice always shows
	 * One-click migration to Chart.js is the primary action in both variants
	 */
	public function library_warning() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$library_active = is_plugin_active( 'm-chart-highcharts-library/m-chart-highcharts-library.php' );

		if ( $library_active && get_option( 'm_chart_hide_migration_notice' ) ) {
			return;
		}

		$highcharts_query = new WP_Query(
			[
				'post_type'      => m_chart()->slug,
				'posts_per_page' => 1,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'tax_query'      => [
					[
						'taxonomy' => m_chart()->slug . '-library',
						'field'    => 'slug',
						'terms'    => 'highcharts',
					],
				],
			]
		);

		$count = (int) $highcharts_query->found_posts;

		if ( ! $count ) {
			return;
		}
		?>
<div class="warning notice notice-warning">
	<p>
		<strong>
		<?php
		if ( $library_active ) {
				echo esc_html(
					sprintf(
						/* translators: %d: number of Highcharts charts */
						_n(
							'The M Chart Highcharts Library is deprecated and will not receive further updates. You have %d chart built with it.',
							'The M Chart Highcharts Library is deprecated and will not receive further updates. You have %d charts built with it.',
							$count,
							'm-chart'
						),
						$count
					)
				);
		} else {
				echo esc_html(
					sprintf(
						/* translators: %d: number of Highcharts charts */
						_n(
							'You have %d chart built with the Highcharts library, which is not active — that chart currently won\'t display. The M Chart Highcharts Library is deprecated and will not receive further updates.',
							'You have %d charts built with the Highcharts library, which is not active — those charts currently won\'t display. The M Chart Highcharts Library is deprecated and will not receive further updates.',
							$count,
							'm-chart'
						),
						$count
					)
				);
		}
		?>
		</strong>
	</p>
	<p><?php esc_html_e( 'You can migrate them to Chart.js with one click. The M Chart implementation of Chart.js now matches Highcharts feature-for-feature, supports additional chart types, works with M Chart Pro, is more performant, and isn\'t burdened by expensive commercial licensing requirements.', 'm-chart' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="m_chart_migrate_highcharts" />
		<?php wp_nonce_field( 'm-chart-migrate-highcharts' ); ?>
		<p>
			<button type="submit" class="button-primary"><?php esc_html_e( 'Migrate charts to Chart.js', 'm-chart' ); ?></button>
			<?php if ( $library_active ) { ?>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=m_chart_dismiss_migration_notice' ), 'm-chart-dismiss-migration-notice' ) ); ?>" style="margin-left: 8px;"><?php esc_html_e( 'Dismiss', 'm-chart' ); ?></a>
			<?php } else { ?>
			<a href="https://github.com/methnen/m-chart-highcharts-library/" style="margin-left: 8px;"><?php esc_html_e( 'or install the M Chart Highcharts Library plugin', 'm-chart' ); ?></a>
			<?php } ?>
		</p>
	</form>
</div>
		<?php
	}

	/**
	 * Persist dismissal of the Highcharts deprecation/migration notice
	 *
	 * Only suppresses the library-active variant — the broken-charts warning
	 * always shows regardless of this option
	 */
	public function admin_post_dismiss_migration_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission error', 'm-chart' ) );
		}

		check_admin_referer( 'm-chart-dismiss-migration-notice' );

		update_option( 'm_chart_hide_migration_notice', 1, false );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . m_chart()->slug ) );
		exit;
	}

	/**
	 * Migrate a single Highcharts chart post to Chart.js
	 *
	 * Pure meta/term surgery — deliberately never touches the Highcharts library class
	 * so it works identically whether that plugin is active or not
	 * The stored chart data itself needs no conversion: the per-chart meta schema is identical
	 * between the two libraries and Chart.js's type list is a strict superset of Highcharts's
	 * Only the theme slug may need remapping (Highcharts legacy themes have no Chart.js file)
	 *
	 * @param int $post_id WP post ID of the chart to migrate
	 *
	 * @return bool whether the chart was migrated
	 */
	public function migrate_highcharts_chart( $post_id ) {
		$post_meta = get_post_meta( $post_id, m_chart()->slug, true );

		if ( ! is_array( $post_meta ) || ! isset( $post_meta['library'] ) || 'highcharts' !== $post_meta['library'] ) {
			return false;
		}

		$post_meta['library'] = 'chartjs';

		// Highcharts theme slugs without a Chart.js theme file get remapped
		// Slugs left unmapped degrade gracefully to Chart.js's built-in palette
		$theme_map = apply_filters(
			'm_chart_migrate_theme_map',
			[
				'legacy-v2' => 'highcharts-v4',
				'legacy-v3' => 'highcharts-v4',
			]
		);

		if ( isset( $post_meta['theme'], $theme_map[ $post_meta['theme'] ] ) ) {
			$post_meta['theme'] = $theme_map[ $post_meta['theme'] ];
		}

		// The save below treats what it is given as text someone has just typed and encodes it for storage
		// The subtitle, axis titles and source are already stored encoded, so they go in decoded, the way the editor
		// hands them to its form. Left as they are "R&amp;D" would be stored as "R&amp;amp;D" and shown as "R&amp;D"
		foreach ( M_Chart::TEXT_FIELDS as $field ) {
			if ( isset( $post_meta[ $field ] ) && is_string( $post_meta[ $field ] ) ) {
				$post_meta[ $field ] = M_Chart::decode_text( $post_meta[ $field ] );
			}
		}

		// A chart saved before cells were stored as typed can hold them entity-encoded ("A &amp; B")
		// Left alone as a Chart.js chart it would have them decoded when it is read
		// The save below marks it as stored as typed, which ends that, so they are decoded here once
		if ( empty( $post_meta['text_format'] ) ) {
			$post_meta = m_chart()->decode_legacy_cells( $post_meta );
		}

		// Core's update_post_meta validates the meta and replaces the m-chart-library taxonomy term
		// It expects what a form post would give it: text slashed, the sheets not
		// Without the slashes a backslash in a subtitle or a set name ("C:\temp") is lost on the way through
		$slashed = wp_slash( $post_meta );

		if ( isset( $post_meta['data'] ) ) {
			$slashed['data'] = $post_meta['data'];
		}

		m_chart()->update_post_meta( $post_id, $slashed );

		// Clear the cached args so persistent object caches don't serve Highcharts args to the Chart.js renderer
		m_chart()->flush_chart_args_cache( $post_id );

		return true;
	}

	/**
	 * Handle the migrate-to-Chart.js submission from the library warning notice
	 *
	 * Migrates every chart post carrying the highcharts library term and redirects
	 * back with a count for the success notice
	 */
	public function admin_post_migrate_highcharts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission error', 'm-chart' ) );
		}

		check_admin_referer( 'm-chart-migrate-highcharts' );

		$highcharts_query = new WP_Query(
			[
				'post_type'      => m_chart()->slug,
				'posts_per_page' => -1,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'tax_query'      => [
					[
						'taxonomy' => m_chart()->slug . '-library',
						'field'    => 'slug',
						'terms'    => 'highcharts',
					],
				],
			]
		);

		$migrated = 0;

		foreach ( $highcharts_query->posts as $post_id ) {
			if ( $this->migrate_highcharts_chart( $post_id ) ) {
				$migrated++;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				'm-chart-migrated',
				$migrated,
				wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . m_chart()->slug )
			)
		);
		exit;
	}

	/**
	 * Display a success notice after a Highcharts migration run
	 */
	public function migration_success_notice() {
		if ( ! isset( $_GET['m-chart-migrated'] ) ) {
			return;
		}

		$migrated = absint( $_GET['m-chart-migrated'] );
		?>
<div class="updated notice notice-success is-dismissible">
	<p>
		<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of migrated charts */
					_n(
						'Migrated %d chart to Chart.js. Chart images will refresh the next time each chart is saved.',
						'Migrated %d charts to Chart.js. Chart images will refresh the next time each chart is saved.',
						$migrated,
						'm-chart'
					),
					$migrated
				)
			);
		?>
	</p>
</div>
		<?php
	}

	/**
	 * The ID of the chart being edited on a post screen, or '' when there isn't one
	 *
	 * The ID comes from the query string, which post.php checks before it shows anything but post-new.php ignores
	 * So it only counts on an edit screen, for a chart, that the current user can edit
	 * Otherwise any user who can add a chart could load someone else's chart data into the Add Chart screen
	 *
	 * @param object $screen the current screen object
	 *
	 * @return int|string the chart's post ID, or '' for a new chart
	 */
	private function get_editor_post_id( $screen ) {
		if ( 'add' === $screen->action || ! isset( $_GET['post'] ) || ! is_scalar( $_GET['post'] ) ) {
			return '';
		}

		$post_id = absint( $_GET['post'] );

		if (
			   ! $post_id
			|| m_chart()->slug !== get_post_type( $post_id )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return '';
		}

		return $post_id;
	}

	/**
	 * Load CSS/Javascript necessary for the interface
	 *
	 * @param object the current screen object as passed by the current_screen action hook
	 */
	public function current_screen( $screen ) {
		if ( m_chart()->slug !== $screen->post_type ) {
			return;
		}

		// Our stylesheets are printed after WordPress' own admin styles, some of our rules only win by coming later
		// This hook runs before WordPress has queued its styles, and since 7.2 stylesheets are printed in the order they were queued
		// Before that WordPress combined its own into one request that always came first
		// colors is the handle WordPress queues for an admin screen, it brings wp-admin and buttons with it
		$after_wordpress_styles = [ 'colors' ];

		// Only load these if we are on a post page
		if ( 'post' === $screen->base ) {
			// Jspreadsheet CE — needed by both chartjs (React) and other libraries (jQuery)
			wp_enqueue_style(
				'jspreadsheet',
				$this->plugin_url . '/components/external/jspreadsheet/jspreadsheet.css',
				$after_wordpress_styles,
				m_chart()->version
			);

			wp_enqueue_script(
				'jspreadsheet',
				$this->plugin_url . '/components/external/jspreadsheet/jspreadsheet.js',
				[ 'jsuites' ],
				m_chart()->version
			);

			// jSuites — required by Jspreadsheet
			wp_enqueue_style(
				'jsuites',
				$this->plugin_url . '/components/external/jsuites/jsuites.css',
				$after_wordpress_styles,
				m_chart()->version
			);

			wp_enqueue_script(
				'jsuites',
				$this->plugin_url . '/components/external/jsuites/jsuites.js',
				[],
				m_chart()->version
			);

			// Admin UI React app
			$admin_app_asset = require __DIR__ . '/admin-ui/index.asset.php';

			wp_enqueue_script(
				'm-chart-admin-ui',
				$this->plugin_url . '/components/admin-ui/index.js',
				array_merge( $admin_app_asset['dependencies'], [ 'wp-hooks' ] ),
				$admin_app_asset['version'],
				[ 'strategy' => 'defer' ]
			);

			wp_set_script_translations(
				'm-chart-admin-ui',
				'm-chart',
				plugin_dir_path( __DIR__ ) . 'components/languages/'
			);

			// Library and post ID feed the localized config and script choices below
			// A new chart takes the library named in the query string when there is one, get_library() reads it
			$post_id = $this->get_editor_post_id( $screen );
			$library = m_chart()->get_library();

			if ( ! empty( $post_id ) ) {
				$library = m_chart()->get_post_meta( absint( $post_id ), 'library' );
			}

			$post_meta = m_chart()->get_post_meta( $post_id );

			// Window globals the React app hands to Chart.register(), in load order
			$chartjs_plugin_globals = [];

			if ( 'chartjs' === $library ) {
				// Chart.js libs are enqueued explicitly so the React preview has window.Chart and the plugin globals
				// before m-chart-admin-ui runs its plugin registration
				// The 'admin' context loads every type's plugin since the user can switch chart types from the picker
				$chartjs_plugins = m_chart()->library( 'chartjs' )->get_chartjs_plugins( $post_id, $post_meta, 'admin' );

				foreach ( array_keys( $chartjs_plugins ) as $handle ) {
					wp_enqueue_script( $handle );
				}

				$chartjs_plugin_globals = array_values( array_filter( $chartjs_plugins ) );
			}

			$spreadsheet_data = empty( $post_meta['data'] ) ? [ [ '' ] ] : $post_meta['data']['sets'];
			unset( $post_meta['data'] ); // passed separately as spreadsheet_data

			// The app's inputs hold text, and these fields are stored HTML encoded ("R&D" as "R&amp;D")
			// Decoded here they show what was typed, and a save encodes them back to the same stored value
			// Left alone for a library whose text is tag stripped on save: decoding there would turn typed entities into tags the next save removes
			if ( m_chart()->library_paints_plain_text( $library ) ) {
				foreach ( M_Chart::TEXT_FIELDS as $text_field ) {
					if ( isset( $post_meta[ $text_field ] ) ) {
						$post_meta[ $text_field ] = M_Chart::decode_text( $post_meta[ $text_field ] );
					}
				}
			}

			// Collect library-specific config for the React admin app
			// The type map and traits are Chart.js specific, other libraries may not provide them
			$type_options      = [];
			$type_option_names = [];
			$chart_types       = [];
			$type_traits       = [];
			$themes            = [];

			if ( m_chart()->library( $library ) ) {
				$library_class     = m_chart()->library( $library );
				$type_options      = method_exists( $library_class, 'get_type_options' ) ? $library_class->get_type_options() : $library_class->type_options;
				$type_option_names = $library_class->type_option_names;
				$chart_types       = isset( $library_class->chart_types ) && is_array( $library_class->chart_types ) ? $library_class->chart_types : [];
				$type_traits       = method_exists( $library_class, 'get_type_traits' ) ? $library_class->get_type_traits() : [];

				foreach ( $library_class->get_themes() as $theme ) {
					$themes[] = [
						'slug' => $theme->slug,
						'name' => $theme->name,
					];
				}
			}

			// Format unit terms as an array of {group, units} for easy JS mapping
			$unit_terms = [];

			foreach ( m_chart()->get_unit_terms() as $group => $units ) {
				$group_units = [];

				// Term names are stored HTML encoded and the app shows them as text
				foreach ( $units as $unit ) {
					$group_units[] = [ 'name' => M_Chart::decode_text( $unit->name ), 'slug' => $unit->slug ];
				}

				$unit_terms[] = [
					'group' => M_Chart::decode_text( $group ),
					'units' => $group_units,
				];
			}

			$chart_image = m_chart()->get_chart_image( $post_id );

			// Compute initial chart args for the React preview (React-enabled libraries, existing posts only)
			$initial_chart_args = null;

			if ( $post_id && m_chart()->library( $library ) ) {
				$library_instance = m_chart()->library( $library );

				$initial_chart_args = method_exists( $library_instance, 'get_chart_args_for_meta' )
					? $library_instance->get_chart_args_for_meta( $post_id, m_chart()->get_post_meta( $post_id ) )
					: $library_instance->get_chart_args(
						$post_id,
						m_chart()->get_chart_default_args,
						true,  // force recompute
						false  // don't store in cache
					);
			}

			// Allow extensions to modify or replace the chart args used for the editor's initial preview render
			$initial_chart_args = apply_filters( 'm_chart_admin_initial_chart_args', $initial_chart_args, $post_id, $library );

			// The CSV delimiter map for React's CsvControls component
			$csv_delimiters = m_chart()->csv_delimiters;

			$localize_data = [
				'slug'                    => m_chart()->slug,
				'version'                 => m_chart()->version,
				'refresh_counter'         => 0,
				'allow_form_submission'   => false,
				'request'                 => false,
				'performance'             => m_chart()->get_settings( 'performance' ),
				'image_support'           => apply_filters( 'm_chart_image_support', 'no', $library ),
				'image_multiplier'        => m_chart()->get_settings( 'image_multiplier' ),
				'image_width'             => m_chart()->get_settings( 'image_width' ),
				'library'                 => $library,
				'set_names'               => m_chart()->get_post_meta( $post_id, 'set_names' ),
				'post_id'                 => $post_id,
				'nonce'                   => wp_create_nonce( m_chart()->slug . '-save-post' ),
				'ajax_url'                => admin_url( 'admin-ajax.php' ),
				'post_meta'               => $post_meta,
				'spreadsheet_data'        => $spreadsheet_data,
				'type_options'            => $type_options,
				'type_option_names'       => $type_option_names,
				'themes'                  => $themes,
				'unit_terms'              => $unit_terms,
				// A URL for JavaScript, not for HTML: esc_url() would write "&#038;" into it
				'image_url'               => $chart_image ? esc_url_raw( $chart_image['url'] ) : '',
				'chart_args'              => $initial_chart_args,
				'csv_delimiters'          => $csv_delimiters,
				'default_delimiter'       => m_chart()->get_settings( 'csv_delimiter' ),
				'multi_sheet_types'       => m_chart()->get_multi_sheet_types(),
				'chartjs_plugin_globals'  => $chartjs_plugin_globals,
				'chart_types'             => $chart_types,
				'type_traits'             => $type_traits,
				'height_range'            => [ 'min' => M_Chart::HEIGHT_MIN, 'max' => M_Chart::HEIGHT_MAX ],
				'ai'                      => [
					'available'    => m_chart()->ai()->is_available(),
					// What the edit screen's instructions field starts out holding: the chart's own, or the Extra Instructions setting
					'instructions' => m_chart()->ai()->get_instructions( $post_id ),
					// How many characters of instructions are kept, so the field stops where the save would cut them off
					'limits'       => [ 'instructions' => M_Chart_AI::MAX_INSTRUCTIONS ],
					// Who those instructions are for
					'model'        => m_chart()->ai()->is_available() ? m_chart()->ai()->get_model_name() : '',
					// A failure the queue noted for this chart is only news while it still has no excerpt,
					// or while the excerpt it has is the one the queue was to replace
					'error'        => $post_id && ( m_chart()->ai()->get_state( $post_id )['replace'] || '' === trim( (string) get_post_field( 'post_excerpt', $post_id, 'raw' ) ) )
						? m_chart()->ai()->get_state( $post_id )['error']
						: '',
				],
			];

			// Printed as an inline script of our own rather than through wp_localize_script(), which only started
			// hex-escaping "<" in a recent WordPress: a cell holding "<!--<script>" must not be able to swallow the
			// rest of the page on the oldest WordPress this plugin supports
			wp_add_inline_script(
				'm-chart-admin-ui',
				'var m_chart_admin = ' . wp_json_encode( $localize_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
				'before'
			);

			do_action( 'm_chart_admin_scripts', $library, $post_id );
		}

		if ( '' !== $this->settings_hook_suffix && $this->settings_hook_suffix === $screen->id ) {
			$this->enqueue_settings_app();
		}

		// The chart editor is built from WordPress' components and some of our rules restyle them
		// WordPress queues their stylesheet later still, while it handles admin_enqueue_scripts, so it is asked for by name as well
		$after_components = 'post' === $screen->base
			? array_merge( $after_wordpress_styles, [ 'wp-components' ] )
			: $after_wordpress_styles;

		// Admin panel CSS
		wp_enqueue_style(
			'm-chart-admin',
			$this->plugin_url . '/components/css/m-chart-admin.css',
			$after_components,
			m_chart()->version
		);
	}

	/**
	 * Add all of the metaboxes needed for the data and chart editing interface
	 */
	public function meta_boxes() {
		global $wp_meta_boxes;

		// Remove excerpt from its normal spot in the meta_boxes array so we can put it back in after the spreadsheet
		// Users can move metaboxes, but this helps put things in a reasonable place on the first visit
		$excerpt = $wp_meta_boxes[ m_chart()->slug ][ 'normal' ][ 'core' ][ 'postexcerpt' ];
		unset( $wp_meta_boxes[ m_chart()->slug ][ 'normal' ][ 'core' ][ 'postexcerpt' ] );

		// The chart editing interface is built for the classic edit screen only
		// Flag these metaboxes accordingly in case the m-chart post type ever gains block editor support
		add_meta_box(
			m_chart()->slug . '-spreadsheet',
			esc_html__( 'Data', 'm-chart' ),
			[ $this, 'spreadsheet_meta_box' ],
			m_chart()->slug,
			'normal',
			'high',
			[ '__block_editor_compatible_meta_box' => false ]
		);

		add_meta_box(
			m_chart()->slug,
			esc_html__( 'Chart', 'm-chart' ),
			[ $this, 'chart_meta_box' ],
			m_chart()->slug,
			'normal',
			'high',
			[ '__block_editor_compatible_meta_box' => false ]
		);

		// The box is WordPress' own with our callback, which adds the description generator under the field
		$excerpt['callback'] = [ $this, 'excerpt_meta_box' ];

		// Named for what the excerpt is on a chart
		// Only the heading changes, the box keeps its id and the field its name, so where someone moved or hid the box
		// and how the excerpt saves stay as they were
		$excerpt['title'] = esc_html__( 'Chart Description', 'm-chart' );

		$wp_meta_boxes[ m_chart()->slug ][ 'normal' ][ 'high' ][ 'postexcerpt' ] = $excerpt;

		// We are using our own interface for the units so we can remove the units taxonomy metabox
		remove_meta_box( m_chart()->slug . '-unitsdiv', m_chart()->slug, 'side' );
	}

	/**
	 * Displays the spreadsheet meta box
	 *
	 * @param object the WP post object as returned by the metabox API
	 */
	public function spreadsheet_meta_box( $post ) {
		echo '<div id="m-chart-spreadsheet-root"></div>';
		echo '<textarea name="' . esc_attr( $this->get_field_name( 'data' ) ) . '" class="data hide"></textarea>';
		wp_nonce_field( m_chart()->slug . '-save-post', $this->get_field_name( 'nonce' ) );
	}

	/**
	 * Displays the excerpt meta box
	 *
	 * The field is the one WordPress prints (same name and id), what's said about it is about charts
	 *
	 * @param object the WP post object as returned by the metabox API
	 */
	public function excerpt_meta_box( $post ) {
		// The edit screen hands over a post whose fields are already escaped for a textarea, as it does to WordPress' own box
		// Escaping that again would show entities in the field
		$excerpt = 'edit' === ( $post->filter ?? '' ) ? $post->post_excerpt : esc_textarea( $post->post_excerpt );
		?>
<label class="screen-reader-text" for="excerpt"><?php esc_html_e( 'Chart Description', 'm-chart' ); ?></label>
<textarea rows="3" cols="40" name="excerpt" id="excerpt"><?php echo $excerpt; // textarea_escaped ?></textarea>
<p><?php esc_html_e( 'A short sentence or paragraph of text describing the chart for visitors who are unable to see it', 'm-chart' ); ?></p>
<div id="m-chart-show-description-root"></div>
		<?php
		// Tells the save that the field was empty when the form loaded, see M_Chart_AI::wp_insert_post_data()
		if ( '' === trim( (string) $post->post_excerpt ) ) {
			echo '<input type="hidden" name="' . esc_attr( $this->get_field_name( 'excerpt_was_empty' ) ) . '" value="1" />';
		}

		// And what the field held, so the save can tell an excerpt the author left alone from one they changed
		// Read from the stored post, the one handed over here is already escaped for the field
		$loaded_excerpt = $post->ID ? (string) get_post_field( 'post_excerpt', $post->ID, 'raw' ) : '';

		echo '<input type="hidden" name="' . esc_attr( $this->get_field_name( 'excerpt_loaded' ) ) . '" value="' . esc_attr( M_Chart_AI::excerpt_hash( $loaded_excerpt ) ) . '" />';

		echo '<div id="m-chart-description-root"></div>';
	}

	/**
	 * Displays the chart meta box
	 *
	 * @param object the WP post object as returned by the metabox API
	 */
	public function chart_meta_box( $post ) {
		// Force an instance of 1 since we NEVER show more than one chart at a time inside the admin panel
		m_chart()->instance = 1;

		$post_meta = m_chart()->get_post_meta( $post->ID );
		$image     = m_chart()->get_chart_image( $post->ID );
		$settings  = m_chart()->get_settings();

		require_once __DIR__ . '/templates/chart-meta-box.php';
	}

	/**
	 * Print the m_chart_admin_footer_javascript action's output in a script tag on chart edit screens
	 */
	public function admin_footer() {
		$screen = get_current_screen();

		if ( 'post' !== $screen->base || m_chart()->slug !== $screen->post_type ) {
			return;
		}
		?>
<script type="text/javascript">
		<?php do_action( 'm_chart_admin_footer_javascript' ); ?>
</script>
		<?php
	}

	/**
	 * Inserts a subtitle field under the title field on the chart edit form
	 *
	 * @param object the WP post object as returned by the metabox API
	 */
	public function edit_form_before_permalink( $post ) {
		if ( m_chart()->slug !== $post->post_type ) {
			return;
		}

		echo '<div id="m-chart-subtitle-root"></div>';
	}

	/**
	 * Display some additional information about a chart
	 *
	 * @param string the name of the custom column being displayed
	 * @param string the $post_id of the post being displayed in this row
	 */
	public function manage_posts_custom_column( $column, $post_id ) {
		if ( m_chart()->slug . '-type' !== $column && m_chart()->slug . '-library' !== $column ) {
			return;
		}

		$library          = m_chart()->get_post_meta( $post_id, 'library' );
		$library_instance = m_chart()->library( $library );

		if ( ! $library_instance || $library_instance->library !== $library ) {
			?>
<span aria-hidden="true">—</span>
<span class="screen-reader-text"><?php echo esc_html__( 'Library not found', 'm-chart' ); ?></span>
			<?php
			return;
		}

		if ( m_chart()->slug . '-type' === $column ) {
			$type = m_chart()->get_post_meta( $post_id, 'type' );

			// A type whose plugin is inactive has no name, show its slug rather than warn
			// Plugins can relabel a type here (e.g. a chart published as a table)
			$type_name = apply_filters( 'm_chart_admin_type_column_label', $library_instance->type_option_names[ $type ] ?? $type, $type, $post_id );
			?>
<span class="type <?php echo esc_attr( $type ); ?>" title="<?php echo esc_attr( $type_name ); ?>">
			<?php echo esc_html( $type_name ); ?>
</span>
			<?php
		}

		if ( m_chart()->slug . '-library' === $column ) {
			$library_name = $library_instance->library_name;
			?>
<span class="library <?php echo esc_attr( $library ); ?>" title="<?php echo esc_attr( $library_name ); ?>">
			<?php echo esc_html( $library_name ); ?>
</span>
			<?php
		}
	}

	/**
	 * Add our custom column to the array of columns for charts
	 *
	 * @param array the array of columns
	 *
	 * @return array array of columns with the custom column added
	 */
	public function manage_posts_columns( $columns ) {
		$new_columns = [];

		foreach ( $columns as $column => $name ) {
			$new_columns[ $column ] = $name;

			if ( 'author' === $column || 'coauthors' === $column ) {
				$new_columns[ m_chart()->slug . '-type' ] = esc_html__( 'Type', 'm-chart' );

				if ( 'yes' === m_chart()->get_settings( 'show_library' ) ) {
					$new_columns[ m_chart()->slug . '-library' ] = esc_html__( 'Library', 'm-chart' );
				}
			}
		}

		return $new_columns;
	}

	/**
	 * Hook to save_post action and save chart related post meta
	 *
	 * @param int the WP post ID of the post being saved
	 */
	public function save_post( $post_id ) {
		$post = get_post( $post_id );

		// Check that this isn't an autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check post type
		if ( ! isset( $post->post_type ) || m_chart()->slug !== $post->post_type ) {
			return;
		}

		// Don't run on post revisions (almost always happens just before the real post is saved)
		if ( wp_is_post_revision( $post->ID ) ) {
			return;
		}

		// Make sure we've got some actual M Chart related data in the $_POST array
		if ( ! isset( $_POST[ m_chart()->slug ] ) ) {
			return;
		}

		// Check the nonce
		$nonce = $_POST[ m_chart()->slug ]['nonce'] ?? '';

		if ( ! wp_verify_nonce( $nonce, m_chart()->slug . '-save-post' ) ) {
			return;
		}

		unset( $_POST[ m_chart()->slug ]['nonce'] );

		// Check the permissions
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		// If there's an image being passed attach it to the chart post
		$this->attach_image( $post );

		// The edit screen sends the chart's instructions for the AI model only when they were changed
		if ( is_string( $_POST[ m_chart()->slug ]['ai_instructions'] ?? null ) ) {
			m_chart()->ai()->set_chart_instructions( $post->ID, wp_unslash( $_POST[ m_chart()->slug ]['ai_instructions'] ) );
		}

		// Make sure we don't overwrite existing settings in the case someone hits update too quickly
		if (
			   isset( $_POST[ m_chart()->slug ]['library'] )
			// Make sure the library value is clean and valid before trying to use it
			&& m_chart()->is_valid_library( $_POST[ m_chart()->slug ]['library'] )
		) {
			$library = sanitize_key( $_POST[ m_chart()->slug ]['library'] );

			// Load the library in question in case there's a filter/action we'll need
			m_chart()->library( $library );

			// update_post_meta passes the $_POST values directly to validate_post_meta
			// validate_post_meta returns only valid post meta values and does data validation on each item
			m_chart()->update_post_meta( $post->ID, $_POST[ m_chart()->slug ] );
		}
	}

	/**
	 * Attach the chart image the admin app captured to a chart post
	 *
	 * Reads the base64 image from $_POST
	 *
	 * @param WP_Post|int|null $post the chart being saved
	 *
	 * @return int|false|WP_Error the attachment ID, false when no image was stored
	 */
	public function attach_image( $post = null ) {
		$settings = m_chart()->get_settings();

		// If the performance setting isn't turned to default we don't do this
		if ( 'default' !== $settings['performance'] ) {
			return false;
		}

		// The image belongs to the chart being saved, never to whatever post ID the request names
		$post = get_post( $post );

		if ( ! $post || m_chart()->slug !== $post->post_type ) {
			return false;
		}

		// Make sure the library used on this post supports images
		if ( 'no' === apply_filters( 'm_chart_image_support', 'no', m_chart()->get_post_meta( $post->ID, 'library' ) ) ) {
			return false;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		// Anything in the uploads folder is public, so a password protected chart gets no image
		// and loses one made before the password was set
		if ( '' !== $post->post_password ) {
			foreach ( m_chart()->get_chart_image_attachments( $post->ID ) as $attachment_id ) {
				wp_delete_attachment( $attachment_id, true );
			}

			delete_post_meta( $post->ID, '_thumbnail_id' );

			return false;
		}

		$img_data = $_POST[ m_chart()->slug ]['img'] ?? '';

		if ( ! is_string( $img_data ) || '' === $img_data ) {
			return false;
		}

		// Decode the image so we can save it
		$decoded_img = base64_decode( str_replace( 'data:image/png;base64,', '', $img_data ) );

		if ( ! self::is_chart_image( $decoded_img ) ) {
			return false;
		}

		$name = sanitize_title( $post->post_title . '-' . $post->ID ) . '.png';

		// The image is sideloaded, which never consults this filter
		// It is how a multisite upload limit (or a plugin) refuses a file, so it gets asked before the old image is touched
		$allowed = apply_filters(
			'wp_upload_bits',
			[
				'name' => $name,
				'bits' => $decoded_img,
				'time' => null,
			]
		);

		if ( ! is_array( $allowed ) ) {
			return false;
		}

		// These are only loaded on wp-admin screens, a save can also arrive over REST
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}

		// Write the new image before touching the old one, so a failed write leaves the chart with the image it had
		// It waits in the uploads folder, where the image ends up, so a folder that can't take it is found out here
		// Under a name of its own, written under the image's name the sideload would find that taken and add a -1 to its copy
		$temp = wp_tempnam( $name, trailingslashit( $uploads['path'] ) );

		if ( ! $temp || strlen( $decoded_img ) !== file_put_contents( $temp, $decoded_img ) ) {
			if ( $temp ) {
				@unlink( $temp );
			}

			return false;
		}

		// The old image has the name the new one is about to take, so it goes first
		foreach ( m_chart()->get_chart_image_attachments( $post->ID ) as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}

		// media_sideload_image() only accepts URLs, so hand the file to the step it would run next
		$file_array = [
			'name'     => $name,
			'tmp_name' => $temp,
		];

		$img_id = media_handle_sideload( $file_array, $post->ID, $post->post_title );

		if ( is_wp_error( $img_id ) ) {
			@unlink( $temp );
			return $img_id;
		}

		// Set some meta on the attachment so we know it came from m-chart
		add_post_meta( $img_id, m_chart()->slug . '-image', $post->ID );

		// Set the attachment as the chart's thumbnail
		update_post_meta( $post->ID, '_thumbnail_id', $img_id );

		return $img_id;
	}

	/**
	 * Whether decoded image data is a PNG this plugin will store as a chart image
	 *
	 * The data comes from the browser, so the PNG signature alone proves nothing: the file has to parse as an image
	 * A Contributor can save a chart but can't upload media, this is what keeps the image field from being a way round that
	 *
	 * @param mixed $data the decoded image bytes
	 *
	 * @return bool
	 */
	public static function is_chart_image( $data ) {
		if ( ! is_string( $data ) || "\x89PNG\r\n\x1a\n" !== substr( $data, 0, 8 ) ) {
			return false;
		}

		// Cap the image size at 5MB to keep a runaway client from filling disk
		if ( strlen( $data ) > 5 * 1024 * 1024 ) {
			return false;
		}

		$size = @getimagesizefromstring( $data );

		if ( ! is_array( $size ) || IMAGETYPE_PNG !== $size[2] ) {
			return false;
		}

		// A table rendered as an image can be far taller than a chart, so the limit is generous
		// It only has to stop dimensions the media library would choke on when it makes thumbnails
		$max = (int) apply_filters( 'm_chart_image_max_dimension', 12000 );

		return $size[0] >= 1 && $size[1] >= 1 && $size[0] <= $max && $size[1] <= $max;
	}

	/**
	 * Parses an incoming CSV file and compiles it into an array
	 *
	 * @return array an array of the data from the imported CSV file ready for use in the chart meta
	 */
	public function ajax_import_csv() {
		// Check the nonce and the permissions
		$post = $this->check_edit_request( $_POST['nonce'] ?? '', $_POST['post_id'] ?? 0 );

		if ( is_wp_error( $post ) ) {
			wp_send_json_error( esc_html( $post->get_error_message() ) );
		}

		// Check post type
		if ( ! $post instanceof WP_Post || m_chart()->slug !== $post->post_type ) {
			wp_send_json_error( esc_html__( 'Wrong post type', 'm-chart' ) );
		}

		// Make sure there's a CSV file
		if ( empty( $_FILES['import_csv_file']['name'] ) ) {
			wp_send_json_error( esc_html__( 'No file to import', 'm-chart' ) );
		}

		// Check upload-level errors first
		if ( UPLOAD_ERR_OK !== ( $_FILES['import_csv_file']['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			wp_send_json_error( esc_html__( 'File upload error', 'm-chart' ) );
		}

		if ( ! is_uploaded_file( $_FILES['import_csv_file']['tmp_name'] ) ) {
			wp_send_json_error( esc_html__( 'Invalid upload', 'm-chart' ) );
		}

		// Verify both extension AND MIME (some browsers send text/plain for CSV)
		$file_check = wp_check_filetype_and_ext(
			$_FILES['import_csv_file']['tmp_name'],
			$_FILES['import_csv_file']['name'],
			[ 'csv' => 'text/csv', 'csv-alt' => 'text/plain' ]
		);

		if ( 'csv' !== ( $file_check['ext'] ?? '' ) ) {
			wp_send_json_error( esc_html__( 'Only CSV files can be imported', 'm-chart' ) );
		}

		// Do some validation on the CSV file (mirroring what WP does for this sort of thing)
		$csv_file = realpath( $_FILES['import_csv_file']['tmp_name'] );

		if ( ! $csv_file ) {
			wp_send_json_error( esc_html__( 'File path not found', 'm-chart' ) );
		}

		// Cap file size at 2MB to prevent resource exhaustion
		if ( filesize( $csv_file ) > 2 * 1024 * 1024 ) {
			wp_send_json_error( esc_html__( 'CSV file too large (max 2MB)', 'm-chart' ) );
		}

		$csv_data = file_get_contents( $csv_file );

		if ( '' === $csv_data ) {
			wp_send_json_error( esc_html__( 'CSV file was empty', 'm-chart' ) );
		}

		// Get parseCSV library so we can use it to convert the CSV to a nice array
		// Yes, PHP does this natively now but I've run into trouble with malformed CSV that parseCSV handles fine
		// Make sure the parser class is loaded, then let it do what the importer always did
		// An unsafe delimiter falls back to the csv_delimiter setting inside parse_csv_string()
		m_chart()->parse();

		$delimiter = isset( $_POST['csv_delimiter'] ) && is_string( $_POST['csv_delimiter'] ) ? $_POST['csv_delimiter'] : null;

		$rows = M_Chart_Parse::parse_csv( $csv_data, $delimiter );

		if ( is_wp_error( $rows ) ) {
			wp_send_json_error( esc_html( $rows->get_error_message() ) );
		}

		wp_send_json_success( $rows );
	}

	/**
	 * Helper function makes sure that the data array has matching numbers of array elements for each row
	 * CSV from some sources (Google Docs) doesn't include columns that are empty when they are at the end of a row (Why Google? WHY?)
	 *
	 * @param array an array of data as returned from the parseCSV class
	 *
	 * @return array the array of data with matching array value counts
	 */
	public function fix_csv_data( $data_array ) {
		_deprecated_function( __METHOD__, '2.4', 'M_Chart_Parse::fix_csv_data()' );

		m_chart()->parse();

		return M_Chart_Parse::fix_csv_data( (array) $data_array );
	}

	/**
	 * Converts data array into CSV and outputs it to the browser
	 */
	public function ajax_export_csv() {
		// Whatever is wrong with the request the answer is the same, a download has nowhere to show a reason
		$post = $this->check_edit_request( $_REQUEST['nonce'] ?? '', $_REQUEST['post_id'] ?? 0 );

		if ( ! $post instanceof WP_Post ) {
			wp_die( esc_html__( 'Unauthorized access', 'm-chart' ), esc_html__( 'You do not have permission to do that', 'm-chart' ), [ 'response' => 401 ] );
		}

		$set_name = is_string( $_REQUEST['set_name'] ?? null ) ? wp_unslash( $_REQUEST['set_name'] ) : '';

		// If the user passed a data value in their request we'll use it after validation
		if ( is_string( $_POST['data'] ?? null ) && is_string( $_POST['title'] ?? null ) ) {
			// Cleaned the way a save of this chart would clean it, so the file holds what the chart holds
			$data  = m_chart()->validate_data( json_decode( stripslashes( $_POST['data'] ) ), m_chart()->get_post_meta( $post->ID, 'library' ) );
			$title = wp_unslash( $_POST['title'] );
		} else {
			// The saved sheets, the request can say which one it wants
			$sets  = m_chart()->get_post_meta( $post->ID, 'data' )['sets'] ?? [];
			$set   = absint( $_REQUEST['set'] ?? 0 );
			$data  = $sets[ $set ] ?? [];
			$title = get_the_title( $post->ID );

			if ( '' === $set_name ) {
				$set_name = (string) ( m_chart()->get_post_meta( $post->ID, 'set_names' )[ $set ] ?? '' );
			}
		}

		if ( empty( $data ) || ! is_array( $data ) ) {
			return;
		}

		// Prevent CSV/formula injection by prefixing any cell that begins with a formula trigger so spreadsheet apps see it as a literal string
		array_walk_recursive( $data, function ( &$cell ) {
			$cell = $this->neutralize_csv_cell( $cell );
		} );

		m_chart()->parse();

		$csv   = M_Chart_Parse::build_csv( $data, (string) m_chart()->get_settings( 'csv_delimiter' ) );
		$names = $this->csv_export_filenames( $title, $set_name );

		// The byte order mark is what tells Excel the file is UTF-8, without it accents and non-Latin text open as gibberish
		if ( apply_filters( 'm_chart_csv_export_bom', true, $post->ID ) ) {
			$csv = "\xEF\xBB\xBF" . $csv;
		}

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Length: ' . strlen( $csv ) );
			// The plain name is for old browsers, filename* carries the real one
			header( 'Content-Disposition: attachment; filename="' . $names['ascii'] . '"; filename*=UTF-8\'\'' . rawurlencode( $names['utf8'] ) );
		}

		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download, not HTML

		// Ends the request without adding anything to the file
		wp_die( '', '', [ 'response' => null ] );
	}

	/**
	 * The file names a CSV export is offered under
	 *
	 * sanitize_title() percent-encodes anything outside ASCII, which is no use as a file name
	 * The ASCII name drops those characters, the UTF-8 name puts them back
	 *
	 * @param string $title    the chart title
	 * @param string $set_name the sheet name, may be empty
	 *
	 * @return array [ 'ascii' => string, 'utf8' => string ], neither can hold a quote, a slash or a line break
	 */
	public function csv_export_filenames( $title, $set_name ) {
		$slug = implode( '-', array_filter( [ sanitize_title( (string) $title ), sanitize_title( (string) $set_name ) ], 'strlen' ) );

		$ascii = trim( preg_replace( '/-{2,}/', '-', preg_replace( '/%[0-9a-f]{2}/i', '', $slug ) ), '-' );
		$utf8  = wp_check_invalid_utf8( rawurldecode( $slug ) );

		$ascii = '' !== $ascii ? $ascii : 'chart';
		$utf8  = '' !== $utf8 ? $utf8 : $ascii;

		return [
			'ascii' => $ascii . '.csv',
			'utf8'  => $utf8 . '.csv',
		];
	}

	/**
	 * Prefix a cell value with a single quote when a spreadsheet application would run it as a formula
	 *
	 * A cell that starts with = + - or @ is evaluated by Excel, Sheets and Numbers
	 * A signed number (-5, +1.5, -$5, -5%) starts the same way but is only ever read as the number it is, so it is left alone
	 *
	 * @param mixed $cell The raw cell value
	 * @return string The cell value, prefixed with ' if it would otherwise execute
	 */
	public function neutralize_csv_cell( $cell ) {
		$cell = is_scalar( $cell ) ? (string) $cell : '';

		if ( '' === $cell ) {
			return $cell;
		}

		// The parser class holds the formula rules the import shares, load it without going through m_chart()
		if ( ! class_exists( 'M_Chart_Parse' ) ) {
			require_once __DIR__ . '/class-m-chart-parsed-data-point.php';
			require_once __DIR__ . '/class-m-chart-parse.php';
		}

		// Apostrophes already in front of the trigger count too
		// The import takes one apostrophe off anything that looks like this function's output,
		// so a cell someone really typed as '=1+1 needs one added here to come back as it was
		$triggered = preg_match( "/^'*(?:" . M_Chart_Parse::CSV_FORMULA_TRIGGERS . ')/u', $cell );

		// preg_match() gives false for text that isn't valid UTF-8, fall back to looking at the first byte after any apostrophes
		if ( false === $triggered ) {
			$triggered = in_array( ltrim( $cell, "'" )[0] ?? '', [ '=', '+', '-', '@', "\t", "\r" ], true );
		}

		if ( ! $triggered ) {
			return $cell;
		}

		// A plain signed number is left as it is, the import leaves it alone as well
		if ( "'" !== $cell[0] && M_Chart_Parse::is_signed_number( $cell ) ) {
			return $cell;
		}

		return "'" . $cell;
	}

	/**
	 * Check that a request from the chart edit screen may act on the post it names
	 *
	 * Shared by everything the edit screen asks for: the chart preview, the description generator, the CSV import and the CSV export
	 * They all send the nonce the edit screen was handed and the ID of the post it is editing
	 *
	 * @param mixed $nonce   the nonce the request carries
	 * @param mixed $post_id the post the request is about, nothing or 0 for a chart that hasn't been saved yet
	 *
	 * @return WP_Post|null|WP_Error the post, or null for a chart that hasn't been saved yet
	 */
	private function check_edit_request( $nonce, $post_id ) {
		if ( ! wp_verify_nonce( $nonce, m_chart()->slug . '-save-post' ) ) {
			return new WP_Error( 'm_chart_invalid_nonce', __( 'Invalid nonce', 'm-chart' ) );
		}

		// Anything that isn't a number names no post
		$post_id = is_numeric( $post_id ) ? absint( $post_id ) : 0;

		// A chart that hasn't been saved yet has no post to check, the user has to be someone who could make one
		if ( ! $post_id ) {
			return current_user_can( 'edit_posts' ) ? null : new WP_Error( 'm_chart_permission', __( 'Permission error', 'm-chart' ) );
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			return new WP_Error( 'm_chart_invalid_post', __( 'Invalid post', 'm-chart' ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'm_chart_permission', __( 'Permission error', 'm-chart' ) );
		}

		return $post;
	}

	/**
	 * Read and check an edit screen request that carries the chart as it stands in the editor, saved or not
	 *
	 * Shared by the chart preview and the description generator, which read the same unsaved chart
	 * The request is flagged as a preview on the way through
	 *
	 * @return array|WP_Error [ 'post' => WP_Post (a stub with ID 0 for a new chart), 'library_slug' => string, 'library' => object, 'post_meta' => array ]
	 */
	public function get_chart_request() {
		// Check the nonce and the permissions
		$post = $this->check_edit_request( $_POST['nonce'] ?? '', $_POST['post_id'] ?? 0 );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// New chart — no saved post yet, build a stub so the library can compute chart args
		if ( ! $post ) {
			$post = new WP_Post( (object) [
				'ID'          => 0,
				'post_title'  => '',
				'post_type'   => m_chart()->slug,
				'post_status' => 'auto-draft',
			] );
		}

		// Is this a valid library?
		$library_slug = $_POST['library'] ?? '';

		if ( ! m_chart()->is_valid_library( $library_slug ) ) {
			return new WP_Error( 'm_chart_invalid_library', __( 'Invalid library', 'm-chart' ) );
		}

		$library = apply_filters( 'm_chart_library_class', m_chart()->library_class, $library_slug );

		// Make sure a third-party filter didn't replace the library with something unusable
		if ( ! is_object( $library ) || ! method_exists( $library, 'get_chart_args' ) ) {
			return new WP_Error( 'm_chart_invalid_library', __( 'Invalid library', 'm-chart' ) );
		}

		// Plugins hooking the validation or the chart args can tell this apart from a real save
		m_chart()->set_preview_request( true );

		$post->post_title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );

		// validate_post_meta returns only valid post meta values and does data validation on each item
		// Its result is slashed, ready for update_post_meta() which unslashes on save
		// Nothing is saved here so unslash it ourselves or quotes render with backslashes in the preview
		$submitted_meta = is_array( $_POST['post_meta'] ?? null ) ? $_POST['post_meta'] : [];

		// The library checked above decides how text is treated, the same as on a real save
		$submitted_meta['library'] = $library_slug;

		return [
			'post'         => $post,
			'library_slug' => $library_slug,
			'library'      => $library,
			'post_meta'    => wp_unslash( m_chart()->validate_post_meta( $submitted_meta, 'preview' ) ),
		];
	}

	/**
	 * Returns JSON encoded chart args from $_POST values sent from the admin panel
	 *
	 * @return string a JSON encoded string containing all of the chart args needed to update an active chart
	 */
	public function ajax_get_chart_args() {
		$request = $this->get_chart_request();

		if ( is_wp_error( $request ) ) {
			wp_send_json_error( esc_html( $request->get_error_message() ) );
		}

		$post      = $request['post'];
		$library   = $request['library'];
		$post_meta = $request['post_meta'];

		// Libraries written against older versions set the instance state by hand
		if ( ! method_exists( $library, 'get_chart_args_for_meta' ) ) {
			$library->args      = m_chart()->get_chart_default_args;
			$library->post      = $post;
			$library->post_meta = $post_meta;

			wp_send_json_success( $library->get_chart_args( $post->ID, $library->args, true, false ) );
		}

		wp_send_json_success( $library->get_chart_args_for_meta( $post, $post_meta ) );
	}

	/**
	 * Return a name spaced field name
	 *
	 * @param string the field name we want to name space
	 * @param string optional parent field name to nest the field name under
	 *
	 * @return string a name spaced field name
	 */
	public function get_field_name( $field_name, $parent_field_name = '' ) {
		if ( '' !== $parent_field_name ) {
			return m_chart()->slug . '[' . $parent_field_name . ']' . '[' . $field_name . ']';
		}

		return m_chart()->slug . '[' . $field_name . ']';
	}

	/**
	 * Return a name spaced field id
	 *
	 * @param string the field id we want to name space
	 *
	 * @return string a name spaced field id
	 */
	public function get_field_id( $field_name ) {
		return m_chart()->slug . '-' . $field_name;
	}
}
