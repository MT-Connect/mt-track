<?php
/**
 * Envio para a API de Conversões da Meta.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Api {

	const STATUS = 'mt_track_status';

	/**
	 * user_data do visitante desta requisição.
	 *
	 * @param array $ids fbp, fbc e external_id vindos do navegador (já validados).
	 */
	public static function user_data( $ids = array() ) {
		$data = array(
			'client_ip_address' => MT_Track_Geo::ip(),
			'client_user_agent' => self::user_agent(),
			'fbp'               => isset( $ids['fbp'] ) ? $ids['fbp'] : '',
			'fbc'               => isset( $ids['fbc'] ) ? $ids['fbc'] : '',
			'external_id'       => isset( $ids['external_id'] ) ? $ids['external_id'] : '',
		);
		return array_filter( array_merge( $data, MT_Track_Geo::hashed() ), 'strlen' );
	}

	public static function user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 ) : '';
	}

	/** Envia os eventos a todos os pixels que têm token. */
	public static function send_all( $events ) {
		foreach ( MT_Track_Settings::get()['pixels'] as $pixel ) {
			if ( '' !== $pixel['token'] ) {
				self::send( $pixel, $events );
			}
		}
	}

	/** @return array{ok:bool,message:string} */
	public static function send( $pixel, $events ) {
		$body = array(
			'data'         => $events,
			'access_token' => $pixel['token'],
		);
		if ( '' !== $pixel['test_code'] ) {
			$body['test_event_code'] = $pixel['test_code'];
		}

		$version  = apply_filters( 'mt_track_graph_version', MT_TRACK_GRAPH_VERSION );
		$response = wp_remote_post(
			'https://graph.facebook.com/' . rawurlencode( $version ) . '/' . rawurlencode( $pixel['id'] ) . '/events',
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body, JSON_INVALID_UTF8_SUBSTITUTE ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'ok'      => false,
				'message' => $response->get_error_message(),
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$json = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 === $code && isset( $json['events_received'] ) ) {
				$result = array(
					'ok'      => true,
					'message' => sprintf( '%d evento(s) recebido(s) pela Meta', (int) $json['events_received'] ),
				);
			} else {
				$error  = isset( $json['error'] ) && is_array( $json['error'] ) ? $json['error'] : array();
				$detail = ! empty( $error['error_user_msg'] ) ? $error['error_user_msg'] : ( isset( $error['message'] ) ? $error['message'] : 'resposta inesperada' );
				$result = array(
					'ok'      => false,
					'message' => sprintf( 'HTTP %d: %s', $code, $detail ),
				);
			}
		}

		self::record( $pixel['id'], $result );
		return $result;
	}

	/** Guarda o último resultado por pixel. Só grava quando muda ou a cada 5 minutos. */
	private static function record( $pixel_id, $result ) {
		$all  = get_option( self::STATUS );
		$all  = is_array( $all ) ? $all : array();
		$last = isset( $all[ $pixel_id ] ) ? $all[ $pixel_id ] : null;
		if ( $last && $last['ok'] === $result['ok'] && time() - $last['time'] < 300 ) {
			return;
		}
		$all[ $pixel_id ] = array(
			'ok'      => $result['ok'],
			'message' => sanitize_text_field( $result['message'] ),
			'time'    => time(),
		);
		update_option( self::STATUS, $all, false );
	}
}
