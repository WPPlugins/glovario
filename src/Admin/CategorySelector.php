<?php

namespace Glovario\Admin;

defined( 'ABSPATH' ) || exit;

final class CategorySelector {
	public static function render( $variable, $categories, $return_url ) {
		$field_id = 'glovario-inline-category-' . absint( $variable['id'] );
		?>
		<form class="glovario-inline-category-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="glovario_assign_variable_category">
			<input type="hidden" name="variable_id" value="<?php echo esc_attr( $variable['id'] ); ?>">
			<input type="hidden" name="return_to" value="<?php echo esc_url( $return_url ); ?>">
			<?php wp_nonce_field( 'glovario_assign_variable_category_' . $variable['id'] ); ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( sprintf( /* translators: %s: variable label. */ __( 'Category for %s', 'glovario' ), $variable['label'] ) ); ?></label>
			<select class="glovario-inline-category-select" id="<?php echo esc_attr( $field_id ); ?>" name="category_id">
				<option value="0" <?php selected( empty( $variable['category_id'] ) ); ?>><?php esc_html_e( 'Uncategorized', 'glovario' ); ?></option>
				<?php foreach ( $categories as $category ) : ?>
					<option value="<?php echo esc_attr( $category['id'] ); ?>" <?php selected( (int) ( $variable['category_id'] ?? 0 ), (int) $category['id'] ); ?>><?php echo esc_html( $category['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</form>
		<?php
	}
}
