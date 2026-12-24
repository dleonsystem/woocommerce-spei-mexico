<?php
/**
 * Centavos únicos: descuento de 1 a 99 centavos para que cada pedido SPEI en espera
 * tenga un monto distinto y el depósito se identifique por el monto exacto,
 * aunque el cliente no escriba el concepto.
 *
 * @package LionSystemsBankTransfersForSPEI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elige y aplica los centavos de cada pedido.
 */
class TSMX_Centavos {

	/**
	 * Elige cuántos centavos descontar para que el monto no coincida con otro pedido en espera.
	 * Función pura (sin WordPress) para poder probarla sola.
	 *
	 * @param float $total    Total del pedido antes del ajuste.
	 * @param array $ocupados Totales de los otros pedidos SPEI en espera.
	 * @param int   $semilla  Número para repartir los centavos (por ejemplo, el ID del pedido).
	 * @return int Centavos a descontar (1–99), o 0 si no conviene ajustar.
	 */
	public static function elegir( $total, array $ocupados, $semilla = 0 ) {
		$total_c = (int) round( (float) $total * 100 );
		if ( $total_c < 200 ) {
			return 0; // Montos muy chicos: no se ajustan.
		}
		$usados = array();
		foreach ( $ocupados as $o ) {
			$usados[ (int) round( (float) $o * 100 ) ] = true;
		}
		$inicio = ( absint( $semilla ) % 99 ) + 1;
		for ( $i = 0; $i < 99; $i++ ) {
			$c = ( ( $inicio - 1 + $i ) % 99 ) + 1;
			if ( empty( $usados[ $total_c - $c ] ) ) {
				return $c;
			}
		}
		return 0;
	}

	/**
	 * Aplica el descuento al pedido (como cargo negativo sin impuestos) y lo guarda.
	 *
	 * @param WC_Order $order Pedido recién creado.
	 * @return int Centavos descontados.
	 */
	public static function aplicar( $order ) {
		$nombre = __( 'SPEI identification adjustment', 'lion-systems-bank-transfers-for-spei' );
		foreach ( $order->get_fees() as $f ) {
			if ( $f->get_name() === $nombre ) {
				return (int) $order->get_meta( '_tsmx_centavos' ); // Ya aplicado en este pedido.
			}
		}
		$otros = wc_get_orders(
			array(
				// También los pendientes: dos checkouts simultáneos aún no están «en espera».
				'status'         => array( 'on-hold', 'pending' ),
				'payment_method' => TSMX_Gateway::ID,
				'limit'          => -1,
				'exclude'        => array( $order->get_id() ),
				'return'         => 'objects',
			)
		);
		$ocupados = array();
		foreach ( $otros as $o ) {
			// Los pendientes sólo cuentan si son de la última hora (checkouts en curso, no carritos abandonados).
			if ( $o->has_status( 'pending' ) && ( ! $o->get_date_created() || $o->get_date_created()->getTimestamp() < time() - HOUR_IN_SECONDS ) ) {
				continue;
			}
			$ocupados[] = $o->get_total();
		}
		$c = self::elegir( $order->get_total(), $ocupados, $order->get_id() );
		if ( $c <= 0 ) {
			return 0;
		}
		$cargo = new WC_Order_Item_Fee();
		$cargo->set_name( $nombre );
		$cargo->set_amount( -$c / 100 );
		$cargo->set_total( -$c / 100 );
		$cargo->set_tax_status( 'none' );
		$total = round( (float) $order->get_total() - $c / 100, 2 );
		$order->add_item( $cargo );
		// Sin recalcular: así el total es exactamente el del carrito menos los centavos, aunque haya
		// impuestos incluidos, redondeos o extensiones que ajustan el total sin línea propia.
		$order->set_total( $total );
		$order->update_meta_data( '_tsmx_centavos', $c );
		$order->save();
		return $c;
	}
}
