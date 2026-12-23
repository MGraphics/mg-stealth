<?php
/**
 * Unit tests: the pure classes, with a few WordPress functions stubbed.
 *
 * @package MG_Stealth
 */

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$GLOBALS['mgs_options']  = array();
$GLOBALS['mgs_errors']   = array();
$GLOBALS['mgs_warnings'] = array();

function __( $text ) {
	return $text;
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}
function sanitize_title( $title ) {
	$title = strtolower( trim( (string) $title ) );
	$title = preg_replace( '/[^a-z0-9\-]+/', '-', $title );
	return trim( (string) $title, '-' );
}
function wp_rand( $min = 0, $max = 0 ) {
	return random_int( (int) $min, (int) $max );
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
	$out   = '';
	for ( $i = 0; $i < $length; $i++ ) {
		$out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
	}
	return $out;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['mgs_options'] ) ? $GLOBALS['mgs_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['mgs_options'][ $name ] = $value;
	return true;
}
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	if ( 'error' === $type ) {
		$GLOBALS['mgs_errors'][] = $message;
	} else {
		$GLOBALS['mgs_warnings'][] = $message;
	}
}
function _n( $single, $plural, $number ) {
	return 1 === (int) $number ? $single : $plural;
}

/*
 * Addresses and the .htaccess file. home_url() goes through $mgs_home_url_filter (a language plugin);
 * the file lives in $mgs_home_dir.
 */
define( 'MG_STEALTH_FILE', '/srv/www/wp-content/plugins/mg-stealth/mg-stealth.php' );
define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_abc' );
define( 'TEST_COOKIE', 'wordpress_test_cookie' );
define( 'FS_CHMOD_FILE', 0644 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MG_STEALTH_BASENAME', 'mg-stealth/mg-stealth.php' );

$GLOBALS['mgs_home_url_filter'] = null;
$GLOBALS['mgs_home_dir']        = ABSPATH;
$GLOBALS['mgs_transients']      = array();
$GLOBALS['mgs_writes']          = 0;
$GLOBALS['is_apache']           = true;

function untrailingslashit( $text ) {
	return rtrim( (string) $text, '/\\' );
}
function trailingslashit( $text ) {
	return untrailingslashit( $text ) . '/';
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_normalize_path( $path ) {
	return str_replace( '\\', '/', (string) $path );
}
function home_url( $path = '' ) {
	$url    = untrailingslashit( get_option( 'home' ) ) . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) );
	$filter = $GLOBALS['mgs_home_url_filter'];
	return $filter ? $filter( $url ) : $url;
}
function site_url( $path = '' ) {
	return untrailingslashit( get_option( 'siteurl' ) ) . '/' . ltrim( $path, '/' );
}
function admin_url( $path = '' ) {
	return site_url( 'wp-admin/' . ltrim( $path, '/' ) );
}
function includes_url( $path = '' ) {
	return site_url( 'wp-includes/' . ltrim( $path, '/' ) );
}
function content_url( $path = '' ) {
	return site_url( 'wp-content/' . ltrim( $path, '/' ) );
}
function plugins_url( $path = '', $plugin = '' ) {
	return content_url( 'plugins/' . ( '' === $plugin ? '' : 'mg-stealth/' ) . ltrim( $path, '/' ) );
}
function get_theme_root_uri() {
	return content_url( 'themes' );
}
function wp_get_upload_dir() {
	return array( 'baseurl' => content_url( 'uploads' ) );
}
function get_stylesheet() {
	return 'theme';
}
function get_template() {
	return 'theme';
}
function is_multisite() {
	return false;
}
function get_home_path() {
	return $GLOBALS['mgs_home_dir'];
}
function get_transient( $name ) {
	return $GLOBALS['mgs_transients'][ $name ] ?? false;
}
function set_transient( $name, $value, $expiration = 0 ) {
	$GLOBALS['mgs_transients'][ $name ] = $value;
	return true;
}
function delete_transient( $name ) {
	unset( $GLOBALS['mgs_transients'][ $name ] );
	return true;
}
function apply_filters( $hook, $value ) {
	return $value;
}
function get_filesystem_method() {
	return 'direct';
}
function WP_Filesystem() {
	$GLOBALS['wp_filesystem'] = new class() {
		public function get_contents( $file ) {
			return file_get_contents( $file );
		}
		public function put_contents( $file, $contents ) {
			++$GLOBALS['mgs_writes'];
			return false !== file_put_contents( $file, $contents );
		}
		public function is_writable( $file ) {
			return is_writable( $file );
		}
	};
	return true;
}
function wp_remote_request( $url ) {
	return array(
		'code' => 200,
		'body' => '.mg-stealth-admin{}',
	);
}
function is_wp_error( $thing ) {
	return false;
}
function wp_remote_retrieve_response_code( $response ) {
	return $response['code'];
}
function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

require dirname( __DIR__, 2 ) . '/includes/class-output-filter.php';
require dirname( __DIR__, 2 ) . '/includes/class-htaccess.php';
require dirname( __DIR__, 2 ) . '/includes/class-redirect-rules.php';
require dirname( __DIR__, 2 ) . '/includes/class-settings.php';
require dirname( __DIR__, 2 ) . '/includes/class-lockout.php';
require dirname( __DIR__, 2 ) . '/includes/class-login.php';
require dirname( __DIR__, 2 ) . '/includes/class-state.php';
require dirname( __DIR__, 2 ) . '/includes/class-request.php';
require dirname( __DIR__, 2 ) . '/includes/class-paths.php';
require dirname( __DIR__, 2 ) . '/includes/class-server-rules.php';
require dirname( __DIR__, 2 ) . '/includes/class-plugin.php';
