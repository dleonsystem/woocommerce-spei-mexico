<?php
/**
 * Pruebas de integración en WordPress + WooCommerce reales.
 * Las corre bin/ci.sh dentro del contenedor: wp eval-file tests/integracion/pruebas.php
 * Sale con código 1 si algo falla.
 *
 * @package SpeiMexicoForWooCommerce
 */

// phpcs:ignoreFile -- archivo de pruebas, no se distribuye.

$GLOBALS['f'] = 0;
function ver( $n, $ok ) {
	WP_CLI::log( ( $ok ? 'OK    ' : 'FALLA ' ) . $n );
	if ( ! $ok ) {
		$GLOBALS['f']++;
	}
}
$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
WP_CLI::log( 'WooCommerce ' . WC()->version . ' · WordPress ' . get_bloginfo( 'version' ) . ' · PHP ' . PHP_VERSION . ' · pedidos: ' . ( $hpos ? 'HPOS' : 'CPT' ) );

$GLOBALS['correos'] = array();
add_filter( 'pre_wp_mail', function ( $r, $a ) { $GLOBALS['correos'][] = $a; return true; }, 10, 2 );
add_filter( 'wp_redirect', function ( $u ) { throw new RuntimeException( 'REDIRECT ' . $u ); } );

// Sesión de WooCommerce para que wc_add_notice funcione en la línea de comandos.
if ( ! WC()->session ) {
	WC()->session = new WC_Session_Handler();
	WC()->session->init();
}
wc_clear_notices();

$K = 'MBAN' . wp_rand( 100000000, 999999999 );

$prod = new WC_Product_Simple();
$prod->set_name( 'Producto prueba integración' );
$prod->set_regular_price( '350' );
$prod->set_manage_stock( true );
$prod->set_stock_quantity( 10 );
$prod->save();

