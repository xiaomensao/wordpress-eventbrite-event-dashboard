<?php
/**
 * Plugin Name: Eventbrite Dashboard
 * Description: Modular Eventbrite dashboard components for WordPress. Includes attendee insights components.
 * Version: 2.0.0
 * Author: xiaomensao with Codex
 * License: GPL-2.0-or-later
 * Text Domain: eventbrite-dashboard
 *
 * README-style setup instructions:
 *
 * 1. Install this folder in wp-content/plugins/eventbrite-dashboard.
 * 2. Activate "Eventbrite Dashboard" in WordPress Plugins.
 * 3. Go to Settings -> Eventbrite Dashboard and save your Eventbrite API token.
 * 4. Add the Attendee Insights Word Cloud shortcode for one aggregated field:
 *
 * [eventbrite_insights_wordcloud event_id="123456789" consent_question="Do you consent to the use of anonymized and aggregated attendee information (such as industries, roles, and organizations represented) in event promotions or community highlights?" consent_value="Yes" field="Current Company / Organization / School" title="Where our attendees come from"]
 *
 * Role / field example:
 *
 * [eventbrite_insights_wordcloud event_id="123456789" consent_question="Do you consent to the use of anonymized and aggregated attendee information (such as industries, roles, and organizations represented) in event promotions or community highlights?" consent_value="Yes" field="Current Role / Field" title="What our attendees do"]
 *
 * Optional shortcode attributes:
 * - cache_minutes: Cache API responses for 5-15 minutes. Default: 10.
 * - consent_value: Matching value for consent. Default: Yes.
 * - max_items: Word cloud item limit. Default: 50.
 * - min_font_size: Word cloud minimum font size. Default: 14.
 * - max_font_size: Word cloud maximum font size. Default: 48.
 *
 * Privacy note:
 * Components render only fields explicitly requested in shortcode parameters.
 * The word cloud never renders email-like values or private identifier fields.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EVENTBRITE_DASHBOARD_VERSION', '2.0.0' );
define( 'EVENTBRITE_DASHBOARD_FILE', __FILE__ );
define( 'EVENTBRITE_DASHBOARD_PATH', plugin_dir_path( __FILE__ ) );
define( 'EVENTBRITE_DASHBOARD_URL', plugin_dir_url( __FILE__ ) );

require_once EVENTBRITE_DASHBOARD_PATH . 'includes/class-eventbrite-dashboard.php';

/**
 * Boots the plugin after WordPress has loaded plugins.
 */
function eventbrite_dashboard_bootstrap() {
	$plugin = new Eventbrite_Dashboard();
	$plugin->run();
}
add_action( 'plugins_loaded', 'eventbrite_dashboard_bootstrap' );
