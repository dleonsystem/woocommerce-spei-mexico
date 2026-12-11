<?php
/**
 * Fechas de SPEI en la hora del centro de México.
 *
 * SPEI opera con la hora de la Ciudad de México; muchos sitios se quedan con la zona
 * horaria UTC que trae WordPress, y entonces «hoy» y la hora límite salen corridos 6 horas.
 *
 * @package SpeiMexicoForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Utilidades de fecha y hora.
 */
final class TSMX_Fechas {

	const ZONA = 'America/Mexico_City';

	/**
	 * Zona horaria de todas las fechas de SPEI.
	 *
	 * @return DateTimeZone
	 */
	public static function zona() {
		return new DateTimeZone( self::ZONA );
	}

	/**
	 * Fecha de hoy (Y-m-d) en la Ciudad de México.
	 *
	 * @param int|null $ahora Marca de tiempo; por omisión, ahora.
	 * @return string
	 */
	public static function hoy( $ahora = null ) {
		$ahora = null === $ahora ? time() : (int) $ahora;
		return ( new DateTimeImmutable( '@' . $ahora ) )->setTimezone( self::zona() )->format( 'Y-m-d' );
	}

	/**
	 * Indica si el texto es una fecha Y-m-d real que no está en el futuro.
	 *
	 * @param string   $fecha Fecha capturada.
	 * @param int|null $ahora Marca de tiempo; por omisión, ahora.
	 * @return bool
	 */
	public static function fecha_valida( $fecha, $ahora = null ) {
		$fecha = (string) $fecha;
		$f     = DateTime::createFromFormat( '!Y-m-d', $fecha, self::zona() );
		return $f && $f->format( 'Y-m-d' ) === $fecha && $fecha <= self::hoy( $ahora );
	}

	/**
	 * Fecha y hora legibles en la Ciudad de México, con el formato del sitio.
	 *
	 * @param int $timestamp Marca de tiempo.
	 * @return string
	 */
	public static function legible( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp, self::zona() );
	}
}
