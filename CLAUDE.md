# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Visão geral

Plugin WordPress/WooCommerce "Compre Também — Order Bump": oferece produtos adicionais no checkout, com seletor de quantidade e botão que adiciona/atualiza o item no carrinho via AJAX. Desde a 1.1.0: vários produtos na mesma box, cores configuráveis e uma segunda box de **embalagem** (radio buttons, uma opção só). Precisa funcionar tanto no checkout clássico do WooCommerce quanto no plugin **Fluid Checkout**.

O plugin tem só PHP, com CSS e JS **inline** dentro dos métodos. O arquivo principal ([order-bump-for-woocommerce.php](order-bump-for-woocommerce.php)) tem cabeçalho, constantes, a classe `CTOB_Order_Bump` (singleton, hooks) e o bootstrap; a lógica fica em **traits** usados por essa classe, em `includes/`: `trait-ctob-settings.php` (options, cores, migração, elegibilidade), `trait-ctob-admin.php` (tela de configurações), `trait-ctob-frontend.php` (boxes e JS do checkout) e `trait-ctob-ajax.php` (handlers AJAX e busca no carrinho). Constantes de classe ficam no arquivo principal (traits não as suportam no PHP 7.4), e métodos novos vão no trait do assunto. Não há build, dependências Composer/npm nem testes automatizados — não crie arquivos de assets separados (CSS/JS) sem que isso seja pedido.

Repositório: `fredpiuma/order-bump-for-woocommerce` (público, branch `main`). O slug do plugin (pasta dentro do zip de instalação) é `order-bump-for-woocommerce`, embora a pasta local se chame `compre-tambem-order-bump-for-woocommerce`.

## Comandos

- Checagem de sintaxe: `for f in order-bump-for-woocommerce.php includes/*.php; do php -l $f; done`
- Testes são manuais, numa instalação WordPress com WooCommerce (e, para compatibilidade, com Fluid Checkout ativo).

## Arquitetura

- **Bootstrap**: `ctob_check_woocommerce_and_init()` em `plugins_loaded` primeiro roda `CTOB_Order_Bump::maybe_migrate()` (só mexe em options, roda até sem WooCommerce) e só instancia o singleton se `WooCommerce` existir; caso contrário, apenas mostra um admin notice.
- **Prefixos**: constantes `CTOB_*`, classes CSS `.ctob-bump*` / `.ctob-pack*`, options `ctob_*`, text domain `compre-tambem`. Strings de UI em pt-BR, sempre via funções de i18n.
- **Options**: `ctob_product_ids` (array de int, order bump), `ctob_enabled`, `ctob_pack_ids` (array), `ctob_pack_enabled` (`'1'` ou `''`), cores `ctob_color_border|bg|button` e `ctob_pack_color_border|bg` (hex; padrões em `default_colors()`, botão vazio = cor do tema), `ctob_position` (chave de `get_positions()`: `before_submit` padrão ou `after_submit`; leia por `get_position()`) e `ctob_schema_version`. Leia listas por `get_product_ids()` / `get_pack_ids()` e cores por `get_colors()`; um produto na embalagem nunca aparece no bump.
- **Migração**: a 1.0.0 guardava um único `ctob_product_id`. `maybe_migrate()` copia para `ctob_product_ids`, confere a gravação e só então apaga a option antiga e marca `ctob_schema_version = 2`. Roda em `plugins_loaded` porque atualizar pelo zip/WP-CLI não dispara o hook de ativação. Mudanças futuras de formato de option devem seguir o mesmo padrão (subir `SCHEMA_VERSION`).
- **Configuração** (submenu em WooCommerce → "Compre Também", capability `manage_woocommerce`): form próprio salvo em `admin_init` (`maybe_save_settings`, nonce `ctob_save_settings`), não usa Settings API. Três seções (bump, embalagem e exibição/posição). As listas são repetidores (`render_repeater`: linhas com `wc-product-search`, template em `<script type="text/html">`, JS inline em `get_admin_inline_js()`, ordenação com `jquery-ui-sortable`, cores com `wp-color-picker`). Os seletores usam `woocommerce_json_search_products` + `data-exclude_type="variable"`, e `maybe_save_settings` descarta variações/variáveis via `is_supported_product()`.
- **Renderização**: `render_bump()` no hook `woocommerce_review_order_{get_position()}` (`before_submit` por padrão ou `after_submit`, os dois dentro do `.place-order` do template de pagamento; o hook é escolhido em `hooks()`) imprime `render_styles()` (CSS com as cores salvas), a box do bump (`.ctob-bump` com um `.ctob-bump-item` por produto) e depois a box de embalagem (`.ctob-pack`, radios com `name="ctob_pack_choice"`, valor `0` = "Sem embalagem"). Esse trecho é re-renderizado pelo servidor a cada `update_checkout` (WC e Fluid Checkout), por isso:
  - o CSS é impresso inline junto com o HTML;
  - o JS usa **delegação de eventos** em `document` — handlers diretos nos elementos seriam perdidos.
