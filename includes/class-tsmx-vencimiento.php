<?php
/**
 * Cancela pedidos SPEI que no se pagaron a tiempo.
 *
 * @package SpeiMexicoForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Vencimiento con Action Scheduler (incluido en WooCommerce).
 */
final class TSMX_Vencimiento {

	const HOOK  = 'tsmx_cancelar_si_no_pagado';
	// Grupo de Action Scheduler: se conserva el nombre original para no separar acciones ya programadas.
	const GRUPO = 'spei-mexico-for-woocommerce';

	/**
	 * Registra el manejador.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'cancelar_si_no_pagado' ) );
	}

	/**
	 * Programa la revisión del pedido.
	 *
	 * @param int $order_id ID del pedido.
	 * @param int $cuando   Marca de tiempo.
	 */
	public static function programar( $order_id, $cuando ) {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $cuando, self::HOOK, array( 'order_id' => (int) $order_id ), self::GRUPO );
		}
	}

	/**
	 * Fin del plazo para que la tienda confirme un pago reportado, según los ajustes.
	 *
	 * @param int $reportado Marca de tiempo del aviso de pago.
	 * @return int Marca de tiempo; 0 si la tienda eligió no cancelar pedidos con pago reportado.
	 */
	public static function plazo_reporte( $reportado ) {
		$ajustes = get_option( 'woocommerce_' . TSMX_Gateway::ID . '_settings', array() );
		$horas   = is_array( $ajustes ) && isset( $ajustes['horas_confirmar'] ) && '' !== (string) $ajustes['horas_confirmar'] ? (int) $ajustes['horas_confirmar'] : 72;
		$horas   = min( 720, max( 0, $horas ) );
		return $horas > 0 ? (int) $reportado + $horas * HOUR_IN_SECONDS : 0;
	}

	/**
	 * Cancela solo si sigue «En espera» y es SPEI, cuando:
	 * - el cliente no reportó pago antes de la hora límite, o
	 * - lo reportó, pero la tienda no lo confirmó dentro del plazo para confirmar.
	 *
	 * @param int $order_id ID del pedido.
	 */
	public static function cancelar_si_no_pagado( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || TSMX_Gateway::ID !== $order->get_payment_method() || ! $order->has_status( 'on-hold' ) ) {
			return;
		}

		if ( '' === (string) $order->get_meta( '_tsmx_rastreo' ) ) {
			$order->update_status( 'cancelled', __( 'Cancelled automatically: the SPEI transfer was not received in time.', 'lion-systems-bank-transfers-for-spei' ) );
			return;
		}

		$vence_reporte = (int) $order->get_meta( '_tsmx_vence_reporte' );
		if ( $vence_reporte <= 0 && '' === (string) $order->get_meta( '_tsmx_vence_reporte' ) ) {
			// Aviso guardado sin plazo (antes de la 0.2.7, o con el plazo apagado en ese momento):
			// el plazo cuenta desde ahora, para no cancelar de golpe un pedido que la tienda aún revisa.
			$vence_reporte = self::plazo_reporte( time() );
			$order->update_meta_data( '_tsmx_vence_reporte', $vence_reporte );
			$order->save();
			if ( $vence_reporte > time() ) {
				self::programar( $order->get_id(), $vence_reporte );
			}
		}

		// Action Scheduler puede adelantarse unos segundos: se da un minuto de margen.
		if ( $vence_reporte > 0 && time() + MINUTE_IN_SECONDS >= $vence_reporte ) {
			$order->update_status(
				'cancelled',
				sprintf(
					/* translators: 1: clave de rastreo, 2: fecha y hora del aviso */
					__( 'Cancelled automatically: the customer reported an SPEI payment (tracking key %1$s, reported on %2$s), but it was not confirmed within the time set in the SPEI settings. Stock was released. If the transfer did arrive, change the order status manually.', 'lion-systems-bank-transfers-for-spei' ),
					(string) $order->get_meta( '_tsmx_rastreo' ),
					TSMX_Gateway::fecha_legible( (int) $order->get_meta( '_tsmx_reportado' ) )
				)
			);
			return;
		}

		if ( $vence_reporte > 0 ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: fecha límite */
					__( 'Not cancelled automatically because the customer reported an SPEI payment. Verify it in Banxico\'s CEP. If it is not confirmed, the order will be cancelled on %s.', 'lion-systems-bank-transfers-for-spei' ),
					TSMX_Gateway::fecha_legible( $vence_reporte )
				)
			);
			return;
		}
		$order->add_order_note( __( 'Not cancelled automatically because the customer reported an SPEI payment. Verify it in Banxico\'s CEP.', 'lion-systems-bank-transfers-for-spei' ) );
	}
}
