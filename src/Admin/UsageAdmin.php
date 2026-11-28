<?php

namespace Glovario\Admin;

use Glovario\Domain\BuiltinVariables;
use Glovario\Domain\TypeRegistry;
use Glovario\Repository\VariableRepository;
use Glovario\Usage\UsageScanner;

defined( 'ABSPATH' ) || exit;

final class UsageAdmin {
	private $variables;
	private $types;
	private $scanner;
	private $builtins;

	public function __construct( VariableRepository $variables, TypeRegistry $types, UsageScanner $scanner, ?BuiltinVariables $builtins = null ) {
		$this->variables = $variables;
		$this->types     = $types;
		$this->scanner   = $scanner;
		$this->builtins  = $builtins ? $builtins : new BuiltinVariables( $types );
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 15 );
		add_action( 'glovario_admin_variable_row_actions', array( $this, 'row_action' ) );
	}

	public function menu() {
		add_submenu_page( 'glovario', __( 'Variable Usage', 'glovario' ), __( 'Usage Inspector', 'glovario' ), 'manage_options', 'glovario-usage', array( $this, 'page' ) );
	}

	public function row_action( $variable ) {
		echo '<a href="' . esc_url( $this->details_url( $variable['id'] ) ) . '">' . esc_html__( 'Find usages', 'glovario' ) . '</a> ';
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to inspect variable usages.', 'glovario' ), 403 );
		}
		$variable_id  = isset( $_GET['variable_id'] ) ? absint( $_GET['variable_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
		$variable_key = isset( $_GET['variable_key'] ) ? sanitize_key( wp_unslash( $_GET['variable_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
		$variable     = $variable_key ? $this->builtins->find_by_key( $variable_key ) : ( $variable_id ? $this->variables->find( $variable_id ) : null );
		?>
		<div class="wrap glovario-wrap"><h1><?php esc_html_e( 'Usage Inspector', 'glovario' ); ?></h1><p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'The inspector detects Glovario references in standard content, titles, excerpts, menu labels, text widgets, variable values, and stored conditional-rule values. PHP calls and content stored by third-party builders may not be detectable.', 'glovario' ); ?></p>
		<?php if ( ! $variable ) : ?>
			<?php $summaries = $this->scanner->summaries(); ?>
			<?php $types = $this->types->all(); ?>
			<h2><?php esc_html_e( 'All variables', 'glovario' ); ?></h2>
			<table class="widefat striped glovario-usage-summary"><thead><tr><th><?php esc_html_e( 'Variable', 'glovario' ); ?></th><th><?php esc_html_e( 'Type', 'glovario' ); ?></th><th><?php esc_html_e( 'Detected usages', 'glovario' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'glovario' ); ?></span></th></tr></thead><tbody>
			<?php
			if ( ! $summaries ) :
				?>
				<tr><td colspan="4"><?php esc_html_e( 'No variables have been created yet.', 'glovario' ); ?></td></tr><?php endif; ?>
			<?php
			foreach ( $summaries as $summary ) :
				?>
				<?php $details = $this->details_url( $summary['id'], ! empty( $summary['builtin'] ) ? $summary['variable_key'] : '' ); ?><tr><td><strong><a href="<?php echo esc_url( $details ); ?>"><?php echo esc_html( $summary['label'] ); ?></a></strong>
				<?php
				if ( ! empty( $summary['builtin'] ) ) :
					?>
					<span class="glovario-system-badge"><?php esc_html_e( 'Built-in', 'glovario' ); ?></span><?php endif; ?><br><code><?php echo esc_html( $summary['variable_key'] ); ?></code></td><td><?php echo esc_html( $types[ $summary['type'] ]['label'] ?? $summary['type'] ); ?></td><td><a href="<?php echo esc_url( $details ); ?>"><?php echo esc_html( number_format_i18n( $summary['usage_count'] ) ); ?></a></td><td><a class="button" href="<?php echo esc_url( $details ); ?>"><?php esc_html_e( 'View details', 'glovario' ); ?></a></td></tr><?php endforeach; ?>
			</tbody></table>
		<?php else : ?>
			<?php $page = isset( $_GET['scan_page'] ) ? max( 1, absint( $_GET['scan_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed. ?>
			<?php $result = $this->scanner->scan( $variable['variable_key'], $page ); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=glovario-usage' ) ); ?>">&larr; <?php esc_html_e( 'All variables', 'glovario' ); ?></a></p>
			<h2><?php echo esc_html( sprintf( /* translators: %s: variable key. */ __( 'Detected usages of %s', 'glovario' ), $variable['variable_key'] ) ); ?></h2>
			<?php /* translators: %d: number of detected usage locations. */ ?>
			<p><?php printf( esc_html( _n( '%d usage location detected.', '%d usage locations detected.', $result['total'], 'glovario' ) ), absint( $result['total'] ) ); ?></p>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Location', 'glovario' ); ?></th><th><?php esc_html_e( 'Location type', 'glovario' ); ?></th><th><?php esc_html_e( 'Context or status', 'glovario' ); ?></th><th><?php esc_html_e( 'Detected as', 'glovario' ); ?></th></tr></thead><tbody>
			<?php
			if ( ! $result['matches'] ) :
				?>
				<tr><td colspan="4"><?php esc_html_e( 'No usages detected in scanned content.', 'glovario' ); ?></td></tr><?php endif; ?>
			<?php
			foreach ( $result['matches'] as $match ) :
				?>
				<tr><td><a href="<?php echo esc_url( $match['edit_link'] ); ?>"><?php echo esc_html( $match['title'] ); ?></a></td><td><?php echo esc_html( $this->item_type_label( $match['item_type'] ) ); ?></td><td><?php echo esc_html( $match['context'] ); ?></td><td><?php echo esc_html( implode( ', ', array_map( array( $this, 'source_label' ), $match['sources'] ) ) ); ?></td></tr><?php endforeach; ?>
			</tbody></table>
			<?php
			if ( 1 < $result['pages'] ) :
				?>
				<p class="tablenav-pages">
				<?php
				if ( 1 < $page ) :
					?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'scan_page', $page - 1, $this->details_url( $variable_id, $variable_key ) ) ); ?>">&larr; <?php esc_html_e( 'Previous page', 'glovario' ); ?></a><?php endif; ?>
				<?php
				if ( $page < $result['pages'] ) :
					?>
	<a class="button" href="<?php echo esc_url( add_query_arg( 'scan_page', $page + 1, $this->details_url( $variable_id, $variable_key ) ) ); ?>"><?php esc_html_e( 'Next page', 'glovario' ); ?> &rarr;</a><?php endif; ?></p><?php endif; ?>
		<?php endif; ?>
		</div>
		<?php
	}

	private function source_label( $source ) {
		$labels = array(
			'block'     => __( 'Block', 'glovario' ),
			'shortcode' => __( 'Shortcode', 'glovario' ),
			'token'     => __( 'Token', 'glovario' ),
			'nested'    => __( 'Nested variable reference', 'glovario' ),
		);
		return $labels[ $source ] ?? $source;
	}

	private function item_type_label( $type ) {
		if ( 'glovario_variable' === $type ) {
			return __( 'Site Variable', 'glovario' );
		}
		$object = get_post_type_object( $type );
		return $object ? $object->labels->singular_name : $type;
	}

	private function details_url( $variable_id, $variable_key = '' ) {
		return add_query_arg(
			array_filter(
				array(
					'page' => 'glovario-usage',
					'variable_id' => absint( $variable_id ),
					'variable_key' => sanitize_key( $variable_key ),
				)
			),
			admin_url( 'admin.php' )
		);
	}
}