function pedido( $prod, $metodo = 'spei_mx' ) {
	$o = wc_create_order();
	$o->add_product( $prod, 1 );
	$o->set_payment_method( $metodo );
	$o->set_billing_email( 'cliente@example.test' );
	$o->calculate_totals();
	$o->save();
	return $o;
}
function reportar( $o, $rastreo, $extra = array() ) {
	if ( ! isset( $extra['usuario'] ) ) {
		wp_set_current_user( 0 );
	}
	$_POST = array_merge(
		array(
			'tsmx_pedido'  => $o->get_id(),
			'tsmx_nonce'   => wp_create_nonce( 'tsmx_reportar_' . $o->get_id() ),
			'tsmx_llave'   => $o->get_order_key(),
			'tsmx_rastreo' => $rastreo,
			'tsmx_fecha'   => TSMX_Fechas::hoy(),
			'tsmx_banco'   => '40012',
		),
		$extra['post'] ?? array()
	);
	try {
		TSMX_Pago_Reportado::procesar();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	return 'SIN REDIRECT';
}
function stock( $prod ) {
	return (int) wc_get_product( $prod->get_id() )->get_stock_quantity();
}

// ---------------------------------------------------------------- Ajustes y disponibilidad.
$gw  = TSMX_Gateway::instancia();
$ok  = array( 'clabe' => '032180000118359719', 'beneficiario' => 'Tienda CI' );
ver( 'configuración completa con MXN, CLABE válida y beneficiario', TSMX_Gateway::configuracion_completa( $ok ) );
ver( 'incompleta sin beneficiario', ! TSMX_Gateway::configuracion_completa( array( 'clabe' => $ok['clabe'], 'beneficiario' => '' ) ) );
ver( 'incompleta con CLABE con dígito erróneo', ! TSMX_Gateway::configuracion_completa( array( 'clabe' => '032180000118359718', 'beneficiario' => 'X' ) ) );
$usd = function () { return 'USD'; };
add_filter( 'woocommerce_currency', $usd );
ver( 'no se ofrece en dólares', ! TSMX_Gateway::configuracion_completa( $ok ) );
remove_filter( 'woocommerce_currency', $usd );
ver( 'el método está disponible en la tienda de prueba', $gw->is_available() );

// Primera configuración: nada debe fallar en silencio.
ver( 'configurado: needs_setup() es falso', ! $gw->needs_setup() );
ver( 'configurado: no falta nada', array() === TSMX_Gateway::faltantes( $gw->settings ) );
$respaldo     = $gw->settings;
$gw->settings = array_merge( $respaldo, array( 'enabled' => 'yes', 'clabe' => '', 'beneficiario' => '' ) );
ver( 'activo sin CLABE: needs_setup() pide configurar (el botón «Activar» lleva a ajustes)', $gw->needs_setup() );
ver( 'activo sin CLABE: faltan CLABE y beneficiario', 2 === count( TSMX_Gateway::faltantes( $gw->settings ) ) );
ob_start();
$gw->admin_options();
ver( 'activo sin CLABE: los ajustes avisan que el cliente no ve SPEI', str_contains( ob_get_clean(), 'tsmx-falta' ) );
$gw->settings = array_merge( $respaldo, array( 'enabled' => 'no', 'clabe' => '', 'beneficiario' => '' ) );
ob_start();
$gw->admin_options();
ver( 'apagado y sin CLABE (recién instalado): sin aviso rojo en los ajustes', ! str_contains( ob_get_clean(), 'tsmx-falta' ) );
$gw->settings = $respaldo;
add_filter( 'woocommerce_currency', $usd );
ver( 'en dólares: faltantes() lo dice', 1 === count( TSMX_Gateway::faltantes( $gw->settings ) ) && str_contains( TSMX_Gateway::faltantes( $gw->settings )[0], 'USD' ) );
ob_start();
$gw->admin_options();
$h = ob_get_clean();
ver( 'en dólares: los ajustes avisan y enlazan a cambiar la moneda', str_contains( $h, 'tsmx-falta' ) && str_contains( $h, 'tab=general' ) );
$admin_id = get_user_by( 'login', 'admin' )->ID;
wp_set_current_user( $admin_id );
delete_user_meta( $admin_id, 'tsmx_aviso_oculto' );
set_current_screen( 'plugins' );
ob_start();
do_action( 'admin_notices' );
ver( 'en dólares: el aviso de primeros pasos dice que SPEI solo funciona en pesos', str_contains( ob_get_clean(), 'only works in Mexican pesos' ) );
remove_filter( 'woocommerce_currency', $usd );
wp_set_current_user( 0 );

include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
ver( 'guardar una CLABE inválida conserva la anterior', $gw->get_option( 'clabe' ) === $gw->validate_clabe_field( 'clabe', '032180000118359718' ) );
ver( 'guardar una CLABE con espacios la normaliza', '032180000118359719' === $gw->validate_clabe_field( 'clabe', '032 180 00011835971 9' ) );
ver( 'horas: negativo pasa a 0', '0' === $gw->validate_horas_limite_field( 'horas_limite', '-5' ) );
ver( 'horas: tope de 720', '720' === $gw->validate_horas_limite_field( 'horas_limite', '9999' ) );
ver( 'horas para confirmar: negativo pasa a 0 y tope de 720', '0' === $gw->validate_horas_confirmar_field( 'horas_confirmar', '-1' ) && '720' === $gw->validate_horas_confirmar_field( 'horas_confirmar', '999' ) );
ver( 'CLABE corta: el mensaje dice que faltan dígitos', str_contains( TSMX_Gateway::error_clabe( '03218000011835971' ), 'exactly 18 digits' ) && str_contains( TSMX_Gateway::error_clabe( '03218000011835971' ), '17' ) );
ver( 'CLABE con dígito de control erróneo: el mensaje habla del dígito de control', str_contains( TSMX_Gateway::error_clabe( '032180000118359718' ), 'check digit' ) && ! str_contains( TSMX_Gateway::error_clabe( '032180000118359718' ), 'exactly 18' ) );
ver( 'CLABE válida: sin mensaje', '' === TSMX_Gateway::error_clabe( '032180000118359719' ) );

// ---------------------------------------------------------------- Pago: queda en espera, aparta inventario y programa la cancelación.
$s0 = stock( $prod );
$p  = pedido( $prod );
$r  = $gw->process_payment( $p->get_id() );
$p  = wc_get_order( $p->get_id() );
ver( 'process_payment responde success con la página de gracias', 'success' === $r['result'] && str_contains( $r['redirect'], 'order-received' ) );
ver( 'el pedido queda «En espera»', $p->has_status( 'on-hold' ) );
ver( 'aparta inventario (10 → 9)', $s0 - 1 === stock( $prod ) );
$horas = absint( $gw->get_option( 'horas_limite', 48 ) );
ver( "guarda el vencimiento a {$horas} h", abs( (int) $p->get_meta( '_tsmx_vence' ) - ( time() + $horas * HOUR_IN_SECONDS ) ) < 120 );
ver( 'guarda en el pedido la CLABE mostrada al cliente', '032180000118359719' === $p->get_meta( '_tsmx_clabe' ) && 'Tienda CI' === $p->get_meta( '_tsmx_beneficiario' ) );
ver( 'programa la cancelación en Action Scheduler', false !== as_next_scheduled_action( TSMX_Vencimiento::HOOK, array( 'order_id' => $p->get_id() ), TSMX_Vencimiento::GRUPO ) );

// Instrucciones al cliente.
ob_start();
$gw->imprimir_instrucciones( $p );
$html = ob_get_clean();
ver( 'instrucciones con la CLABE formateada', str_contains( $html, '032 180 00011835971 9' ) );
ver( 'instrucciones con el beneficiario', str_contains( $html, 'Tienda CI' ) );
ver( 'botón de copiar con nombre accesible de lo que copia', str_contains( $html, 'aria-label="Copy CLABE"' ) );
ver( 'región aria-live para anunciar la copia', str_contains( $html, 'tsmx-anuncio' ) && str_contains( $html, 'aria-live="polite"' ) );
ver( 'la hora límite se muestra en hora del centro de México', str_contains( $html, wp_date( get_option( 'time_format' ), (int) $p->get_meta( '_tsmx_vence' ), new DateTimeZone( 'America/Mexico_City' ) ) ) );
// Si la tienda cambia de CLABE, el pedido sigue mostrando la cuenta a la que se le pidió pagar.
$respaldo_clabe = $gw->settings['clabe'];
$gw->settings['clabe'] = '012180000118359713';
ob_start();
$gw->imprimir_instrucciones( $p );
$html = ob_get_clean();
ver( 'CLABE nueva en ajustes: el pedido conserva la CLABE guardada', str_contains( $html, '032 180 00011835971 9' ) && ! str_contains( $html, '012 180' ) );
$viejo = pedido( $prod );
ver( 'pedido anterior a 0.2.7 (sin CLABE guardada): usa la de los ajustes', '012180000118359713' === $gw->datos_pago( wc_get_order( $viejo->get_id() ) )['clabe'] );
$gw->settings['clabe'] = $respaldo_clabe;
ob_start();
TSMX_Pago_Reportado::formulario( $p, true );
ver( 'formulario «Ya pagué» con la clave de rastreo', str_contains( ob_get_clean(), 'tsmx_rastreo' ) );
ob_start();
$gw->instrucciones_correo( $p, false, false );
ver( 'el correo al cliente lleva la CLABE', str_contains( ob_get_clean(), '032 180 00011835971 9' ) );
ob_start();
$gw->instrucciones_correo( $p, true, false );
ver( 'el correo a la tienda no repite las instrucciones', '' === trim( ob_get_clean() ) );

// ---------------------------------------------------------------- Cancelación automática.
TSMX_Vencimiento::cancelar_si_no_pagado( $p->get_id() );
ver( 'sin pago reportado: se cancela', wc_get_order( $p->get_id() )->has_status( 'cancelled' ) );
ver( 'al cancelar regresa el inventario', $s0 === stock( $prod ) );

$q = pedido( $prod );
$gw->process_payment( $q->get_id() );
$otro = pedido( $prod, 'bacs' );
$otro->set_status( 'on-hold' );
$otro->save();
TSMX_Vencimiento::cancelar_si_no_pagado( $otro->get_id() );
ver( 'no toca pedidos de otros métodos', wc_get_order( $otro->get_id() )->has_status( 'on-hold' ) );

// ---------------------------------------------------------------- Reporte de pago del cliente.
ver( 'clave con espacios: rechazada sin redirigir', 'SIN REDIRECT' === reportar( $q, 'MBAN 123' ) );
ver( '… y avisa al cliente', 1 === count( wc_get_notices( 'error' ) ) );
wc_clear_notices();
$manana = TSMX_Fechas::hoy( time() + DAY_IN_SECONDS );
ver( 'fecha futura: rechazada', 'SIN REDIRECT' === reportar( $q, $K . 'X', array( 'post' => array( 'tsmx_fecha' => $manana ) ) ) );
ver( 'banco inexistente: rechazado', 'SIN REDIRECT' === reportar( $q, $K . 'X', array( 'post' => array( 'tsmx_banco' => '99999' ) ) ) );
wc_clear_notices();
ver( 'llave de pedido equivocada: no se guarda', 'SIN REDIRECT' === reportar( $q, $K . 'X', array( 'post' => array( 'tsmx_llave' => 'wc_order_falsa' ) ) ) );
ver( '… y avisa al cliente que vuelva a enviarlo', 1 === count( wc_get_notices( 'error' ) ) );
wc_clear_notices();
ver( 'nonce vencido: no se guarda', 'SIN REDIRECT' === reportar( $q, $K . 'X', array( 'post' => array( 'tsmx_nonce' => 'x' ) ) ) );
$avisos = wc_get_notices( 'error' );
ver( '… y avisa al cliente que su sesión expiró', 1 === count( $avisos ) && str_contains( wp_json_encode( $avisos ), 'session expired' ) );
wc_clear_notices();
ver( 'nada de lo anterior guardó clave', '' === wc_get_order( $q->get_id() )->get_meta( '_tsmx_rastreo' ) );

$cliente = wp_insert_user( array( 'user_login' => 'cliente' . wp_rand( 1000, 99999 ), 'user_pass' => wp_generate_password(), 'role' => 'customer' ) );
$ajeno   = pedido( $prod );
$ajeno->set_customer_id( $cliente );
$ajeno->save();
$gw->process_payment( $ajeno->get_id() );
ver( 'pedido de cliente con cuenta: un invitado no puede reportarlo', 'SIN REDIRECT' === reportar( wc_get_order( $ajeno->get_id() ), $K . 'Y' ) );
ver( '… y se le pide entrar con su cuenta', 1 === count( wc_get_notices( 'error' ) ) );
wc_clear_notices();

$otro->update_meta_data( '_tsmx_rastreo', $K );
$otro->save();
$a = $q;
$n = count( $GLOBALS['correos'] );
ver( 'reporte válido redirige', str_starts_with( reportar( $a, strtolower( $K ) ), 'REDIRECT' ) );
$a = wc_get_order( $a->get_id() );
$nuevo_pedido = WC()->mailer()->get_emails()['WC_Email_New_Order']->get_recipient();
ver( 'el aviso a la tienda va a quien recibe «Nuevo pedido», no al remitente', isset( $GLOBALS['correos'][ $n ]['to'] ) && $nuevo_pedido === $GLOBALS['correos'][ $n ]['to'] );
ver( 'guarda el plazo para confirmar el pago (72 h)', abs( (int) $a->get_meta( '_tsmx_vence_reporte' ) - ( (int) $a->get_meta( '_tsmx_reportado' ) + 72 * HOUR_IN_SECONDS ) ) < 5 );
ver( 'programa la cancelación por pago no confirmado', false !== as_next_scheduled_action( TSMX_Vencimiento::HOOK, array( 'order_id' => $a->get_id() ), TSMX_Vencimiento::GRUPO ) );
ver( 'guarda la clave en mayúsculas', $K === $a->get_meta( '_tsmx_rastreo' ) );
ver( 'guarda el banco emisor', '' !== $a->get_meta( '_tsmx_banco_emisor' ) );
ver( 'sin aviso de repetida (el pedido bacs con la misma clave no cuenta)', '' === $a->get_meta( '_tsmx_rastreo_repetido' ) );
ver( 'un segundo reporte del mismo pedido se ignora', 'SIN REDIRECT' === reportar( $a, 'OTRACLAVE123' ) && $K === wc_get_order( $a->get_id() )->get_meta( '_tsmx_rastreo' ) );
// Corrección del aviso de pago por el cliente.
$c = pedido( $prod );
$gw->process_payment( $c->get_id() );
reportar( wc_get_order( $c->get_id() ), 'MALESCRITA01' );
ob_start();
TSMX_Pago_Reportado::formulario( wc_get_order( $c->get_id() ), true );
$html = ob_get_clean();
ver( 'corrección: el aviso enviado ofrece corregirlo con los datos cargados', str_contains( $html, 'tsmx-corregir' ) && str_contains( $html, 'value="MALESCRITA01"' ) && str_contains( $html, 'name="tsmx_corregir"' ) );
ver( 'corrección: sin la marca tsmx_corregir un segundo aviso se ignora', 'SIN REDIRECT' === reportar( wc_get_order( $c->get_id() ), 'BIENESCRITA01' ) );
ver( 'corrección: una clave inválida se rechaza y conserva la anterior', 'SIN REDIRECT' === reportar( wc_get_order( $c->get_id() ), 'MAL 1', array( 'post' => array( 'tsmx_corregir' => '1' ) ) ) && 'MALESCRITA01' === wc_get_order( $c->get_id() )->get_meta( '_tsmx_rastreo' ) );
wc_clear_notices();
$n = count( $GLOBALS['correos'] );
ver( 'corrección: sin cambios no se guarda ni avisa', 'SIN REDIRECT' === reportar( wc_get_order( $c->get_id() ), 'MALESCRITA01', array( 'post' => array( 'tsmx_corregir' => '1' ) ) ) && count( $GLOBALS['correos'] ) === $n );
ver( 'corrección: válida redirige', str_starts_with( reportar( wc_get_order( $c->get_id() ), 'bienescrita01', array( 'post' => array( 'tsmx_corregir' => '1', 'tsmx_banco' => '40002' ) ) ), 'REDIRECT' ) );
$c = wc_get_order( $c->get_id() );
ver( 'corrección: guarda la clave nueva y el banco nuevo', 'BIENESCRITA01' === $c->get_meta( '_tsmx_rastreo' ) && '40002' === $c->get_meta( '_tsmx_banco_emisor_clave' ) && 1 === (int) $c->get_meta( '_tsmx_correcciones' ) );
$notas = implode( ' | ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $c->get_id() ) ), 'content' ) );
ver( 'corrección: la nota del pedido conserva la clave anterior', str_contains( $notas, 'Previous tracking key: MALESCRITA01' ) && str_contains( $notas, 'New tracking key: BIENESCRITA01' ) );
$correo = $GLOBALS['correos'][ $n ] ?? array();
ver( 'corrección: la tienda recibe un correo con las dos claves', isset( $correo['subject'], $correo['message'] ) && str_contains( $correo['subject'], 'corrected' ) && str_contains( $correo['message'], 'BIENESCRITA01' ) && str_contains( $correo['message'], 'MALESCRITA01' ) );
ver( 'corrección: el pedido sigue en espera', $c->has_status( 'on-hold' ) );
// Corregir hacia una clave ya usada en otro pedido marca el aviso de repetida; corregirla de nuevo lo quita.
// La clave «única» lleva $K: la corrida de CPT ve también los pedidos de la corrida de HPOS.
reportar( $c, $K, array( 'post' => array( 'tsmx_corregir' => '1' ) ) );
ver( 'corrección: a una clave repetida, se marca', '#' . $a->get_order_number() === wc_get_order( $c->get_id() )->get_meta( '_tsmx_rastreo_repetido' ) );
reportar( wc_get_order( $c->get_id() ), $K . 'UNICA', array( 'post' => array( 'tsmx_corregir' => '1' ) ) );
$c = wc_get_order( $c->get_id() );
ver( 'corrección: a una clave única, se quita la marca de repetida', '' === $c->get_meta( '_tsmx_rastreo_repetido' ) && 3 === (int) $c->get_meta( '_tsmx_correcciones' ) );
ver( 'corrección: la cuarta se ignora', 'SIN REDIRECT' === reportar( $c, 'CUARTA000001', array( 'post' => array( 'tsmx_corregir' => '1' ) ) ) && $K . 'UNICA' === wc_get_order( $c->get_id() )->get_meta( '_tsmx_rastreo' ) );
ob_start();
TSMX_Pago_Reportado::formulario( wc_get_order( $c->get_id() ), true );
ver( 'corrección: agotadas las correcciones ya no se ofrece', ! str_contains( ob_get_clean(), 'tsmx-corregir' ) );
$d = pedido( $prod );
$gw->process_payment( $d->get_id() );
reportar( wc_get_order( $d->get_id() ), 'PAGADO000001' );
$d = wc_get_order( $d->get_id() );
$d->update_status( 'processing' );
ver( 'corrección: un pedido ya confirmado no se puede corregir', 'SIN REDIRECT' === reportar( wc_get_order( $d->get_id() ), 'OTRA00000001', array( 'post' => array( 'tsmx_corregir' => '1' ) ) ) && 'PAGADO000001' === wc_get_order( $d->get_id() )->get_meta( '_tsmx_rastreo' ) );

TSMX_Vencimiento::cancelar_si_no_pagado( $a->get_id() );
ver( 'con pago reportado no se cancela', wc_get_order( $a->get_id() )->has_status( 'on-hold' ) );

// Pago reportado que la tienda no confirma: se cancela al vencer el segundo plazo.
$v = pedido( $prod );
$gw->process_payment( $v->get_id() );
$filtro = function () { return 'pagos@example.test'; };
add_filter( 'tsmx_destinatario_aviso_pago', $filtro );
$n = count( $GLOBALS['correos'] );
reportar( wc_get_order( $v->get_id() ), 'SINCONFIRMAR01' );
remove_filter( 'tsmx_destinatario_aviso_pago', $filtro );
ver( 'el filtro tsmx_destinatario_aviso_pago cambia el destinatario', isset( $GLOBALS['correos'][ $n ]['to'] ) && 'pagos@example.test' === $GLOBALS['correos'][ $n ]['to'] );
$v = wc_get_order( $v->get_id() );
$v->update_meta_data( '_tsmx_vence_reporte', time() - 10 );
$v->save();
TSMX_Vencimiento::cancelar_si_no_pagado( $v->get_id() );
$v = wc_get_order( $v->get_id() );
$notas = implode( ' | ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $v->get_id() ) ), 'content' ) );
ver( 'pago reportado sin confirmar a tiempo: se cancela con nota', $v->has_status( 'cancelled' ) && str_contains( $notas, 'was not confirmed within' ) );
// Aviso guardado antes de la 0.2.7 (sin plazo): no se cancela de golpe; el plazo cuenta desde ahora.
$w = pedido( $prod );
$gw->process_payment( $w->get_id() );
reportar( wc_get_order( $w->get_id() ), 'ANTIGUO000001' );
$w = wc_get_order( $w->get_id() );
$w->delete_meta_data( '_tsmx_vence_reporte' );
$w->update_meta_data( '_tsmx_reportado', time() - 30 * DAY_IN_SECONDS );
$w->save();
TSMX_Vencimiento::cancelar_si_no_pagado( $w->get_id() );
$w = wc_get_order( $w->get_id() );
ver( 'aviso sin plazo guardado: sigue en espera y recibe plazo desde ahora', $w->has_status( 'on-hold' ) && abs( (int) $w->get_meta( '_tsmx_vence_reporte' ) - ( time() + 72 * HOUR_IN_SECONDS ) ) < 60 );
// Con 0 horas para confirmar se conserva el comportamiento anterior: nunca se cancela un pedido con pago reportado.
$ajustes_respaldo = get_option( 'woocommerce_spei_mx_settings' );
update_option( 'woocommerce_spei_mx_settings', array_merge( (array) $ajustes_respaldo, array( 'horas_confirmar' => '0' ) ) );
ver( 'horas para confirmar en 0: sin plazo', 0 === TSMX_Vencimiento::plazo_reporte( time() ) );
$z = pedido( $prod );
$gw->process_payment( $z->get_id() );
reportar( wc_get_order( $z->get_id() ), 'NUNCACANCELA1' );
TSMX_Vencimiento::cancelar_si_no_pagado( $z->get_id() );
ver( 'horas para confirmar en 0: el pedido reportado no se cancela', '' === (string) wc_get_order( $z->get_id() )->get_meta( '_tsmx_vence_reporte' ) || 0 === (int) wc_get_order( $z->get_id() )->get_meta( '_tsmx_vence_reporte' ) );
ver( '… y sigue en espera', wc_get_order( $z->get_id() )->has_status( 'on-hold' ) );
update_option( 'woocommerce_spei_mx_settings', $ajustes_respaldo );

// Clave repetida (comprobante reciclado).
$b = pedido( $prod );
$gw->process_payment( $b->get_id() );
$n = count( $GLOBALS['correos'] );
reportar( wc_get_order( $b->get_id() ), $K );
$b = wc_get_order( $b->get_id() );
ver( 'clave repetida: marcada con el pedido original', '#' . $a->get_order_number() === $b->get_meta( '_tsmx_rastreo_repetido' ) );
$notas = implode( ' | ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $b->get_id() ) ), 'content' ) );
ver( 'clave repetida: nota en el pedido', str_contains( $notas, 'already reported in order #' . $a->get_order_number() ) );
$correo = $GLOBALS['correos'][ $n ] ?? array();
ver( 'clave repetida: el correo a la tienda lo avisa', isset( $correo['message'] ) && str_contains( $correo['message'], 'already reported' ) );
ob_start();
TSMX_Pago_Reportado::contenido_caja( $b );
$caja = ob_get_clean();
ver( 'clave repetida: la caja del pedido lo muestra', str_contains( $caja, 'tsmx-repetido' ) );
ver( 'pago reportado: la caja menciona la Pro con UTM de pedido', str_contains( $caja, 'tsmx-pro-pista' ) && str_contains( $caja, 'utm_medium=pedido' ) );
ver( 'pago reportado: la pista de la Pro habla del estado de cuenta y del CEP', str_contains( $caja, 'bank statement (CSV)' ) && str_contains( $caja, 'CEP receipts' ) );
$gw->init_form_fields();
$pro_ajustes = $gw->form_fields['tsmx_pro']['description'] ?? '';
ver( 'ajustes: la nota de la Pro habla del archivo del banco, con UTM de ajustes', str_contains( $pro_ajustes, 'online banking (CSV)' ) && str_contains( $pro_ajustes, 'utm_medium=ajustes' ) && str_contains( $pro_ajustes, 'utm_campaign=spei-listo-48h' ) );
$sin = pedido( $prod );
$gw->process_payment( $sin->get_id() );
ob_start();
TSMX_Pago_Reportado::contenido_caja( wc_get_order( $sin->get_id() ) );
ver( 'sin pago reportado: la caja no menciona la Pro', ! str_contains( ob_get_clean(), 'tsmx-pro-pista' ) );
ver( 'el pedido original no se modifica', '' === wc_get_order( $a->get_id() )->get_meta( '_tsmx_rastreo_repetido' ) );

// ---------------------------------------------------------------- Centavos únicos.
ver( 'centavos únicos apagados por omisión: el pedido conserva su total', 0 === (int) wc_get_order( $z->get_id() )->get_meta( '_tsmx_centavos' ) );
$gw->settings['centavos_unicos'] = 'yes';
$u1 = pedido( $prod );
$base = (float) $u1->get_total();
$gw->process_payment( $u1->get_id() );
$u1 = wc_get_order( $u1->get_id() );
$c1 = (int) $u1->get_meta( '_tsmx_centavos' );
ver( 'centavos únicos: descuenta entre 1 y 99 centavos', $c1 >= 1 && $c1 <= 99 );
ver( '… el total baja exactamente esos centavos', abs( $base - $c1 / 100 - (float) $u1->get_total() ) < 0.001 );
ver( '… y el cliente ve el monto ajustado', abs( (float) $gw->datos_pago( $u1 )['monto'] - (float) $u1->get_total() ) < 0.001 );
$u2 = pedido( $prod );
$gw->process_payment( $u2->get_id() );
$u2 = wc_get_order( $u2->get_id() );
ver( 'centavos únicos: dos pedidos del mismo producto quedan con montos distintos', abs( (float) $u1->get_total() - (float) $u2->get_total() ) > 0.001 );
$gw->settings['centavos_unicos'] = 'no';

// ---------------------------------------------------------------- Petición de reseña.
delete_option( TSMX_Resena::OPCION );
foreach ( array( $a, $b ) as $o ) {
	wc_get_order( $o->get_id() )->update_status( 'processing' );
}
wc_get_order( $otro->get_id() )->update_status( 'processing' );
ver( '2 SPEI pagados (el bacs no cuenta)', 2 === (int) get_option( TSMX_Resena::OPCION ) );
for ( $i = 0; $i < 3; $i++ ) {
	$x = pedido( $prod );
	$gw->process_payment( $x->get_id() );
	wc_get_order( $x->get_id() )->update_status( 'processing' );
}
ver( '5 SPEI pagados', 5 === (int) get_option( TSMX_Resena::OPCION ) );
wc_get_order( $a->get_id() )->update_status( 'completed' );
ver( 'pasar a completado no vuelve a contar', 5 === (int) get_option( TSMX_Resena::OPCION ) );

$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
delete_user_meta( $admin->ID, TSMX_Resena::CERRADA );
set_current_screen( 'woocommerce_page_wc-orders' );
ob_start();
TSMX_Resena::aviso();
ver( 'aviso de reseña en la pantalla de pedidos', str_contains( ob_get_clean(), 'reviews/#new-post' ) );
set_current_screen( 'dashboard' );
ob_start();
TSMX_Resena::aviso();
ver( 'el aviso no aparece en el escritorio', '' === ob_get_clean() );
delete_option( TSMX_Resena::OPCION );

$f = $GLOBALS['f'];
WP_CLI::log( $f ? "FALLAS: $f" : 'TODO OK' );
exit( $f ? 1 : 0 );
