<?php
/**
 * Endpoint que recebe os eventos do navegador e repassa à Meta.
 *
 * Responde primeiro (com a localização, que o pixel usa) e só depois fala com
 * a Meta, para o visitante não esperar. O HTML pode estar em cache, então não
 * há nonce: a proteção é a origem, os nomes de evento e os campos permitidos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Rest {

	const NS         = 'mtk/v1'; // Nome neutro: bloqueadores filtram URLs com "track".
	const ROUTE      = '/e';
	const MAX_EVENTS = 30;
	const DATA_KEYS  = array( 'slot', 'network', 'iframe', 'method', 'content_name', 'content_category', 'post_id', 'post_type' );

	private static $queue = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_rest_route(
			self::NS,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'same_origin' ),
			)
		);
	}

	public static function same_origin() {
		$source = get_http_origin();
		if ( ! $source && isset( $_SERVER['HTTP_REFERER'] ) ) {
			$source = wp_unslash( $_SERVER['HTTP_REFERER'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		return self::is_own_url( (string) $source );
	}

	private static function is_own_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$own  = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( isset( $_SERVER['HTTP_HOST'] ) ) {
			$own[] = strtolower( preg_replace( '/:\d+$/', '', wp_unslash( $_SERVER['HTTP_HOST'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		return '' !== $host && in_array( $host, $own, true );
	}

	public static function handle( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		self::$queue = self::events( $body );
		if ( self::$queue ) {
			ignore_user_abort( true ); // Num clique o visitante pode já ter saído da página.
			add_action( 'shutdown', array( __CLASS__, 'deliver' ), 100 );
		}
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve' ), 100, 2 );

		return new WP_REST_Response( array( 'geo' => (object) MT_Track_Geo::hashed() ) );
	}

	/** Converte o corpo recebido nos eventos da API de Conversões. */
	private static function events( $body ) {
		$url = isset( $body['u'] ) && is_string( $body['u'] ) ? esc_url_raw( substr( $body['u'], 0, 2000 ) ) : '';
		if ( ! self::is_own_url( $url ) || '' === MT_Track_Api::user_agent() || self::is_bot() || empty( $body['e'] ) || ! is_array( $body['e'] ) ) {
			return array();
		}

		$settings = MT_Track_Settings::get();
		$allowed  = array_merge( array( 'PageView' ), $settings['view_events'], $settings['click_events'] );
		$user     = MT_Track_Api::user_data(
			array(
				'fbp'         => self::match( $body, 'fbp', '/^fb\.\d\.\d+\.[\w.\-]{1,100}$/' ),
				'fbc'         => self::match( $body, 'fbc', '/^fb\.\d\.\d+\.[\w.\-]{1,500}$/' ),
				'external_id' => self::match( $body, 'x', '/^[a-f0-9]{64}$/' ),
			)
		);

		$events = array();
		foreach ( array_slice( $body['e'], 0, self::MAX_EVENTS ) as $item ) {
			$id = self::match( $item, 'id', '/^[\w\-]{8,64}$/' );
			if ( '' === $id || ! isset( $item['n'] ) || ! in_array( $item['n'], $allowed, true ) ) {
				continue;
			}
			$event = array(
				'event_name'       => $item['n'],
				// O relógio do visitante não é confiável: ele informa só há quantos ms ocorreu.
				'event_time'       => time() - (int) ( min( 3600000, max( 0, isset( $item['a'] ) ? (int) $item['a'] : 0 ) ) / 1000 ),
				'event_id'         => $id,
				'event_source_url' => $url,
				'action_source'    => 'website',
				'user_data'        => $user,
			);
			$data  = self::custom_data( isset( $item['d'] ) ? $item['d'] : null );
			if ( $data ) {
				$event['custom_data'] = $data;
			}
			$events[] = $event;
		}
		return $events;
	}

	private static function match( $source, $key, $pattern ) {
		return is_array( $source ) && isset( $source[ $key ] ) && is_string( $source[ $key ] ) && preg_match( $pattern, $source[ $key ] ) ? $source[ $key ] : '';
	}

	private static function custom_data( $data ) {
		$out = array();
		foreach ( self::DATA_KEYS as $key ) {
			if ( is_array( $data ) && isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) && '' !== (string) $data[ $key ] ) {
				$out[ $key ] = mb_substr( sanitize_text_field( (string) $data[ $key ] ), 0, 200 );
			}
		}
		return $out;
	}

	private static function is_bot() {
		// "Cubot" é marca de celular.
		return (bool) preg_match( '/(?<!cu)bot\b|crawler|spider|facebookexternalhit|lighthouse|pagespeed|headlesschrome/i', MT_Track_Api::user_agent() );
	}

	/** Resposta com tamanho definido, para o navegador liberar a conexão antes do envio à Meta. */
	public static function serve( $served, $result ) {
		if ( $served ) {
			return $served;
		}
		$json = wp_json_encode( $result->get_data() );
		if ( ! headers_sent() ) {
			@ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore
			if ( function_exists( 'apache_setenv' ) ) {
				@apache_setenv( 'no-gzip', '1' ); // phpcs:ignore
			}
			header( 'Cache-Control: no-store, private' );
			header( 'Connection: close' );
			header( 'Content-Length: ' . strlen( $json ) );
		}
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput
		return true;
	}

	public static function deliver() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		} else {
			while ( ob_get_level() > 0 && @ob_end_flush() ) { // phpcs:ignore
				continue;
			}
			flush();
		}
		MT_Track_Api::send_all( self::$queue );
	}
}
