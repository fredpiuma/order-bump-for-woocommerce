# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Visão geral

Plugin WordPress/WooCommerce "Compre Também — Order Bump": oferece **um único produto** adicional no checkout, com seletor de quantidade e botão que adiciona/atualiza o item no carrinho via AJAX. Precisa funcionar tanto no checkout clássico do WooCommerce quanto no plugin **Fluid Checkout**.

O plugin é intencionalmente **auto-contido em um único arquivo** ([order-bump-for-woocommerce.php](order-bump-for-woocommerce.php)): PHP, CSS e JS inline. Não há build, dependências Composer/npm nem testes automatizados — não crie arquivos de assets separados sem que isso seja pedido.

Repositório: `fredpiuma/order-bump-for-woocommerce` (público, branch `main`). O slug do plugin (pasta dentro do zip de instalação) é `order-bump-for-woocommerce`, embora a pasta local se chame `compre-tambem-order-bump-for-woocommerce`.

## Comandos

- Checagem de sintaxe: `php -l order-bump-for-woocommerce.php`
- Testes são manuais, numa instalação WordPress com WooCommerce (e, para compatibilidade, com Fluid Checkout ativo).

## Arquitetura

- **Bootstrap**: `ctob_check_woocommerce_and_init()` em `plugins_loaded` só instancia o singleton `CTOB_Order_Bump` se `WooCommerce` existir; caso contrário, apenas mostra um admin notice.
- **Prefixos**: constantes `CTOB_*`, classes CSS `.ctob-bump*`, options `ctob_*`, text domain `compre-tambem`. Strings de UI em pt-BR, sempre via funções de i18n.
- **Configuração** (submenu em WooCommerce → "Compre Também", capability `manage_woocommerce`): form próprio salvo em `admin_init` (`maybe_save_settings`, nonce `ctob_save_settings`), não usa Settings API. Options: `ctob_product_id` (int) e `ctob_enabled` (`'1'` ou `''`). O seletor de produto usa `wc-product-search` (select2 do WC), que aceita também variações.
- **Renderização**: `render_bump()` no hook `woocommerce_review_order_before_submit`. Esse trecho é re-renderizado pelo servidor a cada `update_checkout` (WC e Fluid Checkout), por isso:
  - o CSS é impresso inline junto com o HTML do bloco;
  - o JS usa **delegação de eventos** em `document` — handlers diretos nos elementos seriam perdidos.
- **JS do checkout**: heredoc em `get_checkout_inline_js()` anexado ao `jquery` via `wp_add_inline_script` (só em `is_checkout()` e fora de `is_order_received_page()`). Valores dinâmicos entram por placeholders `__NOME__` substituídos com `strtr` — ao adicionar texto/URL novos, siga esse padrão e escape com `esc_js`/`esc_url_raw`. Os dados do produto (id, preço, nonce) vão em atributos `data-*` do `.ctob-bump`. A formatação de preço no JS (`ctobFormatBRL`) é fixa em BRL.
- **AJAX** (`ctob_add`, logado e visitante, nonce `ctob_add_to_cart`): `ajax_add()` só aceita o produto igual a `ctob_product_id`, revalida status/estoque e então chama `set_quantity` se já estiver no carrinho ou `add_to_cart` (com cart item data `ctob_bump => true`) se não estiver. Em sucesso o front dispara `update_checkout` para recalcular totais.
- **Regras de exibição** (devem ficar coerentes entre `render_bump()` e `ajax_add()`): plugin ativo, produto configurado, publicado, comprável e em estoque; quantidade máxima limitada ao estoque quando o produto gerencia estoque (padrão 99).

## Versões e releases

Toda melhoria ou correção entregue vira uma versão nova publicada no GitHub. Não termine a tarefa sem o release.

1. Escolha a versão (SemVer): correção → `X.Y.Z+1`; recurso novo ou melhoria → `X.Y+1.0`; quebra de compatibilidade → `X+1.0.0`.
2. Atualize a versão em todos estes lugares de `order-bump-for-woocommerce.php`: cabeçalho `Version:` e constante `CTOB_VERSION`.
3. Acrescente a entrada `## [X.Y.Z] - AAAA-MM-DD` no topo do `CHANGELOG.md`, em português, dizendo o que mudou para quem usa o plugin.
4. Confira `php -l order-bump-for-woocommerce.php`.
5. Commit, push da `main`, e crie o release com as notas tiradas do CHANGELOG:
   `gh release create vX.Y.Z --title "Compre Também — Order Bump X.Y.Z" --notes-file <notas.md> --latest`
   (não anexe arquivos: o workflow `.github/workflows/release.yml` gera e anexa `order-bump-for-woocommerce.zip` e `order-bump-for-woocommerce-X.Y.Z.zip`, e falha se a tag não bater com o cabeçalho e a constante).
6. Acompanhe o workflow: `gh run list --workflow release.yml -L 1` e `gh run watch <id> --exit-status`.
7. Confirme: `gh release view vX.Y.Z --json assets -q '.assets[].name'` lista os dois zips, e
   `curl -sIL -o /dev/null -w "%{http_code}" https://github.com/fredpiuma/order-bump-for-woocommerce/releases/latest/download/order-bump-for-woocommerce.zip` responde `200`.
8. Se o workflow falhar por erro no próprio workflow: corrija na `main` e recrie release e tag
   (`gh release delete vX.Y.Z --yes --cleanup-tag` + `gh release create`), porque o workflow usa o código da tag.

## Problemas conhecidos (não corrigidos)

- **Variação como produto do bump**: o seletor do admin (`woocommerce_json_search_products_and_variations`) permite escolher uma variação, mas `find_cart_item_key()` compara só `$cart_item['product_id']`, que numa variação é o ID do produto pai. Resultado: a variação nunca é encontrada no carrinho, o botão fica sempre como "Adicionar ao pedido" e cada clique chama `add_to_cart` de novo, somando a quantidade em vez de substituí-la. Correção possível: comparar também `$cart_item['variation_id']`, ou restringir o seletor a produtos simples (`woocommerce_json_search_products`). Decidido em 2026-12-07 deixar para depois — não corrigir sem pedido.
