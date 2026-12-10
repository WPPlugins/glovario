<?php

namespace Glovario\Admin;

use Glovario\ImportExport\JsonTransferService;

defined( 'ABSPATH' ) || exit;

final class TransferAdmin {
	const MAX_FILE_SIZE = 5 * MB_IN_BYTES;

	private $transfer;
	private $hook;

	public function __construct( JsonTransferService $transfer ) {
		$this->transfer = $transfer;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_glovario_export', array( $this, 'export' ) );
		add_action( 'admin_post_glovario_import', array( $this, 'import' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page( 'glovario', __( 'Import / Export', 'glovario' ), __( 'Import / Export', 'glovario' ), 'manage_options', 'glovario-tools', array( $this, 'page' ) );
	}

	public function assets( $hook ) {
		if ( $this->hook === $hook ) {
			$style = 'assets/admin.css';
			wp_enqueue_style( 'glovario-admin', GLOVARIO_URL . $style, array(), GLOVARIO_VERSION . '-' . filemtime( GLOVARIO_PATH . $style ) );
		}
	}

	public function page() {
		$this->guard();
		$formats = $this->formats();
		?>
		<div class="wrap glovario-wrap"><?php $this->notice(); ?><h1><?php esc_html_e( 'Import / Export', 'glovario' ); ?></h1>
		<section class="glovario-migration-panel glovario-transfer-migration">
			<h2><?php esc_html_e( 'Import from another plugin', 'glovario' ); ?></h2>
			<p><?php esc_html_e( 'Already using another plugin for variables or snippets? Import compatible values into Glovario without an export file. You can also preview and replace their references in posts and pages.', 'glovario' ); ?></p>
			<a class="button button-secondary" href="<?php echo esc_url( MigrationAdmin::url() ); ?>"><?php esc_html_e( 'Open the Migration Assistant', 'glovario' ); ?></a>
		</section>
		<h2><?php esc_html_e( 'Export', 'glovario' ); ?></h2>
		<p><?php esc_html_e( 'Download variables and conditional rules. Database IDs are not exported.', 'glovario' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="glovario_export"><?php wp_nonce_field( 'glovario_export' ); ?>
			<fieldset><legend><strong><?php esc_html_e( 'File format', 'glovario' ); ?></strong></legend>
			<?php foreach ( $formats as $key => $format ) : ?>
				<label class="glovario-checkbox"><input type="radio" name="format" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'json', $key ); ?>> <?php echo esc_html( $format['label'] ); ?></label>
			<?php endforeach; ?>
			</fieldset>
			<?php submit_button( __( 'Download export', 'glovario' ), 'secondary', 'submit', false ); ?>
		</form>
		<h2><?php esc_html_e( 'Import', 'glovario' ); ?></h2>
		<p><?php esc_html_e( 'Imports are fully validated before any variables or rule records are written.', 'glovario' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="glovario_import"><?php wp_nonce_field( 'glovario_import' ); ?>
			<p><label for="glovario-import-file"><?php esc_html_e( 'Export file', 'glovario' ); ?></label><br><input id="glovario-import-file" type="file" name="import_file" accept="<?php echo esc_attr( implode( ',', array_column( $formats, 'accept' ) ) ); ?>" required></p>
			<p><label for="glovario-strategy"><?php esc_html_e( 'Existing variables', 'glovario' ); ?></label> <select id="glovario-strategy" name="strategy"><option value="skip"><?php esc_html_e( 'Skip existing', 'glovario' ); ?></option><option value="overwrite"><?php esc_html_e( 'Overwrite existing', 'glovario' ); ?></option></select></p>
			<p><label><input type="checkbox" name="dry_run" value="1" checked> <?php esc_html_e( 'Preview only (do not write changes)', 'glovario' ); ?></label></p>
			<?php submit_button( __( 'Validate import', 'glovario' ), 'primary', 'submit', false ); ?>
		</form>
		</div>
		<?php
	}

	public function export() {
		$this->guard();
		check_admin_referer( 'glovario_export' );
		$formats = $this->formats();
		$format  = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'json';
		if ( ! isset( $formats[ $format ] ) ) {
			$this->redirect( __( 'Select a supported export format.', 'glovario' ), 'error' );
		}
		$file = $this->service()->export_file( $format );
		if ( is_wp_error( $file ) ) {
			$this->redirect( $file->get_error_message(), 'error' );
		}
		$filename = 'glovario-' . gmdate( 'Y-m-d' ) . '.' . $file['extension'];
		nocache_headers();
		header( 'Content-Type: ' . $file['mime'] );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $file['content'] ) );
		echo $file['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated download response.
		exit;
	}

	public function import() {
		$this->guard();
		check_admin_referer( 'glovario_import' );
		$file = isset( $_FILES['import_file'] ) && is_array( $_FILES['import_file'] ) ? $_FILES['import_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload metadata is validated before use.
		if ( empty( $file['tmp_name'] ) || ! isset( $file['size'], $file['name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || (int) $file['size'] > self::MAX_FILE_SIZE ) {
			$this->redirect( __( 'Upload a supported export file no larger than 5 MB.', 'glovario' ), 'error' );
		}
		$format  = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
		$formats = $this->formats();
		if ( ! isset( $formats[ $format ] ) ) {
			$this->redirect( __( 'Upload a supported export file.', 'glovario' ), 'error' );
		}
		$content = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated uploaded temporary file.
		if ( false === $content ) {
			$this->redirect( __( 'The uploaded file could not be read.', 'glovario' ), 'error' );
		}
		$strategy = isset( $_POST['strategy'] ) && 'overwrite' === $_POST['strategy'] ? 'overwrite' : 'skip';
		$dry_run  = isset( $_POST['dry_run'] );
		$result   = $this->service()->import_file( $content, $format, $strategy, $dry_run );
		if ( is_wp_error( $result ) ) {
			$this->redirect( $result->get_error_message(), 'error' );
		}
		/* translators: 1: import mode, 2: created count, 3: updated count, 4: skipped count. */
		$message = sprintf( __( 'Import %1$s: %2$d create, %3$d update, %4$d skip.', 'glovario' ), $dry_run ? __( 'preview', 'glovario' ) : __( 'complete', 'glovario' ), $result['created'], $result['updated'], $result['skipped'] );
		if ( ! empty( $result['images_missing'] ) ) {
			/* translators: %s: comma-separated variable keys. */
			$message .= ' ' . sprintf( __( 'Choose the image again for: %s (the picture is not in this site\'s Media Library).', 'glovario' ), implode( ', ', $result['images_missing'] ) );
		}
		if ( ! empty( $result['rules'] ) ) {
			if ( $dry_run ) {
				/* translators: %d: number of alternative values (rules) in an import preview. */
				$message .= ' ' . sprintf( _n( '%d alternative value would be imported.', '%d alternative values would be imported.', $result['rules'], 'glovario' ), $result['rules'] );
			} else {
				/* translators: %d: number of imported alternative values (rules). */
				$message .= ' ' . sprintf( _n( '%d alternative value was imported.', '%d alternative values were imported.', $result['rules'], 'glovario' ), $result['rules'] );
			}
		}
		$this->redirect( $message );
	}

	private function service() {
		return apply_filters( 'glovario_transfer_service', $this->transfer );
	}

	private function formats() {
		return apply_filters(
			'glovario_transfer_formats',
			array(
				'json' => array(
					'label'  => __( 'JSON', 'glovario' ),
					'accept' => 'application/json,.json',
				),
			)
		);
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Site Variables.', 'glovario' ), 403 );
		}
	}

	private function redirect( $message, $type = 'success' ) {
		set_transient(
			'glovario_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=glovario-tools' ) );
		exit;
	}

	private function notice() {
		$key    = 'glovario_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}
	}
}
