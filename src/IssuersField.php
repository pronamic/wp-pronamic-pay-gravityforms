<?php
/**
 * Issuers field
 *
 * @author    Pronamic <info@pronamic.eu>
 * @copyright 2005-2026 Pronamic
 * @license   GPL-3.0-or-later
 * @package   Pronamic\WordPress\Pay\Extensions\GravityForms
 */

namespace Pronamic\WordPress\Pay\Extensions\GravityForms;

use GF_Field_Select;
use Pronamic\IDealIssuers\IDealIssuerCode;
use Pronamic\IDealIssuers\IDealIssuerService;
use Pronamic\WordPress\Pay\Core\PaymentMethods;
use Pronamic\WordPress\Pay\Fields\IDealIssuerSelectField;
use Pronamic\WordPress\Pay\Fields\SelectFieldOption;
use Pronamic\WordPress\Pay\Plugin;

/**
 * Title: WordPress pay extension Gravity Forms issuers field
 *
 * @version 2.1.10
 * @since   1.4.7
 *
 * @property int   $pronamicPayConfigId Added by admin.js.
 * @property int   $formId              https://github.com/wp-premium/gravityforms/blob/2.3.2/includes/fields/class-gf-field.php#L1044
 * @property array $choices             https://github.com/wp-premium/gravityforms/search?q=%22%24this-%3Echoices%22
 */
class IssuersField extends GF_Field_Select {
	use IconChoicesTrait;

	/**
	 * Type
	 *
	 * @var string
	 */
	const TYPE = Fields::ISSUERS_FIELD_TYPE;

	/**
	 * Type
	 *
	 * @var string
	 */
	public $type = Fields::ISSUERS_FIELD_TYPE;

	/**
	 * Constructs and initializes issuers field.
	 *
	 * @param array $properties Properties.
	 */
	public function __construct( $properties = [] ) {
		parent::__construct( $properties );

		// Actions.
		if ( ! has_action( 'gform_editor_js_set_default_values', [ self::class, 'editor_js_set_default_values' ] ) ) {
			add_action( 'gform_editor_js_set_default_values', [ self::class, 'editor_js_set_default_values' ] );
		}

		if (
			! isset( $this->formId )
				&&
			wp_doing_ajax()
				&&
			filter_has_var( INPUT_POST, 'form_id' )
				&&
			'rg_add_field' === filter_input( INPUT_POST, 'action' )
				&&
			str_contains( filter_input( INPUT_POST, 'field' ), self::TYPE )
		) {
			$this->formId = filter_input( INPUT_POST, 'form_id', FILTER_SANITIZE_NUMBER_INT );
		}

		// Choices.
		/*
		 * The instance registered as field type is constructed without properties on
		 * `plugins_loaded`, it has no choices of its own. Loading the feeds at that
		 * moment would load translations before `init`.
		 *
		 * @link https://github.com/pronamic/wp-pronamic-pay-gravityforms/issues/76
		 */
		if ( [] !== $properties && isset( $this->formId ) ) {
			$this->set_choices( $this->formId );
		}

		// Set default display mode.
		$this->pronamicPayDisplayMode ??= 'select';

		// Add display mode CSS classes.
		if ( ! str_contains( $this->cssClass, 'pronamic_pay_display_icons' ) && str_starts_with( $this->pronamicPayDisplayMode, 'icons' ) ) {
			$this->cssClass .= ' pronamic_pay_display_icons';
		}
	}

	/**
	 * Get form editor field settings for this field.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/2.0.3/includes/fields/class-gf-field-select.php#L16-L35
	 * @link https://github.com/wp-premium/gravityforms/blob/2.0.3/includes/fields/class-gf-field.php#L144-L151
	 * @return array
	 */
	public function get_form_editor_field_settings() {
		return [
			'conditional_logic_field_setting',
			'error_message_setting',
			'enable_enhanced_ui_setting',
			'label_setting',
			'label_placement_setting',
			'admin_label_setting',
			'size_setting',
			'placeholder_setting',
			'description_setting',
			'css_class_setting',
			'rules_setting',
			'pronamic_pay_config_field_setting',
			'pronamic_pay_display_field_setting',
		];
	}

	/**
	 * Returns the field's form editor icon.
	 *
	 * This could be an icon url or a gform-icon class.
	 *
	 * @link https://github.com/pronamic/gravityforms/blob/2.7.3/includes/fields/class-gf-field-address.php#L51-L62
	 * @return string
	 */
	public function get_form_editor_field_icon() {
		return 'gform-icon--quiz';
	}

