<?php
/**
 * Custom [slcf7_slot] Contact Form 7 tag and tag generator.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Form 7 [slcf7_slot] form-tag handler.
 */
class SLCF7_Slot_Tag {

	/**
	 * Initializes form-tag and tag-generator hooks.
	 */
	public static function init() {
		add_action( 'wpcf7_init', array( __CLASS__, 'register_form_tag' ) );
		add_action( 'wpcf7_admin_init', array( __CLASS__, 'register_tag_generator' ), 30 );
		add_filter( 'wpcf7_validate_slcf7_slot', array( __CLASS__, 'validate_slot' ), 10, 2 );
		add_filter( 'wpcf7_validate_slcf7_slot*', array( __CLASS__, 'validate_slot' ), 10, 2 );
	}

	/**
	 * Registers [slcf7_slot] and [slcf7_slot*] form tags.
	 */
	public static function register_form_tag() {
		if ( ! function_exists( 'wpcf7_add_form_tag' ) ) {
			return;
		}

		wpcf7_add_form_tag(
			array( 'slcf7_slot', 'slcf7_slot*' ),
			array( __CLASS__, 'render_form_tag' ),
			array( 'name-attr' => true )
		);
	}

	/**
	 * Parses slot definitions ("Label|Capacity") from a WPCF7_FormTag.
	 *
	 * @param WPCF7_FormTag $tag Form tag instance.
	 * @return array<int, array{label: string, capacity: int}>
	 */
	public static function parse_slots( $tag ) {
		$slots = array();
		if ( empty( $tag->values ) || ! is_array( $tag->values ) ) {
			return $slots;
		}

		foreach ( $tag->values as $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				continue;
			}
			if ( false !== strpos( $raw, '|' ) ) {
				list( $label, $cap ) = explode( '|', $raw, 2 );
				$label               = trim( $label );
				$capacity            = absint( trim( $cap ) );
			} else {
				$label    = $raw;
				$capacity = 0; // 0 = unlimited.
			}

			if ( '' !== $label ) {
				$slots[] = array(
					'label'    => $label,
					'capacity' => $capacity,
				);
			}
		}

