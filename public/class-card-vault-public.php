<?php
/**
 * Public frontend router, dev reverse proxy, and production dist loader.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/public
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! defined( 'XOPHZ_COMPASS_CARD_VAULT_PATH' ) ) {
	define( 'XOPHZ_COMPASS_CARD_VAULT_PATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'XOPHZ_COMPASS_CARD_VAULT_URL' ) ) {
	define( 'XOPHZ_COMPASS_CARD_VAULT_URL', function_exists( 'plugins_url' ) ? plugins_url( '', dirname( __DIR__ ) . '/xophz-compass-card-vault.php' ) : 'http://localhost/wp-content/plugins/xophz-compass-card-vault/' );
}
if ( ! defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ) {
	define( 'XOPHZ_COMPASS_CARD_VAULT_VERSION', '26.9.17' );
}

class Card_Vault_Public {

	/**
	 * Dedicated dev port for Card Vault Vite dev server.
	 */
	const DEV_PORT = 8092;

	/**
	 * Address of the offline worker under each mount (see handle_service_worker).
	 */
	const SW_SLUG = 'service-worker';

	/**
	 * Address of the Web App Manifest under each mount (see handle_manifest).
	 */
	const MANIFEST_SLUG = 'web-manifest';

	/**
	 * Consolidated Dev Proxy instance.
	 *
	 * @var Xophz_Compass_Dev_Proxy|null
	 */
	protected $dev_proxy = null;

	/**
	 * Initialize the proxy.
	 */
	public function __construct() {
		if ( class_exists( 'Xophz_Compass_Dev_Proxy' ) ) {
			$this->dev_proxy = new Xophz_Compass_Dev_Proxy( array(
				'slug'                 => 'card-vault',
				'default_slug'         => 'card-vault',
				'dev_port'             => self::DEV_PORT,
				'query_var'            => 'xophz_compass_card_vault',
				'plugin_path'          => XOPHZ_COMPASS_CARD_VAULT_PATH,
				'plugin_url'           => XOPHZ_COMPASS_CARD_VAULT_URL,
				'version'              => XOPHZ_COMPASS_CARD_VAULT_VERSION,
				'candidate_dist_paths' => array(
					XOPHZ_COMPASS_CARD_VAULT_PATH . 'public/dist/index.html',
					dirname( XOPHZ_COMPASS_CARD_VAULT_PATH, 3 ) . '/apps/my-card-vault/dist/index.html',
					ABSPATH . 'apps/my-card-vault/dist/index.html',
				),
			) );

			add_filter( 'xophz_compass_dev_proxy_card-vault_api_settings', array( $this, 'filter_api_settings' ), 10, 2 );
			add_filter( 'xophz_compass_dev_proxy_settings', array( $this, 'filter_api_settings' ), 10, 2 );
			add_filter( 'xophz_compass_dev_proxy_card-vault_html', array( $this, 'filter_html_output' ), 10, 2 );
			add_filter( 'xophz_compass_dev_proxy_html', array( $this, 'filter_html_output' ), 10, 2 );
		}

		add_action( 'template_redirect', array( $this, 'handle_checkout_pages' ), 0 );
		add_action( 'template_redirect', array( $this, 'handle_service_worker' ), 0 );
		add_action( 'template_redirect', array( $this, 'handle_manifest' ), 0 );
	}

	/**
	 * Serve the offline worker next to the app page, so its scope covers the app.
	 *
	 * The address has no extension: the live host answers unknown .js addresses with its
	 * own 404 before WordPress runs. Priority 0 beats the trailing-slash redirect, which
	 * browsers refuse for worker scripts.
	 */
	public function handle_service_worker(): void {
		$request_path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$mount        = self::match_mount_for_slug( $request_path, self::get_mount_paths(), self::SW_SLUG );
		if ( null === $mount ) {
			return;
		}

		$file   = XOPHZ_COMPASS_CARD_VAULT_PATH . 'public/dist/sw.js';
		$source = is_readable( $file ) ? file_get_contents( $file ) : false;
		if ( false === $source ) {
			status_header( 404 );
			exit;
		}

		$dist_path = self::get_dist_url_path();

		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=UTF-8' );
		header( 'Service-Worker-Allowed: ' . $mount );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::prepare_service_worker( $source, $dist_path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Serve the Web App Manifest next to the app page from an extensionless URL.
	 *
	 * The live host returns its own 404 for unknown static extensions before WordPress
	 * runs, so serving the manifest at <mount>web-manifest guarantees HTTP 200 with
	 * mount-aligned start_url/scope and real public/dist icon URLs.
	 */
	public function handle_manifest(): void {
		$request_path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$mount        = self::match_manifest_mount( $request_path, self::get_mount_paths() );
		if ( null === $mount ) {
			return;
		}

		$manifest = self::build_web_manifest( $mount, self::get_dist_url_path(), self::get_site_title() );

		status_header( 200 );
		header( 'Content-Type: application/manifest+json; charset=UTF-8' );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Normalized URL path to public/dist/, ending in a slash.
	 *
	 * @return string
	 */
	private static function get_dist_url_path(): string {
		$dist_path = (string) wp_parse_url( rtrim( XOPHZ_COMPASS_CARD_VAULT_URL, '/' ) . '/public/dist/', PHP_URL_PATH );
		$trimmed   = trim( $dist_path, '/' );
		return '' === $trimmed ? '/' : '/' . $trimmed . '/';
	}

	/**
	 * Resolved WordPress site title, falling back to 'My Card Vault'.
	 *
	 * @return string
	 */
	private static function get_site_title(): string {
		$raw_title  = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '';
		$site_title = function_exists( 'wp_specialchars_decode' )
			? wp_specialchars_decode( $raw_title, ENT_QUOTES )
			: htmlspecialchars_decode( (string) $raw_title, ENT_QUOTES );
		$site_title = trim( (string) $site_title );
		return '' !== $site_title ? $site_title : 'My Card Vault';
	}

	/**
	 * Paths the app is mounted at, each ending in a slash.
	 *
	 * @return array<int, string>
	 */
	private static function get_mount_paths(): array {
		$home   = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$slug   = trim( (string) get_option( 'xophz_compass_card_vault_custom_slug', 'card-vault' ), '/' );
		$mode   = get_option( 'xophz_compass_card_vault_load_mode', 'routes_only' );
		$mounts = '' !== $slug ? array( $home . $slug . '/' ) : array();

		if ( 'homepage' === $mode ) {
			$mounts[] = $home;
		} elseif ( 'specific_page' === $mode ) {
			$permalink = get_permalink( (int) get_option( 'xophz_compass_card_vault_load_page_id', 0 ) );
			if ( $permalink ) {
				$mounts[] = trailingslashit( (string) wp_parse_url( $permalink, PHP_URL_PATH ) );
			}
		}

		return $mounts;
	}

	/**
	 * Match a request path against mounted endpoint paths for the given slug.
	 *
	 * @param string             $request_path  Request path without the query string.
	 * @param array<int, string> $mounts        Mount paths ending in a slash.
	 * @param string             $endpoint_slug Extensionless endpoint slug.
	 * @return string|null Matching mount path, or null when unmatched.
	 */
	public static function match_mount_for_slug( string $request_path, array $mounts, string $endpoint_slug ): ?string {
		foreach ( $mounts as $mount ) {
			if ( $mount . $endpoint_slug === $request_path ) {
				return $mount;
			}
		}
		return null;
	}

	/**
	 * Whether a request path is the offline worker of one of the given mounts.
	 *
	 * @param string             $request_path Request path without the query string.
	 * @param array<int, string> $mounts       Mount paths ending in a slash.
	 * @return bool
	 */
	public static function is_service_worker_path( string $request_path, array $mounts ): bool {
		return null !== self::match_mount_for_slug( $request_path, $mounts, self::SW_SLUG );
	}

	/**
	 * Match a manifest request path to its active mount path.
	 *
	 * @param string             $request_path Request path without the query string.
	 * @param array<int, string> $mounts       Mount paths ending in a slash.
	 * @return string|null Matching mount path, or null when unmatched.
	 */
	public static function match_manifest_mount( string $request_path, array $mounts ): ?string {
		return self::match_mount_for_slug( $request_path, $mounts, self::MANIFEST_SLUG );
	}

	/**
	 * Build a mount-aligned Web App Manifest pointing every icon at public/dist/.
	 *
	 * @param string $mount_path Active mount path (for example /card-vault/ or /).
	 * @param string $dist_path  URL path of public/dist/, ending in a slash.
	 * @param string $site_title Display name for the installed app.
	 * @return array<string, mixed>
	 */
	public static function build_web_manifest( string $mount_path, string $dist_path, string $site_title = 'My Card Vault' ): array {
		$trimmed_mount = trim( $mount_path, " \t\n\r\0\x0B/" );
		$mount         = '' === $trimmed_mount ? '/' : '/' . $trimmed_mount . '/';

		$trimmed_dist = trim( $dist_path, " \t\n\r\0\x0B/" );
		$dist         = '' === $trimmed_dist ? '/' : '/' . $trimmed_dist . '/';

		$trimmed_title = trim( $site_title );
		$name          = '' !== $trimmed_title ? $trimmed_title : 'My Card Vault';

		if ( strlen( $name ) <= 12 ) {
			$short_name = $name;
		} elseif ( false !== stripos( $name, 'Card Vault' ) ) {
			$short_name = 'Card Vault';
		} else {
			$short_name = trim( substr( $name, 0, 12 ) );
		}

		$shortcut_icon = array(
			array(
				'src'   => $dist . 'icons/icon-192x192.png',
				'sizes' => '192x192',
				'type'  => 'image/png',
			),
		);

		return array(
			'id'               => $mount,
			'name'             => $name,
			'short_name'       => $short_name,
			'description'      => 'High-Speed TCG inventory, live market pricing, and show POS.',
			'start_url'        => $mount,
			'scope'            => $mount,
			'display'          => 'standalone',
			'display_override' => array( 'standalone', 'minimal-ui' ),
			'background_color' => '#04070e',
			'theme_color'      => '#04070e',
			'orientation'      => 'any',
			'lang'             => 'en',
			'categories'       => array( 'business', 'utilities', 'productivity' ),
			'icons'            => array(
				array(
					'src'     => $dist . 'icons/icon-192x192.png',
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $dist . 'icons/icon-maskable-192x192.png',
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
				array(
					'src'     => $dist . 'icons/icon-512x512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $dist . 'icons/icon-maskable-512x512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
				array(
					'src'     => $dist . 'favicon.svg',
					'sizes'   => 'any',
					'type'    => 'image/svg+xml',
					'purpose' => 'any',
				),
			),
			'shortcuts'        => array(
				array(
					'name'        => 'Scan Card',
					'short_name'  => 'Scanner',
					'description' => 'Scan Pokemon cards using camera',
					'url'         => $mount . '#/scanner',
					'icons'       => $shortcut_icon,
				),
				array(
					'name'        => 'Trade Desk',
					'short_name'  => 'Trade',
					'description' => 'Live card appraisal and trade calculator',
					'url'         => $mount . '#/trade-desk',
					'icons'       => $shortcut_icon,
				),
				array(
					'name'        => 'Show Mode Kiosk',
					'short_name'  => 'Kiosk',
					'description' => 'Vendor table showcase terminal',
					'url'         => $mount . '#/show-mode',
					'icons'       => $shortcut_icon,
				),
				array(
					'name'        => 'Sales Ledger',
					'short_name'  => 'Ledger',
					'description' => 'Transaction history and payouts',
					'url'         => $mount . '#/sales',
					'icons'       => $shortcut_icon,
				),
			),
		);
	}

	/**
	 * Rewrite relative manifest and icon links and ensure early install-prompt capture.
	 *
	 * @param string $html          Output HTML string.
	 * @param string $manifest_href Absolute or mount-relative URL for the manifest endpoint.
	 * @param string $dist_path     URL path of public/dist/, ending in a slash.
	 * @return string
	 */
	public static function rewrite_pwa_head( string $html, string $manifest_href, string $dist_path ): string {
		$trimmed_dist = trim( $dist_path, " \t\n\r\0\x0B/" );
		$dist         = '' === $trimmed_dist ? '/' : '/' . $trimmed_dist . '/';
		$esc_manifest = function_exists( 'esc_attr' )
			? esc_attr( $manifest_href )
			: htmlspecialchars( $manifest_href, ENT_QUOTES, 'UTF-8' );

		$html = (string) preg_replace(
			'#\bhref=(["\'])(?:\./)?manifest\.webmanifest(?:\?[^"\']*)?\1#i',
			'href="' . $esc_manifest . '"',
			$html
		);

		$icon_files = array(
			'favicon.svg',
			'favicon.ico',
			'icons/favicon-32x32.png',
			'icons/favicon-16x16.png',
			'icons/apple-touch-icon.png',
		);

		foreach ( $icon_files as $icon_file ) {
			$pattern = '#\bhref=(["\'])(?:\./)?' . preg_quote( $icon_file, '#' ) . '\1#i';
			$html    = (string) preg_replace( $pattern, 'href="' . $dist . $icon_file . '"', $html );
		}

		if ( ! str_contains( $html, '__cardVaultInstallPrompt' ) ) {
			$capture = '<script>(function(){window.__cardVaultInstallPrompt=null;window.__cardVaultInstalled=false;window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();window.__cardVaultInstallPrompt=e;});window.addEventListener("appinstalled",function(){window.__cardVaultInstallPrompt=null;window.__cardVaultInstalled=true;});})();</script>';
			$html    = (string) preg_replace( '#(<head\b[^>]*>)#i', '$1' . "\n  " . $capture, $html, 1 );
		}

		return $html;
	}

	/**
	 * Match the longest mount path that prefixes the given request path.
	 *
	 * @param string             $request_path Request path without query string.
	 * @param array<int, string> $mounts       Mount paths ending in a slash.
	 * @return string|null Longest matching mount path, or null.
	 */
	private static function match_longest_mount( string $request_path, array $mounts ): ?string {
		$matched = null;
		foreach ( $mounts as $mount ) {
			$normalized = rtrim( $mount, '/' );
			$is_match   = $request_path === $mount
				|| ( '' !== $normalized && $request_path === $normalized )
				|| str_starts_with( $request_path, $mount );
			if ( $is_match && ( null === $matched || strlen( $mount ) > strlen( $matched ) ) ) {
				$matched = $mount;
			}
		}
		return $matched;
	}

	/**
	 * Point the built worker at the folder holding the built files.
	 *
	 * @param string $source    Contents of the built sw.js.
	 * @param string $dist_path URL path of public/dist/, ending in a slash.
	 * @return string
	 */
	public static function prepare_service_worker( string $source, string $dist_path ): string {
		return str_replace( '__DIST_BASE__', $dist_path, $source );
	}

	/**
	 * Intercept and serve standalone checkout proxy and checkout success HTML pages.
	 */
	public function handle_checkout_pages(): void {
		$request_uri  = $_SERVER['REQUEST_URI'] ?? '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH ) ?? '';

		$target_files = array(
			'/checkout-proxy.html'              => 'checkout-proxy.html',
			'/checkout-success.html'            => 'checkout-success.html',
			'/card-vault/checkout-proxy.html'   => 'checkout-proxy.html',
			'/card-vault/checkout-success.html' => 'checkout-success.html',
		);

		if ( ! isset( $target_files[ $request_path ] ) ) {
			return;
		}

		$filename   = $target_files[ $request_path ];
		$candidates = array(
			XOPHZ_COMPASS_CARD_VAULT_PATH . 'public/dist/' . $filename,
			dirname( XOPHZ_COMPASS_CARD_VAULT_PATH, 3 ) . '/apps/my-card-vault/public/' . $filename,
		);

		if ( defined( 'ABSPATH' ) ) {
			$candidates[] = ABSPATH . 'apps/my-card-vault/public/' . $filename;
		}

		foreach ( $candidates as $file ) {
			if ( file_exists( $file ) && ! is_dir( $file ) ) {
				status_header( 200 );
				header( 'Content-Type: text/html; charset=UTF-8' );
				header( 'Access-Control-Allow-Origin: *' );
				header( 'Cache-Control: no-cache, no-store, must-revalidate' );
				header( 'Pragma: no-cache' );
				header( 'Expires: 0' );
				readfile( $file );
				exit;
			}
		}
	}

	/**
	 * Delegate rewrite registration for activator backward compatibility.
	 */
	public function register_rewrites(): void {
		if ( $this->dev_proxy ) {
			$this->dev_proxy->register_rewrites();
		}
	}

	/**
	 * Get the internal dev proxy instance.
	 *
	 * @return Xophz_Compass_Dev_Proxy|null
	 */
	public function get_dev_proxy() {
		return $this->dev_proxy;
	}

	/**
	 * Injects dynamic WordPress site title and application metadata into served HTML.
	 *
	 * @param string $html Output HTML string.
	 * @param string $slug Plugin slug identifier.
	 * @return string
	 */
	public function filter_html_output( string $html, string $slug = '' ): string {
		if ( ! empty( $slug ) && 'card-vault' !== $slug ) {
			return $html;
		}

		$site_title    = self::get_site_title();
		$escaped_title = function_exists( 'esc_html' ) ? esc_html( $site_title ) : htmlspecialchars( $site_title, ENT_QUOTES, 'UTF-8' );
		$attr_title    = function_exists( 'esc_attr' ) ? esc_attr( $site_title ) : htmlspecialchars( $site_title, ENT_QUOTES, 'UTF-8' );

		// 1. Replace <title> tag with dynamic site title
		if ( preg_match( '#<title>.*?</title>#is', $html ) ) {
			$html = preg_replace( '#<title>.*?</title>#is', '<title>' . $escaped_title . '</title>', $html, 1 );
		}

		// 2. Dynamically replace application-name meta tag
		if ( preg_match( '#<meta\s+name=["\']application-name["\']\s+content=["\'][^"\']*["\']#is', $html ) ) {
			$html = preg_replace(
				'#<meta\s+name=["\']application-name["\']\s+content=["\'][^"\']*["\']#is',
				'<meta name="application-name" content="' . $attr_title . '"',
				$html,
				1
			);
		}

		// 3. Dynamically replace apple-mobile-web-app-title meta tag
		if ( preg_match( '#<meta\s+name=["\']apple-mobile-web-app-title["\']\s+content=["\'][^"\']*["\']#is', $html ) ) {
			$html = preg_replace(
				'#<meta\s+name=["\']apple-mobile-web-app-title["\']\s+content=["\'][^"\']*["\']#is',
				'<meta name="apple-mobile-web-app-title" content="' . $attr_title . '"',
				$html,
				1
			);
		}

		// 4. Rewrite manifest/icons to real endpoints and ensure early beforeinstallprompt capture
		$request_path  = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$matched_mount = self::match_longest_mount( $request_path, self::get_mount_paths() );
		$manifest_base = null !== $matched_mount ? $matched_mount . self::MANIFEST_SLUG : self::MANIFEST_SLUG;
		$manifest_href = $manifest_base . '?v=' . rawurlencode( XOPHZ_COMPASS_CARD_VAULT_VERSION );
		$html          = self::rewrite_pwa_head( $html, $manifest_href, self::get_dist_url_path() );

		return $html;
	}

	/**
	 * Injects Card Vault specific role and consignor metadata into window.wpApiSettings.
	 *
	 * @param array  $payload Current API settings.
	 * @param string $slug    Plugin slug.
	 * @return array
	 */
	public function filter_api_settings( array $payload, string $slug ): array {
		if ( 'card-vault' !== $slug ) {
			return $payload;
		}

		$payload['siteTitle']     = self::get_site_title();
		$payload['version']       = defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '26.9.12-1209';
		$payload['versionString'] = defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '26.9.12-1209';

		$user_id = ! empty( $payload['userId'] ) ? (int) $payload['userId'] : get_current_user_id();
		$u = wp_get_current_user();
		$roles = $u && $u->ID ? (array) $u->roles : array();
		$is_dealer = current_user_can( 'manage_options' ) || current_user_can( 'manage_card_vault' ) || in_array( 'shop_manager', $roles, true );
		$consignor = class_exists( 'Card_Vault_Consignments' ) && $user_id ? Card_Vault_Consignments::get_consignor_by_user_id( $user_id ) : null;

		$role = 'guest';
		if ( $user_id > 0 ) {
			if ( $is_dealer ) {
				$role = 'dealer';
			} elseif ( in_array( 'card_vault_consignor', $roles, true ) ) {
				$role = 'consignor';
			} else {
				$role = 'collector';
			}
		}

		if ( ! isset( $payload['currentUser'] ) || ! is_array( $payload['currentUser'] ) ) {
			$payload['currentUser'] = array();
		}

		$payload['currentUser']['role']        = $role;
		$payload['currentUser']['consignorId'] = $consignor ? $consignor['consignor_id'] : null;
		$payload['currentUser']['userLogin']   = $u && $u->ID ? $u->user_login : '';
		$payload['currentUser']['displayName'] = $u && $u->ID ? $u->display_name : '';

		if ( class_exists( 'Card_Vault_Community' ) ) {
			$payload['communitySettings'] = Card_Vault_Community::get_settings();
		}

		if ( class_exists( 'Card_Vault_Api' ) ) {
			$turnstile = Card_Vault_Api::get_turnstile_config();
			$payload['turnstile'] = array(
				'enabled' => ! empty( $turnstile['sitekey'] ),
				'sitekey' => $turnstile['sitekey'] ?? '',
			);
		}

		return $payload;
	}
}
