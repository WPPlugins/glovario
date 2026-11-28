<?php

namespace Glovario\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Who may change Site Variable values.
 *
 * Administrators (manage_options) manage everything. Any other user with the
 * glovario_edit_variable_values capability, granted by a role manager or by an
 * extension, can change the values of variables they are allowed
 * to edit, but not keys, types, categories, rules, or settings.
 */
final class Capabilities {
	const EDIT_VALUES = 'glovario_edit_variable_values';

	public function register() {
		add_filter( 'user_has_cap', array( $this, 'administrators_edit_values' ) );
	}

	public function administrators_edit_values( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::EDIT_VALUES ] = true;
		}
		return $allcaps;
	}

	/**
	 * Whether the current user may change this variable's values.
	 *
	 * @param array $variable Variable row.
	 * @return bool
	 */
	public static function can_edit_variable( $variable ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( ! current_user_can( self::EDIT_VALUES ) || ! is_array( $variable ) ) {
			return false;
		}
		/**
		 * Filters whether a non-administrator may edit a variable's values.
		 *
		 * @param bool  $can      Whether editing is allowed.
		 * @param array $variable Variable row.
		 * @param int   $user_id  Current user ID.
		 */
		return (bool) apply_filters( 'glovario_user_can_edit_variable', true, $variable, get_current_user_id() );
	}
}
