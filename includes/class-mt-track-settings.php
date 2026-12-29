<?php
/**
 * Leitura, padrões e validação das configurações.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Settings {

	const OPTION = 'mt_track_settings';

	public static function defaults() {
		return array(
			'pixels'       => array(),
			'view_events'  => array( 'ad_view' ),
			'click_events' => array( 'ad_click' ),
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** Pixel salvo com esse ID, ou null. */
	public static function pixel( $id, $settings = null ) {
		$settings = $settings ? $settings : self::get();
		foreach ( $settings['pixels'] as $pixel ) {
			if ( $pixel['id'] === (string) $id ) {
				return $pixel;
			}
		}
		return null;
	}

	/**
	 * O WordPress pode chamar isto duas vezes no primeiro salvamento, então
	 * a função também aceita como entrada a própria saída.
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$current  = self::get();
		$defaults = self::defaults();
		$pixels   = array();

		foreach ( isset( $input['pixels'] ) ? (array) $input['pixels'] : array() as $row ) {
			$raw = isset( $row['id'] ) ? trim( (string) $row['id'] ) : '';
			if ( '' === $raw ) {
				continue;
			}
			if ( ! preg_match( '/^\d{5,25}$/', $raw ) ) {
				self::error( 'pixel', sprintf( 'O ID de pixel "%s" foi ignorado: use somente números.', $raw ) );
				continue;
			}

			$token = isset( $row['token'] ) ? preg_replace( '/\s+/', '', (string) $row['token'] ) : '';
			if ( '' === $token && empty( $row['token_clear'] ) ) {
				// Campo em branco mantém o token já salvo para esse mesmo pixel.
				$saved = self::pixel( $raw, $current );
				$token = $saved ? $saved['token'] : '';
			}

			$pixels[ 'p' . $raw ] = array(
				'id'        => $raw,
				'token'     => preg_replace( '/[^A-Za-z0-9_\-|.]/', '', $token ),
				'test_code' => preg_replace( '/[^A-Za-z0-9_\-]/', '', isset( $row['test_code'] ) ? (string) $row['test_code'] : '' ),
			);
		}

		return array(
			'pixels'       => array_values( $pixels ),
			'view_events'  => self::names( isset( $input['view_events'] ) ? $input['view_events'] : '', $defaults['view_events'] ),
			'click_events' => self::names( isset( $input['click_events'] ) ? $input['click_events'] : '', $defaults['click_events'] ),
		);
	}

	/** Lista de nomes separados por vírgula. Vazio volta ao padrão. */
	private static function names( $value, $default ) {
		$names = array();
		foreach ( is_array( $value ) ? $value : explode( ',', (string) $value ) as $name ) {
			$name = trim( preg_replace( '/[^A-Za-z0-9_\- ]/', '', remove_accents( (string) $name ) ) );
			$name = trim( substr( $name, 0, 40 ) );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}
		$names = array_slice( array_values( array_unique( $names ) ), 0, 5 );
		return $names ? $names : $default;
	}

	private static function error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'mt_track_' . $code, $message );
		}
	}
}
