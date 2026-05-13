<?php
/**
 * Attendee Insights Word Cloud shortcode component.
 *
 * This component follows the dashboard component pattern: it receives the
 * shared API service, owns one shortcode, and renders only data explicitly
 * requested through shortcode attributes.
 *
 * @package EventbriteDashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eventbrite_Attendee_Insights_Wordcloud_Component {
	const SHORTCODE = 'eventbrite_insights_wordcloud';

	/**
	 * Eventbrite API service.
	 *
	 * @var Eventbrite_API_Service
	 */
	private $api_service;

	/**
	 * Stable visual palette for word cloud tags.
	 *
	 * @var array<int,array{bg:string,color:string}>
	 */
	private $palette = array(
		array( 'bg' => '#fff1f2', 'color' => '#be123c' ),
		array( 'bg' => '#ecfeff', 'color' => '#0e7490' ),
		array( 'bg' => '#f0fdf4', 'color' => '#15803d' ),
		array( 'bg' => '#fef9c3', 'color' => '#a16207' ),
		array( 'bg' => '#eef2ff', 'color' => '#4338ca' ),
		array( 'bg' => '#faf5ff', 'color' => '#7e22ce' ),
		array( 'bg' => '#fff7ed', 'color' => '#c2410c' ),
		array( 'bg' => '#fdf2f8', 'color' => '#be185d' ),
	);

	/**
	 * @param Eventbrite_API_Service $api_service Shared API service.
	 */
	public function __construct( Eventbrite_API_Service $api_service ) {
		$this->api_service = $api_service;
	}

	/**
	 * Register component hooks.
	 */
	public function register() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register frontend assets. Enqueued only when the shortcode renders.
	 */
	public function register_assets() {
		wp_register_style(
			'eventbrite-dashboard-attendee-insights-wordcloud',
			EVENTBRITE_DASHBOARD_URL . 'assets/css/attendee-insights-wordcloud.css',
			array(),
			EVENTBRITE_DASHBOARD_VERSION
		);
	}

	/**
	 * Render the attendee insights word cloud shortcode.
	 *
	 * @param array<string,string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'event_id'         => '',
				'consent_question' => '',
				'consent_value'    => 'Yes',
				'field'            => '',
				'title'            => '',
				'cache_minutes'    => 10,
				'max_items'        => 50,
				'min_font_size'    => 14,
				'max_font_size'    => 48,
			),
			$atts,
			self::SHORTCODE
		);

		$event_id         = sanitize_text_field( $atts['event_id'] );
		$consent_question = sanitize_text_field( $atts['consent_question'] );
		$consent_value    = sanitize_text_field( $atts['consent_value'] );
		$field            = sanitize_text_field( $atts['field'] );
		$title            = sanitize_text_field( $atts['title'] );
		$cache_minutes    = absint( $atts['cache_minutes'] );
		$max_items        = max( 1, min( 200, absint( $atts['max_items'] ) ) );
		$min_font_size    = max( 10, absint( $atts['min_font_size'] ) );
		$max_font_size    = max( $min_font_size, min( 96, absint( $atts['max_font_size'] ) ) );

		if ( '' === $event_id ) {
			return $this->render_notice( __( 'Missing event_id for attendee insights word cloud.', 'eventbrite-dashboard' ) );
		}

		if ( '' === $consent_question ) {
			return $this->render_notice( __( 'Missing consent_question for attendee insights word cloud.', 'eventbrite-dashboard' ) );
		}

		if ( '' === $field ) {
			return $this->render_notice( __( 'Missing field for attendee insights word cloud.', 'eventbrite-dashboard' ) );
		}

		if ( $this->is_private_field( $field ) ) {
			return $this->render_notice( __( 'The selected field cannot be displayed because it may contain private attendee data.', 'eventbrite-dashboard' ) );
		}

		wp_enqueue_style( 'eventbrite-dashboard-attendee-insights-wordcloud' );

		$result = $this->api_service->get_event_attendees( $event_id, $cache_minutes );

		if ( ! $result['success'] ) {
			return $this->render_notice( $result['message'] );
		}

		$matched_attendees = $this->filter_attendees_by_consent( $result['attendees'], $consent_question, $consent_value );

		if ( empty( $matched_attendees ) ) {
			return $this->render_notice( __( 'No matching attendees found.', 'eventbrite-dashboard' ) );
		}

		$counts = $this->aggregate_field_values( $matched_attendees, $field );

		if ( empty( $counts ) ) {
			return $this->render_notice( __( 'No values found for the selected field.', 'eventbrite-dashboard' ) );
		}

		arsort( $counts, SORT_NUMERIC );
		$counts = array_slice( $counts, 0, $max_items, true );

		return $this->render_wordcloud( $counts, $title, $min_font_size, $max_font_size );
	}

	/**
	 * Filter attendees by the configured consent question and value.
	 *
	 * @param array<int,array<string,mixed>> $attendees Raw API attendees.
	 * @param string                         $consent_question Consent question.
	 * @param string                         $consent_value Required consent value.
	 * @return array<int,array<string,mixed>>
	 */
	private function filter_attendees_by_consent( $attendees, $consent_question, $consent_value ) {
		$matched = array();

		foreach ( $attendees as $attendee ) {
			$answers = isset( $attendee['answers'] ) && is_array( $attendee['answers'] ) ? $attendee['answers'] : array();
			$values  = $this->get_answer_values( $answers, $consent_question );

			foreach ( $values as $value ) {
				if ( strtolower( trim( $value ) ) === strtolower( trim( $consent_value ) ) ) {
					$matched[] = $attendee;
					break;
				}
			}
		}

		return $matched;
	}

	/**
	 * Count normalized values for one selected attendee field.
	 *
	 * @param array<int,array<string,mixed>> $attendees Consent-filtered attendees.
	 * @param string                         $field Selected Eventbrite answer question.
	 * @return array<string,int>
	 */
	private function aggregate_field_values( $attendees, $field ) {
		$counts = array();

		foreach ( $attendees as $attendee ) {
			$answers = isset( $attendee['answers'] ) && is_array( $attendee['answers'] ) ? $attendee['answers'] : array();
			$values  = $this->get_answer_values( $answers, $field );

			foreach ( $values as $value ) {
				$value = $this->normalize_answer_value( $value );

				if ( '' === $value || $this->contains_private_value( $value ) ) {
					continue;
				}

				if ( ! isset( $counts[ $value ] ) ) {
					$counts[ $value ] = 0;
				}

				$counts[ $value ]++;
			}
		}

		return $counts;
	}

	/**
	 * Get one or more scalar answer values for a question.
	 *
	 * Eventbrite can return simple strings or structured values for some custom
	 * questions. Arrays are flattened so multi-select answers aggregate naturally.
	 *
	 * @param array<int,array<string,mixed>> $answers Eventbrite attendee answers.
	 * @param string                         $question Requested question text.
	 * @return array<int,string>
	 */
	private function get_answer_values( $answers, $question ) {
		$values = array();

		foreach ( $answers as $answer ) {
			if ( ! is_array( $answer ) || empty( $answer['question'] ) || ! array_key_exists( 'answer', $answer ) ) {
				continue;
			}

			if ( sanitize_text_field( (string) $answer['question'] ) !== $question ) {
				continue;
			}

			$values = array_merge( $values, $this->flatten_answer_value( $answer['answer'] ) );
		}

		return $values;
	}

	/**
	 * Flatten a raw Eventbrite answer into scalar strings.
	 *
	 * @param mixed $value Raw answer value.
	 * @return array<int,string>
	 */
	private function flatten_answer_value( $value ) {
		if ( is_scalar( $value ) ) {
			return array( (string) $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$values = array();

		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$values[] = (string) $item;
			} elseif ( is_array( $item ) ) {
				$values = array_merge( $values, $this->flatten_answer_value( $item ) );
			}
		}

		return $values;
	}

	/**
	 * Normalize answer values before aggregation.
	 *
	 * @param string $value Answer value.
	 * @return string
	 */
	private function normalize_answer_value( $value ) {
		$value = sanitize_text_field( $value );
		$value = trim( preg_replace( '/\s+/', ' ', $value ) );

		return $value;
	}

	/**
	 * Calculate font size using a linear scale between min and max counts.
	 *
	 * @param int $count Current word count.
	 * @param int $min_count Lowest count in rendered set.
	 * @param int $max_count Highest count in rendered set.
	 * @param int $min_font_size Minimum font size in pixels.
	 * @param int $max_font_size Maximum font size in pixels.
	 * @return int
	 */
	private function calculate_font_size( $count, $min_count, $max_count, $min_font_size, $max_font_size ) {
		if ( $max_count === $min_count ) {
			return (int) round( ( $min_font_size + $max_font_size ) / 2 );
		}

		$scale = ( $count - $min_count ) / ( $max_count - $min_count );

		return (int) round( $min_font_size + ( $scale * ( $max_font_size - $min_font_size ) ) );
	}

	/**
	 * Generate stable inline CSS variables from a word hash.
	 *
	 * @param string $word Rendered value.
	 * @param int    $font_size Calculated font size.
	 * @return string
	 */
	private function get_word_style( $word, $font_size ) {
		$hash          = hexdec( substr( md5( strtolower( $word ) ), 0, 6 ) );
		$palette_item  = $this->palette[ $hash % count( $this->palette ) ];
		$rotation      = ( $hash % 13 ) - 6;
		$weight        = 600 + ( ( $hash % 3 ) * 100 );
		$letter_space  = ( 0 === $hash % 4 ) ? '0.01em' : '0';

		return sprintf(
			'--ebd-word-bg:%1$s;--ebd-word-color:%2$s;--ebd-word-rotate:%3$ddeg;--ebd-word-size:%4$dpx;--ebd-word-weight:%5$d;--ebd-word-spacing:%6$s;',
			esc_attr( $palette_item['bg'] ),
			esc_attr( $palette_item['color'] ),
			(int) $rotation,
			(int) $font_size,
			(int) $weight,
			esc_attr( $letter_space )
		);
	}

	/**
	 * Check if a selected field is likely to expose private identifiers.
	 *
	 * @param string $field Field label.
	 * @return bool
	 */
	private function is_private_field( $field ) {
		return (bool) preg_match( '/\b(email|e-mail|order|attendee id|eventbrite id|internal id)\b/i', $field );
	}

	/**
	 * Check if a value contains private data that must not render.
	 *
	 * @param string $value Normalized value.
	 * @return bool
	 */
	private function contains_private_value( $value ) {
		return (bool) preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value );
	}

	/**
	 * Render the word cloud.
	 *
	 * @param array<string,int> $counts Aggregated values.
	 * @param string            $title Optional title.
	 * @param int               $min_font_size Minimum font size.
	 * @param int               $max_font_size Maximum font size.
	 * @return string
	 */
	private function render_wordcloud( $counts, $title, $min_font_size, $max_font_size ) {
		$max_count = max( $counts );
		$min_count = min( $counts );

		ob_start();
		?>
		<div class="eventbrite-insights-wordcloud">
			<?php if ( '' !== $title ) : ?>
				<h2 class="eventbrite-insights-wordcloud-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>

			<div class="eventbrite-insights-wordcloud-cloud" aria-label="<?php echo esc_attr__( 'Attendee insights word cloud', 'eventbrite-dashboard' ); ?>">
				<?php foreach ( $counts as $word => $count ) : ?>
					<?php
					$font_size = $this->calculate_font_size( $count, $min_count, $max_count, $min_font_size, $max_font_size );
					$style     = $this->get_word_style( $word, $font_size );
					?>
					<span class="eventbrite-insights-wordcloud-word" style="<?php echo esc_attr( $style ); ?>" title="<?php echo esc_attr( sprintf( _n( '%d attendee', '%d attendees', $count, 'eventbrite-dashboard' ), $count ) ); ?>">
						<?php echo esc_html( $word ); ?>
					</span>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a safe frontend notice.
	 *
	 * @param string $message Notice text.
	 * @return string
	 */
	private function render_notice( $message ) {
		return sprintf(
			'<div class="eventbrite-dashboard-notice">%s</div>',
			esc_html( $message )
		);
	}
}
