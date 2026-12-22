<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div id="m-chart-settings-page" class="wrap">
	<h1><?php esc_html_e( 'M Chart Settings', 'm-chart' ); ?></h1>
	<form method="post" action="" id="m-chart-settings-form">
		<?php wp_nonce_field( m_chart()->slug . '-save-settings', $this->get_field_name( 'nonce' ) ); ?>
		<noscript>
			<p><?php esc_html_e( 'The M Chart settings need JavaScript to be switched on in your browser.', 'm-chart' ); ?></p>
		</noscript>
		<?php // The settings app draws the tabs, core's own settings and the save button in here, a page without it has nothing to save ?>
		<div id="m-chart-settings-root"></div>
		<?php
		// Settings printed by PHP wait in here, the app moves each one under its tab
		// They are inside the form the whole time, so their fields are posted whichever tab is open
		?>
		<div id="m-chart-settings-server-panels" hidden>
			<?php
			foreach ( $tabs as $tab_slug => $tab ) {
				if ( null === $tab['callback'] ) {
					continue;
				}
				?>
				<div class="m-chart-settings-server-panel" data-tab="<?php echo esc_attr( $tab_slug ); ?>">
					<?php call_user_func( $tab['callback'], $tab_slug ); ?>
				</div>
				<?php
			}
			?>
			<?php // Plugins that haven't a tab of their own yet print here, the app makes a tab of each h2 and what follows it ?>
			<div class="m-chart-settings-server-panel" data-legacy="1">
				<?php do_action( 'm_chart_settings_admin' ); ?>
			</div>
		</div>
	</form>
</div>
