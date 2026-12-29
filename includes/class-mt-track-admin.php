<?php
/**
 * Tela em Configurações > MT track.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MT_Track_Admin {

	const PAGE  = 'mt-track';
	const GROUP = 'mt_track';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'wp_ajax_mt_track_test', array( __CLASS__, 'ajax_test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MT_TRACK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_options_page( 'MT track', 'MT track', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			self::GROUP,
			MT_Track_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'MT_Track_Settings', 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">Configurações</a>' );
		return $links;
	}

	/** Envia um PageView de teste com as configurações salvas. */
	public static function ajax_test() {
		check_ajax_referer( 'mt_track_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Sem permissão.', 403 );
		}
		$pixel = MT_Track_Settings::pixel( isset( $_POST['pixel'] ) ? sanitize_text_field( wp_unslash( $_POST['pixel'] ) ) : '' );
		if ( ! $pixel || '' === $pixel['token'] ) {
			wp_send_json_error( 'Salve o token deste pixel antes de testar.' );
		}
		if ( '' === $pixel['test_code'] ) {
			wp_send_json_error( 'Salve um test code antes de testar, para o evento cair em "Testar eventos".' );
		}
		$result = MT_Track_Api::send(
			$pixel,
			array(
				array(
					'event_name'       => 'PageView',
					'event_time'       => time(),
					'event_id'         => wp_generate_uuid4(),
					'event_source_url' => home_url( '/' ),
					'action_source'    => 'website',
					'user_data'        => MT_Track_Api::user_data( array( 'external_id' => hash( 'sha256', 'mt-track-test-' . get_current_user_id() ) ) ),
				),
			)
		);
		if ( $result['ok'] ) {
			wp_send_json_success( $result['message'] );
		}
		wp_send_json_error( $result['message'] );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = MT_Track_Settings::get();
		$status   = get_option( MT_Track_Api::STATUS );
		$status   = is_array( $status ) ? $status : array();
		$option   = MT_Track_Settings::OPTION;
		$blank    = array(
			'id'        => '',
			'token'     => '',
			'test_code' => '',
		);
		// Sem pixel salvo, a tabela abre com uma linha vazia para preencher.
		$pixels   = $settings['pixels'] ? $settings['pixels'] : array( $blank );
		?>
		<div class="wrap">
			<h1>MT track</h1>

			<form action="options.php" method="post" id="mt-track-form">
				<?php settings_fields( self::GROUP ); ?>

				<h2>Pixels</h2>
				<p>O pixel funciona no navegador só com o ID. Com o token, os mesmos eventos também vão pelo servidor, e a Meta conta cada um uma vez só. O token fica no Gerenciador de Eventos, em Configurações do pixel &gt; API de Conversões &gt; Gerar token de acesso.</p>
				<table class="widefat striped" style="max-width:1100px">
					<thead>
						<tr>
							<th scope="col">ID do pixel</th>
							<th scope="col">Token da API</th>
							<th scope="col">Test code</th>
							<th scope="col">Último envio pelo servidor</th>
							<th scope="col"><span class="screen-reader-text">Ações</span></th>
						</tr>
					</thead>
					<tbody id="mt-track-pixels">
						<?php
						foreach ( $pixels as $i => $pixel ) {
							self::row( $option, $i, $pixel, isset( $status[ $pixel['id'] ] ) ? $status[ $pixel['id'] ] : null );
						}
						?>
					</tbody>
				</table>
				<p><button type="button" class="button" id="mt-track-add">Adicionar pixel</button></p>
				<p class="description">Enquanto houver test code, os eventos do servidor aparecem em "Testar eventos". Apague o código quando terminar o teste.</p>

				<h2>Eventos</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mt-track-view">Visualização de anúncio</label></th>
						<td>
							<input type="text" class="regular-text" id="mt-track-view" name="<?php echo esc_attr( $option ); ?>[view_events]" value="<?php echo esc_attr( implode( ', ', $settings['view_events'] ) ); ?>">
							<p class="description">Dispara quando metade do anúncio fica visível por 1 segundo.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mt-track-click">Clique em anúncio</label></th>
						<td>
							<input type="text" class="regular-text" id="mt-track-click" name="<?php echo esc_attr( $option ); ?>[click_events]" value="<?php echo esc_attr( implode( ', ', $settings['click_events'] ) ); ?>">
							<p class="description">Separe por vírgula para disparar mais de um evento por clique (até 5). Em branco, volta ao padrão.</p>
						</td>
					</tr>
				</table>
				<p>Depois de salvar, limpe o cache do site e do Cloudflare para as páginas usarem a nova configuração.</p>
				<?php submit_button(); ?>
			</form>

			<?php self::render_geo(); ?>
		</div>

		<template id="mt-track-row"><?php self::row( $option, '__i__', $blank, null ); ?></template>
		<script>
		(function () {
			var body = document.getElementById('mt-track-pixels');
			var next = <?php echo (int) count( $pixels ); ?>;
			document.getElementById('mt-track-add').addEventListener('click', function () {
				body.insertAdjacentHTML('beforeend', document.getElementById('mt-track-row').innerHTML.replace(/__i__/g, next++));
				body.lastElementChild.querySelector('input').focus();
			});
			body.addEventListener('click', function (e) {
				var row = e.target.closest('tr');
				if (e.target.matches('.mt-track-remove')) { row.remove(); return; }
				if (!e.target.matches('.mt-track-test')) return;
				var button = e.target, out = row.querySelector('.mt-track-result');
				button.disabled = true;
				out.textContent = 'Enviando...';
				fetch(ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					body: new URLSearchParams({
						action: 'mt_track_test',
						_ajax_nonce: <?php echo wp_json_encode( wp_create_nonce( 'mt_track_test' ) ); ?>,
						pixel: button.dataset.pixel
					})
				})
					.then(function (r) { return r.json(); })
					.then(function (r) { out.textContent = (r.success ? 'OK: ' : 'Erro: ') + r.data; })
					.catch(function () { out.textContent = 'Erro: o site não respondeu. Recarregue a página e tente de novo.'; })
					.then(function () { button.disabled = false; });
			});
		})();
		</script>
		<?php
	}

	private static function row( $option, $i, $pixel, $status ) {
		$name      = $option . '[pixels][' . $i . ']';
		$has_token = '' !== $pixel['token'];
		?>
		<tr>
			<td><input type="text" inputmode="numeric" aria-label="ID do pixel" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $pixel['id'] ); ?>" size="20"></td>
			<td>
				<input type="password" autocomplete="new-password" aria-label="Token da API" name="<?php echo esc_attr( $name ); ?>[token]" value="" size="32" placeholder="<?php echo esc_attr( $has_token ? 'Salvo (termina em ' . substr( $pixel['token'], -4 ) . ')' : 'Cole o token' ); ?>">
				<?php if ( $has_token ) : ?>
					<br><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[token_clear]" value="1"> Apagar token salvo</label>
				<?php endif; ?>
			</td>
			<td><input type="text" aria-label="Test code" name="<?php echo esc_attr( $name ); ?>[test_code]" value="<?php echo esc_attr( $pixel['test_code'] ); ?>" size="12" placeholder="TEST12345"></td>
			<td class="mt-track-result" aria-live="polite">
				<?php
				if ( '' === $pixel['id'] ) {
					echo '-';
				} elseif ( ! $has_token ) {
					echo 'Sem token: só navegador';
				} elseif ( ! $status ) {
					echo 'Nenhum envio ainda';
				} else {
					echo esc_html( ( $status['ok'] ? 'OK' : 'Erro' ) . ' em ' . wp_date( 'd/m/Y H:i', $status['time'] ) . ': ' . $status['message'] );
				}
				?>
			</td>
			<td>
				<?php if ( $has_token ) : ?>
					<button type="button" class="button mt-track-test" data-pixel="<?php echo esc_attr( $pixel['id'] ); ?>">Enviar teste</button>
				<?php endif; ?>
				<button type="button" class="button-link button-link-delete mt-track-remove">Remover</button>
			</td>
		</tr>
		<?php
	}

	/** Mostra o que o Cloudflare enviou nesta própria visita ao painel. */
	private static function render_geo() {
		$raw  = MT_Track_Geo::raw();
		$sent = MT_Track_Geo::normalized();
		$rows = array(
			'Cidade' => array( $raw['city'], 'ct' ),
			'Estado' => array( trim( $raw['region'] . ( $raw['region_code'] ? ' (' . $raw['region_code'] . ')' : '' ) ), 'st' ),
			'País'   => array( $raw['country'], 'country' ),
			'CEP'    => array( $raw['postal'], 'zp' ),
		);
		?>
		<h2>Localização pelo Cloudflare</h2>
		<?php if ( ! MT_Track_Geo::via_cloudflare() ) : ?>
			<div class="notice notice-warning inline"><p>Esta visita não passou pelo Cloudflare, então não há localização. Confira se o domínio está com o proxy (nuvem laranja) ligado.</p></div>
		<?php elseif ( '' === $raw['city'] && '' === $raw['region'] && '' === $raw['postal'] ) : ?>
			<div class="notice notice-warning inline"><p>O Cloudflare não está enviando cidade, estado e CEP. No painel do Cloudflare, abra o domínio, procure por <strong>Managed Transforms</strong> (em Rules) e ligue <strong>Add visitor location headers</strong>.</p></div>
		<?php else : ?>
			<p>O Cloudflare está enviando a localização. Estes são os dados da sua visita agora:</p>
		<?php endif; ?>
		<table class="widefat striped" style="max-width:600px">
			<thead><tr><th scope="col">Dado</th><th scope="col">Recebido</th><th scope="col">Enviado à Meta (antes do hash)</th></tr></thead>
			<tbody>
				<tr><td>IP</td><td colspan="2"><?php echo esc_html( MT_Track_Geo::ip() ? MT_Track_Geo::ip() : 'não identificado' ); ?></td></tr>
				<?php foreach ( $rows as $label => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td><?php echo esc_html( '' !== $row[0] ? $row[0] : '-' ); ?></td>
						<td><?php echo esc_html( isset( $sent[ $row[1] ] ) ? $sent[ $row[1] ] : '-' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
