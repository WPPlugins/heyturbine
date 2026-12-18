<?php
/**
 * Plugin Name:       HeyTurbine – AI product videos for WooCommerce
 * Description:       Turn your products into short videos, images and posts with HeyTurbine, right from your WordPress dashboard.
 * Version:           1.2.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            HeyTurbine
 * Author URI:        https://www.heyturbine.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       heyturbine
 */

defined( 'ABSPATH' ) || exit;

define( 'HEYTURBINE_VERSION', '1.2.0' );
define( 'HEYTURBINE_PAGE', 'heyturbine' );
define( 'HEYTURBINE_CONNECT_TTL', 5 * MINUTE_IN_SECONDS );
define( 'HEYTURBINE_MAX_PRODUCTS', 500 );
// Launch tokens ride in the app's URL, so they are short-lived and single-use.
define( 'HEYTURBINE_TOKEN_TTL', 120 );
// Caps on what the plugin keeps on the site until the admin connects.
define( 'HEYTURBINE_MAX_VIEWS', 50 );
define( 'HEYTURBINE_MAX_NOTICES', 20 );

// QA points a site at stage by defining these in wp-config.php.
if ( ! defined( 'HEYTURBINE_APP_URL' ) ) {
	define( 'HEYTURBINE_APP_URL', 'https://www.heyturbine.com' );
}
if ( ! defined( 'HEYTURBINE_API_URL' ) ) {
	define( 'HEYTURBINE_API_URL', 'https://api.heyturbine.com' );
}

function heyturbine_app_url( $path = '' ) {
	return untrailingslashit( HEYTURBINE_APP_URL ) . $path;
}

function heyturbine_api_url( $path ) {
	return untrailingslashit( HEYTURBINE_API_URL ) . $path;
}

function heyturbine_page_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => HEYTURBINE_PAGE ), $args ), admin_url( 'admin.php' ) );
}

function heyturbine_site_id() {
	return (string) get_option( 'heyturbine_site_id', '' );
}

function heyturbine_is_connected() {
	return '' !== heyturbine_site_id() && '' !== (string) get_option( 'heyturbine_site_secret', '' );
}

function heyturbine_base64url( $data ) {
	return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
}

/**
 * A single-use HS256 token signed with the site secret: proves to HeyTurbine
 * that this site, not a page pretending to be it, sent the request.
 */
function heyturbine_sign_token( $audience ) {
	$now     = time();
	$header  = array(
		'alg' => 'HS256',
		'typ' => 'JWT',
	);
	$payload = array(
		'iss' => heyturbine_site_id(),
		'aud' => $audience,
		'sub' => (string) get_current_user_id(),
		'iat' => $now,
		'exp' => $now + HEYTURBINE_TOKEN_TTL,
		'jti' => wp_generate_uuid4(),
	);
	$signing = heyturbine_base64url( wp_json_encode( $header ) ) . '.' . heyturbine_base64url( wp_json_encode( $payload ) );
	$secret  = (string) get_option( 'heyturbine_site_secret', '' );
	return $signing . '.' . heyturbine_base64url( hash_hmac( 'sha256', $signing, $secret, true ) );
}

/**
 * Checks a token HeyTurbine signed with the site secret for the catalog
 * endpoint: right signature, audience and site, and not expired.
 */
function heyturbine_verify_request_token( $token, $audience ) {
	$secret = (string) get_option( 'heyturbine_site_secret', '' );
	$parts  = explode( '.', (string) $token );
	if ( '' === $secret || 3 !== count( $parts ) ) {
		return false;
	}
	$expected = heyturbine_base64url( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1], $secret, true ) );
	if ( ! hash_equals( $expected, $parts[2] ) ) {
		return false;
	}
	$header  = json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true );
	$payload = json_decode( base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
	$now     = time();
	return is_array( $header ) && is_array( $payload )
		&& isset( $header['alg'], $payload['aud'], $payload['iss'], $payload['sub'], $payload['exp'] )
		&& 'HS256' === $header['alg']
		&& $audience === $payload['aud']
		&& 'heyturbine' === $payload['iss']
		&& heyturbine_site_id() === $payload['sub']
		&& $payload['exp'] > $now - 30
		&& $payload['exp'] - $now <= 300;
}

function heyturbine_forget_connection() {
	delete_option( 'heyturbine_site_id' );
	delete_option( 'heyturbine_site_secret' );
}

/**
 * @param string $cause 'admin' for the Disconnect button, 'uninstall' when the plugin is deleted.
 */