	/**
	 * Set the issuer choices for this issuers field.
	 *
	 * @param int $form_id Gravity Forms form ID.
	 */
	private function set_choices( $form_id ) {
		$this->choices = [];

		// Prevent HTTP requests in forms list.
		if ( \doing_filter( 'gform_form_actions' ) ) {
			return;
		}

		$options = $this->get_ideal_issuer_select_field_options();

		if ( null === $options ) {
			/*
			 * When an issuers field is marked as required and there are no choices,
			 * validation of the form submission will fail. However, a hosted payment
			 * page of the payment gateway might still be able to process the payment.
			 * Therefore, we fall back to a static list of iDEAL issuers in these cases.
			 *
			 * @link https://github.com/pronamic/wp-pronamic-pay-gravityforms/issues/47
			 */
			$ideal_issuer_service = new IDealIssuerService();

			$issuers = $ideal_issuer_service->get_issuers();

			$options = [];

			foreach ( $issuers as $issuer ) {
				$options[] = new SelectFieldOption( $issuer->code, $issuer->name );
			}
		}

		foreach ( $options as $option ) {
			/**
			 * Gravity Forms automatically fills an empty value with the label.
			 * For a first empty choice option, Gravity Forms works with a
			 * `placeholder` property.
			 *
			 * @link https://github.com/pronamic/wp-pronamic-pay-gravityforms/issues/19
			 */
			if ( '' === $option->value ) {
				$this->placeholder = $option->label;

				continue;
			}

			$this->choices[] = [
				'value' => $option->value,
				'text'  => $option->label,
			];
		}
	}

	/**
	 * Get the iDEAL issuer select field options from gateway for this field.
	 *
	 * @return SelectFieldOption[]|null
	 */
	private function get_ideal_issuer_select_field_options() {
		$config_ids = null;

		if ( isset( $this->pronamicPayConfigId ) && ! empty( $this->pronamicPayConfigId ) ) {
			$config_ids = [
				$this->pronamicPayConfigId,
			];
		}

		if ( null === $config_ids ) {
			$feeds = \array_filter(
				FeedsDB::get_feeds_by_form_id( $this->formId ),
				fn( $feed ) =>
				// Check if feed is active.
				'0' !== \get_post_meta( $feed->id, '_pronamic_pay_gf_feed_active', true )
			);

			$config_ids = \wp_list_pluck( $feeds, 'config_id' );
		}

		foreach ( $config_ids as $config_id ) {
			$gateway = Plugin::get_gateway( $config_id );

			if ( null === $gateway ) {
				continue;
			}

			$issuer_field = $gateway->first_payment_method_field( PaymentMethods::IDEAL, IDealIssuerSelectField::class );

			if ( null === $issuer_field ) {
				continue;
			}

			/**
			 * Exceptions can occur when requesting iDEAL issuer field options,
			 * but we'll just move on to the next feed/gateway.
			 *
			 * @link https://github.com/pronamic/wp-pronamic-pay-gravityforms/issues/10
			 */
			try {
				/**
				 * Gravity Forms has no support for <optgroup>  elements.
				 *
				 * @link https://github.com/pronamic/wp-pronamic-pay/issues/154#issuecomment-1183309350
				 */
				$options = $issuer_field->get_flat_options();
			} catch ( \Exception ) {
				continue;
			}

			return $options;
		}

		return null;
	}

	/**
	 * Get iDEAL issuer code from label.
	 *
	 * @param string $label Label.
	 * @return string|null
	 */
	private function get_ideal_issuer_code_from_label( $label ) {
		$label = \strtolower( $label );

		$map = [
			'abn'       => IDealIssuerCode::ABNANL2A,
			'asn'       => IDealIssuerCode::ASNBNL21,
			'bunq'      => IDealIssuerCode::BUNQNL2A,
			'ing'       => IDealIssuerCode::INGBNL2A,
			'knab'      => IDealIssuerCode::KNABNL2H,
			'n26'       => IDealIssuerCode::NTSBDEB1,
			'nationale' => IDealIssuerCode::NNBANL2G,
			'nn'        => IDealIssuerCode::NNBANL2G,
			'rabobank'  => IDealIssuerCode::RABONL2U,
			'regio'     => IDealIssuerCode::RBRBNL21,
			'revolut'   => IDealIssuerCode::REVOLT21,
			'sns'       => IDealIssuerCode::SNSBNL2A,
			'triodos'   => IDealIssuerCode::TRIONL2U,
			'lanschot'  => IDealIssuerCode::FVLBNL22,
			'yoursafe'  => IDealIssuerCode::BITSNL2A,
		];

		foreach ( $map as $needle => $ideal_issuer_code ) {
			if ( \str_contains( $label, $needle ) ) {
				return $ideal_issuer_code;
			}
		}

		return null;
	}

