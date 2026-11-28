<?php

namespace Glovario\Admin;

defined( 'ABSPATH' ) || exit;

final class LocalePicker {
	public static function render( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'id'          => '',
				'name'        => '',
				'label'       => '',
				'selected'    => array(),
				'multiple'    => false,
				'required'    => false,
				'description' => '',
				'group'       => '',
				'role'        => '',
				'max'         => 0,
			)
		);
		$selected = array_values( array_unique( array_filter( array_map( 'sanitize_locale_name', (array) $args['selected'] ) ) ) );
		if ( ! $args['multiple'] ) {
			$selected = array_slice( $selected, 0, 1 );
		}
		$value   = implode( ', ', $selected );
		$list_id = $args['id'] . '-options';
		?>
		<div class="glovario-locale-field">
			<label for="<?php echo esc_attr( $args['id'] . '-search' ); ?>"><?php echo esc_html( $args['label'] ); ?></label>
			<div
				class="glovario-locale-picker"
				data-glovario-locale-picker
				data-multiple="<?php echo $args['multiple'] ? '1' : '0'; ?>"
				data-required="<?php echo $args['required'] ? '1' : '0'; ?>"
				data-group="<?php echo esc_attr( $args['group'] ); ?>"
				data-role="<?php echo esc_attr( $args['role'] ); ?>"
				data-max="<?php echo esc_attr( absint( $args['max'] ) ); ?>"
			>
				<div class="glovario-locale-search-row">
					<input
						id="<?php echo esc_attr( $args['id'] . '-search' ); ?>"
						class="regular-text glovario-locale-search"
						type="search"
						autocomplete="off"
						role="combobox"
						aria-autocomplete="list"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( $list_id ); ?>"
						placeholder="<?php esc_attr_e( 'Search by language, country, or locale code…', 'glovario' ); ?>"
					>
					<button class="button glovario-locale-toggle" type="button" aria-label="<?php esc_attr_e( 'Show locale choices', 'glovario' ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>">⌄</button>
				</div>
				<div id="<?php echo esc_attr( $list_id ); ?>" class="glovario-locale-options" role="listbox"<?php echo $args['multiple'] ? ' aria-multiselectable="true"' : ''; ?> hidden></div>
				<div class="glovario-locale-pills" aria-live="polite"></div>
				<input id="<?php echo esc_attr( $args['id'] ); ?>" type="hidden" name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<p class="description glovario-locale-error" hidden></p>
			</div>
			<?php if ( $args['description'] ) : ?>
				<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