function heyturbine_disconnect_remote( $cause = 'admin' ) {
	if ( ! heyturbine_is_connected() ) {
		return;
	}
	wp_remote_post(
		heyturbine_api_url( '/wordpress/disconnect' ),
		array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'token' => heyturbine_sign_token( 'heyturbine-wp-disconnect' ),
					'cause' => $cause,
				)
			),
		)
	);
}

/*
 * Before the admin connects, nothing leaves the site: what the plugin notes
 * here (when it was activated, how often its page was opened, which notices it
 * showed) is stored on the site and sent only with the Connect request.
 */
register_activation_hook(
	__FILE__,
	function () {
		update_option( 'heyturbine_activated_at', time(), false );
		update_option( 'heyturbine_activation_count', (int) get_option( 'heyturbine_activation_count', 0 ) + 1, false );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		if ( ! heyturbine_is_connected() ) {
			return;
		}
		$activated = (int) get_option( 'heyturbine_activated_at', 0 );
		wp_remote_post(
			heyturbine_api_url( '/wordpress/plugin-event' ),
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'token'          => heyturbine_sign_token( 'heyturbine-wp-event' ),
						'event'          => 'plugin_deactivated',
						'days_installed' => $activated ? (int) floor( ( time() - $activated ) / DAY_IN_SECONDS ) : null,
					)
				),
			)
		);
	}
);

function heyturbine_note( $option, $entry, $max ) {
	$entries   = (array) get_option( $option, array() );
	$entries[] = $entry;
	update_option( $option, array_slice( $entries, -$max ), false );
}

function heyturbine_note_page_view() {
	$roles = wp_get_current_user()->roles;
	heyturbine_note(
		'heyturbine_page_views',
		array(
			'at'   => time(),
			'role' => $roles ? (string) reset( $roles ) : '',
		),
		HEYTURBINE_MAX_VIEWS
	);
}

/** The BI name of a notice the admin saw before connecting, or '' for none worth noting. */
function heyturbine_funnel_notice( $notice ) {
	if ( 'site_unreachable' === $notice ) {
		return 'site_not_reachable';
	}
	if ( 'disconnected' === $notice ) {
		return 'disconnected';
	}
	return in_array( $notice, array( '', 'connected' ), true ) ? '' : 'connect_refused';
}

/** What the plugin noted on the site, handed over with the Connect request. */
function heyturbine_connect_report( $clicked_at ) {
	return array(
		'version'            => HEYTURBINE_VERSION,
		'wp_version'         => get_bloginfo( 'version' ),
		'php_version'        => PHP_VERSION,
		'wc_version'         => defined( 'WC_VERSION' ) ? WC_VERSION : null,
		'locale'             => get_locale(),
		'activated_at'       => (int) get_option( 'heyturbine_activated_at', 0 ),
		'activation_count'   => (int) get_option( 'heyturbine_activation_count', 0 ),
		'page_views'         => (array) get_option( 'heyturbine_page_views', array() ),
		'notices'            => (array) get_option( 'heyturbine_notices', array() ),
		'connect_clicked_at' => $clicked_at,
	);
}

add_action(
	'admin_menu',
	function () {
		$hook = add_menu_page(
			__( 'HeyTurbine', 'heyturbine' ),
			__( 'HeyTurbine', 'heyturbine' ),
			'manage_options',
			HEYTURBINE_PAGE,
			'heyturbine_render_page',
			'dashicons-video-alt3',
			58
		);
		add_action(
			'admin_enqueue_scripts',
			function ( $current ) use ( $hook ) {
				if ( $current !== $hook ) {
					return;
				}
				wp_enqueue_style( 'heyturbine-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), HEYTURBINE_VERSION );
			}
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( heyturbine_page_url() ) . '">' . esc_html__( 'Open', 'heyturbine' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_post_heyturbine_connect',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this site.', 'heyturbine' ) );
		}
		check_admin_referer( 'heyturbine_connect' );
		$notice = heyturbine_connect();
		wp_safe_redirect( heyturbine_page_url( array( 'heyturbine_notice' => $notice ) ) );
		exit;
	}
);

/**
 * Connects the site server-to-server. HeyTurbine asks this site's verify
 * endpoint whether it holds the state before creating anything, so only this
 * site can connect itself. Returns the notice key to show.
 */
