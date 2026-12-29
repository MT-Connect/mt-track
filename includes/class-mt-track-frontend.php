<?php
/**
 * Imprime a configuração e o script no <head>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Frontend {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'render' ), 1 );
	}

	public static function render() {
		$settings = MT_Track_Settings::get();
		$ids      = wp_list_pluck( $settings['pixels'], 'id' );
		if ( ! $ids || is_preview() || is_customize_preview() || is_embed() || ( function_exists( 'amp_is_request' ) && amp_is_request() ) ) {
			return;
		}
		if ( ! apply_filters( 'mt_track_enabled', true ) ) {
			return;
		}

		// Só o caminho: funciona em qualquer domínio ou subdomínio que sirva o site.
		$url    = wp_parse_url( rest_url( MT_Track_Rest::NS . MT_Track_Rest::ROUTE ) );
		$config = array(
			'pixels'   => $ids,
			'endpoint' => $url['path'] . ( isset( $url['query'] ) ? '?' . $url['query'] : '' ),
			'server'   => (bool) array_filter( wp_list_pluck( $settings['pixels'], 'token' ) ),
			'view'     => $settings['view_events'],
			'click'    => $settings['click_events'],
			'page'     => (object) self::page_data(),
		);

		$json = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE );
		$js   = file_get_contents( MT_TRACK_DIR . '/assets/js/mt-track.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		// data-cfasync: o Rocket Loader do Cloudflare não deve adiar este script.
		echo "\n<!-- MT track -->\n<script data-cfasync=\"false\">window.__mtk=" . $json . ";\n" . $js . "</script>\n<noscript>"; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $ids as $id ) {
			echo '<img height="1" width="1" style="display:none" alt="" src="' . esc_url( 'https://www.facebook.com/tr?id=' . $id . '&ev=PageView&noscript=1' ) . '" />';
		}
		echo "</noscript>\n<!-- /MT track -->\n";
	}

	private static function page_data() {
		$data = array( 'content_name' => html_entity_decode( wp_strip_all_tags( wp_get_document_title() ), ENT_QUOTES, 'UTF-8' ) );
		if ( is_singular() ) {
			$post_id              = get_queried_object_id();
			$data['content_name'] = html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' );
			$data['post_id']      = (string) $post_id;
			$data['post_type']    = (string) get_post_type( $post_id );
			$terms                = get_the_category( $post_id );
			if ( $terms ) {
				$data['content_category'] = html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return array_filter( (array) apply_filters( 'mt_track_page_data', $data ), 'strlen' );
	}
}
