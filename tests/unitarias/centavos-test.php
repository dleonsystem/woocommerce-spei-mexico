<?php
// Prueba sin WordPress: php tests/unitarias/centavos-test.php
define( 'ABSPATH', __DIR__ );
function absint( $n ) { return abs( (int) $n ); }
require_once __DIR__ . '/../../includes/class-tsmx-centavos.php';
$fallas = 0;
function verifica( $cond, $msg ) { global $fallas; echo ( $cond ? 'OK   ' : 'FALLA ' ) . $msg . "\n"; if ( ! $cond ) { $fallas++; } }
$c = TSMX_Centavos::elegir( 1250.00, array(), 0 );
verifica( $c >= 1 && $c <= 99, 'sin otros pedidos elige entre 1 y 99 centavos' );
verifica( 1 === TSMX_Centavos::elegir( 1250.00, array(), 0 ), 'semilla 0 empieza en 1 centavo' );
verifica( 2 === TSMX_Centavos::elegir( 1250.00, array( 1249.99 ), 0 ), 'salta el monto que ya usa otro pedido' );
verifica( 0 === TSMX_Centavos::elegir( 1.50, array(), 0 ), 'no ajusta montos menores a $2' );
$todos = array();
for ( $i = 1; $i <= 99; $i++ ) { $todos[] = ( 125000 - $i ) / 100; }
verifica( 0 === TSMX_Centavos::elegir( 1250.00, $todos, 7 ), 'si los 99 montos están ocupados no ajusta' );
verifica( 50 === TSMX_Centavos::elegir( 300.00, array(), 49 ), 'la semilla reparte los centavos' );
verifica( 1 === TSMX_Centavos::elegir( 300.00, array(), 99 ), 'la semilla da la vuelta' );
$ocup = array(); $vistos = array();
for ( $p = 0; $p < 40; $p++ ) { $x = TSMX_Centavos::elegir( 499.00, $ocup, $p * 13 ); $m = round( 499.00 - $x / 100, 2 ); $vistos[] = $m; $ocup[] = $m; }
verifica( count( array_unique( $vistos ) ) === 40, '40 pedidos del mismo total quedan con 40 montos distintos' );
exit( $fallas ? 1 : 0 );
