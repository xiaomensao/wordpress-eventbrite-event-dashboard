<?php
/**
 * Main plugin coordinator.
 *
 * This class wires together services, admin screens, and reusable frontend
 * components. Future widgets should be registered here without adding more
 * responsibilities to the bootstrap file.
 *
 * @package EventbriteDashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once EVENTBRITE_DASHBOARD_PATH . 'includes/services/class-eventbrite-api-service.php';
require_once EVENTBRITE_DASHBOARD_PATH . 'includes/admin/class-settings-page.php';
require_once EVENTBRITE_DASHBOARD_PATH . 'includes/components/class-attendee-insights-wordcloud-component.php';

class Eventbrite_Dashboard {
	/**
	 * Shared Eventbrite API service.
	 *
	 * @var Eventbrite_API_Service
	 */
	private $api_service;

	/**
	 * Initialize services and components.
	 */
	public function __construct() {
		$this->api_service = new Eventbrite_API_Service();
	}

	/**
	 * Register plugin hooks.
	 */
	public function run() {
		$settings_page = new Eventbrite_Dashboard_Settings_Page();
		$settings_page->register();

		$attendee_insights_wordcloud = new Eventbrite_Attendee_Insights_Wordcloud_Component( $this->api_service );
		$attendee_insights_wordcloud->register();
	}
}
