<?php

namespace Glovario\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Addresses made from titles with Site Variables.
 *
 * With title integration on, a published post titled "Call us at [glvr key=…]"
 * gets its slug from the value. When the value changes later, the slug keeps
 * the old value (as WordPress keeps every slug). This class notes such posts
 * when they are saved, lists them on the variable's edit screen once the value
 * no longer matches, and lets the administrator update their addresses or keep
 * them. Old addresses keep working: WordPress redirects the old slugs of posts
 * itself; pages (hierarchical types) get a redirect from Glovario.
 */
final class SlugFollow {
	/** Post meta: the slug noted as made from the title's variables. */
	const NOTED = '_glovario_slug_from_title';
	/** Post meta: the slug the administrator chose to keep for the current value. */
	const KEPT = '_glovario_slug_kept';
	/** Post meta (multiple): earlier slugs of a page whose address Glovario changed. */
	const OLD = '_glovario_old_slug';
	/** Option: set while any page has an earlier address, so 404s skip the lookup otherwise. */
	const HAS_REDIRECTS = 'glovario_has_page_redirects';
	/** Option: posts published before this feature were noted once. */
	const BACKFILLED = 'glovario_slug_notes_backfilled';

	private $titles;

	public function __construct( TitleShortcodes $titles ) {
		$this->titles = $titles;
	}