function heyturbine_connect() {
	$clicked_at = time();
	$state      = wp_generate_password( 32, false );
	$state_key = 'heyturbine_state_' . hash( 'sha256', $state );
	set_transient( $state_key, 1, HEYTURBINE_CONNECT_TTL );

	$admin    = wp_get_current_user();
	$response = wp_remote_post(
		heyturbine_api_url( '/wordpress/connect' ),
		array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'siteUrl'  => site_url(),
					'homeUrl'  => home_url(),
					'siteName' => get_bloginfo( 'name' ),
					'state'    => $state,
					'admin'    => array(
						'email'    => $admin->user_email,
						'name'     => $admin->display_name,
						'wpUserId' => (string) $admin->ID,
					),
					'plugin'   => heyturbine_connect_report( $clicked_at ),
				)
			),
		)
	);
	delete_transient( $state_key );

	$body = is_wp_error( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || empty( $body['siteId'] ) || empty( $body['siteSecret'] ) ) {
		return isset( $body['code'] ) ? sanitize_key( $body['code'] ) : 'connect_failed';
	}
	update_option( 'heyturbine_site_id', sanitize_text_field( $body['siteId'] ), false );
	update_option( 'heyturbine_site_secret', sanitize_text_field( $body['siteSecret'] ), false );
	delete_option( 'heyturbine_page_views' );
	delete_option( 'heyturbine_notices' );
	return 'connected';
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'heyturbine/v1',
			'/verify',
			array(
				'methods'             => 'GET',
				'callback'            => 'heyturbine_rest_verify',
				// HeyTurbine's server calls this during a connect; the state is the check.
				'permission_callback' => '__return_true',
				'args'                => array(
					'state' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'heyturbine/v1',
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => 'heyturbine_rest_catalog',
				'permission_callback' => function ( WP_REST_Request $request ) {
					return heyturbine_is_connected()
						&& heyturbine_verify_request_token( $request->get_header( 'x_heyturbine_token' ), 'heyturbine-wp-catalog' );
				},
			)
		);
	}
);

function heyturbine_rest_verify( WP_REST_Request $request ) {
	$state = (string) $request->get_param( 'state' );
	$held  = '' !== $state && false !== get_transient( 'heyturbine_state_' . hash( 'sha256', $state ) );
	return new WP_REST_Response( array( 'ok' => $held ), $held ? 200 : 404 );
}

/**
 * The products shoppers can see in the shop, with WooCommerce REST field
 * names. Nothing else: no orders, customers or settings.
 */
function heyturbine_rest_catalog() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return new WP_Error( 'heyturbine_no_woocommerce', 'WooCommerce is not active.', array( 'status' => 404 ) );
	}
	$products = wc_get_products(
		array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'limit'      => HEYTURBINE_MAX_PRODUCTS,
			'orderby'    => 'date',
			'order'      => 'DESC',
		)
	);
	$products = array_values(
		array_filter(
			$products,
			function ( $product ) {
				return '' === $product->get_post_password();
			}
		)
	);
	return new WP_REST_Response(
		array(
			'currency' => get_woocommerce_currency(),
			'store'    => array(
				'name'        => get_bloginfo( 'name' ),
				'description' => get_bloginfo( 'description' ),
			),
			'products' => array_map( 'heyturbine_product_fields', $products ),
		)
	);
}

function heyturbine_product_fields( $product ) {
	$created   = $product->get_date_created();
	$image_ids = array_slice( array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ), 0, 5 );
	$terms     = function ( $taxonomy ) use ( $product ) {
		$found = get_the_terms( $product->get_id(), $taxonomy );
		return is_array( $found ) ? array_map(
			function ( $term ) {
				return array( 'name' => $term->name );
			},
			$found
		) : array();
	};
	return array(
		'name'              => $product->get_name(),
		'slug'              => $product->get_slug(),
		'permalink'         => $product->get_permalink(),
		'categories'        => $terms( 'product_cat' ),
		'tags'              => $terms( 'product_tag' ),
		'description'       => $product->get_description(),
		'short_description' => $product->get_short_description(),
		'date_created_gmt'  => $created ? gmdate( 'Y-m-d\TH:i:s', $created->getTimestamp() ) : '',
		'price'             => (string) $product->get_price(),
		'regular_price'     => (string) $product->get_regular_price(),
		'sale_price'        => (string) $product->get_sale_price(),
		'images'            => array_values(
			array_filter(
				array_map(
					function ( $id ) {
						$src = wp_get_attachment_url( $id );
						return $src ? array( 'src' => $src ) : null;
					},
					$image_ids
				)
			)
		),
	);
}

add_action(
	'admin_post_heyturbine_disconnect',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'heyturbine' ) );
		}
		check_admin_referer( 'heyturbine_disconnect' );
		heyturbine_disconnect_remote();
		heyturbine_forget_connection();
		wp_safe_redirect( heyturbine_page_url( array( 'heyturbine_notice' => 'disconnected' ) ) );
		exit;
	}
);

/*
 * The token is signed only when the admin clicks Open, so nothing reaches
 * HeyTurbine on a mere page view and the two-minute token is always fresh.
 */
