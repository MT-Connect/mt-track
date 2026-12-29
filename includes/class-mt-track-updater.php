<?php
/**
 * Atualização automática a partir das releases do GitHub.
 *
 * O WordPress chama update_plugins_{host} para plugins com o cabeçalho
 * "Update URI". Cada release traz um update.json (versão e requisitos) e o
 * mt-track.zip; bin/release.sh publica os dois.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Updater {

	const REPO = 'https://github.com/MT-Connect/mt-track';
	const SLUG = 'mt-track';

	public static function init() {
		if ( self::is_dev_copy() ) {
			return;
		}
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
	}

	/**
	 * Repositório git num WordPress local: atualizar apagaria mudanças não publicadas.
	 * Só o .git não basta, porque um zip feito da pasta de desenvolvimento o leva para o site.
	 */
	private static function is_dev_copy() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return file_exists( MT_TRACK_DIR . '/.git' ) && preg_match( '/^(localhost|127\.0\.0\.1)$|\.(local|localhost|test)$/i', $host );
	}

	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( MT_TRACK_FILE ) !== $plugin_file ) {
			return $update;
		}
		$latest = self::latest();
		return $latest ? $latest : $update;
	}

	/** Sempre automática para este plugin; não altera a escolha dos outros. */
	public static function auto_update( $update, $item ) {
		return isset( $item->plugin ) && plugin_basename( MT_TRACK_FILE ) === $item->plugin ? true : $update;
	}

	/** Janela "Ver detalhes" da tela de plugins. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$latest = self::latest();
		return (object) array(
			'name'          => 'MT track',
			'slug'          => self::SLUG,
			'version'       => $latest ? $latest['version'] : MT_TRACK_VERSION,
			'homepage'      => self::REPO,
			'download_link' => $latest ? $latest['package'] : '',
			'external'      => true,
			'sections'      => array(
				'changelog' => '<p><a href="' . esc_url( self::REPO . '/releases' ) . '" target="_blank" rel="noopener">Histórico de versões no GitHub</a></p>',
			),
		);
	}

	/** Dados da última release, ou null se não der para confirmar. */
	private static function latest() {
		$response = wp_remote_get( self::REPO . '/releases/latest/download/update.json', array( 'timeout' => 10 ) );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$info = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $info ) || ! isset( $info['version'] ) || ! preg_match( '/^\d+\.\d+\.\d+$/', (string) $info['version'] ) ) {
			return null;
		}
		return array(
			'slug'         => self::SLUG,
			'version'      => $info['version'],
			'url'          => self::REPO,
			// Montado aqui, e não lido do JSON: o pacote só pode vir deste repositório.
			'package'      => self::REPO . '/releases/download/v' . $info['version'] . '/mt-track.zip',
			'tested'       => isset( $info['tested'] ) ? (string) $info['tested'] : '',
			'requires'     => isset( $info['requires'] ) ? (string) $info['requires'] : '',
			'requires_php' => isset( $info['requires_php'] ) ? (string) $info['requires_php'] : '',
		);
	}
}
