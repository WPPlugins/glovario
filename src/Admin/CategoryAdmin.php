<?php

namespace Glovario\Admin;

use Glovario\Repository\CategoryRepository;

defined( 'ABSPATH' ) || exit;

final class CategoryAdmin {
	private $categories;

	public function __construct( CategoryRepository $categories ) {
		$this->categories = $categories;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 15 );
		add_action( 'admin_post_glovario_save_category', array( $this, 'save' ) );
		add_action( 'admin_post_glovario_delete_category', array( $this, 'delete' ) );
	}

	public function menu() {
		add_submenu_page(
			'glovario',
			__( 'Variable Categories', 'glovario' ),
			__( 'Categories', 'glovario' ),
			'manage_options',
			'glovario-categories',
			array( $this, 'page' )
		);
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$editing = isset( $_GET['category_id'] ) ? $this->categories->find( absint( $_GET['category_id'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
		?>
		<div class="wrap glovario-wrap">
			<?php $this->notice(); ?>
			<h1><?php esc_html_e( 'Variable Categories', 'glovario' ); ?></h1>
			<p><?php esc_html_e( 'Use optional categories to organize variables. Deleting a category leaves every variable intact and moves it to Uncategorized.', 'glovario' ); ?></p>
			<div class="glovario-category-layout">
				<section>
					<h2><?php echo $editing ? esc_html__( 'Edit category', 'glovario' ) : esc_html__( 'Add category', 'glovario' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="glovario_save_category">
						<input type="hidden" name="category_id" value="<?php echo esc_attr( $editing['id'] ?? 0 ); ?>">
						<?php wp_nonce_field( 'glovario_save_category' ); ?>
						<table class="form-table" role="presentation"><tbody>
							<tr><th scope="row"><label for="glovario-category-name"><?php esc_html_e( 'Name', 'glovario' ); ?></label></th><td><input class="regular-text" id="glovario-category-name" name="name" type="text" maxlength="191" required value="<?php echo esc_attr( $editing['name'] ?? '' ); ?>"></td></tr>
							<?php
							if ( $editing ) :
								?>
								<tr><th scope="row"><?php esc_html_e( 'Stable identifier', 'glovario' ); ?></th><td><code><?php echo esc_html( $editing['slug'] ); ?></code><p class="description"><?php esc_html_e( 'The identifier remains stable when the category is renamed.', 'glovario' ); ?></p></td></tr><?php endif; ?>
							<tr><th scope="row"><label for="glovario-category-description"><?php esc_html_e( 'Description', 'glovario' ); ?></label></th><td><textarea class="large-text" id="glovario-category-description" name="description" rows="4"><?php echo esc_textarea( $editing['description'] ?? '' ); ?></textarea></td></tr>
						</tbody></table>
						<p class="submit glovario-form-actions">
							<?php submit_button( $editing ? __( 'Update category', 'glovario' ) : __( 'Add category', 'glovario' ), 'primary', 'submit', false ); ?>
							<?php if ( $editing ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario-categories' ) ); ?>"><?php esc_html_e( 'Cancel', 'glovario' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				</section>
				<section>
					<h2><?php esc_html_e( 'Existing categories', 'glovario' ); ?></h2>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Name', 'glovario' ); ?></th><th><?php esc_html_e( 'Identifier', 'glovario' ); ?></th><th><?php esc_html_e( 'Description', 'glovario' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'glovario' ); ?></span></th></tr></thead><tbody>
					<?php $categories = $this->categories->all(); ?>
					<?php
					if ( ! $categories ) :
						?>
						<tr><td colspan="4"><?php esc_html_e( 'No categories yet.', 'glovario' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $categories as $category ) : ?>
						<tr><td><strong><?php echo esc_html( $category['name'] ); ?></strong></td><td><code><?php echo esc_html( $category['slug'] ); ?></code></td><td><?php echo esc_html( $category['description'] ); ?></td><td class="glovario-actions"><a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'page' => 'glovario-categories',
									'category_id' => $category['id'],
								),
								admin_url( 'admin.php' )
							)
						);
						?>
										"><?php esc_html_e( 'Edit', 'glovario' ); ?></a> <form class="glovario-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="glovario_delete_category"><input type="hidden" name="category_id" value="<?php echo esc_attr( $category['id'] ); ?>"><?php wp_nonce_field( 'glovario_delete_category_' . $category['id'] ); ?><button type="submit" class="button-link-delete glovario-confirm-delete" data-confirm="<?php esc_attr_e( 'Delete this category? Its variables are kept and become uncategorized.', 'glovario' ); ?>"><?php esc_html_e( 'Delete', 'glovario' ); ?></button></form></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				</section>
			</div>
		</div>
		<?php
	}

	public function save() {
		$this->guard();
		check_admin_referer( 'glovario_save_category' );
		$id          = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$name        = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$result      = $id ? $this->categories->update( $id, compact( 'name', 'description' ) ) : $this->categories->insert( compact( 'name', 'description' ) );
		if ( is_wp_error( $result ) ) {
			$this->redirect( $result->get_error_message(), 'error', $id );
		}
		$this->redirect( $id ? __( 'Category updated.', 'glovario' ) : __( 'Category created.', 'glovario' ) );
	}

	public function delete() {
		$this->guard();
		$id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		check_admin_referer( 'glovario_delete_category_' . $id );
		if ( ! $id || ! $this->categories->delete( $id ) ) {
			$this->redirect( __( 'The category could not be deleted.', 'glovario' ), 'error' );
		}
		$this->redirect( __( 'Category deleted. Its variables are now uncategorized.', 'glovario' ) );
	}

	/**
	 * Capability check shared by the form handlers; each handler verifies its own nonce.
	 */
	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage variable categories.', 'glovario' ), 403 );
		}
	}

	private function notice() {
		$key    = 'glovario_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}
	}

	private function redirect( $message, $type = 'success', $id = 0 ) {
		set_transient(
			'glovario_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type' => $type,
			),
			60
		);
		$url = admin_url( 'admin.php?page=glovario-categories' );
		if ( $id ) {
			$url = add_query_arg( 'category_id', $id, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