		return $slots;
	}

	/**
	 * Renders the [slcf7_slot] HTML select field.
	 *
	 * @param WPCF7_FormTag $tag Form tag instance.
	 * @return string
	 */
	public static function render_form_tag( $tag ) {
		if ( empty( $tag->name ) ) {
			return '';
		}

		$validation_error = wpcf7_get_validation_error( $tag->name );
		$class            = wpcf7_form_controls_class( $tag->type );
		if ( $validation_error ) {
			$class .= ' wpcf7-not-valid';
		}

		$atts = array(
			'class'    => trim( $class . ' slcf7-slot-select' ),
			'id'       => $tag->get_id_option(),
			'tabindex' => $tag->get_option( 'tabindex', 'signed_int', true ),
			'name'     => $tag->name,
		);

		if ( $tag->is_required() ) {
			$atts['aria-required'] = 'true';
		}
		if ( $validation_error ) {
			$atts['aria-invalid']     = 'true';
			$atts['aria-describedby'] = wpcf7_get_validation_error_reference( $tag->name );
		} else {
			$atts['aria-invalid'] = 'false';
		}

		$contact_form = WPCF7_ContactForm::get_current();
		$form_id      = $contact_form ? $contact_form->id() : 0;
		$slot_counts  = $form_id ? SLCF7_DB::get_slot_counts( $form_id ) : array();
		$hide_full    = $tag->has_option( 'hide_full' );
		$slots        = self::parse_slots( $tag );

		$html  = sprintf( '<select %s>', wpcf7_format_atts( $atts ) );
		$html .= sprintf(
			'<option value="">%s</option>',
			esc_html__( '— Select a time slot —', 'scheduling-submission-limits-for-contact-form-7' )
		);

		foreach ( $slots as $slot ) {
			$label    = $slot['label'];
			$capacity = $slot['capacity'];
			$used     = isset( $slot_counts[ $label ] ) ? (int) $slot_counts[ $label ] : 0;
			$is_full  = ( $capacity > 0 && $used >= $capacity );

			if ( $is_full && $hide_full ) {
				continue;
			}

			$display_text = $label;
			if ( $capacity > 0 ) {
				$remaining = max( 0, $capacity - $used );
				if ( $is_full ) {
					/* translators: %s: slot label */
					$display_text = sprintf( __( '%s (Full)', 'scheduling-submission-limits-for-contact-form-7' ), $label );
				} else {
					/* translators: 1: slot label, 2: remaining spots */
					$display_text = sprintf( _n( '%1$s (%2$d spot left)', '%1$s (%2$d spots left)', $remaining, 'scheduling-submission-limits-for-contact-form-7' ), $label, $remaining );
				}
			}

			$html .= sprintf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $label ),
				disabled( $is_full, true, false ),
				esc_html( $display_text )
			);
		}

		$html .= '</select>';

		return sprintf(
			'<span class="wpcf7-form-control-wrap" data-name="%1$s">%2$s%3$s</span>',
			esc_attr( $tag->name ),
			$html,
			$validation_error
		);
	}

	/**
	 * Validates [slcf7_slot] on form submission (required + remaining capacity).
	 *
	 * @param WPCF7_Validation $result Validation result object.
	 * @param WPCF7_FormTag    $tag    Form tag instance.
	 * @return WPCF7_Validation
	 */
	public static function validate_slot( $result, $tag ) {
		$name        = $tag->name;
		$submission  = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
		$posted_data = $submission ? $submission->get_posted_data( $name ) : '';
		if ( is_array( $posted_data ) ) {
			$posted_data = reset( $posted_data );
		}
		$value = is_scalar( $posted_data ) ? sanitize_text_field( (string) $posted_data ) : '';

		if ( $tag->is_required() && '' === $value ) {
			$result->invalidate( $tag, wpcf7_get_message( 'invalid_required' ) );
			return $result;
		}

		if ( '' === $value ) {
			return $result;
		}

		$slots      = self::parse_slots( $tag );
		$found_slot = null;
		foreach ( $slots as $slot ) {
			if ( $slot['label'] === $value ) {
				$found_slot = $slot;
				break;
			}
		}

		if ( null === $found_slot ) {
			$result->invalidate( $tag, __( 'The selected time slot is invalid.', 'scheduling-submission-limits-for-contact-form-7' ) );
			return $result;
		}

		if ( $found_slot['capacity'] > 0 ) {
			$contact_form = WPCF7_ContactForm::get_current();
			$form_id      = $contact_form ? $contact_form->id() : 0;
			$slot_counts  = $form_id ? SLCF7_DB::get_slot_counts( $form_id ) : array();
			$used         = isset( $slot_counts[ $value ] ) ? (int) $slot_counts[ $value ] : 0;

			if ( $used >= $found_slot['capacity'] ) {
				$result->invalidate( $tag, __( 'Sorry, this time slot has just reached its capacity. Please choose another slot.', 'scheduling-submission-limits-for-contact-form-7' ) );
			}
		}

		return $result;
	}

	/**
	 * Registers the CF7 Tag Generator button for [slcf7_slot].
	 */
	public static function register_tag_generator() {
		if ( ! class_exists( 'WPCF7_TagGenerator' ) ) {
			return;
		}

		$tag_generator = WPCF7_TagGenerator::get_instance();
		$options       = class_exists( 'WPCF7_TagGeneratorGenerator' ) ? array( 'version' => '2' ) : array();

		$tag_generator->add(
			'slcf7_slot',
			__( 'time slot', 'scheduling-submission-limits-for-contact-form-7' ),
			array( __CLASS__, 'render_tag_generator' ),
			$options
		);
	}

	/**
	 * Renders the CF7 Tag Generator dialog content.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 * @param array             $options      Tag generator options.
	 */
	public static function render_tag_generator( $contact_form, $options = array() ) {
		if ( class_exists( 'WPCF7_TagGeneratorGenerator' ) ) {
			self::render_tag_generator_v2( $options );
			return;
		}

		$args = wp_parse_args( $options, array() );
		?>
		<div class="control-box">
			<fieldset>
				<legend><?php esc_html_e( 'Generate a form-tag for a capacity-limited time slot selector.', 'scheduling-submission-limits-for-contact-form-7' ); ?></legend>
				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Field type', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label><input type="checkbox" name="required" /> <?php esc_html_e( 'Required field', 'scheduling-submission-limits-for-contact-form-7' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $args['content'] . '-name' ); ?>"><?php esc_html_e( 'Name', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td><input type="text" name="name" class="tg-name oneline" id="<?php echo esc_attr( $args['content'] . '-name' ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $args['content'] . '-values' ); ?>"><?php esc_html_e( 'Time Slots (Label|Capacity)', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<textarea name="values" class="values" id="<?php echo esc_attr( $args['content'] . '-values' ); ?>" rows="4" placeholder="10:00 AM|5&#10;11:00 AM|5&#10;02:00 PM|3"></textarea>
								<p class="description"><?php esc_html_e( 'One slot per line in Label|Capacity format (e.g. 10:00 AM|5). Use 0 or omit |Capacity for unlimited.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Full Slots', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label><input type="checkbox" name="hide_full" class="option" /> <?php esc_html_e( 'Hide full slots instead of disabling them', 'scheduling-submission-limits-for-contact-form-7' ); ?></label>
							</td>
						</tr>
					</tbody>
				</table>
			</fieldset>
		</div>
		<div class="insert-box">
			<input type="text" name="slcf7_slot" class="tag code" readonly="readonly" onfocus="this.select()" />
			<div class="submitbox">
				<input type="button" class="button button-primary insert-tag" value="<?php esc_attr_e( 'Insert Tag', 'scheduling-submission-limits-for-contact-form-7' ); ?>" />
			</div>
		</div>
		<?php
	}

	/**
	 * Renders CF7 6.0+ Tag Generator v2 dialog markup.
	 *
	 * @param array $options Tag generator options.
	 */
	private static function render_tag_generator_v2( $options ) {
		$tgg = new WPCF7_TagGeneratorGenerator( $options['content'] );
		?>
		<header class="description-box">
			<h3><?php esc_html_e( 'Time Slot form-tag generator', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
			<p><?php esc_html_e( 'Generates a form-tag for a capacity-limited time slot selector (e.g. 10:00 AM|5).', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
		</header>
		<div class="control-box">
			<?php
			$tgg->print(
				'field_type',
				array(
					'with_required'  => true,
					'select_options' => array(
						'slcf7_slot' => __( 'Time Slot', 'scheduling-submission-limits-for-contact-form-7' ),
					),
				)
			);
			$tgg->print( 'field_name' );
			?>
			<fieldset>
				<legend id="<?php echo esc_attr( $tgg->ref( 'values-legend' ) ); ?>"><?php esc_html_e( 'Time Slots (Label|Capacity)', 'scheduling-submission-limits-for-contact-form-7' ); ?></legend>
				<textarea data-tag-part="value" rows="4" aria-labelledby="<?php echo esc_attr( $tgg->ref( 'values-legend' ) ); ?>" placeholder="10:00 AM|5&#10;11:00 AM|5&#10;02:00 PM|3"></textarea>
				<p class="description"><?php esc_html_e( 'One slot per line in Label|Capacity format (e.g. 10:00 AM|5).', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Full Slots Behavior', 'scheduling-submission-limits-for-contact-form-7' ); ?></legend>
				<label>
					<input type="checkbox" data-tag-part="option" data-tag-option="hide_full" />
					<?php esc_html_e( 'Hide full slots instead of disabling them', 'scheduling-submission-limits-for-contact-form-7' ); ?>
				</label>
			</fieldset>
		</div>
		<footer class="insert-box">
			<?php
			$tgg->print( 'insert_box_content' );
			$tgg->print( 'mail_tag_tip' );
			?>
		</footer>
		<?php
	}
}