- **JS do checkout**: heredoc em `get_checkout_inline_js()` anexado ao `jquery` via `wp_add_inline_script` (só em `is_checkout()` e fora de `is_order_received_page()`). Valores dinâmicos entram por placeholders `__NOME__` substituídos com `strtr` — ao adicionar texto/URL novos, siga esse padrão e escape com `esc_js`/`esc_url_raw`. Id e preço do produto ficam em `data-*` do `.ctob-bump-item`; o nonce, em `data-nonce` da box (`.ctob-bump` / `.ctob-pack`). A formatação de preço no JS (`ctobFormatBRL`) é fixa em BRL.
- **AJAX** (logado e visitante, nonce `ctob_add_to_cart` nas duas):
  - `ctob_add` → `ajax_add()`: só aceita produto de `get_product_ids()`, revalida com `get_eligible_product()` e estoque, então `set_quantity` se já estiver no carrinho ou `add_to_cart` (cart item data `ctob_bump => true`).
  - `ctob_set_pack` → `ajax_set_pack()`: `product_id` 0 ou de `get_pack_ids()`. Remove do carrinho toda embalagem diferente da escolhida (a exclusividade é garantida no servidor) e adiciona a escolhida com quantidade 1 e `ctob_pack => true`.
  - Em sucesso o front dispara `update_checkout` para recalcular totais.
- **Quantidade da embalagem**: o filtro `woocommerce_is_sold_individually` (`pack_sold_individually`) trava em 1 todo produto de `get_pack_ids()` (quando a embalagem está ativa), inclusive no carrinho e na página do produto.
- **Regras de exibição** (centralizadas em `get_eligible_product()`, usada pelo render e pelos AJAX): produto existe, é simples (não variação/variável), publicado, comprável e em estoque. Quantidade máxima do bump limitada ao estoque quando o produto gerencia estoque (padrão 99).

## Versões e releases

Toda melhoria ou correção entregue vira uma versão nova publicada no GitHub. Não termine a tarefa sem o release.

1. Escolha a versão (SemVer): correção → `X.Y.Z+1`; recurso novo ou melhoria → `X.Y+1.0`; quebra de compatibilidade → `X+1.0.0`.
2. Atualize a versão em todos estes lugares de `order-bump-for-woocommerce.php`: cabeçalho `Version:` e constante `CTOB_VERSION`.
3. Acrescente a entrada `## [X.Y.Z] - AAAA-MM-DD` no topo do `CHANGELOG.md`, em português, dizendo o que mudou para quem usa o plugin.
4. Confira a sintaxe de todos os arquivos PHP (comando acima).
5. Commit, push da `main`, e crie o release com as notas tiradas do CHANGELOG:
   `gh release create vX.Y.Z --title "Compre Também — Order Bump X.Y.Z" --notes-file <notas.md> --latest`
   (não anexe arquivos: o workflow `.github/workflows/release.yml` gera e anexa `order-bump-for-woocommerce.zip` e `order-bump-for-woocommerce-X.Y.Z.zip`, e falha se a tag não bater com o cabeçalho e a constante).
6. Acompanhe o workflow: `gh run list --workflow release.yml -L 1` e `gh run watch <id> --exit-status`.
7. Confirme: `gh release view vX.Y.Z --json assets -q '.assets[].name'` lista os dois zips, e
   `curl -sIL -o /dev/null -w "%{http_code}" https://github.com/fredpiuma/order-bump-for-woocommerce/releases/latest/download/order-bump-for-woocommerce.zip` responde `200`.
8. Se o workflow falhar por erro no próprio workflow: corrija na `main` e recrie release e tag
   (`gh release delete vX.Y.Z --yes --cleanup-tag` + `gh release create`), porque o workflow usa o código da tag.

## Problemas conhecidos (não corrigidos)

- **Variações não são suportadas**: os seletores do admin só listam produtos simples e `is_supported_product()` rejeita `variation`/`variable`, porque `find_cart_item_key()` compara só `$cart_item['product_id']` (numa variação é o ID do pai). Aceitar variações exigiria comparar também `variation_id` e usar `woocommerce_json_search_products_and_variations`. Não implementar sem pedido.
