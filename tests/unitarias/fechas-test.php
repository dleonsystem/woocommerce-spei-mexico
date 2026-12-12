<?php
// Prueba sin WordPress: php tests/unitarias/fechas-test.php
// Las fechas de SPEI van en hora del centro de México aunque el sitio o PHP estén en UTC.
define( 'ABSPATH', __DIR__ );
date_default_timezone_set( 'UTC' );
require_once __DIR__ . '/../../includes/class-tsmx-fechas.php';
$fallas = 0;
function verifica( $cond, $msg ) { global $fallas; echo ( $cond ? 'OK   ' : 'FALLA ' ) . $msg . "\n"; if ( ! $cond ) { $fallas++; } }
verifica( 'America/Mexico_City' === TSMX_Fechas::zona()->getName(), 'zona America/Mexico_City' );
// 11 dic 2026 03:00 UTC = 10 dic 2026 21:00 en la Ciudad de México (UTC-6, sin horario de verano desde 2022).
$t = gmmktime( 3, 0, 0, 12, 11, 2026 );
verifica( '2026-12-10' === TSMX_Fechas::hoy( $t ), 'a las 03:00 UTC en México todavía es el día anterior' );
verifica( '2026-12-11' === TSMX_Fechas::hoy( gmmktime( 6, 0, 0, 12, 11, 2026 ) ), 'a las 06:00 UTC ya es el mismo día en México' );
verifica( '2026-07-10' === TSMX_Fechas::hoy( gmmktime( 5, 59, 0, 7, 11, 2026 ) ), 'en verano también UTC-6 (sin horario de verano)' );
verifica( TSMX_Fechas::fecha_valida( '2026-12-10', $t ), 'fecha de hoy en México es válida' );
verifica( ! TSMX_Fechas::fecha_valida( '2026-12-11', $t ), 'la fecha UTC (mañana en México) es futura' );
verifica( TSMX_Fechas::fecha_valida( '2026-12-01', $t ), 'fecha pasada es válida' );
verifica( ! TSMX_Fechas::fecha_valida( '2026-02-30', $t ), 'rechaza fecha inexistente' );
verifica( ! TSMX_Fechas::fecha_valida( '10/12/2026', $t ), 'rechaza otro formato' );
verifica( ! TSMX_Fechas::fecha_valida( '', $t ), 'rechaza vacío' );
exit( $fallas ? 1 : 0 );
