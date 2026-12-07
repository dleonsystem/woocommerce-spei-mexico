<?php
// Prueba sin WordPress de TSMX_Resena: php tests/unitarias/resena-test.php
define( 'ABSPATH', '/' );
function __( $t, $d = null ) { return $t; }
function esc_html__( $t, $d = null ) { return $t; }
function esc_url( $u ) { return $u; }
function add_action() {}
$GLOBALS['opc'] = array(); $GLOBALS['umeta'] = array(); $GLOBALS['puede'] = true; $GLOBALS['pantalla'] = 'woocommerce_page_wc-orders';
function get_option( $k, $d = false ) { return $GLOBALS['opc'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opc'][ $k ] = $v; }
function current_user_can( $c ) { return $GLOBALS['puede']; }
function get_current_user_id() { return 7; }
function get_user_meta( $u, $k, $s ) { return $GLOBALS['umeta'][ $k ] ?? ''; }
function get_current_screen() { return (object) array( 'id' => $GLOBALS['pantalla'] ); }
function wp_nonce_url( $u, $a ) { return $u . '&_wpnonce=x'; }
function admin_url( $p ) { return 'https://t/wp-admin/' . $p; }
class TSMX_Gateway { const ID = 'spei_mx'; }
class WC_Order { public function __construct( public $pm ) {} public function get_payment_method() { return $this->pm; } }
require __DIR__ . '/../../includes/class-tsmx-resena.php';
$f = 0;
function ver( $n, $ok ) { global $f; echo ( $ok ? 'OK    ' : 'FALLA ' ) . $n . "\n"; if ( ! $ok ) { $f++; } }
function aviso() { ob_start(); TSMX_Resena::aviso(); return ob_get_clean(); }
$spei = new WC_Order( 'spei_mx' ); $otro = new WC_Order( 'bacs' );
TSMX_Resena::contar( 1, 'on-hold', 'processing', $otro );
ver( 'otro método no cuenta', 0 === (int) get_option( TSMX_Resena::OPCION, 0 ) );
TSMX_Resena::contar( 1, 'processing', 'completed', $spei );
ver( 'de pagado a completado no cuenta', 0 === (int) get_option( TSMX_Resena::OPCION, 0 ) );
TSMX_Resena::contar( 1, 'on-hold', 'cancelled', $spei );
ver( 'cancelado no cuenta', 0 === (int) get_option( TSMX_Resena::OPCION, 0 ) );
for ( $i = 0; $i < 4; $i++ ) { TSMX_Resena::contar( $i, 'on-hold', 'processing', $spei ); }
ver( '4 pagados: sin aviso', '' === aviso() );
TSMX_Resena::contar( 9, 'pending', 'completed', $spei );
ver( '5 pagados: aviso con enlace de reseña', str_contains( aviso(), 'reviews/#new-post' ) && str_contains( aviso(), 'tsmx_cerrar_resena' ) );
for ( $i = 0; $i < 10; $i++ ) { TSMX_Resena::contar( $i, 'on-hold', 'processing', $spei ); }
ver( 'el contador se detiene en 5', 5 === (int) get_option( TSMX_Resena::OPCION ) );
$GLOBALS['pantalla'] = 'dashboard';
ver( 'no aparece en el escritorio', '' === aviso() );
$GLOBALS['pantalla'] = 'woocommerce_page_wc-settings'; $GLOBALS['puede'] = false;
ver( 'sin permiso no aparece', '' === aviso() );
$GLOBALS['puede'] = true; $GLOBALS['umeta'][ TSMX_Resena::CERRADA ] = 123;
ver( 'cerrado no vuelve a aparecer', '' === aviso() );
exit( $f ? 1 : 0 );
