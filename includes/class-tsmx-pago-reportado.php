<?php
/**
 * El cliente reporta su transferencia (clave de rastreo) y la tienda la valida en el CEP de Banxico.
 *
 * @package SpeiMexicoForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formulario «Ya pagué» y caja en la pantalla del pedido.
 */
final class TSMX_Pago_Reportado {

	const URL_CEP = 'https://www.banxico.org.mx/cep/';

	/**
	 * Veces que el cliente puede corregir su aviso de pago mientras el pedido sigue en espera.
	 */
	const MAX_CORRECCIONES = 3;

	/**
	 * Registra los ganchos.
	 */
	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'formulario' ) );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'instrucciones_en_mi_cuenta' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'procesar' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'recursos' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'caja_admin' ) );
	}

	/**
	 * Pasarela configurada.
	 *
	 * @return TSMX_Gateway|null
	 */
	private static function pasarela() {
		return TSMX_Gateway::instancia();
	}

	/**
	 * Indica si el pedido es SPEI y sigue pendiente de confirmar.
	 *
	 * @param WC_Order|false $order Pedido.
	 * @return bool
	 */
	private static function pendiente( $order ) {
		return $order instanceof WC_Order
			&& TSMX_Gateway::ID === $order->get_payment_method()
			&& $order->has_status( 'on-hold' );
	}

	/**
	 * Carga estilos y el botón de copiar solo donde hace falta.
	 */
	public static function recursos() {
		if ( ! function_exists( 'is_order_received_page' ) ) {
			return;
		}
		if ( is_order_received_page() || is_wc_endpoint_url( 'view-order' ) ) {
			wp_enqueue_style( 'tsmx', TSMX_URL . 'assets/css/tsmx.css', array(), TSMX_VERSION );
			wp_enqueue_script( 'tsmx-copiar', TSMX_URL . 'assets/js/copiar.js', array(), TSMX_VERSION, true );
		}
	}

	/**
	 * En «Mi cuenta → Pedidos» también se muestran los datos para pagar.
	 *
	 * @param int $order_id ID del pedido.
	 */
	public static function instrucciones_en_mi_cuenta( $order_id ) {
		$order    = wc_get_order( $order_id );
		$pasarela = self::pasarela();
		if ( $pasarela && self::pendiente( $order ) && '' === (string) $order->get_meta( '_tsmx_rastreo' ) ) {
			$pasarela->imprimir_instrucciones( $order );
		}
	}

	/**
	 * Formulario para reportar la transferencia.
	 *
	 * @param WC_Order $order   Pedido.
	 * @param bool     $directo Si se llama desde la página de «Pedido recibido».
	 */
	public static function formulario( $order, $directo = false ) {
		if ( ! self::pendiente( $order ) ) {
			return;
		}
		// En «Pedido recibido» lo imprime la pasarela junto a los datos de pago.
		if ( ! $directo && is_order_received_page() ) {
			return;
		}

		// Los temas de bloques no muestran avisos en esta página: se imprimen aquí.
		echo '<div class="tsmx-avisos">';
		wc_print_notices();
		echo '</div>';

		$rastreo = (string) $order->get_meta( '_tsmx_rastreo' );
		if ( '' !== $rastreo ) {
			echo '<div class="tsmx-reportado woocommerce-info">' . esc_html(
				sprintf(
					/* translators: %s: clave de rastreo */
					__( 'We received your payment notice (tracking key %s). We will confirm your order as soon as we verify the transfer.', 'lion-systems-bank-transfers-for-spei' ),
					$rastreo
				)
			) . '</div>';
			if ( self::puede_corregir( $order ) ) {
				// Si la corrección anterior tuvo errores, se deja abierta para que el cliente los vea.
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- solo decide si el bloque se muestra abierto.
				$abierto = isset( $_POST['tsmx_corregir'] );
				echo '<details class="tsmx-corregir"' . ( $abierto ? ' open' : '' ) . '><summary>' . esc_html__( 'Made a mistake? Correct your payment notice', 'lion-systems-bank-transfers-for-spei' ) . '</summary>';
				self::campos(
					$order,
					array(
						'rastreo' => $rastreo,
						'fecha'   => (string) $order->get_meta( '_tsmx_fecha' ),
						'banco'   => (string) $order->get_meta( '_tsmx_banco_emisor_clave' ),
					),
					true
				);
				echo '</details>';
			}
			return;
		}

		self::campos(
			$order,
			array(
				'rastreo' => '',
				'fecha'   => TSMX_Fechas::hoy(),
				'banco'   => '',
			),
			false
		);
	}

	/**
	 * Indica si el cliente todavía puede corregir su aviso de pago.
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool
	 */
	private static function puede_corregir( $order ) {
		return self::pendiente( $order ) && (int) $order->get_meta( '_tsmx_correcciones' ) < self::MAX_CORRECCIONES;
	}

	/**
	 * Campos del aviso de pago (primer aviso o corrección).
	 *
	 * @param WC_Order $order    Pedido.
	 * @param array    $valores  Valores iniciales: rastreo, fecha y banco (clave del catálogo).
	 * @param bool     $corregir Si es la corrección de un aviso ya enviado.
	 */
	private static function campos( $order, $valores, $corregir ) {
		$hoy = TSMX_Fechas::hoy();
		// Los id son distintos en la corrección para no repetirlos si un tema imprime los dos formularios.
		$suf = $corregir ? '_c' : '';
		?>
		<form class="tsmx-formulario" method="post">
			<?php if ( ! $corregir ) : ?>
				<h2><?php esc_html_e( 'Already made the transfer?', 'lion-systems-bank-transfers-for-spei' ); ?></h2>
				<p><?php esc_html_e( 'Enter the tracking key shown on your bank receipt. It helps us confirm your payment faster.', 'lion-systems-bank-transfers-for-spei' ); ?></p>
			<?php endif; ?>
			<p class="form-row form-row-wide">
				<label for="tsmx_rastreo<?php echo esc_attr( $suf ); ?>"><?php esc_html_e( 'Tracking key', 'lion-systems-bank-transfers-for-spei' ); ?> <span class="required">*</span></label>
				<input type="text" class="input-text" id="tsmx_rastreo<?php echo esc_attr( $suf ); ?>" name="tsmx_rastreo" maxlength="30" required autocomplete="off" pattern="[A-Za-z0-9]{6,30}" value="<?php echo esc_attr( $valores['rastreo'] ); ?>" title="<?php esc_attr_e( 'Between 6 and 30 letters or numbers, no spaces.', 'lion-systems-bank-transfers-for-spei' ); ?>">
			</p>
			<p class="form-row form-row-first">
				<label for="tsmx_fecha<?php echo esc_attr( $suf ); ?>"><?php esc_html_e( 'Transfer date', 'lion-systems-bank-transfers-for-spei' ); ?> <span class="required">*</span></label>
				<input type="date" class="input-text" id="tsmx_fecha<?php echo esc_attr( $suf ); ?>" name="tsmx_fecha" max="<?php echo esc_attr( $hoy ); ?>" value="<?php echo esc_attr( $valores['fecha'] ); ?>" required>
			</p>
			<p class="form-row form-row-last">
				<label for="tsmx_banco<?php echo esc_attr( $suf ); ?>"><?php esc_html_e( 'Bank you paid from', 'lion-systems-bank-transfers-for-spei' ); ?> <span class="required">*</span></label>
				<select id="tsmx_banco<?php echo esc_attr( $suf ); ?>" name="tsmx_banco" required>
					<option value=""><?php esc_html_e( 'Choose your bank', 'lion-systems-bank-transfers-for-spei' ); ?></option>
					<?php foreach ( TSMX_Bancos::todas() as $clave_banco => $nombre_banco ) : ?>
						<option value="<?php echo esc_attr( $clave_banco ); ?>" <?php selected( (string) $clave_banco, (string) $valores['banco'] ); ?>><?php echo esc_html( $nombre_banco ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<input type="hidden" name="tsmx_pedido" value="<?php echo esc_attr( $order->get_id() ); ?>">
			<input type="hidden" name="tsmx_llave" value="<?php echo esc_attr( $order->get_order_key() ); ?>">
			<?php if ( $corregir ) : ?>
				<input type="hidden" name="tsmx_corregir" value="1">
			<?php endif; ?>
			<?php wp_nonce_field( 'tsmx_reportar_' . $order->get_id(), 'tsmx_nonce' ); ?>
			<p class="tsmx-enviar"><button type="submit" class="button wp-element-button"><?php $corregir ? esc_html_e( 'Save the correction', 'lion-systems-bank-transfers-for-spei' ) : esc_html_e( 'Let the store know I paid', 'lion-systems-bank-transfers-for-spei' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Guarda el aviso de pago.
	 */
	public static function procesar() {
		if ( ! isset( $_POST['tsmx_pedido'], $_POST['tsmx_nonce'] ) ) {
			return;
		}
		$order_id = absint( wp_unslash( $_POST['tsmx_pedido'] ) );
		// Si algo impide guardar el aviso, se dice al cliente: callar le haría creer que ya avisó.
		$expirada = __( 'Your session expired and your payment notice was not sent. Please send it again.', 'lion-systems-bank-transfers-for-spei' );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tsmx_nonce'] ) ), 'tsmx_reportar_' . $order_id ) ) {
			wc_add_notice( $expirada, 'error' );
			return;
		}

		$order = wc_get_order( $order_id );
		$llave = isset( $_POST['tsmx_llave'] ) ? sanitize_text_field( wp_unslash( $_POST['tsmx_llave'] ) ) : '';
		if ( ! $order instanceof WC_Order || ! hash_equals( $order->get_order_key(), $llave ) ) {
			wc_add_notice( $expirada, 'error' );
			return;
		}
		if ( ! self::pendiente( $order ) ) {
			wc_add_notice( __( 'This order is no longer awaiting an SPEI payment, so the notice was not saved. If you already paid, contact the store.', 'lion-systems-bank-transfers-for-spei' ), 'error' );
			return;
		}
		// Si el pedido es de un cliente con cuenta, solo ese cliente puede reportarlo.
		if ( $order->get_customer_id() && get_current_user_id() !== $order->get_customer_id() ) {
			wc_add_notice( __( 'Log in with the account that placed this order to send the payment notice.', 'lion-systems-bank-transfers-for-spei' ), 'error' );
			return;
		}
		// Con un aviso ya guardado solo se acepta una corrección explícita, y un número limitado de veces.
		$anterior = (string) $order->get_meta( '_tsmx_rastreo' );
		if ( '' !== $anterior && ( empty( $_POST['tsmx_corregir'] ) || ! self::puede_corregir( $order ) ) ) {
			return;
		}

		$rastreo = isset( $_POST['tsmx_rastreo'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['tsmx_rastreo'] ) ) ) : '';
		$fecha   = isset( $_POST['tsmx_fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['tsmx_fecha'] ) ) : '';
		$clave   = isset( $_POST['tsmx_banco'] ) ? sanitize_text_field( wp_unslash( $_POST['tsmx_banco'] ) ) : '';
		$banco   = TSMX_Bancos::nombre( $clave );

		$errores = array();
		if ( ! preg_match( '/^[A-Z0-9]{6,30}$/', $rastreo ) ) {
			$errores[] = __( 'The tracking key must have between 6 and 30 letters or numbers, without spaces.', 'lion-systems-bank-transfers-for-spei' );
		}
		if ( ! TSMX_Fechas::fecha_valida( $fecha ) ) {
			$errores[] = __( 'Check the transfer date.', 'lion-systems-bank-transfers-for-spei' );
		}
		if ( '' === $banco ) {
			$errores[] = __( 'Enter the bank you paid from.', 'lion-systems-bank-transfers-for-spei' );
		}

		if ( $errores ) {
			foreach ( $errores as $error ) {
				wc_add_notice( $error, 'error' );
			}
			return;
		}

		// Una corrección sin cambios no se guarda ni vuelve a avisar a la tienda.
		if ( '' !== $anterior && $rastreo === $anterior && $fecha === (string) $order->get_meta( '_tsmx_fecha' ) && $clave === (string) $order->get_meta( '_tsmx_banco_emisor_clave' ) ) {
			return;
		}

		$order->update_meta_data( '_tsmx_rastreo', $rastreo );
		$order->update_meta_data( '_tsmx_fecha', $fecha );
		$order->update_meta_data( '_tsmx_banco_emisor', $banco );
		$order->update_meta_data( '_tsmx_banco_emisor_clave', $clave );
		$order->update_meta_data( '_tsmx_reportado', time() );
		// Plazo para que la tienda confirme el pago: cuenta desde el primer aviso (corregirlo no lo alarga).
		$vence_reporte = '' === $anterior ? TSMX_Vencimiento::plazo_reporte( time() ) : 0;
		if ( $vence_reporte > 0 ) {
			$order->update_meta_data( '_tsmx_vence_reporte', $vence_reporte );
		}

		// La misma clave de rastreo en otro pedido suele ser un comprobante reciclado: se avisa a la tienda.
		// Al cliente no se le dice nada, para no revelar otros pedidos.
		$repetidos = self::pedidos_con_rastreo( $rastreo, $order->get_id() );
		if ( $repetidos ) {
			$order->update_meta_data( '_tsmx_rastreo_repetido', implode( ', ', $repetidos ) );
			$order->add_order_note( self::aviso_repetido( $repetidos ) );
		} else {
			$order->delete_meta_data( '_tsmx_rastreo_repetido' );
		}

		if ( '' !== $anterior ) {
			$order->update_meta_data( '_tsmx_correcciones', (int) $order->get_meta( '_tsmx_correcciones' ) + 1 );
			$order->add_order_note(
				sprintf(
					/* translators: 1: clave de rastreo anterior, 2: clave de rastreo nueva, 3: fecha, 4: banco */
					__( 'The customer corrected their SPEI payment notice. Previous tracking key: %1$s. New tracking key: %2$s · Date: %3$s · Sending bank: %4$s. Verify it in Banxico\'s CEP before marking the order as paid.', 'lion-systems-bank-transfers-for-spei' ),
					$anterior,
					$rastreo,
					$fecha,
					$banco
				)
			);
		} else {
			$order->add_order_note(
				sprintf(
					/* translators: 1: clave de rastreo, 2: fecha, 3: banco */
					__( 'The customer reported their SPEI transfer. Tracking key: %1$s · Date: %2$s · Sending bank: %3$s. Verify it in Banxico\'s CEP before marking the order as paid.', 'lion-systems-bank-transfers-for-spei' ),
					$rastreo,
					$fecha,
					$banco
				)
			);
		}
		$order->save();
		if ( $vence_reporte > 0 ) {
			TSMX_Vencimiento::programar( $order->get_id(), $vence_reporte );
		}

		self::avisar_tienda( $order, $rastreo, $fecha, $banco, $repetidos, $anterior );

		wc_add_notice(
			'' !== $anterior
				? __( 'Thank you. We updated your payment notice.', 'lion-systems-bank-transfers-for-spei' )
				: __( 'Thank you. We received your payment notice and will confirm your order as soon as we verify the transfer.', 'lion-systems-bank-transfers-for-spei' )
		);

		// Regresa a la misma página: «Pedido recibido» (sirve a invitados) o «Mi cuenta → Pedido».
		$destino = is_order_received_page() ? $order->get_checkout_order_received_url() : $order->get_view_order_url();
		wp_safe_redirect( $destino );
		exit;
	}

	/**
	 * Números de otros pedidos SPEI donde ya se reportó la misma clave de rastreo.
	 *
	 * @param string $rastreo Clave de rastreo (en mayúsculas).
	 * @param int    $excluir ID del pedido actual.
	 * @return string[]
	 */
	private static function pedidos_con_rastreo( $rastreo, $excluir ) {
		$ids = wc_get_orders(
			array(
				'limit'          => 5,
				'return'         => 'ids',
				'type'           => 'shop_order',
				'payment_method' => TSMX_Gateway::ID,
				'exclude'        => array( $excluir ),
				// Con pedidos en entradas (CPT) wc_get_orders ignora meta_query y devolvería los 5 pedidos
				// más recientes; meta_key/meta_value sí se aplican ahí. Con HPOS se usa meta_query.
				'meta_key'       => '_tsmx_rastreo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- solo corre al reportar un pago.
				'meta_value'     => $rastreo, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- solo corre al reportar un pago.
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- solo corre al reportar un pago.
					array(
						'key'   => '_tsmx_rastreo',
						'value' => $rastreo,
					),
				),
			)
		);
		$numeros = array();
		foreach ( (array) $ids as $id ) {
			$otro = wc_get_order( $id );
			if ( $otro && (int) $otro->get_id() !== (int) $excluir && (string) $otro->get_meta( '_tsmx_rastreo' ) === $rastreo ) {
				$numeros[] = '#' . $otro->get_order_number();
			}
		}
		return $numeros;
	}

	/**
	 * Texto del aviso de clave repetida.
	 *
	 * @param string[] $repetidos Números de pedido.
	 * @return string
	 */
	private static function aviso_repetido( $repetidos ) {
		return sprintf(
			/* translators: %s: lista de números de pedido */
			__( 'Warning: this tracking key was already reported in order %s. One SPEI transfer pays only one order, so this may be a reused receipt. Check it in Banxico\'s CEP before shipping.', 'lion-systems-bank-transfers-for-spei' ),
			implode( ', ', $repetidos )
		);
	}

	/**
	 * Correo breve a la tienda.
	 *
	 * @param WC_Order $order     Pedido.
	 * @param string   $rastreo   Clave de rastreo.
	 * @param string   $fecha     Fecha.
	 * @param string   $banco     Banco emisor.
	 * @param string[] $repetidos Otros pedidos con la misma clave.
	 * @param string   $anterior  Clave de rastreo anterior, si el cliente corrigió su aviso.
	 */
	private static function avisar_tienda( $order, $rastreo, $fecha, $banco, $repetidos = array(), $anterior = '' ) {
		$para = self::destinatario_tienda( $order );
		if ( '' === $para ) {
			return;
		}
		$asunto = sprintf(
			'' !== $anterior
				/* translators: %s: número de pedido */
				? __( 'SPEI payment notice corrected for order %s', 'lion-systems-bank-transfers-for-spei' )
				/* translators: %s: número de pedido */
				: __( 'SPEI payment reported for order %s', 'lion-systems-bank-transfers-for-spei' ),
			$order->get_order_number()
		);
		$cuerpo = implode(
			"\n",
			array(
				$asunto,
				'',
				__( 'Tracking key', 'lion-systems-bank-transfers-for-spei' ) . ': ' . $rastreo . ( '' !== $anterior ? ' (' . __( 'Previous tracking key', 'lion-systems-bank-transfers-for-spei' ) . ': ' . $anterior . ')' : '' ),
				__( 'Date', 'lion-systems-bank-transfers-for-spei' ) . ': ' . $fecha,
				__( 'Sending bank', 'lion-systems-bank-transfers-for-spei' ) . ': ' . $banco,
				__( 'Expected amount', 'lion-systems-bank-transfers-for-spei' ) . ': ' . wc_format_decimal( $order->get_total(), 2 ) . ' ' . $order->get_currency(),
				'',
				$repetidos ? self::aviso_repetido( $repetidos ) . "\n" : '',
				__( 'Verify the transfer in Banxico\'s CEP:', 'lion-systems-bank-transfers-for-spei' ) . ' ' . self::URL_CEP,
				__( 'Order:', 'lion-systems-bank-transfers-for-spei' ) . ' ' . $order->get_edit_order_url(),
			)
		);
		wp_mail( $para, $asunto, $cuerpo );
	}

	/**
	 * A quién avisar en la tienda: a quien recibe el correo «Nuevo pedido» de WooCommerce
	 * (el remitente de los correos suele ser un «noreply» que nadie lee); si no hay, al administrador.
	 *
	 * @param WC_Order $order Pedido.
	 * @return string Correos separados por coma; vacío si no hay ninguno válido.
	 */
	private static function destinatario_tienda( $order ) {
		$para    = '';
		$correos = function_exists( 'WC' ) && WC()->mailer() ? WC()->mailer()->get_emails() : array();
		if ( isset( $correos['WC_Email_New_Order'] ) && is_callable( array( $correos['WC_Email_New_Order'], 'get_recipient' ) ) ) {
			$para = (string) $correos['WC_Email_New_Order']->get_recipient();
		}
		if ( '' === trim( $para ) ) {
			$para = (string) get_option( 'admin_email' );
		}
		/**
		 * Cambia a quién se envía el aviso de pago reportado.
		 *
		 * @param string   $para  Correos separados por coma.
		 * @param WC_Order $order Pedido.
		 */
		$para = (string) apply_filters_ref_array( 'tsmx_destinatario_aviso_pago', array( $para, $order ) );
		return implode( ',', array_filter( array_map( 'trim', explode( ',', $para ) ), 'is_email' ) );
	}

	/**
	 * Caja en la pantalla del pedido (compatible con HPOS).
	 */
	public static function caja_admin() {
		$pantalla = 'shop_order';
		if ( class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled() ) {
			$pantalla = wc_get_page_screen_id( 'shop-order' );
		}
		add_meta_box( 'tsmx-pago', __( 'SPEI transfer', 'lion-systems-bank-transfers-for-spei' ), array( __CLASS__, 'contenido_caja' ), $pantalla, 'side', 'high' );
	}

	/**
	 * Contenido de la caja.
	 *
	 * @param WP_Post|WC_Order $objeto Pedido o entrada.
	 */
	public static function contenido_caja( $objeto ) {
		$order = ( $objeto instanceof WP_Post ) ? wc_get_order( $objeto->ID ) : $objeto;
		if ( ! $order instanceof WC_Order || TSMX_Gateway::ID !== $order->get_payment_method() ) {
			echo '<p>' . esc_html__( 'This order was not paid by SPEI.', 'lion-systems-bank-transfers-for-spei' ) . '</p>';
			return;
		}

		$rastreo = (string) $order->get_meta( '_tsmx_rastreo' );
		$vence   = (int) $order->get_meta( '_tsmx_vence' );

		if ( '' === $rastreo ) {
			echo '<p>' . esc_html__( 'The customer has not reported the payment yet.', 'lion-systems-bank-transfers-for-spei' ) . '</p>';
			if ( $vence > 0 && $order->has_status( 'on-hold' ) ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: fecha límite */
						__( 'It will be cancelled automatically on %s if no payment is reported.', 'lion-systems-bank-transfers-for-spei' ),
						TSMX_Gateway::fecha_legible( $vence )
					)
				) . '</p>';
			}
			return;
		}

		$pasarela = self::pasarela();
		$clabe    = $pasarela ? $pasarela->clabe_pedido( $order ) : TSMX_Clabe::normalizar( $order->get_meta( '_tsmx_clabe' ) );
		$datos    = array(
			__( 'Tracking key', 'lion-systems-bank-transfers-for-spei' ) => $rastreo,
			__( 'Date', 'lion-systems-bank-transfers-for-spei' )            => (string) $order->get_meta( '_tsmx_fecha' ),
			__( 'Sending bank', 'lion-systems-bank-transfers-for-spei' )     => (string) $order->get_meta( '_tsmx_banco_emisor' ),
			__( 'Your CLABE', 'lion-systems-bank-transfers-for-spei' )         => TSMX_Clabe::formatear( $clabe ),
			__( 'Amount', 'lion-systems-bank-transfers-for-spei' )            => wc_format_decimal( $order->get_total(), 2 ),
		);
		$repetido = (string) $order->get_meta( '_tsmx_rastreo_repetido' );
		if ( '' !== $repetido ) {
			echo '<p class="tsmx-repetido" style="color:#b32d2e;font-weight:600">' . esc_html( self::aviso_repetido( explode( ', ', $repetido ) ) ) . '</p>';
		}
		echo '<ul>';
		foreach ( $datos as $etiqueta => $valor ) {
			echo '<li><strong>' . esc_html( $etiqueta ) . ':</strong> ' . esc_html( $valor ) . '</li>';
		}
		echo '</ul>';
		$vence_reporte = (int) $order->get_meta( '_tsmx_vence_reporte' );
		if ( $vence_reporte > 0 && $order->has_status( 'on-hold' ) ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: fecha límite */
					__( 'If you do not confirm the payment, the order will be cancelled automatically on %s.', 'lion-systems-bank-transfers-for-spei' ),
					TSMX_Gateway::fecha_legible( $vence_reporte )
				)
			) . '</p>';
		}
		echo '<p>' . esc_html__( 'Enter these details in Banxico\'s CEP. If the receipt is found, change the order to “Processing”.', 'lion-systems-bank-transfers-for-spei' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( self::URL_CEP ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open Banxico CEP', 'lion-systems-bank-transfers-for-spei' ) . '</a></p>';

		// Justo cuando toca validar a mano: una línea discreta sobre la Pro (solo si no está instalada).
		if ( ! class_exists( 'TSMXP_Lotes' ) ) {
			echo '<p class="tsmx-pro-pista" style="color:#646970;font-size:12px">'
				. esc_html__( 'No time to check each payment? Lion Systems SPEI Pro matches your bank statement (CSV) or Banxico\'s CEP receipts with your orders and marks the paid ones.', 'lion-systems-bank-transfers-for-spei' )
				. ' <a href="' . esc_url( 'https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=plugin&utm_medium=pedido&utm_campaign=spei-pro' ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'See SPEI Pro', 'lion-systems-bank-transfers-for-spei' ) . '</a></p>';
		}
	}
}
