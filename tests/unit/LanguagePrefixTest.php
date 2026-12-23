<?php
/**
 * A language plugin that adds the visitor's language to home_url() (/en/) must not change what is
 * written for the whole site: the base path, the server rules and the site fingerprint.
 *
 * @package MG_Stealth
 */

use MG_Stealth\Htaccess;
use MG_Stealth\Paths;
use MG_Stealth\Plugin;
use MG_Stealth\Request;
use MG_Stealth\Server_Rules;
use MG_Stealth\Settings;
use MG_Stealth\State;
use PHPUnit\Framework\TestCase;

final class LanguagePrefixTest extends TestCase {

	private string $dir = '';

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mgs-' . bin2hex( random_bytes( 6 ) ) . '/';
		mkdir( $this->dir );
		$GLOBALS['mgs_home_dir'] = $this->dir;
		$this->install( 'https://example.com', 'https://example.com' );
	}

	protected function tearDown(): void {
		if ( is_file( $this->file() ) ) {
			unlink( $this->file() );
		}
		rmdir( $this->dir );
		$GLOBALS['mgs_home_dir']   = ABSPATH;
		$GLOBALS['mgs_options']    = array();
		$GLOBALS['mgs_transients'] = array();
		$this->language( '' );
		Settings::flush_cache();
		State::flush_cache();
		unset( $_SERVER['REQUEST_URI'] );
	}

	private function file(): string {
		return $this->dir . '.htaccess';
	}

	private function install( string $home, string $siteurl ): void {
		$GLOBALS['mgs_transients'] = array();
		$GLOBALS['mgs_options']    = array(
			'home'           => $home,
			'siteurl'        => $siteurl,
			'active_plugins' => array( 'mg-stealth/mg-stealth.php' ),
		);
		Settings::flush_cache();
		State::flush_cache();
		Settings::ensure_initialized();
		$settings = array_merge(
			Settings::all(),
			array(
				'paths_enabled'   => true,
				'block_originals' => true,
				'login_enabled'   => true,
				'login_slug'      => 'wejscie',
				'redirect_https'  => true,
				'redirect_www'    => true,
			)
		);
		$GLOBALS['mgs_options'][ Settings::OPTION ] = $settings;
		Settings::flush_cache();
	}

	/** What a language plugin does on a page in this language ('' = the default language). */
	private function language( string $lang ): void {
		$GLOBALS['mgs_home_url_filter'] = '' === $lang ? null : static function ( string $url ) use ( $lang ): string {
			$home = rtrim( (string) get_option( 'home' ), '/' );
			return $home . '/' . $lang . substr( $url, strlen( $home ) );
		};
	}

	/** One page view as far as the server rules are concerned, with the 5-minute pause over. */
	private function visit( string $lang ): void {
		$GLOBALS['mgs_transients'] = array();
		State::flush_cache();
		Settings::flush_cache();
		$this->language( $lang );
		$plugin = ( new ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
		$plugin->detect_moved_site();
		$plugin->run_pending_sync();
	}

	public static function installs(): array {
		return array(
			'domain root'                  => array( 'https://example.com', 'https://example.com', '/', '' ),
			'subdirectory'                 => array( 'https://example.com/blog', 'https://example.com/blog', '/blog/', '' ),
			'WordPress in its own folder'  => array( 'https://example.com', 'https://example.com/wp', '/', 'wp/' ),
			'subdirectory with own folder' => array( 'https://example.com/blog', 'https://example.com/blog/wp', '/blog/', 'wp/' ),
		);
	}

	/**
	 * @dataProvider installs
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'installs' )]
	public function test_language_does_not_change_base_rules_and_fingerprint( string $home, string $siteurl, string $base, string $core ): void {
		$this->install( $home, $siteurl );
		$rules       = Server_Rules::desired( true );
		$fingerprint = State::site_fingerprint();
		$aliases     = Paths::aliases();
		$map         = Paths::output_map( $aliases );

		$this->assertSame( $base, Request::home_path() );
		$this->assertStringContainsString( "\nRewriteBase " . $base . "\n", $rules );
		$this->assertStringContainsString( 'RewriteRule ^(.*[^/])$ ' . $base . '$1/ [R=301,L]', $rules );
		$this->assertStringContainsString( 'RewriteRule ^' . Htaccess::rx( $core . 'wp-login.php' ) . '$ index.php', $rules );
		$this->assertArrayHasKey( $base . $core . 'wp-content/uploads/', $map );

		foreach ( array( 'en', 'de' ) as $lang ) {
			$this->language( $lang );
			$this->assertSame( $home . '/' . $lang . '/', home_url( '/' ), 'The filter works.' );
			$this->assertSame( $base, Request::home_path(), $lang );
			$this->assertSame( $rules, Server_Rules::desired( true ), $lang );
			$this->assertSame( $fingerprint, State::site_fingerprint(), $lang );
			$this->assertSame( $aliases, Paths::aliases(), $lang );
			$this->assertSame( $map, Paths::output_map( $aliases ), $lang );
		}
	}

	public function test_visits_in_every_language_never_rewrite_the_file(): void {
		$this->visit( '' );
		$written = file_get_contents( $this->file() );
		$this->assertStringContainsString( "\nRewriteBase /\n", $written );
		$writes = $GLOBALS['mgs_writes'];
		foreach ( array( 'en', 'de', '', 'de', 'en', '' ) as $lang ) {
			$this->visit( $lang );
			$this->assertSame( $written, file_get_contents( $this->file() ), $lang );
			$this->assertTrue( Paths::active(), $lang );
		}
		$this->assertSame( $writes, $GLOBALS['mgs_writes'] );
	}

	/** State left by 1.0.2: the block has /en/, the fingerprint is of either language. */
	public static function fingerprints_left_by_102(): array {
		return array(
			'written on an English page'                      => array( 'https://example.com/en/' ),
			'overwritten by a parallel visit in the default language' => array( 'https://example.com/' ),
		);
	}

	/**
	 * @dataProvider fingerprints_left_by_102
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'fingerprints_left_by_102' )]
	public function test_wrong_block_is_repaired_on_the_first_visit( string $home_in_fingerprint ): void {
		$right = Server_Rules::desired( true );
		$wrong = str_replace( array( 'RewriteBase /', '$ /$1/ [R=301,L]' ), array( 'RewriteBase /en/', '$ /en/$1/ [R=301,L]' ), $right );
		$this->assertStringContainsString( "\nRewriteBase /en/\n", $wrong );
		file_put_contents( $this->file(), Htaccess::replace_block( "# BEGIN WordPress\n# END WordPress\n", $wrong ) );
		State::update(
			array(
				'rules_status'   => 'written',
				'paths_verified' => true,
				'map'            => array( '/en/wp-content/' => '/en/assets/' ),
				'site'           => md5( ABSPATH . '|' . $home_in_fingerprint . '|' . MG_STEALTH_FILE ),
			)
		);

		$this->visit( 'en' );
		$this->assertSame( $right, Htaccess::extract_block( file_get_contents( $this->file() ) ) );
		$this->assertStringContainsString( '# BEGIN WordPress', file_get_contents( $this->file() ) );
		$this->assertArrayHasKey( '/wp-content/', State::get( 'map' ) );

		$writes = $GLOBALS['mgs_writes'];
		foreach ( array( '', 'en', 'de' ) as $lang ) {
			$this->visit( $lang );
		}
		$this->assertSame( $writes, $GLOBALS['mgs_writes'], 'Repaired once.' );
	}

	public function test_rules_copied_by_hand_stay_verified_after_the_update(): void {
		State::update(
			array(
				'rules_status'   => 'manual',
				'paths_verified' => true,
				'map'            => array( '/wp-content/' => '/assets/' ),
				'site'           => State::site_fingerprint(),
			)
		);
		$this->assertFalse( State::rules_outdated() );
	}

	public function test_moved_site_still_gets_new_rules(): void {
		$this->visit( '' );
		$this->assertFalse( State::rules_outdated() );
		$GLOBALS['mgs_options']['home'] = 'https://example.org';
		$this->assertTrue( State::rules_outdated() );
	}

	public function test_redirect_keeps_the_stored_address(): void {
		$this->language( 'en' );
		$config = Server_Rules::redirect_config();
		$this->assertSame( array( 'example.com', 'https', true ), array( $config['host'], $config['scheme'], $config['https'] ) );
	}

	public function test_login_address_is_recognised_in_the_visitors_language(): void {
		$this->language( 'en' );
		$_SERVER['REQUEST_URI'] = '/en/wejscie/?action=logout';
		$this->assertSame( 'wejscie', Request::relative_path() );
		$this->language( '' );
		$_SERVER['REQUEST_URI'] = '/wejscie/';
		$this->assertSame( 'wejscie', Request::relative_path() );
	}
}
