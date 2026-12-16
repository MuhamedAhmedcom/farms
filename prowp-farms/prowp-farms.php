<?php
/**
 * Plugin Name: Pro WP Farms
 * Plugin URI:  https://prowpsite.com/
 * Description: WooCommerce butcher product options with Codestar Framework catalog (fields, paid add-ons, live pricing), Egyptian checkout (governorates + cities limited to the WooCommerce shipping zones, optional simple layout), quantity stepper, price/date/delivery-area shortcodes, an optional Arabic EGP currency symbol and a light/dark color mode built on the Divi global colors. Shortcode [prowp_farms_options].
 * Version:     1.6.3
 * Author:      Pro WP
 * Text Domain: prowp-farms
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.1
 *
 * @package ProWP_Farms
 */

defined( 'ABSPATH' ) || exit;

define( 'PWF_VERSION', '1.6.3' );
define( 'PWF_PLUGIN_FILE', __FILE__ );
define( 'PWF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PWF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PWF_CSF_DIR', PWF_PLUGIN_DIR . 'framework/' );
define( 'PWF_CSF_URL', PWF_PLUGIN_URL . 'framework/' );

/**
 * Performance settings report (admin-only drift report + notice; no storefront hooks).
 */
if ( is_readable( PWF_PLUGIN_DIR . 'includes/class-pwf-perf-guard.php' ) ) {
	require_once PWF_PLUGIN_DIR . 'includes/class-pwf-perf-guard.php';
	PWF_Perf_Guard::boot();
}

/**
 * Declare WooCommerce feature compatibility before init.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PWF_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PWF_PLUGIN_FILE, false );
		}
	}
);

/**
 * Boot CSF (if not already loaded), then plugin.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'CSF' ) && file_exists( PWF_CSF_DIR . 'classes/setup.class.php' ) ) {
			require_once PWF_CSF_DIR . 'classes/setup.class.php';
		}

		load_plugin_textdomain(
			'prowp-farms',
			false,
			dirname( plugin_basename( PWF_PLUGIN_FILE ) ) . '/languages'
		);

		// Charity directory boots with CSF even when WooCommerce is inactive.
		if ( class_exists( 'CSF' ) && is_readable( PWF_PLUGIN_DIR . 'includes/charity/class-pwf-charity.php' ) ) {
			require_once PWF_PLUGIN_DIR . 'includes/charity/class-pwf-charity.php';
			PWF_Charity::boot();
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Pro WP Farms يتطلب تفعيل WooCommerce.', 'prowp-farms' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once PWF_PLUGIN_DIR . 'includes/class-pwf-plugin.php';
		PWF_Plugin::instance();
	},
	5
);

/**
 * Activation: migrate MFPO → PWF, seed Egypt catalog when empty, bootstrap attributes.
 */
register_activation_hook(
	__FILE__,
	static function () {
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-price-calc.php';
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-catalog.php';
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-migrate.php';
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-attributes.php';

		PWF_Migrate::activate();
		// Re-run the upgrade routine on the next page request (creates the store UX pages).
		delete_option( 'pwf_version' );

		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-options.php';
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-pwf-calculator.php';
		PWF_Calculator::maybe_seed();

		if ( class_exists( 'WooCommerce' ) ) {
			PWF_Attributes::ensure_registered();
		}
	}
);



/**
 * Highlight WooCommerce orders by payment method in the admin orders list.
 */
add_action( 'admin_enqueue_scripts', 'my_highlight_payment_orders' );

function my_highlight_payment_orders( $hook ) {

    $screen = get_current_screen();
    if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
        return;
    }

    // CSS
    $css = '
        td.billing_address.column-billing_address .hasCreditCard,
        td.billing_address.column-billing_address .hasEWallet {
            margin: 12px;
            text-align: center;
            padding: 10px;
            border-radius: 12px;
            display: block;
        }
        td.billing_address.column-billing_address .hasCreditCard {
            background-color: gold;
            color: darkblue !important;
        }
        td.billing_address.column-billing_address .hasEWallet {
            background-color: #b7f0c5;
            color: #0b3d1f !important;
        }
    ';
    wp_register_style( 'my-payment-highlight', false, array(), '1.1' );
    wp_enqueue_style( 'my-payment-highlight' );
    wp_add_inline_style( 'my-payment-highlight', $css );

    // JS
    $js = <<<'JS'
document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("span.description").forEach(function (span) {
        var text = span.textContent;
        if (text.includes("بواسطة الدفع عبر بطاقات الائتمان")) {
            span.classList.add("hasCreditCard");
        }else if (text.includes("via بطاقات الائتمان")) {
            span.classList.add("hasCreditCard");
        } else if (text.includes("الدفع عبر المحافظ الالكترونيه")) {
            span.classList.add("hasEWallet");
        } else if (/[\u0600-\u06FF]/.test(text)) {
            span.classList.add("hasArabicText");
        }
    });
});
JS;
    wp_register_script( 'my-payment-highlight', '', array(), '1.1', true );
    wp_enqueue_script( 'my-payment-highlight' );
    wp_add_inline_script( 'my-payment-highlight', $js );
}
