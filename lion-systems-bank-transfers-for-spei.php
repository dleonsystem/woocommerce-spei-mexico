<?php
/**
 * Plugin Name:          Lion Systems Bank Transfers for SPEI
 * Plugin URI:           https://www.lionsystems.com.mx/plugins/spei-woocommerce
 * Description:          Accept bank transfers through SPEI to your Mexican CLABE: clear instructions with copy buttons, order-number reference, automatic cancellation of unpaid orders and tracking-key reports to verify in Banxico's CEP.
 * Version:              0.2.8
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Lion Systems
 * Author URI:           https://www.lionsystems.com.mx/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          lion-systems-bank-transfers-for-spei
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package SpeiMexicoForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'TSMX_VERSION', '0.2.8' );
define( 'TSMX_FILE', __FILE__ );
define( 'TSMX_DIR', plugin_dir_path( __FILE__ ) );
define( 'TSMX_URL', plugin_dir_url( __FILE__ ) );

require_once TSMX_DIR . 'includes/class-tsmx-clabe.php';
require_once TSMX_DIR . 'includes/class-tsmx-bancos.php';
require_once TSMX_DIR . 'includes/class-tsmx-fechas.php';

/**
 * Declara compatibilidad con pedidos en tablas propias (HPOS) y con el checkout por bloques.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TSMX_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TSMX_FILE, true );
		}
	}
);

/**
 * Carga el método de pago cuando WooCommerce está activo.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		require_once TSMX_DIR . 'includes/class-tsmx-gateway.php';
		require_once TSMX_DIR . 'includes/class-tsmx-centavos.php';
		require_once TSMX_DIR . 'includes/class-tsmx-vencimiento.php';
		require_once TSMX_DIR . 'includes/class-tsmx-pago-reportado.php';
		require_once TSMX_DIR . 'includes/class-tsmx-resena.php';

		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'TSMX_Gateway';
				return $gateways;
			}
		);

		TSMX_Gateway::registrar_ganchos();
		TSMX_Vencimiento::init();
		TSMX_Pago_Reportado::init();
		TSMX_Resena::init();
	}
);

/**
 * Registra el método en el checkout por bloques.
 */
add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ! class_exists( \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class ) ) {
			return;
		}
		require_once TSMX_DIR . 'includes/class-tsmx-blocks.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $registry ) {
				$registry->register( new TSMX_Blocks() );
			}
		);
	}
);

/**
 * Enlace directo a los ajustes desde la lista de plugins.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( TSMX_FILE ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=spei_mx' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'lion-systems-bank-transfers-for-spei' ) . '</a>' );
		return $links;
	}
);

/**
 * Aviso de primeros pasos: mientras falte la CLABE o el método esté apagado, recuerda configurarlo.
 * Sólo para quien administra WooCommerce, sólo en Plugins, Escritorio y pantallas de WooCommerce,
 * y se puede cerrar para siempre (por usuario).
 */
add_action(
	'admin_init',
	function () {
		if ( ! isset( $_GET['tsmx_ocultar_aviso'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'tsmx_ocultar_aviso' );
		update_user_meta( get_current_user_id(), 'tsmx_aviso_oculto', TSMX_VERSION );
		wp_safe_redirect( remove_query_arg( array( 'tsmx_ocultar_aviso', '_wpnonce' ) ) );
		exit;
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! class_exists( 'TSMX_Gateway' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), 'tsmx_aviso_oculto', true ) ) {
			return;
		}
		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id       = $pantalla ? (string) $pantalla->id : '';
		if ( ! in_array( $id, array( 'plugins', 'dashboard', 'woocommerce_page_wc-orders', 'edit-shop_order', 'woocommerce_page_wc-admin' ), true ) ) {
			return;
		}
		$ocultar = wp_nonce_url( add_query_arg( 'tsmx_ocultar_aviso', '1' ), 'tsmx_ocultar_aviso' );
		// Sin pesos mexicanos el método nunca aparece en el checkout: se dice claro en lugar de callar.
		if ( 'MXN' !== get_woocommerce_currency() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'SPEI only works in Mexican pesos.', 'lion-systems-bank-transfers-for-spei' ) . '</strong> '
				. esc_html(
					sprintf(
						/* translators: %s: código de la moneda actual de la tienda, por ejemplo USD */
						__( 'Your store currency is %s, so customers will not see SPEI at checkout. Change it to Mexican peso (MXN) to start charging by SPEI.', 'lion-systems-bank-transfers-for-spei' ),
						get_woocommerce_currency()
					)
				)
				. '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=general' ) ) . '">' . esc_html__( 'Change the currency', 'lion-systems-bank-transfers-for-spei' ) . '</a> '
				. '<a href="' . esc_url( $ocultar ) . '">' . esc_html__( 'Hide this notice', 'lion-systems-bank-transfers-for-spei' ) . '</a></p></div>';
			return;
		}
		$ajustes = get_option( 'woocommerce_' . TSMX_Gateway::ID . '_settings', array() );
		$ajustes = is_array( $ajustes ) ? $ajustes : array();
		if ( isset( $ajustes['enabled'] ) && 'yes' === $ajustes['enabled'] && TSMX_Gateway::configuracion_completa( $ajustes ) ) {
			return;
		}
		$configurar = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . TSMX_Gateway::ID );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'SPEI transfers are almost ready.', 'lion-systems-bank-transfers-for-spei' ) . '</strong> '
			. esc_html__( 'Add your 18-digit CLABE and the beneficiary name, and enable the method, so your customers can pay by SPEI. It takes about 2 minutes.', 'lion-systems-bank-transfers-for-spei' )
			. '</p><p><a class="button button-primary" href="' . esc_url( $configurar ) . '">' . esc_html__( 'Set up SPEI', 'lion-systems-bank-transfers-for-spei' ) . '</a> '
			. '<a href="' . esc_url( $ocultar ) . '">' . esc_html__( 'Hide this notice', 'lion-systems-bank-transfers-for-spei' ) . '</a></p></div>';
	}
);
