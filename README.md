# MT track

Plugin de WordPress que envia PageView, visualização e clique em anúncios para a Meta, pelo navegador (Pixel) e pelo servidor (API de Conversões), com deduplicação. A cidade, o estado, o país e o CEP vêm dos headers do Cloudflare.

## Instalação

1. Baixe o `mt-track.zip` da [última versão](../../releases/latest) e instale em Plugins > Adicionar plugin > Enviar plugin.
2. No Cloudflare, ligue **Add visitor location headers** em Managed Transforms.
3. Em Configurações > MT track, preencha pixel, token e test code.

Depois disso, o plugin se atualiza sozinho a cada versão publicada aqui.

## Publicar uma versão

1. Mude o número em `mt-track.php`, no cabeçalho `Version` e em `MT_TRACK_VERSION`.
2. Teste num WordPress local e faça o commit.
3. Rode `bin/release.sh "O que mudou"`.
