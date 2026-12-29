<?php
/**
 * IP e localização do visitante, a partir dos headers do Cloudflare.
 *
 * Cidade, estado e CEP só chegam com o Managed Transform
 * "Add visitor location headers" ligado no Cloudflare.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Geo {

	/** Valores como o Cloudflare enviou (com a codificação corrigida). */
	public static function raw() {
		return array(
			'city'        => self::header( 'HTTP_CF_IPCITY' ),
			'region'      => self::header( 'HTTP_CF_REGION' ),
			'region_code' => self::header( 'HTTP_CF_REGION_CODE' ),
			'postal'      => self::header( 'HTTP_CF_POSTAL_CODE' ),
			'country'     => self::header( 'HTTP_CF_IPCOUNTRY' ),
		);
	}

	/** Valores no formato que a Meta pede, ainda sem hash. Só vêm as chaves conhecidas. */
	public static function normalized() {
		$raw     = self::raw();
		$country = strtolower( $raw['country'] );
		// XX = desconhecido, T1 = rede Tor.
		if ( ! preg_match( '/^[a-z]{2}$/', $country ) || 'xx' === $country ) {
			$country = '';
		}

		// Sigla quando tem 2 letras (SP, CA); senão, o nome (ex.: "England", cujo código é ENG).
		$state = preg_match( '/^[A-Za-z]{2}$/', $raw['region_code'] ) ? $raw['region_code'] : $raw['region'];

		$geo = array_filter(
			array(
				'ct'      => preg_replace( '/\d+/', '', self::plain( $raw['city'] ) ),
				'st'      => self::plain( $state ),
				'zp'      => self::zip( $raw['postal'], $country ),
				'country' => $country,
			),
			'strlen'
		);
		return (array) apply_filters( 'mt_track_geo', $geo, $raw );
	}

	/**
	 * Valores em SHA-256, iguais no pixel e na API.
	 *
	 * O pixel também recebe em hash de propósito: com o CEP em texto (8 dígitos),
	 * o fbevents.js o interpreta como telefone e envia um "ph" falso.
	 */
	public static function hashed() {
		$out = array();
		foreach ( self::normalized() as $key => $value ) {
			$out[ $key ] = hash( 'sha256', $value );
		}
		return $out;
	}

	public static function ip() {
		$candidates = array( self::header( 'HTTP_CF_CONNECTING_IPV6' ), self::header( 'HTTP_CF_CONNECTING_IP' ) );
		$remote     = self::header( 'REMOTE_ADDR' );
		if ( self::is_public( $remote ) ) {
			$candidates[] = $remote;
		} else {
			// Atrás de proxy interno: o primeiro IP público da cadeia.
			$candidates = array_merge( $candidates, array_map( 'trim', explode( ',', self::header( 'HTTP_X_FORWARDED_FOR' ) ) ) );
		}
		foreach ( $candidates as $ip ) {
			if ( self::is_public( $ip ) ) {
				return $ip;
			}
		}
		return '';
	}

	public static function via_cloudflare() {
		return '' !== self::header( 'HTTP_CF_RAY' );
	}

	private static function is_public( $ip ) {
		return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	private static function zip( $value, $country ) {
		$zip = self::plain( $value );
		if ( 'us' === $country ) {
			return substr( $zip, 0, 5 );
		}
		if ( 'gb' === $country && preg_match( '/^([a-z]{1,2}\d[a-z\d]?\d)[a-z]{2}$/', $zip, $m ) ) {
			return $m[1]; // Área, distrito e setor.
		}
		return $zip;
	}

	/** Minúsculas, sem acento, espaço ou pontuação: o mesmo texto no navegador e no servidor. */
	private static function plain( $value ) {
		return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $value ) ) );
	}

	private static function header( $key ) {
		if ( empty( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return '';
		}
		$value = trim( substr( wp_unslash( $_SERVER[ $key ] ), 0, 200 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! preg_match( '/[\x80-\xFF]/', $value ) || ! function_exists( 'mb_check_encoding' ) ) {
			return sanitize_text_field( $value );
		}
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			$value = mb_convert_encoding( $value, 'UTF-8', 'ISO-8859-1' );
		} else {
			// UTF-8 codificado duas vezes no caminho ("SÃ£o Paulo").
			$once = mb_convert_encoding( $value, 'ISO-8859-1', 'UTF-8' );
			if ( mb_check_encoding( $once, 'UTF-8' ) && mb_convert_encoding( $once, 'UTF-8', 'ISO-8859-1' ) === $value ) {
				$value = $once;
			}
		}
		return sanitize_text_field( $value );
	}
}
