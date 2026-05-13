<?php
/**
 * Eventbrite API client service.
 *
 * @package EventbriteDashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eventbrite_API_Service {
	const OPTION_API_TOKEN = 'eventbrite_dashboard_api_token';

	/**
	 * Read the stored API token.
	 *
	 * @return string
	 */
	public function get_api_token() {
		return trim( (string) get_option( self::OPTION_API_TOKEN, '' ) );
	}

	/**
	 * Fetch all attendees for an Eventbrite event with transient caching.
	 *
	 * @param string $event_id Eventbrite event ID.
	 * @param int    $cache_minutes Cache duration, clamped to 5-15 minutes.
	 * @return array{success:bool,attendees?:array,message?:string}
	 */
	public function get_event_attendees( $event_id, $cache_minutes = 10 ) {
		$event_id = sanitize_text_field( $event_id );

		if ( '' === $event_id ) {
			return array(
				'success' => false,
				'message' => __( 'Missing Eventbrite event ID.', 'eventbrite-dashboard' ),
			);
		}

		$token = $this->get_api_token();
		if ( '' === $token ) {
			return array(
				'success' => false,
				'message' => __( 'Missing Eventbrite API token. Add it in Settings -> Eventbrite Dashboard.', 'eventbrite-dashboard' ),
			);
		}

		$cache_minutes = max( 5, min( 15, absint( $cache_minutes ) ) );
		$cache_key     = 'ebd_attendees_' . md5( $event_id );
		$cached        = get_transient( $cache_key );

		if ( false !== $cached && is_array( $cached ) ) {
			return array(
				'success'   => true,
				'attendees' => $cached,
			);
		}

		$result = $this->fetch_attendees_from_api( $event_id, $token );

		if ( ! $result['success'] ) {
			return $result;
		}

		set_transient( $cache_key, $result['attendees'], $cache_minutes * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Request paginated attendee data from Eventbrite.
	 *
	 * @param string $event_id Eventbrite event ID.
	 * @param string $token API token.
	 * @return array{success:bool,attendees?:array,message?:string}
	 */
	private function fetch_attendees_from_api( $event_id, $token ) {
		$attendees    = array();
		$page         = 1;
		$continuation = '';
		$has_more     = true;
		$base_url     = sprintf( 'https://www.eventbriteapi.com/v3/events/%s/attendees/', rawurlencode( $event_id ) );
		$max_pages    = 100;
		$page_number  = 0;

		while ( $has_more && $page_number < $max_pages ) {
			$page_number++;

			$url = add_query_arg(
				'' !== $continuation ? array( 'continuation' => $continuation ) : array( 'page' => $page ),
				$base_url
			);

			$response = wp_remote_get(
				$url,
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Accept'        => 'application/json',
					),
					'timeout' => 20,
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'success' => false,
					'message' => sprintf(
						/* translators: %s: Eventbrite API error message. */
						__( 'Eventbrite API request failed: %s', 'eventbrite-dashboard' ),
						$response->get_error_message()
					),
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = wp_remote_retrieve_body( $response );
			$data        = json_decode( $body, true );

			if ( 200 !== $status_code ) {
				$message = isset( $data['error_description'] ) ? $data['error_description'] : __( 'Unknown Eventbrite API error.', 'eventbrite-dashboard' );

				return array(
					'success' => false,
					'message' => sprintf(
						/* translators: 1: HTTP status code, 2: Eventbrite error text. */
						__( 'Eventbrite API returned HTTP %1$d: %2$s', 'eventbrite-dashboard' ),
						$status_code,
						sanitize_text_field( $message )
					),
				);
			}

			if ( ! is_array( $data ) || ! isset( $data['attendees'] ) || ! is_array( $data['attendees'] ) ) {
				return array(
					'success' => false,
					'message' => __( 'Eventbrite API response did not include attendees.', 'eventbrite-dashboard' ),
				);
			}

			$attendees    = array_merge( $attendees, $data['attendees'] );
			$pagination   = isset( $data['pagination'] ) && is_array( $data['pagination'] ) ? $data['pagination'] : array();
			$has_more     = ! empty( $pagination['has_more_items'] );
			$continuation = ! empty( $pagination['continuation'] ) ? sanitize_text_field( $pagination['continuation'] ) : '';
			$page         = isset( $pagination['page_number'] ) ? absint( $pagination['page_number'] ) + 1 : $page + 1;
		}

		if ( $has_more ) {
			return array(
				'success' => false,
				'message' => __( 'Eventbrite attendee pagination exceeded the safety limit.', 'eventbrite-dashboard' ),
			);
		}

		return array(
			'success'   => true,
			'attendees' => $attendees,
		);
	}
}
