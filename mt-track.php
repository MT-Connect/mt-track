<?php
/**
 * Plugin Name:       MT track
 * Description:       Pixel da Meta com visualização e clique em anúncios, enviados pelo navegador e pelo servidor (API de Conversões) com deduplicação, e localização do visitante pelo Cloudflare.
 * Version:           1.1.4
 * Requires at least: 5.8
 * Tested up to:      7.2
 * Requires PHP:      7.4
 * Author:            Roberto Merbach
 * License:           GPL-2.0-or-later
 * Text Domain:       mt-track
 * Update URI:        https://github.com/MT-Connect/mt-track
 *
 * Configurações: Configurações > MT track.
 *
 * Filtros (opcionais):
 *   mt_track_enabled        bool    Liga/desliga o rastreamento na página. Padrão: true.
 *   mt_track_page_data      array   Dados da página enviados em todos os eventos (só as chaves aceitas em MT_Track_Rest::DATA_KEYS vão pelo servidor).
 *   mt_track_geo            array   Localização já normalizada: ct, st, zp, country.
 *   mt_track_graph_version  string  Versão da Graph API. Padrão: MT_TRACK_GRAPH_VERSION.
 *
 * Depuração: abra qualquer página com ?adclickdebug e veja o console.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Outra cópia já carregada (ex.: pasta renomeada com a antiga ainda ativa): não carrega de novo.
if ( defined( 'MT_TRACK_VERSION' ) ) {
	return;
}

define( 'MT_TRACK_VERSION', '1.1.4' );
define( 'MT_TRACK_GRAPH_VERSION', 'v27.0' );
define( 'MT_TRACK_DIR', __DIR__ );
define( 'MT_TRACK_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-mt-track-settings.php';
require_once __DIR__ . '/includes/class-mt-track-geo.php';
require_once __DIR__ . '/includes/class-mt-track-api.php';
require_once __DIR__ . '/includes/class-mt-track-rest.php';
require_once __DIR__ . '/includes/class-mt-track-frontend.php';
require_once __DIR__ . '/includes/class-mt-track-admin.php';
require_once __DIR__ . '/includes/class-mt-track-updater.php';

MT_Track_Rest::init();
MT_Track_Frontend::init();
MT_Track_Updater::init();
if ( is_admin() ) {
	MT_Track_Admin::init();
}
