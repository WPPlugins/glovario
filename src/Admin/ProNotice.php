<?php

namespace Glovario\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Feedback invitation shown on the variable list and Locale Settings.
 */
final class ProNotice {
	/**
	 * Feedback form in the administrator's language.
	 *
	 * @return array{url: string, label: string}|null
	 */
	public static function link() {
		/**
		 * Filters whether the feedback invitation is shown.
		 *
		 * @param bool $show Whether to show the invitation.
		 */
		$show = apply_filters( 'glovario_show_feedback_invitation', true );
		if ( ! $show ) {
			return null;
		}
		$url = glovario_get_pro_waitlist_url();
		return $url ? array(
			'url'   => $url,
			'label' => __( 'Share your feedback', 'glovario' ),
		) : null;
	}

	/**
	 * Print the invitation panel, or nothing when no form is available.
	 */
	public static function render() {
		$link = self::link();
		if ( ! $link ) {
			return;
		}
		?>
		<div class="glovario-pro-note">
			<h2><?php esc_html_e( 'Want more?', 'glovario' ); ?></h2>
			<p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'Tell us what you would like next and help shape a future Glovario Pro.', 'glovario' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $link['label'] ); ?></a></p>
		</div>
		<?php
	}
}
