<?php

namespace Glovario\Admin;

use Glovario\Domain\Renderer;
use Glovario\Domain\TypeRegistry;
use Glovario\Locale\LocaleCatalog;
use Glovario\Locale\LocaleManager;
use Glovario\Repository\RuleRepository;
use Glovario\Repository\VariableRepository;
use Glovario\Rules\RuleEngine;

defined( 'ABSPATH' ) || exit;

/**
 * Editor for a variable's alternative values: scheduled and language-specific
 * values; extensions can add further conditions through hooks.
 */
final class RuleAdmin {
	/** Language choice that keeps the languages already stored on a rule. */
	const KEEP_LOCALES = '__keep';

	private $variables;
	private $types;
	private $rules;
	private $locales;

	public function __construct( VariableRepository $variables, TypeRegistry $types, RuleRepository $rules, LocaleManager $locales ) {
		$this->variables = $variables;
		$this->types     = $types;
		$this->rules     = $rules;
		$this->locales   = $locales;
	}

	public function register() {
		add_action( 'glovario_admin_after_variable_form', array( $this, 'rules_panel' ) );
		add_action( 'admin_post_glovario_save_rule', array( $this, 'save_rule' ) );
		add_action( 'admin_post_glovario_delete_rule', array( $this, 'delete_rule' ) );
	}