	/**
	 * Get the field input.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/2.0.3/includes/fields/class-gf-field-select.php#L41-L60
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/2.0.3/includes/fields/class-gf-field.php#L182-L193
	 * @link https://github.com/wp-premium/gravityforms/blob/2.3.2/includes/fields/class-gf-field.php#L228-L239
	 *
	 * @param array        $form  The Form Object currently being processed.
	 * @param string|array $value The field value. From default/dynamic population, $_POST, or a resumed incomplete submission.
	 * @param null|array   $entry Null or the Entry Object currently being edited.
	 *
	 * @return string
	 */
	public function get_field_input( $form, $value = '', $entry = null ) {
		// Error handling.
		if ( is_wp_error( $this->error ) ) {
			return $this->error->get_error_message();
		}

		// Input.
		$input = parent::get_field_input( $form, $value, $entry );

		if ( $this->is_icons_display_mode() ) {
			// Ignore choices without value.
			$choices = \array_filter( $this->choices, fn( $choice ) => ! empty( $choice['value'] ) );

			$selected = \is_scalar( $value ) && '' !== (string) $value ? (string) $value : null;

			$input = $this->render_icon_choices( $form, $choices, $selected, $this->get_choice_icon_url( ... ) );
		}

		if ( is_admin() ) {
			$feeds = FeedsDB::get_feeds_by_form_id( $form['id'] );

			$new_feed_url = Admin::get_new_feed_url( $form['id'] );

			if ( empty( $feeds ) ) {
				$link = sprintf(
					'<a class="ideal-edit-link" href="%s" target="_blank">%s</a>',
					esc_url( $new_feed_url ),
					__( 'New Payment Feed', 'pronamic-pay-gravity-forms' )
				);

				$input = $link . $input;
			}

			$options = $this->get_ideal_issuer_select_field_options();

			if ( ! empty( $feeds ) && null === $options ) {
				// If there are feeds but no gateway issuer options, it's very likely this field is not supported by the gateway.
				$error = sprintf(
					'<p class="pronamic-pay-error"><strong>%s</strong><br><em>%s</em></p>',
					__( 'This field is not supported by your payment gateway.', 'pronamic-pay-gravity-forms' ),
					sprintf(
						/* translators: %s: new feed URL */
						__( 'Please remove it from this form or <a href="%s" target="_blank">add a supported payment gateway</a>.', 'pronamic-pay-gravity-forms' ),
						esc_url( $new_feed_url )
					)
				);

				$input = $error . $input;
			}
		}

		return $input;
	}

	/**
	 * Get choice icon URL.
	 *
	 * @param array $choice Choice.
	 * @return string|null
	 */
	private function get_choice_icon_url( $choice ) {
		$ideal_issuer_code = $this->get_ideal_issuer_code_from_label( $choice['text'] );

		if ( null === $ideal_issuer_code ) {
			return null;
		}

		$ideal_issuers = ( new IDealIssuerService() )->get_issuers();

		$image_variation = 'icons-125' === $this->pronamicPayDisplayMode ? '640x360.svg' : 'icon-512x512.svg';

		$image_path = $ideal_issuers->items[ $ideal_issuer_code->value ]->images[ $image_variation ] ?? null;

		if ( null === $image_path || ! \file_exists( $image_path ) ) {
			return null;
		}

		return \plugins_url( \basename( $image_path ), $image_path );
	}

	/**
	 * Get form editor field title.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/1.9.19/includes/fields/class-gf-field.php#L106-L113
	 * @link https://github.com/wp-premium/gravityforms/blob/1.9.19/includes/fields/class-gf-field-select.php#L12-L14
	 * @return string
	 */
	public function get_form_editor_field_title() {
		return esc_attr__( 'Issuer', 'pronamic-pay-gravity-forms' );
	}

	/**
	 * Get form editor button.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/1.9.19/includes/fields/class-gf-field.php#L115-L129
	 * @return array
	 */
	public function get_form_editor_button() {
		return [
			'group' => 'pronamic_pay_fields',
			'text'  => __( 'Issuer', 'pronamic-pay-gravity-forms' ),
		];
	}

	/**
	 * Add button.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/1.9.19/form_detail.php#L2353-L2368
	 * @link https://github.com/wp-premium/gravityforms/blob/1.9.19/includes/fields/class-gf-field.php#L617-L652
	 *
	 * @param array $field_groups Field groups.
	 *
	 * @return array
	 */
	public function add_button( $field_groups ) {
		// We have to make sure the custom pay field group is added, otherwise the button won't be added.
		$field_groups = Fields::add_pay_field_group( $field_groups );

		return parent::add_button( $field_groups );
	}

	/**
	 * Editor JavaScript default field values.
	 *
	 * @link https://github.com/wp-premium/gravityforms/blob/2.0.3/js.php#L587-L599
	 */
	public static function editor_js_set_default_values() {
		$label = __( 'Choose a bank for iDEAL payment', 'pronamic-pay-gravity-forms' );

		?>
		case '<?php echo esc_js( self::TYPE ); ?>' :
		if ( ! field.label ) {
		field.label = '<?php echo esc_js( $label ); ?>';
		}

		break;
		<?php
	}
}
