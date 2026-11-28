<?php

namespace Glovario\Admin;

use Glovario\Domain\TypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Media Library picker for Image variables: a hidden attachment ID, a
 * thumbnail preview, and Choose/Remove buttons driven by assets/admin.js.
 */
final class ImageField {
	/**
	 * Print the picker.
	 *
	 * @param string $name     Field name.
	 * @param string $id       Field ID.
	 * @param string $value    Attachment ID or an empty string.
	 * @param bool   $disabled Whether the field starts disabled (hidden behind another type).
	 */
	public static function render( $name, $id, $value, $disabled = false ) {
		$image = TypeRegistry::is_image( $value );
		$alt   = $image ? trim( (string) get_post_meta( absint( $value ), '_wp_attachment_image_alt', true ) ) : '';
		// Empty for users who cannot edit the attachment (for example clients on the value editor).
		$edit = $image ? (string) get_edit_post_link( absint( $value ), 'url' ) : '';
		?>
		<div class="glovario-image-field" data-glovario-image-field>
			<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $image ? absint( $value ) : '' ); ?>" <?php disabled( $disabled ); ?>>
			<div class="glovario-image-field__preview"><?php echo $image ? wp_get_attachment_image( absint( $value ), 'thumbnail' ) : ''; ?></div>
			<button type="button" class="button glovario-image-choose"><?php echo $image ? esc_html__( 'Change image', 'glovario' ) : esc_html__( 'Choose image', 'glovario' ); ?></button>
			<button type="button" class="button-link glovario-image-remove"<?php echo $image ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove image', 'glovario' ); ?></button>
			<?php // Titles, menus, and Insert variable show the alternative text, so it is shown here too. ?>
			<p class="glovario-image-field__alt"<?php echo $image ? '' : ' hidden'; ?>>
				<span class="glovario-image-field__alt-text">
				<?php
				if ( '' !== $alt ) {
					/* translators: %s: alternative text of the chosen image. */
					echo esc_html( sprintf( __( 'Alt text: %s', 'glovario' ), $alt ) );
				} else {
					esc_html_e( 'No alt text.', 'glovario' );
				}
				?>
				</span>
				<a class="glovario-image-field__alt-edit" href="<?php echo esc_url( $edit ); ?>" target="_blank" rel="noopener"<?php echo '' === $edit ? ' hidden' : ''; ?>><?php esc_html_e( 'Edit in the Media Library', 'glovario' ); ?></a>
			</p>
		</div>
		<?php
	}
}
