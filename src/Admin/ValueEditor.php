<?php

namespace Glovario\Admin;

use Glovario\Domain\Renderer;
use Glovario\Domain\TypeRegistry;
use Glovario\Repository\RuleRepository;
use Glovario\Repository\VariableRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Value-only editing screen for users with glovario_edit_variable_values who are
 * not administrators: they can update a variable's value and the values of its
 * existing alternative-value rules, nothing else.
 */
final class ValueEditor {
	const LIST_LIMIT = 500;

	private $variables;
	private $types;
	private $rules;

	public function __construct( VariableRepository $variables, TypeRegistry $types, RuleRepository $rules ) {
		$this->variables = $variables;
		$this->types     = $types;
		$this->rules     = $rules;
	}

	public function register() {
		add_action( 'admin_post_glovario_save_variable_values', array( $this, 'save' ) );
	}

	public function page() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		if ( $id && isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
			$variable = $this->variables->find( $id );
			if ( $variable && Capabilities::can_edit_variable( $variable ) ) {
				$this->form( $variable );
				return;
			}
		}
		$this->listing();
	}

	private function editable_variables() {
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		return array_values(
			array_filter(
				$this->variables->all(
					array(
						'number' => self::LIST_LIMIT,
						'search' => $search,
					)
				),
				array( Capabilities::class, 'can_edit_variable' )
			)
		);
	}

	private function listing() {
		$variables = $this->editable_variables();
		$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		?>
		<h1><?php esc_html_e( 'Site Variables', 'glovario' ); ?></h1>
		<p><?php esc_html_e( 'Update the values your site administrator has made editable for you. Changes appear everywhere the variable is used.', 'glovario' ); ?></p>
		<form method="get" class="search-form">
			<input type="hidden" name="page" value="glovario">
			<p class="search-box"><label class="screen-reader-text" for="glovario-value-search"><?php esc_html_e( 'Search variables', 'glovario' ); ?></label><input type="search" id="glovario-value-search" name="s" value="<?php echo esc_attr( $search ); ?>"> <?php submit_button( __( 'Search', 'glovario' ), '', '', false ); ?></p>
		</form>
		<?php if ( ! $variables ) : ?>
			<p><?php esc_html_e( 'There are no variables you can edit.', 'glovario' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'Label', 'glovario' ); ?></th><th scope="col"><?php esc_html_e( 'Current value', 'glovario' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'glovario' ); ?></span></th></tr></thead>
			<tbody>
			<?php
			foreach ( $variables as $variable ) :
				$edit_url = add_query_arg(
					array(
						'page'   => 'glovario',
						'action' => 'edit',
						'id'     => $variable['id'],
					),
					admin_url( 'admin.php' )
				);
				?>
				<tr>
					<td><strong><?php echo esc_html( $variable['label'] ); ?></strong><br><code><?php echo esc_html( $variable['variable_key'] ); ?></code></td>
					<td><?php echo esc_html( wp_html_excerpt( Renderer::text( $variable['value'], $variable['type'] ), 120, '…' ) ); ?></td>
					<td><a class="button" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit value', 'glovario' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function form( $variable ) {
		$rules = $this->rules->for_variable( $variable['id'] );
		?>
		<h1>
		<?php
		/* translators: %s: variable label. */
		echo esc_html( sprintf( __( 'Edit value: %s', 'glovario' ), $variable['label'] ) );
		?>
		</h1>
		<p><code><?php echo esc_html( $variable['variable_key'] ); ?></code><?php echo $variable['description'] ? ' — ' . esc_html( $variable['description'] ) : ''; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="glovario_save_variable_values">
			<input type="hidden" name="id" value="<?php echo esc_attr( $variable['id'] ); ?>">
			<?php wp_nonce_field( 'glovario_save_variable_values_' . $variable['id'] ); ?>
			<table class="form-table" role="presentation"><tbody>
				<tr><th scope="row"><label for="glovario-value"><?php esc_html_e( 'Value', 'glovario' ); ?></label></th><td>
				<?php if ( 'image' === $variable['type'] ) : ?>
					<?php ImageField::render( 'value', 'glovario-value', $variable['value'] ); ?>
				<?php else : ?>
					<textarea class="large-text" rows="4" id="glovario-value" name="value"><?php echo esc_textarea( $variable['value'] ); ?></textarea>
				<?php endif; ?>
				</td></tr>
				<?php foreach ( $rules as $rule ) : ?>
					<tr>
						<th scope="row"><label for="glovario-rule-value-<?php echo esc_attr( $rule['id'] ); ?>"><?php echo esc_html( $rule['name'] ? $rule['name'] : __( 'Unnamed rule', 'glovario' ) ); ?></label></th>
						<td>
							<?php if ( 'image' === $variable['type'] ) : ?>
								<?php ImageField::render( 'rule_values[' . absint( $rule['id'] ) . ']', 'glovario-rule-value-' . absint( $rule['id'] ), $rule['alternative_value'] ); ?>
							<?php else : ?>
								<textarea class="large-text" rows="3" id="glovario-rule-value-<?php echo esc_attr( $rule['id'] ); ?>" name="rule_values[<?php echo esc_attr( $rule['id'] ); ?>]"><?php echo esc_textarea( $rule['alternative_value'] ); ?></textarea>
							<?php endif; ?>
							<p class="description"><?php echo esc_html( $this->rule_summary( $rule ) ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody></table>
			<p class="submit glovario-form-actions">
				<?php submit_button( __( 'Save values', 'glovario' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=glovario' ) ); ?>"><?php esc_html_e( 'Cancel', 'glovario' ); ?></a>
			</p>
		</form>
		<?php
	}

	private function rule_summary( $rule ) {
		$conditions = is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
		$parts      = array();
		if ( ! empty( $conditions['locales'] ) ) {
			/* translators: %s: comma-separated locale codes. */
			$parts[] = sprintf( __( 'Languages: %s', 'glovario' ), implode( ', ', (array) $conditions['locales'] ) );
		}
		if ( ! empty( $conditions['date']['from'] ) ) {
			/* translators: %s: rule start date and time. */
			$parts[] = sprintf( __( 'From %s', 'glovario' ), str_replace( 'T', ' ', $conditions['date']['from'] ) );
		}
		if ( ! empty( $conditions['date']['until'] ) ) {
			/* translators: %s: rule end date and time. */
			$parts[] = sprintf( __( 'Until %s', 'glovario' ), str_replace( 'T', ' ', $conditions['date']['until'] ) );
		}
		if ( empty( $rule['enabled'] ) ) {
			$parts[] = __( 'Disabled', 'glovario' );
		}
		return $parts ? implode( ' · ', $parts ) : __( 'Alternative value', 'glovario' );
	}

	public function save() {
		if ( ! current_user_can( Capabilities::EDIT_VALUES ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Site Variables.', 'glovario' ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'glovario_save_variable_values_' . $id );
		$variable = $this->variables->find( $id );
		if ( ! $variable || ! Capabilities::can_edit_variable( $variable ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Site Variables.', 'glovario' ), 403 );
		}

		$result = $this->apply(
			$variable,
			isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Type-specific validation and sanitization in apply().
			isset( $_POST['rule_values'] ) && is_array( $_POST['rule_values'] ) ? wp_unslash( $_POST['rule_values'] ) : array() // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is validated in apply().
		);
		if ( is_wp_error( $result ) ) {
			$this->redirect( $result->get_error_message(), 'error', $id );
		}
		$this->redirect( __( 'Values saved.', 'glovario' ), 'success', $id );
	}

	/**
	 * Validate and store a variable's value and its existing rules' values.
	 *
	 * Only rules that already belong to the variable are updated; conditions,
	 * names, and every other field stay unchanged.
	 *
	 * @param array $variable  Variable row the user may edit.
	 * @param mixed $raw_value Submitted base value.
	 * @param array $raw_rules Submitted rule values keyed by rule ID.
	 * @return true|\WP_Error
	 */
	public function apply( $variable, $raw_value, $raw_rules ) {
		$id    = (int) $variable['id'];
		$value = $this->clean_value( $raw_value, $variable );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		$rule_values = array();
		$posted      = is_array( $raw_rules ) ? $raw_rules : array();
		foreach ( $this->rules->for_variable( $id ) as $rule ) {
			if ( ! array_key_exists( $rule['id'], $posted ) ) {
				continue;
			}
			$clean = $this->clean_value( $posted[ $rule['id'] ], $variable );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			if ( $clean !== $rule['alternative_value'] ) {
				$rule_values[ $rule['id'] ] = array( $rule, $clean );
			}
		}

		if ( $value !== $variable['value'] ) {
			$result = $this->variables->update( $id, array_merge( $variable, array( 'value' => $value ) ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( $rule_values ) {
			do_action( 'glovario_before_rule_change', $this->variables->find( $id ) );
			foreach ( $rule_values as $rule_id => list( $rule, $clean ) ) {
				$this->rules->save( array_merge( $rule, array( 'alternative_value' => $clean ) ), $rule_id );
			}
			do_action( 'glovario_after_rule_change', $id, 'rule_updated' );
		}
		return true;
	}

	private function clean_value( $raw, $variable ) {
		$raw   = is_scalar( $raw ) ? (string) $raw : '';
		$valid = $this->types->validate( $raw, $variable['type'] );
		return is_wp_error( $valid ) ? $valid : $this->types->sanitize( $raw, $variable['type'] );
	}

	private function redirect( $message, $type, $id ) {
		set_transient(
			'glovario_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'glovario',
					'action' => 'edit',
					'id'     => $id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
