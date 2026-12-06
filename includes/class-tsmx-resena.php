<?php
/**
 * Petición discreta de reseña cuando el plugin ya cobró varios pedidos.
 *
 * @package SpeiMexicoForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cuenta los pedidos SPEI pagados y, desde el quinto, muestra un aviso que se puede cerrar para siempre.
 * Solo lo ven quienes administran WooCommerce, solo en sus pantallas de pedidos y ajustes.
 */
final class TSMX_Resena {

	const OPCION  = 'tsmx_pedidos_pagados';
	const CERRADA = 'tsmx_resena_cerrada';
	const ACCION  = 'tsmx_cerrar_resena';
	const MINIMO  = 5;
	const URL     = 'https://wordpress.org/support/plugin/lion-systems-bank-transfers-for-spei/reviews/#new-post';

	/**
	 * Registra los ganchos.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'contar' ), 10, 4 );
		add_action( 'admin_notices', array( __CLASS__, 'aviso' ) );
		add_action( 'admin_post_' . self::ACCION, array( __CLASS__, 'cerrar' ) );
	}

	/**
	 * Suma un pedido cuando un pedido SPEI pasa a pagado.
	 *
	 * @param int      $order_id ID del pedido.
	 * @param string   $de       Estado anterior.
	 * @param string   $a        Estado nuevo.
	 * @param WC_Order $order    Pedido.
	 */
	public static function contar( $order_id, $de, $a, $order = null ) {
		$pagados = array( 'processing', 'completed' );
		if ( ! in_array( $a, $pagados, true ) || in_array( $de, $pagados, true ) ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || TSMX_Gateway::ID !== $order->get_payment_method() ) {
			return;
		}
		$n = (int) get_option( self::OPCION, 0 );
		if ( $n < self::MINIMO ) {
			update_option( self::OPCION, $n + 1, false );
		}
	}

	/**
	 * Muestra el aviso en las pantallas de pedidos y ajustes de WooCommerce.
	 */
	public static function aviso() {
		if ( ! current_user_can( 'manage_woocommerce' ) || (int) get_option( self::OPCION, 0 ) < self::MINIMO ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::CERRADA, true ) ) {
			return;
		}
		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids      = array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'woocommerce_page_wc-settings' );
		if ( ! $pantalla || ! in_array( $pantalla->id, $ids, true ) ) {
			return;
		}
		$cerrar = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACCION ), self::ACCION );
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'Lion Systems SPEI has already handled several paid orders in your store. If it helps you, a short review on WordPress.org helps other Mexican stores find it.', 'lion-systems-bank-transfers-for-spei' );
		echo '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a review', 'lion-systems-bank-transfers-for-spei' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $cerrar ) . '">' . esc_html__( 'Don\'t show again', 'lion-systems-bank-transfers-for-spei' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Cierra el aviso para el usuario actual.
	 */
	public static function cerrar() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lion-systems-bank-transfers-for-spei' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACCION );
		update_user_meta( get_current_user_id(), self::CERRADA, time() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wc-orders' ) );
		exit;
	}
}
