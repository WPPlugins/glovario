<?php

namespace Glovario\Admin;

use Glovario\Migration\ContentConversionService;
use Glovario\Repository\VariableRepository;

defined( 'ABSPATH' ) || exit;

final class ContentConversionAdmin {
	private $variables;
	private $conversion;
	private $hook;

	public function __construct( VariableRepository $variables, ContentConversionService $conversion ) {
		$this->variables  = $variables;
		$this->conversion = $conversion;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 16 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_glovario_convert_content', array( $this, 'apply' ) );
		add_action( 'glovario_admin_variable_row_actions', array( $this, 'row_action' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page( 'glovario', __( 'Find Matching Content', 'glovario' ), __( 'Content Conversion', 'glovario' ), 'manage_options', 'glovario-content-conversion', array( $this, 'page' ) );
	}

	public function assets( $hook ) {
		if ( $this->hook !== $hook ) {
			return;
		}
		$css_modified = filemtime( GLOVARIO_PATH . 'assets/admin.css' );
		$js_modified  = filemtime( GLOVARIO_PATH . 'assets/admin.js' );
		wp_enqueue_style( 'glovario-admin', GLOVARIO_URL . 'assets/admin.css', array(), GLOVARIO_VERSION . ( $css_modified ? '-' . $css_modified : '' ) );
		wp_enqueue_script( 'glovario-admin', GLOVARIO_URL . 'assets/admin.js', array(), GLOVARIO_VERSION . ( $js_modified ? '-' . $js_modified : '' ), true );
	}

	public function row_action( $variable ) {
		// Images are attachment IDs, not text that appears in content.
		if ( 'image' === ( $variable['type'] ?? '' ) ) {
			return;
		}
		echo '<a href="' . esc_url( $this->url( $variable['id'] ) ) . '">' . esc_html__( 'Find matching content', 'glovario' ) . '</a> ';
	}

	public function page() {
		$this->guard();
		$variable_id = isset( $_GET['variable_id'] ) ? absint( $_GET['variable_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
		$variable    = $variable_id ? $this->variables->find( $variable_id ) : null;
		?>
		<div class="wrap glovario-wrap"><h1><?php esc_html_e( 'Find Matching Content', 'glovario' ); ?></h1>
		<p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'Find exact copies of a variable’s current value in standard WordPress content, review every supported match, and selectively convert it to the canonical Glovario token.', 'glovario' ); ?></p>
		<?php $this->report(); ?>
		<?php if ( ! $variable ) : ?>
			<?php $this->variable_picker(); ?>
		<?php elseif ( '' === (string) $variable['value'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This variable has an empty value, so there is no exact text to discover.', 'glovario' ); ?></p></div>
		<?php else : ?>
			<?php $this->results( $variable ); ?>
		<?php endif; ?>
		</div>
		<?php
	}

	public function apply() {
		$this->guard();
		$variable_id = isset( $_POST['variable_id'] ) ? absint( $_POST['variable_id'] ) : 0;
		check_admin_referer( 'glovario_convert_content_' . $variable_id );
		$variable = $variable_id ? $this->variables->find( $variable_id ) : null;
		if ( ! $variable ) {
			wp_die( esc_html__( 'Variable not found.', 'glovario' ), 404 );
		}
		$submitted_hash = isset( $_POST['value_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['value_hash'] ) ) : '';
		if ( ! hash_equals( hash( 'sha256', (string) $variable['value'] ), $submitted_hash ) ) {
			$this->store_report(
				array(
					'succeeded' => 0,
					'failed'    => 1,
					'replacements' => 0,
					'items'     => array(
						array(
							'id'      => 0,
							'title'   => __( 'Conversion not started', 'glovario' ),
							'success' => false,
							'message' => __( 'The variable value changed after the preview. Review the new matches before applying.', 'glovario' ),
						),
					),
				)
			);
			$this->redirect( $variable_id );
		}
		if ( empty( $_POST['confirm_conversion'] ) ) {
			wp_die( esc_html__( 'Confirm the reviewed conversion before applying it.', 'glovario' ), 400 );
		}
		$post_ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_slice( array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ), 0, 500 ) : array();
		if ( ! $post_ids ) {
			wp_die( esc_html__( 'Select at least one content item to convert.', 'glovario' ), 400 );
		}
		$this->store_report( $this->conversion->convert( $variable, $post_ids ) );
		$this->redirect( $variable_id );
	}

	private function variable_picker() {
		$variables = $this->variables->all( array( 'number' => 500 ) );
		?>
		<form method="get"><input type="hidden" name="page" value="glovario-content-conversion"><label for="glovario-conversion-variable"><strong><?php esc_html_e( 'Variable', 'glovario' ); ?></strong></label> <select id="glovario-conversion-variable" name="variable_id" required><option value=""><?php esc_html_e( 'Select a variable', 'glovario' ); ?></option>
		<?php foreach ( $variables as $variable ) : ?>
			<?php
			if ( 'image' === $variable['type'] ) {
				continue;
			}
			?>
			<option value="<?php echo esc_attr( $variable['id'] ); ?>"><?php echo esc_html( $variable['label'] . ' (' . $variable['variable_key'] . ')' ); ?></option>
		<?php endforeach; ?>
		</select> <button class="button button-primary" type="submit"><?php esc_html_e( 'Find exact matches', 'glovario' ); ?></button></form>
		<?php
	}

	private function results( $variable ) {
		$discovery = $this->conversion->discover( $variable );
		$token     = '{{glvr:' . $variable['variable_key'] . '}}';
		?>
		<h2><?php echo esc_html( $variable['label'] ); ?> <code><?php echo esc_html( $variable['variable_key'] ); ?></code></h2>
		<p><?php esc_html_e( 'Exact value:', 'glovario' ); ?> <code><?php echo esc_html( $variable['value'] ); ?></code><br><?php esc_html_e( 'Replacement token:', 'glovario' ); ?> <code><?php echo esc_html( $token ); ?></code></p>
		<?php if ( $discovery['truncated'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The candidate limit was reached. Convert reviewed results, then scan again for additional content.', 'glovario' ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $discovery['items'] ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'No exact matches were found in supported or inspectable public post content.', 'glovario' ); ?></p></div>
			<?php return; ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="glovario-conversion-form"><input type="hidden" name="action" value="glovario_convert_content"><input type="hidden" name="variable_id" value="<?php echo esc_attr( $variable['id'] ); ?>"><input type="hidden" name="value_hash" value="<?php echo esc_attr( hash( 'sha256', (string) $variable['value'] ) ); ?>"><?php wp_nonce_field( 'glovario_convert_content_' . $variable['id'] ); ?>
		<div class="glovario-conversion-toolbar"><button type="button" class="button glovario-select-all"><?php esc_html_e( 'Select All', 'glovario' ); ?></button> <button type="button" class="button glovario-select-none"><?php esc_html_e( 'Deselect All', 'glovario' ); ?></button> <span aria-live="polite"><strong class="glovario-selected-items">0</strong> <?php esc_html_e( 'items selected,', 'glovario' ); ?> <strong class="glovario-selected-occurrences">0</strong> <?php esc_html_e( 'supported occurrences', 'glovario' ); ?></span></div>
		<table class="widefat striped"><thead><tr><th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'glovario' ); ?></span></th><th><?php esc_html_e( 'Content item', 'glovario' ); ?></th><th><?php esc_html_e( 'Status', 'glovario' ); ?></th><th><?php esc_html_e( 'Matches', 'glovario' ); ?></th><th><?php esc_html_e( 'Context preview', 'glovario' ); ?></th></tr></thead><tbody>
		<?php foreach ( $discovery['items'] as $item ) : ?>
			<?php $selectable = $item['can_edit'] && 0 < $item['occurrences']; ?>
			<tr><th class="check-column"><input class="glovario-conversion-item" type="checkbox" name="post_ids[]" value="<?php echo esc_attr( $item['id'] ); ?>" data-occurrences="<?php echo esc_attr( $item['occurrences'] ); ?>" <?php disabled( ! $selectable ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: content title. */ __( 'Select %s', 'glovario' ), $item['title'] ) ); ?>"></th><td><strong>
			<?php
			if ( $item['edit_link'] ) :
				?>
				<a href="<?php echo esc_url( $item['edit_link'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
				<?php
else :
	?>
				<?php echo esc_html( $item['title'] ); ?><?php endif; ?></strong><br><?php echo esc_html( $this->post_type_label( $item['post_type'] ) ); ?> #<?php echo esc_html( $item['id'] ); ?></td><td><?php echo esc_html( $item['status'] ); ?>
				<?php
				if ( ! $item['can_edit'] ) :
					?>
	<br><span class="glovario-conversion-warning"><?php esc_html_e( 'No edit permission', 'glovario' ); ?></span><?php endif; ?></td><td><?php /* translators: %d: supported exact occurrence count. */ printf( esc_html( _n( '%d supported', '%d supported', $item['occurrences'], 'glovario' ) ), absint( $item['occurrences'] ) ); ?>
			<?php
			if ( $item['unsupported'] ) :
				?>
	<br><span class="glovario-conversion-warning"><?php /* translators: %d: unsupported occurrence count. */ printf( esc_html( _n( '%d unsupported (left untouched)', '%d unsupported (left untouched)', $item['unsupported'], 'glovario' ) ), absint( $item['unsupported'] ) ); ?></span><?php endif; ?></td><td><code class="glovario-conversion-snippet"><?php echo wp_kses( $this->highlight( $item['snippet'], $variable['value'] ), array( 'mark' => array() ) ); ?></code></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<p><label><input type="checkbox" name="confirm_conversion" value="1" required> <?php esc_html_e( 'I reviewed the selected items and understand that every supported exact occurrence in them will be replaced. WordPress revisions will be created where enabled.', 'glovario' ); ?></label></p>
		<?php submit_button( __( 'Convert Selected Content', 'glovario' ), 'primary', 'submit', false ); ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario' ) ); ?>"><?php esc_html_e( 'Cancel', 'glovario' ); ?></a></form>
		<?php
	}

	private function report() {
		$key    = 'glovario_conversion_report_' . get_current_user_id();
		$report = get_transient( $key );
		if ( ! $report ) {
			return;
		}
		delete_transient( $key );
		?>
		<div class="notice <?php echo $report['failed'] ? 'notice-warning' : 'notice-success'; ?> inline"><p><strong><?php /* translators: 1: successful items, 2: replacements, 3: failed items. */ printf( esc_html__( '%1$d content items updated with %2$d replacements; %3$d failed.', 'glovario' ), absint( $report['succeeded'] ), absint( $report['replacements'] ), absint( $report['failed'] ) ); ?></strong></p><ul>
		<?php foreach ( $report['items'] as $item ) : ?>
			<li><?php echo esc_html( $item['title'] ); ?> — <?php echo $item['success'] ? esc_html( sprintf( /* translators: %d: replacements made. */ _n( '%d replacement', '%d replacements', $item['replacements'], 'glovario' ), $item['replacements'] ) ) : esc_html( $item['message'] ); ?></li>
		<?php endforeach; ?>
		</ul></div>
		<?php
	}

	private function highlight( $snippet, $value ) {
		$parts = explode( (string) $value, (string) $snippet );
		return implode( '<mark>' . esc_html( $value ) . '</mark>', array_map( 'esc_html', $parts ) );
	}

	private function post_type_label( $post_type ) {
		$object = get_post_type_object( $post_type );
		return $object ? $object->labels->singular_name : $post_type;
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to convert site content.', 'glovario' ), 403 );
		}
	}

	private function store_report( $report ) {
		set_transient( 'glovario_conversion_report_' . get_current_user_id(), $report, 5 * MINUTE_IN_SECONDS );
	}

	private function redirect( $variable_id ) {
		wp_safe_redirect( $this->url( $variable_id ) );
		exit;
	}

	private function url( $variable_id ) {
		return add_query_arg(
			array(
				'page'        => 'glovario-content-conversion',
				'variable_id' => absint( $variable_id ),
			),
			admin_url( 'admin.php' )
		);
	}
}