	public function rules_panel( $variable ) {
		if ( empty( $variable['id'] ) ) {
			echo '<div class="glovario-pro-note"><p>' . esc_html__( 'Save the variable before adding conditional values.', 'glovario' ) . '</p></div>';
			return;
		}
		$rules        = $this->rules->for_variable( $variable['id'] );
		$add_modal_id = 'glovario-rule-modal-new-' . absint( $variable['id'] );
		?>
		<hr>
		<section class="glovario-rules-panel" aria-labelledby="glovario-rules-heading">
			<div class="glovario-rules-header">
				<div>
					<h2 id="glovario-rules-heading"><?php esc_html_e( 'Alternative values', 'glovario' ); ?></h2>
					<p><?php esc_html_e( 'Rules are shown in evaluation order. The first matching enabled rule wins; higher numeric priority wins.', 'glovario' ); ?></p>
				</div>
				<button type="button" class="button button-primary glovario-rule-modal-open" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $add_modal_id ); ?>" data-glovario-rule-dialog="<?php echo esc_attr( $add_modal_id ); ?>"><?php esc_html_e( 'Add rule', 'glovario' ); ?></button>
			</div>
			<?php if ( $rules ) : ?>
				<p class="description">
				<?php
				printf(
					/* translators: %d: number of conditional rules. */
					esc_html( _n( '%d rule', '%d rules', count( $rules ), 'glovario' ) ),
					absint( count( $rules ) )
				);
				?>
				</p>
				<div class="glovario-rule-list">
				<?php foreach ( $rules as $rule ) : ?>
					<?php $this->rule_summary( $variable, $rule ); ?>
				<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="glovario-rule-empty">
					<h3><?php esc_html_e( 'No conditional rules yet', 'glovario' ); ?></h3>
					<p><?php esc_html_e( 'Add a rule to show a different value in another language or during a scheduled period.', 'glovario' ); ?></p>
				</div>
			<?php endif; ?>
			<?php $this->rule_dialog( $variable, null, $add_modal_id ); ?>
			<noscript><p class="notice notice-warning inline"><?php esc_html_e( 'JavaScript is required to edit conditional rules in the compact editor.', 'glovario' ); ?></p></noscript>
		</section>
		<?php
	}

	private function rule_summary( $variable, $rule ) {
		$modal_id = 'glovario-rule-modal-' . absint( $rule['id'] );
		$name     = $rule['name'] ? $rule['name'] : __( 'Unnamed rule', 'glovario' );
		$value    = wp_html_excerpt( wp_strip_all_tags( Renderer::text( $rule['alternative_value'], $variable['type'] ?? 'text' ) ), 120, '…' );
		?>
		<article class="glovario-rule-summary<?php echo empty( $rule['enabled'] ) ? ' is-disabled' : ''; ?>">
			<div class="glovario-rule-summary__main">
				<div class="glovario-rule-summary__title">
					<h3><?php echo esc_html( $name ); ?></h3>
					<span class="glovario-rule-status <?php echo empty( $rule['enabled'] ) ? 'is-disabled' : 'is-enabled'; ?>"><?php echo empty( $rule['enabled'] ) ? esc_html__( 'Disabled', 'glovario' ) : esc_html__( 'Enabled', 'glovario' ); ?></span>
				</div>
				<p class="glovario-rule-summary__value"><span><?php esc_html_e( 'Value:', 'glovario' ); ?></span> <?php echo esc_html( '' === $value ? __( '(empty)', 'glovario' ) : $value ); ?></p>
				<div class="glovario-rule-chips">
					<span class="glovario-rule-chip glovario-rule-chip--priority">
					<?php
					printf(
						/* translators: %d: rule priority. */
						esc_html__( 'Priority %d', 'glovario' ),
						(int) $rule['priority']
					);
					?>
					</span>
					<?php $this->rule_condition_chips( $rule['conditions'] ); ?>
				</div>
			</div>
			<div class="glovario-rule-summary__actions">
				<button type="button" class="button glovario-rule-modal-open" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $modal_id ); ?>" data-glovario-rule-dialog="<?php echo esc_attr( $modal_id ); ?>"><?php esc_html_e( 'Edit', 'glovario' ); ?></button>
				<form class="glovario-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="glovario_delete_rule"><input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
					<?php wp_nonce_field( 'glovario_delete_rule_' . $rule['id'] ); ?>
					<button type="submit" class="button-link-delete glovario-confirm-delete" data-confirm="<?php esc_attr_e( 'Delete this rule? The variable shows its usual value again, or another matching rule.', 'glovario' ); ?>"><?php esc_html_e( 'Delete', 'glovario' ); ?></button>
				</form>
			</div>
		</article>
		<?php $this->rule_dialog( $variable, $rule, $modal_id ); ?>
		<?php
	}

	private function rule_condition_chips( $conditions ) {
		$conditions = wp_parse_args(
			(array) $conditions,
			array(
				'date'       => array(),
				'auth'       => 'everyone',
				'roles'      => array(),
				'post_types' => array(),
				'post_ids'   => array(),
				'locales'    => array(),
			)
		);
		$specific   = false;
		foreach ( (array) $conditions['locales'] as $locale ) {
			$specific = true;
			?>
			<span class="glovario-rule-chip glovario-rule-chip--locale"><span class="glovario-locale-flag" data-glovario-locale-flag="<?php echo esc_attr( $locale ); ?>" aria-hidden="true"></span><span data-glovario-locale-label="<?php echo esc_attr( $locale ); ?>"><?php echo esc_html( $locale ); ?></span></span>
			<?php
		}
		$date = wp_parse_args(
			(array) $conditions['date'],
			array(
				'from' => '',
				'until' => '',
			)
		);
		if ( $date['from'] ) {
			$specific = true;
			/* translators: %s: rule start date and time. */
			$this->rule_chip( sprintf( __( 'From %s', 'glovario' ), str_replace( 'T', ' ', $date['from'] ) ) );
		}
		if ( $date['until'] ) {
			$specific = true;
			/* translators: %s: rule end date and time. */
			$this->rule_chip( sprintf( __( 'Until %s', 'glovario' ), str_replace( 'T', ' ', $date['until'] ) ) );
		}
		$auth_labels = array(
			'logged_in'  => __( 'Logged-in visitors', 'glovario' ),
			'logged_out' => __( 'Logged-out visitors', 'glovario' ),
		);
		if ( isset( $auth_labels[ $conditions['auth'] ] ) ) {
			$specific = true;
			$this->rule_chip( $auth_labels[ $conditions['auth'] ] );
		}
		if ( $conditions['roles'] ) {
			$specific = true;
			$role_names = wp_roles()->get_names();
			$labels     = array_map(
				static function ( $role ) use ( $role_names ) {
					return isset( $role_names[ $role ] ) ? translate_user_role( $role_names[ $role ] ) : $role;
				},
				(array) $conditions['roles']
			);
			/* translators: %s: comma-separated user role names. */
			$this->rule_chip( sprintf( __( 'Roles: %s', 'glovario' ), implode( ', ', $labels ) ) );
		}
		if ( $conditions['post_types'] ) {
			$specific = true;
			$labels   = array_map(
				static function ( $post_type ) {
					$object = get_post_type_object( $post_type );
					return $object ? $object->labels->singular_name : $post_type;
				},
				(array) $conditions['post_types']
			);
			/* translators: %s: comma-separated post type names. */
			$this->rule_chip( sprintf( __( 'Content: %s', 'glovario' ), implode( ', ', $labels ) ) );
		}
		if ( $conditions['post_ids'] ) {
			$specific = true;
			/* translators: %s: comma-separated post IDs. */
			$this->rule_chip( sprintf( __( 'IDs: %s', 'glovario' ), implode( ', ', array_map( 'absint', (array) $conditions['post_ids'] ) ) ) );
		}
		/**
		 * Filters extra labels shown on a rule in the alternative values list.
		 *
		 * @param string[] $chips      Labels.
		 * @param array    $conditions Rule conditions.
		 */
		foreach ( (array) apply_filters( 'glovario_rule_summary_chips', array(), $conditions ) as $chip ) {
			$specific = true;
			$this->rule_chip( (string) $chip );
		}
		if ( RuleEngine::has_audience_conditions( $conditions ) && ! apply_filters( 'glovario_rule_audience_conditions_supported', false ) ) {
			$this->rule_chip( __( 'Uses conditions that are not applied', 'glovario' ) );
		}
		if ( ! $specific ) {
			$this->rule_chip( __( 'All visitors, content, dates, and locales', 'glovario' ) );
		}
	}

	private function rule_chip( $label ) {
		?>
		<span class="glovario-rule-chip"><?php echo esc_html( $label ); ?></span>
		<?php
	}

	private function rule_dialog( $variable, $rule, $modal_id ) {
		$name     = $rule && $rule['name'] ? $rule['name'] : __( 'Unnamed rule', 'glovario' );
		$title_id = $modal_id . '-title';
		?>
		<dialog id="<?php echo esc_attr( $modal_id ); ?>" class="glovario-rule-modal" aria-labelledby="<?php echo esc_attr( $title_id ); ?>">
			<div class="glovario-rule-modal__header">
				<h2 id="<?php echo esc_attr( $title_id ); ?>"><?php echo $rule ? esc_html( sprintf( /* translators: %s: rule name. */ __( 'Edit rule: %s', 'glovario' ), $name ) ) : esc_html__( 'Add conditional rule', 'glovario' ); ?></h2>
				<button type="button" class="glovario-rule-modal-close glovario-rule-modal__close" aria-label="<?php esc_attr_e( 'Close rule editor', 'glovario' ); ?>"><span aria-hidden="true">×</span></button>
			</div>
			<div class="glovario-rule-modal__body">
				<?php $this->rule_form( $variable, $rule ); ?>
			</div>
		</dialog>
		<?php
	}

	private function rule_form( $variable, $rule ) {
		$defaults   = array(
			'id'                => 0,
			'name'              => '',
			'alternative_value' => '',
			'enabled'           => 1,
			'priority'          => 10,
			'conditions'        => array(
				'date'       => array(
					'from'  => '',
					'until' => '',
				),
				'auth'       => 'everyone',
				'roles'      => array(),
				'post_types' => array(),
				'post_ids'   => array(),
				'locales'    => array(),
			),
		);
		$rule       = wp_parse_args( $rule ? $rule : array(), $defaults );
		$c          = wp_parse_args( $rule['conditions'], $defaults['conditions'] );
		$roles      = wp_roles()->get_names();
		$post_types = get_post_types( array( 'show_ui' => true ), 'objects' );
		?>
		<form class="glovario-rule-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="glovario_save_rule"><input type="hidden" name="variable_id" value="<?php echo esc_attr( $variable['id'] ); ?>"><input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
			<?php wp_nonce_field( 'glovario_save_rule_' . $variable['id'] ); ?>
			<p><label><?php esc_html_e( 'Rule name', 'glovario' ); ?><br><input class="regular-text" type="text" name="rule_name" value="<?php echo esc_attr( $rule['name'] ); ?>"></label></p>
			<?php if ( 'image' === $variable['type'] ) : ?>
				<div class="glovario-field"><span class="glovario-field__label"><?php esc_html_e( 'Alternative value', 'glovario' ); ?></span><?php ImageField::render( 'alternative_value', 'glovario-rule-' . absint( $rule['id'] ) . '-image', $rule['alternative_value'] ); ?></div>
			<?php else : ?>
				<p><label><?php esc_html_e( 'Alternative value', 'glovario' ); ?><br><textarea class="large-text" rows="3" name="alternative_value"><?php echo esc_textarea( $rule['alternative_value'] ); ?></textarea></label></p>
			<?php endif; ?>
			<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $rule['enabled'], 1 ); ?>> <?php esc_html_e( 'Enabled', 'glovario' ); ?></label></p>
			<p><label><?php esc_html_e( 'Priority', 'glovario' ); ?> <input type="number" name="priority" value="<?php echo esc_attr( $rule['priority'] ); ?>"></label> <span class="description"><?php esc_html_e( 'Higher numbers win.', 'glovario' ); ?></span></p>
			<fieldset><legend><strong><?php esc_html_e( 'Date and time (site timezone)', 'glovario' ); ?></strong></legend>
				<label><?php esc_html_e( 'Active from', 'glovario' ); ?> <input type="datetime-local" name="date_from" value="<?php echo esc_attr( $c['date']['from'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'Active until', 'glovario' ); ?> <input type="datetime-local" name="date_until" value="<?php echo esc_attr( $c['date']['until'] ?? '' ); ?>"></label>
			</fieldset>
			<?php
			/**
			 * Renders additional condition fields.
			 *
			 * @param array $rule       Rule being edited (id 0 for a new rule).
			 * @param array $conditions Current conditions.
			 */
			do_action( 'glovario_rule_form_conditions', $rule, $c );
			$this->locale_field( $rule, $c );
			?>
			<div class="glovario-rule-modal__footer">
				<?php submit_button( $rule['id'] ? __( 'Update rule', 'glovario' ) : __( 'Add rule', 'glovario' ), 'primary', 'submit', false ); ?>
				<button type="button" class="button glovario-rule-modal-close"><?php esc_html_e( 'Cancel', 'glovario' ); ?></button>
			</div>
		</form>
		<?php
	}

	private function locale_field( $rule, $conditions ) {
		$selected = (array) $conditions['locales'];
		/**
		 * Lets an extension render its own language field.
		 *
		 * @param bool  $rendered Whether the field was rendered.
		 * @param array $rule     Rule being edited.
		 * @param array $selected Selected locales.
		 */
		if ( apply_filters( 'glovario_rule_locale_field_rendered', false, $rule, $selected ) ) {
			return;
		}
		$id       = 'glovario-rule-' . absint( $rule['id'] ) . '-locale';
		$settings = $this->locales->settings();
		$current  = 1 === count( $selected ) ? reset( $selected ) : '';
		$stored   = count( $selected ) > 1 || ( '' !== $current && $current !== $settings['default_locale'] && $current !== $settings['second_locale'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Language', 'glovario' ); ?></label><br>
			<select id="<?php echo esc_attr( $id ); ?>" name="locale">
				<option value=""><?php esc_html_e( 'Every language', 'glovario' ); ?></option>
				<option value="<?php echo esc_attr( $settings['default_locale'] ); ?>" <?php selected( $current, $settings['default_locale'] ); ?>><?php echo esc_html( ( new LocaleCatalog() )->label( $settings['default_locale'] ) ); ?></option>
				<?php if ( '' !== $settings['second_locale'] ) : ?>
					<option value="<?php echo esc_attr( $settings['second_locale'] ); ?>" <?php selected( $current, $settings['second_locale'] ); ?>><?php echo esc_html( ( new LocaleCatalog() )->label( $settings['second_locale'] ) ); ?></option>
				<?php endif; ?>
				<?php if ( $stored ) : ?>
					<?php /* translators: %s: comma-separated locale codes stored on the rule. */ ?>
					<option value="<?php echo esc_attr( self::KEEP_LOCALES ); ?>" selected><?php echo esc_html( sprintf( __( 'Keep the current languages (%s)', 'glovario' ), implode( ', ', $selected ) ) ); ?></option>
				<?php endif; ?>
			</select>
			<br><span class="description"><?php esc_html_e( 'Languages are configured under Locale Settings.', 'glovario' ); ?></span>
		</p>
		<?php
	}

	public function save_rule() {
		$this->guard();
		$variable_id = isset( $_POST['variable_id'] ) ? absint( $_POST['variable_id'] ) : 0;
		check_admin_referer( 'glovario_save_rule_' . $variable_id );
		$variable = $this->variables->find( $variable_id );
		if ( ! $variable ) {
			$this->redirect( __( 'Variable not found.', 'glovario' ), 'error' );
		}
		$rule_id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
		if ( $rule_id ) {
			$existing_rule = $this->rules->find( $rule_id );
			if ( ! $existing_rule || (int) $existing_rule['variable_id'] !== $variable_id ) {
				$this->redirect( __( 'Rule not found.', 'glovario' ), 'error' );
			}
		}
		$raw_value = isset( $_POST['alternative_value'] ) ? wp_unslash( $_POST['alternative_value'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Type-specific sanitization follows validation.
		$valid     = $this->types->validate( $raw_value, $variable['type'] );
		if ( is_wp_error( $valid ) ) {
			$this->redirect(
				$valid->get_error_message(),
				'error',
				array(
					'action' => 'edit',
					'id'     => $variable_id,
				)
			);
		}
		$value      = $this->types->sanitize( $raw_value, $variable['type'] );
		$conditions = $this->conditions_from_request( $rule_id ? $existing_rule['conditions'] : array() );
		if ( is_wp_error( $conditions ) ) {
			$this->redirect(
				$conditions->get_error_message(),
				'error',
				array(
					'action' => 'edit',
					'id'     => $variable_id,
				)
			);
		}
		do_action( 'glovario_before_rule_change', $variable );
		$result = $this->rules->save(
			array(
				'variable_id'       => $variable_id,
				'name'              => isset( $_POST['rule_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_name'] ) ) : '',
				'alternative_value' => $value,
				'enabled'           => isset( $_POST['enabled'] ),
				'priority'          => isset( $_POST['priority'] ) ? (int) $_POST['priority'] : 10,
				'conditions'        => $conditions,
			),
			$rule_id
		);
		if ( is_wp_error( $result ) ) {
			$this->redirect(
				$result->get_error_message(),
				'error',
				array(
					'action' => 'edit',
					'id'     => $variable_id,
				)
			);
		}
		do_action( 'glovario_after_rule_change', $variable_id, $rule_id ? 'rule_updated' : 'rule_created' );
		$this->redirect(
			$rule_id ? __( 'Rule updated.', 'glovario' ) : __( 'Rule created.', 'glovario' ),
			'success',
			array(
				'action' => 'edit',
				'id'     => $variable_id,
			)
		);
	}

	public function delete_rule() {
		$this->guard();
		$id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
		check_admin_referer( 'glovario_delete_rule_' . $id );
		$rule = $this->rules->find( $id );
		if ( ! $rule ) {
			$this->redirect( __( 'Rule not found.', 'glovario' ), 'error' );
		}
		$variable = $this->variables->find( $rule['variable_id'] );
		do_action( 'glovario_before_rule_change', $variable );
		$this->rules->delete( $id );
		do_action( 'glovario_after_rule_change', $variable['id'], 'rule_deleted' );
		$this->redirect(
			__( 'Rule deleted.', 'glovario' ),
			'success',
			array(
				'action' => 'edit',
				'id'     => $variable['id'],
			)
		);
	}

	private function conditions_from_request( $existing = array() ) {
		$from  = isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only by save_rule() after check_admin_referer().
		$until = isset( $_POST['date_until'] ) ? sanitize_text_field( wp_unslash( $_POST['date_until'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only by save_rule() after check_admin_referer().
		foreach ( array_filter( array( $from, $until ) ) as $date ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $date ) ) {
				return new \WP_Error( 'invalid_date', __( 'Enter valid condition dates.', 'glovario' ) );
			}
		}
		// Start from the stored conditions so saving never drops conditions this edition does not edit.
		$conditions            = is_array( $existing ) ? $existing : array();
		$conditions['version'] = 1;
		$conditions['date']    = array(
			'from'  => $from,
			'until' => $until,
		);
		// One language, or none for every language; a rule saved with other languages keeps them.
		$choice                = isset( $_POST['locale'] ) ? sanitize_text_field( wp_unslash( $_POST['locale'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only by save_rule() after check_admin_referer().
		$conditions['locales'] = self::KEEP_LOCALES === $choice ? array_values( (array) ( $conditions['locales'] ?? array() ) ) : array_filter( array( sanitize_locale_name( $choice ) ) );

		/**
		 * Filters rule conditions parsed from the rule editor.
		 *
		 * @param array $conditions Conditions to store.
		 */
		return apply_filters( 'glovario_rule_conditions_from_request', $conditions );
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to use this feature.', 'glovario' ), 403 );
		}
	}

	private function redirect( $message, $type = 'success', $args = array(), $page = 'glovario' ) {
		set_transient(
			'glovario_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}
}
