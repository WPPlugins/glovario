<?php

namespace Glovario\Admin;

use Glovario\Editor\SelectionVariables;
use Glovario\Migration\MigrationAssistant;
use Glovario\Migration\Source;

defined( 'ABSPATH' ) || exit;

final class MigrationAdmin {
	const PAGE = 'glovario-migration';
	const ACTION = 'glovario_migrate';
	const PER_PAGE = 25;

	private $assistant;
	private $selection;
	private $hook;

	public function __construct( MigrationAssistant $assistant, SelectionVariables $selection ) {
		$this->assistant = $assistant;
		$this->selection = $selection;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'submit' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page( 'glovario', __( 'Migration Assistant', 'glovario' ), __( 'Migration Assistant', 'glovario' ), 'manage_options', self::PAGE, array( $this, 'page' ) );
	}

	public function assets( $hook ) {
		if ( $this->hook !== $hook ) {
			return;
		}
		$style = 'assets/admin.css';
		$script = 'assets/migration-admin.js';
		wp_enqueue_style( 'glovario-admin', GLOVARIO_URL . $style, array(), GLOVARIO_VERSION . '-' . filemtime( GLOVARIO_PATH . $style ) );
		$this->selection->enqueue_dialog();
		$dependencies = wp_script_is( 'glovario-make-variable', 'enqueued' ) ? array( 'glovario-make-variable' ) : array();
		wp_enqueue_script( 'glovario-migration', GLOVARIO_URL . $script, $dependencies, GLOVARIO_VERSION . '-' . filemtime( GLOVARIO_PATH . $script ), true );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	public function page() {
		$this->guard();
		$state = $this->assistant->state();
		// Read-only display parameters. Every state-changing action below is a nonced POST.
		$source = $this->input( $_GET, 'source' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only source display.
		$search = $this->input( $_GET, 's' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		$offset = $this->input( $_GET, 'paged' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$previous = $this->input( $_GET, 'previous' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only archived view.
		$flash_key = $this->flash_key( $previous );
		$flash = get_transient( $flash_key );
		delete_transient( $flash_key );
		$archived = '' !== $previous ? $this->assistant->archived_result( $previous ) : array();
		$needs_refresh = ! empty( $state['recheck'] );
		?>
		<div class="wrap glovario-wrap glovario-migration"
			data-current-migration="<?php echo esc_attr( '' === $previous && ! $needs_refresh ? ( $state['id'] ?? '' ) : '' ); ?>"
			data-refreshed-migration="<?php echo esc_attr( $needs_refresh && 'undone' === ( $archived['phase'] ?? '' ) ? $state['id'] : '' ); ?>">
			<h1><?php esc_html_e( 'Migration Assistant', 'glovario' ); ?></h1>
			<?php if ( is_string( $flash ) ) : ?>
				<div class="notice notice-error" data-glovario-migration-error><p><?php echo esc_html( $flash ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Import compatible values from another plugin on this site. Review any proposed reference changes before applying them. The original plugin data is never modified.', 'glovario' ); ?></p>
			<?php
			if ( '' !== $previous ) {
				$this->archived_page( $archived );
			} elseif ( $this->assistant->archived_undo_pending() ) {
				$archive = $this->assistant->archived_result();
				echo '<p>' . esc_html__( 'Finish undoing the previous migration before continuing here.', 'glovario' ) . '</p>';
				$this->archive_link( $archive );
			} elseif ( $needs_refresh ) {
				echo '<p>' . esc_html__( 'Refresh the preview after undoing the previous migration.', 'glovario' ) . '</p>';
				echo '<div class="glovario-migration-actions">';
				$this->button( $state, 'refresh_preview', __( 'Refresh preview', 'glovario' ), true, true );
				$this->button( $state, 'discard', __( 'Back to sources', 'glovario' ) );
				echo '</div>';
			} elseif ( 'selection' === ( $state['phase'] ?? '' ) ) {
				$this->steps( 2 );
				$this->choose_source( $state['source'], $search, max( 1, absint( $offset ) ), $state );
			} elseif ( $state ) {
				$deferred = 'references' === ( $state['mode'] ?? '' );
				$reviewing = in_array( $state['phase'], array( 'scan', 'preview' ), true );
				$this->steps( ( $reviewing ? 3 : 4 ) - (int) $deferred, $deferred );
				$this->progress( $state );
			} else {
				$this->steps( isset( $this->assistant->sources()[ $source ] ) ? 2 : 1 );
				$this->choose_source( $source, $search, max( 1, absint( $offset ) ) );
			}
			?>
		</div>
		<?php
	}

	private function steps( $step, $deferred = false ) {
		$labels = $deferred ? array( __( 'Choose a source', 'glovario' ), __( 'Preview reference conversion', 'glovario' ), __( 'Result', 'glovario' ) ) : array( __( 'Choose a source', 'glovario' ), __( 'Select variables', 'glovario' ), __( 'Review migration', 'glovario' ), __( 'Result', 'glovario' ) );
		?>
		<ol class="glovario-migration-steps">
		<?php foreach ( $labels as $index => $label ) : ?>
			<li<?php echo $step === $index + 1 ? ' aria-current="step"' : ''; ?>><span><?php echo (int) ( $index + 1 ); ?></span> <?php echo esc_html( $label ); ?></li>
		<?php endforeach; ?>
		</ol>
		<?php
	}

	private function source_list( $sources ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$inactive = array();
		$shown = false;
		$origins = $this->assistant->origin_counts();
		?>
		<h2><?php esc_html_e( 'Sources with data', 'glovario' ); ?></h2>
		<?php if ( $origins ) : ?>
			<p><?php esc_html_e( 'Already imported some variables? On their original plugin’s card, choose Convert imported variables. You will see a preview before any references change.', 'glovario' ); ?></p>
		<?php endif; ?>
		<?php $previous = $this->assistant->last_result(); ?>
		<?php if ( $previous ) : ?>
			<div class="glovario-overview-actions">
				<?php $this->archive_link( $previous ); ?>
			</div>
		<?php endif; ?>
		<div class="glovario-rule-list">
		<?php
		foreach ( $sources as $id => $source ) :
			$catalog = $this->assistant->catalog( $source, false );
			$linked = (int) ( $origins[ $id ] ?? 0 );
			if ( ! $catalog && ! $linked ) {
				$inactive[] = $source::NAME;
				continue;
			}
			$shown = true;
			$compatible = ! is_wp_error( $catalog ) ? count( array_filter( array_column( $catalog, 'data' ) ) ) : 0;
			$active = is_plugin_active( $source::FILE );
			?>
			<article class="glovario-rule-summary <?php echo $compatible || $linked ? '' : 'is-disabled'; ?>">
				<div class="glovario-rule-summary__main">
					<div class="glovario-rule-summary__title">
						<h3><?php echo esc_html( $source::NAME ); ?></h3>
						<span class="glovario-migration-badge">
							<?php
							if ( $active ) {
								esc_html_e( 'Active', 'glovario' );
							} elseif ( is_readable( WP_PLUGIN_DIR . '/' . $source::FILE ) ) {
								esc_html_e( 'Inactive', 'glovario' );
							} else {
								esc_html_e( 'Not installed', 'glovario' );
							}
							?>
						</span>
					</div>
					<p>
					<?php
					if ( is_wp_error( $catalog ) ) {
						echo esc_html( $catalog->get_error_message() );
					} else {
						/* translators: 1: importable records, 2: records needing manual review, 3: Glovario variables with saved provenance. */
						printf( esc_html__( '%1$d importable · %2$d for manual review · %3$d linked in Glovario', 'glovario' ), (int) $compatible, count( $catalog ) - $compatible, (int) $linked );
					}
					?>
					</p>
				</div>
				<div class="glovario-migration-actions">
					<?php if ( ! is_wp_error( $catalog ) && $catalog ) : ?>
						<a class="button <?php echo $compatible ? 'button-primary' : ''; ?>" href="<?php echo esc_url( self::url( array( 'source' => $id ) ) ); ?>"><?php echo $compatible ? esc_html__( 'Review source data', 'glovario' ) : esc_html__( 'Manual review', 'glovario' ); ?></a>
					<?php endif; ?>
					<?php if ( $linked && ! is_wp_error( $catalog ) ) : ?>
						<?php $this->deferred_button( $id, false ); ?>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
		</div>
		<?php if ( ! $shown ) : ?>
			<p><?php esc_html_e( 'No source data was found for this site.', 'glovario' ); ?></p>
		<?php endif; ?>
		<?php if ( $inactive ) : ?>
			<details class="glovario-migration-panel">
				<summary><?php esc_html_e( 'Other supported sources without data', 'glovario' ); ?></summary>
				<ul>
				<?php
				foreach ( $inactive as $name ) :
					?>
					<li><?php echo esc_html( $name ); ?></li><?php endforeach; ?></ul>
			</details>
		<?php endif; ?>
		<?php
	}

	private function archive_link( $result ) {
		?>
		<a class="button" href="<?php echo esc_url( self::url( array( 'previous' => $result['id'] ) ) ); ?>"><?php esc_html_e( 'View last result', 'glovario' ); ?></a>
		<?php
	}

	private function archived_page( $state ) {
		$sources = $this->assistant->sources();
		$source = $sources[ $state['source'] ?? '' ] ?? null;
		?>
		<h2><?php esc_html_e( 'Previous migration', 'glovario' ); ?></h2>
		<?php
		if ( ! $source ) {
			echo '<p>' . esc_html__( 'This migration is no longer available to review or undo.', 'glovario' ) . '</p>';
			return;
		}
		?>
		<p><?php echo esc_html( $source::NAME ); ?></p>
		<?php
		$references = 'references' === ( $state['mode'] ?? '' );
		$undo = $references ? __( 'Undo conversion', 'glovario' ) : ( $state['convert'] ? __( 'Undo migration', 'glovario' ) : __( 'Undo import', 'glovario' ) );
		if ( 'undo' === $state['phase'] ) {
			$blocked = $this->assistant->undo_blocker( $state );
			if ( $blocked ) {
				$this->show_undo_blocker( $blocked );
			} else {
				$this->button( $state, 'continue_previous', __( 'Process next batch', 'glovario' ), true, true );
			}
			return;
		}
		if ( 'undone' === $state['phase'] ) {
			echo '<h3>' . esc_html__( 'Undo finished', 'glovario' ) . '</h3>';
			$this->undo_report( $state );
			return;
		}
		$converted = array_column( $state['posts'], 'example', 'id' );
		$values = $this->assistant->archived_value_previews( $state['journal'] );
		?>
		<p><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['expires'] - 7 * DAY_IN_SECONDS ) ); ?></p>
		<section class="glovario-migration-panel" aria-labelledby="glovario-undo-explanation">
			<h3 id="glovario-undo-explanation"><?php esc_html_e( 'What happens if I undo this?', 'glovario' ); ?></h3>
			<?php $this->undo_description( $state, $source::NAME ); ?>
		</section>
		<div class="glovario-migration-confirm-list glovario-migration-report" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Changes planned on undo', 'glovario' ); ?>">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Item', 'glovario' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Value applied by migration', 'glovario' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Value to restore', 'glovario' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action on undo', 'glovario' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $state['journal'] as $entry ) : ?>
					<?php if ( 'post' === $entry['kind'] ) : ?>
						<?php if ( current_user_can( 'edit_post', $entry['id'] ) ) : ?>
							<tr>
								<td><?php echo esc_html( '' !== $entry['label'] ? $entry['label'] : '#' . $entry['id'] ); ?></td>
								<td>&mdash;</td>
								<td>&mdash;</td>
								<td>
									<?php esc_html_e( 'Restore original references', 'glovario' ); ?>
									<?php if ( isset( $converted[ $entry['id'] ][1] ) ) : ?>
										<br><code><?php echo esc_html( $converted[ $entry['id'] ][1] ); ?></code> &rarr; <code><?php echo esc_html( $converted[ $entry['id'] ][0] ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
						<?php endif; ?>
					<?php else : ?>
						<?php
						$value = $values[ $entry['id'] ] ?? null;
						$restored = $this->assistant->archived_restore_value_preview( $entry );
						?>
						<tr>
							<td><code><?php echo esc_html( $entry['label'] ); ?></code></td>
							<td><?php echo '' === $value ? esc_html__( 'No text to preview', 'glovario' ) : esc_html( $value ?? '—' ); ?></td>
							<td><?php echo '' === $restored ? esc_html__( 'No text to preview', 'glovario' ) : esc_html( $restored ?? '—' ); ?></td>
							<td><?php echo $entry['before'] ? esc_html__( 'Restore previous Glovario value', 'glovario' ) : esc_html__( 'Remove imported variable', 'glovario' ); ?></td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="glovario-migration-actions">
			<?php $this->confirm( $state, 'undo_previous', $undo, true, 0, 0, 0 ); ?>
		</div>
		<?php
	}

	private function choose_source( $selected, $search, $page, $draft = array() ) {
		$sources = $this->assistant->sources();
		if ( ! isset( $sources[ $selected ] ) ) {
			$this->source_list( $sources );
			return;
		}
		$catalog = $this->assistant->catalog( $sources[ $selected ] );
		$checked = array_fill_keys( array_column( $draft['items'] ?? array(), 'signature' ), true );
		$strategy = $draft['strategy'] ?? 'skip';
		?>
		<?php if ( $draft ) : ?>
			<div class="glovario-migration-actions"><?php $this->button( $draft, 'discard', __( 'Back to sources', 'glovario' ) ); ?></div>
		<?php else : ?>
			<p><a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Back to sources', 'glovario' ); ?></a></p>
		<?php endif; ?>
		<h2><?php echo esc_html( $sources[ $selected ]::NAME ); ?></h2>
		<?php
		if ( is_wp_error( $catalog ) ) {
			printf( '<p>%s</p>', esc_html( $catalog->get_error_message() ) );
			return;
		}
		if ( ! $catalog ) {
			echo '<p>' . esc_html__( 'No source data was found for this site.', 'glovario' ) . '</p>';
			return;
		}
		$rows = array_values(
			array_filter(
				$catalog,
				static function ( $row ) use ( $search ) {
					return '' === $search || false !== stripos( $row['id'] . ' ' . $row['label'], $search );
				}
			)
		);
		$count = count(
			array_filter(
				$catalog,
				static function ( $row ) {
					return ! empty( $row['data'] );
				}
			)
		);
		$pages = max( 1, (int) ceil( count( $rows ) / self::PER_PAGE ) );
		$page = min( $page, $pages );
		?>
		<p><?php esc_html_e( 'Rows marked Manual review can’t be selected. Nothing is imported or replaced for those rows. Keep the source plugin active wherever its original references are still used.', 'glovario' ); ?></p>
		<form method="get" class="glovario-conversion-toolbar" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<input type="hidden" name="source" value="<?php echo esc_attr( $selected ); ?>">
			<label for="glovario-migration-search"><?php esc_html_e( 'Search variables', 'glovario' ); ?></label>
			<input type="search" id="glovario-migration-search" name="s" value="<?php echo esc_attr( $search ); ?>">
			<?php submit_button( __( 'Search', 'glovario' ), 'secondary', 'search', false ); ?>
		</form>
		<?php $this->form( 'prepare' ); ?>
			<?php if ( $draft ) : ?>
				<?php $this->state_fields( $draft ); ?>
			<?php endif; ?>
			<input type="hidden" name="source" value="<?php echo esc_attr( $selected ); ?>">
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Select', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Variable', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Value preview', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'glovario' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $row ) : ?>
					<tr>
						<td>
						<?php
						if ( $row['data'] ) :
							?>
							<?php if ( $draft ) : ?>
								<input type="hidden" name="visible[]" value="<?php echo esc_attr( $row['signature'] ); ?>">
							<?php endif; ?>
							<input type="checkbox" name="selected[]" value="<?php echo esc_attr( $row['signature'] ); ?>" aria-label="<?php echo esc_attr( $row['label'] ); ?>" <?php checked( isset( $checked[ $row['signature'] ] ) ); ?>>
						<?php endif; ?>
						</td>
						<td><strong><?php echo esc_html( $row['label'] ); ?></strong><br><code><?php echo esc_html( $row['id'] ); ?></code></td>
						<td><?php echo $row['data'] ? esc_html( wp_html_excerpt( esc_html( $row['data']['value'] ), 160, '…' ) ) : '&mdash;'; ?></td>
						<td>
						<?php
						if ( ! $row['data'] ) {
							esc_html_e( 'Manual review', 'glovario' );
							echo '<span class="description glovario-migration-review-reason">' . esc_html( $this->review_reason( $row['review_reason'] ) ) . '</span>';
						} elseif ( $row['collision'] ) {
							esc_html_e( 'Key already in use', 'glovario' );
						} else {
							esc_html_e( 'Compatible', 'glovario' );
						}
						?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php
				if ( ! $rows ) :
					?>
					<tr><td colspan="4"><?php esc_html_e( 'No matching variables.', 'glovario' ); ?></td></tr><?php endif; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base' => str_replace(
								'99999999',
								'%#%',
								self::url(
									array(
										'source' => $selected,
										's' => $search,
										'paged' => 99999999,
									)
								)
							),
							'format' => '',
							'current' => $page,
							'total' => $pages,
						)
					)
				);
				?>
				</div></div>
			<?php endif; ?>
			<?php if ( $count ) : ?>
				<?php if ( $count <= MigrationAssistant::MAX_SELECTION ) : ?>
					<p><label><input type="checkbox" name="all" value="1"> <?php esc_html_e( 'Select all compatible variables from this source, including other pages', 'glovario' ); ?></label></p>
				<?php endif; ?>
				<div class="glovario-migration-strategy">
					<label for="glovario-migration-strategy"><?php esc_html_e( 'Existing variables', 'glovario' ); ?></label>
					<details class="glovario-migration-help" data-glovario-migration-help>
						<summary aria-label="<?php esc_attr_e( 'Examples for existing variables', 'glovario' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></summary>
						<div class="glovario-migration-help-panel">
							<p><strong><?php esc_html_e( 'If Glovario already has a variable called phone:', 'glovario' ); ?></strong></p>
							<ul>
								<li><?php esc_html_e( 'Skip: keep the current phone value. References from the source plugin are not converted for this item.', 'glovario' ); ?></li>
								<li><?php esc_html_e( 'Different key: import the source value under a new key. If you convert references, those references use the new key.', 'glovario' ); ?></li>
								<li><?php esc_html_e( 'Overwrite: replace the phone value only if its type matches and it has no alternative values. Existing Glovario references to phone will show the new value too.', 'glovario' ); ?></li>
							</ul>
						</div>
					</details>
					<select id="glovario-migration-strategy" name="strategy">
						<option value="skip" <?php selected( $strategy, 'skip' ); ?>><?php esc_html_e( 'Skip existing', 'glovario' ); ?></option>
						<option value="rename" <?php selected( $strategy, 'rename' ); ?>><?php esc_html_e( 'Import with a different key', 'glovario' ); ?></option>
						<option value="overwrite" <?php selected( $strategy, 'overwrite' ); ?>><?php esc_html_e( 'Overwrite only matching types without alternative values', 'glovario' ); ?></option>
					</select>
				</div>
				<p class="description"><?php esc_html_e( 'The preview checks where the selected variables are used. You choose whether to update the references after reviewing it.', 'glovario' ); ?></p>
				<div class="glovario-migration-actions"><?php submit_button( __( 'Prepare migration preview', 'glovario' ), 'primary', 'submit', false ); ?></div>
			<?php endif; ?>
		</form>
		<?php
	}

	private function review_reason( $reason ) {
		switch ( $reason ) {
			case 'reusable_block':
				return __( 'This is a reusable Blocks layout, not a text variable. Rebuild it as a synced pattern or move only its static text into Glovario, then update the original references manually.', 'glovario' );
			case 'literal_markup':
				return __( 'The source treats this as literal text, not HTML. Recreate it as a Text variable to keep it literal, then update the original references manually.', 'glovario' );
			case 'source_behavior':
				return __( 'This snippet is disabled, restricted, or uses source-specific settings or content. Review it in the source plugin and recreate its display behavior before replacing any references.', 'glovario' );
			case 'dynamic':
				return __( 'This value contains a shortcode or placeholder. Review what it displays, then save an equivalent static value or recreate its dynamic behavior manually.', 'glovario' );
			case 'markup':
				return __( 'This markup cannot be preserved as safe inline HTML. Use supported inline formatting, or rebuild the snippet with WordPress blocks. Scripts, embeds, and forms are not imported.', 'glovario' );
			default:
				return __( 'The key or value is not compatible. Check for duplicate or invalid keys, then recreate the value manually if needed.', 'glovario' );
		}
	}

	private function progress( $state ) {
		$phase = $state['phase'];
		$references = 'references' === ( $state['mode'] ?? '' );
		$undo_label = $references ? __( 'Undo conversion', 'glovario' ) : ( $state['convert'] ? __( 'Undo migration', 'glovario' ) : __( 'Undo import', 'glovario' ) );
		$labels = array(
			'scan'       => __( 'Scan references', 'glovario' ),
			'preview'    => $references ? __( 'Preview reference conversion', 'glovario' ) : __( 'Review migration', 'glovario' ),
			'variables'  => __( 'Import variables', 'glovario' ),
			'references' => __( 'Convert references', 'glovario' ),
			'complete'   => $references ? __( 'Conversion complete', 'glovario' ) : ( $state['convert'] ? __( 'Migration complete', 'glovario' ) : __( 'Variables imported', 'glovario' ) ),
			'undo'       => $undo_label,
			'undone'     => __( 'Undo finished', 'glovario' ),
		);
		$actions = array(
			'create'    => __( 'Create', 'glovario' ),
			'rename'    => __( 'Import with a different key', 'glovario' ),
			'overwrite' => __( 'Overwrite', 'glovario' ),
			'skip'      => __( 'Skip', 'glovario' ),
		);
		$imported = array_count_values( array_column( $state['journal'], 'operation' ) );
		$written_posts = count(
			array_filter(
				$state['journal'],
				static function ( $entry ) {
					return 'post' === $entry['kind'];
				}
			)
		);
		$sources = $this->assistant->sources();
		$pending = count( $state['items'] ) - count(
			array_filter(
				$state['items'],
				static function ( $item ) {
					return 'skip' === $item['operation'];
				}
			)
		);
		?>
		<h2><?php echo esc_html( $labels[ $phase ] ); ?></h2>
		<p><?php echo esc_html( $sources[ $state['source'] ]::NAME ); ?></p>
		<?php
		if ( 'scan' === $phase ) {
			$this->metrics(
				array(
					__( 'Posts scanned', 'glovario' ) => $state['scanned'] ?? 0,
					__( 'Eligible references', 'glovario' ) => $state['eligible'],
				)
			);
			echo '<p role="status">' . esc_html__( 'Glovario checks posts and pages automatically. Nothing changes until you confirm the preview.', 'glovario' ) . '</p>';
			echo '<div class="glovario-migration-actions">';
			$this->button( $state, 'scan', __( 'Scan next batch', 'glovario' ), true, true );
			$this->button( $state, 'discard', __( 'Back to sources', 'glovario' ) );
			echo '</div>';
		} elseif ( 'preview' === $phase ) {
			if ( isset( $state['recheck_baseline'] ) ) {
				?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Preview updated after undoing the previous migration. Your selection and settings were kept.', 'glovario' ); ?></p>
					<?php if ( $pending > $state['recheck_baseline']['variables'] ) : ?>
						<p><?php esc_html_e( 'More of your selected variables can now be migrated.', 'glovario' ); ?></p>
					<?php endif; ?>
					<?php if ( null !== $state['recheck_baseline']['references'] && $state['eligible'] > $state['recheck_baseline']['references'] ) : ?>
						<p><?php esc_html_e( 'More references can now be converted.', 'glovario' ); ?></p>
					<?php endif; ?>
				</div>
				<?php
			}
			$metrics = array(
				__( 'Eligible references', 'glovario' ) => $state['eligible'],
				__( 'Affected posts and pages', 'glovario' ) => count( $state['posts'] ),
			);
			$this->metrics( $references ? array( __( 'Linked variables', 'glovario' ) => $state['discovered'] ) + $metrics : array( __( 'Variables to import', 'glovario' ) => $pending ) + $metrics );
			?>
			<div class="glovario-migration-panel">
			<h3><?php esc_html_e( 'What stays unchanged', 'glovario' ); ?></h3>
			<p>
			<?php
			/* translators: 1: variables skipped, 2: unresolved references, 3: posts too large to inspect. */
			printf( esc_html__( 'Skipped variables: %1$d · Unresolved references: %2$d · Oversized posts not inspected: %3$d', 'glovario' ), (int) $state['skipped'], (int) $state['unresolved'], (int) ( $state['uninspected'] ?? 0 ) );
			?>
			</p>
			<p class="description"><?php esc_html_e( 'Widgets, menus, templates, builder data, and code are not automatically converted. Check unresolved references before disabling the source plugin.', 'glovario' ); ?></p>
			</div>
			<?php if ( $state['items'] ) : ?>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Source key', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Destination key', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'glovario' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $state['items'] as $item ) : ?>
					<tr><td><code><?php echo esc_html( $item['original'] ); ?></code></td><td><code><?php echo esc_html( $item['data']['variable_key'] ); ?></code></td><td><?php echo esc_html( $actions[ $item['operation'] ] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
			<?php if ( $state['posts'] ) : ?>
				<details class="glovario-migration-panel" open>
					<summary><?php esc_html_e( 'Reference examples', 'glovario' ); ?></summary>
					<ul>
					<?php foreach ( array_slice( $state['posts'], 0, 10 ) as $post ) : ?>
						<li><?php echo esc_html( '' === $post['title'] ? '#' . $post['id'] : $post['title'] ); ?>: <code><?php echo esc_html( $post['example'][0] ); ?></code> &rarr; <code><?php echo esc_html( $post['example'][1] ); ?></code></li>
					<?php endforeach; ?>
					</ul>
				</details>
			<?php else : ?>
				<p><?php echo $state['unresolved'] ? esc_html__( 'References were found, but none can be converted automatically.', 'glovario' ) : esc_html__( 'No references were found in the content scanned.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $references && $pending && $state['eligible'] ) : ?>
				<div class="glovario-migration-panel">
					<p><strong><?php esc_html_e( 'Migrate variables and references', 'glovario' ); ?>:</strong> <?php esc_html_e( 'Imports the variables shown above and replaces the eligible references in the scanned content with Glovario references. Unresolved references are left as they are; keep the source plugin active if they still need it.', 'glovario' ); ?></p>
					<p><strong><?php esc_html_e( 'Import variables only', 'glovario' ); ?>:</strong> <?php esc_html_e( 'Saves the variables without changing any posts or pages. The original references still use the source plugin.', 'glovario' ); ?></p>
				</div>
			<?php elseif ( $references && $state['eligible'] ) : ?>
				<p><?php esc_html_e( 'Only the eligible references are converted. The values already imported into Glovario are not imported again or changed.', 'glovario' ); ?></p>
			<?php elseif ( ! $references && $pending ) : ?>
				<p><?php esc_html_e( 'The selected variables can be imported, but no eligible references will be changed.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php
			if ( $references && ! $state['eligible'] && $state['unresolved'] ) {
				$this->remaining_report( $state, $sources[ $state['source'] ] );
			}
			?>
			<div class="glovario-migration-actions">
				<?php
				if ( $state['eligible'] && ( $pending || $references ) ) {
					$label = $references ? __( 'Convert references', 'glovario' ) : __( 'Migrate variables and references', 'glovario' );
					$this->confirm( $state, 'apply', $label, true, $pending, (int) $state['eligible'], count( $state['posts'] ) );
				}
				if ( $pending && ! $references ) {
					$label = $state['eligible'] ? __( 'Import variables only', 'glovario' ) : __( 'Import variables', 'glovario' );
					$this->confirm( $state, 'apply_values', $label, ! $state['eligible'], $pending, 0, 0 );
				}
				if ( $references && ! $state['eligible'] && $state['unresolved'] ) {
					$this->deferred_button( $state['source'], false, $state );
				}
				if ( ! $references ) {
					$this->button( $state, 'edit_selection', __( 'Back to variable selection', 'glovario' ) );
				}
				$this->button( $state, 'discard', __( 'Back to sources', 'glovario' ) );
				?>
			</div>
			<?php
		} elseif ( in_array( $phase, array( 'references', 'variables', 'undo' ), true ) ) {
			echo '<p>' . esc_html__( 'Changes are processed in batches. If interrupted, return here to continue.', 'glovario' ) . '</p>';
			echo '<div class="glovario-migration-actions">';
			$blocked = 'undo' === $phase ? $this->assistant->undo_blocker( $state ) : null;
			if ( $blocked ) {
				$this->show_undo_blocker( $blocked );
			} else {
				$this->button( $state, 'continue', __( 'Process next batch', 'glovario' ), true, true );
			}
			if ( $state['journal'] && 'undo' !== $phase ) {
				$this->confirm( $state, 'undo', $undo_label, false, 0, 0, 0 );
			} elseif ( 'undo' !== $phase ) {
				$this->button( $state, 'discard', __( 'Back to sources', 'glovario' ) );
			}
			echo '</div>';
		} else {
			if ( 'undone' !== $phase ) {
				$this->metrics(
					array(
						__( 'Variables imported', 'glovario' ) => array_sum( $imported ),
						__( 'References converted', 'glovario' ) => $state['converted'],
						__( 'Posts and pages updated', 'glovario' ) => $written_posts,
					)
				);
				$unresolved = $state['unresolved'] + ( $state['convert'] ? 0 : $state['eligible'] );
				?>
				<div class="glovario-migration-panel">
					<h3><?php esc_html_e( 'Next steps', 'glovario' ); ?></h3>
					<p><?php esc_html_e( 'Widgets, menus, templates, builder data, and code are not automatically converted. Check unresolved references before disabling the source plugin.', 'glovario' ); ?></p>
					<?php if ( $unresolved ) : ?>
						<p>
						<?php
						/* translators: %d: total references not converted. */
						printf( esc_html__( 'References left unchanged: %d', 'glovario' ), (int) $unresolved );
						?>
						</p>
					<?php endif; ?>
					<?php if ( ! $references && ! $state['convert'] && $imported ) : ?>
							<p><?php esc_html_e( 'To convert them later, choose Convert imported variables on the original plugin’s card. You do not need to import them again.', 'glovario' ); ?></p>
					<?php endif; ?>
					<?php if ( $state['journal'] && time() < $state['expires'] ) : ?>
						<p class="description">
						<?php
						/* translators: %s: date and time after which the operation cannot be undone. */
							printf( esc_html__( 'You can undo this operation until %s, unless a newer operation replaces it.', 'glovario' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['expires'] ) ) );
						?>
						</p>
					<?php endif; ?>
				</div>
				<?php
				if ( $state['convert'] && $state['unresolved'] ) {
					$this->remaining_report( $state, $sources[ $state['source'] ] );
				}
				?>
				<?php
			} elseif ( isset( $state['undo_counts'] ) ) {
				$this->undo_report( $state );
			}
			echo '<div class="glovario-migration-actions glovario-migration-result-actions">';
			if ( 'complete' === $phase && ( ( ! $state['convert'] && $imported ) || ( $state['unresolved'] && ( $this->assistant->origin_counts()[ $state['source'] ] ?? 0 ) ) ) ) {
				$this->deferred_button( $state['source'], true, $state );
			}
			if ( 'complete' === $phase && $state['journal'] && time() < $state['expires'] ) {
				$this->confirm( $state, 'undo', $undo_label, false, 0, 0, 0 );
			}
			$this->button( $state, 'leave', __( 'Back to sources', 'glovario' ) );
			echo '</div>';
		}
		if ( $state['conflict_notes'] && ( 'undone' !== $phase || ! isset( $state['undo_counts'] ) ) ) {
			?>
			<h3><?php esc_html_e( 'Conflicts left unchanged', 'glovario' ); ?></h3>
			<ul>
			<?php
			foreach ( array_unique( $state['conflict_notes'] ) as $label ) :
				?>
				<li><?php echo esc_html( $label ); ?></li><?php endforeach; ?></ul>
			<?php
		}
	}

	private function remaining_report( $state, Source $source ) {
		$rows = array_filter(
			$state['remaining'] ?? array(),
			static function ( $row ) {
				return current_user_can( 'edit_post', $row['post'] );
			}
		);
		$records = array();
		$catalog = $rows ? $this->assistant->catalog( $source, false ) : array();
		$linked = $rows ? $this->assistant->linked_identifiers( $state['source'] ) : array();
		$keys = array();
		if ( ! is_wp_error( $catalog ) ) {
			foreach ( $catalog as $record ) {
				foreach ( array_unique( array_merge( array( $record['id'] ), $record['aliases'] ) ) as $key ) {
					$records[ $key ] = array_key_exists( $key, $records ) ? null : $record;
				}
			}
		}
		?>
		<section class="glovario-migration-panel">
			<h3 id="glovario-remaining"><?php esc_html_e( 'References not converted', 'glovario' ); ?></h3>
			<?php if ( count( $rows ) < $state['unresolved'] ) : ?>
				<p class="description"><?php esc_html_e( 'The list is limited to references Glovario could identify and report in the content it scanned.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php if ( $rows ) : ?>
				<div class="glovario-migration-confirm-list glovario-migration-report" tabindex="0" role="region" aria-labelledby="glovario-remaining">
					<table class="widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Source key', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Value preview', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Source plugin', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Content', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'glovario' ); ?></th></tr></thead>
						<tbody>
						<?php
						foreach ( $rows as $row ) :
							$record = $records[ $row['key'] ] ?? array();
							$value = isset( $record['data']['value'] ) ? wp_html_excerpt( wp_strip_all_tags( $record['data']['value'], true ), 96, '…' ) : '';
							$edit = get_edit_post_link( $row['post'], 'raw' );
							$title = get_the_title( $row['post'] );
							$key = '' !== $row['key'] ? $row['key'] : ( $row['tag'] ? '[' . $row['tag'] . ']' : '—' );
							$original_id = $record['original_id'] ?? '';
							$manual = '';
							if ( $record && 'not_linked' === $row['reason'] && ! isset( $linked[ $row['key'] ] ) ) {
								$keys[ $record['signature'] ] = $keys[ $record['signature'] ] ?? $this->assistant->manual_key( $record );
								$manual = $keys[ $record['signature'] ];
							}
							?>
							<tr>
								<td>
									<code><?php echo esc_html( $key ); ?></code>
									<?php if ( ctype_digit( $original_id ) && '#' . $original_id !== $key ) : ?>
										<br><code><?php echo esc_html( '#' . $original_id ); ?></code>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( '' !== $value ? $value : '—' ); ?></td>
								<td><?php echo esc_html( $source::NAME ); ?></td>
								<td>
								<?php if ( $edit ) : ?>
									<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( '' !== $title ? $title : '#' . $row['post'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( '' !== $title ? $title : '#' . $row['post'] ); ?>
								<?php endif; ?>
								</td>
								<td class="glovario-migration-report-help">
									<?php if ( $record && ! $record['data'] ) : ?>
										<p><strong><?php esc_html_e( 'Cannot be imported automatically', 'glovario' ); ?></strong></p>
									<?php endif; ?>
									<?php if ( '' !== $manual ) : ?>
										<p><?php echo esc_html( $this->review_reason( $record['review_reason'] ) ); ?></p>
										<?php $this->manual_button( $state, $record, $row['key'], $manual ); ?>
									<?php else : ?>
									<details>
									<summary><?php esc_html_e( 'How to proceed', 'glovario' ); ?></summary>
										<?php if ( 'not_linked' === $row['reason'] && isset( $linked[ $row['key'] ] ) ) : ?>
										<p><?php esc_html_e( 'This variable is already linked. Choose Convert imported variables to scan the references again.', 'glovario' ); ?></p>
									<?php else : ?>
										<p><?php echo esc_html( $this->remaining_help( $row, $record ) ); ?></p>
										<?php if ( 'manual' === $row['reason'] && in_array( $record['review_reason'] ?? '', array( 'dynamic', 'markup' ), true ) ) : ?>
											<p><?php esc_html_e( 'Open the content in its editor and check how the original reference works. Create or choose a Glovario variable, then replace the reference by hand if it behaves the same way.', 'glovario' ); ?></p>
										<?php endif; ?>
									<?php endif; ?>
									</details>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	private function manual_button( $state, $record, $identifier, $key ) {
		?>
		<button type="button" class="button" aria-haspopup="dialog" data-glovario-manual hidden
			data-id="<?php echo esc_attr( $state['id'] ); ?>"
			data-step="<?php echo esc_attr( $this->assistant->step( $state ) ); ?>"
			data-identifier="<?php echo esc_attr( $identifier ); ?>"
			data-signature="<?php echo esc_attr( $record['signature'] ); ?>"
			data-label="<?php echo esc_attr( $record['label'] ); ?>"
			data-key="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Create variable manually', 'glovario' ); ?></button>
		<?php
	}

	private function remaining_help( $row, $record ) {
		if ( 'retry' === $row['reason'] ) {
			return __( 'Run the preview again to check the latest content, or open this item to replace the reference yourself.', 'glovario' );
		}
		if ( $record && ! $record['data'] ) {
			return $this->review_reason( $record['review_reason'] );
		}
		if ( 'not_linked' === $row['reason'] && $record ) {
			return __( 'This variable can be imported automatically. Choose it on the source plugin’s card.', 'glovario' );
		}
		return __( 'Open the content in its editor and check how the original reference works. Create or choose a Glovario variable, then replace the reference by hand if it behaves the same way.', 'glovario' );
	}

	private function undo_report( $state ) {
		$labels = array(
			'post' => __( 'Posts and pages restored', 'glovario' ),
			'value' => __( 'Previous variable values restored', 'glovario' ),
			'removed' => __( 'Imported variables removed', 'glovario' ),
			'unchanged' => __( 'Items left unchanged', 'glovario' ),
		);
		$statuses = array(
			'post' => __( 'Original references restored', 'glovario' ),
			'value' => __( 'Previous Glovario value restored', 'glovario' ),
			'removed' => __( 'Imported variable removed', 'glovario' ),
			'unchanged' => __( 'Not restored; no changes made', 'glovario' ),
		);
		$reasons = array(
			'post_changed' => __( 'Page edited after conversion; the newer content was kept.', 'glovario' ),
			'post_unavailable' => __( 'This content cannot be edited right now; it was not restored.', 'glovario' ),
			'missing' => __( 'This content no longer exists; nothing was restored.', 'glovario' ),
			'variable_missing' => __( 'The imported variable was removed or replaced; nothing was restored.', 'glovario' ),
			'variable_changed' => __( 'The Glovario variable changed after import; its current value and rules were kept.', 'glovario' ),
			'in_use' => __( 'The new Glovario variable is still in use, so it was not removed.', 'glovario' ),
		);
		$include_variables = 'references' !== ( $state['mode'] ?? '' );
		$metrics = array();
		foreach ( $labels as $key => $label ) {
			if ( $include_variables || in_array( $key, array( 'post', 'unchanged' ), true ) ) {
				$metrics[ $label ] = $state['undo_counts'][ $key ] ?? 0;
			}
		}
		$this->metrics( $metrics );
		$rows = array_filter(
			$state['undo_rows'] ?? array(),
			static function ( $row ) {
				return 'post' !== $row['kind'] || current_user_can( 'edit_post', $row['id'] );
			}
		);
		?>
		<section class="glovario-migration-panel">
			<h3 id="glovario-undo-details"><?php esc_html_e( 'Undo details', 'glovario' ); ?></h3>
			<?php if ( ! $include_variables ) : ?>
				<p><?php esc_html_e( 'Your imported variables are still in Glovario. Only the references changed by this conversion were eligible for restoration.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $state['undo_counts']['unchanged'] ) ) : ?>
				<p><?php esc_html_e( 'Glovario leaves items alone if they changed later, are in use, or cannot be restored safely.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php if ( count( $rows ) < array_sum( $state['undo_counts'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'The totals include items not shown in this list.', 'glovario' ); ?></p>
			<?php endif; ?>
			<?php if ( $rows ) : ?>
			<div class="glovario-migration-confirm-list glovario-migration-report" tabindex="0" role="region" aria-labelledby="glovario-undo-details">
				<table class="widefat striped">
					<thead><tr><th scope="col"><?php esc_html_e( 'Item', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'glovario' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr><td><?php echo esc_html( '' !== $row['label'] ? $row['label'] : '#' . $row['id'] ); ?></td><td><?php echo esc_html( $reasons[ $row['reason'] ?? '' ] ?? $statuses[ $row['status'] ] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>
		</section>
		<?php
	}

	private function show_undo_blocker( $blocked ) {
		?>
		<div class="notice notice-warning inline">
			<p>
				<?php echo esc_html( $blocked->get_error_message() ); ?>
				<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
					<a href="<?php echo esc_url( current_user_can( 'manage_network_plugins' ) ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Go to Plugins', 'glovario' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	private function metrics( $metrics ) {
		?>
		<div class="glovario-overview-metrics">
			<?php foreach ( $metrics as $label => $value ) : ?>
				<div class="glovario-overview-metric"><strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong><span><?php echo esc_html( $label ); ?></span></div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function deferred_button( $source, $primary, $state = array() ) {
		$this->form( 'prepare_references' );
		?>
		<input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>">
		<?php
		if ( $state ) {
			$this->state_fields( $state ); }
		?>
		<?php submit_button( __( 'Convert imported variables', 'glovario' ), $primary ? 'primary' : 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	private function form( $operation ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
		<?php
	}

	private function state_fields( $state ) {
		?>
		<input type="hidden" name="migration_id" value="<?php echo esc_attr( $state['id'] ); ?>">
		<input type="hidden" name="step" value="<?php echo esc_attr( $this->assistant->step( $state ) ); ?>">
		<?php
	}

	private function button( $state, $operation, $label, $primary = false, $auto = false ) {
		$this->form( $operation );
		$this->state_fields( $state );
		?>
			<button type="submit" class="button <?php echo $primary ? 'button-primary' : ''; ?>" <?php echo $auto ? 'data-glovario-migration-auto' : ''; ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	private function undo_description( $state, $source ) {
		?>
		<?php if ( $state['converted'] ) : ?>
			<p>
			<?php
			/* translators: %s: original plugin name. */
			printf( esc_html__( 'Glovario will put the original references back in the affected posts and pages. Those places will use %s again. Make sure that plugin is active and still has the values you want to show.', 'glovario' ), esc_html( $source ) );
			?>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'No posts or pages will be changed.', 'glovario' ); ?></p>
		<?php endif; ?>
		<?php if ( 'references' === ( $state['mode'] ?? '' ) ) : ?>
			<p><?php esc_html_e( 'Glovario will leave the imported variables unchanged.', 'glovario' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Glovario will remove variables added by this import and put back any Glovario values it replaced. It will keep new variables that are already in use.', 'glovario' ); ?></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Your later edits and the data saved in the original plugin stay as they are.', 'glovario' ); ?></p>
		<?php
	}

	private function confirm( $state, $operation, $label, $primary, $items, $references, $posts ) {
		$id = 'glovario-approve-' . $operation;
		$sources = $this->assistant->sources();
		$source = $sources[ $state['source'] ]::NAME;
		$undo = in_array( $operation, array( 'undo', 'undo_previous' ), true );
		$blocked = $undo ? $this->assistant->undo_blocker( $state ) : null;
		?>
		<details class="glovario-migration-confirm" data-glovario-migration-confirm>
			<summary class="button <?php echo $primary ? 'button-primary' : ''; ?>"><?php echo esc_html( $label ); ?>…</summary>
			<div class="glovario-migration-confirm-body" data-glovario-migration-confirm-body>
				<h3 id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></h3>
				<?php if ( $undo ) : ?>
					<?php
					$this->undo_description( $state, $source );
					if ( $blocked ) {
						$this->show_undo_blocker( $blocked );
					}
					?>
				<?php else : ?>
					<?php if ( $items ) : ?>
						<p>
						<?php
						/* translators: %d: variable records that will be imported or overwritten. */
						printf( esc_html__( 'Variables to import: %d', 'glovario' ), (int) $items );
						?>
						</p>
						<div class="glovario-migration-confirm-list" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Variables to import', 'glovario' ); ?>">
							<table class="widefat striped">
								<thead><tr><th scope="col"><?php esc_html_e( 'Variable', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Source plugin', 'glovario' ); ?></th></tr></thead>
								<tbody>
								<?php foreach ( $state['items'] as $item ) : ?>
									<?php if ( 'skip' !== $item['operation'] ) : ?>
										<tr><td><strong><?php echo esc_html( $item['data']['label'] ); ?></strong><br><code><?php echo esc_html( $item['data']['variable_key'] ); ?></code></td><td><?php echo esc_html( $source ); ?></td></tr>
									<?php endif; ?>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
					<p>
					<?php
					if ( $references ) {
						/* translators: 1: references to convert, 2: affected posts and pages. */
						printf( esc_html__( 'References to convert: %1$d · Posts and pages: %2$d', 'glovario' ), (int) $references, (int) $posts );
					} else {
						esc_html_e( 'No posts or pages will be changed.', 'glovario' );
					}
					?>
					</p>
					<?php if ( $references ) : ?>
						<p>
						<?php
						/* translators: %s: original plugin name. */
						printf( esc_html__( 'Glovario will replace the listed shortcodes or other references from %s with Glovario shortcodes. Glovario will then display the content in those places on your site.', 'glovario' ), esc_html( $source ) );
						?>
						</p>
						<p><?php esc_html_e( 'You can undo this from the result screen to put the original references back.', 'glovario' ); ?></p>
					<?php endif; ?>
					<?php if ( $items && 'overwrite' === $state['strategy'] ) : ?>
						<p><?php esc_html_e( 'Existing variables marked Overwrite in the preview will be replaced.', 'glovario' ); ?></p>
					<?php elseif ( $items ) : ?>
						<p><?php esc_html_e( 'Existing variables will not be overwritten.', 'glovario' ); ?></p>
					<?php endif; ?>
					<p><?php esc_html_e( 'The source plugin and its data will remain unchanged.', 'glovario' ); ?></p>
					<?php $this->previous_undo_notice(); ?>
				<?php endif; ?>
				<?php $this->form( $operation ); ?>
					<?php $this->state_fields( $state ); ?>
					<input type="hidden" name="confirm" value="1">
					<div class="glovario-migration-actions">
						<button type="button" class="button" hidden data-glovario-migration-close><?php echo $undo ? esc_html__( 'Cancel', 'glovario' ) : esc_html__( 'Back to preview', 'glovario' ); ?></button>
						<?php
						if ( ! $blocked ) {
							submit_button( $label, 'primary', 'submit', false );
						}
						?>
					</div>
				</form>
			</div>
		</details>
		<?php
	}

	private function previous_undo_notice() {
		$previous = $this->assistant->last_result();
		if ( empty( $previous['journal'] ) ) {
			return;
		}
		$sources = $this->assistant->sources();
		$source = $sources[ $previous['source'] ] ?? null;
		if ( ! $source ) {
			return;
		}
		$type = 'references' === ( $previous['mode'] ?? '' ) ? __( 'Conversion complete', 'glovario' ) : ( $previous['convert'] ? __( 'Migration complete', 'glovario' ) : __( 'Variables imported', 'glovario' ) );
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $previous['expires'] - 7 * DAY_IN_SECONDS );
		$link = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" data-glovario-previous-window aria-label="%2$s">%3$s</a>',
			esc_url( self::url( array( 'previous' => $previous['id'] ) ) ),
			esc_attr__( 'Review the previous migration (opens in a new window)', 'glovario' ),
			esc_html( $date )
		);
		?>
		<div class="glovario-migration-panel">
			<p><strong><?php esc_html_e( 'Previous migration:', 'glovario' ); ?></strong>
				<?php echo esc_html( implode( ' · ', array( $source::NAME, $type ) ) ); ?>
			</p>
			<p>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: linked date and time of the previous operation. */
					esc_html__( 'Glovario keeps one undo at a time. If you apply new changes, you will no longer be able to undo the operation from %s. Its variables and page changes will stay in place. Do you want to proceed?', 'glovario' ),
					$link
				),
				array(
					'a' => array(
						'href' => true,
						'target' => true,
						'rel' => true,
						'data-glovario-previous-window' => true,
						'aria-label' => true,
					),
				)
			);
			?>
			</p>
		</div>
		<?php
	}

	public function submit() {
		$this->guard();
		check_admin_referer( self::ACTION );
		$operation = $this->input( $_POST, 'operation' );
		$source = '';
		$previous = '';
		$id = $this->input( $_POST, 'migration_id' );
		$step = $this->input( $_POST, 'step' );
		if ( 'prepare' === $operation ) {
			$source = sanitize_key( $this->input( $_POST, 'source' ) );
			$selected = $this->posted_signatures( 'selected' );
			$all = '1' === $this->input( $_POST, 'all' );
			$strategy = $this->input( $_POST, 'strategy' );
			$result = $id
				? $this->assistant->revise_selection( $id, $step, $this->posted_signatures( 'visible' ), $selected, $all, $strategy )
				: $this->assistant->prepare( $source, $selected, $all, $strategy, true );
		} elseif ( 'prepare_references' === $operation ) {
			$active = $id ? $this->assistant->state() : array();
			$exit_action = 'preview' === ( $active['phase'] ?? '' ) ? 'discard' : 'leave';
			$result = $id ? $this->assistant->advance( $id, $step, $exit_action ) : true;
			if ( ! is_wp_error( $result ) ) {
				$result = $this->assistant->prepare_references( $this->input( $_POST, 'source' ) );
			}
		} elseif ( 'refresh_preview' === $operation ) {
			$result = $this->assistant->refresh_preview( $id, $step );
		} elseif ( in_array( $operation, array( 'undo_previous', 'continue_previous' ), true ) ) {
			if ( 'undo_previous' === $operation && '1' !== $this->input( $_POST, 'confirm' ) ) {
				wp_die( esc_html__( 'Confirm this action before continuing.', 'glovario' ), '', array( 'response' => 400 ) );
			}
			$previous = $id;
			$result = $this->assistant->advance_archived( $id, $step, $operation );
		} elseif ( 'reopen' === $operation ) {
			$result = $this->assistant->reopen_result();
		} else {
			if ( in_array( $operation, array( 'apply', 'apply_values', 'undo' ), true ) && '1' !== $this->input( $_POST, 'confirm' ) ) {
				wp_die( esc_html__( 'Confirm this action before continuing.', 'glovario' ), '', array( 'response' => 400 ) );
			}
			$result = $this->assistant->advance( $id, $step, $operation );
		}
		if ( is_wp_error( $result ) && 'migration_preview_stale' !== $result->get_error_code() ) {
			set_transient( $this->flash_key( $previous ), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
		$redirect = $previous ? array( 'previous' => $previous ) : ( $source ? array( 'source' => $source ) : array() );
		wp_safe_redirect( self::url( $redirect ) );
		exit;
	}

	private function input( $request, $key ) {
		return isset( $request[ $key ] ) && is_string( $request[ $key ] ) ? sanitize_text_field( wp_unslash( $request[ $key ] ) ) : '';
	}

	private function posted_signatures( $key ) {
		$valid = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Called only after nonce verification; each fingerprint is validated below.
		$posted = isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
		foreach ( array_slice( $posted, 0, MigrationAssistant::MAX_SELECTION + 1 ) as $signature ) {
			if ( is_string( $signature ) && preg_match( '/^[a-f0-9]{64}$/D', $signature ) ) {
				$valid[] = $signature;
			}
		}
		return array_unique( $valid );
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Site Variables.', 'glovario' ), '', array( 'response' => 403 ) );
		}
	}

	private function flash_key( $previous = '' ) {
		return 'glovario_migration_notice_' . get_current_user_id() . ( '' === $previous ? '' : '_' . md5( $previous ) );
	}
}
