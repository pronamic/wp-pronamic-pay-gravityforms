<?php
/**
 * Icon choices trait
 *
 * @author    Pronamic <info@pronamic.eu>
 * @copyright 2005-2026 Pronamic
 * @license   GPL-3.0-or-later
 * @package   Pronamic\WordPress\Pay\Extensions\GravityForms
 */

namespace Pronamic\WordPress\Pay\Extensions\GravityForms;

use GFCommon;

/**
 * Icon choices trait
 *
 * Shared frontend rendering of the icon display modes of the payment methods and issuers fields.
 */
trait IconChoicesTrait {
	/**
	 * Check if the choices of this field are displayed as icons.
	 *
	 * @return bool
	 */
	public function is_icons_display_mode() {
		return ! is_admin() && str_starts_with( (string) $this->pronamicPayDisplayMode, 'icons' );
	}

	/**
	 * Returns the HTML tag for the field container.
	 *
	 * A group of radio inputs needs a `fieldset`, so that Gravity Forms prints the field label as `legend`.
	 *
	 * @param array $form Form.
	 * @return string
	 */
	public function get_field_container_tag( $form ) {
		if ( $this->is_icons_display_mode() && ! GFCommon::is_legacy_markup_enabled( $form ) ) {
			return 'fieldset';
		}

		return parent::get_field_container_tag( $form );
	}

	/**
	 * Render icon choices.
	 *
	 * @param array       $form     Form.
	 * @param array       $choices  Choices.
	 * @param string|null $selected Value of the selected choice.
	 * @param callable    $get_icon Function that returns the icon URL of a choice, or null.
	 * @return string
	 */
	private function render_icon_choices( $form, $choices, $selected, $get_icon ) {
		$is_legacy = GFCommon::is_legacy_markup_enabled( $form );

		$list_tag = $is_legacy ? 'ul' : 'div';
		$item_tag = $is_legacy ? 'li' : 'div';

		// The `aria-describedby` attribute refers to the description and validation message of the field.
		$describedby = $this->get_aria_describedby();

		$items = '';

		foreach ( $choices as $choice ) {
			$icon_url = $get_icon( $choice );

			// The name is always available as text, so the image is decorative.
			$image = null === $icon_url ? '' : \sprintf( '<img src="%s" alt="" />', \esc_url( $icon_url ) );

			$items .= \sprintf(
				'<%1$s class="gchoice gchoice_%2$s"><input class="gfield-choice-input" type="radio" id="choice_%2$s" name="input_%3$s" value="%4$s" %5$s %6$s /> <label for="choice_%2$s" class="gform-field-label gform-field-label--type-inline">%7$s<span>%8$s</span></label></%1$s>',
				$item_tag,
				\esc_attr( $this->formId . '_' . $this->id . '_' . $choice['value'] ),
				\esc_attr( $this->id ),
				\esc_attr( $choice['value'] ),
				\checked( null !== $selected && (string) $choice['value'] === $selected, true, false ),
				$describedby,
				$image,
				\esc_html( $choice['text'] )
			);

			$describedby = '';
		}

		return \sprintf(
			'<div class="ginput_container ginput_container_radio gfield_trigger_change"><%1$s class="gfield_radio input_%2$s pronamic-pay-%3$s">%4$s</%1$s></div>',
			$list_tag,
			\esc_attr( $this->formId . '_' . $this->id ),
			\esc_attr( $this->pronamicPayDisplayMode ),
			$items
		);
	}
}
