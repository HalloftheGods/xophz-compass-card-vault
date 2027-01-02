<?php
/**
 * Plugin Name:       Xophz Card Vault
 * Description:       Offline-first Trade Desk, POS, optical grading, consignment accounting & WooCommerce product sync for My Card Vault.
 * Version:           27.1.2-1100
 * Author:            My Compass Consulting
 * Author URI:        https://mycompassconsulting.com/
 * Category:          Command Deck
 * Group:             Ecosystem
 * Text Domain:       xophz-compass-card-vault
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'XOPHZ_COMPASS_CARD_VAULT_VERSION', '27.1.2-1100' );
define( 'XOPHZ_COMPASS_CARD_VAULT_FILE', __FILE__ );
define( 'XOPHZ_COMPASS_CARD_VAULT_PATH', plugin_dir_path( __FILE__ ) );
define( 'XOPHZ_COMPASS_CARD_VAULT_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare High-Performance Order Storage (HPOS) compatibility with WooCommerce.
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

// Core includes
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-activator.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-consignments.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-collection-deletions.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-community.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-offers.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-offer-mail.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-wc-sync.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-connectors.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-gemini.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-stripe.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-products.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-number-normalizer.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-catalog-db.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-price-history.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-catalog-importer.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-catalog-crawler.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-printing-matcher.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-price-quotes.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-sku-generator.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-image-cache.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-hookshot-bridge.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-catalog-rest.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-license.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-api.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'admin/class-card-vault-admin.php';
require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'public/class-card-vault-public.php';

// Register Card Vault connectors (Stripe publishable key, Cloudflare Turnstile) with Settings > Connectors.
Card_Vault_Connectors::init();

// Register Card Vault license product definition with Gatekeeper when active.
Card_Vault_License::init();

// WP-CLI commands
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/class-card-vault-catalog-cli.php';
}

// Ensure Core Helper Suite autoloader is active if running standalone
if ( ! class_exists( 'Xophz_Compass_Plugin_Base' ) ) {
	$autoloader = dirname( __DIR__ ) . '/xophz-compass/includes/core/class-compass-autoloader.php';
	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
		Xophz_Compass_Autoloader::register();
	}
}

/**
 * Main Card Vault Plugin Class.
 * Extends Xophz_Compass_Plugin_Base and adopts Xophz_Compass_Hookable_Trait.
 */
class Card_Vault extends Xophz_Compass_Plugin_Base {

	/**
	 * Initialize plugin components and queued hooks.
	 */
	public function init(): void {
		// Initialize local WebP image cache directory & security rules
		Card_Vault_Image_Cache::init();

		// Initialize WooCommerce order hooks
		Card_Vault_WC_Sync::init();

		// Initialize Community WooCommerce account hooks
		Card_Vault_Community::init();

		// Initialize Hookshot webhook automation bridge
		Card_Vault_Hookshot_Bridge::init();

		// Initialize catalog importer & 6-hour cron updater
		Card_Vault_Catalog_Importer::init();

		// Initialize catalog crawler & mathematical pacing engine
		Card_Vault_Catalog_Crawler::init();

		// Initialize public router and reverse proxy
		new Card_Vault_Public();

		// Initialize admin dashboard
		if ( is_admin() ) {
			new Card_Vault_Admin();
		}

		// Register REST API routes via Hookable Trait
		$this->add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Register with Compass Universal Admin Route & Bridge
		$this->add_action( 'xophz_compass_register_plugins', array( $this, 'register_compass_admin_bridge' ) );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_rest_routes(): void {
		$api = new Card_Vault_API();
		$api->register_routes();

		// Register SQLite catalog and barcode REST endpoints
		Card_Vault_Catalog_REST::register_routes();
	}

	/**
	 * Spark definition for YouMeOS Spark Registry (xophz_register_sparks).
	 *
	 * @return array<string, mixed>
	 */
	public function get_spark_definition(): ?array {
		$slug = get_option( 'xophz_compass_card_vault_custom_slug', 'card-vault' );
		return array(
			'id'          => 'card-vault',
			'title'       => 'Card Vault',
			'description' => 'Trade Desk & POS for Card Show Dealers',
			'icon'        => 'fal fa-cards',
			'color'       => '#62c9ff',
			'url'         => '/' . $slug,
			'category'    => 'pos',
			'type'        => 'webspark',
			'status'      => 'pi',
			'weight'      => 95,
			'active'      => true,
			'version'     => $this->version,
			'dimensions'  => array(
				'width'  => 1200,
				'height' => 800,
			),
		);
	}

	/**
	 * Register with Compass Universal Admin Route & Bridge.
	 */
	public function register_compass_admin_bridge(): void {
		if ( ! class_exists( 'Xophz_Compass' ) ) {
			return;
		}

		Xophz_Compass::register_admin_plugin( array(
			'slug'        => 'card-vault',
			'name'        => 'Card Vault',
			'title'       => 'Card Vault',
			'description' => 'Offline-first Trade Desk, Optical Grading, Consignment & WooCommerce Sync',
			'icon'        => plugins_url( 'icon.svg', $this->plugin_file ),
			'color'       => '#62c9ff',
			'category'    => 'Command Deck',
			'script_url'  => plugins_url( 'admin/js/card-vault-admin.js', $this->plugin_file ),
			'version'     => $this->version,
			'capability'  => 'manage_options',
			'navigation'  => array(
				array(
					'path'  => '',
					'title' => 'Dealer HQ',
					'icon'  => 'fal fa-tachometer-alt',
				),
				array(
					'path'  => 'consignors',
					'title' => 'Consignors',
					'icon'  => 'fal fa-users',
				),
				array(
					'path'  => 'payouts',
					'title' => 'Payouts Ledger',
					'icon'  => 'fal fa-file-invoice-dollar',
				),
				array(
					'path'  => 'settings',
					'title' => 'Settings & Sync',
					'icon'  => 'fal fa-sliders-h',
				),
			),
		) );
	}

	/**
	 * Deactivation callback.
	 * Flushes rewrite rules upon plugin deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'card_vault_catalog_check_cron' );
		wp_clear_scheduled_hook( 'card_vault_catalog_daily_crawler_cron' );
		wp_clear_scheduled_hook( 'card_vault_catalog_crawler_step' );
		flush_rewrite_rules();
	}
}

// Activation and deactivation hooks
register_activation_hook( __FILE__, array( 'Card_Vault_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Card_Vault', 'deactivate' ) );

// Schema upgrades for updates without reactivation, and subsites created after network activation.
add_action( 'plugins_loaded', array( 'Card_Vault_Activator', 'maybe_upgrade' ), 5 );
add_action( 'wp_initialize_site', array( 'Card_Vault_Activator', 'on_new_site' ), 20 );

/**
 * Begins execution of the plugin.
 */
function run_xophz_compass_card_vault() {
	$plugin = new Card_Vault( 'card-vault', XOPHZ_COMPASS_CARD_VAULT_VERSION, __FILE__ );
	$plugin->run();
}
add_action( 'plugins_loaded', 'run_xophz_compass_card_vault' );