	public function register() {
		add_action( 'save_post', array( $this, 'note' ), 20, 2 );
		add_action( 'template_redirect', array( $this, 'redirect_old_page_slug' ), 1 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_post_glovario_follow_slugs', array( $this, 'handle' ) );
		add_action( 'admin_init', array( $this, 'backfill' ) );
		add_filter( 'glovario_variable_saved_redirect_args', array( $this, 'ask_after_save' ), 10, 2 );
	}

	/**
	 * After a value change, open the variable's screen when addresses were
	 * made from the earlier value, so the question comes at once.
	 *
	 * @param array $args     Query arguments for the Site Variables screen.
	 * @param array $variable Saved variable.
	 * @return array
	 */
	public function ask_after_save( $args, $variable ) {
		if ( is_array( $variable ) && ! empty( $variable['variable_key'] ) && $this->outdated( $variable['variable_key'] ) ) {
			return array(
				'action' => 'edit',
				'id'     => absint( $variable['id'] ),
			);
		}
		return $args;
	}

	/**
	 * Note, once, the posts published before this feature whose slug still
	 * matches their title's current values.
	 */
	public function backfill() {
		if ( ! self::enabled() || get_option( self::BACKFILLED ) ) {
			return;
		}
		// Marked before the loop on purpose: if a theme's filter fails while titles
		// are resolved, retrying would fail again on every admin page.
		update_option( self::BACKFILLED, '1', false );
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ( 'revision', 'nav_menu_item' ) AND post_title LIKE %s LIMIT 500", '%' . $wpdb->esc_like( '[glvr' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && '' === get_post_meta( $post->ID, self::NOTED, true ) && self::same_slug( $post->post_name, $this->expected_slug( $post ) ) ) {
				update_post_meta( $post->ID, self::NOTED, $post->post_name );
			}
		}
	}

	private static function enabled() {
		return '1' === get_option( TitleShortcodes::OPTION, '0' );
	}

	/**
	 * The slug the title gives today, before WordPress makes it unique.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function expected_slug( $post ) {
		return sanitize_title( $this->titles->plain( $post->post_title, $post ) );
	}

	private static function same_slug( $slug, $expected ) {
		return '' !== $expected && ( $slug === $expected || 1 === preg_match( '/^' . preg_quote( $expected, '/' ) . '-\d+$/', $slug ) );
	}

	/**
	 * Note a published post whose slug was made from a title with variables;
	 * forget it once the slug was edited by hand.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function note( $post_id, $post ) {
		$this->release_slug( $post );
		if ( ! self::enabled() || wp_is_post_revision( $post_id ) || ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}
		$noted = get_post_meta( $post_id, self::NOTED, true );
		if ( false === strpos( $post->post_title, '[glvr' ) ) {
			if ( '' !== $noted ) {
				delete_post_meta( $post_id, self::NOTED );
			}
			return;
		}
		if ( self::same_slug( $post->post_name, $this->expected_slug( $post ) ) ) {
			update_post_meta( $post_id, self::NOTED, $post->post_name );
		} elseif ( $noted !== $post->post_name ) {
			delete_post_meta( $post_id, self::NOTED );
		}
	}

	/**
	 * A page that takes an address back (for example when a variable returns to
	 * its earlier value: /abc, then /abcd, then /abc again) must not keep a
	 * redirect from that address, or /abc would point to /abcd while /abcd
	 * points to /abc. Remove the address from every page's earlier addresses,
	 * as WordPress does for posts.
	 *
	 * @param \WP_Post $post Saved post.
	 */
	private function release_slug( $post ) {
		if ( $post instanceof \WP_Post && '' !== $post->post_name && 'publish' === $post->post_status && is_post_type_hierarchical( $post->post_type ) && get_option( self::HAS_REDIRECTS ) ) {
			delete_metadata( 'post', 0, self::OLD, $post->post_name, true );
			if ( ! self::page_redirects() ) {
				delete_option( self::HAS_REDIRECTS );
			}
		}
	}

	/**
	 * The page redirects Glovario answers: each earlier address with the page's
	 * current one, for the data-retention setting (deleting all data removes
	 * them, so site owners can recreate them elsewhere).
	 *
	 * @return array[] Each with from and to (absolute URLs).
	 */
	public static function page_redirects() {
		global $wpdb;
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id", self::OLD ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirects = array();
		foreach ( $rows as $row ) {
			$to = get_permalink( (int) $row->post_id );
			if ( ! $to || 'publish' !== get_post_status( (int) $row->post_id ) ) {
				continue;
			}
			$path        = untrailingslashit( (string) wp_parse_url( $to, PHP_URL_PATH ) );
			$parent      = substr( $path, 0, (int) strrpos( $path, '/' ) );
			$redirects[] = array(
				'from' => home_url( user_trailingslashit( $parent . '/' . $row->meta_value ) ),
				'to'   => $to,
			);
		}
		return $redirects;
	}

	/**
	 * Posts whose address was made from an earlier value of a variable.
	 *
	 * @param string $key Variable key.
	 * @return array[] Each with post, old (slug), and new (proposed slug).
	 */
	public function outdated( $key ) {
		if ( ! self::enabled() ) {
			return array();
		}
		global $wpdb;
		$found = array();
		// Every noted post whose title names this variable; the key is checked exactly below.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A join WP_Query cannot express (meta key plus title match); runs on a variable's edit screen only.
			$wpdb->prepare(
				"SELECT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_title LIKE %s ORDER BY p.ID",
				$wpdb->posts,
				$wpdb->postmeta,
				self::NOTED,
				'%' . $wpdb->esc_like( $key ) . '%'
			)
		);
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			if ( ! in_array( $key, $this->keys_in( $post->post_title ), true ) || get_post_meta( $post->ID, self::NOTED, true ) !== $post->post_name ) {
				continue;
			}
			$expected = $this->expected_slug( $post );
			if ( '' === $expected || self::same_slug( $post->post_name, $expected ) || get_post_meta( $post->ID, self::KEPT, true ) === $expected ) {
				continue;
			}
			$found[] = array(
				'post' => $post,
				'old'  => $post->post_name,
				'new'  => wp_unique_post_slug( $expected, $post->ID, 'publish', $post->post_type, $post->post_parent ),
			);
		}
		return $found;
	}

	private function keys_in( $title ) {
		if ( ! preg_match_all( '/' . get_shortcode_regex( array( 'glvr' ) ) . '/', $title, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$keys = array();
		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] );
			if ( is_array( $attributes ) && ! empty( $attributes['key'] ) ) {
				$keys[] = sanitize_key( $attributes['key'] );
			}
		}
		return $keys;
	}

	/**
	 * Give the listed posts the address of the current value.
	 *
	 * @param string $key Variable key.
	 * @return int Number of addresses updated.
	 */
	public function update( $key ) {
		$updated = 0;
		foreach ( $this->outdated( $key ) as $item ) {
			$post = $item['post'];
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			if ( is_post_type_hierarchical( $post->post_type ) && ! in_array( $item['old'], get_post_meta( $post->ID, self::OLD ), true ) ) {
				// WordPress redirects old slugs of posts, not of pages.
				add_post_meta( $post->ID, self::OLD, $item['old'] );
				update_option( self::HAS_REDIRECTS, '1', true );
			}
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'        => $post->ID,
						'post_name' => $item['new'],
					)
				),
				true
			);
			if ( ! is_wp_error( $result ) ) {
				update_post_meta( $post->ID, self::NOTED, $item['new'] );
				delete_post_meta( $post->ID, self::KEPT );
				++$updated;
			}
		}
		return $updated;
	}

	/**
	 * Keep the listed addresses until the value changes again.
	 *
	 * @param string $key Variable key.
	 */
	public function keep( $key ) {
		foreach ( $this->outdated( $key ) as $item ) {
			if ( current_user_can( 'edit_post', $item['post']->ID ) ) {
				update_post_meta( $item['post']->ID, self::KEPT, $this->expected_slug( $item['post'] ) );
			}
		}
	}

	/**
	 * Send a request for an earlier address of a page to the page.
	 */
	public function redirect_old_page_slug() {
		if ( ! is_404() || ! get_option( self::HAS_REDIRECTS ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$slug = sanitize_title( basename( $path ) );
		if ( '' === $slug ) {
			return;
		}
		$pages = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'publish',
				'meta_key'    => self::OLD, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only on 404s while redirects exist (HAS_REDIRECTS option).
				'meta_value'  => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same lookup: the earlier slug of a page.
				'numberposts' => 20,
			)
		);
		foreach ( $pages as $page ) {
			// The earlier address must match the whole path: child pages with the
			// same slug under different parents are different addresses.
			$current = trim( (string) wp_parse_url( get_permalink( $page ), PHP_URL_PATH ), '/' );
			$parent  = false === strrpos( $current, '/' ) ? '' : substr( $current, 0, strrpos( $current, '/' ) + 1 );
			if ( $parent . $slug === $path && $current !== $path ) {
				wp_safe_redirect( get_permalink( $page ), 301, 'Glovario' );
				exit;
			}
		}
	}

	/**
	 * On a variable's edit screen: the addresses made from its earlier value.
	 */
	public function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing and result flags.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'glovario' !== $page || 'edit' !== $action ) {
			return;
		}
		$result   = isset( $_GET['glovario_slugs'] ) ? sanitize_key( wp_unslash( $_GET['glovario_slugs'] ) ) : '';
		$variable = \Glovario\Plugin::instance()->repository()->find( absint( $_GET['id'] ?? 0 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'updated' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Addresses updated. The old ones redirect to the new ones.', 'glovario' ) . '</p></div>';
		} elseif ( 'kept' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Addresses kept. You will be asked again after the next change.', 'glovario' ) . '</p></div>';
		}
		$outdated = $variable ? $this->outdated( $variable['variable_key'] ) : array();
		if ( ! $outdated ) {
			return;
		}
		?>
		<div class="notice notice-warning glovario-slug-follow">
			<p><strong>
				<?php
				/* translators: %s: number of posts. */
				echo esc_html( sprintf( _n( 'The address of %s post was made from an earlier value of this variable.', 'The addresses of %s posts were made from an earlier value of this variable.', count( $outdated ), 'glovario' ), number_format_i18n( count( $outdated ) ) ) );
				?>
			</strong></p>
			<ul class="glovario-slug-follow__list">
				<?php foreach ( array_slice( $outdated, 0, 50 ) as $item ) : ?>
					<li><a href="<?php echo esc_url( get_permalink( $item['post'] ) ); ?>"><?php echo esc_html( $this->titles->plain( $item['post']->post_title, $item['post'] ) ); ?></a>: <code><?php echo esc_html( $item['old'] ); ?></code> &rarr; <code><?php echo esc_html( $item['new'] ); ?></code></li>
				<?php endforeach; ?>
				<?php if ( count( $outdated ) > 50 ) : ?>
					<?php /* translators: %s: number of further addresses not listed. */ ?>
					<li><?php echo esc_html( sprintf( __( 'And %s more.', 'glovario' ), number_format_i18n( count( $outdated ) - 50 ) ) ); ?></li>
				<?php endif; ?>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="glovario-form-actions">
				<input type="hidden" name="action" value="glovario_follow_slugs">
				<input type="hidden" name="variable_id" value="<?php echo esc_attr( $variable['id'] ); ?>">
				<?php wp_nonce_field( 'glovario_follow_slugs_' . $variable['id'] ); ?>
				<button type="submit" class="button button-primary" name="choice" value="update"><?php esc_html_e( 'Update addresses', 'glovario' ); ?></button>
				<button type="submit" class="button" name="choice" value="keep"><?php esc_html_e( 'Keep current addresses', 'glovario' ); ?></button>
				<span class="description"><?php esc_html_e( 'Old addresses keep working: they redirect to the new ones.', 'glovario' ); ?></span>
			</form>
		</div>
		<?php
	}

	public function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Site Variables.', 'glovario' ), 403 );
		}
		$id = isset( $_POST['variable_id'] ) ? absint( $_POST['variable_id'] ) : 0;
		check_admin_referer( 'glovario_follow_slugs_' . $id );
		$variable = \Glovario\Plugin::instance()->repository()->find( $id );
		$choice   = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		if ( $variable && 'update' === $choice ) {
			$this->update( $variable['variable_key'] );
		} elseif ( $variable ) {
			$this->keep( $variable['variable_key'] );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'glovario',
					'action'    => 'edit',
					'id'        => $id,
					'glovario_slugs' => 'update' === $choice ? 'updated' : 'kept',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
