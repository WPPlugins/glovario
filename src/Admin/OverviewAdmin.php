<?php

namespace Glovario\Admin;

use Glovario\Domain\BuiltinVariables;
use Glovario\Repository\CategoryRepository;
use Glovario\Repository\VariableRepository;

defined( 'ABSPATH' ) || exit;

final class OverviewAdmin {
	private $variables;
	private $categories;
	private $builtins;
	private $hook;

	public function __construct( VariableRepository $variables, CategoryRepository $categories, BuiltinVariables $builtins ) {
		$this->variables  = $variables;
		$this->categories = $categories;
		$this->builtins   = $builtins;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page( 'glovario', __( 'Site Variables Overview', 'glovario' ), __( 'Overview', 'glovario' ), 'manage_options', 'glovario-overview', array( $this, 'page' ) );
	}

	public function assets( $hook ) {
		if ( $this->hook === $hook ) {
			$css_modified = filemtime( GLOVARIO_PATH . 'assets/admin.css' );
			$js_modified  = filemtime( GLOVARIO_PATH . 'assets/admin.js' );
			wp_enqueue_style( 'glovario-admin', GLOVARIO_URL . 'assets/admin.css', array(), GLOVARIO_VERSION . ( $css_modified ? '-' . $css_modified : '' ) );
			wp_enqueue_script( 'glovario-admin', GLOVARIO_URL . 'assets/admin.js', array(), GLOVARIO_VERSION . ( $js_modified ? '-' . $js_modified : '' ), true );
		}
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the Site Variables overview.', 'glovario' ), 403 );
		}
		$metrics = array(
			array(
				'label' => __( 'User variables', 'glovario' ),
				'value' => $this->variables->count(),
			),
			array(
				'label' => __( 'Categories', 'glovario' ),
				'value' => $this->categories->count(),
			),
			array(
				'label' => __( 'Built-in variables', 'glovario' ),
				'value' => count( $this->builtins->all() ),
			),
		);
		$recent = $this->variables->all(
			array(
				'number'  => 5,
				'orderby' => 'updated_at',
				'order'   => 'DESC',
			)
		);
		?>
		<div class="wrap glovario-wrap"><h1><?php esc_html_e( 'Site Variables Overview', 'glovario' ); ?></h1>
		<?php $this->notice(); ?>
		<p><?php esc_html_e( 'A lightweight summary of reusable content managed by this site. Usage scans run only when you explicitly open the Usage Inspector.', 'glovario' ); ?></p>
		<div class="glovario-overview-metrics">
		<?php foreach ( $metrics as $metric ) : ?>
			<div class="glovario-overview-metric"><strong><?php echo esc_html( number_format_i18n( $metric['value'] ) ); ?></strong><span><?php echo esc_html( $metric['label'] ); ?></span></div>
		<?php endforeach; ?>
		</div>
		<div class="glovario-overview-actions">
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario&action=add' ) ); ?>"><?php esc_html_e( 'Add Variable', 'glovario' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario' ) ); ?>"><?php esc_html_e( 'View All Variables', 'glovario' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario-categories' ) ); ?>"><?php esc_html_e( 'Manage Categories', 'glovario' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario-tools' ) ); ?>"><?php esc_html_e( 'Import / Export', 'glovario' ); ?></a>
		</div>
		<?php do_action( 'glovario_overview_after_metrics' ); ?>
		<?php $categories = $this->categories->all(); ?>
		<h2><?php esc_html_e( 'Recently updated', 'glovario' ); ?></h2>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Variable', 'glovario' ); ?></th><th><?php esc_html_e( 'Category', 'glovario' ); ?></th><th><?php esc_html_e( 'Last updated', 'glovario' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'glovario' ); ?></span></th></tr></thead><tbody>
		<?php if ( ! $recent ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No user variables have been created yet.', 'glovario' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $recent as $variable ) : ?>
			<?php
			$edit_url = add_query_arg(
				array(
					'page'   => 'glovario',
					'action' => 'edit',
					'id'     => $variable['id'],
				),
				admin_url( 'admin.php' )
			);
			?>
			<tr><td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $variable['label'] ); ?></a></strong><br><code><?php echo esc_html( $variable['variable_key'] ); ?></code></td><td><?php CategorySelector::render( $variable, $categories, admin_url( 'admin.php?page=glovario-overview' ) ); ?></td><td><?php echo esc_html( get_date_from_gmt( $variable['updated_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td><td><a class="button" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'glovario' ); ?></a></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php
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
