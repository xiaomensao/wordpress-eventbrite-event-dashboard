<?php
/**
 * Admin settings page.
 *
 * @package EventbriteDashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eventbrite_Dashboard_Settings_Page {
	const PAGE_SLUG = 'eventbrite-dashboard';

	/**
	 * Register admin hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add Settings -> Eventbrite Dashboard.
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Eventbrite Dashboard', 'eventbrite-dashboard' ),
			__( 'Eventbrite Dashboard', 'eventbrite-dashboard' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register the API token setting.
	 */
	public function register_settings() {
		register_setting(
			'eventbrite_dashboard_settings',
			Eventbrite_API_Service::OPTION_API_TOKEN,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		add_settings_section(
			'eventbrite_dashboard_api_section',
			__( 'Eventbrite API', 'eventbrite-dashboard' ),
			array( $this, 'render_api_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			Eventbrite_API_Service::OPTION_API_TOKEN,
			__( 'Eventbrite API Token', 'eventbrite-dashboard' ),
			array( $this, 'render_api_token_field' ),
			self::PAGE_SLUG,
			'eventbrite_dashboard_api_section'
		);
	}

	/**
	 * Render section help text.
	 */
	public function render_api_section() {
		echo '<p>' . esc_html__( 'Store the private Eventbrite API token used by dashboard components. It is never printed on the frontend.', 'eventbrite-dashboard' ) . '</p>';
	}

	/**
	 * Render token input.
	 */
	public function render_api_token_field() {
		$token = get_option( Eventbrite_API_Service::OPTION_API_TOKEN, '' );

		printf(
			'<input type="password" id="%1$s" name="%1$s" value="%2$s" class="regular-text" autocomplete="off" />',
			esc_attr( Eventbrite_API_Service::OPTION_API_TOKEN ),
			esc_attr( $token )
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Eventbrite Dashboard', 'eventbrite-dashboard' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'eventbrite_dashboard_settings' );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