add_action(
	'admin_post_heyturbine_open',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to open HeyTurbine for this site.', 'heyturbine' ) );
		}
		check_admin_referer( 'heyturbine_open' );
		if ( ! heyturbine_is_connected() ) {
			wp_safe_redirect( heyturbine_page_url() );
			exit;
		}
		$url = add_query_arg(
			array(
				'wp_site'  => rawurlencode( heyturbine_site_id() ),
				'wp_token' => rawurlencode( heyturbine_sign_token( 'heyturbine-wp' ) ),
			),
			heyturbine_app_url( '/' )
		);
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) {
				$hosts[] = wp_parse_url( HEYTURBINE_APP_URL, PHP_URL_HOST );
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}
);

function heyturbine_notice_message( $key ) {
	$messages = array(
		'connected'        => __( 'Your site is connected to HeyTurbine.', 'heyturbine' ),
		'disconnected'     => __( 'Your site is disconnected from HeyTurbine.', 'heyturbine' ),
		'site_unreachable' => __( 'HeyTurbine could not reach your site. Check that it is public, uses https and allows REST API requests, then try again.', 'heyturbine' ),
		'invalid_site'     => __( 'Your site address must use https to connect HeyTurbine.', 'heyturbine' ),
	);
	return isset( $messages[ $key ] ) ? $messages[ $key ] : __( 'Something went wrong while connecting. Try again.', 'heyturbine' );
}

function heyturbine_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice key.
	$notice = isset( $_GET['heyturbine_notice'] ) ? sanitize_key( wp_unslash( $_GET['heyturbine_notice'] ) ) : '';
	$is_ok  = in_array( $notice, array( 'connected', 'disconnected' ), true );

	echo '<div class="wrap heyturbine-wrap">';
	if ( '' !== $notice ) {
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $is_ok ? 'success' : 'error' ),
			esc_html( heyturbine_notice_message( $notice ) )
		);
	}

	if ( heyturbine_is_connected() ) {
		heyturbine_render_app();
	} else {
		heyturbine_note_page_view();
		$funnel_notice = heyturbine_funnel_notice( $notice );
		if ( '' !== $funnel_notice ) {
			heyturbine_note(
				'heyturbine_notices',
				array(
					'key' => $funnel_notice,
					'at'  => time(),
				),
				HEYTURBINE_MAX_NOTICES
			);
		}
		heyturbine_render_connect();
	}
	echo '</div>';
}

function heyturbine_render_connect() {
	?>
	<div class="heyturbine-connect">
		<h1><?php esc_html_e( 'Make videos from your products', 'heyturbine' ); ?></h1>
		<p><?php esc_html_e( 'Connect this site to HeyTurbine. HeyTurbine sets up a free account for this site and reads your published products to make videos. No password is shared.', 'heyturbine' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="heyturbine_connect" />
			<?php wp_nonce_field( 'heyturbine_connect' ); ?>
			<?php submit_button( __( 'Connect HeyTurbine', 'heyturbine' ), 'primary large', 'submit', false ); ?>
		</form>
		<p class="description">
			<?php
			printf(
				/* translators: 1: terms URL, 2: privacy URL */
				wp_kses( __( 'By connecting you agree to the HeyTurbine <a href="%1$s" target="_blank" rel="noopener">Terms</a> and <a href="%2$s" target="_blank" rel="noopener">Privacy Policy</a>.', 'heyturbine' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ),
				esc_url( heyturbine_app_url( '/terms' ) ),
				esc_url( heyturbine_app_url( '/privacy' ) )
			);
			?>
		</p>
	</div>
	<?php
}

function heyturbine_render_app() {
	?>
	<div class="heyturbine-connect">
		<h1><?php esc_html_e( 'HeyTurbine is connected', 'heyturbine' ); ?></h1>
		<p><?php esc_html_e( 'Make videos, images and posts from your products in HeyTurbine. It opens in a new tab, already signed in to this site\'s HeyTurbine account.', 'heyturbine' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
			<input type="hidden" name="action" value="heyturbine_open" />
			<?php wp_nonce_field( 'heyturbine_open' ); ?>
			<?php submit_button( __( 'Open HeyTurbine', 'heyturbine' ), 'primary large', 'submit', false ); ?>
		</form>
	</div>
	<form class="heyturbine-disconnect" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="heyturbine_disconnect" />
		<?php wp_nonce_field( 'heyturbine_disconnect' ); ?>
		<button type="submit" class="button-link"><?php esc_html_e( 'Disconnect this site', 'heyturbine' ); ?></button>
	</form>
	<?php
}
